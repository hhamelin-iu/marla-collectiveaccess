# Archived one-off scripts

Each of these ran once against the catalog (schema upgrades, spreadsheet-import
clean-ups, dated sweeps). Their effects are already in the database and in
`profile/marla_profile.xml`; every change to lab-entered data they made is in
`logs/internal_data_changes.csv`.

They are kept for provenance only. Imports and paths assume their original place
in `tools/`, and they target the schema as it was on the day they ran: **do not run
them.** For a new fix, start from `tools/marla_db.py` (`get_connection`, `Changer`).

| Script | What it did |
| --- | --- |
| upgrade_marla_schema_and_data.php | Created MARLA's lists (platforms, classifications, part codes, regions, ...) and moved free text onto them |
| upgrade_romindex_schema.php | Added ROM build / package Work types and the ROM fields (CRC32, flashcart path, media roles) |
| migrate_existing_entries_to_new_structure.php | Moved existing records onto the current element layout and part naming |
| fix_list_elements_and_tag_status.php | Repaired list settings on converted elements; cleared generic tag_status values |
| update_classification_names.php | Renamed classification codes to readable names |
| clean_multi_platform.php | Removed the "Multi-Platform" placeholder from Works |
| align_work_english_titles.php | Made English titles preferred on Works, regional titles on artifacts |
| ingest_igdb_platforms.py, fix_igdb_platform_mapping.py | First IGDB platform import and its correction (name-based mapping; superseded by the intake plugin's ID map) |
| fix_literature_release_classifications.php | Reclassified books and guides |
| cleanup_condition_attributes.php | Removed duplicate condition values on specific records |
| enrich_books_openlibrary.php | One pass of Open Library data for books (ISBN lookup now lives in the intake plugin) |
| sweep_fixes_2026_11.py, apply_review_items_2026_11.py | The November 2026 integrity sweep and the curator decisions that followed |
