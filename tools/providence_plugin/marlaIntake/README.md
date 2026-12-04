# marlaIntake: the one custom Providence module

A standard CollectiveAccess application plugin. It adds no tables and changes no
upstream file. Everything it writes goes through the CA model API, so removing the
plugin directory leaves a normal CollectiveAccess install with normal records.

Mounted into the Providence container at `/var/www/html/app/plugins/marlaIntake`
(see `compose.yaml`). Edits here go live on the next request.

## What it does

| Piece | File | Purpose |
| --- | --- | --- |
| Intake screen | `controllers/IntakeController.php`, `themes/default/views/`, `themes/default/js/intake_*.js` | *New > Objects > Intake Workflow*: pick or create a Lot, find the Work (catalog + IGDB in one search), describe the copy and its parts, save everything in one transaction. A new Work gets the kind that fits the item (Game Release: Video game; Publication: Book or publication; Console: Hardware or system; Peripheral: Accessory; Merchandise: Merchandise, or Film / Audio by tag), and the copy is linked "contains" for content or "is an example of" for a product model. |
| Lot editor helpers | `themes/default/js/lot_editor.js`, `lib/MarlaDonorHelper.php` | Editable lot number and donor contact fields on Providence's own Lot editor. |
| Save hooks | `marlaIntakePlugin.php` `hookBeforeSaveItem` / `hookSaveItem` | In every Providence editor: values a person adds or changes are stamped `value_source = 'internal'`; a Work saved without an idno gets one (`newWorkIdno()`, also used by `tools/intake_apply.php` and `tools/split_work.php`); lot status is mirrored to workflow status. |
| Menu | `hookRenderMenuBar` | Puts *Intake Workflow* first under *New > Objects* and loads the MARLA `local.css` and favicons. |
| Inspector box (optional) | `hookAppendToEditorInspector`, `lib/MarlaIpJustification.php` | "IP Justification" box in the editor sidebar. On a game Work (Video game, build, compilation): complete copies the lab holds, per platform (only discs and cartridges count; multi-disc sets must be complete), the arcade stations it is installed on, and whether each install is backed by its own copy on that platform. On a station (Lab Equipment, Console, Peripheral): the games installed on it, each backed or not. On a Work of another kind (book, film, product model): *Copies in the lab*, with each copy's accession number and location. On other artifacts: their parts and Works. Installs are recorded on the station as *Games installed on this station* (`arcade_installs`, schema in `tools/setup_arcade_stations.php`). Tests: `tools/test_intake_and_ip_justification.php`. Self-contained; delete the hook and the library to drop it. |
| External lookups | `lib/MarlaGameSources.php`, `conf/igdb_platform_map.json` | IGDB and SteamGridDB search and cover download (allow-listed hosts only). IGDB platform IDs map to `marla_platforms` items through the JSON file. |
| Catalog lookups | `lib/MarlaCatalogLookup.php` | Read-only queries behind the intake search box (title, barcode, external ID). |

## Configuration and secrets

- API keys: `/var/www/marla_secrets.json` in the container (outside the web root),
  written by `tools/deploy_providence_config.sh` from the gitignored
  `tools/enrichment_config.json`. Without it, IGDB/SteamGridDB search is simply off.
- No plugin `.conf` is needed; CollectiveAccess enables any plugin directory it finds.

## Rebuilding from scratch

1. Install CollectiveAccess Providence 2.0 with the MARLA profile (`profile/marla_profile.xml`).
2. Mount or copy this directory to `app/plugins/marlaIntake`.
3. `bash tools/deploy_providence_config.sh --bootstrap`: runs `bootstrap_marla.php --apply`
   (statuses, entity types, roles, editor screens) and writes the secrets file.

## Tests

`tools/test_intake_controller_save.php`, `tools/test_intake_and_ip_justification.php`
and `tools/test_intake_barcode_and_ids.php` create records in the database they run
against. Run them on staging, or back up first and delete what they made by explicit ID.
