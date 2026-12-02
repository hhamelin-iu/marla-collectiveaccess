#!/usr/bin/env python3
"""
MARLA - Ingest Full Release Platforms from IGDB
Ingests all historically released platforms for games in ca_occurrences using IGDB API,
mapping them to MARLA's game_platforms list items without disturbing existing owned platforms.
"""

import os
import sys
import json
import time
import requests
import pymysql

from marla_env import db_password

SCRIPT_DIR = os.path.dirname(os.path.abspath(__file__))
CONFIG_PATH = os.path.join(SCRIPT_DIR, "enrichment_config.json")

# IGDB Platform Name -> MARLA item_id (list_id = 52)
IGDB_NAME_TO_MARLA_ITEM = {
    # Nintendo Home & Handheld
    "nintendo switch": 250,
    "wii u": 249,
    "wii": 248,
    "nintendo gamecube": 247,
    "gamecube": 247,
    "nintendo 64": 245,
    "virtual boy": 246,
    "super nintendo entertainment system": 244,
    "super nintendo entertainment system (snes)": 244,
    "super famicom": 244,
    "snes": 244,
    "nintendo entertainment system": 242,
    "nintendo entertainment system (nes)": 242,
    "nes": 242,
    "famicom": 243,
    "family computer": 243,
    "family computer disk system": 243,
    "game boy advance": 253,
    "game boy color": 252,
    "game boy": 251,
    "new nintendo 3ds": 256,
    "nintendo 3ds": 255,
    "nintendo ds": 254,

    # Sony PlayStation
    "playstation": 233,
    "playstation 1": 233,
    "ps1": 233,
    "playstation 2": 234,
    "ps2": 234,
    "playstation 3": 235,
    "ps3": 235,
    "playstation 4": 236,
    "ps4": 236,
    "playstation portable": 237,
    "psp": 237,
    "playstation vita": 238,
    "ps vita": 238,
    "playstation vr": 232,

    # Microsoft Xbox
    "xbox": 239,
    "xbox 360": 240,
    "xbox one": 241,

    # Sega
    "sega mega drive/genesis": 257,
    "sega genesis": 257,
    "genesis": 257,
    "sega master system": 257,
    "sega game gear": 258,
    "game gear": 258,
    "sega saturn": 259,
    "dreamcast": 260,

    # PC / Computer / Mobile / VR
    "pc (microsoft windows)": 229,
    "windows": 230,
    "pc": 229,
    "dos": 231,
    "mac": 229,
    "linux": 229,
    "commodore 64": 266,
    "commodore / amiga": 266,
    "amiga": 266,
    "commodore 128": 267,
    "vic-20": 265,
    "atari 2600": 261,
    "atari 7800": 261,
    "atari 5200": 261,
    "atari 8-bit": 261,
    "intellivision": 262,
    "3do interactive multiplayer": 268,
    "android": 272,
    "ios": 273,
    "oculus quest": 270,
    "meta quest": 270,
    "meta quest 2": 271,
    "oculus rift": 232,
    "steamvr": 232,
    "windows mixed reality": 232,
    "playstation vr2": 232,
}

def map_igdb_platform_name(name):
    clean = name.strip().lower()
    if clean in IGDB_NAME_TO_MARLA_ITEM:
        return IGDB_NAME_TO_MARLA_ITEM[clean]
    
    # Keyword / substring fallback
    if "switch" in clean:
        return 250
    if "wii u" in clean:
        return 249
    if "wii" in clean:
        return 248
    if "gamecube" in clean:
        return 247
    if "nintendo 64" in clean or clean == "n64":
        return 245
    if "snes" in clean or "super nintendo" in clean or "super famicom" in clean:
        return 244
    if "nes" in clean or "famicom" in clean:
        return 242
    if "game boy advance" in clean:
        return 253
    if "game boy color" in clean:
        return 252
    if "game boy" in clean:
        return 251
    if "3ds" in clean:
        return 255
    if "nintendo ds" in clean or clean == "ds":
        return 254
    if "playstation 4" in clean or clean == "ps4":
        return 236
    if "playstation 3" in clean or clean == "ps3":
        return 235
    if "playstation 2" in clean or clean == "ps2":
        return 234
    if "playstation vita" in clean or "ps vita" in clean:
        return 238
    if "playstation portable" in clean or clean == "psp":
        return 237
    if "playstation" in clean or clean == "ps1":
        return 233
    if "xbox one" in clean:
        return 241
    if "xbox 360" in clean:
        return 240
    if "xbox" in clean:
        return 239
    if "windows" in clean or "pc (" in clean or "mac" in clean or "linux" in clean:
        return 229
    if "dos" in clean:
        return 231
    if "genesis" in clean or "mega drive" in clean:
        return 257
    if "saturn" in clean:
        return 259
    if "dreamcast" in clean:
        return 260
    if "game gear" in clean:
        return 258
    if "atari" in clean:
        return 261
    if "commodore 64" in clean:
        return 266
    if "commodore 128" in clean:
        return 267
    if "vic-20" in clean:
        return 265
    if "intellivision" in clean:
        return 262
    if "3do" in clean:
        return 268
    if "android" in clean:
        return 272
    if "ios" in clean:
        return 273
    if "quest" in clean:
        return 270
    if "vr" in clean:
        return 232

    return None

def main():
    dry_run = "--apply" not in sys.argv
    print(f"=== MARLA IGDB Full Release Platform Ingestion (Mode: {'DRY RUN' if dry_run else 'APPLY'}) ===")

    with open(CONFIG_PATH) as f:
        cfg = json.load(f)

    # 1. Connect to Database
    conn = pymysql.connect(
        host='127.0.0.1', port=3306, user='ca_user', password=db_password(), database='collectiveaccess',
        cursorclass=pymysql.cursors.DictCursor
    )

    # Cache list item values for sortable text
    list_items = {}
    with conn.cursor() as cur:
        cur.execute("SELECT item_id, item_value FROM ca_list_items WHERE list_id = 52;")
        for r in cur.fetchall():
            list_items[r["item_id"]] = r["item_value"]

    # 2. Query all ca_occurrences with igdb_id
    with conn.cursor() as cur:
        cur.execute("""
            SELECT o.occurrence_id, l.name as title, v.value_longtext1 as igdb_id
            FROM ca_occurrences o
            JOIN ca_occurrence_labels l ON o.occurrence_id = l.occurrence_id AND l.is_preferred = 1
            JOIN ca_attributes a ON a.table_num = 67 AND a.row_id = o.occurrence_id
            JOIN ca_metadata_elements e ON a.element_id = e.element_id AND e.element_code = 'igdb_id'
            JOIN ca_attribute_values v ON a.attribute_id = v.attribute_id
            WHERE v.value_longtext1 IS NOT NULL AND v.value_longtext1 != '';
        """)
        works = cur.fetchall()

    print(f"Loaded {len(works)} works with IGDB ID from database.")

    # Get existing platforms per occurrence
    existing_platforms_by_occ = {}
    with conn.cursor() as cur:
        cur.execute("""
            SELECT a.row_id as occurrence_id, v.item_id
            FROM ca_attributes a
            JOIN ca_attribute_values v ON a.attribute_id = v.attribute_id
            WHERE a.table_num = 67 AND a.element_id = 27 AND v.item_id IS NOT NULL;
        """)
        for r in cur.fetchall():
            occ = r["occurrence_id"]
            if occ not in existing_platforms_by_occ:
                existing_platforms_by_occ[occ] = set()
            existing_platforms_by_occ[occ].add(r["item_id"])

    # 3. Authenticate with Twitch / IGDB
    auth_resp = requests.post('https://id.twitch.tv/oauth2/token', params={
        'client_id': cfg['twitch_client_id'],
        'client_secret': cfg['twitch_client_secret'],
        'grant_type': 'client_credentials'
    }).json()
    token = auth_resp['access_token']
    headers = {
        'Client-ID': cfg['twitch_client_id'],
        'Authorization': f'Bearer {token}'
    }

    # Map igdb_id to list of occurrences
    igdb_to_occs = {}
    for w in works:
        iid_str = str(w["igdb_id"]).strip()
        if iid_str.isdigit():
            iid = int(iid_str)
            if iid not in igdb_to_occs:
                igdb_to_occs[iid] = []
            igdb_to_occs[iid].append(w)

    valid_igdb_ids = list(igdb_to_occs.keys())
    print(f"Total unique IGDB IDs to query: {len(valid_igdb_ids)}")

    # 4. Batch query IGDB in chunks of 100
    chunk_size = 100
    total_added = 0
    games_enriched = 0

    for i in range(0, len(valid_igdb_ids), chunk_size):
        chunk = valid_igdb_ids[i:i + chunk_size]
        id_str = ', '.join(map(str, chunk))
        query = f"where id = ({id_str}); fields id, name, platforms.id, platforms.name; limit {chunk_size};"
        
        try:
            resp = requests.post('https://api.igdb.com/v4/games', headers=headers, data=query, timeout=15)
            if resp.status_code != 200:
                print(f"IGDB Error {resp.status_code}: {resp.text}", file=sys.stderr)
                continue
            games = resp.json()
        except Exception as e:
            print(f"Exception querying IGDB: {e}", file=sys.stderr)
            continue

        for g in games:
            gid = g.get("id")
            gname = g.get("name")
            matched_occs = igdb_to_occs.get(gid, [])
            raw_plats = g.get("platforms", [])
            if not raw_plats:
                continue

            mapped_item_ids = set()
            for p in raw_plats:
                pname = p.get("name", "")
                m_item = map_igdb_platform_name(pname)
                if m_item:
                    mapped_item_ids.add(m_item)

            if not mapped_item_ids:
                continue

            for w in matched_occs:
                occ_id = w["occurrence_id"]
                current_items = existing_platforms_by_occ.get(occ_id, set())
                new_items = mapped_item_ids - current_items

                if new_items:
                    games_enriched += 1
                    added_names = [list_items.get(x, str(x)) for x in new_items]
                    if games_enriched <= 15 or not dry_run:
                        print(f"Work [{occ_id}] '{w['title']}': +{len(new_items)} platforms ({', '.join(added_names)})")

                    if not dry_run:
                        with conn.cursor() as cur:
                            for item_id in new_items:
                                item_val = list_items.get(item_id, "")
                                cur.execute("""
                                    INSERT INTO ca_attributes (element_id, locale_id, table_num, row_id, value_source)
                                    VALUES (27, NULL, 67, %s, 'igdb');
                                """, (occ_id,))
                                attr_id = cur.lastrowid
                                cur.execute("""
                                    INSERT INTO ca_attribute_values (element_id, attribute_id, item_id, value_longtext1, value_sortable, source_info)
                                    VALUES (27, %s, %s, %s, %s, '');
                                """, (attr_id, item_id, str(item_id), item_val.lower()))
                        conn.commit()
                        total_added += len(new_items)
                    else:
                        total_added += len(new_items)

        time.sleep(0.35)

    print(f"\nSummary:")
    print(f"Games enriched with additional release platforms: {games_enriched}")
    print(f"Total platform records to add: {total_added}")
    if dry_run:
        print("Run with --apply to commit changes to database.")

if __name__ == "__main__":
    main()
