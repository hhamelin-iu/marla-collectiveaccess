<?php
/**
 * 2026-11-05: simplify entity types.
 *
 * Runs inside marla-ca-web:   php simplify_entity_types.php          (dry run)
 *                             php simplify_entity_types.php --apply
 * Idempotent: safe to run again.
 *
 * Entity types become just "Individual" and "Organization". The two donor types are renamed (code and
 * label); the two unused ones (Game Developer / Publisher / Hardware Manufacturer, Author / Creator /
 * Illustrator) are removed, but only if no entity uses them. Entities keep the type they have.
 * The type never limited a field or a relationship in this catalog, so nothing else changes.
 * (Roles are handled by simplify_roles.php.)
 *
 * Prints one line per change so the run can be logged.
 */
define('__CA_APP_MODE__', 'CLI');
require_once(file_exists(__DIR__ . '/setup.php') ? __DIR__ . '/setup.php' : '/var/www/html/setup.php');

$apply = in_array('--apply', $argv, true);
$locale_id = ca_locales::getDefaultCataloguingLocaleID();
$db = new Db();
echo $apply ? "APPLY\n" : "DRY RUN (add --apply to change anything)\n";

function say($what) { echo "  - $what\n"; }

// ---- Entity types -------------------------------------------------------------------------
$renames = [
	'donor_individual' => ['idno' => 'individual', 'singular' => 'Individual', 'plural' => 'Individuals'],
	'donor_organization' => ['idno' => 'organization', 'singular' => 'Organization', 'plural' => 'Organizations'],
];
$remove = ['company_studio', 'person_creator'];

echo "Entity types:\n";
foreach ($renames as $old => $new) {
	$id = caGetListItemID('entity_types', $old);
	if (!$id) {
		say(caGetListItemID('entity_types', $new['idno']) ? "{$new['idno']}: already renamed" : "WARNING: neither {$old} nor {$new['idno']} found");
		continue;
	}
	say("{$old} -> {$new['idno']} \"{$new['singular']}\" (list item {$id})");
	if ($apply) {
		$t = new ca_list_items($id);
		$t->setMode(ACCESS_WRITE);
		$t->set(['idno' => $new['idno'], 'item_value' => $new['idno']]);
		$t->update();
		if (!$t->numErrors()) {
			$t->replaceLabel(['name_singular' => $new['singular'], 'name_plural' => $new['plural']], $locale_id, null, true);
		}
		if ($t->numErrors()) { echo "    ERROR: " . join('; ', $t->getErrors()) . "\n"; exit(1); }
	}
}
foreach ($remove as $code) {
	$id = caGetListItemID('entity_types', $code);
	if (!$id) { say("{$code}: already gone"); continue; }
	$qr = $db->query("SELECT count(*) n FROM ca_entities WHERE type_id = ? AND deleted = 0", [$id]);
	$qr->nextRow();
	$n = (int)$qr->get('n');
	if ($n > 0) { say("{$code}: KEPT, {$n} entities use it"); continue; }
	say("{$code}: removed (list item {$id}, 0 entities)");
	if ($apply) {
		$t = new ca_list_items($id);
		$t->setMode(ACCESS_WRITE);
		$t->delete(true, ['hard' => true]);
		if ($t->numErrors()) { echo "    ERROR: " . join('; ', $t->getErrors()) . "\n"; exit(1); }
	}
}

if ($apply) { CompositeCache::flush(); }
echo "Done.\n";
