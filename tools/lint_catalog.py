#!/usr/bin/env python3
"""
MARLA catalog data linter.

Read-only integrity and curation-backlog checks for the CollectiveAccess database.

  python3 lint_catalog.py                 # summary table
  python3 lint_catalog.py --details out/  # also write one CSV per failing check
  python3 lint_catalog.py --strict        # exit 1 on WARN as well as ERROR

Severity:
  ERROR  relational damage or data that is wrong (fix now)
  WARN   curation backlog (missing location, legacy accession number, ...)
  INFO   counts worth tracking over time
"""

import argparse
import csv
import json
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from marla_db import get_connection  # noqa: E402
from enrich_catalog import PLATFORM_ERAS  # noqa: E402

ALLOWLIST_PATH = os.path.join(os.path.dirname(os.path.abspath(__file__)), "lint_allowlist.json")
GAME_TYPES = ("game_release", "tabletop_game")
PART_TYPES = ("part_a_content", "part_b_box", "part_c_manual", "part_d_ephemera", "part_e_peripheral", "part_f_bonus")

CHECKS = []


def check(code, severity, description):
    def wrap(fn):
        CHECKS.append((code, severity, description, fn))
        return fn
    return wrap


def rows(conn, sql, params=()):
    with conn.cursor() as cur:
        cur.execute(sql, params)
        return cur.fetchall()


# --- Relational integrity -------------------------------------------------

@check("REL-01", "ERROR", "Attributes pointing at missing objects or Works")
def orphan_attributes(conn):
    return rows(conn, """
        SELECT a.attribute_id, a.table_num, a.row_id FROM ca_attributes a
        WHERE (a.table_num = 57 AND NOT EXISTS (SELECT 1 FROM ca_objects o WHERE o.object_id = a.row_id))
           OR (a.table_num = 67 AND NOT EXISTS (SELECT 1 FROM ca_occurrences o WHERE o.occurrence_id = a.row_id))""")


@check("REL-02", "ERROR", "List-type values referencing missing or deleted list items")
def bad_list_values(conn):
    return rows(conn, """
        SELECT v.value_id, me.element_code, v.item_id FROM ca_attribute_values v
        JOIN ca_metadata_elements me ON me.element_id = v.element_id AND me.datatype = 3
        LEFT JOIN ca_list_items li ON li.item_id = v.item_id
        WHERE li.item_id IS NULL OR li.deleted = 1""")


@check("REL-03", "ERROR", "Component parts whose parent is missing or deleted")
def broken_parents(conn):
    return rows(conn, """
        SELECT c.object_id, c.idno, c.parent_id FROM ca_objects c
        LEFT JOIN ca_objects p ON p.object_id = c.parent_id
        WHERE c.deleted = 0 AND c.parent_id IS NOT NULL AND (p.object_id IS NULL OR p.deleted = 1)""")


@check("REL-04", "ERROR", "Duplicate accession numbers")
def duplicate_idnos(conn):
    return rows(conn, """
        SELECT idno, count(*) AS n, group_concat(object_id) AS object_ids FROM ca_objects
        WHERE deleted = 0 GROUP BY idno HAVING count(*) > 1""")


@check("REL-05", "WARN", "Top-level game / tabletop artifacts with no linked Work")
def objects_without_work(conn):
    ph = ",".join(["%s"] * len(GAME_TYPES))
    return rows(conn, f"""
        SELECT o.object_id, o.idno, l.name FROM ca_objects o
        JOIN ca_list_items t ON t.item_id = o.type_id
        LEFT JOIN ca_object_labels l ON l.object_id = o.object_id AND l.is_preferred = 1
        WHERE o.deleted = 0 AND o.parent_id IS NULL AND t.idno IN ({ph})
          AND NOT EXISTS (SELECT 1 FROM ca_objects_x_occurrences x WHERE x.object_id = o.object_id)""", GAME_TYPES)


# Work kinds (tools/setup_work_kinds.php). Which kinds fit a copy of each artifact type:
# content is "contained" by its copies; product models (CIDOC CRM E99) have copies that are
# "an example of" them.
PRODUCT_KINDS = ("hardware_product", "accessory_product", "merch_product")
KINDS_FOR_ARTIFACT = {
    "game_release": {"software_ip", "software_package"},
    "part_a_content": {"software_ip", "software_package"},
    "tabletop_game": {"tabletop_work"},
    "publication_text": {"publication_work"},
    "hardware_console": {"hardware_product"},
    "hardware_peripheral": {"accessory_product", "hardware_product"},
    "promotional_merch": {"merch_product", "film_work", "audio_work", "publication_work"},
    "lab_equipment": {"hardware_product", "accessory_product"},
}


@check("WRK-01", "ERROR", "Artifact-Work links of the wrong type (a model's copy should be 'is an example of'; content's copy 'contains')")
def wrong_link_type(conn):
    ph = ",".join(["%s"] * len(PRODUCT_KINDS))
    return rows(conn, f"""
        SELECT x.relation_id, o.idno, w.occurrence_id, k.idno AS kind, rt.type_code FROM ca_objects_x_occurrences x
        JOIN ca_objects o ON o.object_id = x.object_id AND o.deleted = 0
        JOIN ca_occurrences w ON w.occurrence_id = x.occurrence_id AND w.deleted = 0
        JOIN ca_list_items k ON k.item_id = w.type_id
        JOIN ca_relationship_types rt ON rt.type_id = x.type_id
        WHERE (k.idno IN ({ph}) AND rt.type_code <> 'example_of')
           OR (k.idno NOT IN ({ph}) AND rt.type_code = 'example_of')""", PRODUCT_KINDS + PRODUCT_KINDS)


@check("WRK-02", "WARN", "Works whose kind fits none of their copies (e.g. a Video game held only on a controller)")
def kind_mismatch(conn):
    data = rows(conn, """
        SELECT w.occurrence_id, l.name, k.idno AS kind, GROUP_CONCAT(DISTINCT t.idno) AS artifact_types
        FROM ca_occurrences w
        JOIN ca_list_items k ON k.item_id = w.type_id
        LEFT JOIN ca_occurrence_labels l ON l.occurrence_id = w.occurrence_id AND l.is_preferred = 1
        JOIN ca_objects_x_occurrences x ON x.occurrence_id = w.occurrence_id
        JOIN ca_objects o ON o.object_id = x.object_id AND o.deleted = 0
        JOIN ca_list_items t ON t.item_id = o.type_id
        WHERE w.deleted = 0 GROUP BY w.occurrence_id, l.name, k.idno""")
    return [r for r in data
            if not any(r["kind"] in KINDS_FOR_ARTIFACT.get(t, {r["kind"]}) for t in r["artifact_types"].split(","))]


@check("WRK-03", "WARN", "Consoles, accessories and merchandise with no model Work (how many of this model do we hold?)")
def products_without_model(conn):
    return rows(conn, """
        SELECT o.object_id, o.idno, l.name, t.idno AS type FROM ca_objects o
        JOIN ca_list_items t ON t.item_id = o.type_id
        LEFT JOIN ca_object_labels l ON l.object_id = o.object_id AND l.is_preferred = 1
        WHERE o.deleted = 0 AND o.parent_id IS NULL
          AND t.idno IN ('hardware_console', 'hardware_peripheral', 'promotional_merch')
          -- one-off student work is a unique artifact, not a manufactured model
          AND NOT EXISTS (SELECT 1 FROM ca_attributes ca JOIN ca_attribute_values cv ON cv.attribute_id = ca.attribute_id
                          JOIN ca_list_items ci ON ci.item_id = cv.item_id AND ci.idno = 'Student Work'
                          WHERE ca.table_num = 57 AND ca.row_id = o.object_id AND ca.element_id = 28)
          AND NOT EXISTS (SELECT 1 FROM ca_objects_x_occurrences x JOIN ca_occurrences w ON w.occurrence_id = x.occurrence_id AND w.deleted = 0
                          WHERE x.object_id = o.object_id)""")


@check("REL-06", "WARN", "Ghost Works: no physical artifact linked (directly or via compilation)")
def ghost_works(conn):
    return rows(conn, """
        SELECT w.occurrence_id, w.idno, l.name FROM ca_occurrences w
        LEFT JOIN ca_occurrence_labels l ON l.occurrence_id = w.occurrence_id AND l.is_preferred = 1
        WHERE w.deleted = 0
          AND NOT EXISTS (
              SELECT 1 FROM ca_objects_x_occurrences x JOIN ca_objects o ON o.object_id = x.object_id AND o.deleted = 0
              WHERE x.occurrence_id = w.occurrence_id)
          AND NOT EXISTS (
              SELECT 1 FROM ca_occurrences_x_occurrences oxo
              JOIN ca_relationship_types rt ON rt.type_id = oxo.type_id AND rt.type_code = 'package_contains_work'
              JOIN ca_occurrences pkg ON pkg.occurrence_id = oxo.occurrence_left_id AND pkg.deleted = 0
              JOIN ca_objects_x_occurrences px ON px.occurrence_id = pkg.occurrence_id
              JOIN ca_objects po ON po.object_id = px.object_id AND po.deleted = 0
              WHERE oxo.occurrence_right_id = w.occurrence_id)""")


@check("REL-07", "WARN", "Works linked only to deleted artifacts, or links to deleted Works")
def links_to_deleted(conn):
    return rows(conn, """
        SELECT x.relation_id, x.object_id, x.occurrence_id FROM ca_objects_x_occurrences x
        JOIN ca_objects o ON o.object_id = x.object_id JOIN ca_occurrences w ON w.occurrence_id = x.occurrence_id
        WHERE o.deleted = 1 OR w.deleted = 1""")


@check("REL-08", "WARN", "Works sharing an identical preferred title (duplicate import, or different games needing a disambiguated title)")
def duplicate_work_titles(conn):
    # A model and the game it plays may share a name (a handheld "Klondike Solitaire" and its game),
    # so content and product Works are compared only among themselves.
    ph = ",".join(["%s"] * len(PRODUCT_KINDS))
    return rows(conn, f"""
        SELECT l.name, count(*) AS n, group_concat(w.occurrence_id ORDER BY w.occurrence_id) AS occurrence_ids
        FROM ca_occurrence_labels l JOIN ca_occurrences w ON w.occurrence_id = l.occurrence_id AND w.deleted = 0
        JOIN ca_list_items k ON k.item_id = w.type_id
        WHERE l.is_preferred = 1 GROUP BY l.name, (k.idno IN ({ph})) HAVING count(*) > 1""", PRODUCT_KINDS)


# --- Titles & taxonomy ----------------------------------------------------

@check("TTL-01", "ERROR", "Work preferred titles containing bracket part syntax ('X] Disc 2')")
def bracket_work_titles(conn):
    return rows(conn, """
        SELECT l.occurrence_id, l.name FROM ca_occurrence_labels l JOIN ca_occurrences w ON w.occurrence_id = l.occurrence_id
        WHERE w.deleted = 0 AND l.is_preferred = 1 AND (l.name LIKE '%%]%%' OR l.name LIKE '%%[%%')""")


@check("TTL-02", "ERROR", "Works whose preferred title is CJK (should be an alternate label)")
def cjk_work_titles(conn):
    return rows(conn, """
        SELECT l.occurrence_id, l.name FROM ca_occurrence_labels l JOIN ca_occurrences w ON w.occurrence_id = l.occurrence_id
        WHERE w.deleted = 0 AND l.is_preferred = 1 AND l.name REGEXP '[\\\\x{3040}-\\\\x{30FF}\\\\x{4E00}-\\\\x{9FFF}]'""")


@check("TTL-03", "WARN", "Top-level releases titled as a part ('[X] Game Box', 'Disc 2'): nest as components?")
def releases_titled_as_parts(conn):
    return rows(conn, """
        SELECT o.object_id, o.idno, l.name FROM ca_objects o
        JOIN ca_object_labels l ON l.object_id = o.object_id AND l.is_preferred = 1
        JOIN ca_list_items t ON t.item_id = o.type_id AND t.idno = 'game_release'
        WHERE o.deleted = 0 AND o.parent_id IS NULL
          AND l.name REGEXP '\\\\] *(Game )?(Box|Disc|Cart|Manual|Case|Play Disc)'""")


@check("TAX-01", "ERROR", "Legacy codes (VG, BG, Multi-Platform) in text values")
def legacy_codes(conn):
    return rows(conn, """
        SELECT a.table_num, a.row_id, me.element_code, left(v.value_longtext1, 80) AS value
        FROM ca_attribute_values v JOIN ca_attributes a ON a.attribute_id = v.attribute_id
        JOIN ca_metadata_elements me ON me.element_id = v.element_id
        WHERE me.datatype = 1 AND v.value_longtext1 REGEXP '(^|[^A-Za-z])(VG|BG|Multi-Platform)([^A-Za-z]|$)'""")


@check("TAX-02", "ERROR", "Values using a disabled list term (e.g. Multi-Platform)")
def disabled_terms_in_use(conn):
    return rows(conn, """
        SELECT a.table_num, a.row_id, me.element_code, li.idno FROM ca_attribute_values v
        JOIN ca_attributes a ON a.attribute_id = v.attribute_id
        JOIN ca_metadata_elements me ON me.element_id = v.element_id
        JOIN ca_list_items li ON li.item_id = v.item_id
        WHERE li.is_enabled = 0 AND li.parent_id IS NOT NULL""")


@check("TAX-03", "WARN", "Artifacts with no classification")
def unclassified(conn):
    return rows(conn, """
        SELECT o.object_id, o.idno FROM ca_objects o WHERE o.deleted = 0 AND NOT EXISTS (
            SELECT 1 FROM ca_attributes a JOIN ca_metadata_elements me ON me.element_id = a.element_id AND me.element_code = 'marla_classification'
            WHERE a.table_num = 57 AND a.row_id = o.object_id)""")


# --- Enrichment fidelity --------------------------------------------------

@check("ENR-01", "ERROR", "Non-game artifacts (guides, merch, hardware) whose only Work carries an IGDB match")
def non_games_with_igdb(conn):
    return rows(conn, """
        SELECT w.occurrence_id, wl.name FROM ca_occurrences w
        JOIN ca_occurrence_labels wl ON wl.occurrence_id = w.occurrence_id AND wl.is_preferred = 1
        WHERE w.deleted = 0
          AND EXISTS (SELECT 1 FROM ca_attributes a JOIN ca_metadata_elements me ON me.element_id = a.element_id AND me.element_code = 'igdb_id'
                      WHERE a.table_num = 67 AND a.row_id = w.occurrence_id)
          AND EXISTS (SELECT 1 FROM ca_objects_x_occurrences x JOIN ca_objects o ON o.object_id = x.object_id AND o.deleted = 0 WHERE x.occurrence_id = w.occurrence_id)
          AND NOT EXISTS (SELECT 1 FROM ca_objects_x_occurrences x JOIN ca_objects o ON o.object_id = x.object_id AND o.deleted = 0
                          JOIN ca_list_items t ON t.item_id = o.type_id
                          WHERE x.occurrence_id = w.occurrence_id AND t.idno IN ('game_release', 'part_a_content'))""")


@check("ENR-02", "WARN", "Work release year after the owned platform's market years (possible remake match or wrong platform)")
def era_mismatch(conn):
    data = rows(conn, """
        SELECT o.idno, ol.name AS artifact, li.idno AS platform, wl.name AS work, floor(v.value_decimal1) AS work_year,
               ra.value_source AS date_source, x.occurrence_id
        FROM ca_objects o JOIN ca_object_labels ol ON ol.object_id = o.object_id AND ol.is_preferred = 1
        JOIN ca_objects_x_occurrences x ON x.object_id = o.object_id
        JOIN ca_occurrences w ON w.occurrence_id = x.occurrence_id AND w.deleted = 0
        JOIN ca_occurrence_labels wl ON wl.occurrence_id = x.occurrence_id AND wl.is_preferred = 1
        JOIN ca_attributes a ON a.table_num = 57 AND a.row_id = o.object_id
        JOIN ca_metadata_elements me ON me.element_id = a.element_id AND me.element_code = 'platform'
        JOIN ca_attribute_values pv ON pv.attribute_id = a.attribute_id JOIN ca_list_items li ON li.item_id = pv.item_id
        JOIN ca_attributes ra ON ra.table_num = 67 AND ra.row_id = x.occurrence_id
        JOIN ca_metadata_elements rme ON rme.element_id = ra.element_id AND rme.element_code = 'release_date'
        JOIN ca_attribute_values v ON v.attribute_id = ra.attribute_id
        WHERE o.deleted = 0""")
    out = []
    for r in data:
        era = PLATFORM_ERAS.get((r["platform"] or "").lower())
        if era and r["work_year"] and int(r["work_year"]) > era[1] + 2:
            r["platform_era"] = f"{era[0]}-{era[1]}"
            out.append(r)
    return out


# --- Physical inventory ---------------------------------------------------

@check("INV-01", "WARN", "Accession numbers not in YEAR.LOT.ITEM form (0.1.N, TXT.1.N, ...)")
def invalid_accession(conn):
    return rows(conn, """
        SELECT o.object_id, o.idno, t.idno AS type FROM ca_objects o JOIN ca_list_items t ON t.item_id = o.type_id
        WHERE o.deleted = 0 AND o.idno NOT REGEXP '^[12][0-9]{3}[.][0-9]+[.][0-9]+([A-Z][0-9]+)?$'""")


@check("INV-02", "WARN", "Top-level artifacts with no storage location")
def no_location(conn):
    return rows(conn, """
        SELECT o.object_id, o.idno, t.idno AS type FROM ca_objects o JOIN ca_list_items t ON t.item_id = o.type_id
        WHERE o.deleted = 0 AND o.parent_id IS NULL AND t.idno <> 'lab_equipment'
          AND NOT EXISTS (SELECT 1 FROM ca_objects_x_storage_locations x WHERE x.object_id = o.object_id)""")


@check("INV-03", "WARN", "Artifacts located only at room level (MRL / BKR), not a shelf or tote")
def room_level_location(conn):
    return rows(conn, """
        SELECT o.object_id, o.idno, sl.idno AS location FROM ca_objects o
        JOIN ca_objects_x_storage_locations x ON x.object_id = o.object_id
        JOIN ca_storage_locations sl ON sl.location_id = x.location_id
        WHERE o.deleted = 0 AND sl.idno IN ('MRL', 'BKR', 'ETL', 'BOX')""")


@check("INV-04", "INFO", "Re-tag backlog: legacy 'Old' tag affixed, needs re-tagging")
def tag_conflict(conn):
    return rows(conn, """
        SELECT o.object_id, o.idno, l2.name_singular AS tag_status FROM ca_objects o
        JOIN ca_attributes a1 ON a1.table_num = 57 AND a1.row_id = o.object_id
        JOIN ca_metadata_elements m1 ON m1.element_id = a1.element_id AND m1.element_code = 'tagged_flag'
        JOIN ca_attribute_values v1 ON v1.attribute_id = a1.attribute_id
        JOIN ca_list_item_labels l1 ON l1.item_id = v1.item_id AND l1.is_preferred = 1
        JOIN ca_attributes a2 ON a2.table_num = 57 AND a2.row_id = o.object_id
        JOIN ca_metadata_elements m2 ON m2.element_id = a2.element_id AND m2.element_code = 'tag_status'
        JOIN ca_attribute_values v2 ON v2.attribute_id = a2.attribute_id
        JOIN ca_list_item_labels l2 ON l2.item_id = v2.item_id AND l2.is_preferred = 1
        WHERE o.deleted = 0 AND l1.name_singular = 'Yes' AND l2.name_singular LIKE '%%Needs Re-tag%%'""")


@check("INV-07", "INFO", "Artifacts recorded as untagged (includes ~690 blank spreadsheet values imported as No)")
def needs_label(conn):
    return rows(conn, """
        SELECT o.object_id, o.idno FROM ca_objects o
        JOIN ca_attributes a ON a.table_num = 57 AND a.row_id = o.object_id
        JOIN ca_metadata_elements me ON me.element_id = a.element_id AND me.element_code = 'tagged_flag'
        JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id
        JOIN ca_list_item_labels l ON l.item_id = v.item_id AND l.is_preferred = 1
        WHERE o.deleted = 0 AND l.name_singular = 'No'""")


@check("INV-08", "INFO", "Records marked Needs Reviewed (workflow status 5) awaiting a curator")
def needs_reviewed(conn):
    return rows(conn, """
        SELECT 'artifact' AS kind, o.object_id AS record_id, o.idno FROM ca_objects o WHERE o.deleted = 0 AND o.status = 5
        UNION ALL
        SELECT 'work', w.occurrence_id, w.idno FROM ca_occurrences w WHERE w.deleted = 0 AND w.status = 5""")


@check("INV-05", "INFO", "Artifacts with condition 'Untested / Needs Inspection'")
def untested(conn):
    return rows(conn, """
        SELECT o.object_id, o.idno FROM ca_objects o
        JOIN ca_attributes a ON a.table_num = 57 AND a.row_id = o.object_id
        JOIN ca_metadata_elements me ON me.element_id = a.element_id AND me.element_code = 'condition_grade'
        JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id
        JOIN ca_list_item_labels l ON l.item_id = v.item_id AND l.is_preferred = 1
        WHERE o.deleted = 0 AND l.name_singular LIKE 'Untested%%'""")


@check("INV-06", "INFO", "Works without cover artwork")
def no_artwork(conn):
    return rows(conn, """
        SELECT w.occurrence_id, l.name FROM ca_occurrences w
        LEFT JOIN ca_occurrence_labels l ON l.occurrence_id = w.occurrence_id AND l.is_preferred = 1
        WHERE w.deleted = 0 AND NOT EXISTS (
            SELECT 1 FROM ca_object_representations_x_occurrences rx
            JOIN ca_object_representations r ON r.representation_id = rx.representation_id AND r.deleted = 0
            WHERE rx.occurrence_id = w.occurrence_id)""")


def main():
    ap = argparse.ArgumentParser(description="MARLA catalog data linter")
    ap.add_argument("--details", metavar="DIR", help="Write one CSV per non-empty check into DIR")
    ap.add_argument("--strict", action="store_true", help="Exit non-zero on WARN as well as ERROR")
    args = ap.parse_args()

    allow = {}
    if os.path.exists(ALLOWLIST_PATH):
        with open(ALLOWLIST_PATH, encoding="utf-8") as f:
            allow = json.load(f)

    def reviewed(code, row):
        for col, vals in allow.get(code, {}).items():
            if not col.startswith("_") and isinstance(vals, list) and row.get(col) in vals:
                return True
        return False

    conn = get_connection()
    worst = 0
    try:
        print(f"{'CHECK':<8} {'LEVEL':<6} {'COUNT':>6}  DESCRIPTION")
        for code, severity, desc, fn in CHECKS:
            result = [r for r in fn(conn) if not reviewed(code, r)]
            n = len(result)
            print(f"{code:<8} {severity:<6} {n:>6}  {desc}")
            if n and severity == "ERROR":
                worst = max(worst, 2)
            elif n and severity == "WARN":
                worst = max(worst, 1)
            if args.details and n:
                os.makedirs(args.details, exist_ok=True)
                with open(os.path.join(args.details, f"{code}.csv"), "w", newline="", encoding="utf-8") as f:
                    w = csv.DictWriter(f, fieldnames=list(result[0].keys()))
                    w.writeheader()
                    w.writerows(result)
    finally:
        conn.close()

    if worst == 2 or (worst == 1 and args.strict):
        sys.exit(1)


if __name__ == "__main__":
    main()
