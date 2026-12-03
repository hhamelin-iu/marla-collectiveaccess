#!/usr/bin/env python3
"""
Undo the old enrichment's "PC" fold, which put Windows, DOS, Mac and Linux releases under one term.
The term is now labelled Windows (code PC, so a search for "PC" still finds it); this sorts out
what it should not hold, using IGDB as evidence.

    podman cp tools/igdb_platforms_for_term.php marla-ca-web:/tmp/
    podman exec -u www-data marla-ca-web php /tmp/igdb_platforms_for_term.php 229 > /tmp/pc_igdb.json
    python3 tools/split_computer_platforms.py /tmp/pc_igdb.json [--flag 657,1070] [--apply]

Works (a Work lists every platform the game came out on):
  - IGDB lists Mac or Linux and the Work lacks it: the term is added (value_source igdb).
  - IGDB lists no Windows release but does list DOS/Mac/Linux: Windows is replaced by those.
Artifacts (one physical copy, one platform):
  - Every linked Work has no Windows release and one computer platform: the copy gets that one.
  - A linked Work came out on both DOS and Windows: which this copy is needs someone to look at
    the box, so it is set to Needs Reviewed (workflow status 5) and left as it is.
  - --flag adds other artifacts to review by ID.
Every change goes to logs/internal_data_changes.csv (change id PLAT-SPLIT).
"""
import argparse
import json

from marla_db import Changer, get_connection

WINDOWS_TERM = 229
IGDB_WINDOWS, IGDB_DOS, IGDB_MAC, IGDB_LINUX = 6, 13, 14, 3
TERM_FOR_IGDB = {IGDB_DOS: 231, IGDB_MAC: 283, IGDB_LINUX: 281}
NAMES = {WINDOWS_TERM: "Windows", 231: "DOS", 283: "Mac", 281: "Linux"}
COMPUTER = {IGDB_WINDOWS, IGDB_DOS, IGDB_MAC, IGDB_LINUX}
CID = "PLAT-SPLIT"
TABLES = {57: "ca_objects", 67: "ca_occurrences"}


def terms_on(ch, table_num, row_id):
    return {r["item_id"] for r in ch.all("""
        SELECT v.item_id FROM ca_attributes a JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id
        WHERE a.table_num = %s AND a.row_id = %s AND a.element_id = 27""", (table_num, row_id))}


def add_term(ch, table_num, row_id, item_id, source, reason):
    ch.log(CID, TABLES[table_num], row_id, "platform", source, "", NAMES[item_id], reason)
    if ch.apply:
        with ch.conn.cursor() as cur:
            cur.execute("INSERT INTO ca_attributes (element_id, locale_id, table_num, row_id, value_source) VALUES (27, NULL, %s, %s, %s)",
                        (table_num, row_id, source))
            cur.execute("INSERT INTO ca_attribute_values (element_id, attribute_id, item_id, value_longtext1, value_sortable, source_info) VALUES (27, %s, %s, %s, %s, '')",
                        (cur.lastrowid, item_id, str(item_id), NAMES[item_id].lower()))


def remove_term(ch, table_num, row_id, item_id, reason):
    for a in ch.all("""SELECT a.attribute_id, a.value_source FROM ca_attributes a JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id
                       WHERE a.table_num = %s AND a.row_id = %s AND a.element_id = 27 AND v.item_id = %s""", (table_num, row_id, item_id)):
        ch.log(CID, TABLES[table_num], row_id, "platform", a["value_source"] or "", NAMES[item_id], "(removed)", reason)
        ch.execute("DELETE FROM ca_attribute_values WHERE attribute_id = %s", (a["attribute_id"],))
        ch.execute("DELETE FROM ca_attributes WHERE attribute_id = %s", (a["attribute_id"],))


def flag(ch, object_id, reason):
    r = ch.one("SELECT status FROM ca_objects WHERE object_id = %s AND deleted = 0", (object_id,))
    if not r or r["status"] == 5:
        return False
    ch.log(CID, "ca_objects", object_id, "workflow status", "internal", str(r["status"]), "5 (Needs Reviewed)", reason)
    ch.execute("UPDATE ca_objects SET status = 5 WHERE object_id = %s", (object_id,))
    return True


def main():
    ap = argparse.ArgumentParser(description=__doc__.split("\n\n")[0])
    ap.add_argument("evidence", help="JSON from tools/igdb_platforms_for_term.php")
    ap.add_argument("--flag", default="", help="more artifact IDs to set Needs Reviewed")
    ap.add_argument("--apply", action="store_true")
    args = ap.parse_args()
    ig = {int(k): set(v["platforms"]) & COMPUTER for k, v in json.load(open(args.evidence)).items()}

    ch = Changer(get_connection(), args.apply)
    touched = {57: set(), 67: set()}

    # Works
    for wid, plats in sorted(ig.items()):
        have = terms_on(ch, 67, wid)
        if WINDOWS_TERM not in have:
            continue
        for p in sorted(plats - {IGDB_WINDOWS}):
            if TERM_FOR_IGDB[p] not in have:
                add_term(ch, 67, wid, TERM_FOR_IGDB[p], "igdb", f"IGDB lists a {NAMES[TERM_FOR_IGDB[p]]} release; it had been folded into PC")
                touched[67].add(wid)
        if plats and IGDB_WINDOWS not in plats:
            remove_term(ch, 67, wid, WINDOWS_TERM, "IGDB lists no Windows release; PC had stood for " + "/".join(NAMES[TERM_FOR_IGDB[p]] for p in sorted(plats)))
            touched[67].add(wid)

    # Artifacts with the Windows term: judge by the Works the item (or its parent) is linked to
    review = []
    for o in ch.all("""SELECT DISTINCT o.object_id, o.idno, COALESCE(o.parent_id, o.object_id) AS holder
                       FROM ca_attributes a JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id
                       JOIN ca_objects o ON o.object_id = a.row_id AND o.deleted = 0
                       WHERE a.table_num = 57 AND v.item_id = %s""", (WINDOWS_TERM,)):
        works = [r["occurrence_id"] for r in ch.all("SELECT occurrence_id FROM ca_objects_x_occurrences WHERE object_id = %s", (o["holder"],))]
        known = [ig[w] for w in works if ig.get(w)]
        if not known:
            continue
        if all(IGDB_WINDOWS not in p for p in known):
            union = set().union(*known)
            if len(union) == 1:
                new = TERM_FOR_IGDB[union.pop()]
                reason = f"Its game never came out on Windows (IGDB: {NAMES[new]} only)"
                remove_term(ch, 57, o["object_id"], WINDOWS_TERM, reason)
                if new not in terms_on(ch, 57, o["object_id"]):
                    add_term(ch, 57, o["object_id"], new, "internal", reason)
                touched[57].add(o["object_id"])
            else:
                review.append((o, "Its game came out on " + "/".join(sorted(NAMES[TERM_FOR_IGDB[p]] for p in union)) + ", not Windows: check which this copy is"))
        elif any(IGDB_DOS in p for p in known):
            review.append((o, "Its game came out on both DOS and Windows: check the box for which this copy is"))
    for oid in [int(x) for x in args.flag.split(",") if x.strip()]:
        review.append(({"object_id": oid, "idno": ""}, "Platform recorded as PC (now Windows) needs checking"))
    for o, reason in review:
        if flag(ch, o["object_id"], reason):
            touched[57].add(o["object_id"])

    ch.flush()
    for t, ids in touched.items():
        if ids and args.apply:
            print(f"Reindex {TABLES[t]}: {','.join(map(str, sorted(ids)))}")


if __name__ == "__main__":
    main()
