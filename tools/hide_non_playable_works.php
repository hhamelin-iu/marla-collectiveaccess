<?php
/**
 * Take Works off the public site that the lab holds only on things that aren't releases (consoles,
 * accessories, merchandise, print): they aren't Playable Works. The rule is in the marlaIntake
 * plugin (lib/MarlaWorkVisibility.php), whose save hook keeps it true from then on.
 *
 *   podman cp tools/hide_non_playable_works.php marla-ca-web:/tmp/
 *   podman exec -u www-data marla-ca-web php /tmp/hide_non_playable_works.php            (dry run)
 *   podman exec -u www-data marla-ca-web php /tmp/hide_non_playable_works.php --apply | python3 tools/log_changes.py
 */
require_once('/var/www/html/setup.php');
require_once('/var/www/html/app/plugins/marlaIntake/lib/MarlaWorkVisibility.php');

$apply = in_array('--apply', $argv, true);
$works = $apply ? MarlaWorkVisibility::hideNonPlayable() : MarlaWorkVisibility::toHide();
foreach ($works as $id => $title) {
	print json_encode(['change_id' => 'WORK-PUBLIC', 'table' => 'ca_occurrences', 'row_id' => $id, 'field' => 'access',
		'value_source' => 'internal', 'before' => '1 (public)', 'after' => '0 (not public)',
		'reason' => "Not a playable work: held only on items that aren't releases ({$title})"]) . "\n";
}
fwrite(STDERR, ($apply ? 'Hid ' : 'Would hide ') . count($works) . " Works\n");
if ($apply && $works) {
	$si = new SearchIndexer();
	$t = new ca_occurrences();
	foreach (array_keys($works) as $id) { if ($t->load($id)) { $si->indexRow(67, $id, $t->getFieldValuesArray(), true); } }
	CompositeCache::flush();
}
