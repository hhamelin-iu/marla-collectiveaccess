#!/usr/bin/env python3
"""
MARLA catalog sweep fixes (2026-11-03).

One-time, logged data corrections found during the catalog integrity sweep.
Every change to a value with value_source = 'internal' (or to a label / record
that originated from MARLA's own spreadsheets) is written to
logs/internal_data_changes.csv with its before and after value.

Usage:
  python3 sweep_fixes_2026_11.py            # dry run, prints planned changes
  python3 sweep_fixes_2026_11.py --apply    # apply and log
"""

import argparse
import csv
import datetime
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from enrich_catalog import get_connection, purge_work_source_data  # noqa: E402

LOG_DIR = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), "logs")
INTERNAL_LOG = os.path.join(LOG_DIR, "internal_data_changes.csv")
LOG_FIELDS = ["timestamp", "change_id", "table", "row_id", "field", "value_source", "before", "after", "reason"]


class Changer:
    def __init__(self, conn, apply):
        self.conn = conn
        self.apply = apply
        self.rows = []

    def log(self, change_id, table, row_id, field, value_source, before, after, reason):
        self.rows.append({
            "timestamp": datetime.datetime.now().isoformat(timespec="seconds"),
            "change_id": change_id, "table": table, "row_id": row_id, "field": field,
            "value_source": value_source, "before": before, "after": after, "reason": reason,
        })
        print(f"  [{change_id}] {table}#{row_id} {field}: {before!r} -> {after!r}")

    def execute(self, sql, params=()):
        if self.apply:
            with self.conn.cursor() as cur:
                cur.execute(sql, params)

    def one(self, sql, params=()):
        with self.conn.cursor() as cur:
            cur.execute(sql, params)
            return cur.fetchone()

    def all(self, sql, params=()):
        with self.conn.cursor() as cur:
            cur.execute(sql, params)
            return cur.fetchall()

    def flush(self):
        if not self.apply:
            print(f"\nDry run: {len(self.rows)} internal changes planned. Use --apply.")
            return
        self.conn.commit()
        os.makedirs(LOG_DIR, exist_ok=True)
        new_file = not os.path.exists(INTERNAL_LOG)
        with open(INTERNAL_LOG, "a", newline="", encoding="utf-8") as f:
            w = csv.DictWriter(f, fieldnames=LOG_FIELDS)
            if new_file:
                w.writeheader()
            w.writerows(self.rows)
        print(f"\nApplied. {len(self.rows)} internal changes logged to {INTERNAL_LOG}")


def fix_black_and_white_2(c):
    """Title-parsing bug created four Works 'Black & White 2] Game Disc N' (676-679),
    all linked to artifact 2024.12.3. The discs are already component parts of that
    artifact, so one Work is correct."""
    print("\nFIX-01 Black & White 2 duplicate Works")
    cid, keep, drop = "FIX-01", 676, [677, 678, 679]
    lbl = c.one("SELECT label_id, name, name_sort FROM ca_occurrence_labels WHERE occurrence_id=%s AND is_preferred=1", (keep,))
    if not lbl or lbl["name"] == "Black & White 2":
        print("  already fixed")
        return
    reason = "Title-parsing bug in ROMIndex import merged part suffix into Work title; consolidated to one Work"
    c.log(cid, "ca_occurrence_labels", keep, "preferred_label", "internal (import)", lbl["name"], "Black & White 2", reason)
    c.execute("UPDATE ca_occurrence_labels SET name=%s, name_sort=%s WHERE label_id=%s", ("Black & White 2", "black & white 2", lbl["label_id"]))

    desc = c.one("""SELECT v.value_id, v.value_longtext1 FROM ca_attributes a JOIN ca_attribute_values v ON v.attribute_id=a.attribute_id
                    WHERE a.table_num=67 AND a.row_id=%s AND a.element_id=53""", (keep,))
    if desc:
        c.log(cid, "ca_attribute_values", keep, "ip_full_descriptor", "internal", desc["value_longtext1"], "Black & White 2 (Windows)", reason)
        c.execute("UPDATE ca_attribute_values SET value_longtext1=%s WHERE value_id=%s", ("Black & White 2 (Windows)", desc["value_id"]))

    for occ in drop:
        name = c.one("SELECT name FROM ca_occurrence_labels WHERE occurrence_id=%s AND is_preferred=1", (occ,))["name"]
        links = c.all("SELECT relation_id, object_id FROM ca_objects_x_occurrences WHERE occurrence_id=%s", (occ,))
        for l in links:
            c.log(cid, "ca_objects_x_occurrences", l["relation_id"], "link", "internal (import)",
                  f"object {l['object_id']} -> work {occ}", "removed", reason)
        c.execute("DELETE FROM ca_objects_x_occurrences WHERE occurrence_id=%s", (occ,))
        c.log(cid, "ca_occurrences", occ, "deleted", "internal (import)", f"0 ('{name}')", "1 (soft delete)", reason)
        c.execute("UPDATE ca_occurrences SET deleted=1 WHERE occurrence_id=%s", (occ,))


def fix_strategy_guide_enrichment(c):
    """Work 430 is a printed strategy guide (artifact 2024.1.6, type publication_text)
    but carried the Super Mario Odyssey game's IGDB description, dates, companies,
    platforms and box art. External data only; internal values are untouched."""
    print("\nFIX-02 Strategy guide stripped of game metadata (external sources only)")
    purge_work_source_data(c.conn, 430, ["igdb", "steamgriddb", "wikidata"], dry_run=not c.apply)


def fix_disable_multi_platform(c):
    """'Multi-Platform' (list 52 item 277) has zero uses but is still selectable."""
    print("\nFIX-03 Disable legacy 'Multi-Platform' platform term")
    row = c.one("SELECT is_enabled FROM ca_list_items WHERE item_id=277")
    if row and row["is_enabled"]:
        c.log("FIX-03", "ca_list_items", 277, "is_enabled", "internal (taxonomy)", 1, 0,
              "Legacy placeholder term with zero uses; hidden from editor dropdowns")
        c.execute("UPDATE ca_list_items SET is_enabled=0 WHERE item_id=277")
    else:
        print("  already disabled")


def fix_bad_crosswalk_labels(c):
    """Earlier enrichment runs took alternate titles from crosswalk entries that
    resolve to a different edition. These labels were created by automation, not
    staff; they are removed (logged for transparency)."""
    print("\nFIX-04 Remove alternate titles taken from wrong-edition crosswalk entries")
    bad = {
        1136: "Crosswalk for MobyGames 25103 resolves to Twilight Princess HD (Wikidata Q23008476) whose label is the franchise name",
        1069: "Crosswalk for MobyGames 7356 resolves to the 1988 NES Ninja Gaiden; Work is the 2004 Xbox game",
    }
    for label_id, reason in bad.items():
        row = c.one("SELECT occurrence_id, name FROM ca_occurrence_labels WHERE label_id=%s AND is_preferred=0", (label_id,))
        if not row:
            continue
        c.log("FIX-04", "ca_occurrence_labels", row["occurrence_id"], "nonpreferred_label", "automation (crosswalk)", row["name"], "removed", reason)
        c.execute("DELETE FROM ca_occurrence_labels WHERE label_id=%s", (label_id,))


def fix_restore_kamaitachi_title(c):
    """align/enrich automation promoted 'Banshee's Last Cry' (2014 iOS remake title)
    over the lab's own title for the 1994 SNES Kamaitachi no Yoru. The lab title is
    already Latin-alphabet, so the title-alignment invariant still holds."""
    print("\nFIX-05 Restore lab title for Kamaitachi no Yoru (Work 466)")
    pref = c.one("SELECT label_id, name FROM ca_occurrence_labels WHERE occurrence_id=466 AND is_preferred=1")
    lab = c.one("SELECT label_id, name FROM ca_occurrence_labels WHERE occurrence_id=466 AND name='Kamaitachi no Yoru'")
    if not pref or not lab or pref["label_id"] == lab["label_id"]:
        print("  already fixed")
        return
    reason = "Automation promoted a 2014 remake localization title; restored original lab title (crosswalk rejected)"
    c.log("FIX-05", "ca_occurrence_labels", 466, "preferred_label", "internal (restored)", pref["name"], lab["name"], reason)
    c.execute("UPDATE ca_occurrence_labels SET is_preferred=0 WHERE label_id=%s", (pref["label_id"],))
    c.execute("UPDATE ca_occurrence_labels SET is_preferred=1 WHERE label_id=%s", (lab["label_id"],))


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--apply", action="store_true")
    args = ap.parse_args()
    conn = get_connection()
    try:
        c = Changer(conn, args.apply)
        fix_black_and_white_2(c)
        fix_strategy_guide_enrichment(c)
        fix_disable_multi_platform(c)
        fix_bad_crosswalk_labels(c)
        fix_restore_kamaitachi_title(c)
        c.flush()
    finally:
        conn.close()


if __name__ == "__main__":
    main()
