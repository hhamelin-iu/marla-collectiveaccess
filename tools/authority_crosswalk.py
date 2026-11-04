#!/usr/bin/env python3
"""
MARLA Catalog Authority Crosswalk Engine
Fetches and caches authority mappings for MobyGames IDs across:
  - Wikidata (SPARQL wdt:P11688 -> QID, canonical title, IGDB slug, SteamGridDB ID, Steam App ID)
  - MobyGames API v1 (for IDs not indexed in Wikidata)

Zero em dashes policy enforced.
"""

import os
import sys
import time
import json
import requests
import pymysql

from marla_env import db_password

SCRIPT_DIR = os.path.dirname(os.path.abspath(__file__))
CONFIG_PATH = os.path.join(SCRIPT_DIR, "enrichment_config.json")
CACHE_PATH = os.path.join(SCRIPT_DIR, "authority_crosswalk.json")

def load_config():
    with open(CONFIG_PATH, "r") as f:
        return json.load(f)

def get_connection():
    return pymysql.connect(
        host="127.0.0.1",
        port=3306,
        user="ca_user",
        password=db_password(),
        database="collectiveaccess",
        cursorclass=pymysql.cursors.DictCursor
    )

def get_all_moby_ids(conn):
    with conn.cursor() as cur:
        cur.execute("""
            SELECT DISTINCT v.value_longtext1 as moby_id
            FROM ca_attributes a
            JOIN ca_attribute_values v ON a.attribute_id = v.attribute_id
            JOIN ca_metadata_elements me ON a.element_id = me.element_id
            WHERE a.table_num IN (57, 67)
              AND me.element_code = 'mobygames_id'
              AND v.value_longtext1 REGEXP '^[0-9]+$'
        """)
        return [r["moby_id"].strip() for r in cur.fetchall()]

def fetch_wikidata_batch(chunk, max_retries=3):
    vals = " ".join(f'"{m}"' for m in chunk)
    query = f"""
    SELECT ?mobyId ?item ?title ?igdbSlug ?sgdbId ?steamId ?pubDate WHERE {{
      VALUES ?mobyId {{ {vals} }}
      ?item wdt:P11688 ?mobyId .
      OPTIONAL {{ ?item wdt:P1476 ?title . }}
      OPTIONAL {{ ?item wdt:P5794 ?igdbSlug . }}
      OPTIONAL {{ ?item wdt:P12561 ?sgdbId . }}
      OPTIONAL {{ ?item wdt:P1733 ?steamId . }}
      OPTIONAL {{ ?item wdt:P577 ?pubDate . }}
    }}
    """
    url = "https://query.wikidata.org/sparql"
    headers = {
        "User-Agent": "MARLA-Catalog-Crosswalk/1.0 (https://marla.lore-club.org; contact@lore-club.org)",
        "Accept": "application/sparql-results+json"
    }
    
    for attempt in range(max_retries):
        try:
            resp = requests.get(url, params={"query": query, "format": "json"}, headers=headers, timeout=25)
            if resp.status_code == 200:
                data = resp.json()
                results = {}
                for b in data.get("results", {}).get("bindings", []):
                    mid = b["mobyId"]["value"]
                    qid = b["item"]["value"].split("/")[-1]
                    title = b.get("title", {}).get("value", "")
                    slug = b.get("igdbSlug", {}).get("value", "")
                    sgdb = b.get("sgdbId", {}).get("value", "")
                    steam = b.get("steamId", {}).get("value", "")
                    date = b.get("pubDate", {}).get("value", "").split("T")[0] if b.get("pubDate") else ""
                    
                    if mid not in results:
                        results[mid] = {
                            "moby_id": mid,
                            "wikidata_qid": qid,
                            "canonical_title": title,
                            "igdb_slug": slug,
                            "steamgriddb_id": sgdb,
                            "steam_app_id": steam,
                            "release_date": date,
                            "source": "wikidata"
                        }
                    else:
                        # Prefer non-empty fields
                        if not results[mid]["canonical_title"] and title:
                            results[mid]["canonical_title"] = title
                        if not results[mid]["igdb_slug"] and slug:
                            results[mid]["igdb_slug"] = slug
                        if not results[mid]["steamgriddb_id"] and sgdb:
                            results[mid]["steamgriddb_id"] = sgdb
                        if not results[mid]["steam_app_id"] and steam:
                            results[mid]["steam_app_id"] = steam
                        if not results[mid]["release_date"] and date:
                            results[mid]["release_date"] = date
                return results
            elif resp.status_code == 429:
                time.sleep(3.0 * (attempt + 1))
            else:
                time.sleep(1.0)
        except Exception as e:
            if attempt == max_retries - 1:
                print(f"Wikidata query failed for chunk after {max_retries} attempts: {e}")
            time.sleep(2.0)
    return {}

def fetch_mobygames_game(moby_id, api_key):
    url = f"https://api.mobygames.com/v1/games/{moby_id}"
    try:
        resp = requests.get(url, params={"api_key": api_key}, timeout=10)
        if resp.status_code == 200:
            data = resp.json()
            title = data.get("title", "")
            platforms = [p.get("platform_name") for p in data.get("platforms", [])]
            return {
                "moby_id": str(moby_id),
                "wikidata_qid": "",
                "canonical_title": title,
                "igdb_slug": "",
                "steamgriddb_id": "",
                "steam_app_id": "",
                "release_date": "",
                "moby_platforms": platforms,
                "source": "mobygames"
            }
        elif resp.status_code == 429:
            time.sleep(3.0)
            return None
    except Exception as e:
        print(f"MobyGames lookup error for ID {moby_id}: {e}")
    return None

def build_crosswalk(force_refresh=False):
    if not force_refresh and os.path.exists(CACHE_PATH):
        with open(CACHE_PATH, "r") as f:
            cache = json.load(f)
        print(f"Loaded existing authority crosswalk cache ({len(cache)} entries).")
        return cache

    conn = get_connection()
    moby_ids = get_all_moby_ids(conn)
    conn.close()
    print(f"Found {len(moby_ids)} numeric MobyGames IDs to resolve across authorities.")

    cfg = load_config()
    moby_api_key = cfg.get("mobygames_api_key")

    crosswalk = {}
    chunk_size = 100
    for i in range(0, len(moby_ids), chunk_size):
        chunk = moby_ids[i:i + chunk_size]
        print(f"Querying Wikidata SPARQL for chunk {i // chunk_size + 1}/{(len(moby_ids) + chunk_size - 1) // chunk_size}...")
        wd_res = fetch_wikidata_batch(chunk)
        crosswalk.update(wd_res)
        time.sleep(1.0)

    print(f"Wikidata indexed {len(crosswalk)} / {len(moby_ids)} IDs ({len(crosswalk) / len(moby_ids) * 100:.1f}%).")

    # For unindexed IDs, fetch from MobyGames API if key is present
    missing_ids = [m for m in moby_ids if m not in crosswalk]
    if missing_ids and moby_api_key:
        print(f"Fetching {len(missing_ids)} missing IDs directly from MobyGames API...")
        for idx, mid in enumerate(missing_ids):
            moby_res = fetch_mobygames_game(mid, moby_api_key)
            if moby_res and moby_res.get("canonical_title"):
                crosswalk[mid] = moby_res
                print(f"  [{idx + 1}/{len(missing_ids)}] Moby ID {mid} => '{moby_res['canonical_title']}'")
            time.sleep(1.1)

    with open(CACHE_PATH, "w") as f:
        json.dump(crosswalk, f, indent=2)
    print(f"Saved total authority crosswalk cache to {CACHE_PATH} ({len(crosswalk)} total entries).")
    return crosswalk

if __name__ == "__main__":
    force = "--force" in sys.argv
    build_crosswalk(force_refresh=force)
