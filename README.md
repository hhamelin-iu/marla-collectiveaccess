# MARLA catalog (CollectiveAccess)

The collection catalog of the **Media Arts Research and Learning Arcade (MARLA)**,
Indiana University Indianapolis (Luddy School). It replaced the lab's spreadsheets
(`Catalog.xlsx`, `Accessions.xlsx`, `Equipment.xlsx`, the ROM index).

- Public catalog: <https://marla.lore-club.org/> (Pawtucket)
- Staff CMS: <https://marla-cms.lore-club.org/> (Providence)
- Lab website: <https://marla.iu.edu/>

## How it is built

It is **stock CollectiveAccess 2.0**, configured, plus three small modules. There is no
separate engine: records live in CollectiveAccess's own tables and every custom piece
reads and writes them through the CollectiveAccess API. Remove the modules and you have
a normal CollectiveAccess install with the same data.

| Layer | What | Where |
| --- | --- | --- |
| Schema | Types, fields, lists, editor screens, roles: one install profile exported from the live system | `profile/marla_profile.xml` ([how to re-export](profile/README.md)) |
| Configuration | Accession numbering (YEAR.LOT.ITEM), parts list, image viewer | `tools/providence_patch/*.conf`, `pawtucket/conf/local/*.conf` |
| Module 1: public theme | Rivet 3 (IU) child theme for Pawtucket: templates, CSS, view helpers | `pawtucket/themes/marla/`, loader plugin `pawtucket/plugins/marlaTheme/` |
| Module 2: intake plugin | Staff intake screen with IGDB lookup; save hooks that keep provenance | `tools/providence_plugin/marlaIntake/` ([README](tools/providence_plugin/marlaIntake/README.md)) |
| Module 3: CMS styling | IU colours and a few layout fixes for Providence | `providence/themes/default/css/local.css`, `providence/app/widgets/recentlyCreated/` |
| Maintenance tools | Linter, batch intake, backups, deploy checks | `tools/` (finished one-off scripts in `tools/archive/`) |

### IU branding switch

Until Indiana University approves it, the public catalog runs as a **proof of concept**:
a placeholder mark instead of the IU trident, no IU name, footer or favicon, a notice on
every page that it is not an official IU site, and `noindex` for search engines. One line
turns the full IU / Rivet branding back on:

```
# pawtucket/themes/marla/conf/app.conf
marla_official_iu_branding = 1     # 0 = proof of concept, 1 = official IU branding
```

then `bash tools/deploy_pawtucket_theme.sh`. Everything else follows from that value
(`marlaOfficialBranding()` in `helpers/marlaHelpers.php`); the official header, footer and
favicons are kept untouched behind it. The staff CMS is not affected.

### Data model

```
Work  (ca_occurrences)                 Artifact  (ca_objects)
the game, book, film, or product model 1 ── n  one physical item the lab holds
canonical English title                its own regional title
every platform it came out on          the one platform of this copy
cover art, credits, IGDB/Wikidata IDs  accession no., shelf, condition, tag status,
                                       edition / variant (colour, special edition)
                                       └─ parts (box, manual, disc 2, System) as child objects
Compilations: a Work "package_contains_work" other Works.
```

A Work's type is its kind:

- **Content**, listed publicly as *Playable Works*: Video game, Compilation or bundle,
  Tabletop game, Book or publication, Film or video, Audio (the Work of IFLA LRM / FRBR).
  A copy "contains" it.
- **Product models**, listed publicly as *Hardware & Merchandise*: Hardware or system,
  Accessory, Merchandise (CIDOC CRM's E99 Product Type). One Work per model, such as
  "Nintendo GameCube Controller"; colour and special editions go on each copy. A copy
  "is an example of" it.
- A console with games built in (Super NES Classic, Odyssey 300) has a System part that
  contains them, so it is both a copy of its model and a copy of its games.

Rules that must hold:

- Works and Artifacts are never merged.
- Works show an English or Latin title. Original titles are kept as alternates.
- A value with `value_source = 'internal'` was entered by lab staff, and no script
  overwrites it.

### What the public sees

The public catalog shows titles, dates, credits, platforms, accession numbers and
shelf locations. It hides condition grades and notes, serial numbers, label/tag status,
ROM checksums and flashcart paths, and donor details. The theme's data layer
(`pawtucket/themes/marla/helpers/marlaRecords.php`) only loads public fields, and only
for records whose access setting is public. Staff see everything in Providence.

## Running it

Four rootless Podman containers (`compose.yaml`):

| Container | Port (127.0.0.1 only) | |
| --- | --- | --- |
| `marla-ca-web` | 8080 | Providence (staff) |
| `marla-ca-pawtucket` | 8081 | Pawtucket (public) |
| `marla-ca-db` | 3306 | MariaDB 10.11 |
| `marla-ca-tunnel` | | Cloudflare tunnel: the only way in from outside |

The theme, plugins and config are **bind-mounted** from this checkout, so a saved edit
is live on the next page load. Deploying is therefore just a check and a cache clear:

```bash
bash tools/deploy_pawtucket_theme.sh          # public site
bash tools/deploy_providence_config.sh        # staff CMS (+ --bootstrap after schema/role changes)
```

Both scripts refuse to run against a container that serves a different checkout, and
report single-file mounts that went stale (some editors save by replacing the file; add
`--restart` to pick those up).

Secrets live only in `.env` (gitignored; copy `.env.example`) and the gitignored
`tools/enrichment_config.json`. Never commit them.

### Trying a change first (staging)

Make changes in a second checkout (`git worktree add ../collectiveaccess-dev`) and serve
it from staging containers on ports 8083 (public) and 8084 (CMS). These are copies of
the live containers with the mounts pointed at the worktree, on the same database, so
look but don't save. Check with `tests/a11y/audit.js` and a look on a phone, then merge
into the live checkout.

### Rebuilding from scratch

Everything needed is in this repository plus a backup; nothing lives only inside a
container image. This was tested on 2026-12-02: images built from `docker/`, the repo's
mounts, and the nightly dump rendered pixel-identical pages to the running site.

1. Build the images: `podman compose build` on a new machine. On the current host, build
   under another tag (`podman build -t localhost/marla/collectiveaccess-pawtucket:rebuild-test
   -f docker/pawtucket.Dockerfile .`) so the running images are not replaced.
2. Restore the database from a dump (`~/marla-backups/daily/*.sql.gz`) into the
   `marla-ca-db` volume, and the media mirror into `volumes/media/`.
   (For an empty catalog instead, run Providence's installer with the `marla_profile` profile.)
3. Fill in `.env`, then `podman compose up -d`.
4. `bash tools/deploy_providence_config.sh --bootstrap` and `bash tools/deploy_pawtucket_theme.sh`.

The images pin PHP 8.4, because CollectiveAccess 2.0.11's dependencies need 8.2–8.4.
Pawtucket's automatic bot banning is off (`pawtucket/conf/local/ban_hammer.conf`):
behind the tunnel all visitors share one address.

## Everyday work

- **Accession an item:** Providence → *New → Objects → Intake Workflow*. Search the
  title. Pick an existing Work, or an IGDB match, which opens a pre-filled draft Work
  you can edit before saving. Then set the copy's platform, lot, shelf and condition.
  Lot, shelf and condition carry over to the next item.
- **Accession a batch:** fill `intake/intake_template.csv` (see `intake_example.csv`),
  then run `python3 tools/intake_batch.py batch.csv` until it reports no errors, then
  `--apply`.
- **Shelf audit:** browse by *Shelf / Location* in Providence or the public catalog.
- **Data health:** `python3 tools/lint_catalog.py` (read-only). Install the Python
  tools' dependencies with `pip install -r tools/requirements.txt`.
- **Backups:** nightly via the systemd user timers (`tools/systemd/install_backup_timers.sh`),
  with a monthly restore test. Status of the last run: `~/marla-backups/LAST_RUN`.
- **Fixing data with a script:** use `tools/marla_db.py` (`Changer`). It dry-runs by
  default and logs every change to `logs/internal_data_changes.csv`. Back up first.

## Access

Two roles. **Administrator** can do everything. **User**, for student workers and
staff, can do everything except change how the system is set up. An account with no
role has no access. To put a second gate in front of the CMS, see
[docs/CLOUDFLARE_ACCESS.md](docs/CLOUDFLARE_ACCESS.md).

## More

- [docs/ACCESSIBILITY.md](docs/ACCESSIBILITY.md): WCAG 2.2 AA target, how to test, rules for new templates
- [docs/SWEEP_2026-11-03.md](docs/SWEEP_2026-11-03.md): the November 2026 data sweep
- `pawtucket/themes/marla/assets/vendor/rivet-core-*/README.md`: updating Rivet
