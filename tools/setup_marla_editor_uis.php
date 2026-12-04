<?php
/**
 * Setup script for MARLA Editor User Interfaces in CollectiveAccess Providence
 * Streamlined 3-Tab Workflow for Student Workers. Tab 1 covers a complete
 * single-item accession (including the Work link); tabs 2-3 are optional detail.
 */
define('__CA_APP_MODE__', 'CLI');
require_once(file_exists(__DIR__ . '/setup.php') ? __DIR__ . '/setup.php' : '/var/www/html/setup.php');

$locale_id = 1; // en_US

// ---------------------------------------------------------------------------
// Schema/List Maintenance (Idempotent): ensure object_lot_types labels match
// MARLA terminology ("Donation", "Acquisition"), object_lot_statuses supports
// the full donation-batch lifecycle, and deed_signed_date enables date picker.
// ---------------------------------------------------------------------------
$t_lot_type_list = new ca_lists();
if ($t_lot_type_list->load(['list_code' => 'object_lot_types'])) {
    $t_lot_type_list->setMode(ACCESS_WRITE);
    $t_lot_type_list->set('default_sort', 1); // Sort by rank so Donation precedes Acquisition
    $t_lot_type_list->update();

    $lot_type_labels = [
        'gift'              => ['s' => 'Donation',          'p' => 'Donations',          'rank' => 10],
        'purchase'          => ['s' => 'Acquisition',       'p' => 'Acquisitions',       'rank' => 20],
        'temporary_deposit' => ['s' => 'Temporary Deposit', 'p' => 'Temporary Deposits', 'rank' => 30],
    ];
    foreach ($lot_type_labels as $idno => $lbl) {
        $t_item = ca_list_items::find(['list_id' => $t_lot_type_list->getPrimaryKey(), 'idno' => $idno, 'deleted' => 0], ['returnAs' => 'firstModelInstance']);
        if ($t_item) {
            $t_item->setMode(ACCESS_WRITE);
            $t_item->set('rank', $lbl['rank']);
            $t_item->update();
            $t_item->replaceLabel(['name_singular' => $lbl['s'], 'name_plural' => $lbl['p']], $locale_id, null, true);
        }
    }
}

$t_lot_status_list = new ca_lists();
$had_potential_acquisition = false;
if ($t_lot_status_list->load(['list_code' => 'object_lot_statuses'])) {
    $t_lot_status_list->setMode(ACCESS_WRITE);
    $t_lot_status_list->set('default_sort', 1); // Sort by rank: Potential Acquisition -> Pending Accession / Intake -> Accessioned -> Fully Cataloged & Tagged
    $t_lot_status_list->update();

    $lot_status_defs = [
        ['idno' => 'potential_acquisition', 'label_s' => 'Potential Acquisition', 'label_p' => 'Potential Acquisitions', 'default' => 0, 'rank' => 1],
        ['idno' => 'pending_intake',        'label_s' => 'Pending Accession / Intake', 'label_p' => 'Pending Accession / Intake', 'default' => 0, 'rank' => 2],
        ['idno' => 'accessioned',           'label_s' => 'Accessioned', 'label_p' => 'Accessioned', 'default' => 1, 'rank' => 3],
        ['idno' => 'cataloged',             'label_s' => 'Fully Cataloged & Tagged', 'label_p' => 'Fully Cataloged & Tagged', 'default' => 0, 'rank' => 4],
    ];
    $t_existing_pa = ca_list_items::find(['list_id' => $t_lot_status_list->getPrimaryKey(), 'idno' => 'potential_acquisition', 'deleted' => 0], ['returnAs' => 'firstModelInstance']);
    $had_potential_acquisition = (bool)$t_existing_pa;

    foreach ($lot_status_defs as $def) {
        $t_item = ca_list_items::find(['list_id' => $t_lot_status_list->getPrimaryKey(), 'idno' => $def['idno'], 'deleted' => 0], ['returnAs' => 'firstModelInstance']);
        if (!$t_item) {
            $t_item = $t_lot_status_list->addItem($def['idno'], true, $def['default'], null, null, $def['idno'], '', 0, $def['rank']);
            if ($t_item && $t_item->getPrimaryKey()) {
                $t_item->setMode(ACCESS_WRITE);
                $t_item->set('rank', $def['rank']);
                $t_item->update();
                $t_item->addLabel(['name_singular' => $def['label_s'], 'name_plural' => $def['label_p']], $locale_id, null, true);
                echo "Added object_lot_statuses term '{$def['idno']}' (id=" . $t_item->getPrimaryKey() . ")\n";
            } else {
                echo "ERROR adding object_lot_statuses term '{$def['idno']}': " . join('; ', $t_lot_status_list->getErrors()) . "\n";
            }
        } else {
            $t_item->setMode(ACCESS_WRITE);
            $t_item->set('rank', $def['rank']);
            $t_item->set('is_enabled', 1);
            $t_item->set('is_default', $def['default']);
            $t_item->update();
            $t_item->replaceLabel(['name_singular' => $def['label_s'], 'name_plural' => $def['label_p']], $locale_id, null, true);
        }
    }

    // One-time backfill for historical Accessions.xlsx lots imported before potential_acquisition existed.
    if (!$had_potential_acquisition) {
        $backfill_map = [
            'potential_acquisition' => ['2024.8', '2024.9', '2024.32', '2024.36', '2024.41', '2024.45'],
            'pending_intake'        => ['2024.18', '2024.19', '2024.30', '2025.1', '2025.2', '2025.3', '2025.4', '2025.15', '2025.16', '2025.17', '2025.18', '2026.1'],
        ];
        $acc_id = (int)caGetListItemID('object_lot_statuses', 'accessioned');
        foreach ($backfill_map as $st_idno => $stubs) {
            $target_id = (int)caGetListItemID('object_lot_statuses', $st_idno);
            if ($target_id && $acc_id) {
                $db_bf = new Db();
                $db_bf->query(
                    "UPDATE ca_object_lots SET lot_status_id = ? WHERE deleted = 0 AND lot_status_id = ? AND idno_stub IN (?)",
                    [$target_id, $acc_id, $stubs]
                );
                echo "Backfilled {$st_idno} on imported Accessions.xlsx lots (" . $db_bf->affectedRows() . " rows)\n";
            }
        }
    }
}

// Sync existing ca_object_lots.status from lot_status_id so standard workflow status stays aligned internally
$lot_to_workflow_status = [
    'potential_acquisition' => 0, // New
    'pending_intake'        => 1, // Editing in Progress
    'accessioned'           => 2, // Editing Complete
    'cataloged'             => 4, // Completed
];
$db_sync = new Db();
foreach ($lot_to_workflow_status as $lot_idno => $wf_status) {
    $lot_status_item_id = (int)caGetListItemID('object_lot_statuses', $lot_idno);
    if ($lot_status_item_id) {
        $db_sync->query(
            "UPDATE ca_object_lots SET status = ? WHERE deleted = 0 AND lot_status_id = ? AND status <> ?",
            [$wf_status, $lot_status_item_id, $wf_status]
        );
    }
}

$t_deed_el = new ca_metadata_elements();
if ($t_deed_el->load(['element_code' => 'deed_signed_date'])) {
    $t_deed_el->setMode(ACCESS_WRITE);
    $t_deed_el->setSetting('useDatePicker', 1);
    $t_deed_el->setSetting('datePickerDateFormat', 'yy-mm-dd');
    $t_deed_el->update();
    foreach ($t_deed_el->getTypeRestrictions() as $r) {
        $t_r = new ca_metadata_type_restrictions($r['restriction_id']);
        if ($t_r->getPrimaryKey()) {
            $t_r->setMode(ACCESS_WRITE);
            $t_r->setSetting('minAttributesPerRow', 1);
            $t_r->setSetting('maxAttributesPerRow', 1);
            $t_r->update();
        }
    }
}

// Normalize raw lowercase CollectiveAccess system list labels to Title Case for frontend display
$normalized_list_labels = [
    'workflow_statuses' => [
        'new'                 => ['New', 'New'],
        'editing_in_progress' => ['Editing in Progress', 'Editing in Progress'],
        'editing_complete'    => ['Editing Complete', 'Editing Complete'],
        'review_in_progress'  => ['Review in Progress', 'Review in Progress'],
        'completed'           => ['Completed', 'Completed'],
        'needs_reviewed'      => ['Needs Reviewed', 'Needs Reviewed'],
    ],
    'access_statuses' => [
        'internal_only'            => ['Not Accessible to Public', 'Not Accessible to Public'],
        'public_access'            => ['Accessible to Public', 'Accessible to Public'],
        'restricted_public_access' => ['Restricted Public Access', 'Restricted Public Access'],
    ],
    'object_statuses' => [
        'accessioned'           => ['Accessioned', 'Accessioned'],
        'non_accessioned'       => ['Non-Accessioned', 'Non-Accessioned'],
        'pending_accession'     => ['Pending Accession', 'Pending Accession'],
        'potential_acquisition' => ['Potential Acquisition', 'Potential Acquisitions'],
    ],
    'object_representation_types' => [
        'front' => ['Front', 'Front'],
        'back'  => ['Back', 'Back'],
    ],
    'loan_types' => [
        'in'  => ['Loan In', 'Loans In'],
        'out' => ['Loan Out', 'Loans Out'],
    ],
    'place_types' => [
        'continent'    => ['Continent', 'Continents'],
        'country'      => ['Country', 'Countries'],
        'state'        => ['State / Province', 'States / Provinces'],
        'county'       => ['County', 'Counties'],
        'city'         => ['City', 'Cities'],
        'neighborhood' => ['Neighborhood', 'Neighborhoods'],
        'location'     => ['Location', 'Locations'],
        'river'        => ['River', 'Rivers'],
        'socken'       => ['Parish', 'Parishes'],
        'other'        => ['Other Feature', 'Other Features'],
    ],
    'tour_types' => [
        'full_length' => ['Full Tour', 'Full Tours'],
        'short'       => ['Short Tour', 'Short Tours'],
    ],
    'tour_stop_types' => [
        'primary'   => ['Primary Stop', 'Primary Stops'],
        'secondary' => ['Optional Stop', 'Optional Stops'],
    ],
    // Work types: plain names in the New menu and the editor header (were "Software / Game Intellectual Property (ROMIndex)" etc.)
    'occurrence_types' => [
        // Work kinds: see setup_work_kinds.php (content kinds are Playable Works; product kinds are models)
        'software_ip'       => ['Video game', 'Video games'],
        'software_build'    => ['Build or version', 'Builds or versions'],
        'software_package'  => ['Compilation or bundle', 'Compilations and bundles'],
        'tabletop_work'     => ['Tabletop game', 'Tabletop games'],
        'publication_work'  => ['Book or publication', 'Books and publications'],
        'film_work'         => ['Film or video', 'Films and video'],
        'audio_work'        => ['Audio', 'Audio'],
        'hardware_product'  => ['Hardware or system', 'Hardware and systems'],
        'accessory_product' => ['Accessory', 'Accessories'],
        'merch_product'     => ['Merchandise', 'Merchandise'],
    ],
    'collection_label_types'       => ['alt' => ['Alternate', 'Alternate'], 'uf' => ['Use For', 'Use For']],
    'entity_label_types'           => ['alt' => ['Alternate', 'Alternate'], 'uf' => ['Use For', 'Use For']],
    'occurrence_label_types'       => ['alt' => ['Alternate', 'Alternate'], 'uf' => ['Use For', 'Use For']],
    'place_label_types'            => ['alt' => ['Alternate', 'Alternate'], 'uf' => ['Use For', 'Use For']],
    'storage_location_label_types' => ['alt' => ['Alternate', 'Alternate'], 'uf' => ['Use For', 'Use For']],
];
foreach ($normalized_list_labels as $list_code => $items) {
    $t_norm_list = new ca_lists();
    if (!$t_norm_list->load(['list_code' => $list_code])) {
        continue;
    }
    $list_id = (int)$t_norm_list->getPrimaryKey();
    foreach ($items as $idno => $pair) {
        $t_item = ca_list_items::find(['list_id' => $list_id, 'idno' => $idno, 'deleted' => 0], ['returnAs' => 'firstModelInstance']);
        if ($t_item) {
            $t_item->replaceLabel(['name_singular' => $pair[0], 'name_plural' => $pair[1]], $locale_id, null, true);
        }
    }
}

// Enable native per-value Source display/editing (ca_attributes.value_source) on enriched metadata elements
// so curators can see and change whether Description, Date Issued, Platform, etc. came from igdb, wikidata, openlibrary, or internal.
$source_tracked_elements = [
    'description',
    'release_date',
    'platform',
    'edition_variant',
    'region_code',
    'source_url',
    'attribution_note',
];
foreach ($source_tracked_elements as $el_code) {
    $t_el = new ca_metadata_elements();
    if ($t_el->load(['element_code' => $el_code])) {
        $t_el->setMode(ACCESS_WRITE);
        $t_el->setSetting('includeSourceData', 1);
        $t_el->update();
    }
}

$rep_display_template = "<ifdef code='ca_object_representations.preferred_labels.name'><if rule='^ca_object_representations.preferred_labels.name !~ /BLANK/'><div><strong>^ca_object_representations.preferred_labels.name</strong></div></if></ifdef>"
    . "<div><strong>Source:</strong> <ifdef code='ca_object_representations.source_id'>^ca_object_representations.source_id</ifdef><ifnotdef code='ca_object_representations.source_id'><em>Not set</em></ifnotdef></div>"
    . "<ifdef code='ca_object_representations.original_filename'><div style='color:#666;font-size:11px;'>File: ^ca_object_representations.original_filename</div></ifdef>"
    . "<div style='color:#666;font-size:11px;'>^ca_object_representations.access</div>";

$uis_config = [
    [
        'code' => 'marla_object_ui',
        'name' => 'MARLA Object Editor',
        'table' => 'ca_objects',
        'replace_screens' => true,
        'screens' => [
            [
                // Everything a student worker needs to accession one item, in the
                // order they handle it: identify, link to the Work, shelve, grade, tag.
                'idno' => 'intake',
                'name' => 'Quick Intake',
                'is_default' => 1,
                'placements' => [
                    'preferred_labels' => ['label' => 'Title (as printed on item)'],
                    'idno' => ['label' => 'Accession Identifier (YYYY.LOT.ITEM, e.g. 2024.12.3)'],
                    'ca_object_lots' => ['label' => 'Accession Lot / Donation Batch'],
                    'ca_occurrences' => ['label' => 'Work / Intellectual Property (link or create)'],
                    'ca_objects.platform' => ['label' => 'Platform of THIS copy'],
                    'ca_storage_locations' => ['label' => 'Shelf / Storage Location'],
                    'ca_objects.condition_grade' => ['label' => 'Condition Grade'],
                    'ca_objects.condition_notes' => ['label' => 'Condition Notes'],
                    'ca_objects.tag_status' => ['label' => 'Physical Label Status'],
                    'ca_objects.tagged_flag' => ['label' => 'Current Label Affixed'],
                    'ca_object_representations' => ['label' => 'Photos / Scans of this Copy', 'display_template' => $rep_display_template],
                    'ca_objects_components_list' => ['label' => 'Parts (box, manual, disc...)'],
                    'ca_objects.part_code' => ['label' => 'Part Type (components only)'],
                    'ca_objects.part_sequence' => ['label' => 'Part Copy # (components only)'],
                    'ca_objects.media_role' => ['label' => 'Media Role / Disc Identifier (e.g. Disc 1, Claire Disc, Cartridge)'],
                    // Game Releases only: how many discs make a full set, so IP Justification can tell a complete copy.
                    'ca_objects.media_part_count' => ['label' => 'Discs or cartridges in this release', 'description' => 'Only if the game came on more than one disc or cartridge. Leave blank for one.'],
                    // Lab Equipment, Consoles and Peripherals only: what the arcade has installed on this station.
                    'ca_objects.arcade_installs' => ['label' => 'Games installed on this station', 'description' => 'For flash carts, kiosks, consoles and headsets: one entry per game. Leave Platform blank if it is the station\'s own platform. The file path and checksum are staff-only. IP Justification checks each game against the copies the lab owns.'],
                    'ca_objects.marla_classification' => ['label' => 'Type / Classification'],
                    'status' => null,
                    'access' => null,
                ]
            ],
            [
                // Copy & Release metadata: edition, region, identifiers, and release-specific
                // entities (publisher, port developer, distributor) for this physical release.
                'idno' => 'publication',
                'name' => 'Edition & Identifiers',
                'is_default' => 0,
                'placements' => [
                    'ca_objects.edition_variant' => ['label' => 'Edition / Variant (e.g. Greatest Hits)'],
                    'ca_objects.media_roles' => ['label' => 'Named discs, if they have names', 'description' => 'Only for sets whose discs have names rather than numbers, e.g. "Leon, Claire". Separate names with commas.'],
                    'ca_objects.region_code' => ['label' => 'Region'],
                    'ca_objects.language' => ['label' => 'Language'],
                    'ca_objects.release_date' => ['label' => 'Date Issued (this Edition)'],
                    'ca_entities' => ['label' => 'Publishers & Contributors (Port Developer, Distributor)', 'restrict_to_relationship_types' => ['publisher', 'developer', 'distributor']],
                    'nonpreferred_labels' => ['label' => 'Alternative Titles'],
                    'ca_objects.upc_barcode' => ['label' => 'UPC'],
                    'ca_objects.isbn_code' => ['label' => 'ISBN'],
                    'ca_objects.serial_number' => ['label' => 'Hardware Serial Number'],
                    'ca_objects.mpn_code' => ['label' => 'Model / MPN Code'],
                    'ca_objects.sku_code' => ['label' => 'SKU Code'],
                    'ca_objects.asin_code' => ['label' => 'ASIN Code'],
                    'ca_objects.loc_number' => ['label' => 'Library of Congress Number'],
                    'ca_objects.dimensions_cm' => ['label' => 'Extent / Dimensions (cm)'],
                    'ca_objects.description' => ['label' => 'Description'],
                    'ca_objects.mobygames_id' => ['label' => 'MobyGames Game ID'],
                    'ca_objects.consolevariations_id' => ['label' => 'ConsoleVariations ID'],
                    'ca_objects.bgg_id' => ['label' => 'BoardGameGeek ID'],
                    'ca_objects.tmdb_id' => ['label' => 'TMDb ID'],
                    'ca_objects.musicbrainz_id' => ['label' => 'MusicBrainz ID'],
                    'ca_objects.vrcompare_id' => ['label' => 'VRCompare ID'],
                ]
            ],
            [
                'idno' => 'parts_works',
                'name' => 'Hierarchy, Relations & Provenance',
                'is_default' => 0,
                'placements' => [
                    'hierarchy_location' => ['label' => 'Parts & Parent Item Hierarchy', 'open_hierarchy' => 1],
                    'ca_objects' => ['label' => 'Related Items'],
                    'ca_entities' => ['label' => 'Related Creators & Contributors (Donors, Creators)'],
                    'ca_objects.provenance_notes' => ['label' => 'Provenance'],
                    'ca_objects.rom_crc32' => ['label' => "Lab's dump: CRC32", 'description' => 'From the cartridge reader (Sanni OSCR) when this cartridge or disc is dumped: 8 characters, 0-9 and A-F. Staff-only.'],
                    'ca_objects.rom_md5' => ['label' => "Lab's dump: MD5", 'description' => '32 characters, 0-9 and A-F. Staff-only.'],
                    'ca_objects.rom_sha1' => ['label' => "Lab's dump: SHA-1", 'description' => '40 characters, 0-9 and A-F. Staff-only.'],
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
        'replace_screens' => true,
        'screens' => [
            [
                'idno' => 'basic',
                'name' => 'Basic Info',
                'is_default' => 1,
                'placements' => [
                    'preferred_labels' => ['label' => 'Entity Name / Organization'],
                    'ca_entities.donor_email' => ['label' => 'Donor E-mail (Restricted)'],
                    'ca_entities.donor_phone_primary' => ['label' => 'Phone 1 / Primary Phone (Restricted)'],
                    'ca_entities.donor_phone_secondary' => ['label' => 'Phone 2 / Secondary Phone (Restricted)'],
                    'nonpreferred_labels' => ['label' => 'Alternate Names / Aliases'],
                    'idno' => ['label' => 'Identifier'],
                    'ca_object_lots' => ['label' => 'Related Donation Lots'],
                    'ca_objects' => ['label' => 'Related Objects'],
                    'ca_occurrences' => ['label' => 'Related Intellectual Properties'],
                    'status' => null,
                    'access' => null,
                ]
            ]
        ]
    ],
    [
        'code' => 'marla_occurrence_ui',
        'name' => 'MARLA Work Editor',
        'table' => 'ca_occurrences',
        'replace_screens' => true,
        'screens' => [
            [
                'idno' => 'basic',
                'name' => 'Basic Info & Cover Art',
                'is_default' => 1,
                'placements' => [
                    'preferred_labels' => ['label' => 'Title'],
                    'idno' => ['label' => 'Identifier'],
                    'ca_object_representations' => ['label' => 'Cover Art / Media', 'display_template' => $rep_display_template],
                    'ca_occurrences.platform' => ['label' => 'Platform / System'],
                    'ca_occurrences.release_date' => ['label' => 'Date Issued (Original)'],
                    'ca_entities' => ['label' => 'Creators & Publishers', 'restrict_to_relationship_types' => ['developer', 'publisher']],
                    'ca_occurrences.edition_variant' => ['label' => 'Edition / Version'],
                    'ca_occurrences.region_code' => ['label' => 'Region'],
                    'ca_occurrences.description' => ['label' => 'Description'],
                    'ca_occurrences.source_url' => ['label' => 'Source URL'],
                    'ca_occurrences.attribution_note' => ['label' => 'Rights & Attribution'],
                    'nonpreferred_labels' => ['label' => 'Alternative Titles'],
                    'ca_occurrences' => ['label' => 'Related Works / Compilations'],
                    'ca_objects' => ['label' => 'Related Physical Items'],
                    'status' => null,
                    'access' => null,
                ]
            ],
            [
                // Kept as idno 'preservation' so the screen keeps its id and existing links still work.
                // Arcade installs, disc counts and checksums moved off the Work (setup_arcade_stations.php):
                // they describe a copy or a station, and a Work covers every platform the game came out on.
                'idno' => 'preservation',
                'name' => 'IDs & Links',
                'is_default' => 0,
                'placements' => [
                    'ca_occurrences.igdb_id' => ['label' => 'IGDB ID', 'description' => 'The number in the game\'s IGDB record. Cover art, platforms and credits come from here.'],
                    'ca_occurrences.wikidata_id' => ['label' => 'Wikidata ID', 'description' => 'Starts with Q, e.g. Q1050286.'],
                    'ca_occurrences.mobygames_id' => ['label' => 'MobyGames ID'],
                    'ca_occurrences.steamgriddb_id' => ['label' => 'SteamGridDB ID', 'description' => 'Source of the vertical cover art, when IGDB has none.'],
                    'ca_occurrences.bgg_id' => ['label' => 'BoardGameGeek ID (board and tabletop games)'],
                    'ca_occurrences.tmdb_id' => ['label' => 'TMDb ID (films and TV)'],
                    'ca_occurrences.musicbrainz_id' => ['label' => 'MusicBrainz ID (music)'],
                    'ca_occurrences.developer' => ['label' => 'Developer, as text from the spreadsheet import', 'readonly' => 1, 'description' => 'Read only. Edit credits under Creators & Publishers on the first tab; the catalog uses those first and falls back to this text.'],
                    'ca_occurrences.publisher' => ['label' => 'Publisher, as text from the spreadsheet import', 'readonly' => 1, 'description' => 'Read only. Edit credits under Creators & Publishers on the first tab.'],
                    'ca_occurrences.ip_full_descriptor' => ['label' => 'Description from the old ROM index spreadsheet', 'readonly' => 1, 'description' => 'Read only. Kept as a record of the original spreadsheet row.'],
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
                    'idno' => ['label' => 'Location Code (e.g. MRL-4A, BKR-5A, BOX-4)'],
                    'hierarchy_location' => ['label' => 'Parent Room / Shelf Hierarchy', 'open_hierarchy' => 1],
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
        'replace_screens' => true,
        'screens' => [
            [
                'idno' => 'basic',
                'name' => 'Basic Info',
                'is_default' => 1,
                'placements' => [
                    'preferred_labels' => ['label' => 'Lot Name / Description'],
                    'idno_stub' => ['label' => 'Lot Number (YYYY.Batch, e.g. 2026.2)'],
                    'lot_status_id' => ['label' => 'Accession / Lot Status'],
                    'ca_object_lots.deed_signed_date' => ['label' => 'Deed of Gift Signed Date'],
                    'ca_object_lots.iu_foundation_sent' => ['label' => 'Deed of Gift Sent to IU Foundation?'],
                    'ca_entities' => ['label' => 'Donors'],
                    'ca_objects' => ['label' => 'Objects in this Lot'],
                    'access' => null,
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
        'code' => 'standard_representation_ui',
        'name' => 'MARLA Media / Cover Art Editor',
        'table' => 'ca_object_representations',
        'replace_screens' => false,
        'screens' => [
            [
                'idno' => 'screen_23_0',
                'name' => 'Basic Info',
                'is_default' => 1,
                'placements' => [
                    'preferred_labels' => ['label' => 'Caption / Title'],
                    'source_id' => ['label' => 'Media / Artwork Source'],
                    'idno' => ['label' => 'Identifier'],
                    'ca_object_representations_media_display' => null,
                    'ca_object_representation_captions' => null,
                    'ca_object_representation_sidecars' => null,
                    'access' => null,
                    'status' => null,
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

    // If replace_screens is true, delete old screens (including unlabeled orphans) that are not in the new configuration
    if (!empty($ui_info['replace_screens'])) {
        $desired_idnos = array_column($ui_info['screens'], 'idno');
        $db_scr = new Db();
        $qr_scr = $db_scr->query("SELECT screen_id, idno FROM ca_editor_ui_screens WHERE ui_id = ?", [$ui_id]);
        while ($qr_scr->nextRow()) {
            $sid = (int)$qr_scr->get('screen_id');
            $s_idno = (string)$qr_scr->get('idno');
            if ($s_idno === '' || !in_array($s_idno, $desired_idnos, true)) {
                echo "    Deleting obsolete screen '{$s_idno}' (id={$sid})...\n";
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
            $t_screen->replaceLabel(['name' => $screen_name], $locale_id, null, true);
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
                    if (in_array($sk, ['label', 'description', 'add_label'], true)) {
                        $settings_arr[$sk] = [$locale_id => $sv];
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

// Fix broken stock search form placements on ca_occurrences_adv_search (form_code = 'ca_occurrences_adv_search')
// where ca_places.access and ca_places.status were erroneously placed instead of ca_occurrences.access / ca_occurrences.status.
$db_sf = new Db();
$db_sf->query("
    UPDATE ca_search_form_placements p
    JOIN ca_search_forms f ON f.form_id = p.form_id
    SET p.bundle_name = 'ca_occurrences.access'
    WHERE f.table_num = 67 AND p.bundle_name = 'ca_places.access'
");
$db_sf->query("
    UPDATE ca_search_form_placements p
    JOIN ca_search_forms f ON f.form_id = p.form_id
    SET p.bundle_name = 'ca_occurrences.status'
    WHERE f.table_num = 67 AND p.bundle_name = 'ca_places.status'
");

// Clear all CollectiveAccess caches
echo "Flushing caches...\n";
CompositeCache::flush();
echo "All MARLA editor UIs successfully configured!\n";
