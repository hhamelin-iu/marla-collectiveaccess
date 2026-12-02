<?php
/**
 * fix_list_elements_and_tag_status.php
 *
 * 1. Sets list_id and proper ListAttribute settings on all converted elements in ca_metadata_elements using caSerializeForDatabase.
 * 2. Removes generic 'tagged' and 'untagged' values from tag_status, leaving tag_status unset for normal items.
 * 3. Removes 'tagged' and 'untagged' list items from marla_tag_status (list 47).
 * 4. Ensures tagged_flag is configured as yes_no_checkboxes on marla_yes_no (list 46) with maxRepeats=1.
 * 5. Ensures marla_classification is configured as checklist on marla_classifications (list 48) with maxColumns=3.
 * 6. Updates Providence type restrictions using caSerializeForDatabase.
 * 7. Flushes caches and verifies object rendering.
 */

if (file_exists(__DIR__ . '/../../setup.php')) {
    require_once(__DIR__ . '/../../setup.php');
} elseif (file_exists('/var/www/html/setup.php')) {
    require_once('/var/www/html/setup.php');
} else {
    require_once(__DIR__ . '/../setup.php');
}

$db = new Db();
$locale_id = 1; // en_US

echo "=== STEP 1: Updating ca_metadata_elements list_id and settings ===\n";

$elements_to_update = [
    'marla_classification' => [
        'list_id' => 48,
        'render' => 'checklist',
        'nullOptionText' => 'Not set',
        'maxColumns' => 3,
        'useDefaultWhenNull' => 0,
        'allowDuplicateValues' => 1
    ],
    'tagged_flag' => [
        'list_id' => 46,
        'render' => 'yes_no_checkboxes',
        'nullOptionText' => '',
        'maxColumns' => 1,
        'useDefaultWhenNull' => 1,
        'allowDuplicateValues' => 0
    ],
    'tag_status' => [
        'list_id' => 47,
        'render' => 'select',
        'nullOptionText' => 'Not set / None',
        'maxColumns' => 1,
        'useDefaultWhenNull' => 0,
        'allowDuplicateValues' => 0
    ],
    'part_code' => [
        'list_id' => 49,
        'render' => 'select',
        'nullOptionText' => 'None (Main / Parent Item)',
        'maxColumns' => 1,
        'useDefaultWhenNull' => 0,
        'allowDuplicateValues' => 0
    ],
    'platform' => [
        'list_id' => 52,
        'render' => 'select',
        'nullOptionText' => 'Not set / None',
        'maxColumns' => 1,
        'useDefaultWhenNull' => 0,
        'allowDuplicateValues' => 0
    ],
    'region_code' => [
        'list_id' => 50,
        'render' => 'select',
        'nullOptionText' => 'Not set / None',
        'maxColumns' => 1,
        'useDefaultWhenNull' => 0,
        'allowDuplicateValues' => 0
    ],
    'language' => [
        'list_id' => 51,
        'render' => 'select',
        'nullOptionText' => 'Not set / None',
        'maxColumns' => 1,
        'useDefaultWhenNull' => 0,
        'allowDuplicateValues' => 0
    ],
    'iu_foundation_sent' => [
        'list_id' => 46,
        'render' => 'yes_no_checkboxes',
        'nullOptionText' => '',
        'maxColumns' => 1,
        'useDefaultWhenNull' => 1,
        'allowDuplicateValues' => 0
    ],
    'rom_installed_flag' => [
        'list_id' => 46,
        'render' => 'yes_no_checkboxes',
        'nullOptionText' => '',
        'maxColumns' => 1,
        'useDefaultWhenNull' => 1,
        'allowDuplicateValues' => 0
    ]
];

foreach ($elements_to_update as $code => $cfg) {
    $t_el = new ca_metadata_elements();
    if (!$t_el->load(['element_code' => $code])) {
        echo "Element $code not found, skipping\n";
        continue;
    }

    $el_id = (int)$t_el->getPrimaryKey();
    $list_id = $cfg['list_id'];

    $settings = [
        'listWidth' => 45,
        'listHeight' => '200px',
        'doesNotTakeLocale' => 1,
        'singleValuePerLocale' => 0,
        'requireValue' => 0,
        'allowDuplicateValues' => $cfg['allowDuplicateValues'],
        'raiseErrorOnDuplicateValue' => 0,
        'implicitNullOption' => 0,
        'nullOptionText' => $cfg['nullOptionText'],
        'useDefaultWhenNull' => $cfg['useDefaultWhenNull'],
        'canBeUsedInSort' => 1,
        'render' => $cfg['render'],
        'renderInSearchBuilder' => 1,
        'useSingular' => 0,
        'useTextEntryInSearchBuilderWhenListLongerThan' => 500,
        'auto_shrink' => 0,
        'maxColumns' => $cfg['maxColumns'],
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

    $ser = caSerializeForDatabase($settings);

    // Direct SQL update to ensure list_id and serialized settings are written cleanly
    $db->query("UPDATE ca_metadata_elements SET datatype = 3, list_id = ?, settings = ? WHERE element_id = ?", [$list_id, $ser, $el_id]);
    $t_el->flushCacheForElement();
    echo "Updated $code (id $el_id): list_id = $list_id, render = {$cfg['render']}\n";
}

echo "\n=== STEP 2: Removing generic tagged/untagged from tag_status ===\n";

// Find item_ids for 'tagged' and 'untagged' in list 47
$qr = $db->query("SELECT item_id, idno FROM ca_list_items WHERE list_id = 47 AND idno IN ('tagged', 'untagged')");
$generic_item_ids = [];
while ($qr->nextRow()) {
    $generic_item_ids[$qr->get('idno')] = (int)$qr->get('item_id');
}

if (!empty($generic_item_ids)) {
    $id_list = implode(',', array_values($generic_item_ids));
    echo "Found generic tag_status item_ids: " . print_r($generic_item_ids, true) . "\n";

    // Delete attributes from ca_attribute_values and ca_attributes for tag_status (element_id 65)
    $qr_attrs = $db->query("SELECT DISTINCT attribute_id FROM ca_attribute_values WHERE element_id = 65 AND item_id IN ($id_list)");
    $attr_ids = [];
    while ($qr_attrs->nextRow()) {
        $attr_ids[] = (int)$qr_attrs->get('attribute_id');
    }

    if (!empty($attr_ids)) {
        $attr_id_list = implode(',', $attr_ids);
        $db->query("DELETE FROM ca_attribute_values WHERE attribute_id IN ($attr_id_list)");
        $db->query("DELETE FROM ca_attributes WHERE attribute_id IN ($attr_id_list)");
        echo "Deleted " . count($attr_ids) . " generic tag_status attributes. These objects now have tag_status unset.\n";
    }

    // Delete list items from ca_list_items and ca_list_item_labels
    $db->query("DELETE FROM ca_list_item_labels WHERE item_id IN ($id_list)");
    $db->query("DELETE FROM ca_list_items WHERE item_id IN ($id_list)");
    echo "Removed 'tagged' and 'untagged' items from marla_tag_status list.\n";
} else {
    echo "No generic tagged/untagged items found in marla_tag_status list.\n";
}

// Check remaining tag_status values
$qr_rem = $db->query("SELECT li.idno, COUNT(cav.value_id) as cnt FROM ca_list_items li LEFT JOIN ca_attribute_values cav ON li.item_id = cav.item_id AND cav.element_id = 65 WHERE li.list_id = 47 AND li.parent_id IS NOT NULL GROUP BY li.item_id");
echo "Remaining tag_status distribution:\n";
while ($qr_rem->nextRow()) {
    echo " - " . $qr_rem->get('idno') . ": " . $qr_rem->get('cnt') . "\n";
}

echo "\n=== STEP 3: Updating type restrictions with caSerializeForDatabase ===\n";

// Checklist (marla_classification element 28): multiple selections allowed
$ser_multi = caSerializeForDatabase([
    'minAttributesPerRow' => 0,
    'maxAttributesPerRow' => 25,
    'minimumAttributeBundlesToDisplay' => 1
]);
$db->query("UPDATE ca_metadata_type_restrictions SET settings = ? WHERE element_id = 28", [$ser_multi]);

// Single required-display checkbox (tagged_flag 31, iu_foundation_sent 26, rom_installed_flag 56): exactly 1 row displayed
$ser_single_req = caSerializeForDatabase([
    'minAttributesPerRow' => 1,
    'maxAttributesPerRow' => 1,
    'minimumAttributeBundlesToDisplay' => 1
]);
$db->query("UPDATE ca_metadata_type_restrictions SET settings = ? WHERE element_id IN (31, 26, 56)", [$ser_single_req]);

// Single optional dropdown (tag_status 65, part_code 29, platform 27, region_code 39, language 37): at most 1 selection
$ser_single_opt = caSerializeForDatabase([
    'minAttributesPerRow' => 0,
    'maxAttributesPerRow' => 1,
    'minimumAttributeBundlesToDisplay' => 1
]);
$db->query("UPDATE ca_metadata_type_restrictions SET settings = ? WHERE element_id IN (65, 29, 39, 37) OR (element_id = 27 AND table_num = 57)", [$ser_single_opt]);

// Platform on Works (table 67): every platform the game was released on, so no limit (0).
// An artifact (table 57) stays at one platform: the copy the lab owns.
$ser_unlimited = caSerializeForDatabase([
    'minAttributesPerRow' => 0,
    'maxAttributesPerRow' => 0,
    'minimumAttributeBundlesToDisplay' => 1
]);
$db->query("UPDATE ca_metadata_type_restrictions SET settings = ? WHERE element_id = 27 AND table_num = 67", [$ser_unlimited]);

echo "Type restrictions updated successfully.\n";

echo "\n=== STEP 4: Flushing caches ===\n";
if (class_exists('CompositeCache')) {
    CompositeCache::flush();
}

echo "\n=== STEP 5: Verifying object 443 in PHP ===\n";
$t_test = new ca_objects(443);
echo "Title: " . $t_test->get('ca_objects.preferred_labels') . "\n";
echo "Classification: " . $t_test->get('ca_objects.marla_classification', ['convertCodesToDisplayText' => true, 'delimiter' => ', ']) . "\n";
echo "Tagged flag: " . $t_test->get('ca_objects.tagged_flag', ['convertCodesToDisplayText' => true]) . "\n";
echo "Tag status: " . ($t_test->get('ca_objects.tag_status', ['convertCodesToDisplayText' => true]) ?: '[UNSET]') . "\n";
echo "Platform: " . $t_test->get('ca_objects.platform', ['convertCodesToDisplayText' => true]) . "\n";

echo "\n=== COMPLETED SUCCESSFULLY ===\n";
