#!/usr/bin/env python3
"""
MARLA - The ROM Collection: Multi-Source Catalog Enrichment Engine
Author: MARLA Catalog Automation
License: Institutional / Open Source

Enriches CollectiveAccess Intellectual Works (ca_occurrences) using:
  - Authority Crosswalk (Wikidata wdt:P11688 and MobyGames API) for 1:1 deterministic mapping.
  - IGDB API (via Twitch OAuth) for titles, descriptions, release dates, developers,
    publishers, and high-res cover artwork.
  - SteamGridDB API for uniform modern 600x900 vertical poster artwork.
  - Hard Numeric Platform ID Gates and Bootleg/Status Filters.

Enforces strict field-level provenance:
  - Internal data (MARLA staff cataloging) ALWAYS supplants external sources.
  - Every external field is tagged with its source (igdb, steamgriddb, wikidata).
  - Former MARLA titles are preserved as alternative labels when canonical titles are promoted.

Zero em dashes policy enforced.
"""

import sys
import os
import time
import json
import argparse
import tempfile
import subprocess
import datetime
import difflib
import re
import requests
import pymysql

from marla_env import db_password

SCRIPT_DIR = os.path.dirname(os.path.abspath(__file__))
CONFIG_PATH = os.path.join(SCRIPT_DIR, "enrichment_config.json")
CROSSWALK_PATH = os.path.join(SCRIPT_DIR, "authority_crosswalk.json")

# -------------------------------------------------------------------------
# Platform ID Mapping (MARLA Platform string -> IGDB numeric platforms.id)
# -------------------------------------------------------------------------
IGDB_PLATFORM_MAP = {
    "nes": [18, 99],
    "snes": [19, 58],
    "genesis": [29],
    "playstation": [7],
    "ps1": [7],
    "playstation 1": [7],
    "playstation 2": [8],
    "ps2": [8],
    "playstation 3": [9],
    "ps3": [9],
    "playstation 4": [48],
    "ps4": [48],
    "xbox": [11],
    "xbox 360": [12],
    "xbox one": [49],
    "nintendo 64": [4],
    "n64": [4],
    "gamecube": [21],
    "nintendo gamecube": [21],
    "wii": [5],
    "wii u": [41],
    "nintendo switch": [130],
    "game boy": [33],
    "game boy color": [22],
    "game boy advance": [24],
    "gba": [24],
    "nintendo ds": [20],
    "nintendo 3ds": [37],
    "new nintendo 3ds": [137],
    "atari 2600": [59],
    "vic-20": [71],
    "c64": [15],
    "commodore 128": [15],
    "sega saturn": [32],
    "dreamcast": [23],
    "3do": [50],
    "intellivision": [67],
    "virtual boy": [87],
    "pc": [6, 13, 14, 3],
    "windows": [6],
    "dos": [13],
    "linux": [3],
    "mac": [14],
    "pcvr": [6, 162],
    "ps vita": [46],
    "psp": [38]
}

def get_target_platform_ids(platform_str):
    if not platform_str:
        return []
    pids = set()
    parts = [p.strip().lower() for p in platform_str.replace("/", ";").replace(",", ";").split(";")]
    for p in parts:
        if p in IGDB_PLATFORM_MAP:
            pids.update(IGDB_PLATFORM_MAP[p])
        else:
            for k, v in IGDB_PLATFORM_MAP.items():
                if k in p:
                    pids.update(v)
    return list(pids)

# Market years (first, last) for MARLA list 52 platforms. Used to reject IGDB
# matches whose release year is implausible for the copy the lab owns, e.g. a
# Wii disc matched to a 2016 Wii U remaster.
PLATFORM_ERAS = {
    "atari 2600": (1977, 1992), "intellivision": (1979, 1991), "vic-20": (1980, 1986),
    "commodore 64": (1982, 1994), "commodore 128": (1985, 1989), "famicom": (1983, 1995),
    "nes": (1985, 1995), "snes": (1990, 1999), "genesis": (1988, 1998), "game gear": (1990, 1997),
    "game boy": (1989, 2001), "game boy color": (1998, 2003), "game boy advance": (2001, 2008),
    "3do": (1993, 1997), "playstation": (1994, 2005), "sega saturn": (1994, 2000),
    "virtual boy": (1995, 1996), "nintendo 64": (1996, 2002), "dreamcast": (1998, 2003),
    "playstation 2": (2000, 2013), "gamecube": (2001, 2007), "xbox": (2001, 2008),
    "nintendo ds": (2004, 2014), "psp": (2004, 2014), "xbox 360": (2005, 2016),
    "playstation 3": (2006, 2017), "wii": (2006, 2013), "nintendo 3ds": (2011, 2020),
    "new nintendo 3ds": (2014, 2020), "ps vita": (2011, 2019), "wii u": (2012, 2017),
    "playstation 4": (2013, 2026), "xbox one": (2013, 2026), "nintendo switch": (2017, 2030),
}

# IGDB game_type values that re-make an earlier work: mod, remake, remaster, fork.
# Expansions / DLC / packs are NOT here: a boxed expansion is its own physical work.
DERIVATIVE_GAME_TYPES = {5, 8, 9, 12}
DERIVATIVE_TITLE_MARKERS = re.compile(r'\b(hd|remaster(ed)?|remake|reloaded|definitive|anniversary|3d|deluxe|returns|reborn|dlc|expansion)\b', re.IGNORECASE)

def _title_similarity(a, b):
    norm = lambda t: re.sub(r'[^a-z0-9 ]', '', (t or "").lower()).strip()
    return difflib.SequenceMatcher(None, norm(a), norm(b)).ratio()

def validate_igdb_candidate(cand, marla_title, owned_platforms, target_pids, check_title=False):
    """Classify a candidate against the copies MARLA owns.

    Returns (verdict, reason) where verdict is:
      "accept"   - listed on an owned platform, or released during its market years
      "fallback" - earlier original not listed on the owned platform (likely a port of
                   an older work); used only when no candidate is accepted
      "reject"   - remake/remaster/DLC, or released after the owned platform's era
    """
    gtype = cand.get("game_type") or 0
    # A remake is fine when it is literally what the lab owns (same title, e.g.
    # Kirby Super Star Ultra); reject it when it only resembles the lab's title
    # (Twilight Princess HD for a Twilight Princess disc).
    if gtype in DERIVATIVE_GAME_TYPES and not DERIVATIVE_TITLE_MARKERS.search(marla_title or "") \
            and _title_similarity(marla_title, cand.get("title")) < 0.95:
        return "reject", f"remake/remaster record (IGDB game_type {gtype}) whose title differs from MARLA title"

    if check_title:
        best = max([_title_similarity(marla_title, cand.get("title"))] +
                   [_title_similarity(marla_title, n) for n in cand.get("alternative_names", [])])
        if best < 0.75:
            return "reject", f"title similarity to MARLA title '{marla_title}' only {best:.2f}"

    year = cand.get("release_year")
    year = int(year) if year and str(year).isdigit() else None
    eras = [PLATFORM_ERAS[p.lower()] for p in owned_platforms if p.lower() in PLATFORM_ERAS]

    if cand.get("platform_match"):
        # Only reject a non-original record released well after the platform's
        # market life (re-release compilations).
        if year and eras and gtype != 0 and all(year > e[1] + 2 for e in eras):
            return "reject", f"non-original record ({year}) released after owned platform era"
        return "accept", "platform match"

    if not (target_pids and cand.get("platform_ids")):
        return "accept", "no owned platform to verify against"
    if not year or not eras:
        return "fallback", "owned platform not listed and no era to verify"
    if all(year > e[1] + 2 for e in eras):
        return "reject", f"release year {year} after owned platform era {eras} and platform not listed"
    if any(e[0] - 1 <= year <= e[1] + 2 for e in eras):
        return "accept", "released during owned platform era"
    return "fallback", f"release year {year} predates owned platform era {eras}; possible port of an earlier work"

def get_owned_platforms(conn, occurrence_id):
    """Platform names on the physical artifacts linked to this Work (what MARLA owns)."""
    with conn.cursor() as cur:
        cur.execute("""
            SELECT DISTINCT li.idno
            FROM ca_objects_x_occurrences x
            JOIN ca_objects o ON o.object_id = x.object_id AND o.deleted = 0
            JOIN ca_attributes a ON a.table_num = 57 AND a.row_id = o.object_id
            JOIN ca_metadata_elements me ON me.element_id = a.element_id AND me.element_code = 'platform'
            JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id
            JOIN ca_list_items li ON li.item_id = v.item_id
            WHERE x.occurrence_id = %s;
        """, (occurrence_id,))
        return [r["idno"] for r in cur.fetchall() if r["idno"] and r["idno"].lower() not in ("multi-platform", "print")]

def purge_work_source_data(conn, occurrence_id, sources, dry_run=True):
    """Remove attributes and media from the given external sources on one Work.
    Never touches value_source = 'internal'."""
    sources = [s for s in sources if s != "internal"]
    if not sources:
        return
    ph = ",".join(["%s"] * len(sources))
    with conn.cursor() as cur:
        cur.execute(f"SELECT count(*) AS n FROM ca_attributes WHERE table_num = 67 AND row_id = %s AND value_source IN ({ph});", (occurrence_id, *sources))
        n_attr = cur.fetchone()["n"]
        cur.execute(f"""
            SELECT r.representation_id FROM ca_object_representations_x_occurrences rx
            JOIN ca_object_representations r ON r.representation_id = rx.representation_id
            JOIN ca_list_items li ON li.item_id = r.source_id
            WHERE rx.occurrence_id = %s AND r.deleted = 0 AND li.idno IN ({ph});
        """, (occurrence_id, *sources))
        rep_ids = [r["representation_id"] for r in cur.fetchall()]
        print(f"  [Purge {'/'.join(sources)}] {n_attr} attributes, {len(rep_ids)} representations" + (" (dry run)" if dry_run else ""))
        if dry_run:
            return
        cur.execute(f"""
            DELETE v FROM ca_attribute_values v JOIN ca_attributes a ON a.attribute_id = v.attribute_id
            WHERE a.table_num = 67 AND a.row_id = %s AND a.value_source IN ({ph});
        """, (occurrence_id, *sources))
        cur.execute(f"DELETE FROM ca_attributes WHERE table_num = 67 AND row_id = %s AND value_source IN ({ph});", (occurrence_id, *sources))
        for rid in rep_ids:
            cur.execute("DELETE FROM ca_object_representations_x_occurrences WHERE representation_id = %s;", (rid,))
            cur.execute("DELETE FROM ca_objects_x_object_representations WHERE representation_id = %s;", (rid,))
            cur.execute("UPDATE ca_object_representations SET deleted = 1 WHERE representation_id = %s;", (rid,))
    conn.commit()

def normalize_title_for_search(title):
    t = title.replace("³", " 3").replace("²", " 2").replace("•", " ")
    t = re.sub(r'\{[^\}]+\}', '', t)
    t = re.sub(r'\((Starter Pack|Deluxe Edition|5th Anniversary Edition|Special Edition)\)', '', t, flags=re.IGNORECASE)
    t = re.sub(r': (Battle Chest|Gold Pack|Diamond|Starter Pack)', '', t, flags=re.IGNORECASE)
    return t.strip()

def titles_compatible(marla_title, canonical_title, alt_titles=None):
    if not canonical_title:
        return True
    m_clean = re.sub(r'[^a-z0-9 ]', '', marla_title.lower()).split()
    c_clean = re.sub(r'[^a-z0-9 ]', '', canonical_title.lower()).split()

    if len(marla_title.strip()) <= 1:
        return False

    m_set = set(m_clean)
    c_set = set(c_clean)
    stop_words = {"the", "a", "an", "and", "or", "of", "in", "for", "by", "on", "at", "to", "with", "de", "vol", "edition", "version"}
    m_sig = m_set - stop_words
    c_sig = c_set - stop_words

    if not m_sig or not c_sig:
        return True

    # Check containment ratio: at least 50% of the shorter title's significant words must match
    min_len = min(len(m_sig), len(c_sig))
    common = m_sig.intersection(c_sig)
    if len(common) / min_len >= 0.50:
        return True

    if alt_titles:
        for alt in alt_titles:
            a_set = set(re.sub(r'[^a-z0-9 ]', '', alt.lower()).split()) - stop_words
            if a_set:
                min_alt = min(len(m_sig), len(a_set))
                if len(m_sig.intersection(a_set)) / min_alt >= 0.50:
                    return True

    if "".join(m_clean) in "".join(c_clean) or "".join(c_clean) in "".join(m_clean):
        return True

    return False

def load_config():
    config = {
        "preferred_image_source": "steamgriddb",
        "twitch_client_id": os.environ.get("TWITCH_CLIENT_ID", os.environ.get("IGDB_CLIENT_ID", "")),
        "twitch_client_secret": os.environ.get("TWITCH_CLIENT_SECRET", os.environ.get("IGDB_CLIENT_SECRET", "")),
        "steamgriddb_api_key": os.environ.get("STEAMGRIDDB_API_KEY", ""),
        "mobygames_api_key": os.environ.get("MOBYGAMES_API_KEY", ""),
        "rate_limit_delay_seconds": 0.5,
        "confidence_threshold": 0.85
    }
    if os.path.exists(CONFIG_PATH):
        try:
            with open(CONFIG_PATH, "r") as f:
                config.update(json.load(f))
        except Exception as e:
            print(f"Warning: Could not read {CONFIG_PATH}: {e}", file=sys.stderr)

    for env_k, cfg_k in [
        ("TWITCH_CLIENT_ID", "twitch_client_id"),
        ("TWITCH_CLIENT_SECRET", "twitch_client_secret"),
        ("STEAMGRIDDB_API_KEY", "steamgriddb_api_key"),
        ("MOBYGAMES_API_KEY", "mobygames_api_key")
    ]:
        if os.environ.get(env_k):
            config[cfg_k] = os.environ.get(env_k)

    return config

def load_authority_crosswalk():
    if os.path.exists(CROSSWALK_PATH):
        try:
            with open(CROSSWALK_PATH, "r") as f:
                return json.load(f)
        except Exception as e:
            print(f"Warning: Could not load {CROSSWALK_PATH}: {e}", file=sys.stderr)
    return {}

def get_connection():
    return pymysql.connect(
        host=os.environ.get("CA_DB_HOST", "127.0.0.1"),
        port=int(os.environ.get("CA_DB_PORT", "3306")),
        user=os.environ.get("CA_DB_USER", "ca_user"),
        password=db_password(),
        database=os.environ.get("CA_DB_NAME", "collectiveaccess"),
        charset="utf8mb4",
        cursorclass=pymysql.cursors.DictCursor
    )

# -------------------------------------------------------------------------
# API Clients
# -------------------------------------------------------------------------
class IGDBClient:
    """Client for IGDB v4 API via Twitch OAuth2 token exchange."""
    AUTH_URL = "https://id.twitch.tv/oauth2/token"
    API_URL = "https://api.igdb.com/v4/games"

    def __init__(self, client_id, client_secret, delay=0.5):
        self.client_id = client_id
        self.client_secret = client_secret
        self.delay = delay
        self.token = None
        self.token_expiry = 0.0
        self.last_req_time = 0.0

    def get_token(self):
        if not self.client_id or not self.client_secret:
            return None
        now = time.time()
        if self.token and now < self.token_expiry - 30.0:
            return self.token

        try:
            params = {
                "client_id": self.client_id,
                "client_secret": self.client_secret,
                "grant_type": "client_credentials"
            }
            resp = requests.post(self.AUTH_URL, data=params, timeout=10)
            if resp.status_code == 200:
                data = resp.json()
                self.token = data.get("access_token")
                self.token_expiry = time.time() + data.get("expires_in", 3600)
                return self.token
            else:
                print(f"[IGDB Auth Error] HTTP {resp.status_code}: {resp.text}", file=sys.stderr)
                return None
        except Exception as e:
            print(f"[IGDB Auth Exception] {e}", file=sys.stderr)
            return None

    def _query(self, apicalypse_query):
        token = self.get_token()
        if not token:
            return None
        elapsed = time.time() - self.last_req_time
        if elapsed < self.delay:
            time.sleep(self.delay - elapsed)

        headers = {
            "Client-ID": self.client_id,
            "Authorization": f"Bearer {token}",
            "Content-Type": "text/plain"
        }
        try:
            resp = requests.post(self.API_URL, data=apicalypse_query, headers=headers, timeout=15)
            self.last_req_time = time.time()
            if resp.status_code == 200:
                return resp.json()
            else:
                print(f"[IGDB API Error] HTTP {resp.status_code}: {resp.text[:120]}", file=sys.stderr)
                return None
        except Exception as e:
            print(f"[IGDB Query Exception] {e}", file=sys.stderr)
            return None

    def get_game_by_id(self, igdb_id):
        query = f'''where id = {int(igdb_id)};
fields id, name, slug, summary, storyline, first_release_date, total_rating_count, hypes, game_type,
       cover.image_id, cover.url,
       involved_companies.developer, involved_companies.publisher, involved_companies.company.name,
       platforms.id, platforms.name,
       alternative_names.name;'''
        raw = self._query(query)
        if raw and len(raw) > 0:
            return self._normalize_game(raw[0])
        return None

    def get_game_by_slug(self, slug, target_platform_ids=None):
        if not slug:
            return None
        slug_clean = slug.strip().lower()
        # Query primary slug and common hyphen variations
        slug_var = slug_clean.replace("-s-", "s-") if "-s-" in slug_clean else slug_clean.replace("s-", "-s-")
        query = f'''where slug = ("{slug_clean}", "{slug_var}");
fields id, name, slug, summary, storyline, first_release_date, total_rating_count, hypes, game_type,
       cover.image_id, cover.url,
       involved_companies.developer, involved_companies.publisher, involved_companies.company.name,
       platforms.id, platforms.name,
       alternative_names.name;'''
        raw = self._query(query)
        if not raw:
            return None

        candidates = [self._normalize_game(g) for g in raw]
        if not target_platform_ids:
            return candidates[0]

        # Prioritize candidate whose platforms intersect with target_platform_ids
        for c in candidates:
            c_pids = c.get("platform_ids", [])
            if any(pid in target_platform_ids for pid in c_pids):
                return c

        # No slug candidate lists the owned platform: return the first one and let
        # validate_igdb_candidate() decide (release-year window, remake gate).
        return candidates[0]

    def search_game(self, title, limit=50, target_platform_ids=None, allow_bootleg=False):
        safe_title = title.replace('"', '\\"')
        query = f'''search "{safe_title}";
fields id, name, slug, summary, storyline, first_release_date, total_rating_count, hypes, status, game_type,
       cover.image_id, cover.url,
       involved_companies.developer, involved_companies.publisher, involved_companies.company.name,
       platforms.id, platforms.name,
       alternative_names.name;
limit {limit};'''
        raw = self._query(query)
        if not raw:
            return []

        results = []
        bootleg_pattern = re.compile(r'\b(pirate|bootleg|multicart|unlicensed|rom hack|fangame)\b', re.IGNORECASE)

        for g in raw:
            # 1. Filter cancelled / rumored prototypes
            status = g.get("status")
            if status in (6, 7):
                continue

            # 2. Filter bootlegs unless explicitly allowed
            summary_text = (g.get("summary") or "") + " " + (g.get("name") or "")
            if not allow_bootleg and bootleg_pattern.search(summary_text):
                continue

            norm = self._normalize_game(g, target_title=title, target_platform_ids=target_platform_ids)
            results.append(norm)

        # Rank candidates: platform match -> similarity -> mainline game -> non-future -> popularity
        def rank_key(x):
            plat = 2 if x.get("platform_match") else (1 if not target_platform_ids else 0)
            sim = round(x.get("similarity_score", 0.0), 2)
            # Mainline game preferred over remake / remaster / mod
            gtype = 0 if x.get("game_type") == 0 else -1
            fut = -1 if x.get("is_future") else 0
            pop = x.get("popularity", 0)
            return (plat, sim, gtype, fut, pop)

        results.sort(key=rank_key, reverse=True)
        return results

    def _normalize_game(self, g, target_title="", target_platform_ids=None):
        name = g.get("name", "")
        summary = g.get("summary") or g.get("storyline") or ""

        release_date = None
        release_year = None
        if g.get("first_release_date"):
            try:
                dt = datetime.datetime.fromtimestamp(g["first_release_date"], tz=datetime.timezone.utc)
                release_date = dt.strftime("%Y-%m-%d")
                release_year = str(dt.year)
            except Exception:
                pass

        devs = []
        pubs = []
        for ic in g.get("involved_companies", []):
            comp = ic.get("company", {})
            c_name = comp.get("name")
            if c_name:
                if ic.get("developer") and c_name not in devs:
                    devs.append(c_name)
                if ic.get("publisher") and c_name not in pubs:
                    pubs.append(c_name)

        cover_url = None
        if g.get("cover") and g["cover"].get("image_id"):
            img_id = g["cover"]["image_id"]
            cover_url = f"https://images.igdb.com/igdb/image/upload/t_1080p/{img_id}.jpg"

        alt_names = [an.get("name") for an in g.get("alternative_names", []) if an.get("name")]
        platform_objs = g.get("platforms", []) or []
        platforms = [p.get("name") for p in platform_objs if p.get("name")]
        platform_ids = [p.get("id") for p in platform_objs if p.get("id")]

        platform_match = False
        if target_platform_ids and platform_ids:
            if any(pid in target_platform_ids for pid in platform_ids):
                platform_match = True

        similarity = 0.0
        if target_title:
            sims = [difflib.SequenceMatcher(None, target_title.lower(), name.lower()).ratio()]
            for alt in alt_names:
                sims.append(difflib.SequenceMatcher(None, target_title.lower(), alt.lower()).ratio())
            similarity = max(sims)

            # Suffix / sequel penalty
            num_pattern = re.compile(r'\b(\d+|ii|iii|iv|v|vi|vii|viii|ix|x)\b', re.IGNORECASE)
            target_has_num = bool(num_pattern.search(target_title))
            cand_has_num = bool(num_pattern.search(name))
            if not target_has_num and cand_has_num:
                similarity = max(0.0, similarity - 0.35)

        is_future = False
        if release_year:
            try:
                if int(release_year) > 2026:
                    is_future = True
            except ValueError:
                pass

        popularity = (g.get("total_rating_count") or 0) + (g.get("hypes") or 0)

        return {
            "igdb_id": str(g.get("id")),
            "title": name,
            "slug": g.get("slug", ""),
            "description": summary,
            "release_date": release_date,
            "release_year": release_year,
            "developers": devs,
            "publishers": pubs,
            "cover_url": cover_url,
            "alternative_names": alt_names,
            "platforms": platforms,
            "platform_ids": platform_ids,
            "platform_match": platform_match,
            "game_type": g.get("game_type", 0),
            "is_future": is_future,
            "source_url": f"https://www.igdb.com/games/{g.get('id')}",
            "attribution_note": "Metadata and box art provided by IGDB (Twitch Interactive)",
            "similarity_score": similarity,
            "popularity": popularity
        }

class SteamGridDBClient:
    """Client for SteamGridDB v2 API (vertical poster artwork)."""
    BASE_URL = "https://www.steamgriddb.com/api/v2"

    def __init__(self, api_key, delay=0.5):
        self.api_key = api_key
        self.delay = delay
        self.last_req_time = 0.0

    def _headers(self):
        return {"Authorization": f"Bearer {self.api_key}"}

    def _get(self, endpoint, params=None):
        if not self.api_key:
            return None
        elapsed = time.time() - self.last_req_time
        if elapsed < self.delay:
            time.sleep(self.delay - elapsed)

        url = f"{self.BASE_URL}{endpoint}"
        try:
            resp = requests.get(url, params=params, headers=self._headers(), timeout=15)
            self.last_req_time = time.time()
            if resp.status_code == 200:
                return resp.json()
            return None
        except Exception as e:
            print(f"[SteamGridDB Error] {e}", file=sys.stderr)
            return None

    def get_game_by_steam_app(self, steam_app_id):
        data = self._get(f"/games/steam/{steam_app_id}")
        if data and data.get("success") and data.get("data"):
            return data["data"]
        return None

    def search_game(self, query):
        data = self._get(f"/search/autocomplete/{query}")
        if data and data.get("success") and data.get("data"):
            return data["data"][0]
        return None

    def get_vertical_grids(self, game_id):
        data = self._get(f"/grids/game/{game_id}", {"dimensions": "600x900", "types": "static"})
        if data and data.get("success") and data.get("data"):
            return data["data"]
        return []

class MobyGamesClient:
    """Client for MobyGames API (canonical title and details)."""
    BASE_URL = "https://api.mobygames.com/v1"

    def __init__(self, api_key, delay=1.0):
        self.api_key = api_key
        self.delay = delay
        self.last_req_time = 0.0

    def get_game_by_id(self, game_id):
        if not self.api_key:
            return None
        elapsed = time.time() - self.last_req_time
        if elapsed < self.delay:
            time.sleep(self.delay - elapsed)

        url = f"{self.BASE_URL}/games/{game_id}"
        try:
            resp = requests.get(url, params={"api_key": self.api_key}, timeout=15)
            self.last_req_time = time.time()
            if resp.status_code == 200:
                return resp.json()
            return None
        except Exception as e:
            print(f"[MobyGames Error] {e}", file=sys.stderr)
            return None

# -------------------------------------------------------------------------
# CollectiveAccess Database Operations
# -------------------------------------------------------------------------
def get_element_map(conn):
    with conn.cursor() as cur:
        cur.execute("SELECT element_id, element_code FROM ca_metadata_elements WHERE deleted = 0;")
        rows = cur.fetchall()
        return {r["element_code"]: r["element_id"] for r in rows}

def get_representation_source_map(conn):
    with conn.cursor() as cur:
        cur.execute("""
            SELECT i.item_id, i.idno, l.name_singular
            FROM ca_list_items i
            JOIN ca_lists li ON i.list_id = li.list_id
            JOIN ca_list_item_labels l ON i.item_id = l.item_id
            WHERE li.list_code = 'object_representation_sources' AND l.is_preferred = 1;
        """)
        rows = cur.fetchall()
        return {r["idno"]: r["item_id"] for r in rows}

def get_work_attributes(conn, occurrence_id):
    with conn.cursor() as cur:
        cur.execute("""
            SELECT e.element_code, a.attribute_id, a.value_source, v.value_longtext1
            FROM ca_attributes a
            JOIN ca_metadata_elements e ON a.element_id = e.element_id
            JOIN ca_attribute_values v ON a.attribute_id = v.attribute_id
            WHERE a.table_num = 67 AND a.row_id = %s;
        """, (occurrence_id,))
        rows = cur.fetchall()
        return {r["element_code"]: {"attribute_id": r["attribute_id"], "value_source": r["value_source"], "value": r["value_longtext1"]} for r in rows}

def is_video_game_work(conn, occurrence_id):
    with conn.cursor() as cur:
        cur.execute("""
            SELECT o.type_id
            FROM ca_objects_x_occurrences oxo
            JOIN ca_objects o ON oxo.object_id = o.object_id
            WHERE oxo.occurrence_id = %s AND o.deleted = 0;
        """, (occurrence_id,))
        types = [r["type_id"] for r in cur.fetchall()]
        if not types:
            return True
        return any(t in (24, 32) for t in types)

def is_bootleg_object(conn, occurrence_id):
    with conn.cursor() as cur:
        cur.execute("""
            SELECT v.item_id, v.value_longtext1
            FROM ca_objects_x_occurrences oxo
            JOIN ca_attributes a ON a.table_num = 57 AND a.row_id = oxo.object_id
            JOIN ca_metadata_elements me ON a.element_id = me.element_id
            JOIN ca_attribute_values v ON a.attribute_id = v.attribute_id
            WHERE oxo.occurrence_id = %s AND me.element_code = 'marla_classification';
        """, (occurrence_id,))
        for r in cur.fetchall():
            val = (r.get("value_longtext1") or "").lower()
            if r.get("item_id") == 203 or "bootleg" in val or "unofficial" in val:
                return True
        return False

def get_works_for_enrichment(conn, limit=None, search_title=None, work_id=None, unenriched_only=False):
    with conn.cursor() as cur:
        query = """
            SELECT occ.occurrence_id, occ.idno, lbl.name AS title,
                   igdb.value_longtext1 AS igdb_id,
                   sgdb.value_longtext1 AS steamgriddb_id,
                   moby.value_longtext1 AS mobygames_id,
                   wdata.value_longtext1 AS wikidata_id
            FROM ca_occurrences occ
            JOIN ca_occurrence_labels lbl ON occ.occurrence_id = lbl.occurrence_id AND lbl.is_preferred = 1
            LEFT JOIN (
                SELECT a.row_id, v.value_longtext1 
                FROM ca_attributes a 
                JOIN ca_metadata_elements e ON a.element_id = e.element_id 
                JOIN ca_attribute_values v ON a.attribute_id = v.attribute_id 
                WHERE e.element_code = 'igdb_id' AND a.table_num = 67
            ) igdb ON occ.occurrence_id = igdb.row_id
            LEFT JOIN (
                SELECT a.row_id, v.value_longtext1 
                FROM ca_attributes a 
                JOIN ca_metadata_elements e ON a.element_id = e.element_id 
                JOIN ca_attribute_values v ON a.attribute_id = v.attribute_id 
                WHERE e.element_code = 'steamgriddb_id' AND a.table_num = 67
            ) sgdb ON occ.occurrence_id = sgdb.row_id
            LEFT JOIN (
                SELECT a.row_id, v.value_longtext1 
                FROM ca_attributes a 
                JOIN ca_metadata_elements e ON a.element_id = e.element_id 
                JOIN ca_attribute_values v ON a.attribute_id = v.attribute_id 
                WHERE e.element_code = 'mobygames_id' AND a.table_num = 67
            ) moby ON occ.occurrence_id = moby.row_id
            LEFT JOIN (
                SELECT a.row_id, v.value_longtext1 
                FROM ca_attributes a 
                JOIN ca_metadata_elements e ON a.element_id = e.element_id 
                JOIN ca_attribute_values v ON a.attribute_id = v.attribute_id 
                WHERE e.element_code = 'wikidata_id' AND a.table_num = 67
            ) wdata ON occ.occurrence_id = wdata.row_id
            WHERE occ.deleted = 0
        """
        params = []
        if work_id:
            query += " AND occ.occurrence_id = %s"
            params.append(work_id)
        elif search_title:
            query += " AND lbl.name LIKE %s"
            params.append(f"%{search_title}%")

        if unenriched_only:
            query += " AND (igdb.value_longtext1 IS NULL OR igdb.value_longtext1 = '')"

        query += " ORDER BY occ.occurrence_id"
        if limit:
            query += f" LIMIT {int(limit)}"

        cur.execute(query, tuple(params))
        return cur.fetchall()

def should_promote_canonical_title(marla_title, canonical_title):
    if not canonical_title or marla_title.strip().lower() == canonical_title.strip().lower():
        return False

    # Always promote canonical English title if the current title contains non-Latin script (CJK, etc.)
    if re.search(r"[\u0400-\u04FF\u0590-\u05FF\u0600-\u06FF\u3000-\u9FFF\uAC00-\uD7AF]", marla_title):
        return True

    # Curatorial store/retailer branding variants that must remain primary on Works (e.g. Sears Tele-Games)
    protected_keywords = [
        "target fun", "tele-games", "gunslinger", "tank plus", "speedway",
        "speed punks"
    ]
    m_lower = marla_title.strip().lower()
    for kw in protected_keywords:
        if kw in m_lower:
            return False

    # Promote English canonical titles over regional Japanese titles
    regional_japanese_titles = [
        "super donkey kong", "mario tennis gc", "baku bomberman",
        "sakura taisen", "kamaitachi no yoru"
    ]
    for rj in regional_japanese_titles:
        if rj in m_lower:
            return True

    # Short placeholder like "m" -> promote
    if len(m_lower) <= 2:
        return True

    # Superscript normalization e.g. Doom³ -> Doom 3
    if normalize_title_for_search(marla_title).lower() == canonical_title.lower():
        return True

    # Missing brand prefix e.g. "Aladdin" -> "Disney's Aladdin"
    brand_prefixes = [
        "disney's ", "disney ", "disney•pixar ", "pixar ",
        "tom clancy's ", "sid meier's ", "clive barker's ",
        "american mcgee's ", "tony hawk's ", "colin mcrae "
    ]
    c_lower = canonical_title.strip().lower()
    for bp in brand_prefixes:
        if c_lower.startswith(bp) and c_lower[len(bp):].strip() == m_lower:
            return True

    return False

def handle_title_alignment(conn, occurrence_id, marla_title, canonical_title, dry_run=True):
    """
    Manages primary and alternative titles between MARLA catalog and external authorities.
    If the MARLA title is a legitimate Sears/regional/retailer variant, keep MARLA title
    as preferred and add canonical title as alternative.
    If MARLA title was a truncated informal shorthand (e.g. Aladdin), promote canonical title
    as preferred and keep former MARLA title as alternative.
    """
    if not canonical_title or not canonical_title.strip():
        return marla_title

    canonical_title = canonical_title.strip()
    if canonical_title.lower() == marla_title.lower():
        return canonical_title

    promote = should_promote_canonical_title(marla_title, canonical_title)

    with conn.cursor() as cur:
        cur.execute("""
            SELECT label_id, name, is_preferred
            FROM ca_occurrence_labels
            WHERE occurrence_id = %s;
        """, (occurrence_id,))
        labels = cur.fetchall()

        pref_label = next((l for l in labels if l["is_preferred"] == 1), None)
        existing_canonical = next((l for l in labels if l["name"].strip().lower() == canonical_title.lower()), None)

        if promote:
            print(f"  [Title Promotion] Changing preferred title to canonical '{canonical_title}' (former MARLA title '{marla_title}' retained as alternative)")
            if not dry_run:
                if pref_label:
                    cur.execute("UPDATE ca_occurrence_labels SET is_preferred = 0 WHERE label_id = %s;", (pref_label["label_id"],))
                if existing_canonical:
                    cur.execute("UPDATE ca_occurrence_labels SET is_preferred = 1 WHERE label_id = %s;", (existing_canonical["label_id"],))
                else:
                    name_sort = canonical_title.lower()[:255]
                    cur.execute("""
                        INSERT INTO ca_occurrence_labels (occurrence_id, locale_id, type_id, name, name_sort, source_info, is_preferred, access, notes)
                        VALUES (%s, 1, NULL, %s, %s, '', 1, 1, '');
                    """, (occurrence_id, canonical_title, name_sort))
                conn.commit()
            return canonical_title
        else:
            print(f"  [Title Preserved] Preserving curatorial title '{marla_title}' as primary (adding canonical '{canonical_title}' as alternative title)")
            if not dry_run and not existing_canonical:
                name_sort = canonical_title.lower()[:255]
                cur.execute("""
                    INSERT INTO ca_occurrence_labels (occurrence_id, locale_id, type_id, name, name_sort, source_info, is_preferred, access, notes)
                    VALUES (%s, 1, NULL, %s, %s, '', 0, 1, '');
                """, (occurrence_id, canonical_title, name_sort))
                conn.commit()
            return marla_title

def set_canonical_preferred_title(conn, occurrence_id, canonical_title, dry_run=True):
    return handle_title_alignment(conn, occurrence_id, "", canonical_title, dry_run=dry_run)

def set_text_attribute(conn, occurrence_id, element_code, value, source, elem_map, existing_attrs, dry_run=True):
    if not value or not str(value).strip():
        return False
    value = str(value).strip()
    elem_id = elem_map.get(element_code)
    if not elem_id:
        print(f"  [{element_code}] ERROR: Element code '{element_code}' not defined in CollectiveAccess schema.")
        return False

    existing = existing_attrs.get(element_code)
    if existing:
        if existing["value_source"] == "internal":
            print(f"  [{element_code}] PRESERVED internal curatorial value: '{existing['value']}'. Skipping {source}.")
            return False
        if existing["value"] == value and existing["value_source"] == source:
            return True
        print(f"  [{element_code}] UPDATE ({source}): '{value[:80] + '...' if len(value) > 80 else value}' (replaces {existing['value_source']})")
        if not dry_run:
            with conn.cursor() as cur:
                cur.execute("UPDATE ca_attributes SET value_source = %s WHERE attribute_id = %s;", (source, existing["attribute_id"]))
                cur.execute("UPDATE ca_attribute_values SET value_longtext1 = %s WHERE attribute_id = %s;", (value, existing["attribute_id"]))
            conn.commit()
        return True
    else:
        print(f"  [{element_code}] SET ({source}): '{value[:80] + '...' if len(value) > 80 else value}'")
        if not dry_run:
            with conn.cursor() as cur:
                cur.execute("""
                    INSERT INTO ca_attributes (element_id, locale_id, table_num, row_id, value_source)
                    VALUES (%s, 1, 67, %s, %s);
                """, (elem_id, occurrence_id, source))
                attr_id = cur.lastrowid
                cur.execute("""
                    INSERT INTO ca_attribute_values (element_id, attribute_id, value_longtext1, source_info)
                    VALUES (%s, %s, %s, '');
                """, (elem_id, attr_id, value))
            conn.commit()
        return True

def _compute_date_decimals(date_str):
    parts = date_str.strip().split("-")
    year = int(parts[0])
    month = int(parts[1]) if len(parts) > 1 else 1
    day = int(parts[2]) if len(parts) > 2 else 1
    dec1 = float(f"{year}.{month:02d}{day:02d}")
    dec2 = float(f"{year}.{month:02d}{day:02d}235959")
    sortable = f"{dec1:023.12f}/{dec2:023.12f}"
    return dec1, dec2, sortable

def set_date_attribute(conn, occurrence_id, date_str, source, elem_map, existing_attrs, dry_run=True):
    if not date_str:
        return False
    elem_id = elem_map.get("release_date")
    if not elem_id:
        return False

    existing = existing_attrs.get("release_date")
    if existing:
        if existing["value_source"] == "internal":
            print(f"  [release_date] PRESERVED internal curatorial date: '{existing['value']}'. Skipping {source}.")
            return False
        if existing["value"] == date_str and existing["value_source"] == source:
            return True
        print(f"  [release_date] UPDATE ({source}): '{date_str}' (replaces {existing['value_source']})")
        if not dry_run:
            dec1, dec2, sortable = _compute_date_decimals(date_str)
            with conn.cursor() as cur:
                cur.execute("UPDATE ca_attributes SET value_source = %s WHERE attribute_id = %s;", (source, existing["attribute_id"]))
                cur.execute("""
                    UPDATE ca_attribute_values 
                    SET value_longtext1 = %s, value_decimal1 = %s, value_decimal2 = %s, value_sortable = %s
                    WHERE attribute_id = %s;
                """, (date_str, dec1, dec2, sortable, existing["attribute_id"]))
            conn.commit()
        return True
    else:
        print(f"  [release_date] SET ({source}): '{date_str}'")
        if not dry_run:
            dec1, dec2, sortable = _compute_date_decimals(date_str)
            with conn.cursor() as cur:
                cur.execute("""
                    INSERT INTO ca_attributes (element_id, locale_id, table_num, row_id, value_source)
                    VALUES (%s, 1, 67, %s, %s);
                """, (elem_id, occurrence_id, source))
                attr_id = cur.lastrowid
                cur.execute("""
                    INSERT INTO ca_attribute_values (element_id, attribute_id, value_longtext1, value_decimal1, value_decimal2, value_sortable, source_info)
                    VALUES (%s, %s, %s, %s, %s, %s, '');
                """, (elem_id, attr_id, date_str, dec1, dec2, sortable))
            conn.commit()
        return True

def get_existing_representation_sources_for_work(conn, occurrence_id):
    with conn.cursor() as cur:
        cur.execute("""
            SELECT DISTINCT lil.name_singular as source_name, r.source_id, li.idno
            FROM ca_object_representations_x_occurrences oxo
            JOIN ca_object_representations r ON oxo.representation_id = r.representation_id
            LEFT JOIN ca_list_items li ON r.source_id = li.item_id
            LEFT JOIN ca_list_item_labels lil ON li.item_id = lil.item_id AND lil.is_preferred = 1
            WHERE oxo.occurrence_id = %s AND r.deleted = 0;
        """, (occurrence_id,))
        rows = cur.fetchall()
        sources = set()
        for r in rows:
            if r.get("idno"):
                sources.add(r["idno"].lower())
            if r.get("source_name"):
                sources.add(r["source_name"].lower())
        return sources

def attach_media_to_work(occurrence_id, image_url, source_name, is_primary, rank, rep_source_map, dry_run=True):
    print(f"  [Artwork Ingestion] Attaching {source_name} image (Primary={is_primary}, Rank={rank}): {image_url}")
    if dry_run:
        return True

    ext = ".jpg"
    if ".png" in image_url.lower():
        ext = ".png"

    temp_dir = tempfile.mkdtemp(prefix="marla_enrich_")
    local_file = os.path.join(temp_dir, f"asset_{occurrence_id}_{source_name}{ext}")
    container_file = f"/tmp/asset_{occurrence_id}_{source_name}{ext}"

    try:
        resp = requests.get(image_url, stream=True, timeout=20)
        if resp.status_code != 200:
            print(f"  [Artwork Ingestion Error] Failed to download {image_url}: HTTP {resp.status_code}")
            return False

        with open(local_file, "wb") as f:
            for chunk in resp.iter_content(chunk_size=8192):
                f.write(chunk)

        subprocess.run(["podman", "cp", local_file, f"marla-ca-web:{container_file}"], check=True, capture_output=True)

        source_id = rep_source_map.get(source_name.lower()) or rep_source_map.get("internal", 164)
        cmd = [
            "podman", "exec", "-i", "marla-ca-web", "php",
            "/var/www/html/utils/attach_representation.php",
            "--occurrence-id", str(occurrence_id),
            "--image-path", container_file,
            "--source-id", str(source_id),
            "--rank", str(rank),
            "--is-primary", "1" if is_primary else "0"
        ]

        res = subprocess.run(cmd, capture_output=True, text=True)
        out = res.stdout.strip()
        try:
            data = json.loads(out)
            if data.get("success"):
                rep_id = data.get("representation_id")
                obj_cnt = len(data.get("linked_objects", []))
                print(f"  [Artwork Attached] Successfully attached representation ID {rep_id} (Linked to {obj_cnt} physical objects).")
                return True
            else:
                print(f"  [Artwork Ingestion Error] {data.get('error', out)}")
                return False
        except Exception:
            pass

        if "SUCCESS:" in out:
            rep_id = out.split("SUCCESS:")[1].split()[0]
            obj_cnt = out.split("Linked to")[1].split()[0] if "Linked to" in out else "0"
            print(f"  [Artwork Attached] Successfully attached representation ID {rep_id} (Linked to {obj_cnt} physical objects).")
            return True
        else:
            print(f"  [Artwork Ingestion Error] {out}")
            return False
    except Exception as e:
        print(f"  [Artwork Ingestion Exception] {e}")
        return False
    finally:
        try:
            if os.path.exists(local_file):
                os.remove(local_file)
            if os.path.exists(temp_dir):
                os.rmdir(temp_dir)
            subprocess.run(["podman", "exec", "-i", "marla-ca-web", "rm", "-f", container_file], capture_output=True)
        except Exception:
            pass

# -------------------------------------------------------------------------
# Core Enrichment Workflow
# -------------------------------------------------------------------------
def enrich_single_work(conn, work, config, igdb_client, sgdb_client, moby_client, crosswalk, elem_map, rep_source_map, dry_run=True, force_recheck=False):
    occ_id = work["occurrence_id"]
    marla_title = work["title"]
    existing_igdb_id = work.get("igdb_id")
    existing_sgdb_id = work.get("steamgriddb_id")

    print(f"\nWork [{occ_id}] '{marla_title}' (IGDB: {existing_igdb_id or 'none'}, SGDB: {existing_sgdb_id or 'none'}):")
    existing_attrs = get_work_attributes(conn, occ_id)
    platform_str = existing_attrs.get("platform", {}).get("value", "")
    moby_id = existing_attrs.get("mobygames_id", {}).get("value", "").strip()

    # 1. Gate 0: Non-video game items and Unlisted demo discs
    if moby_id == "Unlisted" or not is_video_game_work(conn, occ_id):
        print(f"  [Gate 0] Item is marked Unlisted or non-game. Preserving internal cataloging only.")
        return

    # 2. Gate 1: Authority Crosswalk Resolution (Wikidata / MobyGames)
    cw_entry = crosswalk.get(moby_id) if (moby_id and moby_id.isdigit()) else None
    canonical_title = None
    cw_slug = None
    cw_sgdb_id = None
    cw_steam_app = None
    cw_qid = None

    if cw_entry:
        c_title = cw_entry.get("canonical_title", "").strip()
        # Verify compatibility
        if c_title and not titles_compatible(marla_title, c_title):
            print(f"  [Authority Conflict] MARLA title '{marla_title}' contradicts authority title '{c_title}'. Bypassing crosswalk.")
            cw_entry = None
        else:
            canonical_title = c_title if c_title else None
            cw_slug = cw_entry.get("igdb_slug")
            cw_sgdb_id = cw_entry.get("steamgriddb_id")
            cw_steam_app = cw_entry.get("steam_app_id")
            cw_qid = cw_entry.get("wikidata_qid")
            print(f"  [Authority Crosswalk] Moby ID {moby_id} resolved via {cw_entry.get('source', 'crosswalk')}: QID '{cw_qid or 'none'}', Canonical '{canonical_title or marla_title}', IGDB Slug '{cw_slug or 'none'}'")

    # 3. Title Alignment runs after the IGDB step so a crosswalk entry that points
    # at a different edition never adds its title as an alternate label.
    # SteamGridDB search uses the MARLA title: crosswalk canonical titles can be
    # Japanese or point at the wrong edition (e.g. a remaster).
    lookup_title = marla_title

    # 4. Wikidata ID is stamped after the IGDB step, once the crosswalk entry has
    # been checked against the owned platform (see cw_rejected below).
    cw_rejected = False

    # 5. Fetch IGDB Metadata
    # Gate on the platforms MARLA physically owns. The Work's own platform list
    # includes every historical release ingested from IGDB, so it cannot be used
    # to verify a match.
    owned_platforms = get_owned_platforms(conn, occ_id)
    target_pids = get_target_platform_ids(";".join(owned_platforms)) if owned_platforms else get_target_platform_ids(platform_str)
    is_bootleg = is_bootleg_object(conn, occ_id)
    igdb_data = None

    def _with_platform_match(c):
        if c and target_pids:
            c["platform_match"] = any(pid in target_pids for pid in c.get("platform_ids", []))
        return c

    def _judge(c, label, check_title=False):
        verdict, reason = validate_igdb_candidate(c, marla_title, owned_platforms, target_pids, check_title=check_title)
        if verdict != "accept":
            print(f"  [IGDB {verdict.title()}] {label} '{c['title']}' (ID {c['igdb_id']}, {c.get('release_year')}): {reason}")
        return verdict

    fallback = None
    slug_cand = None
    if igdb_client and igdb_client.client_id:
        if existing_igdb_id:
            existing = _with_platform_match(igdb_client.get_game_by_id(existing_igdb_id))
            verdict = _judge(existing, "Existing match") if existing else "reject"
            if verdict == "accept":
                # A stored match that passes validation is kept even on
                # --recheck-enriched; rechecks only replace failing matches.
                igdb_data = existing
            elif verdict == "fallback":
                fallback = existing
            elif verdict == "reject" and existing:
                force_recheck = True
                print(f"  [IGDB] Existing match failed validation; searching for a replacement.")

        if not igdb_data and cw_slug:
            # Deterministic lookup by IGDB slug + platform
            cand = _with_platform_match(igdb_client.get_game_by_slug(cw_slug, target_platform_ids=target_pids))
            slug_cand = cand
            verdict = _judge(cand, "Slug candidate") if cand else "reject"
            if verdict == "reject" and cand:
                # The crosswalk resolved this Work's MobyGames ID to a different
                # edition. Its QID and SteamGridDB art follow the same wrong chain.
                cw_rejected = True
            if verdict == "accept":
                igdb_data = cand
                print(f"  [IGDB Slug Match] Resolved slug '{cw_slug}' -> ID {igdb_data['igdb_id']} ('{igdb_data['title']}')")
            elif verdict == "fallback" and not fallback:
                fallback = cand

        if not igdb_data:
            # Normalized search with platform gate and bootleg filter. Search the
            # MARLA title first: crosswalk canonical titles can be Japanese or wrong.
            thresh = config.get("confidence_threshold", 0.85)
            search_titles = [marla_title] + ([canonical_title] if canonical_title and canonical_title != marla_title else [])
            for st in search_titles:
                candidates = igdb_client.search_game(normalize_title_for_search(st), limit=50, target_platform_ids=target_pids, allow_bootleg=is_bootleg)
                for cand in candidates[:5]:
                    conf = cand.get("similarity_score", 0.0)
                    if not (conf >= thresh or (cand.get("platform_match") and conf >= 0.70)):
                        continue
                    verdict = _judge(cand, "Search candidate", check_title=True)
                    if verdict == "accept":
                        igdb_data = cand
                        break
                    if verdict == "fallback" and not fallback:
                        fallback = cand
                if igdb_data:
                    break

        # FRBR: the Work is the original IP. If the accepted record is only a port,
        # remake or remaster (IGDB game_type 11, 8, 9) of an earlier original we also found, keep the
        # original. A same-titled main game on the owned platform (Ninja Gaiden
        # 2004 vs 1988) is a different work and wins.
        if igdb_data and fallback and str(igdb_data["igdb_id"]) != str(fallback["igdb_id"]):
            fy, ay = fallback.get("release_year"), igdb_data.get("release_year")
            if igdb_data.get("game_type") in (8, 9, 11):
                print(f"  [IGDB Original] Preferring original '{fallback['title']}' ({fy}) over port record '{igdb_data['title']}' ({ay}).")
                igdb_data = None

        if not igdb_data and fallback:
            igdb_data = fallback
            print(f"  [IGDB Fallback] No better candidate; keeping earlier original '{fallback['title']}' (ID {fallback['igdb_id']}) as the Work.")

        # A previous IGDB match that is being replaced or was rejected leaves its
        # description, dates, companies, platforms and cover behind; clear them.
        if existing_igdb_id and force_recheck and (not igdb_data or str(igdb_data["igdb_id"]) != str(existing_igdb_id)):
            purge_work_source_data(conn, occ_id, ["igdb"], dry_run=dry_run)
            existing_attrs = get_work_attributes(conn, occ_id) if not dry_run else {k: v for k, v in existing_attrs.items() if v["value_source"] != "igdb"}
            if not igdb_data:
                print(f"  [IGDB] No validated match. Work keeps internal cataloging only.")

    if slug_cand and igdb_data and str(igdb_data["igdb_id"]) != str(slug_cand["igdb_id"]):
        # A different record won over the crosswalk's slug: the crosswalk entry
        # describes another edition or game.
        cw_rejected = True

    if cw_rejected:
        print(f"  [Authority Crosswalk] Rejected: MobyGames ID {moby_id} resolves to a different edition. Flag for curator review; not stamping QID or crosswalk art.")
        purge_work_source_data(conn, occ_id, ["wikidata", "steamgriddb"], dry_run=dry_run)
        existing_attrs = get_work_attributes(conn, occ_id) if not dry_run else {k: v for k, v in existing_attrs.items() if v["value_source"] not in ("wikidata", "steamgriddb")}
        cw_sgdb_id = None
        cw_steam_app = None
    else:
        handle_title_alignment(conn, occ_id, marla_title, canonical_title, dry_run=dry_run)
    if cw_qid and not cw_rejected:
        set_text_attribute(conn, occ_id, "wikidata_id", cw_qid, "wikidata", elem_map, existing_attrs, dry_run=dry_run)

    # 6. Stamp IGDB Metadata Attributes
    if igdb_data:
        print(f"  [IGDB Matched] '{igdb_data['title']}' (ID: {igdb_data['igdb_id']}, Match: {igdb_data.get('similarity_score', 0):.2f})")
        set_text_attribute(conn, occ_id, "igdb_id", igdb_data["igdb_id"], "igdb", elem_map, existing_attrs, dry_run=dry_run)

        if igdb_data.get("description"):
            set_text_attribute(conn, occ_id, "description", igdb_data["description"], "igdb", elem_map, existing_attrs, dry_run=dry_run)

        if igdb_data.get("release_date"):
            set_date_attribute(conn, occ_id, igdb_data["release_date"], "igdb", elem_map, existing_attrs, dry_run=dry_run)

        if igdb_data.get("developers"):
            dev_str = ", ".join(igdb_data["developers"])
            set_text_attribute(conn, occ_id, "developer", dev_str, "igdb", elem_map, existing_attrs, dry_run=dry_run)

        if igdb_data.get("publishers"):
            pub_str = ", ".join(igdb_data["publishers"])
            set_text_attribute(conn, occ_id, "publisher", pub_str, "igdb", elem_map, existing_attrs, dry_run=dry_run)

        set_text_attribute(conn, occ_id, "attribution_note", igdb_data["attribution_note"], "igdb", elem_map, existing_attrs, dry_run=dry_run)
        set_text_attribute(conn, occ_id, "source_url", igdb_data["source_url"], "igdb", elem_map, existing_attrs, dry_run=dry_run)

    # 7. Fetch & Attach Artwork (SteamGridDB vs IGDB)
    sgdb_url = None
    sgdb_game_id = cw_sgdb_id

    if sgdb_client and sgdb_client.api_key:
        if not sgdb_game_id and cw_steam_app:
            steam_game = sgdb_client.get_game_by_steam_app(cw_steam_app)
            if steam_game and steam_game.get("id"):
                sgdb_game_id = str(steam_game["id"])

        if not sgdb_game_id:
            search_title = normalize_title_for_search(lookup_title)
            sgdb_search = sgdb_client.search_game(search_title)
            if sgdb_search and sgdb_search.get("id"):
                sgdb_game_id = str(sgdb_search["id"])

        if sgdb_game_id:
            set_text_attribute(conn, occ_id, "steamgriddb_id", str(sgdb_game_id), "steamgriddb", elem_map, existing_attrs, dry_run=dry_run)
            grids = sgdb_client.get_vertical_grids(sgdb_game_id)
            if grids:
                sgdb_url = grids[0].get("url")
                print(f"  [SteamGridDB Poster] Found 600x900 poster: {sgdb_url} (Score: {grids[0].get('score', 0)})")

    igdb_cover_url = igdb_data.get("cover_url") if igdb_data else None
    if igdb_cover_url:
        print(f"  [IGDB Cover] Found high-res box art: {igdb_cover_url}")

    existing_rep_sources = get_existing_representation_sources_for_work(conn, occ_id)
    preferred_src = config.get("preferred_image_source", "steamgriddb")

    if preferred_src == "steamgriddb":
        if sgdb_url and igdb_cover_url:
            if "steamgriddb" not in existing_rep_sources:
                attach_media_to_work(occ_id, sgdb_url, "steamgriddb", is_primary=True, rank=1, rep_source_map=rep_source_map, dry_run=dry_run)
            if "igdb" not in existing_rep_sources:
                attach_media_to_work(occ_id, igdb_cover_url, "igdb", is_primary=False, rank=2, rep_source_map=rep_source_map, dry_run=dry_run)
        elif sgdb_url:
            if "steamgriddb" not in existing_rep_sources:
                attach_media_to_work(occ_id, sgdb_url, "steamgriddb", is_primary=True, rank=1, rep_source_map=rep_source_map, dry_run=dry_run)
        elif igdb_cover_url:
            if "igdb" not in existing_rep_sources:
                attach_media_to_work(occ_id, igdb_cover_url, "igdb", is_primary=True, rank=1, rep_source_map=rep_source_map, dry_run=dry_run)
    else:
        if igdb_cover_url and sgdb_url:
            if "igdb" not in existing_rep_sources:
                attach_media_to_work(occ_id, igdb_cover_url, "igdb", is_primary=True, rank=1, rep_source_map=rep_source_map, dry_run=dry_run)
            if "steamgriddb" not in existing_rep_sources:
                attach_media_to_work(occ_id, sgdb_url, "steamgriddb", is_primary=False, rank=2, rep_source_map=rep_source_map, dry_run=dry_run)
        elif igdb_cover_url:
            if "igdb" not in existing_rep_sources:
                attach_media_to_work(occ_id, igdb_cover_url, "igdb", is_primary=True, rank=1, rep_source_map=rep_source_map, dry_run=dry_run)
        elif sgdb_url:
            if "steamgriddb" not in existing_rep_sources:
                attach_media_to_work(occ_id, sgdb_url, "steamgriddb", is_primary=True, rank=1, rep_source_map=rep_source_map, dry_run=dry_run)

# -------------------------------------------------------------------------
# CLI Entrypoint
# -------------------------------------------------------------------------
def main():
    parser = argparse.ArgumentParser(description="MARLA Multi-Source Catalog Enrichment Engine")
    parser.add_argument("--dry-run", action="store_true", help="Preview enrichment without modifying database")
    parser.add_argument("--commit", action="store_true", help="Execute actual enrichment updates to database")
    parser.add_argument("--limit", type=int, default=5, help="Number of titles to process (default 5)")
    parser.add_argument("--all", action="store_true", help="Process all matching titles without limit")
    parser.add_argument("--unenriched-only", action="store_true", help="Only process titles without an existing IGDB ID")
    parser.add_argument("--recheck-enriched", action="store_true", help="Re-evaluate and correct already enriched records")
    parser.add_argument("--work-id", type=int, help="Enrich a single specific occurrence ID")
    parser.add_argument("--search", type=str, help="Search for titles matching substring")
    parser.add_argument("--set-preferred-source", choices=["steamgriddb", "igdb", "mobygames"], help="Update preferred primary artwork source in config")

    args = parser.parse_args()

    if args.set_preferred_source:
        cfg = load_config()
        cfg["preferred_image_source"] = args.set_preferred_source
        with open(CONFIG_PATH, "w") as f:
            json.dump(cfg, f, indent=2)
        print(f"Updated default artwork source preference to: '{args.set_preferred_source}'")
        return

    dry_run = not args.commit

    print("=" * 70)
    print(" MARLA Catalog Multi-Source Enrichment Engine")
    print(f" Mode: {'DRY RUN (Preview Only)' if dry_run else 'LIVE COMMIT'}")
    config = load_config()
    print(f" Preferred Image Source: {config.get('preferred_image_source')}")
    print(f" Twitch/IGDB Client ID: {'Configured' if config.get('twitch_client_id') else 'NOT SET'}")
    print(f" Twitch/IGDB Secret: {'Configured' if config.get('twitch_client_secret') else 'NOT SET'}")
    print(f" SteamGridDB API Key: {'Configured' if config.get('steamgriddb_api_key') else 'NOT SET'}")
    print(f" MobyGames API Key: {'Configured' if config.get('mobygames_api_key') else 'NOT SET'}")
    print("=" * 70)

    crosswalk = load_authority_crosswalk()
    print(f"Loaded authority crosswalk with {len(crosswalk)} indexed titles.")

    igdb_client = None
    if config.get("twitch_client_id") and config.get("twitch_client_secret"):
        igdb_client = IGDBClient(config["twitch_client_id"], config["twitch_client_secret"], delay=config.get("rate_limit_delay_seconds", 0.5))

    sgdb_client = None
    if config.get("steamgriddb_api_key"):
        sgdb_client = SteamGridDBClient(config["steamgriddb_api_key"], delay=config.get("rate_limit_delay_seconds", 0.5))

    moby_client = None
    if config.get("mobygames_api_key"):
        moby_client = MobyGamesClient(config["mobygames_api_key"])

    conn = get_connection()
    try:
        elem_map = get_element_map(conn)
        rep_source_map = get_representation_source_map(conn)
        effective_limit = None if args.all else args.limit
        unenriched = args.unenriched_only and not args.recheck_enriched
        works = get_works_for_enrichment(conn, limit=effective_limit, search_title=args.search, work_id=args.work_id, unenriched_only=unenriched)
        print(f"\nLoaded {len(works)} works for enrichment examination:")
        for w in works:
            enrich_single_work(conn, w, config, igdb_client, sgdb_client, moby_client, crosswalk, elem_map, rep_source_map, dry_run=dry_run, force_recheck=args.recheck_enriched)
    finally:
        conn.close()

    print("\n" + "=" * 70)
    if dry_run:
        print("Completed dry run. Use --commit to apply changes.")
    else:
        print("Live enrichment commit finished.")

if __name__ == "__main__":
    main()
