#!/usr/bin/env python3
"""
Sort existing Works into kinds (2026-12-03). Run tools/setup_work_kinds.php --apply first.

    python3 tools/assign_work_kinds.py [--apply]

Until now every Work was type software_ip, so a candy tin, a controller and a game all looked
alike. A Work's kind follows from what the lab holds of it:

  held on a Game Release or a content part,
  inside a compilation, or not held at all       -> Video game (stays software_ip)
  only Tabletop Game artifacts                   -> Tabletop game
  only Publication artifacts                     -> Book or publication
  only merch tagged Film                         -> Film or video
  only merch tagged Audio                        -> Audio
  only other merch                               -> Merchandise
  only consoles                                  -> Hardware or system
  only peripherals                               -> Accessory

The last three are product models (CIDOC CRM E99 Product Type). Their copies are linked with
"is an example of" rather than "contains". Unclear cases get the likeliest kind, and their artifacts
are set to Needs Reviewed so a person checks them:
  - tabletop-typed items tagged Merchandise with no Published Release (D20 stress balls),
  - one-off Student Work (a handmade item is not a manufactured model),
  - a Work held on both a console and a peripheral.

It also undoes the WORK-PUBLIC hiding from earlier today: those 85 Works go back to public.
Every change goes to logs/internal_data_changes.csv (change id WORK-KIND).
"""
import argparse

from marla_db import Changer, get_connection

CID = "WORK-KIND"
CONTAINS, EXAMPLE_OF = "contains_ip", "example_of"
PRODUCT_KINDS = {"hardware_product", "accessory_product", "merch_product"}
LABEL = {
    "software_ip": "Video game", "tabletop_work": "Tabletop game", "publication_work": "Book or publication",
    "film_work": "Film or video", "audio_work": "Audio", "hardware_product": "Hardware or system",
    "accessory_product": "Accessory", "merch_product": "Merchandise",
}


def decide(types, tags):
    """(kind, review reason or None) for a Work whose holdings have these artifact types and tags."""
    if not types or types & {"game_release", "part_a_content"}:
        return "software_ip", None
    if types == {"tabletop_game"}:
        if "Merchandise" in tags and "Release" not in tags:
            return "merch_product", "tabletop-typed but tagged Merchandise, not a published game"
        return "tabletop_work", None
    if types == {"publication_text"}:
        return "publication_work", None
    if types == {"promotional_merch"}:
        if "Film" in tags:
            return "film_work", None
        if "Music" in tags:
            return "audio_work", None
        if "Student Work" in tags:
            return "merch_product", "a one-off student work: does it need a Work at all?"
        return "merch_product", None
    if types == {"hardware_console"}:
        return "hardware_product", None
    if types == {"hardware_peripheral"}:
        return "accessory_product", None
    if types <= {"hardware_console", "hardware_peripheral"}:
        return "hardware_product", "held on both a console and a peripheral: one model, or two?"
    return None, None


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--apply", action="store_true")
    args = ap.parse_args()
    ch = Changer(get_connection(), args.apply)

    kind_id = {r["idno"]: r["item_id"] for r in ch.all("""
        SELECT i.idno, i.item_id FROM ca_list_items i JOIN ca_lists l ON l.list_id = i.list_id
        WHERE l.list_code = 'occurrence_types' AND i.deleted = 0""")}
    missing = set(LABEL) - set(kind_id)
    if missing:
        raise SystemExit(f"Run setup_work_kinds.php --apply first (missing {sorted(missing)})")
    rel = {r["type_code"]: r["type_id"] for r in ch.all(
        "SELECT type_code, type_id FROM ca_relationship_types WHERE table_num = 63 AND type_code IN (%s, %s)", (CONTAINS, EXAMPLE_OF))}
    if EXAMPLE_OF not in rel:
        raise SystemExit("Run setup_work_kinds.php --apply first (no example_of relationship type)")

    holdings = {}
    for r in ch.all("""
        SELECT w.occurrence_id wid, x.relation_id, x.type_id rel_type, o.object_id, t.idno otype
        FROM ca_occurrences w
        JOIN ca_objects_x_occurrences x ON x.occurrence_id = w.occurrence_id
        JOIN ca_objects o ON o.object_id = x.object_id AND o.deleted = 0
        JOIN ca_list_items t ON t.item_id = o.type_id
        WHERE w.deleted = 0 AND w.type_id = %s""", (kind_id["software_ip"],)):
        holdings.setdefault(r["wid"], []).append(r)
    in_package = {r["wid"] for r in ch.all("""
        SELECT pk.occurrence_right_id wid FROM ca_occurrences_x_occurrences pk
        JOIN ca_relationship_types rt ON rt.type_id = pk.type_id AND rt.type_code = 'package_contains_work'""")}
    titles = {r["occurrence_id"]: r["name"] for r in ch.all(
        "SELECT occurrence_id, name FROM ca_occurrence_labels WHERE is_preferred = 1")}

    def tags_of(object_id):
        return {r["idno"] for r in ch.all("""
            SELECT DISTINCT i.idno FROM ca_attributes a JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id
            JOIN ca_list_items i ON i.item_id = v.item_id
            WHERE a.table_num = 57 AND a.row_id = %s AND a.element_id = 28""", (object_id,))}

    changed_works, changed_objects, unsure = [], set(), []
    for wid, rows in sorted(holdings.items()):
        if wid in in_package:
            continue
        types = {r["otype"] for r in rows}
        tags = set().union(*(tags_of(r["object_id"]) for r in rows))
        kind, review = decide(types, tags)
        title = titles.get(wid, "")
        if kind is None:
            unsure.append((wid, title, sorted(types)))
            continue
        if kind == "software_ip":
            continue
        ch.log(CID, "ca_occurrences", wid, "type", "internal", "Video game (software_ip)", f"{LABEL[kind]} ({kind})",
               f"held only on {', '.join(sorted(types))} ({title})")
        ch.execute("UPDATE ca_occurrences SET type_id = %s WHERE occurrence_id = %s", (kind_id[kind], wid))
        changed_works.append(wid)
        if kind in PRODUCT_KINDS:
            for r in rows:
                if r["rel_type"] == rel[CONTAINS]:
                    ch.log(CID, "ca_objects_x_occurrences", r["relation_id"], "relationship type", "internal",
                           "contains intellectual property", "is an example of",
                           f"artifact #{r['object_id']} is a copy of the model {title}")
                    ch.execute("UPDATE ca_objects_x_occurrences SET type_id = %s WHERE relation_id = %s",
                               (rel[EXAMPLE_OF], r["relation_id"]))
                    changed_objects.add(r["object_id"])
        if review:
            for oid in sorted({r["object_id"] for r in rows}):
                st = ch.one("SELECT status FROM ca_objects WHERE object_id = %s", (oid,))
                if st and st["status"] != 5:
                    ch.log(CID, "ca_objects", oid, "workflow status", "internal", str(st["status"]), "5 (Needs Reviewed)",
                           f"Work kind unclear for {title}: {review}")
                    ch.execute("UPDATE ca_objects SET status = 5 WHERE object_id = %s", (oid,))
                    changed_objects.add(oid)

    # Undo WORK-PUBLIC: every one of those Works was public before.
    import csv
    from marla_db import INTERNAL_LOG
    with open(INTERNAL_LOG, newline="", encoding="utf-8") as f:
        hidden = sorted({int(r["row_id"]) for r in csv.DictReader(f) if r["change_id"] == "WORK-PUBLIC"})
    for wid in hidden:
        r = ch.one("SELECT access FROM ca_occurrences WHERE occurrence_id = %s AND deleted = 0", (wid,))
        if r and r["access"] == 0:
            ch.log(CID, "ca_occurrences", wid, "access", "internal", "0 (not public)", "1 (public)",
                   f"undo WORK-PUBLIC: Works of every kind are listed; the public site filters by kind ({titles.get(wid, '')})")
            ch.execute("UPDATE ca_occurrences SET access = 1 WHERE occurrence_id = %s", (wid,))
            if wid not in changed_works:
                changed_works.append(wid)

    for wid, title, types in unsure:
        print(f"  ?? Work #{wid} {title}: holdings {types} fit no rule; left as Video game")
    ch.flush()
    print("Reindex: ca_occurrences " + ",".join(map(str, sorted(changed_works))))
    print("Reindex: ca_objects " + ",".join(map(str, sorted(changed_objects))))


if __name__ == "__main__":
    main()
