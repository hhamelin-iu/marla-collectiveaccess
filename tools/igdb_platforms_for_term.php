<?php
// Read-only: for every Work with a given marla_platforms term (default 229: code PC, label Windows),
// ask IGDB which platforms the game came out on. Prints JSON {occurrence_id: {igdb_id, platforms: [IGDB ids]}}.
//   podman cp tools/igdb_platforms_for_term.php marla-ca-web:/tmp/ && podman exec -u www-data marla-ca-web php /tmp/igdb_platforms_for_term.php 229 > evidence.json
require_once('/var/www/html/setup.php');
require_once('/var/www/html/app/plugins/marlaIntake/lib/MarlaGameSources.php');

$db = new Db();
$qr = $db->query("
	SELECT DISTINCT a.row_id, v2.value_longtext1 igdb
	FROM ca_attribute_values v JOIN ca_attributes a ON a.attribute_id = v.attribute_id
	JOIN ca_occurrences o ON o.occurrence_id = a.row_id AND o.deleted = 0
	JOIN ca_attributes a2 ON a2.table_num = 67 AND a2.row_id = a.row_id
	JOIN ca_attribute_values v2 ON v2.attribute_id = a2.attribute_id
	JOIN ca_metadata_elements me ON me.element_id = v2.element_id AND me.element_code = 'igdb_id'
	WHERE v.item_id = ? AND a.table_num = 67", [(int)($argv[1] ?? 229)]);
$by_igdb = [];
while ($qr->nextRow()) {
	$i = (int)trim($qr->get('igdb'));
	if ($i > 0) { $by_igdb[$i][] = (int)$qr->get('row_id'); }
}
$src = new MarlaGameSources('/var/www/html/app/plugins/marlaIntake/conf/igdb_platform_map.json');
$call = Closure::bind(function ($ep, $body) { return $this->igdb($ep, $body); }, $src, MarlaGameSources::class);
$out = [];
foreach (array_chunk(array_keys($by_igdb), 400) as $chunk) {
	$res = $call('games', 'fields id,platforms; where id = (' . join(',', $chunk) . '); limit 500;');
	foreach ($res as $g) {
		foreach ($by_igdb[$g['id']] ?? [] as $occ) {
			$out[$occ] = ['igdb_id' => $g['id'], 'platforms' => $g['platforms'] ?? []];
		}
	}
	usleep(300000);
}
fwrite(STDERR, count($by_igdb) . " IGDB ids, " . count($out) . " works answered\n");
print json_encode($out);
