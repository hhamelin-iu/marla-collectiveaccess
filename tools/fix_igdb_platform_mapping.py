#!/usr/bin/env python3
"""
Removes Work release platforms that ingest_igdb_platforms.py mapped wrongly.

That script matched IGDB platform names with a keyword fallback, so PlayStation 5
became PlayStation, Xbox Series X|S became Xbox, Mac and Linux became PC, Atari 7800
became Atari 2600, and so on. This re-reads each matched Work's platforms from IGDB,
maps them by IGDB platform ID (providence_plugin/marlaIntake/conf/igdb_platform_map.json,
the same table MARLA Intake uses) and deletes igdb-sourced platform values IGDB does
not support. Values with any other source (internal: staff entered) are never touched.

  python3 tools/fix_igdb_platform_mapping.py           # dry run: list what would go
  python3 tools/fix_igdb_platform_mapping.py --apply   # delete, logged to logs/
"""
import argparse
import csv
import datetime
import json
import os
import sys

import requests

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from enrich_catalog import get_connection  # noqa: E402

TOOLS = os.path.dirname(os.path.abspath(__file__))
MAP_FILE = os.path.join(TOOLS, "providence_plugin/marlaIntake/conf/igdb_platform_map.json")
LOG = os.path.join(os.path.dirname(TOOLS), "logs", f"{datetime.date.today()}_igdb_platform_mapping_fix.csv")


def igdb_platforms(igdb_ids):
    cfg = json.load(open(os.path.join(TOOLS, "enrichment_config.json")))
    token = requests.post("https://id.twitch.tv/oauth2/token", params={
        "client_id": cfg["twitch_client_id"], "client_secret": cfg["twitch_client_secret"],
        "grant_type": "client_credentials"}, timeout=15).json()["access_token"]
    headers = {"Client-ID": cfg["twitch_client_id"], "Authorization": f"Bearer {token}"}
    out = {}
    ids = sorted(igdb_ids)
    for i in range(0, len(ids), 500):
        chunk = ",".join(str(x) for x in ids[i:i + 500])
        r = requests.post("https://api.igdb.com/v4/games", headers=headers, timeout=30,
                          data=f"fields id,platforms; where id = ({chunk}); limit 500;")
        r.raise_for_status()
        for g in r.json():
            out[g["id"]] = g.get("platforms", [])
    return out


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--apply", action="store_true")
    args = ap.parse_args()

    pmap = {int(k): v["marla_item_id"] for k, v in json.load(open(MAP_FILE)).items()}
    conn = get_connection()
    with conn.cursor() as cur:
        cur.execute("""
            SELECT a.attribute_id, a.row_id, v.item_id, pl.name_singular platform, l.name title, iv.value_longtext1 igdb_id
            FROM ca_attributes a
            JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id
            JOIN ca_list_item_labels pl ON pl.item_id = v.item_id AND pl.is_preferred = 1
            JOIN ca_occurrences o ON o.occurrence_id = a.row_id AND o.deleted = 0
            JOIN ca_occurrence_labels l ON l.occurrence_id = a.row_id AND l.is_preferred = 1
            LEFT JOIN ca_attributes ia ON ia.table_num = 67 AND ia.row_id = a.row_id
                 AND ia.element_id = (SELECT element_id FROM ca_metadata_elements WHERE element_code = 'igdb_id')
            LEFT JOIN ca_attribute_values iv ON iv.attribute_id = ia.attribute_id
            WHERE a.table_num = 67 AND a.element_id = 27 AND a.value_source = 'igdb'""")
        rows = cur.fetchall()

    ids = {int(r["igdb_id"]) for r in rows if (r["igdb_id"] or "").isdigit()}
    supported = {gid: {pmap[p] for p in plats if p in pmap} for gid, plats in igdb_platforms(ids).items()}

    remove = []
    for r in rows:
        gid = int(r["igdb_id"]) if (r["igdb_id"] or "").isdigit() else None
        if gid is None:
            reason = "Work has no IGDB match, so an IGDB platform cannot apply"
        elif gid not in supported:
            continue  # IGDB did not return the record; leave it alone
        elif r["item_id"] in supported[gid]:
            continue
        else:
            reason = f"IGDB {gid} does not list this platform (old name-based mapping)"
        remove.append({**r, "reason": reason})

    works = {r["row_id"] for r in remove}
    print(f"{len(rows)} igdb-sourced Work platform values checked; {len(remove)} wrong, on {len(works)} Works")
    by_platform = {}
    for r in remove:
        by_platform.setdefault(r["platform"], []).append(r["title"])
    for p, titles in sorted(by_platform.items(), key=lambda x: -len(x[1])):
        print(f"  {p}: {len(titles)}  e.g. {' | '.join(sorted(titles)[:4])}")

    if not args.apply:
        print("Dry run. Use --apply to delete them.")
        return
    os.makedirs(os.path.dirname(LOG), exist_ok=True)
    with open(LOG, "a", newline="") as f:
        w = csv.writer(f)
        if f.tell() == 0:
            w.writerow(["timestamp", "occurrence_id", "title", "igdb_id", "platform", "value_source", "action", "reason"])
        with conn.cursor() as cur:
            for r in remove:
                cur.execute("DELETE FROM ca_attribute_values WHERE attribute_id = %s", (r["attribute_id"],))
                cur.execute("DELETE FROM ca_attributes WHERE attribute_id = %s AND value_source = 'igdb'", (r["attribute_id"],))
                w.writerow([datetime.datetime.now().isoformat(timespec="seconds"), r["row_id"], r["title"], r["igdb_id"],
                            r["platform"], "igdb", "deleted", r["reason"]])
        conn.commit()
    print(f"Deleted {len(remove)} values. Log: {LOG}")
    print("Reindex Works: podman exec marla-ca-web /var/www/html/support/bin/caUtils rebuild-search-index --tables=ca_occurrences")


if __name__ == "__main__":
    main()
