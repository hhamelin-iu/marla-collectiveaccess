<?php
/**
 * Reindex chosen records for search (caUtils rebuild-search-index can't read the DB password
 * in these containers, and rebuilding a whole table is slow on the Pi).
 *
 *   podman cp tools/reindex_rows.php marla-ca-web:/tmp/reindex_rows.php
 *   podman exec -u www-data marla-ca-web php /tmp/reindex_rows.php ca_occurrences 12,34,56
 *   podman exec marla-ca-web rm /tmp/reindex_rows.php
 *
 * Pass "-" as the ID list to read IDs (comma or whitespace separated) from stdin.
 */
require_once('/var/www/html/setup.php');
require_once(__CA_LIB_DIR__ . '/Search/SearchIndexer.php');

$table = $argv[1] ?? '';
$list = $argv[2] ?? '';
if (!in_array($table, ['ca_objects', 'ca_occurrences', 'ca_entities', 'ca_collections', 'ca_storage_locations'], true) || $list === '') {
	fwrite(STDERR, "Usage: php reindex_rows.php <table> <id,id,...|->\n");
	exit(1);
}
if ($list === '-') { $list = stream_get_contents(STDIN); }
$ids = array_values(array_unique(array_filter(array_map('intval', preg_split('/[\s,]+/', $list)))));

$indexer = new SearchIndexer();
$t = Datamodel::getInstance($table, true);
$n = 0;
foreach ($ids as $id) {
	if (!$t->load($id)) { fwrite(STDERR, "No {$table} {$id}\n"); continue; }
	$indexer->indexRow($t->tableNum(), $id, $t->getFieldValuesArray(), true);
	$n++;
}
print "Reindexed {$n} of " . count($ids) . " {$table}\n";
