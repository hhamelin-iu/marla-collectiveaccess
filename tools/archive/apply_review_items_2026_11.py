#!/usr/bin/env python3
"""
Applies the curator review list from docs/SWEEP_2026-11-03.md wherever the
correct value can be determined, and marks every touched record "Needs Reviewed"
(workflow status 5, added by add_review_status.php) so a curator can confirm it.

Items that need a physical check (shelf locations, tag state, accession
renumbering) are not touched. Every change is logged with before and after values
to logs/internal_data_changes.csv.

  python3 apply_review_items_2026_11.py           # dry run
  python3 apply_review_items_2026_11.py --apply
"""
import argparse
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from enrich_catalog import get_connection, _compute_date_decimals  # noqa: E402
from sweep_fixes_2026_11 import Changer  # noqa: E402

NEEDS_REVIEWED = 5
EL_PLATFORM, EL_RELEASE_DATE, EL_MOBY = 27, 36, 47
OBJ, OCC = 57, 67
TYPE_GAME_RELEASE = 24


def item_id(c, idno):
    return c.one("SELECT li.item_id FROM ca_list_items li JOIN ca_lists l ON l.list_id = li.list_id AND l.list_code = 'marla_platforms' "
                 "WHERE li.idno = %s AND li.deleted = 0", (idno,))["item_id"]


def attr(c, table_num, row_id, element_id, item=None, value=None):
    sql = ("SELECT a.attribute_id, v.value_id, v.item_id, v.value_longtext1, a.value_source FROM ca_attributes a "
           "JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id WHERE a.table_num = %s AND a.row_id = %s AND a.element_id = %s")
    p = [table_num, row_id, element_id]
    if item is not None:
        sql += " AND v.item_id = %s"; p.append(item)
    if value is not None:
        sql += " AND v.value_longtext1 = %s"; p.append(value)
    return c.one(sql, tuple(p))


def obj_by_idno(c, idno):
    return c.one("SELECT object_id FROM ca_objects WHERE idno = %s AND deleted = 0", (idno,))["object_id"]


def linked_objects(c, occ_id):
    return [r["object_id"] for r in c.all("SELECT x.object_id FROM ca_objects_x_occurrences x JOIN ca_objects o ON o.object_id = x.object_id AND o.deleted = 0 "
                                           "WHERE x.occurrence_id = %s", (occ_id,))]


def label(c, occ_id):
    return c.one("SELECT label_id, name, name_sort FROM ca_occurrence_labels WHERE occurrence_id = %s AND is_preferred = 1", (occ_id,))


class Flags:
    def __init__(self):
        self.objects, self.works = {}, {}

    def obj(self, oid, why): self.objects.setdefault(oid, []).append(why)
    def work(self, wid, why): self.works.setdefault(wid, []).append(why)


def swap_platform(c, f, idno, occ_id, wrong, right, why):
    """Correct the platform recorded on a copy and drop the same wrong value from its Work."""
    cid = "REV-01"
    oid = obj_by_idno(c, idno)
    wrong_id, right_id = item_id(c, wrong), item_id(c, right)
    a = attr(c, OBJ, oid, EL_PLATFORM, item=wrong_id)
    if a:
        c.log(cid, "ca_attributes", oid, f"platform ({idno})", "internal", wrong, right, why)
        c.execute("UPDATE ca_attribute_values SET item_id = %s, value_longtext1 = %s, value_sortable = %s WHERE value_id = %s",
                  (right_id, str(right_id), right.lower(), a["value_id"]))
    w = attr(c, OCC, occ_id, EL_PLATFORM, item=wrong_id)
    if w and w["value_source"] == "internal":
        c.log(cid, "ca_attributes", occ_id, "platform (Work)", "internal", wrong, "removed", why + f"; Work already lists {right}" )
        c.execute("DELETE FROM ca_attribute_values WHERE attribute_id = %s", (w["attribute_id"],))
        c.execute("DELETE FROM ca_attributes WHERE attribute_id = %s", (w["attribute_id"],))
    f.obj(oid, why); f.work(occ_id, why)


def fix_date(c, f, table_num, row_id, label_txt, old, new, why):
    a = attr(c, table_num, row_id, EL_RELEASE_DATE, value=old)
    if not a:
        return
    c.log("REV-02", "ca_attributes", row_id, f"release_date ({label_txt})", "internal", old, new, why)
    d1, d2, sortable = _compute_date_decimals(new)
    c.execute("UPDATE ca_attribute_values SET value_longtext1 = %s, value_decimal1 = %s, value_decimal2 = %s, value_sortable = %s WHERE value_id = %s",
              (new, d1, d2, sortable, a["value_id"]))


def rename(c, f, occ_id, new_name, why, cid="REV-05"):
    lb = label(c, occ_id)
    if lb["name"] == new_name:
        return
    assert new_name.startswith(lb["name"]) , (lb["name"], new_name)
    new_sort = (lb["name_sort"].rstrip() + new_name[len(lb["name"]):].lower())[:255]
    c.log(cid, "ca_occurrence_labels", occ_id, "preferred_label", "internal", lb["name"], new_name, why)
    c.execute("UPDATE ca_occurrence_labels SET name = %s, name_sort = %s WHERE label_id = %s", (new_name, new_sort, lb["label_id"]))
    f.work(occ_id, why)


def retitle_free(c, f, occ_id, new_name, why, cid="REV-05"):
    lb = label(c, occ_id)
    if lb["name"] == new_name:
        return
    c.log(cid, "ca_occurrence_labels", occ_id, "preferred_label", "internal", lb["name"], new_name, why)
    c.execute("UPDATE ca_occurrence_labels SET name = %s, name_sort = %s WHERE label_id = %s", (new_name, new_name.lower(), lb["label_id"]))
    f.work(occ_id, why)


def fix_moby(c, f, occ_id, old, new, why):
    for table_num, rid in [(OCC, occ_id)] + [(OBJ, o) for o in linked_objects(c, occ_id)]:
        a = attr(c, table_num, rid, EL_MOBY, value=old)
        if not a:
            continue
        c.log("REV-04", "ca_attributes", rid, "mobygames_id" + ("" if table_num == OCC else " (artifact)"), "internal", old, new, why)
        c.execute("UPDATE ca_attribute_values SET value_longtext1 = %s, value_sortable = %s WHERE value_id = %s", (new, new, a["value_id"]))
        (f.work if table_num == OCC else f.obj)(rid, why)


def apply_status(c, f):
    for table, rows in (("ca_objects", f.objects), ("ca_occurrences", f.works)):
        pk = "object_id" if table == "ca_objects" else "occurrence_id"
        for rid, reasons in sorted(rows.items()):
            before = c.one(f"SELECT status FROM {table} WHERE {pk} = %s", (rid,))["status"]
            if before == NEEDS_REVIEWED:
                continue
            c.log("REV-06", table, rid, "workflow status", "internal", before, "5 (Needs Reviewed)", "; ".join(dict.fromkeys(reasons)))
            c.execute(f"UPDATE {table} SET status = %s WHERE {pk} = %s", (NEEDS_REVIEWED, rid))


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--apply", action="store_true")
    args = ap.parse_args()
    conn = get_connection()
    try:
        c, f = Changer(conn, args.apply), Flags()

        print("\nREV-01 Platform recorded on the copy does not match the game")
        swap_platform(c, f, "0.1.323", 266, "SNES", "Wii", "Sonic and the Secret Rings is a Wii game; SNES was a data-entry error")
        swap_platform(c, f, "2024.8.103", 559, "Xbox 360", "PlayStation 3", "The 2012 Twisted Metal is PlayStation 3 only")

        print("\nREV-02 Release date typo")
        why = "IGDB gives 2005-09-20 for Ninja Gaiden Black; the lab's 2025-09-20 is a one-digit typo"
        fix_date(c, f, OCC, 1052, "Work", "2025-09-20", "2005-09-20", why)
        fix_date(c, f, OBJ, obj_by_idno(c, "2026.1.1"), "artifact 2026.1.1", "2025-09-20", "2005-09-20", why)
        f.work(1052, why); f.obj(obj_by_idno(c, "2026.1.1"), why)

        print("\nREV-03 Oblivion 5th Anniversary Edition typed as merchandise")
        oid = obj_by_idno(c, "2024.8.4")
        t = c.one("SELECT type_id FROM ca_objects WHERE object_id = %s", (oid,))["type_id"]
        if t != TYPE_GAME_RELEASE:
            why = "A PlayStation 3 game edition, not promotional merchandise"
            c.log("REV-03", "ca_objects", oid, "type", "internal", "Promotional / Ephemera / Merch (29)", "Video Game Release (24)", why)
            c.execute("UPDATE ca_objects SET type_id = %s WHERE object_id = %s", (TYPE_GAME_RELEASE, oid))
            f.obj(oid, why)

        print("\nREV-04 MobyGames IDs that point at a different game (other 7 flagged items checked: the lab's ID is correct)")
        fix_moby(c, f, 61, "1839", "247270", "1839 is Double Dragon Advance (GBA); the lab owns the NES game, MobyGames 247270")
        fix_moby(c, f, 166, "7356", "16619", "7356 is the 1988 NES Ninja Gaiden; the lab owns the 2004 Xbox game, MobyGames 16619")

        print("\nREV-05 Works that shared an identical title")
        rename(c, f, 154, "NBA Jam (2003)", "Distinguish from the 1993 NBA Jam (Work 1054)")
        rename(c, f, 1054, "NBA Jam (1993)", "Distinguish from the 2003 NBA Jam (Work 154)")
        rename(c, f, 543, "Jeopardy! (2012)", "Distinguish from the 1998 Jeopardy! (Work 1055)")
        rename(c, f, 1055, "Jeopardy! (1998)", "Distinguish from the 2012 Jeopardy! (Work 543)")
        rename(c, f, 507, "Mario Power Tennis (2004)", "Distinguish GameCube original from the 2009 Wii release (Work 991)")
        rename(c, f, 991, "Mario Power Tennis (2009)", "Distinguish Wii release from the 2004 GameCube original (Work 507)")
        rename(c, f, 470, "The Elder Scrolls IV: Oblivion (5th Anniversary Edition)", "Edition named on the lab's PS3 copy; distinguishes it from Work 307")
        retitle_free(c, f, 92, "Half-Life 2: Episode One", "Work 92 holds artifact 0.1.115 'Half-Life 2: Episode One' (IGDB 338); its title duplicated Work 91 in error")

        print("\nREV-06 Items that need a curator decision but have no determinable change: flag only")
        f.obj(obj_by_idno(c, "2024.8.21"), "Lab records PlayStation; MobyGames lists Xbox 360 and Wii U only. Check the copy")
        f.work(484, "Lab records PlayStation; MobyGames lists Xbox 360 and Wii U only. Check the copy")
        f.work(931, "Candidate IGDB 125317 'Super Smash' has no platform or date; not applied")
        for r in c.all("""SELECT o.object_id FROM ca_objects o JOIN ca_object_labels l ON l.object_id = o.object_id AND l.is_preferred = 1
                          JOIN ca_list_items t ON t.item_id = o.type_id AND t.idno = 'game_release'
                          WHERE o.deleted = 0 AND o.parent_id IS NULL AND l.name REGEXP '\\\\] *(Game )?(Box|Disc|Cart|Manual|Case|Play Disc)'"""):
            f.obj(r["object_id"], "Titled as a part; decide whether it is a standalone holding or a component of another artifact")
        for wid in (253, 391, 860, 940):
            f.work(wid, "IGDB metadata and art newly added by enrichment; confirm the match")

        apply_status(c, f)
        print(f"\nFlagged Needs Reviewed: {len(f.objects)} artifacts, {len(f.works)} Works")
        c.flush()
    finally:
        conn.close()


if __name__ == "__main__":
    main()
