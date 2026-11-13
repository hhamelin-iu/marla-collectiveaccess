<?php
/**
 * fix_literature_release_classifications.php
 *
 * Audits and fixes classifications on existing literature and ISBN records:
 * Commercial publications (books, strategy guides, manuals, codexes) with an ISBN
 * or publication_text type should have both "Literature" (Media) and "Published Release" (Status).
 *
 * Leaves non-releases (e.g. Student Work, Bootleg, Reproduction) intact.
 */
define('__CA_APP_MODE__', 'CLI');
require_once(file_exists(__DIR__ . '/setup.php') ? __DIR__ . '/setup.php' : '/var/www/html/setup.php');

$db = new Db();

echo "========================================================\n";
echo "AUDIT & FIX: LITERATURE + PUBLISHED RELEASE CLASSIFICATIONS\n";
echo "========================================================\n\n";

$lit_id = (int)caGetListItemID('marla_classifications', 'Literature');
$release_id = (int)caGetListItemID('marla_classifications', 'Release');
$student_work_id = (int)caGetListItemID('marla_classifications', 'Student Work');

echo "Classification Item IDs:\n";
echo "  Literature:        {$lit_id}\n";
echo "  Published Release: {$release_id}\n";
echo "  Student Work:      {$student_work_id}\n\n";

if (!$lit_id || !$release_id) {
    die("ERROR: Could not resolve marla_classifications list item IDs.\n");
}

// Query all publication_text objects or objects with an ISBN (excluding game releases)
$qr = $db->query("
    SELECT 
        o.object_id, 
        o.idno,
        ol.name AS object_title,
        lt.idno AS object_type,
        GROUP_CONCAT(DISTINCT cli.idno ORDER BY cli.idno SEPARATOR ', ') AS classifications,
        GROUP_CONCAT(DISTINCT v.item_id) AS class_item_ids,
        MAX(CASE WHEN e.element_code = 'isbn_code' THEN v.value_longtext1 END) AS isbn
    FROM ca_objects o
    JOIN ca_list_items lt ON lt.item_id = o.type_id
    LEFT JOIN ca_object_labels ol ON ol.object_id = o.object_id AND ol.is_preferred = 1
    LEFT JOIN ca_attributes a ON a.table_num = 57 AND a.row_id = o.object_id
    LEFT JOIN ca_metadata_elements e ON e.element_id = a.element_id
    LEFT JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id
    LEFT JOIN ca_list_items cli ON cli.item_id = v.item_id AND e.element_code = 'marla_classification'
    WHERE o.deleted = 0 
      AND (lt.idno = 'publication_text' OR (e.element_code = 'isbn_code' AND v.value_longtext1 IS NOT NULL AND v.value_longtext1 != '' AND lt.idno != 'game_release'))
    GROUP BY o.object_id, o.idno, ol.name, lt.idno
    ORDER BY o.object_id
");

$candidates = [];
while ($qr->nextRow()) {
    $row = $qr->getRow();
    $class_ids = array_filter(array_map('intval', explode(',', (string)$row['class_item_ids'])));
    $class_names = array_filter(array_map('trim', explode(',', (string)$row['classifications'])));

    // Skip non-releases (e.g. Student Work, Bootleg, Reproduction)
    if (in_array('Student Work', $class_names) || in_array('Bootleg', $class_names) || in_array('Reproduction', $class_names)) {
        echo "  [SKIP NON-RELEASE] {$row['idno']} '{$row['object_title']}' ({$row['classifications']})\n";
        continue;
    }

    $needs_release = !in_array($release_id, $class_ids);
    $needs_lit = !in_array($lit_id, $class_ids);

    if ($needs_release || $needs_lit) {
        $row['needs_release'] = $needs_release;
        $row['needs_lit'] = $needs_lit;
        $candidates[] = $row;
    }
}

echo "\nFound " . count($candidates) . " items needing classification updates.\n\n";

$updated_count = 0;
foreach ($candidates as $c) {
    $t_obj = new ca_objects($c['object_id']);
    if (!$t_obj->isLoaded()) {
        echo "  [ERROR] Object {$c['object_id']} could not be loaded.\n";
        continue;
    }

    $t_obj->setMode(ACCESS_WRITE);

    if (!empty($c['needs_lit'])) {
        $t_obj->addAttribute(['marla_classification' => $lit_id], 'marla_classification');
    }
    if (!empty($c['needs_release'])) {
        $t_obj->addAttribute(['marla_classification' => $release_id], 'marla_classification');
    }

    $t_obj->update();

    if ($t_obj->numErrors()) {
        echo "  [FAIL] {$c['idno']} '{$c['object_title']}': " . implode('; ', $t_obj->getErrors()) . "\n";
    } else {
        // Stamp value_source = 'internal'
        $db->query("
            UPDATE ca_attributes a
            JOIN ca_metadata_elements e ON e.element_id = a.element_id AND e.element_code = 'marla_classification'
            SET a.value_source = 'internal'
            WHERE a.table_num = 57 AND a.row_id = ?", [$c['object_id']]);

        $added = [];
        if (!empty($c['needs_lit'])) { $added[] = 'Literature'; }
        if (!empty($c['needs_release'])) { $added[] = 'Published Release'; }
        echo "  [UPDATED] {$c['idno']} '{$c['object_title']}' + added: " . implode(', ', $added) . "\n";
        $updated_count++;
    }
}

echo "\n========================================================\n";
echo "SUCCESSFULLY UPDATED {$updated_count} / " . count($candidates) . " RECORDS\n";
echo "========================================================\n";
