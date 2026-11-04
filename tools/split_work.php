<?php
/**
 * Split one artifact off a Work that wrongly groups two different games
 * (e.g. 1993 Genesis NBA Jam and 2003 PS2 NBA Jam under one Work).
 *
 * Creates a new Playable Work with the given title, moves the artifact's link to
 * it, and prints a JSON result for the caller to log. Run inside marla-ca-web:
 *
 *   php split_work.php --object-id 602 --from-work 154 --title "NBA Jam"
 */
define('__CA_APP_MODE__', 'CLI');
require_once(file_exists(__DIR__ . '/setup.php') ? __DIR__ . '/setup.php' : '/var/www/html/setup.php');

$opts = getopt('', ['object-id:', 'from-work:', 'title:', 'dry-run']);
$object_id = (int)($opts['object-id'] ?? 0);
$from_work = (int)($opts['from-work'] ?? 0);
$title = trim($opts['title'] ?? '');
$dry_run = isset($opts['dry-run']);
if (!$object_id || !$from_work || !$title) {
	fwrite(STDERR, "usage: --object-id N --from-work N --title T [--dry-run]\n");
	exit(1);
}

$t_obj = new ca_objects($object_id);
$t_from = new ca_occurrences($from_work);
if (!$t_obj->getPrimaryKey() || !$t_from->getPrimaryKey()) {
	echo json_encode(['success' => false, 'error' => 'object or work not found']), "\n";
	exit(1);
}
$rel = $t_obj->getRelatedItems('ca_occurrences', ['restrictToIds' => [$from_work], 'returnAs' => 'array']);
if (!$rel) {
	echo json_encode(['success' => false, 'error' => "object {$object_id} is not linked to work {$from_work}"]), "\n";
	exit(1);
}
$rel = array_shift($rel);

if ($dry_run) {
	echo json_encode(['success' => true, 'dry_run' => true, 'object_id' => $object_id, 'from_work' => $from_work, 'title' => $title]), "\n";
	exit(0);
}

// Same idno style as imported Works: 8 random lowercase alphanumerics.
do {
	$idno = substr(str_shuffle(str_repeat('abcdefghjkmnpqrstuvwxyz23456789', 3)), 0, 8);
} while (ca_occurrences::find(['idno' => $idno], ['returnAs' => 'count']));

$t_new = new ca_occurrences();
$t_new->set([
	'type_id' => $t_from->get('type_id'),
	'idno' => $idno,
	'access' => $t_from->get('access'),
	'status' => $t_from->get('status'),
]);
$t_new->insert();
if ($t_new->numErrors()) {
	echo json_encode(['success' => false, 'error' => join('; ', $t_new->getErrors())]), "\n";
	exit(1);
}
$t_new->addLabel(['name' => $title], ca_locales::getDefaultCataloguingLocaleID(), null, true);

// Owned platform of this copy becomes the Work's internal platform.
foreach ($t_obj->get('ca_objects.platform', ['returnAsArray' => true]) as $item_id) {
	$t_new->addAttribute(['platform' => $item_id], 'platform', null, ['source' => 'internal']);
}
$t_new->update();
// addAttribute() does not stamp provenance; owned platform is curatorial data.
$t_new->getDb()->query("UPDATE ca_attributes SET value_source = 'internal' WHERE table_num = 67 AND row_id = ? AND (value_source IS NULL OR value_source = '')", [$t_new->getPrimaryKey()]);

$t_obj->removeRelationship('ca_occurrences', $rel['relation_id']);
$t_obj->addRelationship('ca_occurrences', $t_new->getPrimaryKey(), $rel['relationship_type_id'] ?? null);

echo json_encode([
	'success' => !$t_obj->numErrors() && !$t_new->numErrors(),
	'object_id' => $object_id,
	'from_work' => $from_work,
	'new_work' => (int)$t_new->getPrimaryKey(),
	'new_idno' => $idno,
	'title' => $title,
	'errors' => array_merge($t_obj->getErrors(), $t_new->getErrors()),
]), "\n";
