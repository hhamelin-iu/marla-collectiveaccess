<?php
/**
 * Setup script for MARLA Editor User Interfaces in CollectiveAccess Providence
 * Streamlined 3-Tab Workflow for Student Workers.
 */
define('__CA_APP_MODE__', 'CLI');
require_once(file_exists(__DIR__ . '/setup.php') ? __DIR__ . '/setup.php' : '/var/www/html/setup.php');

$locale_id = 1; // en_US

$uis_config = [
    [
        'code' => 'marla_object_ui',
        'name' => 'MARLA Object Editor',
        'table' => 'ca_objects',
        'replace_screens' => true,
        'screens' => [
            [
                'idno' => 'intake',
                'name' => 'Quick Cataloging & Physical Intake',
                'is_default' => 1,
                'placements' => [
                    'preferred_labels' => ['label' => 'Title / Item Name'],
                    'idno' => ['label' => 'Accession Identifier (e.g. 2024.1.1)'],
                    'hierarchy_location' => ['label' => 'Parent Item & Component Parts Hierarchy', 'open_hierarchy' => 1],
                    'ca_object_lots' => ['label' => 'Accession Lot / Donation Batch'],
                    'ca_objects.part_code' => ['label' => 'Part Type (Prt X)'],
                    'ca_objects.part_sequence' => ['label' => 'Part Copy # (Prt #)'],
                    'ca_objects.marla_classification' => ['label' => 'Classification'],
                    'ca_objects.platform' => ['label' => 'Platform / System'],
                    'ca_objects.tagged_flag' => ['label' => 'Physically Tagged'],
                    'ca_objects.tag_status' => ['label' => 'Tag Status / Note'],
                    'ca_objects.condition_grade' => ['label' => 'Condition Grade'],
                    'ca_objects.condition_notes' => ['label' => 'Condition / Physical Notes'],
                    'ca_storage_locations' => ['label' => 'Current Storage Location'],
                    'ca_object_representations' => ['label' => 'Box Art / Photos / Scans'],
                    'status' => null,
                    'access' => null,
                ]
            ],
            [
                'idno' => 'publication',
                'name' => 'Publication Details & Authority IDs',
                'is_default' => 0,
                'placements' => [
                    'ca_objects.release_date' => ['label' => 'Release Date'],
                    'ca_objects.developer' => ['label' => 'Developer / Creator'],
                    'ca_objects.publisher' => ['label' => 'Publisher / Manufacturer'],
                    'ca_objects.edition_variant' => ['label' => 'Edition / Variant'],
                    'ca_objects.region_code' => ['label' => 'Region'],
                    'ca_objects.language' => ['label' => 'Language'],
                    'ca_objects.description' => ['label' => 'Description / Overview'],
                    'ca_objects.dimensions_cm' => ['label' => 'Dimensions (cm)'],
                    'ca_objects.upc_barcode' => ['label' => 'UPC / Barcode'],
                    'ca_objects.mpn_code' => ['label' => 'Model / MPN Code'],
                    'ca_objects.sku_code' => ['label' => 'SKU Code'],
                    'ca_objects.serial_number' => ['label' => 'Hardware Serial Number'],
                    'ca_objects.asin_code' => ['label' => 'ASIN Code'],
                    'ca_objects.isbn_code' => ['label' => 'ISBN Code'],
                    'ca_objects.loc_number' => ['label' => 'Library of Congress Number'],
                    'ca_objects.mobygames_id' => ['label' => 'MobyGames Game ID'],
                    'ca_objects.consolevariations_id' => ['label' => 'ConsoleVariations ID'],
                    'ca_objects.bgg_id' => ['label' => 'BoardGameGeek ID'],
                    'ca_objects.igdb_id' => ['label' => 'IGDB ID'],
                    'ca_objects.steamgriddb_id' => ['label' => 'SteamGridDB ID'],
                    'ca_objects.wikidata_id' => ['label' => 'Wikidata ID'],
                    'ca_objects.tmdb_id' => ['label' => 'TMDb ID'],
                    'ca_objects.musicbrainz_id' => ['label' => 'MusicBrainz ID'],
                    'ca_objects.vrcompare_id' => ['label' => 'VRCompare ID'],
                    'ca_objects.source_url' => ['label' => 'Source / External URL'],
                    'ca_objects.attribution_note' => ['label' => 'Attribution Note'],
                    'nonpreferred_labels' => ['label' => 'Alternate Titles'],
                ]
            ],
            [
                'idno' => 'parts_works',
                'name' => 'Component Parts, Playable Works & Provenance',
                'is_default' => 0,
                'placements' => [
                    'hierarchy_location' => ['label' => 'Parent Item & Component Parts Hierarchy', 'open_hierarchy' => 1],
                    'ca_objects_components_list' => ['label' => 'Included Component Parts List (A-F)'],
                    'ca_objects' => ['label' => 'Cross-Referenced Related Objects'],
                    'ca_occurrences' => ['label' => 'Related Playable Works / IP (ROMIndex)'],
                    'ca_entities' => ['label' => 'Related Entities (Creators, Publishers, Donors)'],
                    'ca_objects.provenance_notes' => ['label' => 'Provenance Notes'],
                    'ca_objects.rom_md5' => ['label' => 'ROM MD5 Hash'],
                    'ca_objects.rom_sha1' => ['label' => 'ROM SHA-1 Hash'],
                    'ca_places' => ['label' => 'Related Places'],
                    'ca_collections' => ['label' => 'Related Collections'],
                ]
            ]
        ]
    ],
    [
        'code' => 'marla_entity_ui',
        'name' => 'MARLA Entity Editor',
        'table' => 'ca_entities',
        'replace_screens' => false,
        'screens' => [
            [
                'idno' => 'basic',
                'name' => 'Basic Info',
                'is_default' => 1,
                'placements' => [
                    'preferred_labels' => ['label' => 'Entity Name / Organization'],
                    'idno' => ['label' => 'Identifier'],
                    'status' => null,
                    'access' => null,
                    'ca_entities.donor_email' => ['label' => 'Donor Email (Restricted)'],
                    'ca_entities.donor_phone_primary' => ['label' => 'Donor Primary Phone (Restricted)'],
                    'ca_entities.donor_phone_secondary' => ['label' => 'Donor Secondary Phone (Restricted)'],
                    'nonpreferred_labels' => ['label' => 'Alternate Names / Aliases'],
                    'ca_objects' => ['label' => 'Related Objects'],
                    'ca_occurrences' => ['label' => 'Related Intellectual Properties'],
                ]
            ]
        ]
    ],
    [
        'code' => 'marla_occurrence_ui',
        'name' => 'MARLA Playable Work / ROMIndex Editor',
        'table' => 'ca_occurrences',
        'replace_screens' => false,
        'screens' => [
            [
                'idno' => 'basic',
                'name' => 'Basic Info',
                'is_default' => 1,
                'placements' => [
                    'preferred_labels' => ['label' => 'Work / Game Title'],
                    'idno' => ['label' => 'ROMIndex ID'],
                    'status' => null,
                    'access' => null,
                    'ca_occurrences.platform' => ['label' => 'Platform / System'],
                    'ca_occurrences.release_date' => ['label' => 'Original Release Date'],
                    'ca_occurrences.publisher' => ['label' => 'Publisher'],
                    'ca_occurrences.developer' => ['label' => 'Developer'],
                    'ca_occurrences.edition_variant' => ['label' => 'Edition / Version'],
                    'ca_occurrences.region_code' => ['label' => 'Region'],
                    'ca_occurrences.description' => ['label' => 'Description / Gameplay Notes'],
                    'ca_occurrences.ip_full_descriptor' => ['label' => 'IP Full Descriptor'],
                    'ca_occurrences.rom_installed_flag' => ['label' => 'ROM Installed on Arcade Station'],
                    'ca_occurrences.rom_md5' => ['label' => 'ROM MD5 Checksum'],
                    'ca_occurrences.rom_sha1' => ['label' => 'ROM SHA-1 Checksum'],
                    'ca_occurrences.mobygames_id' => ['label' => 'MobyGames ID'],
                    'ca_occurrences.igdb_id' => ['label' => 'IGDB ID'],
                    'ca_occurrences.bgg_id' => ['label' => 'BGG ID'],
                    'ca_occurrences.wikidata_id' => ['label' => 'Wikidata ID'],
                    'ca_occurrences.tmdb_id' => ['label' => 'TMDb ID'],
                    'ca_occurrences.musicbrainz_id' => ['label' => 'MusicBrainz ID'],
                    'ca_occurrences.source_url' => ['label' => 'Source URL'],
                    'ca_occurrences.attribution_note' => ['label' => 'Attribution Note'],
                    'nonpreferred_labels' => ['label' => 'Alternate Titles'],
                    'ca_objects' => ['label' => 'Related Physical Artifacts'],
                    'ca_entities' => ['label' => 'Related Entities'],
                ]
            ]
        ]
    ],
    [
        'code' => 'marla_storage_ui',
        'name' => 'MARLA Storage Location Editor',
        'table' => 'ca_storage_locations',
        'replace_screens' => false,
        'screens' => [
            [
                'idno' => 'basic',
                'name' => 'Basic Info',
                'is_default' => 1,
                'placements' => [
                    'preferred_labels' => ['label' => 'Location Name'],
                    'idno' => ['label' => 'Location Code (e.g. Loc MRL, BKR, ETL)'],
                    'status' => null,
                    'access' => null,
                    'ca_objects' => ['label' => 'Items Stored in this Location'],
                ]
            ]
        ]
    ],
    [
        'code' => 'marla_lot_ui',
        'name' => 'MARLA Donation Lot Editor',
        'table' => 'ca_object_lots',
        'replace_screens' => false,
        'screens' => [
            [
                'idno' => 'basic',
                'name' => 'Basic Info',
                'is_default' => 1,
                'placements' => [
                    'preferred_labels' => ['label' => 'Lot Name / Description'],
                    'idno_stub' => ['label' => 'Lot Number'],
                    'status' => null,
                    'access' => null,
                    'ca_object_lots.deed_signed_date' => ['label' => 'Deed of Gift Signed Date'],
                    'ca_object_lots.iu_foundation_sent' => ['label' => 'IU Foundation Documentation Sent'],
                    'ca_objects' => ['label' => 'Objects in this Lot'],
                    'ca_entities' => ['label' => 'Donor / Associated Entities'],
                ]
            ]
        ]
    ],
    [
        'code' => 'marla_collection_ui',
        'name' => 'MARLA Collection Editor',
        'table' => 'ca_collections',
        'replace_screens' => false,
        'screens' => [
            [
                'idno' => 'basic',
                'name' => 'Basic Info',
                'is_default' => 1,
                'placements' => [
                    'preferred_labels' => ['label' => 'Collection Name'],
                    'idno' => ['label' => 'Collection Code'],
                    'status' => null,
                    'access' => null,
                    'ca_objects' => ['label' => 'Objects in Collection'],
                ]
            ]
        ]
    ],
    [
        'code' => 'marla_place_ui',
        'name' => 'MARLA Place Editor',
        'table' => 'ca_places',
        'replace_screens' => false,
        'screens' => [
            [
                'idno' => 'basic',
                'name' => 'Basic Info',
                'is_default' => 1,
                'placements' => [
                    'preferred_labels' => ['label' => 'Place Name'],
                    'idno' => ['label' => 'Place Code'],
                    'status' => null,
                    'access' => null,
                    'ca_objects' => ['label' => 'Objects Associated with Place'],
                ]
            ]
        ]
    ]
];

foreach ($uis_config as $ui_info) {
    $table_name = $ui_info['table'];
    $table_num = Datamodel::getTableNum($table_name);
    $ui_code = $ui_info['code'];
    $ui_name = $ui_info['name'];

    echo "Processing UI: {$ui_code} for {$table_name} (table {$table_num})...\n";

    $t_ui = ca_editor_uis::find(['editor_code' => $ui_code, 'editor_type' => $table_num], ['returnAs' => 'firstModelInstance']);
    if (!$t_ui) {
        $t_ui = new ca_editor_uis();
        $t_ui->setMode(ACCESS_WRITE);
        $t_ui->set('user_id', null);
        $t_ui->set('is_system_ui', 1);
        $t_ui->set('editor_code', $ui_code);
        $t_ui->set('editor_type', $table_num);
        $t_ui->insert();

        if ($t_ui->numErrors()) {
            echo "  ERROR creating UI: " . join('; ', $t_ui->getErrors()) . "\n";
            continue;
        }

        $t_ui->addLabel(['name' => $ui_name], $locale_id, null, true);
        echo "  Created UI with ID: " . $t_ui->getPrimaryKey() . "\n";
    } else {
        echo "  Existing UI found with ID: " . $t_ui->getPrimaryKey() . "\n";
    }

    $ui_id = $t_ui->getPrimaryKey();

    // If replace_screens is true, delete old screens that are not in the new configuration
    if (!empty($ui_info['replace_screens'])) {
        $desired_idnos = array_column($ui_info['screens'], 'idno');
        $existing_screens = $t_ui->getScreens();
        foreach ($existing_screens as $sid => $sinfo) {
            if (!in_array($sinfo['idno'], $desired_idnos)) {
                echo "    Deleting obsolete screen '{$sinfo['idno']}' (id={$sid})...\n";
                $t_old_s = new ca_editor_ui_screens($sid);
                $t_old_s->setMode(ACCESS_WRITE);
                $t_old_s->delete(true);
            }
        }
    }

    // Process screens
    $screen_rank = 1;
    foreach ($ui_info['screens'] as $screen_info) {
        $screen_idno = $screen_info['idno'];
        $screen_name = $screen_info['name'];
        $is_default = $screen_info['is_default'];

        $t_screen = ca_editor_ui_screens::find(['ui_id' => $ui_id, 'idno' => $screen_idno], ['returnAs' => 'firstModelInstance']);
        if (!$t_screen) {
            $t_screen = $t_ui->addScreen($screen_name, $locale_id, $screen_idno, '000000', (bool)$is_default);
            if (!$t_screen) {
                echo "    ERROR creating screen {$screen_idno}: " . join('; ', $t_ui->getErrors()) . "\n";
                continue;
            }
            echo "    Created screen '{$screen_name}' ({$screen_idno}) with ID: " . $t_screen->getPrimaryKey() . "\n";
        } else {
            $t_screen->setMode(ACCESS_WRITE);
            $t_screen->set('is_default', $is_default ? 1 : 0);
            $t_screen->set('rank', $screen_rank);
            $t_screen->update();
            $t_screen->addLabel(['name' => $screen_name], $locale_id, null, true);
            echo "    Found existing screen '{$screen_name}' ({$screen_idno}) with ID: " . $t_screen->getPrimaryKey() . "\n";
        }
        $screen_rank++;

        // Clear placements and re-add in exact order
        $t_screen->removeAllPlacements();

        $rank = 1;
        foreach ($screen_info['placements'] as $bundle_name => $settings) {
            $placement_code = str_replace('.', '_', $bundle_name);

            $settings_arr = [];
            if (is_array($settings)) {
                foreach ($settings as $sk => $sv) {
                    if ($sk === 'label') {
                        $settings_arr['label'] = [$locale_id => $sv];
                    } else {
                        $settings_arr[$sk] = $sv;
                    }
                }
            }

            $rc = $t_screen->addPlacement($bundle_name, $placement_code, $settings_arr, $rank);
            if (!$rc) {
                echo "      ERROR adding placement '{$bundle_name}': " . join('; ', $t_screen->getErrors()) . "\n";
            } else {
                echo "      Added placement '{$bundle_name}'\n";
            }
            $rank++;
        }
    }
}

// Clear all CollectiveAccess caches
echo "Flushing caches...\n";
CompositeCache::flush();
echo "All MARLA editor UIs successfully configured!\n";
