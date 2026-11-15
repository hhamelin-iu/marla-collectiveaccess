# MARLA CollectiveAccess Archival Engine & Catalog

This repository houses the core digital archive, metadata enrichment pipelines, staff cataloging configurations, and custom Pawtucket public interface for the **Media Arts Research and Learning Arcade (MARLA)** at Indiana University Indianapolis (Luddy School of Informatics, Computing, and Engineering).

---

## 1. Archival Architecture & Data Philosophy

MARLA adheres to the **FRBR (Functional Requirements for Bibliographic Records)** and museum archival standards by enforcing a clean, dual-entity hierarchy:

```
┌────────────────────────────────────────────────────────────────────────┐
│                        PLAYABLE WORK (ca_occurrences)                  │
│                                                                        │
│ • Abstract Intellectual Property / Game title (e.g. Final Fantasy VII) │
│ • Canonical English / Latin alphabet title                             │
│ • All historical released platforms (IGDB full cross-platform list)    │
│ • Vertical poster / box cover art (SteamGridDB / IGDB)                 │
│ • Canonical release year, developers, publishers, storyline            │
│ • External authority identifiers (IGDB, MobyGames, Wikidata, Steam)    │
└───────────────────────────────────┬────────────────────────────────────┘
                                    │ 1-to-Many
                                    │ (ca_objects_x_occurrences)
                                    ▼
┌────────────────────────────────────────────────────────────────────────┐
│                      PHYSICAL ARTIFACT (ca_objects)                    │
│                                                                        │
│ • Concrete accessioned holding in the arcade lab (e.g. #2024.1.1)      │
│ • Authentic regional title (e.g. 学ばう！囲碁小次郎, Super Donkey Kong)│
│ • Single authentic hardware platform (e.g. Nintendo Switch cartridge)  │
│ • Physical storage location (e.g. MARLA Unit 4, Shelf B)               │
│ • Physical condition grade (Mint, Fine, Good, Fair, Poor)              │
│ • Physical tag status and accession barcode                            │
│ • Component parts hierarchy (box, manual, disc 1, map insert)          │
└────────────────────────────────────────────────────────────────────────┘
```

### Why this separation matters:
1. **Curatorial Integrity:** Physical copies (`ca_objects`) retain their authentic Japanese, European, or North American packaging titles, Sears tele-games branding, and exact condition grades.
2. **Searchability & Discovery:** Playable Works (`ca_occurrences`) provide standardized canonical Latin/English titles so students and researchers can reliably find games.
3. **Hardware vs Platform Accuracy:** The Work reflects every system the game was ever released on historically (e.g. PC, Switch, PS4, Xbox), while the Artifact reflects only the concrete medium owned by MARLA.

---

## 2. Directory Structure

```
collectiveaccess/
├── docker/                            # Reproducible CollectiveAccess 2.0 Dockerfiles, Apache/PHP config, env-var setup
├── pawtucket/                         # Standalone Pawtucket child theme & plugin (zero core-file edits)
│   ├── conf/local/app.conf            # Marketing URL override
│   ├── plugins/marlaTheme/            # BrowseController redirect hook to marla theme Browse/Index
│   └── themes/marla/                  # Rivet 3 child theme (assets/pawtucket/css/marla.css, helpers/marlaHelpers.php, views/)
├── providence/                        # Global Providence UI branding (CSS + logo) & widget overrides
│   ├── app/widgets/recentlyCreated/   # Adds whole-artifacts vs components toggle in Recently Created widget
│   └── themes/default/
│       ├── css/local.css              # Global IU Crimson/slate theme, editor & inspector cards, Firefox field sizing
│       └── graphics/logos/marla_emblem.png # MARLA favicon emblem paired beside CollectiveAccess wordmark
├── data/                              # Legacy and raw input spreadsheets
├── import_ready/                      # Normalized CSV imports (Works, Objects, Parts)
├── mappings/                          # CollectiveAccess data importer mappings (XLSX)
├── profile/                           # Core XML installation profiles (marla_profile.xml)
├── tools/                             # Automation, enrichment, and administration scripts
│   ├── bootstrap_marla.php            # Unified idempotent schema/role/entity/UI bootstrapper (dry run or --apply)
│   ├── platform-icons/                # Curated SVG icons for gaming consoles & platforms
│   ├── providence_plugin/marlaIntake/ # MARLA Intake screen & global save/inspector hooks
│   │   ├── controllers/IntakeController.php # Intake endpoints & atomic save transaction
│   │   ├── lib/                       # MarlaGameSources, MarlaDonorHelper, MarlaCatalogLookup, MarlaIpJustification
│   │   └── themes/default/            # Modular CSS, JS (lot_editor, intake_*), and partials/
│   ├── enrich_catalog.py              # Legacy: post-hoc enrichment of the imported catalog
│   ├── ingest_igdb_platforms.py       # Ingests all historical release platforms from IGDB (legacy, do not rerun)
│   ├── align_work_english_titles.php  # Promotes English/Latin canonical titles on Works
│   ├── update_classification_names.php# Updates list 48 classifications to human-readable names
│   ├── clean_multi_platform.php       # Purges placeholder Multi-Platform attributes
│   ├── setup_marla_editor_uis.php     # Configures Providence CMS editorial screens
│   ├── upgrade_marla_schema_and_data.php # Schema definitions, custom elements, lists
│   ├── manage_provenance.py           # Audit logging and rollback tool for metadata
│   ├── authority_crosswalk.py         # Crosswalk generator linking MobyGames to Wikidata/IGDB
│   ├── authority_crosswalk.json       # Generated crosswalk dictionary (700+ game mappings)
│   ├── enrichment_config.json         # API keys and threshold settings (private)
│   ├── enrichment_config.example.json # Template for enrichment API keys
│   ├── deploy_pawtucket_theme.sh      # Deploys pawtucket/ (marla theme + marlaTheme plugin + local app.conf) & flushes cache
│   ├── deploy_providence_config.sh    # Deploys providence/, providence_patch/, marlaIntake plugin & runs bootstrap_marla.php
│   ├── providence_patch/              # Providence config overrides (local app.conf, ID numbering)
│   ├── intake_batch.py                # Batch accessioning from intake/*.csv (validate, then --apply)
│   ├── lint_catalog.py                # Read-only data integrity linter (lint_allowlist.json for exceptions)
│   ├── backup_marla.sh                # Nightly DB dump + media mirror, retention, --verify-restore
│   ├── systemd/                       # User timers for nightly backup and monthly restore test
│   ├── merge_duplicate_works.py       # Conservative merge of duplicate Works (logged)
│   └── split_work.php                 # Move an artifact off a Work that groups two different games
├── intake/                            # intake_template.csv (blank) and intake_example.csv
├── logs/                              # internal_data_changes.csv audit trail, enrichment run logs
├── docs/                              # Sweep records (SWEEP_2026-11-03.md)
├── compose.yaml                       # Declarative container stack (builds from docker/ & mounts pawtucket/ + providence/)
└── volumes/                           # Persistent container volumes (MariaDB & media; gitignored)
```

---

## 3. Automation & Tooling Breakdown

### `enrich_catalog.py` (legacy)
Used to enrich the imported spreadsheet data after the fact. New items get their IGDB data at entry time through MARLA Intake instead.

The primary metadata enrichment engine. Connects to the MariaDB database and reconciles catalog records against four external authorities:
1. **Wikidata:** Authority reconciliation via MobyGames/Wikidata entity mappings.
2. **IGDB (Twitch Interactive API):** Rich metadata (developers, publishers, exact release dates, storylines, and vertical box art).
3. **SteamGridDB v2:** 600x900 vertical poster artwork optimized for modern grid browsing.
4. **MobyGames API:** Historical catalog provenance and crosswalk validation.

**Key Features:**
- Non-destructive execution: Preserves all curatorial values authored by lab staff (`value_source = 'internal'`).
- Strict confidence threshold (default 0.85) to prevent false-positive title matches.
- Bootleg and unlisted demo protection: Filters multicarts and unlicensed games to preserve internal cataloging.

### `ingest_igdb_platforms.py` (legacy, do not rerun)
Its name-based platform mapping folds newer consoles into older ones (PlayStation 5 into PlayStation). MARLA Intake maps by IGDB platform ID.

Queries IGDB for all matched games to retrieve their complete historical platform releases (e.g., *Civilization VI* on Switch, PC, PS4, Xbox One, iOS, Android). Maps external platform names to MARLA list 52 (`marla_platforms`) and inserts attributes without duplicating owned platforms.

### `align_work_english_titles.php`
Ensures all playable Works present canonical English titles in the Latin alphabet (`is_preferred = 1`) while archiving original Japanese/CJK titles as alternative labels (`is_preferred = 0`) to maintain full searchability.

### `update_classification_names.php`
Converts MARLA's internal cataloging shorthand (e.g., `VG`, `BG`, `TTRPG`, `Release`, `Platform`, `Supplemental`) into clear, human-readable labels:
- `VG` -> **Video Game**
- `BG` -> **Board Game**
- `TTRPG` -> **Tabletop RPG**
- `Release` -> **Published Release**
- `Platform` -> **System**
- `Accessory` -> **Accessory**
- `Supplemental` -> **Supplemental Material**
- `Bootleg` -> **Unofficial**
- `Music` -> **Audio**
- `Parts` -> **Replacement Parts**

### `deploy_pawtucket_theme.sh`
Deploys the standalone Pawtucket child theme (`pawtucket/themes/marla/`), `marlaTheme` plugin (`pawtucket/plugins/marlaTheme/`), and `pawtucket/conf/local/app.conf` into `marla-ca-pawtucket` (and configures `setup.php` for `__CA_THEME__ = 'marla'`), then purges template and `CompositeCache` caches.

### `deploy_providence_config.sh`
Deploys `tools/providence_patch/`, global Providence styling (`providence/themes/default/{css/local.css,graphics/logos/marla_emblem.png}`), and the modular `tools/providence_plugin/marlaIntake/` plugin, writes API secrets to `/var/www/marla_secrets.json`, and runs `tools/bootstrap_marla.php --apply`.

---

## 4. Local Setup and Secrets

Secrets are never committed. Copy `.env.example` to `.env` (gitignored) and fill in `CA_DB_PASSWORD`; the Python tools and `backup_marla.sh` read it from there. API keys (IGDB, SteamGridDB, MobyGames) go in `tools/enrichment_config.json` (gitignored; template in `tools/enrichment_config.example.json`).

## 5. Staff Workflows

- **Accession an item:** Providence, *New > Objects > Intake Workflow*. Type the title; pick the catalog Work (it is linked) or an IGDB game (opens a draft Work pre-filled from IGDB). Every draft field can be changed before saving: title, alternate titles, date, developer, publisher, description, the platforms it was released on (add or remove; a platform MARLA has no term for is created on save), and the cover (IGDB, a SteamGridDB poster, an uploaded file, or none), each with an optional credit for where a change came from. "Not on IGDB" is the same form, blank. Then choose the copy's platform, classification, lot (a new lot can be created in place), shelf and condition, and save. Picking an IGDB game ticks Game / Video Game / Published Release; the record type is derived from the classifications. Lot, shelf and condition carry over to the next item. Add photos and component parts from the editor link shown after saving.
- **Accession a batch from a spreadsheet:** fill `intake/intake_template.csv` (see `intake/intake_example.csv`), run `python3 tools/intake_batch.py batch.csv` until it reports no errors, then `--apply`. The batch appears in Providence as a set.
- **Access:** two roles. *Administrator* can do everything. *User* (student workers and staff) has full access to every record and its details, donors included, but cannot change how CollectiveAccess is set up (users, roles, lists, metadata elements, relationship types, screens, mappings, access control). An account with no role has no access. To give someone access, add them to the User role; `tools/simplify_roles.php` (dry run by default) defines both roles.
- **Shelf audit:** Providence or the public catalog, browse by *Shelf / Location*; or filter Works by *Shelf / Location in Lab*.
- **Check data health:** `python3 tools/lint_catalog.py --details /tmp/lint`.
- **Backups:** `bash tools/backup_marla.sh` (nightly via `tools/systemd/`), `--verify-restore` monthly.

Every change to internal data made by a script is logged in `logs/internal_data_changes.csv`. See `docs/SWEEP_2026-11-03.md` for the 2026-11-03 sweep.

## 6. UI/UX Design System (Indiana University Rivet 3)

The public catalog interface is styled using Indiana University's **Rivet 3** design system:
- **Color Palette:** IU Crimson (`#990000`), Midnight (`#006298`), Slate (`#1e293b`), and Light Neutral (`#f7f9fa`).
- **Responsive Layout:** Mobile-friendly header with collapsed drawer navigation on screens narrower than `46.25rem` (740px).
- **Inline Badges Component (`.marla-badge`):** Single-element inline-flex pills ensuring platform SVG icons and labels stay vertically centered on a single row without line wraps or block-level div conflicts.
- **Browse Cards:** Clean 3-4 column grid layout with cover thumbnails, provider provenance badges (IGDB / SteamGridDB / Lab), release metadata, and platform icon rows.

---

## 7. Operations & Container Environment

MARLA runs via Podman containers:
- **`marla-ca-pawtucket`:** Public catalog interface (port 8081).
- **`marla-ca-web`:** Providence staff CMS interface (port 8080).
- **`marla-ca-db`:** MariaDB 10.11 database (port 3306).
- **`marla-ca-tunnel`:** Cloudflare tunnel publishing endpoints to `https://marla.lore-club.org/` and `https://marla-cms.lore-club.org/`.

### Common Maintenance Commands

```bash
# Deploy theme updates and clear cache
bash tools/deploy_pawtucket_theme.sh

# Rebuild search index for Works (occurrences)
podman exec marla-ca-web /var/www/html/support/bin/caUtils rebuild-search-index --tables=ca_occurrences

# Rebuild search index for Artifacts (objects)
podman exec marla-ca-web /var/www/html/support/bin/caUtils rebuild-search-index --tables=ca_objects

# Validate catalog integrity
python3 tools/lint_catalog.py --details /tmp/lint
```
