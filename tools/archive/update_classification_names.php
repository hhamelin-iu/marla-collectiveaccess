<?php
/**
 * MARLA - Update Classification Names to Human-Readable Labels
 */

define('__CA_APP_MODE__', 'CLI');
require_once(__DIR__ . '/setup.php');

$o_db = new Db();

echo "=== MARLA: Updating Classification Names ===\n";

$va_updates = [
    186 => ['item_value' => 'Game', 'name_singular' => 'Game', 'name_plural' => 'Game'],
    187 => ['item_value' => 'Video Game', 'name_singular' => 'Video Game', 'name_plural' => 'Video Game'],
    188 => ['item_value' => 'Board Game', 'name_singular' => 'Board Game', 'name_plural' => 'Board Game'],
    189 => ['item_value' => 'Tabletop RPG', 'name_singular' => 'Tabletop RPG', 'name_plural' => 'Tabletop RPG'],
    190 => ['item_value' => 'Published Release', 'name_singular' => 'Published Release', 'name_plural' => 'Published Release'],
    191 => ['item_value' => 'Hardware', 'name_singular' => 'Hardware', 'name_plural' => 'Hardware'],
    192 => ['item_value' => 'System', 'name_singular' => 'System', 'name_plural' => 'System'],
    193 => ['item_value' => 'Accessory', 'name_singular' => 'Accessory', 'name_plural' => 'Accessory'],
    194 => ['item_value' => 'Replacement Parts', 'name_singular' => 'Replacement Parts', 'name_plural' => 'Replacement Parts'],
    195 => ['item_value' => 'Supplemental Material', 'name_singular' => 'Supplemental Material', 'name_plural' => 'Supplemental Material'],
    196 => ['item_value' => 'Ephemera', 'name_singular' => 'Ephemera', 'name_plural' => 'Ephemera'],
    197 => ['item_value' => 'Merchandise', 'name_singular' => 'Merchandise', 'name_plural' => 'Merchandise'],
    198 => ['item_value' => 'Literature', 'name_singular' => 'Literature', 'name_plural' => 'Literature'],
    199 => ['item_value' => 'Film', 'name_singular' => 'Film', 'name_plural' => 'Film'],
    200 => ['item_value' => 'Audio', 'name_singular' => 'Audio', 'name_plural' => 'Audio'],
    201 => ['item_value' => 'Toy', 'name_singular' => 'Toy', 'name_plural' => 'Toy'],
    202 => ['item_value' => 'Tool', 'name_singular' => 'Tool', 'name_plural' => 'Tool'],
    203 => ['item_value' => 'Unofficial', 'name_singular' => 'Unofficial', 'name_plural' => 'Unofficial'],
    204 => ['item_value' => 'Reproduction', 'name_singular' => 'Reproduction', 'name_plural' => 'Reproduction'],
    205 => ['item_value' => 'Dedicated', 'name_singular' => 'Dedicated', 'name_plural' => 'Dedicated'],
    206 => ['item_value' => 'Student Work', 'name_singular' => 'Student Work', 'name_plural' => 'Student Work'],
];

foreach ($va_updates as $vn_item_id => $va_info) {
    $vs_val = $va_info['item_value'];
    $vs_sing = $va_info['name_singular'];
    $vs_plur = $va_info['name_plural'];
    $vs_sort = strtolower($vs_sing);

    // 1. Update ca_list_items
    $o_db->query("UPDATE ca_list_items SET item_value = ? WHERE item_id = ?", [$vs_val, $vn_item_id]);

    // 2. Update ca_list_item_labels
    $o_db->query("UPDATE ca_list_item_labels SET name_singular = ?, name_plural = ?, name_sort = ? WHERE item_id = ?", [$vs_sing, $vs_plur, $vs_sort, $vn_item_id]);

    // 3. Update ca_attribute_values value_sortable
    $o_db->query("UPDATE ca_attribute_values SET value_sortable = ? WHERE element_id = 28 AND item_id = ?", [$vs_sort, $vn_item_id]);

    echo "Updated [{$vn_item_id}]: {$vs_sing} ({$vs_plur})\n";
}

echo "=== All 21 classification labels updated successfully ===\n";
