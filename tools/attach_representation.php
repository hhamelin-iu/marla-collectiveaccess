<?php
/**
 * MARLA - The ROM Collection: Media Representation Attachment Bridge
 * Author: MARLA Catalog Automation
 * License: Institutional / Open Source
 *
 * Attaches artwork representations to ca_occurrences (and linked ca_objects)
 * while preserving source attribution and primary thumbnail ranking.
 */

if (php_sapi_name() !== 'cli') {
    die("CLI only\n");
}

require_once('/var/www/html/setup.php');

$options = getopt('', [
    'occurrence-id:',
    'image-path:',
    'source-id:',
    'is-primary:',
    'rank:',
    'original-filename:'
]);

$occurrence_id = isset($options['occurrence-id']) ? (int)$options['occurrence-id'] : 0;
$image_path = isset($options['image-path']) ? $options['image-path'] : '';
$source_id = isset($options['source-id']) ? (int)$options['source-id'] : null;
$is_primary = isset($options['is-primary']) ? (bool)(int)$options['is-primary'] : false;
$rank = isset($options['rank']) ? (int)$options['rank'] : 1;
$original_filename = isset($options['original-filename']) ? $options['original-filename'] : basename($image_path);

if (!$occurrence_id || !$image_path || !file_exists($image_path)) {
    echo json_encode([
        'success' => false,
        'error' => "Invalid arguments or image file does not exist: {$image_path}"
    ]) . PHP_EOL;
    exit(1);
}

$occ = new ca_occurrences($occurrence_id);
if (!$occ->getPrimaryKey()) {
    echo json_encode([
        'success' => false,
        'error' => "Occurrence ID {$occurrence_id} not found."
    ]) . PHP_EOL;
    exit(1);
}

$rep_id = $occ->addRepresentation(
    $image_path,
    134, // type_id: front
    1,   // locale_id: en_US
    4,   // status: completed
    1,   // access: public
    $is_primary,
    ['source_id' => $source_id],
    [
        'type_id' => 28, // depicts relationship
        'original_filename' => $original_filename,
        'rank' => $rank
    ]
);

if (!$rep_id) {
    echo json_encode([
        'success' => false,
        'errors' => $occ->getErrors()
    ]) . PHP_EOL;
    exit(1);
}

// If this representation is primary, ensure other representations on this occurrence are demoted
$db = new Db();
if ($is_primary) {
    $db->query(
        "UPDATE ca_object_representations_x_occurrences SET is_primary = 0, rank = 2 WHERE occurrence_id = ? AND representation_id != ?",
        [$occurrence_id, $rep_id]
    );
}

// Link representation to related physical object(s)
$linked_objects = [];
$res = $db->query("SELECT object_id FROM ca_objects_x_occurrences WHERE occurrence_id = ?", [$occurrence_id]);
while ($res->nextRow()) {
    $obj_id = (int)$res->get('object_id');
    $linked_objects[] = $obj_id;
    if ($is_primary) {
        $db->query("UPDATE ca_objects_x_object_representations SET is_primary = 0, rank = 2 WHERE object_id = ?", [$obj_id]);
    }
    $db->query(
        "INSERT INTO ca_objects_x_object_representations (object_id, representation_id, is_primary, rank) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE is_primary = VALUES(is_primary), rank = VALUES(rank)",
        [$obj_id, $rep_id, $is_primary ? 1 : 0, $rank]
    );
}

echo json_encode([
    'success' => true,
    'representation_id' => $rep_id,
    'occurrence_id' => $occurrence_id,
    'is_primary' => $is_primary,
    'source_id' => $source_id,
    'linked_objects' => $linked_objects
]) . PHP_EOL;
exit(0);
