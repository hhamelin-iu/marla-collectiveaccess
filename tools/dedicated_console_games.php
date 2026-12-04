<?php
/**
 * 2026-12-03: built-in games for the lab's dedicated consoles and handhelds (the Super NES
 * Classic treatment). Run tools/add_system_part.php on each parent first so it has a System part
 * (A1); this script gives that part the game it plays, linked "contains".
 *
 *   podman cp tools/dedicated_console_games.php marla-ca-web:/tmp/
 *   podman exec -u www-data marla-ca-web php /tmp/dedicated_console_games.php [--apply] | python3 tools/log_changes.py
 *
 * Following MobyGames' practice for first-generation dedicated consoles, a console's built-in
 * program is one Video game Work (e.g. "Odyssey 300"), and its variants (Tennis, Hockey, Smash)
 * are listed in the description. The variants are chip presets (General Instrument AY-3-8500 and
 * similar), never published as separate games, so one Work per variant would only add generic
 * "Tennis" records. Where the source can't be confirmed from the catalog record, the Work gets
 * its title only and the artifact is set to Needs Reviewed for someone to read the device's label.
 * Change id DEDICATED-GAMES.
 */
define('__CA_APP_MODE__', 'CLI');
require_once('/var/www/html/setup.php');
require_once('/var/www/html/app/plugins/marlaIntake/marlaIntakePlugin.php');

$apply = in_array('--apply', $argv, true);
$loc = ca_locales::getDefaultCataloguingLocaleID() ?: 1;
$db = new Db();
fwrite(STDERR, $apply ? "APPLY\n" : "DRY RUN (add --apply)\n");
function logc($t, $r, $f, $b, $a, $why) {
	echo json_encode(['change_id' => 'DEDICATED-GAMES', 'table' => $t, 'row_id' => $r, 'field' => $f, 'value_source' => 'internal', 'before' => (string)$b, 'after' => (string)$a, 'reason' => $why]) . "\n";
}

// parent artifact => game Work. moby: MobyGames game id; review: why the artifact needs a look.
const GAMES = [
	982 => ['title' => 'Telstar', 'year' => '1976', 'publisher' => 'Coleco', 'moby' => '86552', 'url' => 'https://www.mobygames.com/game/86552/telstar/',
		'desc' => 'Built-in game program of the Coleco Telstar (model 6040), on the General Instrument AY-3-8500 chip: three Pong variants, Tennis, Hockey and Handball, for two players on dials fixed to the console.'],
	984 => ['title' => 'Telstar Alpha', 'year' => '1977', 'publisher' => 'Coleco', 'moby' => '86574', 'url' => 'https://www.mobygames.com/game/86574/telstar-alpha/',
		'desc' => 'Built-in game program of the Coleco Telstar Alpha (model 6030), on the General Instrument AY-3-8500 chip: four Pong variants, Tennis, Hockey, Handball and Jai-Alai (also called Squash).'],
	1213 => ['title' => 'Odyssey 300', 'year' => '1976', 'publisher' => 'Magnavox', 'moby' => '86660', 'url' => 'https://www.mobygames.com/game/86660/',
		'desc' => 'Built-in game program of the Magnavox Odyssey 300, on the General Instrument AY-3-8500 chip: three Pong variants, Tennis, Hockey and Smash (squash), with Novice, Intermediate and Expert skill levels and on-screen scoring.'],
	1212 => ['title' => 'Odyssey 500', 'year' => '1976', 'publisher' => 'Magnavox', 'moby' => '86670', 'url' => 'https://www.mobygames.com/game/86670/odyssey-500/',
		'desc' => 'Built-in game program of the Magnavox Odyssey 500 (model 7520), the first Odyssey in colour, with player figures in place of paddles: Tennis, Hockey, Smash (squash) and Soccer (the Smash players on the Hockey field).'],
	1109 => ['title' => 'Electronic Football', 'publisher' => 'Tiger Electronics',
		'review' => 'Dedicated game: record the model number and year from the label so the game Work can be matched (MobyGames lists a 1987 Tiger "Electronic Football", 205747; Tiger made several football handhelds).'],
	1110 => ['title' => 'Klondike Solitaire',
		'review' => 'Dedicated game: record the maker, model number and year from the device so its game Work can be completed.'],
	1211 => ['review' => 'Zanussi Ping-O-Tronic: record the model number (e.g. PP-5) from the label. The models have different built-in games, so the game Work waits for it.'],
];

foreach (GAMES as $parent => $g) {
	$qr = $db->query("SELECT o.object_id FROM ca_objects o JOIN ca_list_items t ON t.item_id = o.type_id AND t.idno = 'part_a_content' WHERE o.parent_id = ? AND o.deleted = 0 ORDER BY o.idno LIMIT 1", [$parent]);
	$part = $qr->nextRow() ? (int)$qr->get('object_id') : 0;
	if (!$part && $apply) { fwrite(STDERR, "ERROR: artifact {$parent} has no System part; run add_system_part.php first\n"); exit(1); }

	if (!empty($g['title'])) {
		$why = "built-in game of a dedicated console (artifact {$parent})" . (!empty($g['moby']) ? "; MobyGames {$g['moby']}" : '');
		$wid = 0;
		if (!empty($g['moby'])) {
			$qw = $db->query("SELECT a.row_id FROM ca_attributes a JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id JOIN ca_metadata_elements me ON me.element_id = a.element_id AND me.element_code = 'mobygames_id'
				JOIN ca_occurrences w ON w.occurrence_id = a.row_id AND w.deleted = 0 WHERE a.table_num = 67 AND v.value_longtext1 = ?", [$g['moby']]);
			if ($qw->nextRow()) { $wid = (int)$qw->get('row_id'); }
		}
		if (!$wid) {
			$wid = 'new';
			if ($apply) {
				$t = new ca_occurrences();
				$t->setMode(ACCESS_WRITE);
				$t->set(['type_id' => 'software_ip', 'idno' => marlaIntakePlugin::newWorkIdno(), 'access' => 1, 'status' => 0]);
				$plat = $db->query("SELECT v.item_id FROM ca_attributes a JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id WHERE a.table_num = 57 AND a.row_id = ? AND a.element_id = 27", [$parent]);
				while ($plat->nextRow()) { $t->addAttribute(['platform' => (int)$plat->get('item_id'), 'locale_id' => $loc], 'platform'); }
				foreach (['description' => 'desc', 'release_date' => 'year', 'mobygames_id' => 'moby', 'source_url' => 'url', 'publisher' => 'publisher'] as $el => $k) {
					if (!empty($g[$k])) { $t->addAttribute([$el => $g[$k], 'locale_id' => $loc], $el); }
				}
				$t->insert();
				if ($t->numErrors()) { fwrite(STDERR, "ERROR: " . join('; ', $t->getErrors()) . "\n"); exit(1); }
				$t->addLabel(['name' => $g['title']], $loc, null, true);
				$wid = (int)$t->getPrimaryKey();
				$db->query("UPDATE ca_attributes SET value_source = 'internal' WHERE table_num = 67 AND row_id = ?", [$wid]);
			}
			logc('ca_occurrences', $wid, 'created', '', "{$g['title']} (Video game)", $why);
		}
		$have = $part && is_int($wid) ? $db->query("SELECT 1 FROM ca_objects_x_occurrences WHERE object_id = ? AND occurrence_id = ?", [$part, $wid])->nextRow() : false;
		if (!$have) {
			logc('ca_objects', $part ?: "(System part of {$parent})", 'Work link', '', "contains work {$wid} ({$g['title']})", $why);
			if ($apply) { (new ca_objects($part))->addRelationship('ca_occurrences', $wid, 'contains_ip'); }
		}
	}
	if (!empty($g['review'])) {
		$st = (int)$db->query("SELECT status FROM ca_objects WHERE object_id = ?", [$parent])->getAllFieldValues('status')[0];
		if ($st !== 5) {
			logc('ca_objects', $parent, 'workflow status', $st, '5 (Needs Reviewed)', $g['review']);
			if ($apply) { $db->query("UPDATE ca_objects SET status = 5 WHERE object_id = ?", [$parent]); }
		}
	}
}
if ($apply) { CompositeCache::flush(); }
fwrite(STDERR, "Done.\n");
