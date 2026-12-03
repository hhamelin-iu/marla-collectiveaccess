<?php
/**
 * 2026-12-03: record what is installed on the arcade's stations, and the shape of a release, on the
 * records they describe.
 *
 * Runs inside marla-ca-web:   php setup_arcade_stations.php            (dry run)
 *                             php setup_arcade_stations.php --apply
 * Idempotent: safe to run again. Adds elements and settings; never deletes values.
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
 * left defined so no value is lost, but are no longer placed in the Work editor or read by the check.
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

if ($apply) { CompositeCache::flush(); }
echo "Done.\n";
