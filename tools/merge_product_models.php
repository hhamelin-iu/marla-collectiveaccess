<?php
/**
 * 2026-12-03: hardware, accessory and merchandise Works down to model level (approved plan).
 *
 *   podman cp tools/merge_product_models.php marla-ca-web:/tmp/
 *   podman exec -u www-data marla-ca-web php /tmp/merge_product_models.php            (dry run)
 *   podman exec -u www-data marla-ca-web php /tmp/merge_product_models.php --apply | python3 tools/log_changes.py
 *
 * A product Work is the model (CIDOC CRM E99 Product Type): "Nintendo GameCube Controller", not
 * "..., Spice Orange". Colour, special edition and bundle go on each copy's Edition / Variant.
 * For each model below: the first Work keeps its record and takes the model title (the old title
 * stays as an alternate title), the other Works' copies and alternate titles move to it and they
 * are soft-deleted, and each copy gets its Edition / Variant unless it already has one.
 * Products with no Work get a new model Work, linked "is an example of".
 * The crocheted plushie is a one-off (lab decision), so its Work goes and its copy stands alone.
 * Every change prints a JSON line for tools/log_changes.py (change id WORK-MODEL).
 */
define('__CA_APP_MODE__', 'CLI');
require_once('/var/www/html/setup.php');

$apply = in_array('--apply', $argv, true);
$locale_id = ca_locales::getDefaultCataloguingLocaleID() ?: 1;
$db = new Db();
fwrite(STDERR, $apply ? "APPLY\n" : "DRY RUN (add --apply)\n");

function logc($table, $row, $field, $before, $after, $reason) {
	echo json_encode(['change_id' => 'WORK-MODEL', 'table' => $table, 'row_id' => $row, 'field' => $field,
		'value_source' => 'internal', 'before' => (string)$before, 'after' => (string)$after, 'reason' => $reason]) . "\n";
}

// model title => [Works (first survives), [object_id => edition]]
const MODELS = [
	'Nintendo GameCube Controller' => [[974, 975], [1146 => 'Platinum', 1147 => 'Spice Orange']],
	'Sony DualShock 4 Controller' => [[937, 938, 1050, 1051], [1098 => 'Black', 1099 => 'Blue', 1320 => 'Jet Black', 1321 => 'Glacier White']],
	'Sony PlayStation 3 Controller' => [[776, 777], [907 => 'Blue']],
	'Nintendo Wii MotionPlus' => [[979, 980], [1153 => 'Black']],
	'Nintendo Wii Remote' => [[977], []],
	'Nintendo Wii Remote Plus' => [[772], [898 => 'Mario']],	// lab confirmed the Mario remote is a Plus
	'Nintendo GameCube' => [[951, 972], [1114 => 'Silver', 1144 => 'Platinum']],
	'D20 Stress Ball' => [[1034, 1035, 1036], [1264 => 'Blue', 1265 => 'Green', 1266 => 'Purple']],
	'Nintendo DS Lite' => [[948], [1111 => 'White']],
	'Nintendo Wii' => [[973], [1145 => 'White', 1296 => 'White']],
	'Sony PlayStation 4 Slim' => [[936], [1097 => 'Jet Black', 1316 => 'Jet Black']],
	'Oculus Quest 2' => [[835], [973 => 'White']],
	'Google Stadia Controller' => [[626], [727 => 'White']],
	'Atari 2600' => [[842], [983 => 'Woody']],
	'Sony PlayStation 2' => [[1040], [1295 => 'Launch']],
	'Microsoft Xbox 360 Controller' => [[587], [670 => 'Black', 729 => 'Black']],
	'Microsoft Xbox One Controller' => [[627], [730 => 'Minecraft Creeper']],
	'Meta Quest Right Controller' => [[836], [974 => 'Black', 977 => 'Black']],
	'Meta Quest Left Controller' => [[837], [975 => 'Black', 976 => 'Black']],
	'Sony PlayStation Eye' => [[781], []],
];
// Copies with no Work yet: object_id => [model title, kind, edition or '']. A title that is already
// a model above links to that Work.
const ADD = [
	1414 => ['Nintendo GameCube', 'hardware_product', 'Indigo'],
	1419 => ['Sony PlayStation Eye', 'accessory_product', ''],
	1007 => ['Nintendo Super NES Classic Edition', 'hardware_product', ''],
	1423 => ['Microsoft Xbox', 'hardware_product', '1st Edition'],
	1427 => ['Microsoft Xbox Controller', 'accessory_product', ''],
	1415 => ['Commodore 1541 Floppy Disk Drive', 'accessory_product', ''],
	1422 => ['Nintendo DK Bongos', 'accessory_product', ''],
	1406 => ['Homido V2 VR Headset', 'accessory_product', ''],
];
const REVIEW = [];	// (first run merged the Mario remote into Wii Remote and flagged it; the lab confirmed it is a Wii Remote Plus, so it was split back out)
const ONE_OFF = [1041 => 1297];	// Work => its only copy

$example_of = (int)$db->query("SELECT type_id FROM ca_relationship_types WHERE type_code = 'example_of' AND table_num = 63")->getAllFieldValues('type_id')[0];
if (!$example_of) { fwrite(STDERR, "ERROR: run setup_work_kinds.php first\n"); exit(1); }

function title($wid) {
	$qr = (new Db())->query("SELECT name FROM ca_occurrence_labels WHERE occurrence_id = ? AND is_preferred = 1", [$wid]);
	return $qr->nextRow() ? (string)$qr->get('name') : '';
}

function setEdition($oid, $edition, $reason) {
	global $apply;
	$qr = (new Db())->query("SELECT v.value_longtext1 FROM ca_attributes a JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id WHERE a.table_num = 57 AND a.row_id = ? AND a.element_id = 38", [$oid]);
	if ($qr->nextRow()) { fwrite(STDERR, "  keep #{$oid} edition '" . $qr->get('value_longtext1') . "'\n"); return; }
	logc('ca_objects', $oid, 'edition_variant', '', $edition, $reason);
	if (!$apply) { return; }
	$t = new ca_objects($oid);
	$t->setMode(ACCESS_WRITE);
	$t->addAttribute(['edition_variant' => $edition], 'edition_variant');
	$t->update();
	if ($t->numErrors()) { fwrite(STDERR, "ERROR #{$oid}: " . join('; ', $t->getErrors()) . "\n"); exit(1); }
	(new Db())->query("UPDATE ca_attributes SET value_source = 'internal' WHERE table_num = 57 AND row_id = ? AND element_id = 38", [$oid]);
}

$model_work = [];
foreach (MODELS as $model => [$works, $editions]) {
	$keep = array_shift($works);
	$model_work[$model] = $keep;
	$reason = "model-level Work: {$model}";
	$old = title($keep);
	if ($old !== $model) {
		logc('ca_occurrences', $keep, 'preferred title', $old, $model, $reason . ' (old title kept as an alternate)');
		if ($apply) {
			$t = new ca_occurrences($keep);
			$t->setMode(ACCESS_WRITE);
			$t->replaceLabel(['name' => $model], $locale_id, null, true);
			$t->addLabel(['name' => $old], $locale_id, null, false);
		}
	}
	foreach ($works as $d) {
		$dt = title($d);
		$qr = $db->query("SELECT relation_id, object_id FROM ca_objects_x_occurrences WHERE occurrence_id = ?", [$d]);
		while ($qr->nextRow()) {
			logc('ca_objects_x_occurrences', $qr->get('relation_id'), 'link', "object {$qr->get('object_id')} -> work {$d}", "object {$qr->get('object_id')} -> work {$keep}", "{$reason}; merged from '{$dt}'");
			if ($apply) { $db->query("UPDATE ca_objects_x_occurrences SET occurrence_id = ? WHERE relation_id = ?", [$keep, $qr->get('relation_id')]); }
		}
		logc('ca_occurrence_labels', $keep, 'nonpreferred_label', "work {$d}", $dt, "{$reason}; merged Work's title kept as an alternate");
		if ($apply) { (new ca_occurrences($keep))->addLabel(['name' => $dt], $locale_id, null, false); }
		logc('ca_occurrences', $d, 'deleted', "0 ('{$dt}')", '1 (soft delete, merged)', "{$reason}; merged into Work {$keep}");
		if ($apply) { $db->query("UPDATE ca_occurrences SET deleted = 1 WHERE occurrence_id = ?", [$d]); }
	}
	foreach ($editions as $oid => $ed) { setEdition($oid, $ed, "{$reason}; the variant goes on the copy"); }
}

require_once('/var/www/html/app/plugins/marlaIntake/marlaIntakePlugin.php');
foreach (ADD as $oid => [$model, $kind, $ed]) {
	$reason = "copy of the model {$model}";
	$wid = $model_work[$model] ?? 0;
	if (!$wid) {
		$wid = 'new';
		if ($apply) {
			$t = new ca_occurrences();
			$t->setMode(ACCESS_WRITE);
			$t->set(['type_id' => caGetListItemID('occurrence_types', $kind), 'idno' => marlaIntakePlugin::newWorkIdno(), 'access' => 1, 'status' => 0]);
			$t->insert();
			if ($t->numErrors()) { fwrite(STDERR, "ERROR: " . join('; ', $t->getErrors()) . "\n"); exit(1); }
			$t->addLabel(['name' => $model], $locale_id, null, true);
			$wid = (int)$t->getPrimaryKey();
			$model_work[$model] = $wid;
		}
		logc('ca_occurrences', $wid, 'created', '', "{$model} ({$kind})", 'model Work for a product that had none');
	}
	logc('ca_objects', $oid, 'Work link', '', "is an example of work {$wid}", $reason);
	if ($apply) { (new ca_objects($oid))->addRelationship('ca_occurrences', $wid, 'example_of'); }
	if ($ed !== '') { setEdition($oid, $ed, "{$reason}; the variant goes on the copy"); }
}

foreach (REVIEW as $oid => $why) {
	$st = (int)$db->query("SELECT status FROM ca_objects WHERE object_id = ?", [$oid])->getAllFieldValues('status')[0];
	if ($st !== 5) {
		logc('ca_objects', $oid, 'workflow status', $st, '5 (Needs Reviewed)', $why);
		if ($apply) { $db->query("UPDATE ca_objects SET status = 5 WHERE object_id = ?", [$oid]); }
	}
}

foreach (ONE_OFF as $wid => $oid) {
	$why = 'one-off student work: a unique artifact, no Work (lab decision)';
	$qr = $db->query("SELECT relation_id FROM ca_objects_x_occurrences WHERE occurrence_id = ? AND object_id = ?", [$wid, $oid]);
	while ($qr->nextRow()) {
		logc('ca_objects_x_occurrences', $qr->get('relation_id'), 'link', "object {$oid} -> work {$wid}", 'removed', $why);
		if ($apply) { $db->query("DELETE FROM ca_objects_x_occurrences WHERE relation_id = ?", [$qr->get('relation_id')]); }
	}
	logc('ca_occurrences', $wid, 'deleted', "0 ('" . title($wid) . "')", '1 (soft delete)', $why);
	if ($apply) { $db->query("UPDATE ca_occurrences SET deleted = 1 WHERE occurrence_id = ?", [$wid]); }
	$st = (int)$db->query("SELECT status FROM ca_objects WHERE object_id = ?", [$oid])->getAllFieldValues('status')[0];
	if ($st === 5) {
		logc('ca_objects', $oid, 'workflow status', '5 (Needs Reviewed)', '0', 'review answered: ' . $why);
		if ($apply) { $db->query("UPDATE ca_objects SET status = 0 WHERE object_id = ?", [$oid]); }
	}
}
if ($apply) { CompositeCache::flush(); }
fwrite(STDERR, "Done.\n");
