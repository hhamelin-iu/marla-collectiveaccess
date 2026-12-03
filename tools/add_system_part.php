<?php
/**
 * Give an artifact that plays games built in (a plug-and-play or "mini" console such as the
 * Super NES Classic) the same shape as a compilation disc: a content part (A1, "[Name] System")
 * that carries the games, so IP Justification counts each built-in game as a copy.
 *
 *   podman cp tools/add_system_part.php marla-ca-web:/tmp/
 *   podman exec -u www-data marla-ca-web php /tmp/add_system_part.php <parent object_id> [--apply]
 *
 * The part copies the parent's platform, classifications, condition and label status, like the
 * other system parts. The parent's "contains" links to Works move onto the part (same relation
 * rows, so their order is kept). Dry run by default. Prints one JSON line per change, which
 * tools/log_changes.py appends to logs/internal_data_changes.csv.
 */
require_once('/var/www/html/setup.php');

$parent_id = (int)($argv[1] ?? 0);
$apply = in_array('--apply', $argv, true);
$t_parent = new ca_objects($parent_id);
if (!$parent_id || !$t_parent->getPrimaryKey() || $t_parent->get('ca_objects.deleted')) { fwrite(STDERR, "No artifact {$parent_id}\n"); exit(1); }
if ($t_parent->get('ca_objects.parent_id')) { fwrite(STDERR, "{$parent_id} is itself a part\n"); exit(1); }

$o_db = new Db();
$reason = 'Built-in games belong to the system part, as on a compilation disc, so IP Justification counts them';
$log = function ($table, $row, $field, $before, $after) use ($reason) {
	print json_encode(['change_id' => 'SYS-PART', 'table' => $table, 'row_id' => $row, 'field' => $field, 'value_source' => 'internal', 'before' => $before, 'after' => $after, 'reason' => $reason]) . "\n";
};

// An existing content part is reused
$part_id = null;
$qr = $o_db->query("SELECT o.object_id FROM ca_objects o JOIN ca_list_items li ON li.item_id = o.type_id AND li.idno = 'part_a_content' WHERE o.parent_id = ? AND o.deleted = 0 ORDER BY o.idno LIMIT 1", [$parent_id]);
if ($qr->nextRow()) { $part_id = (int)$qr->get('object_id'); }

$parent_name = (string)$t_parent->get('ca_objects.preferred_labels.name');
$short = trim(preg_replace('/\s*\([^)]*\)\s*$/', '', $parent_name));
$idno = $t_parent->get('ca_objects.idno') . 'A1';
$name = "[{$short}] System";

if (!$part_id) {
	$created = "part_a_content {$idno} '{$name}' under {$t_parent->get('ca_objects.idno')}";
	if (!$apply) { $log('ca_objects', "(new) {$idno}", 'created', '', $created); }
	if ($apply) {
		$t = new ca_objects();
		$t->setMode(ACCESS_WRITE);
		$t->set([
			'type_id' => 'part_a_content', 'idno' => $idno, 'parent_id' => $parent_id,
			'lot_id' => $t_parent->get('ca_objects.lot_id'), 'source_id' => $t_parent->get('ca_objects.source_id'),
			'access' => $t_parent->get('ca_objects.access'), 'status' => 0,
		]);
		$locale = ca_locales::getDefaultCataloguingLocaleID();
		$t->addAttribute(['part_sequence' => 1, 'locale_id' => $locale, 'value_source' => 'internal'], 'part_sequence', null);
		$t->addAttribute(['part_code' => 'A', 'locale_id' => $locale, 'value_source' => 'internal'], 'part_code', null);
		$t->addAttribute(['media_role' => 'Primary Media', 'locale_id' => $locale, 'value_source' => 'internal'], 'media_role', null);
		foreach (['platform', 'marla_classification', 'condition_grade', 'tagged_flag'] as $el) {
			// List item IDs straight from the parent's values (get() with idsOnly gives some lists' item values, e.g. 0 for No)
			$qv = $o_db->query("
				SELECT v.item_id FROM ca_attributes a JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id
				JOIN ca_metadata_elements me ON me.element_id = a.element_id AND me.element_code = ?
				WHERE a.table_num = 57 AND a.row_id = ? AND v.item_id IS NOT NULL ORDER BY a.attribute_id", [$el, $parent_id]);
			while ($qv->nextRow()) {
				$t->addAttribute([$el => (int)$qv->get('item_id'), 'locale_id' => $locale, 'value_source' => 'internal'], $el, null);
			}
		}
		$t->insert();
		if ($t->numErrors()) { fwrite(STDERR, join('; ', $t->getErrors()) . "\n"); exit(1); }
		$t->addLabel(['name' => $name], $locale, null, true);
		if ($t->numErrors()) { fwrite(STDERR, join('; ', $t->getErrors()) . "\n"); exit(1); }
		$part_id = (int)$t->getPrimaryKey();
		$log('ca_objects', $part_id, 'created', '', $created);
	}
}

// Move the parent's "contains" Work links onto the part
$qr = $o_db->query("
	SELECT x.relation_id, x.occurrence_id FROM ca_objects_x_occurrences x
	JOIN ca_relationship_types rt ON rt.type_id = x.type_id AND rt.type_code = 'contains_ip'
	WHERE x.object_id = ? ORDER BY x.`rank`, x.relation_id", [$parent_id]);
$moved = 0;
while ($qr->nextRow()) {
	$rel = (int)$qr->get('relation_id'); $occ = (int)$qr->get('occurrence_id');
	$dup = $part_id ? $o_db->query("SELECT 1 FROM ca_objects_x_occurrences WHERE object_id = ? AND occurrence_id = ?", [$part_id, $occ])->nextRow() : false;
	$log('ca_objects_x_occurrences', $rel, 'object_id', "object {$parent_id} -> work {$occ}", $dup ? 'removed (part already linked)' : "object " . ($part_id ?: "(new) {$idno}") . " -> work {$occ}");
	if (!$apply) { $moved++; continue; }
	$t_rel = new ca_objects_x_occurrences($rel);
	$t_rel->setMode(ACCESS_WRITE);
	if ($dup) { $t_rel->delete(); } else { $t_rel->set('object_id', $part_id); $t_rel->update(); }
	if ($t_rel->numErrors()) { fwrite(STDERR, "relation {$rel}: " . join('; ', $t_rel->getErrors()) . "\n"); exit(1); }
	$moved++;
}
fwrite(STDERR, ($apply ? 'Applied' : 'Dry run') . ": part " . ($part_id ?: "(new) {$idno}") . ", {$moved} Work links\n");
if ($apply && $part_id) {
	$si = new SearchIndexer();
	foreach ([$parent_id, $part_id] as $id) { $t = new ca_objects($id); $si->indexRow(57, $id, $t->getFieldValuesArray(), true); }
}
