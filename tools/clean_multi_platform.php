<?php
/**
 * MARLA - Clean Multi-Platform attributes from database
 * Removes item_id 277 (Multi-Platform) from ca_attributes and ca_attribute_values,
 * cleans up ip_full_descriptor strings, and rebuilds the search index.
 */

define('__CA_APP_MODE__', 'CLI');
require_once(__DIR__ . '/setup.php');

$o_db = new Db();

echo "=== MARLA: Cleaning Multi-Platform from Database ===\n";

// 1. Check current counts
$qr_vals = $o_db->query("SELECT count(*) as cnt FROM ca_attribute_values WHERE item_id = 277");
$qr_vals->nextRow();
$vn_initial_val_count = (int)$qr_vals->get('cnt');
echo "Initial ca_attribute_values with item_id=277: {$vn_initial_val_count}\n";

$qr_desc = $o_db->query("SELECT count(*) as cnt FROM ca_attribute_values WHERE element_id = 53 AND (value_longtext1 LIKE '%Multi-Platform%' OR value_sortable LIKE '%Multi-Platform%')");
$qr_desc->nextRow();
$vn_initial_desc_count = (int)$qr_desc->get('cnt');
echo "Initial ca_attribute_values (ip_full_descriptor) with Multi-Platform: {$vn_initial_desc_count}\n";

// 2. Delete attribute values for item_id 277
$o_db->query("DELETE FROM ca_attribute_values WHERE item_id = 277");
echo "Deleted ca_attribute_values with item_id = 277.\n";

// 3. Delete orphaned ca_attributes where element_id = 27
$o_db->query("DELETE a FROM ca_attributes a LEFT JOIN ca_attribute_values v ON a.attribute_id = v.attribute_id WHERE a.element_id = 27 AND v.value_id IS NULL");
echo "Deleted orphaned ca_attributes for element_id = 27.\n";

// 4. Clean ip_full_descriptor
$o_db->query("UPDATE ca_attribute_values SET 
    value_longtext1 = TRIM(REPLACE(REPLACE(value_longtext1, ' (Multi-Platform)', ''), '(Multi-Platform)', '')),
    value_sortable = TRIM(REPLACE(REPLACE(value_sortable, ' (Multi-Platform)', ''), '(Multi-Platform)', ''))
    WHERE element_id = 53 AND (value_longtext1 LIKE '%Multi-Platform%' OR value_sortable LIKE '%Multi-Platform%')");
echo "Updated ip_full_descriptor text attributes.\n";

// 5. Verify final counts
$qr_vals_after = $o_db->query("SELECT count(*) as cnt FROM ca_attribute_values WHERE item_id = 277");
$qr_vals_after->nextRow();
$vn_final_val_count = (int)$qr_vals_after->get('cnt');
echo "Remaining ca_attribute_values with item_id=277: {$vn_final_val_count}\n";

$qr_desc_after = $o_db->query("SELECT count(*) as cnt FROM ca_attribute_values WHERE element_id = 53 AND (value_longtext1 LIKE '%Multi-Platform%' OR value_sortable LIKE '%Multi-Platform%')");
$qr_desc_after->nextRow();
$vn_final_desc_count = (int)$qr_desc_after->get('cnt');
echo "Remaining ca_attribute_values (ip_full_descriptor) with Multi-Platform: {$vn_final_desc_count}\n";

echo "=== DB cleanup complete ===\n";
