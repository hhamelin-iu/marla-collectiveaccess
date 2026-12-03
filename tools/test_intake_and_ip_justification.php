<?php
/**
 * test_intake_and_ip_justification.php
 *
 * End-to-end tests for the IP Justification check (MarlaIpJustification). Creates its own records
 * (accession numbers 2026.99.*, Works t_test_*), audits them, and deletes every record it created
 * by explicit ID, pass or fail.
 *
 *  1. A game with box and manual: only the disc counts, and the release isn't counted twice.
 *  2. A two-disc release: one disc is not a copy; discs pool across donations; the disc count
 *     comes from the release.
 *  3. Copies are counted per platform (a PlayStation set and an N64 cartridge are separate).
 *  4. A release recorded as Disc 2, Disc 3 and an unnumbered "Play Disc" is a full set of three.
 *  5. A pack-in disc in a console bundle counts; the console doesn't.
 *  6. Installs on stations: one copy per install on the same platform, the station's platform
 *     used when the install has none, a checksum matching the lab's dump, and the station's view.
 *
 * Run inside marla-ca-web (writes to the live database, then cleans up):
 *   podman cp tools/test_intake_and_ip_justification.php marla-ca-web:/tmp/t.php
 *   podman exec -u www-data marla-ca-web php /tmp/t.php
 */
define('__CA_APP_MODE__', 'CLI');
require_once(file_exists(__DIR__ . '/setup.php') ? __DIR__ . '/setup.php' : '/var/www/html/setup.php');
if (file_exists('/var/www/html/app/plugins/marlaIntake/lib/MarlaIpJustification.php')) {
	require_once('/var/www/html/app/plugins/marlaIntake/lib/MarlaIpJustification.php');
} else {
	require_once(__DIR__ . '/providence_plugin/marlaIntake/lib/MarlaIpJustification.php');
}

$locale_id = ca_locales::getDefaultCataloguingLocaleID();
$db = new Db();
$created_objects = [];
$created_occurrences = [];
$failures = 0;

function check($cond, $msg) {
	global $failures;
	if (!$cond) { $failures++; echo "  [FAIL] {$msg}\n"; return; }
	echo "  [PASS] {$msg}\n";
}

function platformItem(string $label) : int {
	global $db;
	$qr = $db->query("
		SELECT li.item_id FROM ca_list_items li
		JOIN ca_lists l ON l.list_id = li.list_id AND l.list_code = 'marla_platforms'
		JOIN ca_list_item_labels ll ON ll.item_id = li.item_id AND ll.is_preferred = 1
		WHERE li.deleted = 0 AND ll.name_singular = ? LIMIT 1", [$label]);
	if (!$qr->nextRow()) { throw new Exception("Platform '{$label}' not in marla_platforms"); }
	return (int)$qr->get('item_id');
}

function makeWork(string $idno, string $title) : int {
	global $locale_id, $created_occurrences;
	$t = new ca_occurrences();
	$t->set(['type_id' => caGetListItemID('occurrence_types', 'software_ip'), 'idno' => $idno, 'access' => 0, 'status' => 0]);
	$t->insert();
	if ($t->numErrors()) { throw new Exception("Work {$idno}: " . join('; ', $t->getErrors())); }
	$t->addLabel(['name' => $title], $locale_id, null, true);
	return $created_occurrences[] = (int)$t->getPrimaryKey();
}

/** Create an artifact. $o: parent, platform (item id), link (work id), role, seq, part, count, crc, installs */
function makeObject(string $idno, string $type, string $title, array $o = []) : int {
	global $locale_id, $created_objects;
	$t = new ca_objects();
	$t->set(['type_id' => caGetListItemID('object_types', $type), 'idno' => $idno, 'access' => 0, 'status' => 0, 'parent_id' => $o['parent'] ?? null]);
	$t->insert();
	if ($t->numErrors()) { throw new Exception("Object {$idno}: " . join('; ', $t->getErrors())); }
	$t->addLabel(['name' => $title], $locale_id, null, true);
	$created_objects[] = $id = (int)$t->getPrimaryKey();
	$t->setMode(ACCESS_WRITE);
	if (!empty($o['platform'])) { $t->addAttribute(['platform' => $o['platform']], 'platform'); }
	if (!empty($o['part'])) { $t->addAttribute(['part_code' => $o['part']], 'part_code'); }
	if (!empty($o['seq'])) { $t->addAttribute(['part_sequence' => (string)$o['seq']], 'part_sequence'); }
	if (!empty($o['role'])) { $t->addAttribute(['media_role' => $o['role']], 'media_role'); }
	if (!empty($o['count'])) { $t->addAttribute(['media_part_count' => (string)$o['count']], 'media_part_count'); }
	if (!empty($o['crc'])) { $t->addAttribute(['rom_crc32' => $o['crc']], 'rom_crc32'); }
	foreach ($o['installs'] ?? [] as $in) { $t->addAttribute($in, 'arcade_installs'); }
	$t->update();
	if ($t->numErrors()) { throw new Exception("Object {$idno} attributes: " . join('; ', $t->getErrors())); }
	if (!empty($o['link'])) { $t->addRelationship('ca_occurrences', $o['link'], 'contains_ip'); }
	return $id;
}

function platformRow(array $a, string $name) : array {
	foreach ($a['platforms'] as $p) { if ($p['platform'] === $name) { return $p; } }
	return ['copies' => -1, 'installs' => -1, 'required_parts' => -1];
}

try {
	$ps = platformItem('PlayStation');
	$n64 = platformItem('Nintendo 64');
	$win = platformItem('Windows');
	$gc = platformItem('GameCube');
	$psName = caGetListItemByIDForDisplay($ps);
	$n64Name = caGetListItemByIDForDisplay($n64);
	$winName = caGetListItemByIDForDisplay($win);
	$gcName = caGetListItemByIDForDisplay($gc);

	echo "--- 1. Game with box and manual ---\n";
	$w1 = makeWork('t_test_std_1', 'Metroid Prime (Test Work)');
	$p1 = makeObject('2026.99.1', 'game_release', 'Metroid Prime', ['platform' => $gc, 'link' => $w1]);
	makeObject('2026.99.1A1', 'part_a_content', '[Metroid Prime] Game Disc', ['parent' => $p1, 'part' => 'A', 'link' => $w1]);
	makeObject('2026.99.1B1', 'part_b_box', '[Metroid Prime] Keep Case', ['parent' => $p1, 'part' => 'B']);
	makeObject('2026.99.1C1', 'part_c_manual', '[Metroid Prime] Instruction Booklet', ['parent' => $p1, 'part' => 'C']);
	$a = MarlaIpJustification::auditWork($w1);
	check($a['total_playable_copies'] === 1, 'One copy: release and its disc are not counted twice');
	check(count($a['physical_holdings']) === 1 && $a['physical_holdings'][0]['idno'] === '2026.99.1A1', 'Only the disc is counted');
	check(($a['physical_holdings'][0]['platform'] ?? '') === $gcName, "The disc takes its release's platform ({$gcName})");

	echo "--- 2. Two-disc release, pooled across donations ---\n";
	$w2 = makeWork('t_test_re2', 'Resident Evil 2 (Test Work)');
	$p2 = makeObject('2026.99.2', 'game_release', 'Resident Evil 2 (Donor A)', ['platform' => $ps, 'link' => $w2, 'count' => 2]);
	makeObject('2026.99.2A1', 'part_a_content', '[Resident Evil 2] Disc 1 (Leon)', ['parent' => $p2, 'part' => 'A', 'seq' => 1, 'role' => 'Disc 1', 'crc' => 'ABCD1234']);
	$a = MarlaIpJustification::auditWork($w2);
	check($a['total_playable_copies'] === 0, 'Disc 1 of 2 alone is not a copy');
	check(count($a['issues']) === 1 && strpos($a['issues'][0], 'disc 2 of 2 is missing') !== false, 'Reports the missing disc: ' . join('; ', $a['issues']));
	$p3 = makeObject('2026.99.3', 'game_release', 'Resident Evil 2 (Donor B)', ['platform' => $ps, 'link' => $w2]);
	makeObject('2026.99.3A1', 'part_a_content', '[Resident Evil 2] Disc 2 (Claire)', ['parent' => $p3, 'part' => 'A', 'seq' => 1, 'role' => 'Disc 2']);
	$a = MarlaIpJustification::auditWork($w2);
	check($a['total_playable_copies'] === 1 && !$a['issues'], 'Disc 1 from one donation and Disc 2 from another make one copy');

	echo "--- 3. Copies per platform ---\n";
	makeObject('2026.99.5', 'game_release', 'Resident Evil 2 (N64)', ['platform' => $n64, 'link' => $w2]);
	$a = MarlaIpJustification::auditWork($w2);
	check($a['total_playable_copies'] === 2, 'PlayStation set + N64 cartridge = 2 copies');
	check(platformRow($a, $psName)['required_parts'] === 2 && platformRow($a, $n64Name)['required_parts'] === 1, 'The two-disc rule applies to PlayStation only');

	echo "--- 4. Unnumbered disc fills the gap ---\n";
	$w4 = makeWork('t_test_kotor', 'Knights (Test Work)');
	$p6 = makeObject('2026.99.6', 'game_release', 'Knights (PC)', ['platform' => $win, 'link' => $w4]);
	makeObject('2026.99.6A1', 'part_a_content', '[Knights] Disc 2', ['parent' => $p6, 'part' => 'A', 'seq' => 1, 'role' => 'Disc 2']);
	makeObject('2026.99.6A2', 'part_a_content', '[Knights] Disc 3', ['parent' => $p6, 'part' => 'A', 'seq' => 2, 'role' => 'Disc 3']);
	makeObject('2026.99.6A3', 'part_a_content', '[Knights] Play Disc', ['parent' => $p6, 'part' => 'A', 'seq' => 3, 'role' => 'Primary Media']);
	$a = MarlaIpJustification::auditWork($w4);
	check($a['total_playable_copies'] === 1 && !$a['issues'], 'Disc 2, Disc 3 and a Play Disc are one full set of three (' . join('; ', $a['issues']) . ')');

	echo "--- 5. Pack-in disc in a console bundle ---\n";
	$w5 = makeWork('t_test_wii_sports', 'Wii Sports (Test Work)');
	$p4 = makeObject('2026.99.4', 'hardware_console', 'Wii Console Bundle');
	makeObject('2026.99.4A1', 'part_a_content', 'Wii Console System (White)', ['parent' => $p4, 'part' => 'A']);
	makeObject('2026.99.4A2', 'part_a_content', 'Wii Sports Game Disc (Pack-In)', ['parent' => $p4, 'part' => 'A', 'link' => $w5]);
	makeObject('2026.99.4B1', 'part_b_box', 'Wii Console Packaging Box', ['parent' => $p4, 'part' => 'B']);
	$a = MarlaIpJustification::auditWork($w5);
	check($a['total_playable_copies'] === 1 && $a['physical_holdings'][0]['idno'] === '2026.99.4A2', 'Only the pack-in disc counts');

	echo "--- 6. Installs on stations ---\n";
	$s1 = makeObject('2026.99.7', 'lab_equipment', 'Test PlayStation kiosk', ['platform' => $ps, 'installs' => [
		['install_work' => $w2, 'install_path' => 'PSX/RE2/re2.cue', 'install_crc32' => 'abcd1234'],
	]]);
	$a = MarlaIpJustification::auditWork($w2);
	check(count($a['installs']) === 1 && $a['installs'][0]['platform'] === $psName, "Install with no platform takes the station's ({$psName})");
	check($a['installs'][0]['backed'] && $a['installs'][0]['matches_dump'], 'Backed, and the checksum matches the lab\'s dump of disc 1');
	check(!$a['warnings'], 'No warnings with one install per copy');

	$s2 = makeObject('2026.99.8', 'lab_equipment', 'Test second PlayStation kiosk', ['platform' => $ps, 'installs' => [
		['install_work' => $w2, 'install_path' => 'RE2.chd'],
		['install_work' => $w1, 'install_platform' => $gc, 'install_path' => 'GC/metroid.iso'],
	]]);
	$a = MarlaIpJustification::auditWork($w2);
	check(platformRow($a, $psName)['installs'] === 2, 'Two PlayStation installs');
	check(count(array_filter($a['installs'], function ($i) { return !$i['backed']; })) === 1, 'Only one of them is backed: the lab has one PlayStation copy');
	check(count($a['warnings']) === 1 && strpos($a['warnings'][0], 'only 1 complete') !== false, 'Warns: ' . join('; ', $a['warnings']));

	makeObject('2026.99.9', 'hardware_peripheral', 'Test N64 flash cart', ['platform' => $n64, 'installs' => [['install_work' => $w2, 'install_path' => 'N64/re2.z64']]]);
	$a = MarlaIpJustification::auditWork($w2);
	$n64_in = array_values(array_filter($a['installs'], function ($i) use ($n64Name) { return $i['platform'] === $n64Name; }));
	check(count($n64_in) === 1 && $n64_in[0]['backed'] && !$n64_in[0]['matches_dump'], 'The N64 install is backed by the N64 cartridge, matched by title');

	$st = MarlaIpJustification::auditStation(new ca_objects($s2));
	check(count($st) === 2, 'Station view lists both games on the second kiosk');
	$metroid = array_values(array_filter($st, function ($r) use ($w1) { return $r['work_id'] === $w1; }));
	check($metroid && $metroid[0]['backed'] && $metroid[0]['platform'] === $gcName, 'Metroid Prime on the kiosk is backed by the GameCube copy (install platform overrides the station)');

	$w6 = makeWork('t_test_unowned', 'Unowned Game (Test Work)');
	makeObject('2026.99.10', 'lab_equipment', 'Test PC kiosk', ['platform' => $win, 'installs' => [['install_work' => $w6, 'install_path' => 'C:/Games/unowned.exe']]]);
	$a = MarlaIpJustification::auditWork($w6);
	check($a['total_playable_copies'] === 0 && count($a['installs']) === 1 && !$a['installs'][0]['backed'], 'A game with no copy installed on a station is not backed');
	check(count($a['warnings']) === 1 && strpos($a['warnings'][0], 'no complete') !== false, 'Warns: ' . join('; ', $a['warnings']));

} catch (Throwable $e) {
	$failures++;
	echo "ERROR: " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n";
} finally {
	echo "\nCleaning up test records...\n";
	foreach (array_reverse($created_objects) as $oid) {
		$db->query("DELETE FROM ca_objects_x_occurrences WHERE object_id = ?", [(int)$oid]);
		$t = new ca_objects($oid);
		if ($t->getPrimaryKey()) { $t->setMode(ACCESS_WRITE); $t->delete(true, ['hard' => true]); }
	}
	foreach ($created_occurrences as $wid) {
		$db->query("DELETE FROM ca_objects_x_occurrences WHERE occurrence_id = ?", [(int)$wid]);
		$t = new ca_occurrences($wid);
		if ($t->getPrimaryKey()) { $t->setMode(ACCESS_WRITE); $t->delete(true, ['hard' => true]); }
	}
	$left = (int)$db->query("SELECT COUNT(*) c FROM ca_objects WHERE idno LIKE '2026.99.%' AND deleted = 0")->getAllFieldValues('c')[0]
		+ (int)$db->query("SELECT COUNT(*) c FROM ca_occurrences WHERE idno LIKE 't\\_test\\_%' AND deleted = 0")->getAllFieldValues('c')[0];
	echo "Deleted " . count($created_objects) . " objects and " . count($created_occurrences) . " Works by ID; test records left: {$left}\n";
	echo $failures ? "\n{$failures} CHECK(S) FAILED\n" : "\nALL CHECKS PASSED\n";
	exit($failures ? 1 : 0);
}
