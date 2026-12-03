<?php
/**
 * 2026-12-03: record what is installed on the arcade's stations, and the shape of a release, on the
 * records they describe.
 *
 * Runs inside marla-ca-web:   php setup_arcade_stations.php            (dry run)
 *                             php setup_arcade_stations.php --apply
 * Idempotent: safe to run again. Adds elements and settings. Section 4 removes the retired Work-level
 * fields and their values; pipe an --apply run through tools/log_changes.py to log what it removed.
 *
 * Why: "installed", the file path, checksums and the disc count used to sit on the Work. A Work covers
 * every platform a game came out on, so none of those could say which version was meant, and one
 * checkbox and one path could not describe a game on two stations. Now:
 *
 *  - A station (a flash cart, kiosk, console or headset the lab owns, catalogued as an Artifact of type
 *    Lab Equipment, Console or Peripheral) lists the games installed on it: arcade_installs, a repeatable
 *    group of Game (a link to the Work), Platform (blank = the station's own), File and Checksum.
 *    The IP Justification check reads these and compares them with the copies on that platform.
 *  - A release's disc count and named discs (media_part_count, media_roles) can be recorded on the
 *    Artifact (Game Release), where the platform is known.
 *  - Checksum fields only accept checksums (CRC32: 8 hex digits, MD5: 32, SHA-1: 40).
 *
 * The Work-level fields (rom_installed_flag, flashcart_path, media_part_count, media_roles, rom_*) are
 * retired: taken off Works, with rom_installed_flag and flashcart_path (which only Works had) deleted.
 * On 2026-12-03 that removed 1,042 default "No" values and a few test values on deleted Works.
 */
define('__CA_APP_MODE__', 'CLI');
require_once(file_exists(__DIR__ . '/setup.php') ? __DIR__ . '/setup.php' : '/var/www/html/setup.php');

$apply = in_array('--apply', $argv, true);
$locale_id = ca_locales::getDefaultCataloguingLocaleID() ?: 1;
echo $apply ? "APPLY\n" : "DRY RUN (add --apply to change anything)\n";
function say($m) { echo "  - $m\n"; }

const T_OBJECTS = 57;
$station_types = ['lab_equipment', 'hardware_console', 'hardware_peripheral'];

$common = [
	'doesNotTakeLocale' => 1, 'canBeUsedInSort' => 0, 'canBeUsedInSearchForm' => 1, 'canBeUsedInDisplay' => 1,
	'canMakePDF' => 0, 'canMakePDFForValue' => 0, 'requireValue' => 0, 'allowDuplicateValues' => 1,
	'raiseErrorOnDuplicateValue' => 0,
];
$common_text = array_diff_key($common, ['requireValue' => 1]);	// text fields have no requireValue setting

/** Find or create an element; set its label and settings. Returns the loaded element or null in a dry run. */
function ensureElement(string $code, int $datatype, string $label, array $settings, ?int $parent_id = null, ?int $list_id = null, bool $apply = false, int $locale_id = 1) {
	$t = new ca_metadata_elements();
	$exists = $t->load(['element_code' => $code]);
	if (!$exists) {
		say("create element {$code} ({$label})");
		if (!$apply) { return null; }
		$t = new ca_metadata_elements();
		$t->setMode(ACCESS_WRITE);
		$t->set('element_code', $code);
		$t->set('datatype', $datatype);
		if ($parent_id) { $t->set('parent_id', $parent_id); }
		if ($list_id) { $t->set('list_id', $list_id); }
		foreach ($settings as $k => $v) { $t->setSetting($k, $v); }
		$t->insert();
		if ($t->numErrors()) { fwrite(STDERR, "ERROR creating {$code}: " . join('; ', $t->getErrors()) . "\n"); exit(1); }
		$t->addLabel(['name' => $label], $locale_id, null, true);
		return $t;
	}
	if ((int)$t->get('datatype') !== $datatype) {
		fwrite(STDERR, "ERROR: element {$code} exists with datatype " . $t->get('datatype') . ", expected {$datatype}\n"); exit(1);
	}
	$changed = [];
	foreach ($settings as $k => $v) { if ((string)$t->getSetting($k) !== (string)$v) { $changed[] = $k; } }
	$cur_label = (string)$t->getLabelForDisplay();
	if ($changed || $cur_label !== $label) {
		say("update element {$code}" . ($changed ? ' settings: ' . join(', ', $changed) : '') . ($cur_label !== $label ? " label: '{$cur_label}' -> '{$label}'" : ''));
		if ($apply) {
			$t->setMode(ACCESS_WRITE);
			foreach ($settings as $k => $v) { $t->setSetting($k, $v); }
			$t->update();
			if ($cur_label !== $label) { $t->replaceLabel(['name' => $label], $locale_id, null, true); }
		}
	}
	return $t;
}

function ensureRestriction($t_el, string $code, int $table_num, string $type_idno, array $settings, bool $apply) {
	$type_id = (int)caGetListItemID('object_types', $type_idno);
	if (!$type_id) { fwrite(STDERR, "ERROR: object type {$type_idno} not found\n"); exit(1); }
	if ($t_el && $t_el->getPrimaryKey()) {
		foreach ($t_el->getTypeRestrictions($table_num) as $r) {
			if ((int)$r['type_id'] === $type_id) { return; }
		}
	}
	say("allow {$code} on Artifacts of type {$type_idno}");
	if ($apply && $t_el) {
		if (!$t_el->addTypeRestriction($table_num, $type_id, $settings)) {
			fwrite(STDERR, "ERROR restricting {$code}: " . join('; ', $t_el->getErrors()) . "\n"); exit(1);
		}
	}
}

// ---- 1. Games installed on a station ------------------------------------------------------------
$t_pl = new ca_lists(); $platform_list_id = $t_pl->load(["list_code" => "marla_platforms"]) ? (int)$t_pl->getPrimaryKey() : 0;
if (!$platform_list_id) { fwrite(STDERR, "ERROR: list marla_platforms not found\n"); exit(1); }

$t_c = ensureElement('arcade_installs', 0, 'Games installed on this station', [
	'doesNotTakeLocale' => 1, 'canBeUsedInDisplay' => 1, 'canBeUsedInSearchForm' => 1,
	'canMakePDF' => 0, 'canMakePDFForValue' => 0, 'lineBreakAfterNumberOfElements' => 2,
	'displayTemplate' => '^install_work ^install_platform ^install_path',
], null, null, $apply, $locale_id);
$cid = ($t_c && $t_c->getPrimaryKey()) ? (int)$t_c->getPrimaryKey() : null;

if ($cid || !$apply) {
	ensureElement('install_work', 24, 'Game', $common + [
		'fieldWidth' => 45, 'displayTemplate' => '^ca_occurrences.preferred_labels.name (^ca_occurrences.idno)', 'displayDelimiter' => '; ',
	], $cid, null, $apply, $locale_id);
	ensureElement('install_platform', 3, 'Platform (leave blank to use the station\'s)', $common + [
		'render' => 'select', 'implicitNullOption' => 1, 'nullOptionText' => 'Same as the station', 'listWidth' => 30,
		'useDefaultWhenNull' => 0, 'maxColumns' => 1, 'displayDelimiter' => ', ',
	], $cid, $platform_list_id, $apply, $locale_id);
	ensureElement('install_path', 1, 'File or folder on the station', $common_text + [
		'fieldWidth' => 45, 'fieldHeight' => 1, 'minChars' => 0, 'maxChars' => 1024, 'regex' => '', 'usewysiwygeditor' => 0,
	], $cid, null, $apply, $locale_id);
	ensureElement('install_crc32', 1, 'CRC32 of the installed file (optional)', $common_text + [
		'fieldWidth' => 12, 'fieldHeight' => 1, 'minChars' => 0, 'maxChars' => 8, 'regex' => '^([0-9A-Fa-f]{8})?$', 'usewysiwygeditor' => 0,
	], $cid, null, $apply, $locale_id);
}
foreach ($station_types as $st) {
	ensureRestriction($t_c, 'arcade_installs', T_OBJECTS, $st, ['minAttributesPerRow' => 0, 'maxAttributesPerRow' => 1000, 'minimumAttributeBundlesToDisplay' => 0], $apply);
}

// ---- 2. Disc count and named discs on the release ------------------------------------------------
$t_count = ensureElement('media_part_count', 1, 'Discs or cartridges in this release', ['regex' => '^([1-9][0-9]?)?$', 'maxChars' => 2, 'fieldWidth' => 4, 'fieldHeight' => 1], null, null, $apply, $locale_id);
ensureRestriction($t_count, 'media_part_count', T_OBJECTS, 'game_release', ['minAttributesPerRow' => 0, 'maxAttributesPerRow' => 1], $apply);
$t_roles = ensureElement('media_roles', 1, 'Named discs, if they have names (e.g. Leon, Claire)', ['fieldWidth' => 45, 'fieldHeight' => 1], null, null, $apply, $locale_id);
ensureRestriction($t_roles, 'media_roles', T_OBJECTS, 'game_release', ['minAttributesPerRow' => 0, 'maxAttributesPerRow' => 1], $apply);

// ---- 3. Checksums accept only checksums ---------------------------------------------------------
foreach (['rom_crc32' => 8, 'rom_md5' => 32, 'rom_sha1' => 40] as $code => $len) {
	$t = new ca_metadata_elements();
	if (!$t->load(['element_code' => $code])) { continue; }
	$want = '^([0-9A-Fa-f]{' . $len . '})?$';
	if ((string)$t->getSetting('regex') !== $want) {
		say("{$code}: accept only {$len} hex digits");
		if ($apply) { $t->setMode(ACCESS_WRITE); $t->setSetting('regex', $want); $t->update(); }
	}
}

// ---- 4. Retire the Work-level arcade fields -----------------------------------------------------
// A Work covers every platform, so a Work-level "installed" flag, path, checksum or disc count could
// not say which version was meant. Their replacements (above) are on the station and the release.
// Values left on Works are removed (each logged), the fields are taken off Works, and the two that
// only ever existed on Works are deleted. Log lines are JSON, for tools/log_changes.py.
const T_WORKS = 67;
$o_db = new Db();
$retire = ['rom_installed_flag', 'flashcart_path', 'media_part_count', 'media_roles', 'rom_crc32', 'rom_md5', 'rom_sha1'];
$work_only = ['rom_installed_flag', 'flashcart_path'];
$why = 'Retired Work-level arcade field: a Work covers every platform, so it could not say which version was meant (now on the station or the release)';
$logline = function ($table, $row, $field, $source, $before, $after) use ($why) {
	echo json_encode(['change_id' => 'ARC-RETIRE', 'table' => $table, 'row_id' => $row, 'field' => $field, 'value_source' => $source, 'before' => $before, 'after' => $after, 'reason' => $why]) . "\n";
};
foreach ($retire as $code) {
	$t = new ca_metadata_elements();
	if (!$t->load(['element_code' => $code, 'deleted' => 0])) { continue; }
	$eid = (int)$t->getPrimaryKey();

	// Values on Works: a default "No" is noise, logged as one row; anything else is logged per value.
	$qr = $o_db->query("
		SELECT a.attribute_id, a.row_id, a.value_source, o.deleted, v.item_id, v.value_longtext1, li.idno AS item_idno
		FROM ca_attributes a JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id
		LEFT JOIN ca_occurrences o ON o.occurrence_id = a.row_id
		LEFT JOIN ca_list_items li ON li.item_id = v.item_id
		WHERE a.element_id = ? AND a.table_num = ?", [$eid, T_WORKS]);
	$attr_ids = []; $defaults = 0;
	while ($qr->nextRow()) {
		$attr_ids[] = (int)$qr->get('attribute_id');
		if ($qr->get('item_idno') === '2_no') { $defaults++; continue; }
		$val = $qr->get('item_idno') ?: (string)$qr->get('value_longtext1');
		$logline('ca_occurrences', (int)$qr->get('row_id') . ($qr->get('deleted') ? ' (deleted)' : ''), $code, (string)$qr->get('value_source'), $val, '(removed)');
	}
	if ($defaults) { $logline('ca_occurrences', "{$defaults} Works", $code, 'internal', 'No (the default)', '(removed)'); }
	if ($attr_ids) {
		say("{$code}: remove " . count($attr_ids) . " value(s) from Works");
		if ($apply) {
			$o_db->query("DELETE FROM ca_attribute_values WHERE attribute_id IN (?)", [$attr_ids]);
			$o_db->query("DELETE FROM ca_attributes WHERE attribute_id IN (?)", [$attr_ids]);
		}
	}

	// Take the field off Works
	$qr = $o_db->query("SELECT restriction_id FROM ca_metadata_type_restrictions WHERE element_id = ? AND table_num = ?", [$eid, T_WORKS]);
	while ($qr->nextRow()) {
		$rid = (int)$qr->get('restriction_id');
		say("{$code}: take off Works (restriction {$rid})");
		$logline('ca_metadata_type_restrictions', $rid, $code, 'schema', 'on Works', '(removed)');
		if ($apply) { $o_db->query("DELETE FROM ca_metadata_type_restrictions WHERE restriction_id = ?", [$rid]); }
	}

	// Delete the fields that were only ever on Works, once nothing holds a value
	if (in_array($code, $work_only, true)) {
		$left = $o_db->query("SELECT COUNT(*) AS n FROM ca_attributes WHERE element_id = ?", [$eid]);
		$left->nextRow();
		if ($apply && (int)$left->get('n') > 0) { say("{$code}: still has values elsewhere, kept"); continue; }
		say("{$code}: delete the field");
		$logline('ca_metadata_elements', $eid, $code, 'schema', 'defined', '(deleted)');
		if ($apply) {
			$t->setMode(ACCESS_WRITE);
			$t->delete(true);
			if ($t->numErrors()) { fwrite(STDERR, "ERROR deleting {$code}: " . join('; ', $t->getErrors()) . "\n"); exit(1); }
		}
	}
}

if ($apply) { CompositeCache::flush(); }
echo "Done.\n";
