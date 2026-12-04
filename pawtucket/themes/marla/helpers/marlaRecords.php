<?php
/**
 * MARLA record loaders for the public detail pages.
 *
 * This file only gathers data; the views in views/Details/ render it. Every lookup goes
 * through the CollectiveAccess model API with the visitor's access values, so records
 * that are not public never reach a page. There is no hand-written SQL here.
 *
 * Public-visibility policy (council decision, 2026-12):
 *   shown:  title, dates, credits, platforms, accession number, shelf/location
 *   hidden: condition grade and notes, serial numbers, label/tag status,
 *           ROM checksums and flashcart paths (preservation data stays in Providence)
 */

if (!function_exists('marlaAccessValues')) {

/** Access values the current visitor may see (public Pawtucket: "Accessible to Public"). */
function marlaAccessValues($po_request) : array {
	return caGetUserAccessValues($po_request) ?: [];
}

/**
 * Work kinds (occurrence types). Content kinds are what the public site calls Playable Works:
 * things people play, read, watch or listen to. Product kinds are manufactured models (a console,
 * a controller, a candy tin); they have their own browse section. Keep in step with
 * tools/setup_work_kinds.php and the restrictToTypes lists in conf/browse.conf and search.conf.
 */
define('MARLA_CONTENT_KINDS', ['software_ip', 'software_package', 'tabletop_work', 'publication_work', 'film_work', 'audio_work']);
define('MARLA_PRODUCT_KINDS', ['hardware_product', 'accessory_product', 'merch_product']);

/** type_ids for a list of Work kind codes (unknown codes are skipped). */
function marlaKindTypeIds(array $pa_codes) : array {
	return array_values(array_filter(array_map(function ($c) { return (int)caGetListItemID('occurrence_types', $c); }, $pa_codes)));
}

/**
 * Split a platform display string ("PC, Windows; DOS") into clean names.
 * Drops placeholder values left over from the spreadsheet era.
 */
function marlaPlatformNames($ps_value) : array {
	static $va_ignore = ['', 'none', 'n/a', 'print', 'multi-platform', 'multi platform', 'not set / none'];
	$va_out = [];
	foreach (preg_split('/\s*[;,]\s*/', (string)$ps_value) as $vs_name) {
		$vs_name = trim($vs_name);
		if (!in_array(strtolower($vs_name), $va_ignore, true)) { $va_out[$vs_name] = true; }
	}
	return array_keys($va_out);
}

/**
 * Where a copy is and what a visitor should do about it.
 * MRL-* codes are the playable arcade room (IT 420); everything else is storage.
 *
 * @return array{status:string, code:string, label:string}
 */
function marlaLocationInfo(array $pa_codes, array $pa_labels) : array {
	$vs_code = strtoupper(trim((string)($pa_codes[0] ?? '')));
	$vs_label = trim((string)join(' › ', array_filter($pa_labels)));
	if ($vs_code === '') { return ['status' => 'unknown', 'code' => '', 'label' => '']; }
	return [
		'status' => (strpos($vs_code, 'MRL') === 0) ? 'floor' : 'storage',
		'code' => $vs_code,
		'label' => $vs_label,
	];
}

/**
 * Compilations (package_contains_work) that hold a copy of a Work. Used on browse
 * cards for Works with no copies of their own; access-checked like everything here.
 *
 * @return array{packages:string[], platforms:string[]}
 */
function marlaCompilationHoldings(int $pn_occurrence_id, array $pa_access) : array {
	$va_out = ['packages' => [], 'platforms' => []];
	$t_work = new ca_occurrences($pn_occurrence_id);
	if (!$t_work->getPrimaryKey()) { return $va_out; }
	$va_ids = [];
	foreach ($t_work->getRelatedItems('ca_occurrences', ['restrict_to_relationship_types' => ['package_contains_work'], 'checkAccess' => $pa_access]) ?: [] as $va_r) {
		if ($va_r['direction'] === 'rtol') { $va_ids[] = (int)$va_r['occurrence_id']; }	// this Work is inside that package
	}
	if (!$va_ids) { return $va_out; }
	$va_plats = [];
	$qr = caMakeSearchResult('ca_occurrences', $va_ids);
	while ($qr->nextHit()) {
		if (!array_filter($qr->get('ca_objects.object_id', ['returnAsArray' => true, 'checkAccess' => $pa_access]) ?: [])) { continue; }
		$va_out['packages'][] = (string)$qr->get('ca_occurrences.preferred_labels');
		foreach (marlaPlatformNames($qr->get('ca_objects.platform', ['convertCodesToDisplayText' => true, 'delimiter' => ';', 'checkAccess' => $pa_access])) as $vs_p) { $va_plats[$vs_p] = true; }
	}
	$va_out['platforms'] = array_keys($va_plats);
	return $va_out;
}

/** Remove the "[Parent Title] " prefix component parts carry in their titles. */
function marlaPartTitle($ps_title) : string {
	return preg_match('/^\[.*?\]\s*(.*)$/', (string)$ps_title, $va_m) ? trim($va_m[1]) : (string)$ps_title;
}

/** "B - Containers (Boxes / Cases)" -> "Part B: Containers" */
function marlaPartTypeLabel($ps_code) : string {
	return preg_match('~^([A-F])\s*-\s*([^(/]+)~', (string)$ps_code, $va_m) ? 'Part ' . $va_m[1] . ': ' . trim($va_m[2]) : ((string)$ps_code ?: 'Part');
}

/** Year (first 4-digit 19xx/20xx) from a CA date display string. */
function marlaYear($ps_date) : string {
	return preg_match('/\b(19\d\d|20\d\d)\b/', (string)$ps_date, $va_m) ? $va_m[1] : '';
}

/**
 * Related entities of one or more relationship types, access-checked.
 * @return array<int, array{id:int, name:string, type:string}>
 */
function marlaRelatedEntities(BaseModel $t_item, array $pa_rel_types, array $pa_access) : array {
	$va_out = [];
	$va_rel = $t_item->getRelatedItems('ca_entities', ['restrict_to_relationship_types' => $pa_rel_types, 'checkAccess' => $pa_access]) ?: [];
	foreach ($va_rel as $va_r) {
		$vn_id = (int)$va_r['entity_id'];
		$vs_name = trim((string)($va_r['displayname'] ?? $va_r['label'] ?? ''));
		if ($vn_id && $vs_name !== '' && !isset($va_out[$vn_id])) {
			$va_out[$vn_id] = ['id' => $vn_id, 'name' => $vs_name, 'type' => (string)($va_r['relationship_typename'] ?? '')];
		}
	}
	usort($va_out, function ($a, $b) { return strcasecmp($a['name'], $b['name']); });
	return $va_out;
}

/**
 * Public copies (top-level artifacts) for a set of object ids. Component parts are rolled
 * up to their parent; parents that are not public are dropped.
 *
 * @return array<int, array> keyed by object_id
 */
function marlaLoadCopies(array $pa_object_ids, array $pa_access, $po_request) : array {
	$pa_object_ids = array_values(array_unique(array_filter(array_map('intval', $pa_object_ids))));
	if (!$pa_object_ids) { return []; }

	// Roll parts up to their parent item.
	$va_top_ids = [];
	$qr = caMakeSearchResult('ca_objects', $pa_object_ids);
	while ($qr && $qr->nextHit()) {
		$vn_parent = (int)$qr->get('ca_objects.parent_id');
		$va_top_ids[$vn_parent ?: (int)$qr->get('ca_objects.object_id')] = true;
	}

	$va_copies = [];
	$qr = caMakeSearchResult('ca_objects', array_keys($va_top_ids), ['sort' => 'ca_objects.idno']);
	while ($qr && $qr->nextHit()) {
		if ($pa_access && !in_array((int)$qr->get('ca_objects.access'), $pa_access)) { continue; }
		$vn_id = (int)$qr->get('ca_objects.object_id');

		$va_parts = [];
		$va_child_ids = $qr->get('ca_objects.children.object_id', ['returnAsArray' => true, 'checkAccess' => $pa_access]) ?: [];
		if ($va_child_ids) {
			$qr_parts = caMakeSearchResult('ca_objects', $va_child_ids, ['sort' => 'ca_objects.idno']);
			while ($qr_parts->nextHit()) {
				$vn_part_id = (int)$qr_parts->get('ca_objects.object_id');
				$va_parts[] = [
					'id' => $vn_part_id,
					'idno' => (string)$qr_parts->get('ca_objects.idno'),
					'name' => marlaPartTitle($qr_parts->get('ca_objects.preferred_labels')),
					'url' => caDetailUrl($po_request, 'ca_objects', $vn_part_id),
				];
			}
		}

		$va_copies[$vn_id] = [
			'id' => $vn_id,
			'idno' => (string)$qr->get('ca_objects.idno'),
			'title' => (string)$qr->get('ca_objects.preferred_labels'),
			'type_code' => (string)$qr->get('ca_objects.type_id', ['convertCodesToIdno' => true]),
			'platforms' => marlaPlatformNames($qr->get('ca_objects.platform', ['convertCodesToDisplayText' => true, 'delimiter' => ';'])),
			'location' => marlaLocationInfo(
				$qr->get('ca_storage_locations.idno', ['returnAsArray' => true]) ?: [],
				$qr->get('ca_storage_locations.preferred_labels', ['returnAsArray' => true]) ?: []
			),
			'publishers' => $qr->get('ca_entities.preferred_labels.displayname', ['restrictToRelationshipTypes' => ['publisher'], 'checkAccess' => $pa_access, 'returnAsArray' => true]) ?: [],
			'developers' => $qr->get('ca_entities.preferred_labels.displayname', ['restrictToRelationshipTypes' => ['developer'], 'checkAccess' => $pa_access, 'returnAsArray' => true]) ?: [],
			'parts' => $va_parts,
			'url' => caDetailUrl($po_request, 'ca_objects', $vn_id),
		];
	}
	return $va_copies;
}

/**
 * Availability summary across a set of copies.
 * @return array{status:string, owned:array<string,int>}  status: floor|storage|unknown|none
 */
function marlaAvailability(array $pa_copies) : array {
	// Only copies that play decide where it's playable: a guide or poster in the arcade room
	// doesn't make the game playable there. (A console counts only when it carries the game,
	// as the Super NES Classic does through its System part.)
	$va_playable = array_filter($pa_copies, function ($c) {
		return !in_array($c['type_code'] ?? '', ['publication_text', 'promotional_merch', 'hardware_peripheral', 'lab_equipment'], true);
	});
	if ($va_playable) { $pa_copies = $va_playable; }
	$va_owned = [];
	$va_status = [];
	foreach ($pa_copies as $va_copy) {
		$va_status[$va_copy['location']['status']] = true;
		foreach ($va_copy['platforms'] as $vs_p) { $va_owned[$vs_p] = ($va_owned[$vs_p] ?? 0) + 1; }
	}
	foreach (['floor', 'storage', 'unknown'] as $vs_s) {
		if (isset($va_status[$vs_s])) { return ['status' => $vs_s, 'owned' => $va_owned]; }
	}
	return ['status' => 'none', 'owned' => $va_owned];
}

/**
 * Everything the Work (ca_occurrences) detail page shows.
 */
function marlaWorkRecord(ca_occurrences $t_item, $po_request) : array {
	$va_access = marlaAccessValues($po_request);
	$vn_id = (int)$t_item->getPrimaryKey();

	// Compilations: "ltor" = this Work is the package; "rtol" = this Work is inside a package.
	$va_contains = [];
	$va_in_packages = [];
	$va_rel = $t_item->getRelatedItems('ca_occurrences', ['restrict_to_relationship_types' => ['package_contains_work'], 'checkAccess' => $va_access]) ?: [];
	foreach ($va_rel as $va_r) {
		$vn_rel_id = (int)$va_r['occurrence_id'];
		if ($va_r['direction'] === 'ltor') { $va_contains[$vn_rel_id] = $va_r; } else { $va_in_packages[$vn_rel_id] = $va_r; }
	}
	$fn_summarise = function (array $pa_rel) use ($va_access, $po_request) : array {
		$va_out = [];
		if (!$pa_rel) { return $va_out; }
		$qr = caMakeSearchResult('ca_occurrences', array_keys($pa_rel));
		while ($qr->nextHit()) {
			$vn_oid = (int)$qr->get('ca_occurrences.occurrence_id');
			$va_copies = marlaLoadCopies($qr->get('ca_objects.object_id', ['returnAsArray' => true, 'checkAccess' => $va_access]) ?: [], $va_access, $po_request);
			$va_out[] = [
				'id' => $vn_oid,
				'name' => (string)$qr->get('ca_occurrences.preferred_labels'),
				'platforms' => marlaPlatformNames($qr->get('ca_occurrences.platform', ['convertCodesToDisplayText' => true, 'delimiter' => ';'])),
				'developer' => join('; ', array_values(array_unique($qr->get('ca_entities.preferred_labels.displayname', ['restrictToRelationshipTypes' => ['developer', 'creator'], 'checkAccess' => $va_access, 'returnAsArray' => true]) ?: []))) ?: (string)$qr->get('ca_occurrences.developer'),
				'year' => marlaYear($qr->get('ca_occurrences.release_date')),
				'copies' => count($va_copies),
				'availability' => marlaAvailability($va_copies),
				'url' => caDetailUrl($po_request, 'ca_occurrences', $vn_oid),
			];
		}
		return $va_out;
	};

	$va_copies = marlaLoadCopies($t_item->get('ca_objects.object_id', ['returnAsArray' => true, 'checkAccess' => $va_access]) ?: [], $va_access, $po_request);
	$va_packages = $fn_summarise($va_in_packages);

	// Availability comes from this Work's own copies, or failing that from compilations that hold it.
	$va_avail = marlaAvailability($va_copies);
	$vb_via_package = false;
	if (!$va_copies) {
		$va_owning = array_values(array_filter($va_packages, function ($p) { return $p['copies'] > 0; }));
		if ($va_owning) {
			$vb_via_package = true;
			$va_rank = ['floor' => 0, 'storage' => 1, 'unknown' => 2, 'none' => 3];
			$va_avail = ['status' => 'none', 'owned' => []];
			foreach ($va_owning as $p) {
				if ($va_rank[$p['availability']['status']] < $va_rank[$va_avail['status']]) { $va_avail['status'] = $p['availability']['status']; }
				foreach ($p['availability']['owned'] as $vs_plat => $n) { $va_avail['owned'][$vs_plat] = ($va_avail['owned'][$vs_plat] ?? 0) + $n; }
			}
		}
	}

	// The kicker names the Work's kind (its type): Video game, Book or publication, Accessory...
	$vs_type_code = $t_item->getTypeCode();
	$vs_kind = ($vs_type_code === 'software_ip') ? 'Game' : (string)$t_item->getTypeName();
	$vb_product = in_array($vs_type_code, MARLA_PRODUCT_KINDS, true);
	$vs_kind_class = ($vs_type_code === 'software_ip') ? 'game' : (($vs_type_code === 'software_package') ? 'compilation' : ($vb_product ? 'product' : 'work'));

	$vs_description = (string)$t_item->get('ca_occurrences.description', ['convertLineBreaks' => false]);
	$vs_description = trim(preg_replace("/\n{3,}/", "\n\n", strip_tags(preg_replace(['/<br\s*\/?>/i', '/<\/?p\s*\/?>/i'], ["\n", "\n\n"], $vs_description))));

	$vs_release_date = (string)$t_item->get('ca_occurrences.release_date');
	$va_developers = marlaRelatedEntities($t_item, ['developer', 'creator'], $va_access);
	$va_publishers = marlaRelatedEntities($t_item, ['publisher'], $va_access);
	// Older Works still carry credits only as text; show those when no entity is linked.
	foreach (['developer' => &$va_developers, 'publisher' => &$va_publishers] as $vs_field => &$va_list) {
		if (!$va_list) {
			foreach (preg_split('/\s*[,;\/]\s*/', (string)$t_item->get("ca_occurrences.{$vs_field}")) as $vs_name) {
				if (trim($vs_name) !== '') { $va_list[] = ['id' => 0, 'name' => trim($vs_name), 'type' => '']; }
			}
		}
	}
	unset($va_list);

	return [
		'id' => $vn_id,
		'idno' => (string)$t_item->get('ca_occurrences.idno'),
		'title' => (string)$t_item->get('ca_occurrences.preferred_labels.name'),
		'kind' => $vs_kind,
		'kind_class' => $vs_kind_class,
		'is_product' => $vb_product,
		'platforms' => marlaPlatformNames($t_item->get('ca_occurrences.platform', ['convertCodesToDisplayText' => true, 'delimiter' => ';'])),
		'release_date' => $vs_release_date,
		'year' => marlaYear($vs_release_date),
		'edition' => (string)$t_item->get('ca_occurrences.edition_variant'),
		'region' => (string)$t_item->get('ca_occurrences.region_code', ['convertCodesToDisplayText' => true]),
		'description' => $vs_description,
		'developers' => $va_developers,
		'publishers' => $va_publishers,
		'authorities' => array_filter([
			'IGDB' => ($v = trim((string)$t_item->get('ca_occurrences.igdb_id'))) ? ['id' => $v, 'url' => "https://www.igdb.com/games/{$v}"] : null,
			'MobyGames' => ($v = trim((string)$t_item->get('ca_occurrences.mobygames_id'))) ? ['id' => $v, 'url' => "https://www.mobygames.com/game/{$v}"] : null,
			'Wikidata' => ($v = trim((string)$t_item->get('ca_occurrences.wikidata_id'))) ? ['id' => $v, 'url' => "https://www.wikidata.org/wiki/{$v}"] : null,
			'SteamGridDB' => ($v = trim((string)$t_item->get('ca_occurrences.steamgriddb_id'))) ? ['id' => $v, 'url' => "https://www.steamgriddb.com/game/{$v}"] : null,
		]),
		'attribution' => (string)$t_item->get('ca_occurrences.attribution_note'),
		'source_url' => (string)$t_item->get('ca_occurrences.source_url'),
		'copies' => $va_copies,
		'availability' => $va_avail,
		'via_package' => $vb_via_package,
		'packages' => $va_packages,
		'contains' => $fn_summarise($va_contains),
	];
}

/**
 * Everything the Artifact (ca_objects) detail page shows.
 */
function marlaArtifactRecord(ca_objects $t_object, $po_request) : array {
	$va_access = marlaAccessValues($po_request);
	$vn_id = (int)$t_object->getPrimaryKey();

	// Parent item (for component parts), only if public.
	$va_parent = null;
	if ($vn_parent_id = (int)$t_object->get('ca_objects.parent_id')) {
		$t_parent = new ca_objects($vn_parent_id);
		if ($t_parent->getPrimaryKey() && (!$va_access || in_array((int)$t_parent->get('ca_objects.access'), $va_access))) {
			$va_parent = [
				'id' => $vn_parent_id,
				'idno' => (string)$t_parent->get('ca_objects.idno'),
				'title' => (string)$t_parent->get('ca_objects.preferred_labels'),
				'url' => caDetailUrl($po_request, 'ca_objects', $vn_parent_id),
			];
		}
	}

	// Parts of this item, or for a part, the whole set it belongs to.
	$vn_set_root = $va_parent ? $va_parent['id'] : $vn_id;
	$t_root = $va_parent ? new ca_objects($vn_set_root) : $t_object;
	$va_parts = [];
	$va_part_ids = $t_root->get('ca_objects.children.object_id', ['returnAsArray' => true, 'checkAccess' => $va_access]) ?: [];
	if ($va_part_ids && (!$va_parent || count($va_part_ids) > 1)) {
		$qr = caMakeSearchResult('ca_objects', $va_part_ids, ['sort' => 'ca_objects.idno']);
		while ($qr->nextHit()) {
			$vn_part_id = (int)$qr->get('ca_objects.object_id');
			$va_parts[] = [
				'id' => $vn_part_id,
				'idno' => (string)$qr->get('ca_objects.idno'),
				'name' => marlaPartTitle($qr->get('ca_objects.preferred_labels')),
				'part_type' => marlaPartTypeLabel($qr->get('ca_objects.part_code', ['convertCodesToDisplayText' => true])),
				'location' => marlaLocationInfo(
					$qr->get('ca_storage_locations.idno', ['returnAsArray' => true]) ?: [],
					$qr->get('ca_storage_locations.preferred_labels', ['returnAsArray' => true]) ?: []
				),
				'current' => ($vn_part_id === $vn_id),
				'url' => caDetailUrl($po_request, 'ca_objects', $vn_part_id),
			];
		}
	}

	// List-valued attributes: keep item ids so badges can link to the matching browse facet.
	$fn_list_items = function (string $ps_element) use ($t_object) : array {
		$va_out = [];
		foreach (($t_object->getAttributesByElement($ps_element) ?: []) as $o_attr) {
			foreach ($o_attr->getValues() as $o_val) {
				$vn_item_id = (int)$o_val->getItemID();
				$vs_label = $vn_item_id ? trim((string)caGetListItemByIDForDisplay($vn_item_id)) : '';
				if ($vs_label !== '') { $va_out[$vn_item_id] = ['id' => $vn_item_id, 'label' => $vs_label]; }
			}
		}
		return array_values($va_out);
	};

	// Works on this item. A set also shows the Works its parts carry (e.g. the games built into
	// a mini console's system part), so the whole item lists what it plays.
	$va_works = [];
	$va_work_sources = [$t_object];
	if (!$va_parent) {
		foreach (array_column($va_parts, 'id') as $vn_part_id) { $va_work_sources[] = new ca_objects($vn_part_id); }
	}
	foreach ($va_work_sources as $t_src) {
		foreach (($t_src->getRelatedItems('ca_occurrences', ['checkAccess' => $va_access]) ?: []) as $va_r) {
			$vn_occ = (int)$va_r['occurrence_id'];
			if (isset($va_works[$vn_occ])) { continue; }
			$va_works[$vn_occ] = ['id' => $vn_occ, 'name' => (string)$va_r['label'], 'url' => caDetailUrl($po_request, 'ca_occurrences', $vn_occ)];
		}
	}
	$va_works = array_values($va_works);
	$va_places = [];
	foreach (($t_object->getRelatedItems('ca_places', ['checkAccess' => $va_access]) ?: []) as $va_r) {
		$va_places[] = (string)$va_r['label'];
	}

	$fn_attr = function (string $ps_code, array $pa_opts = []) use ($t_object) : string {
		return trim((string)$t_object->get("ca_objects.{$ps_code}", $pa_opts));
	};
	$vs_moby = $fn_attr('mobygames_id');
	$vs_bgg = $fn_attr('bgg_id');

	return [
		'id' => $vn_id,
		'idno' => $fn_attr('idno'),
		'title' => (string)$t_object->get('ca_objects.preferred_labels'),
		'type' => ['id' => (int)$t_object->get('ca_objects.type_id'), 'label' => (string)$t_object->getTypeName()],
		'platform' => $fn_list_items('platform')[0] ?? null,
		'platform_text' => $fn_attr('platform', ['convertCodesToDisplayText' => true]),
		'classifications' => $fn_list_items('marla_classification'),
		'part_type' => $fn_attr('part_code', ['convertCodesToDisplayText' => true]),
		'release_date' => $fn_attr('release_date'),
		'developer' => $fn_attr('developer'),
		'publisher' => $fn_attr('publisher'),
		'edition' => $fn_attr('edition_variant'),
		'region' => $fn_attr('region_code', ['convertCodesToDisplayText' => true]),
		'language' => $fn_attr('language', ['convertCodesToDisplayText' => true, 'delimiter' => ', ']),
		'location' => marlaLocationInfo(
			$t_object->get('ca_storage_locations.idno', ['returnAsArray' => true]) ?: [],
			$t_object->get('ca_storage_locations.preferred_labels', ['returnAsArray' => true]) ?: []
		),
		'description' => $fn_attr('description'),
		'identifiers' => array_filter([
			'MobyGames' => $vs_moby ? ['text' => "#{$vs_moby}", 'url' => "https://www.mobygames.com/game/{$vs_moby}"] : null,
			'BoardGameGeek' => $vs_bgg ? ['text' => "#{$vs_bgg}", 'url' => "https://boardgamegeek.com/boardgame/{$vs_bgg}"] : null,
			'ConsoleVariations' => ($v = $fn_attr('consolevariations_id')) ? ['text' => $v, 'url' => null] : null,
			'ISBN' => ($v = $fn_attr('isbn')) ? ['text' => $v, 'url' => null] : null,
			'UPC / barcode' => ($v = $fn_attr('upc_barcode')) ? ['text' => $v, 'url' => null] : null,
			'Model / part no.' => ($v = $fn_attr('model_part_number')) ? ['text' => $v, 'url' => null] : null,
		]),
		'source_url' => $fn_attr('source_url'),
		'attribution' => $fn_attr('attribution_note'),
		'entities' => marlaRelatedEntities($t_object, [], $va_access),
		'works' => $va_works,
		'places' => $va_places,
		'parent' => $va_parent,
		'parts' => $va_parts,
	];
}

}
