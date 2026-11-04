#!/usr/bin/env python3
"""
MARLA batch intake: accession a donation batch from one spreadsheet.

Student workers fill in intake/intake_template.csv (one row per item or
component part), then:

  python3 intake_batch.py my_batch.csv            # validate only (safe, changes nothing)
  python3 intake_batch.py my_batch.csv --apply    # create the records in CollectiveAccess

Every value is checked against the live catalog before anything is written:
controlled terms (platform, condition, type, ...), shelf codes, lot numbers,
duplicate accession numbers, parent items and the Playable Work each item
belongs to. Nothing is created unless the whole file is valid.

On --apply the records are created through the CollectiveAccess API
(tools/intake_apply.php), stamped value_source = 'internal', and added to a
Providence set named "Intake <file> <date>" so the batch can be reviewed and
edited from Providence (Find > Sets).
"""

import argparse
import csv
import datetime
import json
import os
import re
import subprocess
import sys
import tempfile

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from enrich_catalog import get_connection  # noqa: E402

TOOLS_DIR = os.path.dirname(os.path.abspath(__file__))
LOG_DIR = os.path.join(os.path.dirname(TOOLS_DIR), "logs")
CONTAINER = "marla-ca-web"

COLUMNS = ["accession_number", "lot", "parent_accession", "part_code", "object_type", "title", "work",
           "platform", "location", "condition", "tagged", "tag_status", "classification", "edition",
           "region", "language", "upc", "serial_number", "condition_notes", "provenance_notes"]
REQUIRED = ["lot", "object_type", "title"]
ACCESSION_RE = re.compile(r"^[12][0-9]{3}\.[0-9]+\.[0-9]+([A-F][0-9]+)?$")
PART_TYPES = {"A": "part_a_content", "B": "part_b_box", "C": "part_c_manual",
              "D": "part_d_ephemera", "E": "part_e_peripheral", "F": "part_f_bonus"}


def q(conn, sql, params=()):
    with conn.cursor() as cur:
        cur.execute(sql, params)
        return cur.fetchall()


VOCAB_LABELS = {}


def load_vocab(conn, list_code):
    """{lowercased idno or label: item_id} for an enabled list."""
    out = {}
    VOCAB_LABELS[list_code] = []
    for r in q(conn, """
            SELECT li.item_id, li.idno, ll.name_singular FROM ca_list_items li
            JOIN ca_lists l ON l.list_id = li.list_id AND l.list_code = %s
            JOIN ca_list_item_labels ll ON ll.item_id = li.item_id AND ll.is_preferred = 1
            WHERE li.deleted = 0 AND li.is_enabled = 1 AND li.parent_id IS NOT NULL""", (list_code,)):
        out[r["idno"].lower()] = r["item_id"]
        out[r["name_singular"].lower()] = r["item_id"]
        VOCAB_LABELS[list_code].append(r["name_singular"])
    return out


class Validator:
    def __init__(self, conn):
        self.conn = conn
        self.errors, self.warnings = [], []
        self.vocab = {
            "object_type": load_vocab(conn, "object_types"),
            "platform": load_vocab(conn, "marla_platforms"),
            "condition": load_vocab(conn, "marla_condition_grades"),
            "tag_status": load_vocab(conn, "marla_tag_status"),
            "classification": load_vocab(conn, "marla_classifications"),
            "region": load_vocab(conn, "marla_regions"),
            "language": load_vocab(conn, "marla_languages"),
            "part_code": load_vocab(conn, "marla_part_codes"),
            "tagged": load_vocab(conn, "marla_yes_no"),
        }
        self.list_codes = {"object_type": "object_types", "platform": "marla_platforms", "condition": "marla_condition_grades",
                           "tag_status": "marla_tag_status", "classification": "marla_classifications", "region": "marla_regions",
                           "language": "marla_languages", "part_code": "marla_part_codes", "tagged": "marla_yes_no"}
        self.type_codes = {r["item_id"]: r["idno"] for r in q(conn, """
            SELECT li.item_id, li.idno FROM ca_list_items li JOIN ca_lists l ON l.list_id = li.list_id
            WHERE l.list_code = 'object_types'""")}
        self.locations = {r["idno"].upper(): r["location_id"] for r in q(conn,
            "SELECT location_id, idno FROM ca_storage_locations WHERE deleted = 0 AND idno <> ''")}
        self.lots = {r["idno_stub"]: r["lot_id"] for r in q(conn,
            "SELECT lot_id, idno_stub FROM ca_object_lots WHERE deleted = 0")}
        self.existing_idnos = {r["idno"] for r in q(conn, "SELECT idno FROM ca_objects WHERE deleted = 0")}
        works = q(conn, """
            SELECT w.occurrence_id, w.idno, l.name FROM ca_occurrences w
            JOIN ca_occurrence_labels l ON l.occurrence_id = w.occurrence_id
            WHERE w.deleted = 0""")
        self.work_by_idno = {r["idno"]: r["occurrence_id"] for r in works}
        self.works_by_title = {}
        for r in works:
            self.works_by_title.setdefault(r["name"].strip().lower(), set()).add((r["occurrence_id"], r["idno"]))

    def err(self, rownum, msg):
        self.errors.append(f"Row {rownum}: {msg}")

    def term(self, rownum, field, value, required=False):
        v = (value or "").strip()
        if not v:
            if required:
                self.err(rownum, f"'{field}' is required")
            return None
        item = self.vocab[field].get(v.lower())
        if not item:
            labels = VOCAB_LABELS[self.list_codes[field]]
            hint = ", ".join(labels[:8]) + (", ..." if len(labels) > 8 else "")
            self.err(rownum, f"{field} '{v}' is not a MARLA term. Choose one of: {hint}")
        return item

    def next_item_number(self, lot, used):
        nums = [int(m.group(1)) for i in self.existing_idnos | used
                for m in [re.match(rf"^{re.escape(lot)}\.([0-9]+)$", i)] if m]
        return max(nums, default=0) + 1

    def validate(self, rows):
        plan_objects, new_works, used = [], {}, set()
        for n, row in enumerate(rows, start=2):  # row 1 is the header
            row = {k: (row.get(k) or "").strip() for k in COLUMNS}
            for f in REQUIRED:
                if not row[f]:
                    self.err(n, f"'{f}' is required")

            lot = row["lot"]
            if lot and lot not in self.lots:
                self.err(n, f"lot '{lot}' does not exist. Create the accession lot (donor, deed) in Providence first")

            type_id = self.term(n, "object_type", row["object_type"], required=True)
            type_code = self.type_codes.get(type_id)

            parent = row["parent_accession"]
            part = row["part_code"].upper()
            if parent:
                if parent not in self.existing_idnos and parent not in used:
                    self.err(n, f"parent_accession '{parent}' not found (it must exist already or appear on an earlier row)")
                if part not in PART_TYPES:
                    self.err(n, "component parts need part_code A-F (A media/cart, B box, C manual, D peripheral, E cable, F bonus)")
                elif type_code and type_code != PART_TYPES[part]:
                    self.warnings.append(f"Row {n}: object_type '{row['object_type']}' differs from part_code {part} ({PART_TYPES[part]})")

            idno = row["accession_number"]
            if not idno and lot in self.lots:
                if parent and part in PART_TYPES:
                    seq = 1
                    while f"{parent}{part}{seq}" in self.existing_idnos | used:
                        seq += 1
                    idno = f"{parent}{part}{seq}"
                elif not parent:
                    idno = f"{lot}.{self.next_item_number(lot, used)}"
            if idno:
                if not ACCESSION_RE.match(idno):
                    self.err(n, f"accession number '{idno}' must look like YEAR.LOT.ITEM (2024.12.3) or a part (2024.12.3A1)")
                if idno in self.existing_idnos:
                    self.err(n, f"accession number '{idno}' already exists in the catalog (intake never overwrites records)")
                if idno in used:
                    self.err(n, f"accession number '{idno}' appears twice in this file")
                if lot and not idno.startswith(lot + "."):
                    self.err(n, f"accession number '{idno}' does not belong to lot '{lot}'")
                used.add(idno)

            location_id = None
            if row["location"]:
                location_id = self.locations.get(row["location"].upper())
                if not location_id:
                    self.err(n, f"location '{row['location']}' is not a known shelf code (e.g. MRL-4B, BKR-5A, BOX-3)")
            elif not parent:
                self.warnings.append(f"Row {n}: no location. The item will not appear in shelf audits until one is set")

            work_id, work_key = None, None
            w = row["work"]
            if w.lower().startswith("new:"):
                title = w[4:].strip()
                if not title:
                    self.err(n, "work 'new:' needs a title, e.g. new:Super Mario Bros.")
                elif title.lower() in self.works_by_title:
                    ids = ", ".join(i for _, i in sorted(self.works_by_title[title.lower()]))
                    self.err(n, f"a Work titled '{title}' already exists ({ids}). Use its title or ID instead of new:")
                work_key = title.lower()
                new_works.setdefault(work_key, {"title": title, "platforms": set()})
            elif w:
                if w in self.work_by_idno:
                    work_id = self.work_by_idno[w]
                else:
                    hits = self.works_by_title.get(w.lower(), set())
                    if len(hits) == 1:
                        work_id = next(iter(hits))[0]
                    elif len(hits) > 1:
                        self.err(n, f"work title '{w}' matches several Works ({', '.join(i for _, i in sorted(hits))}). Use the Work ID")
                    else:
                        self.err(n, f"no Work titled '{w}'. Check the spelling in Browse Works, use its ID, or write new:{w}")
            elif not parent and type_code in ("game_release", "tabletop_game"):
                self.err(n, "games need a Playable Work: give its exact title or ID, or new:<title>")

            attrs = {}
            for field, element in [("platform", "platform"), ("condition", "condition_grade"), ("tag_status", "tag_status"),
                                   ("region", "region_code"), ("language", "language"), ("tagged", "tagged_flag")]:
                item = self.term(n, field, row[field])
                if item:
                    attrs[element] = [item]
            if not row["condition"]:
                attrs["condition_grade"] = [self.vocab["condition"]["untested"]]
            if not row["tagged"]:
                attrs["tagged_flag"] = [self.vocab["tagged"]["no"]]
            if part in PART_TYPES and parent:
                attrs["part_code"] = [self.vocab["part_code"][part.lower()]]
                attrs["part_sequence"] = [idno[len(parent) + 1:] if idno else "1"]
            classes = [self.term(n, "classification", c) for c in re.split(r"\s*;\s*", row["classification"]) if c]
            if classes and all(classes):
                attrs["marla_classification"] = classes
            for field, element in [("edition", "edition_variant"), ("upc", "upc_barcode"), ("serial_number", "serial_number"),
                                   ("condition_notes", "condition_notes"), ("provenance_notes", "provenance_notes")]:
                if row[field]:
                    attrs[element] = [row[field]]
            if work_key and attrs.get("platform"):
                new_works[work_key]["platforms"].update(attrs["platform"])

            plan_objects.append({
                "row": n, "idno": idno, "type_id": type_id, "title": row["title"], "lot_id": self.lots.get(lot),
                "parent_idno": parent or None, "work_id": work_id, "work_key": work_key,
                "location_id": location_id, "attrs": attrs,
            })
        works = [{"key": k, "title": v["title"], "platforms": sorted(v["platforms"])} for k, v in new_works.items()]
        return {"objects": plan_objects, "new_works": works}


def main():
    ap = argparse.ArgumentParser(description="Validate and import a MARLA intake spreadsheet (CSV)")
    ap.add_argument("csv_file")
    ap.add_argument("--apply", action="store_true", help="Create the records (default: validate only)")
    args = ap.parse_args()

    with open(args.csv_file, newline="", encoding="utf-8-sig") as f:
        reader = csv.DictReader(f)
        missing = [c for c in REQUIRED if c not in (reader.fieldnames or [])]
        if missing:
            sys.exit(f"Missing columns: {', '.join(missing)}. Start from intake/intake_template.csv")
        rows = [r for r in reader if any((v or "").strip() for v in r.values())]

    conn = get_connection()
    try:
        v = Validator(conn)
        plan = v.validate(rows)
    finally:
        conn.close()

    for w in v.warnings:
        print("WARN ", w)
    for e in v.errors:
        print("ERROR", e)
    print(f"\n{len(rows)} rows, {len(plan['new_works'])} new Works, {len(v.errors)} errors, {len(v.warnings)} warnings")
    for o in plan["objects"]:
        print(f"  {o['idno'] or '?':<16} {o['title'][:50]}")
    if v.errors:
        sys.exit("\nNothing was created. Fix the errors above and run again.")
    if not args.apply:
        print("\nValid. Run again with --apply to create these records.")
        return

    stamp = datetime.datetime.now().strftime("%Y-%m-%d %H%M")
    plan["set_name"] = f"Intake {os.path.splitext(os.path.basename(args.csv_file))[0]} {stamp}"
    plan["set_code"] = re.sub(r"[^a-z0-9]+", "_", plan["set_name"].lower()).strip("_")
    with tempfile.NamedTemporaryFile("w", suffix=".json", delete=False) as f:
        json.dump(plan, f)
        plan_path = f.name
    os.chmod(plan_path, 0o644)  # read by www-data inside the container
    subprocess.run(["podman", "cp", plan_path, f"{CONTAINER}:/tmp/intake_plan.json"], check=True)
    subprocess.run(["podman", "cp", os.path.join(TOOLS_DIR, "intake_apply.php"), f"{CONTAINER}:/tmp/intake_apply.php"], check=True)
    res = subprocess.run(["podman", "exec", "-u", "www-data", CONTAINER, "php", "/tmp/intake_apply.php", "/tmp/intake_plan.json"],
                         capture_output=True, text=True)
    os.remove(plan_path)
    try:
        result = json.loads(res.stdout.strip().splitlines()[-1])
    except (ValueError, IndexError):
        sys.exit(f"Import failed:\n{res.stdout}\n{res.stderr}")

    os.makedirs(LOG_DIR, exist_ok=True)
    with open(os.path.join(LOG_DIR, "intake_history.jsonl"), "a", encoding="utf-8") as f:
        f.write(json.dumps({"file": os.path.abspath(args.csv_file), "at": stamp, "result": result}) + "\n")
    if not result.get("success"):
        sys.exit("Import stopped: " + "; ".join(result.get("errors", [])))
    print(f"\nCreated {len(result['objects'])} artifacts and {len(result['works'])} Works.")
    print(f"Providence set: '{plan['set_name']}' (Find > Sets) to review or batch edit the new records.")
    if result["works"]:
        print("New Works will get artwork and metadata on the next enrichment run:")
        print("  python3 tools/enrich_catalog.py --commit --unenriched-only --all")


if __name__ == "__main__":
    main()
