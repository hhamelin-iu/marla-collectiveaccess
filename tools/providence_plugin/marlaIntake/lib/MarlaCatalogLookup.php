<?php
/**
 * Local CollectiveAccess catalog lookup helpers for MARLA Intake & search endpoints.
 * Queries Works (ca_occurrences), copies (ca_objects), classifications, platforms, and barcodes.
 */
class MarlaCatalogLookup {
	private static function rows(Db $db, string $sql, array $params = []) : array {
		$qr = $db->query($sql, $params);
		$out = [];
		while ($qr->nextRow()) { $out[] = $qr->getRow(); }
		return $out;
	}

	private static function norm(string $s) : string {
		return trim(preg_replace('/\s+/u', ' ', $s) ?? '');
	}

	/** Works / canonical catalog records, matching by title, linked copy title, or copy platform. */
	public static function localWorks(Db $db, string $text) : array {
		$esc_like = str_replace(['%', '_'], ['\%', '\_'], $text);
		$like = '%' . $esc_like . '%';
		$prefix = $esc_like . '%';
		$hits = self::rows($db, "
			SELECT l.occurrence_id, MIN(l.is_preferred = 0) alt_only, MAX(l.name LIKE ?) prefix, MIN(CHAR_LENGTH(l.name)) len
			FROM ca_occurrence_labels l JOIN ca_occurrences o ON o.occurrence_id = l.occurrence_id AND o.deleted = 0
			WHERE l.name LIKE ? GROUP BY l.occurrence_id ORDER BY prefix DESC, len LIMIT 10",
			[$prefix, $like]);
		$ids = array_map('intval', array_column($hits, 'occurrence_id'));

		// Surface Works whose linked top-level artifacts match by platform or copy label
		$extra = self::rows($db, "
			SELECT oxo.occurrence_id, COUNT(DISTINCT obj.object_id) copy_cnt
			FROM ca_objects_x_occurrences oxo
			JOIN ca_occurrences occ ON occ.occurrence_id = oxo.occurrence_id AND occ.deleted = 0
			JOIN ca_objects obj ON obj.object_id = oxo.object_id AND obj.deleted = 0 AND obj.parent_id IS NULL
			LEFT JOIN ca_object_labels ol ON ol.object_id = obj.object_id AND ol.is_preferred = 1
			LEFT JOIN ca_attributes a ON a.table_num = 57 AND a.row_id = obj.object_id
			  AND a.element_id = (SELECT element_id FROM ca_metadata_elements WHERE element_code = 'platform')
			LEFT JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id
			LEFT JOIN ca_list_items pli ON pli.item_id = v.item_id
			LEFT JOIN ca_list_item_labels pl ON pl.item_id = v.item_id AND pl.is_preferred = 1
			WHERE (ol.name LIKE ? OR pl.name_singular LIKE ? OR pli.idno LIKE ?)
			GROUP BY oxo.occurrence_id
			ORDER BY copy_cnt DESC
			LIMIT 10", [$like, $like, $like]);
		foreach ($extra as $er) {
			$oid = (int)$er['occurrence_id'];
			if ($oid && !in_array($oid, $ids, true)) { $ids[] = $oid; }
		}
		return self::describeWorks($db, array_slice($ids, 0, 15));
	}

	/** Card data for Works / canonical catalog records: title, year, IGDB ID, copies, classes, platforms, cover. */
	public static function describeWorks(Db $db, array $ids) : array {
		if (!$ids) { return []; }
		$out = [];
		foreach ($ids as $id) {
			$t = new ca_occurrences($id);
			if (!$t->isLoaded()) { continue; }
			$copies = self::rows($db, "
				SELECT o.object_id, o.idno, o.type_id, tl.name_singular type_label,
				       GROUP_CONCAT(DISTINCT pl.name_singular) platforms,
				       GROUP_CONCAT(DISTINCT CAST(v.item_id AS CHAR)) platform_ids
				FROM ca_objects_x_occurrences x
				JOIN ca_objects o ON o.object_id = x.object_id AND o.deleted = 0 AND o.parent_id IS NULL
				LEFT JOIN ca_list_item_labels tl ON tl.item_id = o.type_id AND tl.is_preferred = 1
				LEFT JOIN ca_attributes a ON a.table_num = 57 AND a.row_id = o.object_id AND a.element_id = (SELECT element_id FROM ca_metadata_elements WHERE element_code = 'platform')
				LEFT JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id
				LEFT JOIN ca_list_item_labels pl ON pl.item_id = v.item_id AND pl.is_preferred = 1
				WHERE x.occurrence_id = ? GROUP BY o.object_id ORDER BY o.idno", [$id]);
			$owned = [];
			$copy_platform_ids = [];
			$object_types = [];
			$copy_ids = [];
			$copy_idnos = [];
			foreach ($copies as $c) {
				$copy_ids[] = (int)$c['object_id'];
				if (!empty($c['idno']) && count($copy_idnos) < 4) { $copy_idnos[] = $c['idno']; }
				if (!empty($c['type_label'])) { $object_types[$c['type_label']] = true; }
				foreach (array_filter(explode(',', (string)$c['platforms'])) as $p) { $owned[$p] = true; }
				foreach (array_filter(explode(',', (string)$c['platform_ids'])) as $pid) { $copy_platform_ids[(int)$pid] = true; }
			}

			$common_class_ids = [];
			$common_class_labels = [];
			if ($copy_ids) {
				foreach (self::rows($db, "
					SELECT v.item_id, cl.name_singular label, COUNT(DISTINCT a.row_id) cnt
					FROM ca_attributes a
					JOIN ca_metadata_elements me ON me.element_id = a.element_id AND me.element_code = 'marla_classification'
					JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id
					JOIN ca_list_item_labels cl ON cl.item_id = v.item_id AND cl.is_preferred = 1
					WHERE a.table_num = 57 AND a.row_id IN (?) AND v.item_id IS NOT NULL
					GROUP BY v.item_id, cl.name_singular
					ORDER BY cnt DESC, v.item_id", [$copy_ids]) as $cr) {
					$common_class_ids[] = (int)$cr['item_id'];
					$common_class_labels[] = $cr['label'];
				}
			}
			$rep = $t->getPrimaryRepresentation(['thumbnail', 'small']);

			$devs = array_column(self::rows($db, "
				SELECT el.displayname FROM ca_entities_x_occurrences oxe
				JOIN ca_entities e ON e.entity_id = oxe.entity_id AND e.deleted = 0
				JOIN ca_entity_labels el ON el.entity_id = e.entity_id AND el.is_preferred = 1
				JOIN ca_relationship_types rt ON rt.type_id = oxe.type_id AND rt.type_code IN ('developer', 'creator', 'author')
				WHERE oxe.occurrence_id = ? ORDER BY el.displayname", [$id]), 'displayname');
			$pubs = array_column(self::rows($db, "
				SELECT el.displayname FROM ca_entities_x_occurrences oxe
				JOIN ca_entities e ON e.entity_id = oxe.entity_id AND e.deleted = 0
				JOIN ca_entity_labels el ON el.entity_id = e.entity_id AND el.is_preferred = 1
				JOIN ca_relationship_types rt ON rt.type_id = oxe.type_id AND rt.type_code = 'publisher'
				WHERE oxe.occurrence_id = ? ORDER BY el.displayname", [$id]), 'displayname');
			if (!$devs && ($legacy_dev = (string)$t->get('ca_occurrences.developer'))) {
				$devs = array_values(array_filter(array_map('trim', preg_split('/\s*[,;\/]\s*/', $legacy_dev))));
			}
			if (!$pubs && ($legacy_pub = (string)$t->get('ca_occurrences.publisher'))) {
				$pubs = array_values(array_filter(array_map('trim', preg_split('/\s*[,;\/]\s*/', $legacy_pub))));
			}

			$work_platform_ids = array_values(array_unique(array_map('intval', array_column(self::rows($db, "
				SELECT v.item_id FROM ca_attributes a JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id
				WHERE a.table_num = 67 AND a.row_id = ? AND v.item_id IS NOT NULL
				  AND a.element_id = (SELECT element_id FROM ca_metadata_elements WHERE element_code = 'platform')", [$id]), 'item_id'))));

			$out[] = [
				'occurrence_id' => $id,
				'type' => $t->getTypeCode(),
				'title' => $t->get('ca_occurrences.preferred_labels.name'),
				'alt_titles' => array_slice($t->get('ca_occurrences.nonpreferred_labels.name', ['returnAsArray' => true]) ?: [], 0, 3),
				'release_date' => (string)$t->get('ca_occurrences.release_date', ['dateFormat' => 'iso8601']),
				'year' => substr((string)$t->get('ca_occurrences.release_date', ['dateFormat' => 'iso8601']), 0, 4),
				'description' => mb_substr(self::norm((string)$t->get('ca_occurrences.description')), 0, 260),
				'igdb_id' => (string)$t->get('ca_occurrences.igdb_id'),
				'developers' => $devs,
				'publishers' => $pubs,
				'copies' => count($copies),
				'copy_idnos' => $copy_idnos,
				'object_types' => array_keys($object_types),
				'common_class_ids' => $common_class_ids,
				'common_class_labels' => array_slice($common_class_labels, 0, 4),
				'owned_platforms' => array_keys($owned),
				'platform_ids' => $work_platform_ids ?: array_keys($copy_platform_ids),
				'cover' => $rep['urls']['small'] ?? ($rep['urls']['thumbnail'] ?? ''),
			];
		}
		return $out;
	}

	/** occurrence_id by IGDB ID, for IGDB results already in the catalog. */
	public static function worksByIgdbId(Db $db, array $igdb_ids) : array {
		if (!$igdb_ids) { return []; }
		$map = [];
		foreach (self::rows($db, "
				SELECT v.value_longtext1 igdb_id, MIN(a.row_id) occurrence_id FROM ca_attributes a
				JOIN ca_metadata_elements e ON e.element_id = a.element_id AND e.element_code = 'igdb_id'
				JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id
				JOIN ca_occurrences o ON o.occurrence_id = a.row_id AND o.deleted = 0
				WHERE a.table_num = 67 AND v.value_longtext1 IN (?) GROUP BY v.value_longtext1", [array_map('strval', $igdb_ids)]) as $r) {
			$map[(int)$r['igdb_id']] = (int)$r['occurrence_id'];
		}
		return $map;
	}

	/** Works in the catalog matching a UPC/EAN or ISBN barcode on an existing copy (ca_objects). */
	public static function worksByBarcode(Db $db, string $barcode) : array {
		$clean = preg_replace('/[^0-9X]/i', '', $barcode);
		if (strlen($clean) < 8 || strlen($clean) > 14) { return []; }
		$cands = [$clean];
		if (strlen($clean) === 14 && ctype_digit($clean)) {
			$cands[] = substr($clean, -12);
			$cands[] = substr($clean, -13);
			$cands[] = ltrim($clean, '0');
		} elseif ($clean[0] === '0') {
			$cands[] = ltrim($clean, '0');
		} elseif (strlen($clean) === 12 && ctype_digit($clean)) {
			$cands[] = '0' . $clean;
		}
		$cands = array_values(array_unique(array_filter($cands)));
		$in = join(',', array_fill(0, count($cands), '?'));

		$rows = self::rows($db, "
			SELECT DISTINCT o.object_id, o.idno, ol.name object_title, v.value_longtext1 barcode_val, x.occurrence_id
			FROM ca_attributes a
			JOIN ca_metadata_elements e ON e.element_id = a.element_id AND e.element_code IN ('upc_barcode', 'isbn_code')
			JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id
			JOIN ca_objects o ON o.object_id = a.row_id AND a.table_num = 57 AND o.deleted = 0
			LEFT JOIN ca_object_labels ol ON ol.object_id = o.object_id AND ol.is_preferred = 1
			LEFT JOIN ca_objects_x_occurrences x ON x.object_id = o.object_id
			WHERE v.value_longtext1 IN ({$in})", $cands);

		if (!$rows) { return []; }
		$occ_ids = array_values(array_unique(array_filter(array_map('intval', array_column($rows, 'occurrence_id')))));
		$described = self::describeWorks($db, $occ_ids);
		$by_occ = array_column($described, null, 'occurrence_id');

		$out = [];
		foreach ($rows as $r) {
			$occ_id = (int)$r['occurrence_id'];
			if ($occ_id && isset($by_occ[$occ_id])) {
				$item = $by_occ[$occ_id];
				$item['matched_barcode'] = $r['barcode_val'];
				$item['matched_copy_idno'] = $r['idno'];
				$item['matched_copy_title'] = $r['object_title'];
				$out[] = $item;
			}
		}
		return $out;
	}

	/** Works in the catalog matching an external ID attribute on ca_occurrences (igdb_id, wikidata_id, etc.). */
	public static function worksByExternalId(Db $db, string $element_code, string $val) : array {
		$rows = self::rows($db, "
			SELECT DISTINCT a.row_id occurrence_id
			FROM ca_attributes a
			JOIN ca_metadata_elements e ON e.element_id = a.element_id AND e.element_code = ?
			JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id
			JOIN ca_occurrences o ON o.occurrence_id = a.row_id AND a.table_num = 67 AND o.deleted = 0
			WHERE v.value_longtext1 = ?", [$element_code, $val]);
		return self::describeWorks($db, array_values(array_unique(array_map('intval', array_column($rows, 'occurrence_id')))));
	}
}
