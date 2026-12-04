<?php
/**
 * 2026-12-03: Works get a kind.
 *
 * Runs inside marla-ca-web:   php setup_work_kinds.php            (dry run)
 *                             php setup_work_kinds.php --apply
 * Idempotent. Adds types, fields and a relationship type; never deletes.
 *
 * A Work is the abstract thing; Artifacts are the copies on the shelf. The Work layer holds two
 * kinds of abstract thing, both recognised by established standards:
 *
 *  - Creative content, listed publicly as Playable Works: Video game, Compilation or bundle,
 *    Tabletop game, Book or publication, Film or video, Audio. (The Work of IFLA LRM / FRBR, which
 *    the UW GAMER Group's Video Game Metadata Schema builds on.)
 *  - Manufactured models: Hardware or system, Accessory, Merchandise. (CIDOC CRM's E99 Product
 *    Type: the model a series of objects is made to, e.g. "Nintendo Switch - OLED Model". Colour
 *    and special editions are variants, recorded on each copy's Edition / Variant.)
 *
 * The existing type software_ip is the Video game kind (compilations may only contain it). The new
 * kinds get the same fields as software_ip. An artifact links to content with "contains" (it is a
 * copy of it) and to a model with "is an example of".
 */
define('__CA_APP_MODE__', 'CLI');
require_once(file_exists(__DIR__ . '/setup.php') ? __DIR__ . '/setup.php' : '/var/www/html/setup.php');

$apply = in_array('--apply', $argv, true);
$locale_id = ca_locales::getDefaultCataloguingLocaleID() ?: 1;
echo $apply ? "APPLY\n" : "DRY RUN (add --apply to change anything)\n";
function say($m) { echo "  - $m\n"; }
$db = new Db();

const CONTENT_KINDS = [
	'software_ip'      => ['Video game', 'Video games', 10],
	'software_package' => ['Compilation or bundle', 'Compilations and bundles', 20],
	'tabletop_work'    => ['Tabletop game', 'Tabletop games', 30],
	'publication_work' => ['Book or publication', 'Books and publications', 40],
	'film_work'        => ['Film or video', 'Films and video', 50],
	'audio_work'       => ['Audio', 'Audio', 60],
];
const PRODUCT_KINDS = [
	'hardware_product'  => ['Hardware or system', 'Hardware and systems', 70],
	'accessory_product' => ['Accessory', 'Accessories', 80],
	'merch_product'     => ['Merchandise', 'Merchandise', 90],
];

// ---- 1. The kinds (occurrence types) ------------------------------------------------------------
$t_list = new ca_lists();
if (!$t_list->load(['list_code' => 'occurrence_types'])) { fwrite(STDERR, "ERROR: occurrence_types list not found\n"); exit(1); }
$list_id = (int)$t_list->getPrimaryKey();
foreach (CONTENT_KINDS + PRODUCT_KINDS as $idno => [$sing, $plur, $rank]) {
	$item_id = (int)caGetListItemID('occurrence_types', $idno);
	if (!$item_id) {
		say("add Work kind {$idno} ({$sing})");
		if (!$apply) { continue; }
		$t_list->setMode(ACCESS_WRITE);
		$t_item = $t_list->addItem($idno, true, false, null, null, $idno, '', 4, 1, $rank);
		if (!$t_item) { fwrite(STDERR, "ERROR adding {$idno}: " . join('; ', $t_list->getErrors()) . "\n"); exit(1); }
		$t_item->setMode(ACCESS_WRITE);
		$t_item->addLabel(['name_singular' => $sing, 'name_plural' => $plur], $locale_id, null, true);
		continue;
	}
	$t_item = new ca_list_items($item_id);
	if ($t_item->get('ca_list_items.preferred_labels.name_singular') !== $sing || (int)$t_item->get('rank') !== $rank) {
		say("label Work kind {$idno} \"{$sing}\" (rank {$rank})");
		if ($apply) {
			$t_item->setMode(ACCESS_WRITE);
			$t_item->set('rank', $rank); $t_item->update();
			$t_item->replaceLabel(['name_singular' => $sing, 'name_plural' => $plur], $locale_id, null, true);
		}
	}
}

// ---- 2. Every kind gets the fields a Video game Work has ----------------------------------------
$src_type = (int)caGetListItemID('occurrence_types', 'software_ip');
$qr = $db->query("SELECT element_id, settings, include_subtypes, `rank` FROM ca_metadata_type_restrictions WHERE table_num = 67 AND type_id = ?", [$src_type]);
$model = [];
while ($qr->nextRow()) { $model[] = $qr->getRow(); }
foreach (array_keys(CONTENT_KINDS + PRODUCT_KINDS) as $idno) {
	if ($idno === 'software_ip') { continue; }
	$tid = (int)caGetListItemID('occurrence_types', $idno);
	if (!$tid && $apply) { fwrite(STDERR, "ERROR: {$idno} missing\n"); exit(1); }
	$have = [];
	if ($tid) {
		$qh = $db->query("SELECT element_id FROM ca_metadata_type_restrictions WHERE table_num = 67 AND type_id = ?", [$tid]);
		while ($qh->nextRow()) { $have[(int)$qh->get('element_id')] = true; }
	}
	$missing = array_filter($model, function ($r) use ($have) { return !isset($have[(int)$r['element_id']]); });
	if (!$missing) { continue; }
	say("give {$idno} the " . count($missing) . " Work fields it lacks");
	if (!$apply) { continue; }
	foreach ($missing as $r) {
		$db->query("INSERT INTO ca_metadata_type_restrictions (table_num, type_id, element_id, settings, include_subtypes, `rank`) VALUES (67, ?, ?, ?, ?, ?)",
			[$tid, $r['element_id'], $r['settings'], $r['include_subtypes'], $r['rank']]);
	}
}

// ---- 3. "is an example of": an artifact and the model it was made to -----------------------------
$rel_table = Datamodel::getTableNum('ca_objects_x_occurrences');
$qr = $db->query("SELECT type_id FROM ca_relationship_types WHERE table_num = ? AND type_code = 'example_of'", [$rel_table]);
if (!$qr->nextRow()) {
	say("add relationship type example_of (artifact is an example of a model)");
	if ($apply) {
		$qroot = $db->query("SELECT type_id FROM ca_relationship_types WHERE table_num = ? AND parent_id IS NULL", [$rel_table]);
		$root = $qroot->nextRow() ? (int)$qroot->get('type_id') : null;
		$t_rel = new ca_relationship_types();
		$t_rel->setMode(ACCESS_WRITE);
		$t_rel->set(['parent_id' => $root, 'table_num' => $rel_table, 'type_code' => 'example_of', 'rank' => 20, 'is_default' => 0,
			'include_subtypes_left' => 0, 'include_subtypes_right' => 0]);
		$t_rel->insert();
		if ($t_rel->numErrors()) { fwrite(STDERR, "ERROR: " . join('; ', $t_rel->getErrors()) . "\n"); exit(1); }
		$t_rel->addLabel(['typename' => 'is an example of', 'typename_reverse' => 'has example in the collection'], $locale_id, null, true);
	}
}

if ($apply) { CompositeCache::flush(); }
echo "Done.\n";
