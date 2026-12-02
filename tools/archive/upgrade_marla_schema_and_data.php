<?php
/**
 * MARLA CollectiveAccess Schema & Data Upgrade Script
 *
 * 1. Creates Controlled Vocabulary Lists (marla_yes_no, marla_tag_status,
 *    marla_classifications, marla_part_codes, marla_regions, marla_languages,
 *    marla_platforms).
 * 2. Converts free-text metadata elements into student-friendly Checkboxes,
 *    Multi-Select Checklists, and Dropdowns.
 * 3. Re-maps misclassified ca_objects.type_id values (Literature, Board Games,
 *    TTRPGs, Hardware Consoles, Peripherals, Empty Game Boxes, Taylor Artifacts).
 * 4. Restores the 22 multi-part items (49 component rows) that collided on idno.
 * 5. Populates the full Storage Location hierarchy (MRL, BKR, ETL, shelves, BOX-1..7)
 *    and links objects via ca_objects_x_storage_locations.
 * 6. Links all objects to their Accession Lots (ca_objects.lot_id) and creates/links
 *    Donor Entities (ca_entities -> ca_object_lots_x_entities) with restricted PII.
 * 7. Cleans ca_object_labels.name_sort so bracketed titles sort naturally.
 */

define('__CA_APP_MODE__', 'CLI');
require_once(file_exists(__DIR__ . '/setup.php') ? __DIR__ . '/setup.php' : '/var/www/html/setup.php');

$db = new Db();
$locale_id = 1; // en_US

echo "=== STEP 1: Creating / Updating Controlled Vocabulary Lists ===\n";

function ensureList($list_code, $list_name, $is_hier = 0, $is_vocab = 1, $default_sort = 1) {
    global $db, $locale_id;
    $t_list = ca_lists::find(['list_code' => $list_code], ['returnAs' => 'firstModelInstance']);
    if (!$t_list) {
        $t_list = new ca_lists();
        $t_list->setMode(ACCESS_WRITE);
        $t_list->set('list_code', $list_code);
        $t_list->set('is_system_list', 0);
        $t_list->set('is_hierarchical', $is_hier);
        $t_list->set('use_as_vocabulary', $is_vocab);
        $t_list->set('default_sort', $default_sort);
        $t_list->insert();
        if ($t_list->numErrors()) {
            die("ERROR creating list {$list_code}: " . join('; ', $t_list->getErrors()) . "\n");
        }
        $t_list->addLabel(['name' => $list_name], $locale_id, null, true);
        echo "  Created list '{$list_code}' (id=" . $t_list->getPrimaryKey() . ")\n";
    } else {
        $t_list->setMode(ACCESS_WRITE);
        $t_list->set('default_sort', $default_sort);
        $t_list->set('use_as_vocabulary', $is_vocab);
        $t_list->update();
        echo "  Found existing list '{$list_code}' (id=" . $t_list->getPrimaryKey() . ")\n";
    }
    return $t_list;
}

function ensureListItem($t_list, $idno, $name_singular, $name_plural, $rank = 1, $is_default = 0, $item_value = null) {
    global $db, $locale_id;
    $list_id = $t_list->getPrimaryKey();
    if ($item_value === null) {
        $item_value = $idno;
    }
    $qr = $db->query("SELECT item_id FROM ca_list_items WHERE list_id = ? AND idno = ? AND deleted = 0", [$list_id, $idno]);
    if ($qr->nextRow()) {
        $item_id = (int)$qr->get('item_id');
        $db->query("UPDATE ca_list_items SET `rank` = ?, is_default = ?, item_value = ?, is_enabled = 1 WHERE item_id = ?", [$rank, $is_default, $item_value, $item_id]);
        $db->query("UPDATE ca_list_item_labels SET name_singular = ?, name_plural = ? WHERE item_id = ? AND locale_id = ?", [$name_singular, $name_plural, $item_id, $locale_id]);
        return $item_id;
    }
    // addItem($value, $enabled, $default, $parent_id, $type_id, $idno, $validation_format, $status, $access, $rank)
    $t_item = $t_list->addItem($item_value, true, (bool)$is_default, null, null, $idno, '', 0, 1, $rank);
    if (!$t_item) {
        die("ERROR adding item {$idno} to list {$list_id}: " . join('; ', $t_list->getErrors()) . "\n");
    }
    $t_item->addLabel(
        ['name_singular' => $name_singular, 'name_plural' => $name_plural, 'description' => ''],
        $locale_id, null, true
    );
    return (int)$t_item->getPrimaryKey();
}

// 1.1 marla_yes_no (for 1-click checkboxes)
$t_yes_no = ensureList('marla_yes_no', 'MARLA Yes / No Checkbox', 0, 0, 1);
$yn_ids = [
    'yes' => ensureListItem($t_yes_no, '1_yes', 'Yes', 'Yes', 1, 0, '1'),
    'no'  => ensureListItem($t_yes_no, '2_no',  'No',  'No',  2, 1, '0'),
];

// 1.2 marla_tag_status (for legacy tag tracking alongside checkbox)
$t_tag_status = ensureList('marla_tag_status', 'MARLA Physical Tag Status', 0, 1, 1);
$tag_status_ids = [
    'tagged'     => ensureListItem($t_tag_status, 'tagged',     'Tagged (Current Label)',           'Tagged (Current Label)',           1, 0),
    'untagged'   => ensureListItem($t_tag_status, 'untagged',   'Untagged (Needs Label)',           'Untagged (Needs Label)',           2, 1),
    'old_tag'    => ensureListItem($t_tag_status, 'old_tag',    'Legacy "Old" Tag (Needs Re-tag)',  'Legacy "Old" Tag (Needs Re-tag)',  3, 0),
    'paper_slip' => ensureListItem($t_tag_status, 'paper_slip', 'Paper Slip ("Slip")',              'Paper Slip ("Slip")',              4, 0),
    'other_tag'  => ensureListItem($t_tag_status, 'other_tag',  'Other / Loose / Pink Sticker',     'Other / Loose / Pink Sticker',     5, 0),
];

// 1.3 marla_classifications (multi-select checkboxes)
$t_class_list = ensureList('marla_classifications', 'MARLA Classifications', 0, 1, 1);
$classifications_def = [
    // [idno, singular (short tag), plural (editor checkbox & facet label), rank]
    ['Game',           'Game',           'Game',                                 1],
    ['VG',             'VG',             'VG (Video Game)',                      2],
    ['BG',             'BG',             'BG (Board Game)',                      3],
    ['TTRPG',          'TTRPG',          'TTRPG (Tabletop RPG)',                 4],
    ['Release',        'Release',        'Release',                              5],
    ['Hardware',       'Hardware',       'Hardware',                             6],
    ['Platform',       'Platform',       'Platform (Console / System)',          7],
    ['Accessory',      'Accessory',      'Accessory (Controller / Peripheral)',  8],
    ['Parts',          'Parts',          'Parts (Hardware / Internal)',          9],
    ['Supplemental',   'Supplemental',   'Supplemental (Box / Manual / Guide)', 10],
    ['Ephemera',       'Ephemera',       'Ephemera (Insert / Poster / Promo)',  11],
    ['Merchandise',    'Merchandise',    'Merchandise',                         12],
    ['Literature',     'Literature',     'Literature (Book / Guide / Magazine)',13],
    ['Film',           'Film',           'Film / Video',                        14],
    ['Music',          'Music',          'Music / Soundtrack',                  15],
    ['Toy',            'Toy',            'Toy',                                 16],
    ['Tool',           'Tool',           'Tool (Lab Equipment)',                17],
    ['Bootleg',        'Bootleg',        'Bootleg',                             18],
    ['Reproduction',   'Reproduction',   'Reproduction',                        19],
    ['Dedicated Mini', 'Dedicated Mini', 'Dedicated Mini Console',              20],
    ['Student Work',   'Student Work',   'Student Work',                        21],
];
$class_item_ids = [];
foreach ($classifications_def as $cdef) {
    $class_item_ids[$cdef[0]] = ensureListItem($t_class_list, $cdef[0], $cdef[1], $cdef[2], $cdef[3], 0);
}

// 1.4 marla_part_codes (Part Type A-F dropdown)
$t_part_list = ensureList('marla_part_codes', 'MARLA Component Part Codes (A-F)', 0, 1, 1);
$parts_def = [
    ['A', 'Part A - Primary Part (Media / Console / Core Game)', 'A - Primary Part (Media / Console / Core Game)', 1],
    ['B', 'Part B - Container (Box / Case / Sleeve)',            'B - Container (Box / Case / Sleeve)',            2],
    ['C', 'Part C - Printed Manual / Warranty / Insert',         'C - Printed Manual / Warranty / Insert',         3],
    ['D', 'Part D - Peripheral / Controller / Dock',             'D - Peripheral / Controller / Dock',             4],
    ['E', 'Part E - Cable / Power Adapter',                      'E - Cable / Power Adapter',                      5],
    ['F', 'Part F - Non-Printed Bonus / Map / Feelie',           'F - Non-Printed Bonus / Map / Feelie',           6],
];
$part_item_ids = [];
foreach ($parts_def as $pdef) {
    $part_item_ids[$pdef[0]] = ensureListItem($t_part_list, $pdef[0], $pdef[1], $pdef[2], $pdef[3], 0);
}

// 1.5 marla_regions (Region dropdown)
$t_region_list = ensureList('marla_regions', 'MARLA Regions', 0, 1, 1);
$regions_def = [
    ['NTSC-U',      'NTSC-U (North America)',        'NTSC-U (North America)',        1],
    ['NTSC-J',      'NTSC-J (Japan / Asia)',         'NTSC-J (Japan / Asia)',         2],
    ['PAL',         'PAL (Europe / Australia / UK)', 'PAL (Europe / Australia / UK)', 3],
    ['Region-Free', 'Region-Free / Worldwide',       'Region-Free / Worldwide',       4],
    ['Other',       'Other Region',                  'Other Region',                  5],
];
$region_item_ids = [];
foreach ($regions_def as $rdef) {
    $region_item_ids[$rdef[0]] = ensureListItem($t_region_list, $rdef[0], $rdef[1], $rdef[2], $rdef[3], 0);
}

// 1.6 marla_languages (Language checklist)
$t_lang_list = ensureList('marla_languages', 'MARLA Languages', 0, 1, 1);
$langs_def = [
    ['English',        'English',        'English',        1, 1],
    ['Japanese',       'Japanese',       'Japanese',       2, 0],
    ['Spanish',        'Spanish',        'Spanish',        3, 0],
    ['French',         'French',         'French',         4, 0],
    ['German',         'German',         'German',         5, 0],
    ['Multi-Language', 'Multi-Language', 'Multi-Language', 6, 0],
    ['Other',          'Other',          'Other',          7, 0],
];
$lang_item_ids = [];
foreach ($langs_def as $ldef) {
    $lang_item_ids[$ldef[0]] = ensureListItem($t_lang_list, $ldef[0], $ldef[1], $ldef[2], $ldef[3], $ldef[4]);
}

// 1.7 marla_platforms (Canonical Platforms dropdown/list)
$t_plat_list = ensureList('marla_platforms', 'MARLA Platforms & Systems', 0, 1, 1);
$platforms_def = [
    'PC',
    'Windows',
    'DOS',
    'PCVR',
    'PlayStation',
    'PlayStation 2',
    'PlayStation 3',
    'PlayStation 4',
    'PSP',
    'PS Vita',
    'Xbox',
    'Xbox 360',
    'Xbox One',
    'NES',
    'Famicom',
    'SNES',
    'Nintendo 64',
    'Virtual Boy',
    'GameCube',
    'Wii',
    'Wii U',
    'Nintendo Switch',
    'Game Boy',
    'Game Boy Color',
    'Game Boy Advance',
    'Nintendo DS',
    'Nintendo 3DS',
    'New Nintendo 3DS',
    'Genesis',
    'Game Gear',
    'SEGA Saturn',
    'Dreamcast',
    'Atari 2600',
    'Intellivision',
    'Odyssey 300',
    'Odyssey 500',
    'VIC-20',
    'Commodore 64',
    'Commodore 128',
    '3DO',
    'V.Smile',
    'Meta Quest',
    'Meta Quest 2',
    'Android',
    'iOS',
    'DVD',
    'HD DVD',
    'Dedicated',
    'Multi-Platform',
    'Print',
];
$plat_item_ids = [];
$rank = 1;
foreach ($platforms_def as $pname) {
    $plat_item_ids[$pname] = ensureListItem($t_plat_list, $pname, $pname, $pname, $rank++, 0);
}

echo "=== STEP 2: Upgrading Metadata Elements to List / Checkbox / Dropdown ===\n";

function configureListElement($element_code, $label_name, $list_id, $render, $max_per_row = 1, $extra_settings = [], $tables = [57]) {
    global $db, $locale_id;
    $t_el = ca_metadata_elements::find(['element_code' => $element_code], ['returnAs' => 'firstModelInstance']);
    if (!$t_el) {
        $t_el = new ca_metadata_elements();
        $t_el->setMode(ACCESS_WRITE);
        $t_el->set('element_code', $element_code);
        $t_el->set('datatype', 3); // List
        $t_el->set('list_id', $list_id);
        $t_el->insert();
        $t_el->addLabel(['name' => $label_name], $locale_id, null, true);
    } else {
        $el_id = $t_el->getPrimaryKey();
        $db->query("UPDATE ca_metadata_elements SET datatype = 3, list_id = ? WHERE element_id = ?", [$list_id, $el_id]);
        $db->query("UPDATE ca_metadata_element_labels SET name = ? WHERE element_id = ? AND locale_id = ?", [$label_name, $el_id, $locale_id]);
        $t_el->load($el_id);
    }
    $t_el->setMode(ACCESS_WRITE);
    $default_settings = [
        'listWidth' => 45,
        'listHeight' => '200px',
        'doesNotTakeLocale' => 1,
        'singleValuePerLocale' => 0,
        'requireValue' => 0,
        'allowDuplicateValues' => 0,
        'raiseErrorOnDuplicateValue' => 0,
        'implicitNullOption' => ($render === 'select') ? 1 : 0,
        'nullOptionText' => 'Not set / None',
        'useDefaultWhenNull' => ($render === 'yes_no_checkboxes') ? 1 : 0,
        'canBeUsedInSort' => 1,
        'render' => $render,
        'renderInSearchBuilder' => 1,
        'useSingular' => 0,
        'useTextEntryInSearchBuilderWhenListLongerThan' => 500,
        'auto_shrink' => 0,
        'maxColumns' => 3,
        'canBeUsedInSearchForm' => 1,
        'canBeUsedInDisplay' => 1,
        'canMakePDF' => 0,
        'canMakePDFForValue' => 0,
        'displayTemplate' => '',
        'displayDelimiter' => ', ',
        'restrictToTypes' => '',
        'currentSelectionDisplayFormat' => '',
        'minimizeExistingValues' => 0,
        'deferHierarchyLoad' => 0,
        'separateDisabledValues' => 0,
        'hideDisabledValues' => 0,
        'includeSourceData' => 0
    ];
    foreach ($extra_settings as $k => $v) {
        $default_settings[$k] = $v;
    }
    foreach ($default_settings as $k => $v) {
        $t_el->setSetting($k, $v);
    }
    $t_el->update();

    $el_id = (int)$t_el->getPrimaryKey();
    foreach ($tables as $tnum) {
        $qr = $db->query("SELECT restriction_id FROM ca_metadata_type_restrictions WHERE element_id = ? AND table_num = ?", [$el_id, $tnum]);
        if ($qr->nextRow()) {
            $rid = (int)$qr->get('restriction_id');
            $t_r = new ca_metadata_type_restrictions($rid);
            $t_r->setMode(ACCESS_WRITE);
            $t_r->setSetting('minAttributesPerRow', 0);
            $t_r->setSetting('maxAttributesPerRow', $max_per_row);
            $t_r->setSetting('minimumAttributeBundlesToDisplay', 1);
            $t_r->update();
        } else {
            $t_r = new ca_metadata_type_restrictions();
            $t_r->setMode(ACCESS_WRITE);
            $t_r->set('table_num', $tnum);
            $t_r->set('type_id', null);
            $t_r->set('element_id', $el_id);
            $t_r->set('include_subtypes', 1);
            $t_r->setSetting('minAttributesPerRow', 0);
            $t_r->setSetting('maxAttributesPerRow', $max_per_row);
            $t_r->setSetting('minimumAttributeBundlesToDisplay', 1);
            $t_r->insert();
        }
    }
    echo "  Configured element '{$element_code}' (id={$el_id}, render={$render}, max={$max_per_row})\n";
    return $el_id;
}

$el_class_id    = configureListElement('marla_classification', 'Classification', $t_class_list->getPrimaryKey(), 'checklist', 25, ['maxColumns' => 3, 'useSingular' => 0, 'displayDelimiter' => ', '], [57]);
$el_tagged_id   = configureListElement('tagged_flag', 'Physically Tagged', $t_yes_no->getPrimaryKey(), 'yes_no_checkboxes', 1, ['useDefaultWhenNull' => 1], [57]);
$el_tagstat_id  = configureListElement('tag_status', 'Tag Status / Note', $t_tag_status->getPrimaryKey(), 'select', 1, ['implicitNullOption' => 0, 'useDefaultWhenNull' => 1], [57]);
$el_part_id     = configureListElement('part_code', 'Part Type (Prt X)', $t_part_list->getPrimaryKey(), 'select', 1, ['implicitNullOption' => 1, 'nullOptionText' => 'None (Main / Parent Item)'], [57]);
$el_plat_id     = configureListElement('platform', 'Platform / System', $t_plat_list->getPrimaryKey(), 'select', 10, ['implicitNullOption' => 1, 'nullOptionText' => 'None / Not Applicable', 'displayDelimiter' => ', '], [57, 67]);
$el_region_id   = configureListElement('region_code', 'Region', $t_region_list->getPrimaryKey(), 'select', 3, ['implicitNullOption' => 1, 'nullOptionText' => 'Not Specified'], [57, 67]);
$el_lang_id     = configureListElement('language', 'Language', $t_lang_list->getPrimaryKey(), 'checklist', 10, ['maxColumns' => 4, 'displayDelimiter' => ', '], [57]);
$el_iuf_id      = configureListElement('iu_foundation_sent', 'Sent to IU Foundation', $t_yes_no->getPrimaryKey(), 'yes_no_checkboxes', 1, ['useDefaultWhenNull' => 1], [51]);
$el_rominst_id  = configureListElement('rom_installed_flag', 'Installed on Lab Kiosk / Flashcart', $t_yes_no->getPrimaryKey(), 'yes_no_checkboxes', 1, ['useDefaultWhenNull' => 1], [67]);

// Update label of part_sequence for clarity
$db->query("UPDATE ca_metadata_element_labels SET name = 'Part Copy # (Prt #)' WHERE element_id = 30 AND locale_id = 1");

echo "=== STEP 3: Loading CSV Reference Data & Existing Attributes ===\n";

$csv_dir = '/home/etherlucid/Documents/antigravity/noble-bell/collectiveaccess/import_ready';
if (!is_dir($csv_dir)) {
    $csv_dir = is_dir('/tmp/import_ready') ? '/tmp/import_ready' : __DIR__ . '/../import_ready';
}

function readCsvRows($filepath) {
    $rows = [];
    if (($h = fopen($filepath, 'r')) !== false) {
        $headers = fgetcsv($h);
        while (($data = fgetcsv($h)) !== false) {
            $r = [];
            foreach ($headers as $idx => $col) {
                $r[$col] = isset($data[$idx]) ? trim($data[$idx]) : '';
            }
            $rows[] = $r;
        }
        fclose($h);
    }
    return $rows;
}

$lot_rows = readCsvRows($csv_dir . '/2_accession_lots_and_donors.csv');
$ip_rows  = readCsvRows($csv_dir . '/3_software_ips_romindex.csv');
$obj_rows = readCsvRows($csv_dir . '/4_physical_objects_and_parts.csv');

echo "  Loaded " . count($lot_rows) . " lots, " . count($ip_rows) . " IPs, " . count($obj_rows) . " object rows from CSV.\n";

// Lookup object_types item_ids
$obj_type_ids = [];
$qr = $db->query("SELECT item_id, idno FROM ca_list_items WHERE list_id = 7 AND deleted = 0");
while ($qr->nextRow()) {
    $obj_type_ids[$qr->get('idno')] = (int)$qr->get('item_id');
}

// Helper to normalize platform strings into array of canonical platform names
function normalizePlatforms($raw_str, $obj_title = '') {
    $plat_map = [
        'pc' => 'PC',
        'windows' => 'Windows',
        'dos' => 'DOS',
        'pcvr' => 'PCVR',
        'playstation' => 'PlayStation',
        'playstation 1' => 'PlayStation',
        'ps1' => 'PlayStation',
        'playstation 2' => 'PlayStation 2',
        'ps2' => 'PlayStation 2',
        'playstation 3' => 'PlayStation 3',
        'ps3' => 'PlayStation 3',
        'playstation 4' => 'PlayStation 4',
        'ps4' => 'PlayStation 4',
        'psp' => 'PSP',
        'ps vita' => 'PS Vita',
        'playstation vita' => 'PS Vita',
        'xbox' => 'Xbox',
        'xbox classic' => 'Xbox',
        'xbox 360' => 'Xbox 360',
        'xbox one' => 'Xbox One',
        'nes' => 'NES',
        'famicom' => 'Famicom',
        'snes' => 'SNES',
        'nintendo 64' => 'Nintendo 64',
        'n64' => 'Nintendo 64',
        'virtual boy' => 'Virtual Boy',
        'gamecube' => 'GameCube',
        'nintendo gamecube' => 'GameCube',
        'wii' => 'Wii',
        'wii u' => 'Wii U',
        'nintendo switch' => 'Nintendo Switch',
        'game boy' => 'Game Boy',
        'game boy color' => 'Game Boy Color',
        'game boy advance' => 'Game Boy Advance',
        'gba' => 'Game Boy Advance',
        'nintendo ds' => 'Nintendo DS',
        'nintendo 3ds' => 'Nintendo 3DS',
        'new nintendo 3ds' => 'New Nintendo 3DS',
        'genesis' => 'Genesis',
        'sega genesis' => 'Genesis',
        'game gear' => 'Game Gear',
        'sega game gear' => 'Game Gear',
        'sega saturn' => 'SEGA Saturn',
        'dreamcast' => 'Dreamcast',
        'sega dreamcast' => 'Dreamcast',
        'atari 2600' => 'Atari 2600',
        'intellivision' => 'Intellivision',
        'odyssey 300' => 'Odyssey 300',
        'odyssey 500' => 'Odyssey 500',
        'vic-20' => 'VIC-20',
        'c64' => 'Commodore 64',
        'commodore 64' => 'Commodore 64',
        'commodore 128' => 'Commodore 128',
        '3do' => '3DO',
        'v.smile' => 'V.Smile',
        'meta quest' => 'Meta Quest',
        'oculus quest' => 'Meta Quest',
        'meta quest 2' => 'Meta Quest 2',
        'quest 2' => 'Meta Quest 2',
        'android' => 'Android',
        'ios' => 'iOS',
        'dvd' => 'DVD',
        'hd dvd' => 'HD DVD',
        'dedicated' => 'Dedicated',
        'multi-platform' => 'Multi-Platform',
        'print' => 'Print',
    ];
    $result = [];
    $parts = preg_split('/[;,]+/', (string)$raw_str);
    foreach ($parts as $p) {
        $p_clean = strtolower(trim($p));
        if (!$p_clean || $p_clean === 'n/a' || $p_clean === 'canon canoscan lide210') {
            continue;
        }
        if (isset($plat_map[$p_clean])) {
            $canon = $plat_map[$p_clean];
            if (!in_array($canon, $result, true)) {
                $result[] = $canon;
            }
        }
    }
    if (empty($result)) {
        if (stripos($obj_title, 'Nintendo Gamecube') !== false) {
            $result[] = 'GameCube';
        } elseif (stripos($obj_title, 'Oculus Quest') !== false) {
            $result[] = 'Meta Quest';
        }
    }
    return $result;
}

// Helper to normalize classification string into array of canonical classification tags
function normalizeClassifications($raw_str, $obj_title = '', $part_code = '', $is_empty_box = false) {
    if ($is_empty_box) {
        return ['Game', 'VG', 'Supplemental'];
    }
    $tags = [];
    $parts = array_map('trim', explode(',', (string)$raw_str));
    foreach ($parts as $p) {
        if (!$p) continue;
        switch ($p) {
            case 'Text':
            case 'Book / Reference':
            case 'Book':
            case 'Literature':
                $tags[] = 'Literature';
                break;
            case 'Instructional':
                $tags[] = 'Game';
                $tags[] = 'VG';
                $tags[] = 'Supplemental';
                break;
            case 'Promotional':
                if (stripos($obj_title, 'Donkey Konga DK Bongos') !== false) {
                    $tags[] = 'Game';
                    $tags[] = 'VG';
                    $tags[] = 'Hardware';
                    $tags[] = 'Accessory';
                } else {
                    $tags[] = 'Game';
                    $tags[] = 'VG';
                    $tags[] = 'Supplemental';
                }
                break;
            case 'Console':
                $tags[] = 'Game';
                $tags[] = 'VG';
                $tags[] = 'Hardware';
                $tags[] = 'Platform';
                break;
            case 'Controller':
                $tags[] = 'Game';
                $tags[] = 'VG';
                $tags[] = 'Hardware';
                $tags[] = 'Accessory';
                break;
            case 'Accessory':
                if (!in_array('Tool', $parts, true)) {
                    $tags[] = 'Game';
                    $tags[] = 'VG';
                    $tags[] = 'Hardware';
                }
                $tags[] = 'Accessory';
                break;
            case 'Lab Equipment (CPU)':
                $tags[] = 'Tool';
                $tags[] = 'Hardware';
                break;
            default:
                $tags[] = $p;
                break;
        }
    }
    $tags = array_values(array_unique($tags));
    if (empty($tags) && $part_code) {
        switch ($part_code) {
            case 'A':
                $tags = ['Game', 'VG', 'Release'];
                break;
            case 'B':
            case 'C':
                $tags = ['Game', 'VG', 'Supplemental'];
                break;
            case 'D':
            case 'E':
                $tags = ['Game', 'VG', 'Hardware', 'Accessory'];
                break;
            case 'F':
                $tags = ['Game', 'VG', 'Ephemera'];
                break;
        }
    }
    return $tags;
}

// Helper to determine accurate ca_objects.type_id
function determineObjectTypeIdno($tags, $part_code, $is_child_part, $is_empty_box, $obj_title) {
    if ($is_empty_box) {
        return 'part_b_box';
    }
    if ($is_child_part && $part_code) {
        $part_type_map = [
            'A' => 'part_a_content',
            'B' => 'part_b_box',
            'C' => 'part_c_manual',
            'D' => 'part_d_ephemera',
            'E' => 'part_e_peripheral',
            'F' => 'part_f_bonus',
        ];
        if (isset($part_type_map[$part_code])) {
            return $part_type_map[$part_code];
        }
    }
    if (in_array('Tool', $tags, true)) {
        return 'lab_equipment';
    }
    if (in_array('BG', $tags, true) || in_array('TTRPG', $tags, true)) {
        return 'tabletop_game';
    }
    if (in_array('Literature', $tags, true) && !in_array('Release', $tags, true)) {
        return 'publication_text';
    }
    if (in_array('Platform', $tags, true) || in_array('Dedicated Mini', $tags, true)) {
        return 'hardware_console';
    }
    if (in_array('Accessory', $tags, true) || in_array('Parts', $tags, true)) {
        return 'hardware_peripheral';
    }
    if (
        in_array('Merchandise', $tags, true) ||
        in_array('Ephemera', $tags, true) ||
        in_array('Toy', $tags, true) ||
        in_array('Film', $tags, true) ||
        in_array('Music', $tags, true) ||
        (in_array('Supplemental', $tags, true) && !in_array('Release', $tags, true))
    ) {
        return 'promotional_merch';
    }
    return 'game_release';
}

// Helper to insert a List attribute directly & cleanly
function addListAttribute($table_num, $row_id, $element_id, $item_id, $idno_sortable) {
    global $db;
    if (!$item_id) return;
    $db->query(
        "INSERT INTO ca_attributes (element_id, locale_id, table_num, row_id, value_source) VALUES (?, NULL, ?, ?, 'internal')",
        [$element_id, $table_num, $row_id]
    );
    $attr_id = (int)$db->getLastInsertID();
    $db->query(
        "INSERT INTO ca_attribute_values (attribute_id, element_id, item_id, value_longtext1, value_sortable, source_info) VALUES (?, ?, ?, ?, ?, '')",
        [$attr_id, $element_id, $item_id, (string)$item_id, mb_strtolower(substr((string)$idno_sortable, 0, 100))]
    );
}

// Helper to insert a Text attribute directly & cleanly
function addTextAttribute($table_num, $row_id, $element_id, $text_val) {
    global $db;
    $text_val = trim((string)$text_val);
    if ($text_val === '') return;
    $db->query(
        "INSERT INTO ca_attributes (element_id, locale_id, table_num, row_id, value_source) VALUES (?, 1, ?, ?, 'internal')",
        [$element_id, $table_num, $row_id]
    );
    $attr_id = (int)$db->getLastInsertID();
    $db->query(
        "INSERT INTO ca_attribute_values (attribute_id, element_id, value_longtext1, value_sortable, source_info) VALUES (?, ?, ?, ?, '')",
        [$attr_id, $element_id, $text_val, mb_strtolower(substr($text_val, 0, 100))]
    );
}

echo "=== STEP 4: Restoring 22 Multi-Part Items & Separating Collided Component Rows ===\n";

// Group CSV rows by object_idno
$csv_by_idno = [];
foreach ($obj_rows as $r) {
    $csv_by_idno[$r['object_idno']][] = $r;
}

// Map existing ca_objects by idno
$existing_objs = [];
$qr = $db->query("SELECT object_id, idno, parent_id, type_id FROM ca_objects WHERE deleted = 0");
while ($qr->nextRow()) {
    $existing_objs[$qr->get('idno')] = [
        'object_id' => (int)$qr->get('object_id'),
        'idno'      => $qr->get('idno'),
        'parent_id' => $qr->get('parent_id') ? (int)$qr->get('parent_id') : null,
        'type_id'   => (int)$qr->get('type_id'),
    ];
}

// Identify the 22 collided multi-part items and restore their parent title + child component rows
$restored_parts_count = 0;
foreach ($csv_by_idno as $idno => $rows_group) {
    if (count($rows_group) <= 1) continue;

    // Check if this is one of the 6 groups that just has a synthetic parent row + real parent row
    $non_synth = [];
    foreach ($rows_group as $rg) {
        if ($rg['notes'] !== 'Parent item grouping record for physical component parts (A-F).') {
            $non_synth[] = $rg;
        }
    }
    if (count($non_synth) <= 1) {
        continue; // Already has its child parts as separate rows (e.g. 2024.1.1, 2024.1.11, 2024.1.12)
    }

    if (!isset($existing_objs[$idno])) continue;
    $parent_obj_id = $existing_objs[$idno]['object_id'];

    // Determine clean parent title from bracketed titles like "[Game Name] Disc 1"
    $parent_title = $non_synth[0]['title'];
    foreach ($non_synth as $ns) {
        if (preg_match('/^\[?(.*?)\]\s*(.+)$/', $ns['title'], $m)) {
            $parent_title = trim($m[1]);
            break;
        } elseif (strpos($ns['title'], '[') === false) {
            $parent_title = trim($ns['title']);
            break;
        }
    }

    // Update parent object's preferred label to the clean parent title
    $sort_title = trim(preg_replace('/^[\[\]"\\\']+|[\[\]"\\\']+$/', '', $parent_title));
    $db->query(
        "UPDATE ca_object_labels SET name = ?, name_sort = ? WHERE object_id = ? AND is_preferred = 1",
        [$parent_title, $sort_title, $parent_obj_id]
    );

    // Now create/ensure each component part row under $parent_obj_id
    $part_counts = ['A' => 0, 'B' => 0, 'C' => 0, 'D' => 0, 'E' => 0, 'F' => 0];
    foreach ($non_synth as $ns) {
        $t = $ns['title'];
        // Skip if this row IS the unbracketed parent summary row (e.g. Final Fantasy VII row 623)
        if ($t === $parent_title && count($non_synth) > 1) {
            continue;
        }
        // Determine Part Code (A-F) from the part description
        $pcode = 'A';
        if (preg_match('/(Box|Steelbook|Case|Sleeve)/i', $t)) {
            $pcode = 'B';
        } elseif (preg_match('/(Manual|Guide|Promotional|Booklet|Insert)/i', $t)) {
            $pcode = 'C';
        } elseif (preg_match('/(Controller|Paddle|Stand|Dock)/i', $t)) {
            $pcode = 'D';
        } elseif (preg_match('/(Power Cable|AC Adapter|AV Cable|Cord)/i', $t)) {
            $pcode = 'E';
        } elseif (preg_match('/(Map|Soundtrack CD|Trailer Disc|Figure)/i', $t)) {
            $pcode = 'F';
        }
        $part_counts[$pcode]++;
        $pseq = (string)$part_counts[$pcode];
        $child_idno = $idno . $pcode . $pseq;

        // Fix missing opening bracket on "Black & White 2] Game Disc X"
        if (strpos($t, '[') === false && strpos($t, ']') !== false) {
            $t = '[' . $t;
        }

        if (!isset($existing_objs[$child_idno])) {
            $child_type_idno = determineObjectTypeIdno([], $pcode, true, false, $t);
            $child_type_id = $obj_type_ids[$child_type_idno] ?? 32;

            $t_child = new ca_objects();
            $t_child->setMode(ACCESS_WRITE);
            $t_child->set('type_id', $child_type_id);
            $t_child->set('idno', $child_idno);
            $t_child->set('parent_id', $parent_obj_id);
            $t_child->set('access', 1);
            $t_child->set('status', 4);
            $t_child->insert();
            if (!$t_child->numErrors()) {
                $t_child->addLabel(['name' => $t], $locale_id, null, true);
                $child_id = (int)$t_child->getPrimaryKey();
                $existing_objs[$child_idno] = [
                    'object_id' => $child_id,
                    'idno'      => $child_idno,
                    'parent_id' => $parent_obj_id,
                    'type_id'   => $child_type_id,
                ];
                // Add synthetic CSV entry so Step 5 populates its attributes
                $child_csv = $ns;
                $child_csv['object_idno'] = $child_idno;
                $child_csv['parent_idno'] = $idno;
                $child_csv['part_code'] = $pcode;
                $child_csv['part_sequence'] = $pseq;
                $child_csv['title'] = $t;
                $csv_by_idno[$child_idno] = [$child_csv];
                $restored_parts_count++;
            }
        }
    }
}
echo "  Restored {$restored_parts_count} previously collided component part records.\n";

echo "=== STEP 5: Migrating All Object Attributes & Fixing Object Categories ===\n";

// First, capture existing platform values on ca_objects and ca_occurrences before clearing converted elements
$existing_obj_platforms = [];
$qr = $db->query("
    SELECT a.row_id, av.value_longtext1
    FROM ca_attributes a
    JOIN ca_attribute_values av ON a.attribute_id = av.attribute_id
    WHERE a.table_num = 57 AND a.element_id = ?
", [$el_plat_id]);
while ($qr->nextRow()) {
    $existing_obj_platforms[(int)$qr->get('row_id')][] = $qr->get('value_longtext1');
}

$existing_occ_platforms = [];
$qr = $db->query("
    SELECT a.row_id, av.value_longtext1
    FROM ca_attributes a
    JOIN ca_attribute_values av ON a.attribute_id = av.attribute_id
    WHERE a.table_num = 67 AND a.element_id = ?
", [$el_plat_id]);
while ($qr->nextRow()) {
    $existing_occ_platforms[(int)$qr->get('row_id')][] = $qr->get('value_longtext1');
}

// Clear old attributes for the converted List elements so we write clean List item_id attributes
$converted_el_ids = [$el_class_id, $el_tagged_id, $el_tagstat_id, $el_part_id, $el_plat_id, $el_region_id, $el_lang_id, $el_iuf_id, $el_rominst_id];
$el_in = implode(',', array_map('intval', $converted_el_ids));
$db->query("DELETE FROM ca_attribute_values WHERE element_id IN ({$el_in})");
$db->query("DELETE FROM ca_attributes WHERE element_id IN ({$el_in})");

// Also check which top-level objects are in ROMIndex (ca_objects_x_occurrences)
$objects_with_ip = [];
$qr = $db->query("SELECT DISTINCT object_id FROM ca_objects_x_occurrences");
while ($qr->nextRow()) {
    $objects_with_ip[(int)$qr->get('object_id')] = true;
}

// Map lot_idno -> lot_id
$lot_id_by_idno = [];
$qr = $db->query("SELECT lot_id, idno_stub FROM ca_object_lots WHERE deleted = 0");
while ($qr->nextRow()) {
    $lot_id_by_idno[trim($qr->get('idno_stub'))] = (int)$qr->get('lot_id');
}

// Process all ca_objects
$type_updates = 0;
$lot_links = 0;

foreach ($existing_objs as $idno => $obj_info) {
    $obj_id = $obj_info['object_id'];
    $parent_id = $obj_info['parent_id'];
    $is_child = ($parent_id !== null && $parent_id > 0);

    // Merge CSV row data for this idno
    $csv_r = [
        'title' => '',
        'lot_idno' => '',
        'part_code' => '',
        'part_sequence' => '',
        'location_idno' => '',
        'tagged_flag' => '',
        'marla_classification' => '',
        'platform' => '',
        'language' => '',
        'region_code' => '',
        'condition_grade' => 'untested',
    ];
    if (isset($csv_by_idno[$idno])) {
        foreach ($csv_by_idno[$idno] as $cand) {
            foreach ($csv_r as $k => $v) {
                if (!empty($cand[$k])) {
                    $csv_r[$k] = $cand[$k];
                }
            }
        }
    }

    // Check if this is a standalone empty game box (e.g., [ATV Offroad Fury 3] Game Box)
    $title = $csv_r['title'];
    $is_empty_box = (
        !$is_child &&
        !isset($objects_with_ip[$obj_id]) &&
        preg_match('/^\[.*\]\s*Game Box(, Steelbook)?$/i', $title)
    );
    if ($is_empty_box && empty($csv_r['part_code'])) {
        $csv_r['part_code'] = 'B';
        $csv_r['part_sequence'] = '1';
    }

    // If child part has empty platform, inherit from parent CSV row
    $plat_raw = $csv_r['platform'];
    if (!$plat_raw && !empty($existing_obj_platforms[$obj_id])) {
        $plat_raw = implode('; ', $existing_obj_platforms[$obj_id]);
    }
    if (!$plat_raw && $is_child && !empty($csv_by_idno[$idno][0]['parent_idno'])) {
        $p_idno = $csv_by_idno[$idno][0]['parent_idno'];
        if (!empty($csv_by_idno[$p_idno])) {
            foreach ($csv_by_idno[$p_idno] as $p_cand) {
                if (!empty($p_cand['platform'])) {
                    $plat_raw = $p_cand['platform'];
                    break;
                }
            }
        }
    }

    // 1. Classification Checkboxes
    $tags = normalizeClassifications($csv_r['marla_classification'], $title, $csv_r['part_code'], $is_empty_box);
    foreach ($tags as $tag) {
        if (isset($class_item_ids[$tag])) {
            addListAttribute(57, $obj_id, $el_class_id, $class_item_ids[$tag], $tag);
        }
    }

    // 2. Determine and update ca_objects.type_id
    $new_type_idno = determineObjectTypeIdno($tags, $csv_r['part_code'], $is_child, $is_empty_box, $title);
    if (isset($obj_type_ids[$new_type_idno])) {
        $new_type_id = $obj_type_ids[$new_type_idno];
        if ($new_type_id !== $obj_info['type_id']) {
            $db->query("UPDATE ca_objects SET type_id = ? WHERE object_id = ?", [$new_type_id, $obj_id]);
            $type_updates++;
        }
    }

    // 3. Link Accession Lot (ca_objects.lot_id)
    $lot_idno = $csv_r['lot_idno'];
    if (!$lot_idno && preg_match('/^(\d+\.\d+)\./', $idno, $lm)) {
        $lot_idno = $lm[1];
    }
    if ($lot_idno && isset($lot_id_by_idno[$lot_idno])) {
        $db->query("UPDATE ca_objects SET lot_id = ? WHERE object_id = ?", [$lot_id_by_idno[$lot_idno], $obj_id]);
        $lot_links++;
    }

    // 4. Physically Tagged Checkbox & Tag Status Dropdown
    $raw_tag = $csv_r['tagged_flag'];
    if ($raw_tag === '1' || strcasecmp($raw_tag, 'Y') === 0) {
        addListAttribute(57, $obj_id, $el_tagged_id, $yn_ids['yes'], '1_yes');
        addListAttribute(57, $obj_id, $el_tagstat_id, $tag_status_ids['tagged'], 'tagged');
    } elseif (strcasecmp($raw_tag, 'Old') === 0) {
        addListAttribute(57, $obj_id, $el_tagged_id, $yn_ids['yes'], '1_yes');
        addListAttribute(57, $obj_id, $el_tagstat_id, $tag_status_ids['old_tag'], 'old_tag');
    } elseif (strcasecmp($raw_tag, 'Slip') === 0) {
        addListAttribute(57, $obj_id, $el_tagged_id, $yn_ids['no'], '2_no');
        addListAttribute(57, $obj_id, $el_tagstat_id, $tag_status_ids['paper_slip'], 'paper_slip');
    } elseif (strcasecmp($raw_tag, 'Pink') === 0 || strcasecmp($raw_tag, 'Loose') === 0) {
        addListAttribute(57, $obj_id, $el_tagged_id, $yn_ids['no'], '2_no');
        addListAttribute(57, $obj_id, $el_tagstat_id, $tag_status_ids['other_tag'], 'other_tag');
    } else {
        addListAttribute(57, $obj_id, $el_tagged_id, $yn_ids['no'], '2_no');
        addListAttribute(57, $obj_id, $el_tagstat_id, $tag_status_ids['untagged'], 'untagged');
    }

    // 5. Part Code (Prt X) & Part Sequence (Prt #)
    $pcode = strtoupper(trim($csv_r['part_code']));
    if ($pcode && isset($part_item_ids[$pcode])) {
        addListAttribute(57, $obj_id, $el_part_id, $part_item_ids[$pcode], $pcode);
    }
    if (!empty($csv_r['part_sequence'])) {
        // Ensure part_sequence is present if newly created child part
        $qr_ps = $db->query("SELECT attribute_id FROM ca_attributes WHERE table_num = 57 AND row_id = ? AND element_id = 30", [$obj_id]);
        if (!$qr_ps->nextRow()) {
            addTextAttribute(57, $obj_id, 30, $csv_r['part_sequence']);
        }
    }

    // 6. Platform / System
    $norm_plats = normalizePlatforms($plat_raw, $title);
    foreach ($norm_plats as $np) {
        if (isset($plat_item_ids[$np])) {
            addListAttribute(57, $obj_id, $el_plat_id, $plat_item_ids[$np], $np);
        }
    }

    // 7. Language
    $raw_lang = $csv_r['language'];
    if ($raw_lang) {
        foreach (explode(',', $raw_lang) as $lp) {
            $lp = trim($lp);
            if (isset($lang_item_ids[$lp])) {
                addListAttribute(57, $obj_id, $el_lang_id, $lang_item_ids[$lp], $lp);
            }
        }
    }

    // 8. Region (infer from NTSC-U / Japanese if not explicitly set)
    $reg = $csv_r['region_code'];
    if (!$reg && $raw_lang === 'Japanese') {
        $reg = 'NTSC-J';
    } elseif (!$reg && ($raw_lang === 'English' || stripos($title, 'US Release') !== false || stripos($title, 'North American') !== false)) {
        $reg = 'NTSC-U';
    }
    if ($reg && isset($region_item_ids[$reg])) {
        addListAttribute(57, $obj_id, $el_region_id, $region_item_ids[$reg], $reg);
    }
}

echo "  Updated object types on {$type_updates} objects; linked {$lot_links} objects to Accession Lots.\n";

// Migrate ca_object_lots.iu_foundation_sent to Checkbox
foreach ($lot_rows as $lr) {
    $lidno = $lr['lot_idno'];
    if (!isset($lot_id_by_idno[$lidno])) continue;
    $lid = $lot_id_by_idno[$lidno];
    $iuf = strtoupper(trim($lr['iu_foundation_sent']));
    if ($iuf === 'Y' || $iuf === '1' || $iuf === 'YES') {
        addListAttribute(51, $lid, $el_iuf_id, $yn_ids['yes'], '1_yes');
    } else {
        addListAttribute(51, $lid, $el_iuf_id, $yn_ids['no'], '2_no');
    }
}

// Migrate ca_occurrences (ROMIndex) platform, region_code, rom_installed_flag
$occ_id_by_idno = [];
$qr = $db->query("SELECT occurrence_id, idno FROM ca_occurrences WHERE deleted = 0");
while ($qr->nextRow()) {
    $occ_id_by_idno[trim($qr->get('idno'))] = (int)$qr->get('occurrence_id');
}
foreach ($ip_rows as $ipr) {
    $oidno = $ipr['ip_idno'];
    if (!isset($occ_id_by_idno[$oidno])) continue;
    $oid = $occ_id_by_idno[$oidno];

    $plat_raw = $ipr['platform'];
    if (!$plat_raw && !empty($existing_occ_platforms[$oid])) {
        $plat_raw = implode('; ', $existing_occ_platforms[$oid]);
    }
    foreach (normalizePlatforms($plat_raw, $ipr['title']) as $np) {
        if (isset($plat_item_ids[$np])) {
            addListAttribute(67, $oid, $el_plat_id, $plat_item_ids[$np], $np);
        }
    }
    if (!empty($ipr['region']) && isset($region_item_ids[$ipr['region']])) {
        addListAttribute(67, $oid, $el_region_id, $region_item_ids[$ipr['region']], $ipr['region']);
    }
    $inst = trim($ipr['rom_installed_flag']);
    if ($inst === '1' || strcasecmp($inst, 'Y') === 0) {
        addListAttribute(67, $oid, $el_rominst_id, $yn_ids['yes'], '1_yes');
    } else {
        addListAttribute(67, $oid, $el_rominst_id, $yn_ids['no'], '2_no');
    }
}

echo "=== STEP 6: Building Complete Storage Location Hierarchy & Linking Objects ===\n";

// Lookup storage_location_types
$sl_type_ids = [];
$qr = $db->query("SELECT item_id, idno FROM ca_list_items WHERE list_id = 36 AND deleted = 0");
while ($qr->nextRow()) {
    $sl_type_ids[$qr->get('idno')] = (int)$qr->get('item_id');
}
$type_room  = $sl_type_ids['facility_room'] ?? 141;
$type_box   = $sl_type_ids['archival_box'] ?? 142;
$type_shelf = $sl_type_ids['shelf_cabinet'] ?? 143;

function ensureStorageLocation($idno, $name, $parent_id, $type_id) {
    global $db, $locale_id;
    $qr = $db->query("SELECT location_id FROM ca_storage_locations WHERE idno = ? AND deleted = 0", [$idno]);
    if ($qr->nextRow()) {
        $loc_id = (int)$qr->get('location_id');
        $db->query("UPDATE ca_storage_locations SET parent_id = ?, type_id = ?, access = 1, status = 4 WHERE location_id = ?", [$parent_id, $type_id, $loc_id]);
        $db->query("UPDATE ca_storage_location_labels SET name = ?, name_sort = ? WHERE location_id = ? AND locale_id = ?", [$name, $name, $loc_id, $locale_id]);
        return $loc_id;
    }
    $t_loc = new ca_storage_locations();
    $t_loc->setMode(ACCESS_WRITE);
    $t_loc->set('idno', $idno);
    $t_loc->set('parent_id', $parent_id);
    $t_loc->set('type_id', $type_id);
    $t_loc->set('access', 1);
    $t_loc->set('status', 4);
    $t_loc->insert();
    if ($t_loc->numErrors()) {
        echo "  WARN creating storage location {$idno}: " . join('; ', $t_loc->getErrors()) . "\n";
        return null;
    }
    $t_loc->addLabel(['name' => $name], $locale_id, null, true);
    return (int)$t_loc->getPrimaryKey();
}

$loc_ids = [];
$loc_ids['MRL'] = ensureStorageLocation('MRL', 'MARLA Playable Arcade (IT 420)', 1, $type_room);
$loc_ids['BKR'] = ensureStorageLocation('BKR', 'Backrooms Archive & Intake (IT 420L)', 1, $type_room);
$loc_ids['ETL'] = ensureStorageLocation('ETL', 'Emerging Tech Lab (ETL)', 1, $type_room);

// All shelves in MRL and BKR
$mrl_shelves = [
    'MRL-1C' => 'MARLA Unit 1, Shelf C (MRL-1C)',
    'MRL-3B' => 'MARLA Unit 3, Shelf B (MRL-3B)',
    'MRL-4A' => 'MARLA Unit 4, Shelf A (MRL-4A)',
    'MRL-4B' => 'MARLA Unit 4, Shelf B (MRL-4B)',
    'MRL-4C' => 'MARLA Unit 4, Shelf C (MRL-4C)',
    'MRL-5A' => 'MARLA Unit 5, Shelf A (MRL-5A)',
    'MRL-5B' => 'MARLA Unit 5, Shelf B (MRL-5B)',
    'MRL-5D' => 'MARLA Unit 5, Shelf D (MRL-5D)',
    'MRL-6A' => 'MARLA Unit 6, Shelf A (MRL-6A)',
    'MRL-7'  => 'MARLA Unit 7 (MRL-7)',
    'MRL-7B' => 'MARLA Unit 7, Shelf B (MRL-7B)',
];
foreach ($mrl_shelves as $sidno => $sname) {
    $loc_ids[$sidno] = ensureStorageLocation($sidno, $sname, $loc_ids['MRL'], $type_shelf);
}

$bkr_shelves = [
    'BKR-1E' => 'Backrooms Unit 1, Shelf E (BKR-1E)',
    'BKR-4B' => 'Backrooms Unit 4, Shelf B (BKR-4B)',
    'BKR-5A' => 'Backrooms Unit 5, Shelf A (BKR-5A)',
    'BKR-5B' => 'Backrooms Unit 5, Shelf B (BKR-5B)',
];
foreach ($bkr_shelves as $sidno => $sname) {
    $loc_ids[$sidno] = ensureStorageLocation($sidno, $sname, $loc_ids['BKR'], $type_shelf);
}

// Movable boxes (BOX-1..7) placed in their current room/shelf from BoxLocations
$boxes = [
    'BOX-1' => ['Movable Tote BOX-1 (in BKR)',    $loc_ids['BKR']],
    'BOX-2' => ['Movable Tote BOX-2 (in BKR)',    $loc_ids['BKR']],
    'BOX-3' => ['Movable Tote BOX-3 (in BKR)',    $loc_ids['BKR']],
    'BOX-4' => ['Movable Tote BOX-4 (on BKR-4B)', $loc_ids['BKR-4B']],
    'BOX-5' => ['Movable Tote BOX-5 (on BKR-1E)', $loc_ids['BKR-1E']],
    'BOX-6' => ['Movable Tote BOX-6 (on BKR-1E)', $loc_ids['BKR-1E']],
    'BOX-7' => ['Movable Tote BOX-7 (in ETL)',    $loc_ids['ETL']],
];
foreach ($boxes as $bidno => $binfo) {
    $loc_ids[$bidno] = ensureStorageLocation($bidno, $binfo[0], $binfo[1], $type_box);
}

// Lookup stored_at relationship type_id in ca_objects_x_storage_locations
$qr = $db->query("SELECT type_id FROM ca_relationship_types WHERE table_num = ? AND type_code = 'stored_at'", [Datamodel::getTableNum('ca_objects_x_storage_locations')]);
$rel_stored_at = $qr->nextRow() ? (int)$qr->get('type_id') : null;
if (!$rel_stored_at) {
    $qr = $db->query("SELECT type_id FROM ca_relationship_types WHERE table_num = ? AND parent_id IS NOT NULL LIMIT 1", [Datamodel::getTableNum('ca_objects_x_storage_locations')]);
    if ($qr->nextRow()) $rel_stored_at = (int)$qr->get('type_id');
}

$db->query("DELETE FROM ca_objects_x_storage_locations");
$loc_links_count = 0;
foreach ($existing_objs as $idno => $obj_info) {
    $obj_id = $obj_info['object_id'];
    $loc_code = '';
    if (isset($csv_by_idno[$idno])) {
        foreach ($csv_by_idno[$idno] as $cand) {
            if (!empty($cand['location_idno'])) {
                $loc_code = trim($cand['location_idno']);
                break;
            }
        }
    }
    // Inherit parent location if child part has no explicit location
    if (!$loc_code && $obj_info['parent_id'] && isset($csv_by_idno[$idno][0]['parent_idno'])) {
        $p_idno = $csv_by_idno[$idno][0]['parent_idno'];
        if (isset($csv_by_idno[$p_idno])) {
            foreach ($csv_by_idno[$p_idno] as $pcand) {
                if (!empty($pcand['location_idno'])) {
                    $loc_code = trim($pcand['location_idno']);
                    break;
                }
            }
        }
    }
    if ($loc_code && isset($loc_ids[$loc_code]) && $rel_stored_at) {
        $db->query(
            "INSERT INTO ca_objects_x_storage_locations (object_id, type_id, location_id, `rank`, source_info) VALUES (?, ?, ?, 1, '')",
            [$obj_id, $rel_stored_at, $loc_ids[$loc_code]]
        );
        $loc_links_count++;
    }
}
echo "  Linked {$loc_links_count} objects to Storage Locations in ca_objects_x_storage_locations.\n";

echo "=== STEP 7: Creating & Linking Donor Entities (Accessions.xlsx) ===\n";

$ent_type_ids = [];
$qr = $db->query("SELECT item_id, idno FROM ca_list_items WHERE list_id = 24 AND deleted = 0");
while ($qr->nextRow()) {
    $ent_type_ids[$qr->get('idno')] = (int)$qr->get('item_id');
}
// Entity types are "individual" and "organization" (they were donor_individual / donor_organization before 2026-11-05).
$type_donor_ind = $ent_type_ids['individual'] ?? $ent_type_ids['donor_individual'] ?? 135;
$type_donor_org = $ent_type_ids['organization'] ?? $ent_type_ids['donor_organization'] ?? 136;

// Relationship types for ca_object_lots_x_entities (table 55)
$lot_ent_rel_ids = [];
$qr = $db->query("SELECT type_id, type_code FROM ca_relationship_types WHERE table_num = ?", [Datamodel::getTableNum('ca_object_lots_x_entities')]);
while ($qr->nextRow()) {
    $lot_ent_rel_ids[$qr->get('type_code')] = (int)$qr->get('type_id');
}
$rel_donor        = $lot_ent_rel_ids['donor'] ?? null;
$rel_on_behalf_of = $lot_ent_rel_ids['on_behalf_of'] ?? $rel_donor;

$donor_cache = [];
function ensureDonorEntity($name, $email, $phone1, $phone2, $is_org = false) {
    global $db, $locale_id, $donor_cache, $type_donor_ind, $type_donor_org;
    $name = trim($name);
    if (!$name || strcasecmp($name, 'Unknown') === 0 || strcasecmp($name, 'N/A') === 0) return null;
    $key = mb_strtolower($name);
    if (isset($donor_cache[$key])) {
        return $donor_cache[$key];
    }
    $idno = 'donor_' . preg_replace('/[^a-z0-9]+/', '_', $key);
    $qr = $db->query("SELECT entity_id FROM ca_entities WHERE idno = ? AND deleted = 0", [$idno]);
    if ($qr->nextRow()) {
        $ent_id = (int)$qr->get('entity_id');
        $donor_cache[$key] = $ent_id;
        return $ent_id;
    }
    $t_ent = new ca_entities();
    $t_ent->setMode(ACCESS_WRITE);
    $t_ent->set('type_id', $is_org ? $type_donor_org : $type_donor_ind);
    $t_ent->set('idno', $idno);
    $t_ent->set('access', 0); // Restricted internal access for Donor records
    $t_ent->set('status', 4);
    $t_ent->insert();
    if ($t_ent->numErrors()) {
        return null;
    }
    $parts = explode(' ', $name);
    $surname = array_pop($parts);
    $forename = implode(' ', $parts);
    $t_ent->addLabel(
        ['displayname' => $name, 'forename' => $forename, 'surname' => $surname],
        $locale_id, null, true
    );
    $ent_id = (int)$t_ent->getPrimaryKey();
    if ($email)  addTextAttribute(20, $ent_id, 22, $email);
    if ($phone1) addTextAttribute(20, $ent_id, 23, $phone1);
    if ($phone2) addTextAttribute(20, $ent_id, 24, $phone2);
    $donor_cache[$key] = $ent_id;
    return $ent_id;
}

$db->query("DELETE FROM ca_object_lots_x_entities");
$donor_links = 0;
foreach ($lot_rows as $lr) {
    $lidno = $lr['lot_idno'];
    if (!isset($lot_id_by_idno[$lidno])) continue;
    $lid = $lot_id_by_idno[$lidno];

    $d1 = ensureDonorEntity($lr['donor_1_name'], $lr['donor_1_email'], $lr['donor_1_phone'], $lr['donor_2_phone'], false);
    if ($d1 && $rel_donor) {
        $db->query("INSERT INTO ca_object_lots_x_entities (lot_id, type_id, entity_id, `rank`, source_info) VALUES (?, ?, ?, 1, '')", [$lid, $rel_donor, $d1]);
        $donor_links++;
    }
    if (!empty($lr['donor_2_name'])) {
        foreach (explode(',', $lr['donor_2_name']) as $d2_name) {
            $d2 = ensureDonorEntity($d2_name, '', '', '', false);
            if ($d2 && $rel_donor) {
                $db->query("INSERT INTO ca_object_lots_x_entities (lot_id, type_id, entity_id, `rank`, source_info) VALUES (?, ?, ?, 2, '')", [$lid, $rel_donor, $d2]);
                $donor_links++;
            }
        }
    }
    if (!empty($lr['on_behalf_of'])) {
        $is_org = (stripos($lr['on_behalf_of'], 'Games') !== false || stripos($lr['on_behalf_of'], 'Club') !== false);
        $obo = ensureDonorEntity($lr['on_behalf_of'], '', '', '', $is_org);
        if ($obo && $rel_on_behalf_of) {
            $db->query("INSERT INTO ca_object_lots_x_entities (lot_id, type_id, entity_id, `rank`, source_info) VALUES (?, ?, ?, 3, '')", [$lid, $rel_on_behalf_of, $obo]);
            $donor_links++;
        }
    }
}
echo "  Created " . count($donor_cache) . " Donor entities and linked {$donor_links} lot-donor relationships.\n";

echo "=== STEP 8: Cleaning name_sort on ca_object_labels & Rebuilding Hierarchies ===\n";

$qr = $db->query("SELECT label_id, name FROM ca_object_labels");
while ($qr->nextRow()) {
    $lid = (int)$qr->get('label_id');
    $name = $qr->get('name');
    $clean_sort = trim(preg_replace('/^[\[\]"\\\']+/', '', $name));
    $clean_sort = str_replace(['[', ']'], '', $clean_sort);
    $db->query("UPDATE ca_object_labels SET name_sort = ? WHERE label_id = ?", [$clean_sort, $lid]);
}

echo "  Rebuilding hierarchical indices...\n";
$t_obj = new ca_objects();
$t_obj->rebuildAllHierarchicalIndexes();
$t_sl = new ca_storage_locations();
$t_sl->rebuildAllHierarchicalIndexes();
$t_li = new ca_list_items();
$t_li->rebuildAllHierarchicalIndexes();

echo "  Flushing caches...\n";
CompositeCache::flush();
echo "=== Schema & Data Upgrade Complete! ===\n";
