# CLAUDE.md - MARLA CollectiveAccess Archival Engine

> **Rule for browser testing (read this first).** Test in the user's own Chromium through the `chromium` MCP server
> (`mcp__chromium__*`; load the tools with ToolSearch first). If it times out or "isn't connecting", **STOP and ask the
> user** to click **Allow** on the remote-debugging prompt in Chromium, then retry. Do **not** switch to Playwright,
> headless Firefox, curl or anything else on your own: those are only for when the user tells you to. Their Chromium is
> normally already logged in to Providence, so look at the page first and only ask for a login if you land on the
> login screen. Details in section 7.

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
- `enrich_catalog.py`, `ingest_igdb_platforms.py`: **legacy** post-hoc enrichment used for the spreadsheet import. Not part of the routine workflow. `ingest_igdb_platforms.py` maps by platform name with a keyword fallback that folds PlayStation 5 into PlayStation and Xbox Series into Xbox; do not rerun it.
- `simplify_roles.php`: defines the two roles (admin, user; no role = no access). `user` gets every permission except system setup. Dry run by default, idempotent. `simplify_entity_types.php`: entity types are just Individual and Organization.
- `align_work_english_titles.php`: Promotes English canonical titles on Works while preserving regional titles on physical Artifacts.
- `update_classification_names.php`: Migrates list 48 classifications to human-readable names.
- `clean_multi_platform.php`: Purges legacy `Multi-Platform` placeholder attributes from `ca_occurrences`.
- `manage_provenance.py`: Audit logging and rollback tool for catalog metadata and media attachments.
- `deploy_pawtucket_theme.sh`: Hot-deploys theme files to `marla-ca-pawtucket` and flushes cache.
- `deploy_providence_config.sh`: Deploys `providence_patch/` (accession numbering, unique IDs) and the editor screens to `marla-ca-web`.
- `intake_batch.py` / `intake_apply.php`: Validated batch accessioning from `intake/*.csv`; never overwrites existing records.
- `lint_catalog.py`: Read-only integrity linter; run it after any data change. Reviewed exceptions live in `lint_allowlist.json`.
- `backup_marla.sh`: DB dump + media mirror with retention; `--verify-restore` for a restore test.
- Records a script changed, or that need a curator decision, are set to workflow status 5 "Needs Reviewed" (`add_review_status.php`, `apply_review_items_2026_11.py`); `lint_catalog.py` INV-08 counts them.
- Any script change to internal data must append before/after rows to `logs/internal_data_changes.csv` (see `sweep_fixes_2026_11.py` `Changer`).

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

### Driving the browser (the `chromium` MCP server on the user's Ungoogled Chromium)

- **What it is.** A user-level MCP server named `chromium` (see `claude mcp list`). It runs `chrome-devtools-mcp` and attaches to the user's *own, already-running* Ungoogled Chromium. The address is built from `~/.config/chromium/DevToolsActivePort` (line 1 is the port, line 2 the websocket path) **when the MCP server starts**.
- **Load the tools first.** They appear as `mcp__chromium__*` but are deferred: load them with ToolSearch before calling, e.g. `select:mcp__chromium__new_page,mcp__chromium__navigate_page,mcp__chromium__evaluate_script,mcp__chromium__take_screenshot,mcp__chromium__take_snapshot,mcp__chromium__list_pages`.
- **Connecting needs the user, so ask.** Every new session makes its own connection, and Chromium shows an approval prompt for each. Until the user clicks Allow, calls fail with "timed out waiting for the browser connection". When that happens, **stop and tell the user**, in plain words: "The browser connection is waiting for you to click Allow on the remote-debugging prompt in Chromium (it may be behind other windows or on the chrome://inspect/#remote-debugging tab). Tell me when you have, and I'll retry." Then wait for their reply and retry the same tool. You cannot open the prompt yourself. Do not go off and try other tools meanwhile. If no prompt ever appears, ask them to switch remote debugging off and on at `chrome://inspect/#remote-debugging`; if Chromium was restarted, ask them to restart the Claude session. Port 9222 listening and `/json/version` returning 404 is normal for this mode, not a fault.
- **Stale address.** If Chromium was restarted, `DevToolsActivePort` has changed but the MCP server still holds the old address. The user must restart the Claude session (or reconnect with `/mcp`).
- **It is the user's real browser**, with their tabs and logins. Call `list_pages` first (page ids change), open your own tab with `new_page`, and do not navigate or close theirs.
- **Prefer `evaluate_script` with selectors over snapshot uids.** Uids go stale after any DOM change, and one click on a stale uid pressed Save by mistake. Poll for results inside the script (`await new Promise(r => setTimeout(r, 500))`). Use its `filePath` option to write large output to a file instead of the chat.
- **Providence login.** The Submit button is hidden, so `click` on it fails. Fill the username and password, then press Enter in the password field (`press_key Enter`). The user's Chromium is usually already logged in, so open the page and look before asking; if you land on the login screen, check the gitignored `collectiveaccess/.env` for `CA_PROVIDENCE_USER` and `CA_PROVIDENCE_PASSWORD` first, and only ask the user if they are missing (never write passwords into tracked files or commits).
- **Two addresses, same server.** `http://localhost:8080` (Providence) and `https://marla-cms.lore-club.org` (through the Cloudflare tunnel); likewise `:8081` and `https://marla.lore-club.org` for the public catalog. Browser sessions are separate per address.
- **Menus are cached per session.** After changing roles or entity types, an already-open tab keeps the old New menu until the user logs out and in.
- **Fallbacks are only for when the user says so.** If the user tells you to skip the browser connection, or asks for a headless or Firefox check, these work. Playwright is not installed globally: `npm i playwright && npx playwright install chromium` in a scratch directory works. For Firefox, `firefox --headless --screenshot out.png file:///...` renders a local file with no login; copy the page's real stylesheets from `localhost:8080` to reproduce a layout bug. Always check Firefox as well as Chromium: it sizes form fields differently.

### Test data and the shell

- Tests write to the **live** database. List what a test created, then delete by **explicit ID**. The permission system blocks deletes chosen by a range (`object_id > N`) and blocks creating test user accounts. Take a backup before any data or permission change: `podman exec -e MYSQL_PWD=... marla-ca-db mariadb-dump -u ca_user --single-transaction collectiveaccess | gzip > ~/marla-backups/pre-<what>-<date>.sql.gz`.
- Run PHP inside the container as the web user: `podman cp x.php marla-ca-web:/tmp/x.php && podman exec -u www-data marla-ca-web php /tmp/x.php`. If anything ran as root, `chown -R www-data:www-data /var/www/html/app/tmp` and clear `app/tmp/collectiveaccessCache/*`.
- Deploy the public Pawtucket child theme (`pawtucket/themes/marla/` + `pawtucket/plugins/marlaTheme/`) with `bash tools/deploy_pawtucket_theme.sh`.
- Deploy the staff-side Providence config, global theme (`providence/themes/default/{css/local.css,graphics/logos/marla_emblem.png}`), `marlaIntake` plugin, and `bootstrap_marla.php --apply` with `bash tools/deploy_providence_config.sh` (writes API keys from the gitignored `tools/enrichment_config.json` to `/var/www/marla_secrets.json` and flushes caches). For a fresh CollectiveAccess 2.0 environment, `docker/providence.Dockerfile`, `docker/pawtucket.Dockerfile`, and `compose.yaml` build and mount these modular directories without modifying upstream core files.

### Gotchas in CollectiveAccess

- `base.css` forces `box-sizing: content-box !important` on every element. A custom page that assumes border-box overflows; add `.x, .x * { box-sizing: border-box !important }` (a class selector beats `*` even when both are `!important`).
- `size="N"` and `cols="N"` boxes render ~25% wider in Firefox than in Chromium. `providence/themes/default/css/local.css` (loaded globally across all Providence views via `pageHeader.php`) pins them to Chromium's widths alongside MARLA's global IU Crimson & slate styling.
- `fetch()` calls to CollectiveAccess endpoints need the header `X-Requested-With: XMLHttpRequest`, otherwise the JSON is wrapped in the full page layout (jQuery sends it automatically).
- PHP method names are case-insensitive: a private `nextIdno()` collided with the controller action `NextIdno()`.
- The new-lot identifier (`span#idno_stub_lot`, text `<N on save>`) is written by CollectiveAccess's own JavaScript; the plugin replaces it with an editable number box on the Lot editor only.
- `ca_objects` need a type; the intake derives it from the ticked classifications (`IntakeController::TYPE_RULES`), so students never choose one.

### Access model

Two roles: `admin`, and `user` for everyone who works in the catalog (full access to all records and donor details; no changes to system setup). No role means no access. `tools/simplify_roles.php` defines both (dry run by default); the install profiles match it.
