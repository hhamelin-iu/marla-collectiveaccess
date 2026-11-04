#!/usr/bin/env python3
"""
Merge duplicate Playable Works (same preferred title imported twice).

Two Works are merged only when ALL hold:
  - identical preferred title,
  - same IGDB ID, or only one of them is enriched,
  - their internal (lab-entered) platform sets overlap.
Different games that share a title (NBA Jam 1993 vs 2003) fail one of these and
are left alone.

The survivor is the enriched Work with the most linked artifacts. From each
duplicate it receives: artifact links, alternate titles, internal platforms it
lacks, and cover art if it has none. The duplicate is then soft-deleted.
Every change is logged to logs/internal_data_changes.csv.

  python3 merge_duplicate_works.py           # dry run
  python3 merge_duplicate_works.py --apply
"""
import argparse
import os
import sys
from collections import defaultdict

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from enrich_catalog import get_connection  # noqa: E402
from sweep_fixes_2026_11 import Changer  # noqa: E402

CID = "FIX-07"


def candidates(c):
    works = c.all("""
        SELECT w.occurrence_id, l.name,
          (SELECT v.value_longtext1 FROM ca_attributes a JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id
           WHERE a.table_num = 67 AND a.row_id = w.occurrence_id AND a.element_id = 60 LIMIT 1) AS igdb,
          (SELECT count(*) FROM ca_objects_x_occurrences x JOIN ca_objects o ON o.object_id = x.object_id AND o.deleted = 0
           WHERE x.occurrence_id = w.occurrence_id) AS n_objs
        FROM ca_occurrences w JOIN ca_occurrence_labels l ON l.occurrence_id = w.occurrence_id AND l.is_preferred = 1
        WHERE w.deleted = 0""")
    plats = defaultdict(set)
    for r in c.all("""SELECT a.row_id, v.item_id FROM ca_attributes a JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id
                      WHERE a.table_num = 67 AND a.element_id = 27 AND a.value_source = 'internal'"""):
        plats[r["row_id"]].add(r["item_id"])
    groups = defaultdict(list)
    for w in works:
        groups[w["name"].strip()].append(w)
    for title, ws in groups.items():
        if len(ws) < 2:
            continue
        ws.sort(key=lambda w: (w["igdb"] is None, -w["n_objs"], w["occurrence_id"]))
        survivor = ws[0]
        for d in ws[1:]:
            same_igdb = survivor["igdb"] == d["igdb"] or d["igdb"] is None or survivor["igdb"] is None
            overlap = bool(plats[survivor["occurrence_id"]] & plats[d["occurrence_id"]])
            if same_igdb and overlap:
                yield title, survivor, d, plats[d["occurrence_id"]] - plats[survivor["occurrence_id"]]
            else:
                print(f"  SKIP '{title}' {survivor['occurrence_id']} vs {d['occurrence_id']}: "
                      f"{'different IGDB' if not same_igdb else 'no shared platform'} (likely different games)")


def merge(c, title, keep, dup, extra_plats):
    k, d = keep["occurrence_id"], dup["occurrence_id"]
    reason = f"Duplicate Work for '{title}' (imported twice); merged into Work {k}"
    print(f"\nMerge '{title}': keep {k} (IGDB {keep['igdb']}, {keep['n_objs']} artifacts) <- {d} (IGDB {dup['igdb']}, {dup['n_objs']} artifacts)")
    for l in c.all("SELECT relation_id, object_id, type_id FROM ca_objects_x_occurrences WHERE occurrence_id = %s", (d,)):
        if c.one("SELECT 1 AS x FROM ca_objects_x_occurrences WHERE occurrence_id = %s AND object_id = %s", (k, l["object_id"])):
            c.log(CID, "ca_objects_x_occurrences", l["relation_id"], "link", "internal (import)", f"object {l['object_id']} -> work {d}", "removed (already linked to survivor)", reason)
            c.execute("DELETE FROM ca_objects_x_occurrences WHERE relation_id = %s", (l["relation_id"],))
        else:
            c.log(CID, "ca_objects_x_occurrences", l["relation_id"], "link", "internal (import)", f"object {l['object_id']} -> work {d}", f"object {l['object_id']} -> work {k}", reason)
            c.execute("UPDATE ca_objects_x_occurrences SET occurrence_id = %s WHERE relation_id = %s", (k, l["relation_id"]))
    have = {r["name"] for r in c.all("SELECT name FROM ca_occurrence_labels WHERE occurrence_id = %s", (k,))}
    for lb in c.all("SELECT label_id, name FROM ca_occurrence_labels WHERE occurrence_id = %s AND is_preferred = 0", (d,)):
        if lb["name"] not in have:
            c.log(CID, "ca_occurrence_labels", k, "nonpreferred_label", "moved", f"on work {d}", lb["name"], reason)
            c.execute("UPDATE ca_occurrence_labels SET occurrence_id = %s WHERE label_id = %s", (k, lb["label_id"]))
    for item in extra_plats:
        a = c.one("""SELECT a.attribute_id FROM ca_attributes a JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id
                     WHERE a.table_num = 67 AND a.row_id = %s AND a.element_id = 27 AND v.item_id = %s AND a.value_source = 'internal'""", (d, item))
        c.log(CID, "ca_attributes", k, "platform", "internal", f"on work {d} (list item {item})", "moved to survivor", reason)
        c.execute("UPDATE ca_attributes SET row_id = %s WHERE attribute_id = %s", (k, a["attribute_id"]))
    if not c.one("""SELECT 1 AS x FROM ca_object_representations_x_occurrences rx JOIN ca_object_representations r
                    ON r.representation_id = rx.representation_id AND r.deleted = 0 WHERE rx.occurrence_id = %s""", (k,)):
        for rx in c.all("SELECT relation_id FROM ca_object_representations_x_occurrences WHERE occurrence_id = %s", (d,)):
            c.log(CID, "ca_object_representations_x_occurrences", rx["relation_id"], "cover_art", "moved", f"work {d}", f"work {k}", reason)
            c.execute("UPDATE ca_object_representations_x_occurrences SET occurrence_id = %s WHERE relation_id = %s", (k, rx["relation_id"]))
    c.log(CID, "ca_occurrences", d, "deleted", "internal (import)", f"0 ('{title}')", "1 (soft delete, merged)", reason)
    c.execute("UPDATE ca_occurrences SET deleted = 1 WHERE occurrence_id = %s", (d,))


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--apply", action="store_true")
    args = ap.parse_args()
    conn = get_connection()
    try:
        c = Changer(conn, args.apply)
        for title, keep, dup, extra in list(candidates(c)):
            merge(c, title, keep, dup, extra)
        c.flush()
    finally:
        conn.close()


if __name__ == "__main__":
    main()
