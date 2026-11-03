# CLAUDE.md - MARLA CollectiveAccess Archival Engine

This file serves as the definitive reference guide and operating manual for Claude Code when inspecting, auditing, or developing within the MARLA CollectiveAccess codebase.

---

## 1. Project Mission & Identity
- **Organization:** Media Arts Research and Learning Arcade (MARLA)
- **Institution:** Indiana University Indianapolis (Luddy School of Informatics, Computing, and Engineering)
- **Lead / Owner:** Haven Hamelin (`hhamelin@iu.edu`)
- **Public Catalog:** `https://marla.lore-club.org/` (port 8081 locally)
- **Staff Providence CMS:** `https://marla-cms.lore-club.org/` (port 8080 locally)
- **Database:** MariaDB 10.11 on port 3306 (`marla-ca-db`, database `collectiveaccess`, user `ca_user`, password `<DB_PASSWORD>`)

---

## 2. Architectural Invariants (Do Not Break)

1. **FRBR Separation (Playable Work vs Physical Artifact):**
   - `ca_occurrences` (Table 67) represents the abstract **Work** (the intellectual game IP).
   - `ca_objects` (Table 57) represents the concrete **Artifact** (the physical copy held by the lab).
   - Linked via `ca_objects_x_occurrences`. A single Work can have multiple physical Artifacts.
2. **Title Alignment Principle:**
   - Playable Works must present their canonical English / Latin alphabet title as preferred (`is_preferred = 1`) to ensure intuitive searchability. Original Japanese/CJK titles must be archived as alternative labels (`is_preferred = 0`).
   - Physical Artifacts must retain their authentic regional titles (e.g. `学ばう！囲碁小次郎`, `Super Donkey Kong`, Sears Tele-Games labels).
3. **Curatorial Authority & Provenance:**
   - Any attribute marked with `value_source = 'internal'` represents manual curation by arcade lab staff and must never be overwritten by automated enrichment scripts.
4. **Platform Representation:**
   - The Work reflects the total set of platforms the game was released on historically (ingested from IGDB).
   - The Artifact reflects only the specific platform of the physical item in the lab.
   - The Work details page calculates the lab's owned holdings dynamically from linked `ca_objects`.
5. **No Block Wrappers in Inline Badges:**
   - Badges (`.marla-badge`) use `display: inline-flex !important; align-items: center !important;`.
   - Never insert `<div class='bResultItemPlatforms'>` or block elements inside badges. Use `marlaGetPlatformBadgeHtml()`.

---

## 3. Database Schema & Elements Quick Reference

| Element Code | Element ID | Type | Associated List | Notes |
| :--- | :---: | :---: | :---: | :--- |
| `platform` | 27 | List (Checklist) | List 52 (`marla_platforms`) | Controlled taxonomy of gaming platforms with SVG icons |
| `marla_classification` | 28 | List (Checklist) | List 48 (`marla_classifications`) | 21 human-readable tags (Video Game, System, Accessory, etc.) |
| `release_date` | 36 | Date / Historical | - | Canonical release dates |
| `ip_full_descriptor` | 53 | Text | - | Legacy ROMIndex descriptor string |
| `igdb_id` | - | Text | - | Twitch IGDB numeric game identifier |
| `steamgriddb_id` | - | Text | - | SteamGridDB numeric identifier for vertical poster artwork |
| `mobygames_id` | - | Text | - | MobyGames game identifier |
| `wikidata_id` | - | Text | - | Wikidata QID authority identifier |

---

## 4. Key Automation Scripts (`tools/`)

- `enrich_catalog.py`: Multi-source metadata and vertical cover art enrichment engine (IGDB, SteamGridDB, MobyGames, Wikidata) with authority crosswalk, strict title matching, and source tracking.
- `ingest_igdb_platforms.py`: Ingests all historical release platforms from IGDB for matched works.
- `align_work_english_titles.php`: Promotes English canonical titles on Works while preserving regional titles on physical Artifacts.
- `update_classification_names.php`: Migrates list 48 classifications to human-readable names.
- `clean_multi_platform.php`: Purges legacy `Multi-Platform` placeholder attributes from `ca_occurrences`.
- `manage_provenance.py`: Audit logging and rollback tool for catalog metadata and media attachments.
- `deploy_pawtucket_theme.sh`: Hot-deploys theme files to `marla-ca-pawtucket` and flushes cache.

---

## 5. Development & Operations Commands

```bash
# Deploy theme updates to container and clear cache
bash tools/deploy_pawtucket_theme.sh

# Rebuild search index for Works (ca_occurrences)
podman exec marla-ca-web /var/www/html/support/bin/caUtils rebuild-search-index --tables=ca_occurrences

# Rebuild search index for Artifacts (ca_objects)
podman exec marla-ca-web /var/www/html/support/bin/caUtils rebuild-search-index --tables=ca_objects

# Clear CollectiveAccess caches manually
podman exec marla-ca-pawtucket rm -rf /var/www/html/app/tmp/collectiveaccessCache/*
podman exec marla-ca-web rm -rf /var/www/html/app/tmp/collectiveaccessCache/*

# Dry run enrichment check
python3 tools/enrich_catalog.py --limit 10

# Test database query
podman exec marla-ca-db mysql -u ca_user -p<DB_PASSWORD> collectiveaccess -e "SELECT count(*) FROM ca_occurrences;"
```

---

## 6. Large-Scale Sweep: Review Priorities for Claude Code

When conducting the project-wide methodology and UX review, focus on these critical opportunities:

### Methodology & Data Integrity
1. **Container Orchestration (Podman / Docker Compose):**
   - The containers (`marla-ca-web`, `marla-ca-pawtucket`, `marla-ca-db`, `marla-ca-tunnel`, `marla-mirror-web`) are currently managed via direct CLI commands.
   - Design a declarative `docker-compose.yml` or `podman-compose.yml` with health checks, named volumes, environment variable isolation, and automated restarts.
2. **Authority Reconciliation Engine:**
   - Evaluate expanding `enrich_catalog.py` to support Library of Congress Name Authority Files (LCNAF) and Wikidata SPARQL queries for video game publishers and hardware manufacturers.
3. **Automated Continuous Integration & Data Validation:**
   - Create a test suite (`pytest` / PHPUnit) verifying:
     - No orphan attributes exist in `ca_attributes`.
     - All Works have valid preferred labels in the Latin alphabet.
     - All physical Artifacts have valid accession numbers matching the format `YYYY.X.Z`.
     - Platform SVGs exist for every item in list 52.
4. **Automated Backup & Disaster Recovery:**
   - Propose an automated script for hourly/daily MariaDB dumps with retention policies and checksum verification.

### User Experience (UX) & Frontend
1. **Interactive Faceted Filtering & Search:**
   - In `browse.conf`, evaluate making the Classification and Platform facets multi-selectable (checkbox filtering) rather than single-drilldown links.
   - Review mobile responsiveness of the facet sidebar: convert the desktop side column into an off-canvas drawer on mobile viewports.
2. **Media Representation & High-Res Viewers:**
   - Add Mirador or OpenSeadragon deep-zoom viewers for high-resolution box scans and historical document inserts.
   - For physical boxes with multiple sides (front, back, spine, cartridge), introduce a 3D box carousel or multi-angle viewer on `ca_objects_default_html.php`.
3. **Physical Accession & Kiosk UX:**
   - Design a printable barcode / QR code label generation tool from Providence that lab assistants can affix directly to physical game cases, linking to `https://marla.lore-club.org/index.php/Detail/objects/{id}`.
4. **Accessibility (WCAG 2.1 AA):**
   - Audit keyboard navigation across browse grid cards and tooltips (`.platform-icon-wrapper`).
   - Ensure color contrast across crimson tags and badges meets 4.5:1 ratio against light backgrounds.
