<?php
require_once('/var/www/html/setup.php');

$db = new Db();

echo "=== Cleaning up condition attributes ===\n";

// 1. Clean up Object 443 (2024.1.1)
$attrs_to_delete_443 = [6572, 6573, 32354, 32355];
foreach ($attrs_to_delete_443 as $aid) {
    $db->query("DELETE FROM ca_attribute_values WHERE attribute_id = ?", [$aid]);
    $db->query("DELETE FROM ca_attributes WHERE attribute_id = ?", [$aid]);
    echo "Deleted attribute {$aid} for object 443\n";
}

// 2. Clean up Object 457 (2024.1.11)
$attrs_to_delete_457 = [6692, 6693];
foreach ($attrs_to_delete_457 as $aid) {
    $db->query("DELETE FROM ca_attribute_values WHERE attribute_id = ?", [$aid]);
    $db->query("DELETE FROM ca_attributes WHERE attribute_id = ?", [$aid]);
    echo "Deleted attribute {$aid} for object 457\n";
}

// 3. Clean up Object 1302 (2025.14.1) placeholder note
$db->query("DELETE FROM ca_attribute_values WHERE attribute_id = 10890");
$db->query("DELETE FROM ca_attributes WHERE attribute_id = 10890");
echo "Deleted placeholder attribute 10890 for object 1302\n";

// 4. For any remaining objects with multiple condition_notes (element_id = 33), consolidate them
$qr = $db->query("SELECT row_id, COUNT(*) as cnt FROM ca_attributes WHERE table_num = 57 AND element_id = 33 GROUP BY row_id HAVING cnt > 1");
while ($qr->nextRow()) {
    $row_id = (int)$qr->get('row_id');
    $qr_notes = $db->query("SELECT a.attribute_id, av.value_longtext1 FROM ca_attributes a JOIN ca_attribute_values av ON a.attribute_id = av.attribute_id WHERE a.table_num = 57 AND a.element_id = 33 AND a.row_id = ? ORDER BY a.attribute_id ASC", [$row_id]);
    
    $first_aid = null;
    $texts = [];
    while ($qr_notes->nextRow()) {
        $aid = (int)$qr_notes->get('attribute_id');
        $val = trim($qr_notes->get('value_longtext1'));
        if (!$first_aid) {
            $first_aid = $aid;
        } else {
            // Delete secondary attribute
            $db->query("DELETE FROM ca_attribute_values WHERE attribute_id = ?", [$aid]);
            $db->query("DELETE FROM ca_attributes WHERE attribute_id = ?", [$aid]);
        }
        if ($val !== '' && !in_array($val, $texts)) {
            $texts[] = $val;
        }
    }
    
    if ($first_aid && count($texts) > 0) {
        $combined = implode("\n", $texts);
        $db->query("UPDATE ca_attribute_values SET value_longtext1 = ? WHERE attribute_id = ?", [$combined, $first_aid]);
        echo "Consolidated notes for row_id {$row_id} into attribute {$first_aid}\n";
    }
}

// 5. Update ca_metadata_type_restrictions for condition_grade (32) and condition_notes (33)
$settings = caSerializeForDatabase([
    'minAttributesPerRow' => 0,
    'maxAttributesPerRow' => 1,
    'minimumAttributeBundlesToDisplay' => 1,
]);

$db->query("UPDATE ca_metadata_type_restrictions SET settings = ? WHERE element_id IN (32, 33)", [$settings]);
echo "Updated ca_metadata_type_restrictions for elements 32 and 33 to maxAttributesPerRow = 1\n";

echo "Done!\n";
