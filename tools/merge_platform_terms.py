#!/usr/bin/env python3
"""
Merge one marla_platforms term into another (e.g. Windows into PC).

    python3 tools/merge_platform_terms.py --from Windows --into PC            # dry run
    python3 tools/merge_platform_terms.py --from Windows --into PC --apply
    python3 tools/merge_platform_terms.py --into PC --label Windows --apply   # relabel only

The surviving term keeps its code (idno). Search indexes a term's code as well as its label, so
merging Windows into PC and labelling the result "Windows" leaves "PC" findable too.

For every value of a platform list element (Platform, and a station install's Platform):
  - if the same record already has the target term, the duplicate value is removed;
  - otherwise the value is pointed at the target term (its value_source is kept).
Then the merged term is disabled, so lint_catalog.py TAX-02 flags any value that comes back.
Every change is logged to logs/internal_data_changes.csv. Afterwards, reindex the changed
records (tools/reindex_rows.php, which this script prints the command for).
"""
import argparse
import sys

from marla_db import Changer, get_connection

LIST_CODE = "marla_platforms"


def term(ch, label_or_idno):
    r = ch.one("""
        SELECT li.item_id, li.idno, ll.name_singular, li.is_enabled FROM ca_list_items li
        JOIN ca_lists l ON l.list_id = li.list_id AND l.list_code = %s
        JOIN ca_list_item_labels ll ON ll.item_id = li.item_id AND ll.is_preferred = 1
        WHERE li.deleted = 0 AND (li.idno = %s OR ll.name_singular = %s) LIMIT 1""", (LIST_CODE, label_or_idno, label_or_idno))
    if not r:
        sys.exit(f"No {LIST_CODE} term '{label_or_idno}'")
    return r


def main():
    ap = argparse.ArgumentParser(description=__doc__.split("\n\n")[0])
    ap.add_argument("--from", dest="src")
    ap.add_argument("--into", dest="dst", required=True)
    ap.add_argument("--label", help="new label for the surviving term")
    ap.add_argument("--apply", action="store_true")
    ap.add_argument("--change-id", default="PLAT-MERGE")
    args = ap.parse_args()

    conn = get_connection()
    ch = Changer(conn, args.apply)
    dst = term(ch, args.dst)
    if args.label and (args.label != dst["name_singular"] or ch.one("SELECT 1 AS x FROM ca_attribute_values WHERE item_id = %s AND value_sortable <> %s LIMIT 1", (dst["item_id"], args.label.lower()))):
        ch.log(args.change_id, "ca_list_item_labels", dst["item_id"], "name_singular", "internal", dst["name_singular"], args.label, f"Platform term {dst['idno']} relabelled {args.label}")
        ch.execute("UPDATE ca_list_item_labels SET name_singular = %s, name_plural = %s, name_sort = %s WHERE item_id = %s AND is_preferred = 1",
                   (args.label, args.label, args.label, dst["item_id"]))
        # Values sort by the term's label; keep their sort key in step (derived, so one log row).
        n = ch.one("SELECT COUNT(*) AS n FROM ca_attribute_values WHERE item_id = %s", (dst["item_id"],))["n"]
        ch.log(args.change_id, "ca_attribute_values", f"item {dst['item_id']} ({n} values)", "value_sortable", "derived", dst["name_singular"].lower(), args.label.lower(), "Sort key follows the relabelled term")
        ch.execute("UPDATE ca_attribute_values SET value_sortable = %s WHERE item_id = %s", (args.label.lower(), dst["item_id"]))
    if not args.src:
        ch.flush()
        return
    src = term(ch, args.src)
    if src["item_id"] == dst["item_id"]:
        sys.exit("Same term")
    reason = f"Merged duplicate platform term {src['name_singular']} into {dst['name_singular']}"
    dst_sortable = (args.label or dst["name_singular"]).lower()

    vals = ch.all("""
        SELECT v.value_id, v.attribute_id, v.element_id, a.table_num, a.row_id, a.value_source, a.element_id AS attr_element, me.element_code
        FROM ca_attribute_values v
        JOIN ca_attributes a ON a.attribute_id = v.attribute_id
        JOIN ca_metadata_elements me ON me.element_id = v.element_id
        WHERE v.item_id = %s ORDER BY a.table_num, a.row_id""", (src["item_id"],))
    tables = {57: "ca_objects", 67: "ca_occurrences"}
    touched = {}
    for v in vals:
        table = tables.get(v["table_num"], str(v["table_num"]))
        has_dst = ch.one("""
            SELECT 1 AS x FROM ca_attribute_values v2 JOIN ca_attributes a2 ON a2.attribute_id = v2.attribute_id
            WHERE a2.table_num = %s AND a2.row_id = %s AND v2.element_id = %s AND v2.item_id = %s
              AND a2.element_id = %s LIMIT 1""",
            (v["table_num"], v["row_id"], v["element_id"], dst["item_id"], v["attr_element"]))
        if has_dst and v["attr_element"] == v["element_id"]:
            # A plain (uncontained) platform value that duplicates one already there: remove it.
            ch.log(args.change_id, table, v["row_id"], v["element_code"], v["value_source"] or "", src["name_singular"], f"(removed; already {dst['name_singular']})", reason)
            ch.execute("DELETE FROM ca_attribute_values WHERE attribute_id = %s", (v["attribute_id"],))
            ch.execute("DELETE FROM ca_attributes WHERE attribute_id = %s", (v["attribute_id"],))
        else:
            ch.log(args.change_id, table, v["row_id"], v["element_code"], v["value_source"] or "", src["name_singular"], dst["name_singular"], reason)
            ch.execute("UPDATE ca_attribute_values SET item_id = %s, value_longtext1 = %s, value_sortable = %s WHERE value_id = %s",
                       (dst["item_id"], str(dst["item_id"]), dst_sortable, v["value_id"]))
        touched.setdefault(table, set()).add(v["row_id"])

    if src["is_enabled"]:
        ch.log(args.change_id, "ca_list_items", src["item_id"], "is_enabled", "internal", "1", "0", reason)
        ch.execute("UPDATE ca_list_items SET is_enabled = 0 WHERE item_id = %s", (src["item_id"],))

    print(f"\n{len(vals)} values: {sum(len(s) for s in touched.values())} records ({', '.join(f'{t}: {len(s)}' for t, s in touched.items())})")
    ch.flush()
    if args.apply and touched:
        for t, ids in touched.items():
            print(f"Reindex: php tools/reindex_rows.php {t} {','.join(map(str, sorted(ids)))}  (in the container, see the script)")


if __name__ == "__main__":
    main()
