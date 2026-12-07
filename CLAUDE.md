# CLAUDE.md - MARLA CollectiveAccess Archival Engine

This file serves as the definitive reference guide and operating manual for Claude Code when inspecting, auditing, or developing within the MARLA CollectiveAccess codebase.

---

## 1. The Core Benchmark: Replacing the Inefficient Excel Spreadsheet

### Historical Context & The Spreadsheet Problem
MARLA previously maintained its collection in a set of flat, sprawling spreadsheets (`Catalog.xlsx`, `Accessions.xlsx`, `Equipment.xlsx`, `3_software_ips_romindex.csv`).
While spreadsheets allow quick text entry, they failed completely for:
- Tracking multiple physical copies of the same game across different regions and condition grades.
- Representing hierarchical component parts (loose cart vs original box vs manual vs poster insert).
- Tracking physical shelf locations (`MARLA Unit 4, Shelf B`) and hardware consoles without data desynchronization.
- Distinguishing what games the arcade holds physically versus what games are emulated ROMs or cross-platform titles.
- Providing any form of public, searchable discovery for students, faculty, and visiting arcade players.

### What Claude Code Must Assess
**Is this CollectiveAccess deployment truly achieving the operational goals of replacing that spreadsheet efficiently?**
1. **Intake Velocity:** Can a student worker or lab assistant accession a newly donated batch of items quickly in Providence, or is the editorial UI too clunky and click-heavy?
2. **Inventory Management:** Can staff quickly verify and audit physical holdings by shelf location?
3. **Data Integrity:** Is the catalog clean, relational, and free of orphaned records or broken enrichment data?
4. **Public Utility:** Does the public Pawtucket interface solve the needs of an arcade visitor standing in the lab with a phone in hand?

---

## 2. Project Mission & Identity
- **Organization:** Media Arts Research and Learning Arcade (MARLA)
- **Institution:** Indiana University Indianapolis (Luddy School of Informatics, Computing, and Engineering)
- **Lead / Owner:** Haven Hamelin (`hhamelin@iu.edu`)
- **Public Catalog:** `https://marla.lore-club.org/` (port 8081 locally)
- **Staff Providence CMS:** `https://marla-cms.lore-club.org/` (port 8080 locally)
- **Database:** MariaDB 10.11 on port 3306 (`marla-ca-db`, database `collectiveaccess`, user `ca_user`). The password is in the gitignored `.env` file as `CA_DB_PASSWORD` (copy `.env.example`); never write it in a committed file.

---

## 3. Architectural Invariants (Do Not Break)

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

## 4. Database Schema & Elements Quick Reference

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

## 5. Key Automation Scripts (`tools/`)

- `providence_plugin/marlaIntake/`: **the intake path for new items** (Providence: *New > Objects > Intake Workflow*). The Work field searches catalog Works and IGDB at once; picking an IGDB result opens a draft Work pre-filled from IGDB in which every field is editable before saving (cover: IGDB, SteamGridDB, local upload or none; platforms: chips, with unlisted ones created as new `marla_platforms` terms; a credit per field, composed into `attribution_note`). The server re-fetches the IGDB record and tags each field `igdb` if left as IGDB gave it, `internal` if changed. Records are created through the CA API in one transaction. Its save hooks run in every Providence editor: values a person adds or changes are stamped `value_source = 'internal'`, and a Work saved without an identifier gets one. API keys are copied by `deploy_providence_config.sh` to `/var/www/marla_secrets.json` in the container (outside the web root). IGDB platforms map to list 52 by IGDB platform ID in `conf/igdb_platform_map.json`; platforms MARLA's list lacks stay unmapped.
- `enrich_catalog.py` (and `archive/ingest_igdb_platforms.py`): **legacy** post-hoc enrichment used for the spreadsheet import. Not part of the routine workflow. `ingest_igdb_platforms.py` maps by platform name with a keyword fallback that folds PlayStation 5 into PlayStation and Xbox Series into Xbox; do not rerun it.
- `simplify_roles.php`: defines the two roles (admin, user; no role = no access). `user` gets every permission except system setup. Dry run by default, idempotent. `simplify_entity_types.php`: entity types are just Individual and Organization.
- `manage_provenance.py`: Audit logging and rollback tool for catalog metadata and media attachments.
- `deploy_pawtucket_theme.sh` / `deploy_providence_config.sh`: the containers bind-mount the theme, plugins and config from a checkout, so these only check the container serves *this* checkout, catch stale single-file mounts (`--restart`), make `setup.php` read DB settings from the environment, write the API-key file and favicons (Providence), and clear caches. `--bootstrap` runs `bootstrap_marla.php --apply`. They never copy into mounted paths. `PAWTUCKET_CONTAINER` / `PROVIDENCE_CONTAINER` select staging containers.
- `setup_arcade_stations.php`: schema for the arcade (bootstrap stage). A station (flash cart, kiosk, console or headset: an Artifact of type Lab Equipment, Console or Peripheral) lists its installed games in `arcade_installs` (Game, Platform, File, CRC32). A release's disc count (`media_part_count`) and named discs (`media_roles`) are on the Game Release artifact. Its section 4 retired the Work-level `media_part_count`, `media_roles` and `rom_*` fields (taken off Works) and deleted `rom_installed_flag` and `flashcart_path`: a Work covers every platform, so they could not say which version was meant. Pipe an `--apply` run through `log_changes.py`.
- Built-in games: a console with games built in (the Super NES Classic, 2024.22.1) has a System part (A1) linked to its games, the same shape as a compilation disc, so IP Justification counts each as a copy; the public page and the staff panel of the console roll up its parts' games. `add_system_part.php <object_id>` sets this up for another such console.
- Computer platforms: the `marla_platforms` term with code `PC` is labelled **Windows** (search indexes a term's code too, so "PC" still finds it). DOS, Mac and Linux are separate terms. The old enrichment folded all four into "PC"; on 2026-12-03 `merge_platform_terms.py` merged the duplicate Windows term in and `split_computer_platforms.py` (with IGDB evidence from `igdb_platforms_for_term.php`) restored Mac and Linux releases on Works, moved DOS- or Mac-only copies off Windows, and set copies of games released on both DOS and Windows to Needs Reviewed. When cataloguing a DOS-era PC game, pick DOS.
- Work kinds (2026-12-03, `tools/setup_work_kinds.php`): a Work (ca_occurrences) is the abstract thing, and its type is its kind. Content kinds, listed publicly as Playable Works: Video game (`software_ip`; compilations may only contain this type), Compilation or bundle (`software_package`), Tabletop game, Book or publication, Film or video, Audio. Product kinds are manufactured models (CIDOC CRM E99 Product Type), listed publicly under Hardware & Merchandise (`Browse/products`): Hardware or system, Accessory, Merchandise. Model-level: "Nintendo Switch - OLED Model", with colour, special edition and bundle on each artifact's Edition / Variant. A copy links to content with `contains_ip` and to a model with `example_of`; intake picks both from the artifact type. All kinds have the same fields. The kind lists live in three places that must match: `browse.conf` / `search.conf` restrictToTypes, and `MARLA_CONTENT_KINDS` / `MARLA_PRODUCT_KINDS` in `pawtucket/themes/marla/helpers/marlaRecords.php`. `tools/assign_work_kinds.py` was the logged backfill (WORK-KIND: 92 Works sorted, and it undid an earlier same-day rule that hid non-release Works). Lint WRK-01 checks link types, WRK-02 kind against copies, and WRK-03 lists consoles, accessories and merch with no model Work yet (one-off Student Work is exempt: a unique artifact needs no Work). `tools/merge_product_models.php` (WORK-MODEL) merged colour/edition duplicates to model level and created model Works for products that had none; reuse its pattern for later merges. Dedicated consoles and handhelds have a System part (A1, `add_system_part.php`) that "contains" their built-in game: for first-generation Pong-chip consoles that is one Video game Work per console's program, as MobyGames records them ("Odyssey 300", variants listed in the description), not one Work per Tennis/Hockey variant; for consoles that bundle separately published games (Super NES Classic) each game is its own Work. `dedicated_console_games.php` (DEDICATED-GAMES) set up the Telstar, Telstar Alpha, Odyssey 300/500, Tiger Electronic Football and Klondike Solitaire; Ping-O-Tronic waits for its model number. Game Station 300 has a System part only (no Works for 300 bootleg games). Copies that don't play (books, merch, peripherals) never make a game "Playable here".
- `reindex_rows.php <table> <ids|->`: reindex chosen records for search (`caUtils rebuild-search-index` can't read the DB password in these containers). `log_changes.py`: appends JSON change lines printed by a PHP tool to the change log.
- `export_profile.php`: re-exports `profile/marla_profile.xml` (see `profile/README.md`); `caUtils export-profile` cannot read the DB password in these containers.
- `intake_batch.py` / `intake_apply.php`: Validated batch accessioning from `intake/*.csv`; never overwrites existing records.
- `lint_catalog.py`: Read-only integrity linter; run it after any data change. Reviewed exceptions live in `lint_allowlist.json`. Python deps: `pip install -r tools/requirements.txt`.
- `backup_marla.sh`: DB dump + media mirror with retention (owner-only files); `--verify-restore` for a restore test. Last result in `$BACKUP_ROOT/LAST_RUN`.
- `marla_db.py`: `get_connection()` and `Changer` for any new data-fix script. Records a script changed, or that need a curator decision, are set to workflow status 5 "Needs Reviewed" (`add_review_status.php`); `lint_catalog.py` INV-08 counts them.
- Any script change to internal data must append before/after rows to `logs/internal_data_changes.csv` (use `marla_db.Changer`).
- `tools/archive/`: one-off migrations that already ran (schema upgrades, title alignment, classification renames, the November sweep). Kept for provenance; do not run them.
- Schema: `profile/marla_profile.xml` is exported from the live system (`tools/export_profile.php`, see `profile/README.md`). Re-export after any schema change.

---

## 6. Strategic Review Priorities for Claude Code

### A. Cataloging Workflow & Intake Usability (Top Priority)
1. **Intake Speed & Friction:** Evaluate the staff cataloging screens (`setup_marla_editor_uis.php`). How many steps does it take a student worker to accession a game, assign it a location, grade condition, and create component parts?
2. **Bulk Inventory Management:** How can staff conduct quick shelf audits (e.g. checking all items in `Unit 4, Shelf A`) compared to filtering in Excel?
3. **Repeatable Intake Pipeline:** Propose a standardized batch import/update workflow for new acquisitions without requiring ad-hoc scripts.

### B. Data Integrity & Curatorial Hygiene (Top Priority)
1. **Relational Consistency:**
   - Audit for orphaned `ca_objects` (physical items with no parent Work).
   - Audit for ghost `ca_occurrences` (Works with no physical copies and no media).
   - Verify component part hierarchy integrity (`ca_objects.parent_id`).
2. **Metadata & Enrichment Accuracy:**
   - Audit match fidelity in `enrich_catalog.py`: ensure no false-positive remakes or sequels were erroneously matched.
   - Verify that all legacy abbreviations (`VG`, `BG`, `Multi-Platform`) have been purged from live attributes.
3. **Physical Tag Tracking:**
   - Evaluate the physical tagging workflow (`tagged_flag`, `tag_status`) to ensure the lab has clear accounting of which physical items have stickers/barcodes affixed.

### C. Frontend Usability & The Arcade Floor (High Priority)
1. **The Visitor on the Arcade Floor:**
   - When a student browses `marla.lore-club.org` on a phone, can they immediately distinguish between what MARLA physically owns in the room vs. what platforms the game historically existed on?
   - Is storage location information clear enough to guide a player directly to the shelf?
2. **Faceted Filtering & Search UX:**
   - In `browse.conf`, evaluate multi-select filtering vs single-drilldown links.
   - On mobile viewports, evaluate moving the facet sidebar into an off-canvas drawer to prevent pushing results below the fold.
3. **Card Grid Alignment & Density:**
   - Review card layouts in `browse_results_images_html.php` to ensure platform icon rows and badges never create uneven card heights or empty visual gaps.

---

## 7. Notes for Future Sessions

Things learned the hard way while building the MARLA Intake screen. Read before testing or deploying.

### Testing in a browser

- **Providence login.** The Submit button is hidden, so clicking it fails. Fill the username and password, then press Enter in the password field. Credentials are in the gitignored `collectiveaccess/.env` as `CA_PROVIDENCE_USER` and `CA_PROVIDENCE_PASSWORD` (never write passwords into tracked files or commits).
- **Two addresses, same server.** `http://localhost:8080` (Providence) and `https://marla-cms.lore-club.org` (through the Cloudflare tunnel); likewise `:8081` and `https://marla.lore-club.org` for the public catalog. Browser sessions are separate per address.
- **Menus are cached per session.** After changing roles or entity types, an already-open tab keeps the old New menu until the user logs out and in.
- **Check Firefox as well as Chromium.** Firefox sizes form fields differently. `firefox --headless --screenshot out.png file:///...` renders a local file with no login; copy the page's real stylesheets from `localhost:8080` to reproduce a layout bug.

### Test data and the shell

- Tests write to the **live** database. List what a test created, then delete by **explicit ID**. The permission system blocks deletes chosen by a range (`object_id > N`) and blocks creating test user accounts. Take a backup before any data or permission change: `podman exec -e MYSQL_PWD=... marla-ca-db mariadb-dump -u ca_user --single-transaction collectiveaccess | gzip > ~/marla-backups/pre-<what>-<date>.sql.gz`.
- Run PHP inside the container as the web user: `podman cp x.php marla-ca-web:/tmp/x.php && podman exec -u www-data marla-ca-web php /tmp/x.php`. If anything ran as root, `chown -R www-data:www-data /var/www/html/app/tmp` and clear `app/tmp/collectiveaccessCache/*`.
- **Edits to the live checkout are live immediately** (bind mounts). Work in the `collectiveaccess-dev` worktree and look at it on the staging containers (`marla-ca-pawtucket-staging` :8083, `marla-ca-web-staging` :8084; same database, so look but don't save), then merge.
- **Single-file mounts pin the inode.** `sed -i`, Python rewrites and many editors save by replacing the file; the container keeps reading the old one. The deploy scripts detect this; `--restart` fixes it.
- After a change, run `bash tools/deploy_pawtucket_theme.sh` / `bash tools/deploy_providence_config.sh` (cache clear + checks) and `tests/a11y/audit.js` (see `docs/ACCESSIBILITY.md`).
- Don't run `podman compose build` on the live host: it would replace the running images. To test the Dockerfiles, `podman build -t ...:rebuild-test`.

### Gotchas in CollectiveAccess

- `base.css` forces `box-sizing: content-box !important` on every element. A custom page that assumes border-box overflows; add `.x, .x * { box-sizing: border-box !important }` (a class selector beats `*` even when both are `!important`).
- `size="N"` and `cols="N"` boxes render ~25% wider in Firefox than in Chromium. `providence/themes/default/css/local.css` (loaded globally across all Providence views via `pageHeader.php`) pins them to Chromium's widths alongside MARLA's global IU Crimson & slate styling.
- `fetch()` calls to CollectiveAccess endpoints need the header `X-Requested-With: XMLHttpRequest`, otherwise the JSON is wrapped in the full page layout (jQuery sends it automatically).
- PHP method names are case-insensitive: a private `nextIdno()` collided with the controller action `NextIdno()`.
- The new-lot identifier (`span#idno_stub_lot`, text `<N on save>`) is written by CollectiveAccess's own JavaScript; the plugin replaces it with an editable number box on the Lot editor only.
- `ca_objects` need a type; the intake derives it from the ticked classifications (`IntakeController::TYPE_RULES`), so students never choose one.

### Public visibility

The public catalog shows titles, dates, credits, platforms, accession numbers and shelf locations. It never shows condition grades or notes, serial numbers, label/tag status, ROM checksums, flashcart paths or donor details. The rule lives in one place: `pawtucket/themes/marla/helpers/marlaRecords.php` loads only public fields, through the CA API with `checkAccess`. Templates in `views/Details/` are markup only. Don't query the database from the theme.

### Access model

Two roles: `admin`, and `user` for everyone who works in the catalog (full access to all records and donor details; no changes to system setup). No role means no access. `tools/simplify_roles.php` defines both (dry run by default); the install profiles match it.

## IU branding switch (2026-12-06)

The public catalog is a proof of concept without official IU approval. `marla_official_iu_branding` in `pawtucket/themes/marla/conf/app.conf` is the single switch (0 = proof of concept, the default if missing; 1 = official IU branding), read only through `marlaOfficialBranding()`. Any new IU-identifying element (trident, "Indiana University" wording, IU footer links, IU favicons) must sit behind that function, with a neutral alternative for proof-of-concept mode. Proof-of-concept styles are the `.marla-poc-*` rules at the end of `marla.css`; placeholder favicons are in `graphics/favicons-poc/`.
