<?php
/**
 * MARLA Intake screen (New > MARLA Intake).
 *
 * The Playable Work field is a search box over the catalog's own Works and IGDB at
 * once. Choosing an IGDB result opens a draft Work, pre-filled from IGDB, in which every
 * field (including cover art and the platforms it was released on) can be changed, each
 * with an optional credit for where a change came from. Saving creates the Work and the
 * copy together; a field the student left as IGDB gave it is tagged igdb, one they changed
 * is tagged internal. Choosing an existing Work just links it. Nothing is enriched later.
 *
 *   Index     the form
 *   Search    ?q=      catalog Works + IGDB games (JSON)
 *   Covers    ?igdb_id=&title=&sgdb_game_id=   cover choices: IGDB, SteamGridDB (JSON)
 *   NextIdno  ?lot_id= next free accession number in a lot (JSON)
 *   NewLot    POST     creates a donation lot with the next number of the year (JSON)
 *   Save      POST     creates the artifact (and Work), one transaction (JSON)
 */
require_once(__CA_APP_DIR__ . '/plugins/marlaIntake/lib/MarlaGameSources.php');
require_once(__CA_APP_DIR__ . '/plugins/marlaIntake/lib/MarlaDonorHelper.php');
require_once(__CA_APP_DIR__ . '/plugins/marlaIntake/marlaIntakePlugin.php');

class IntakeController extends ActionController {
	const WORK_TYPE = 'software_ip';
	const GAME_TYPES = ['game_release', 'tabletop_game'];	// must link a Work

	/**
	 * Record type from the ticked classifications (the student is never asked for it).
	 * Precedence keeps commercial books (Literature + Release without VG/Game) as publication_text
	 * while classifying hybrid Literature + VG/Game titles as game_release.
	 */
	const TYPE_RULES = [
		'lab_equipment' => ['Tool'],
		'tabletop_game' => ['BG', 'TTRPG'],
		'hardware_console' => ['Platform', 'Dedicated Mini'],
		'hardware_peripheral' => ['Accessory', 'Parts', 'Hardware'],
		'promotional_merch' => ['Supplemental', 'Ephemera', 'Merchandise', 'Toy', 'Film', 'Music'],
		'game_release' => ['VG', 'Game', 'Release'],
		'publication_text' => ['Literature'],
	];
	const ACCESSION_RE = '/^[0-9]{4}\.[0-9]+\.[0-9]+$/';
	const CREDIT_LABELS = ['title' => 'Title', 'alts' => 'Alternate titles', 'date' => 'Release date', 'dev' => 'Developer',
		'pub' => 'Publisher', 'desc' => 'Description', 'platforms' => 'Platforms', 'cover' => 'Cover art'];

	private $sources;
	private $db;

	public function __construct(&$request, &$response, $view_paths = null) {
		if (!is_array($view_paths)) { $view_paths = []; }
		$view_paths[] = __CA_APP_DIR__ . '/plugins/marlaIntake/themes/' . __CA_THEME__ . '/views';
		parent::__construct($request, $response, $view_paths);

		$this->db = new Db();
		$action = $this->request->getAction();
		$lot_helper_actions = ['LotDonors', 'LotExists', 'NextLotBatch'];
		$user = $this->request->user ?? null;
		$can_obj = $user && $user->canDoAction('can_create_ca_objects');
		$can_lot = $user && ($user->canDoAction('can_create_ca_object_lots') || $user->canDoAction('can_edit_ca_object_lots'));
		if (!($can_obj || (in_array($action, $lot_helper_actions, true) && $can_lot))) {
			$this->response->setRedirect($this->request->config->get('error_display_url') . '/n/3000?r=' . urlencode($this->request->getFullUrlPath()));
			return;
		}
		$this->sources = new MarlaGameSources(__CA_APP_DIR__ . '/plugins/marlaIntake/conf/igdb_platform_map.json');
	}

	private function json($data) {
		$this->response->setContentType('application/json');
		$this->response->addContent(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
	}

	private function rows(string $sql, array $params = []) : array {
		$qr = $this->db->query($sql, $params);
		$out = [];
		while ($qr->nextRow()) { $out[] = $qr->getRow(); }
		return $out;
	}

	/** Enabled terms of a list: [item_id, idno, label], in list order. */
	private function terms(string $list_code) : array {
		return $this->rows("
			SELECT li.item_id, li.idno, ll.name_singular label, li.is_default FROM ca_list_items li
			JOIN ca_lists l ON l.list_id = li.list_id AND l.list_code = ?
			JOIN ca_list_item_labels ll ON ll.item_id = li.item_id AND ll.is_preferred = 1
			WHERE li.deleted = 0 AND li.is_enabled = 1 AND li.parent_id IS NOT NULL
			ORDER BY li.`rank`, ll.name_singular", [$list_code]);
	}

	private function typeIdnoFor(array $class_item_ids) : ?string {
		$have = [];
		foreach ($this->terms('marla_classifications') as $t) {
			if (in_array((int)$t['item_id'], $class_item_ids, true)) { $have[$t['idno']] = true; }
		}
		if (isset($have['Tool'])) { return 'lab_equipment'; }
		if (isset($have['BG']) || isset($have['TTRPG'])) { return 'tabletop_game'; }
		if (isset($have['Literature']) && !isset($have['VG']) && !isset($have['Game'])) { return 'publication_text'; }
		foreach (self::TYPE_RULES as $type => $idnos) {
			foreach ($idnos as $i) { if (isset($have[$i])) { return $type; } }
		}
		return null;
	}

	private function itemIds(string $list_code) : array {
		return array_map('intval', array_column($this->terms($list_code), 'item_id'));
	}

	# -------------------------------------------------------
	private function donorAutocompleteRows() : array {
		return MarlaDonorHelper::donorAutocompleteRows($this->db);
	}

	/** Donor autocomplete list + current lot donor/contact state for ObjectLotEditor. */
	public function LotDonors() {
		$lot_id = (int)$this->request->getParameter('lot_id', pInteger);
		return $this->json([
			'ok' => true,
			'donors' => MarlaDonorHelper::donorAutocompleteRows($this->db),
			'donor_types' => $this->terms('entity_types'),
			'state' => MarlaDonorHelper::loadLotDonorState($this->db, $lot_id),
		]);
	}

	public function Index() {
		$this->view->setVar('data', [
			'lots' => $this->rows("
				SELECT l.lot_id, l.idno_stub, ll.name,
				  (SELECT GROUP_CONCAT(DISTINCT el.displayname ORDER BY el.displayname SEPARATOR ', ') FROM ca_object_lots_x_entities x
				   JOIN ca_entities e ON e.entity_id = x.entity_id AND e.deleted = 0
				   JOIN ca_entity_labels el ON el.entity_id = e.entity_id AND el.is_preferred = 1 WHERE x.lot_id = l.lot_id) donors
				FROM ca_object_lots l
				LEFT JOIN ca_object_lot_labels ll ON ll.lot_id = l.lot_id AND ll.is_preferred = 1
				WHERE l.deleted = 0 ORDER BY (l.idno_stub = '0000.1'), l.lot_id DESC"),
			'locations' => $this->rows("
				SELECT s.location_id, s.idno, sl.name FROM ca_storage_locations s
				LEFT JOIN ca_storage_location_labels sl ON sl.location_id = s.location_id AND sl.is_preferred = 1
				WHERE s.deleted = 0 AND s.idno <> '' ORDER BY s.idno"),
			'platforms' => $this->terms('marla_platforms'),
			'conditions' => $this->terms('marla_condition_grades'),
			'tag_statuses' => $this->terms('marla_tag_status'),
			'yes_no' => $this->terms('marla_yes_no'),
			'part_codes' => $this->terms('marla_part_codes'),
			'classifications' => $this->terms('marla_classifications'),
			'regions' => $this->terms('marla_regions'),
			'languages' => $this->terms('marla_languages'),
			'lot_types' => $this->terms('object_lot_types'),
			'lot_statuses' => $this->terms('object_lot_statuses'),
			'donor_types' => $this->terms('entity_types'),
			'donors' => $this->donorAutocompleteRows(),
			'entities' => $this->rows("
				SELECT DISTINCT el.displayname name FROM ca_entities e
				JOIN ca_entity_labels el ON el.entity_id = e.entity_id AND el.is_preferred = 1
				WHERE e.deleted = 0 ORDER BY el.displayname"),
			'lot_year' => date('Y'),
			'next_batch' => $this->freeLotBatch(date('Y')),
			'have_igdb' => $this->sources->haveIGDB(),
			'have_sgdb' => $this->sources->haveSteamGridDB(),
			'csrf' => caGenerateCSRFToken($this->request),
			'urls' => [
				'search' => caNavUrl($this->request, 'marlaIntake', 'Intake', 'Search'),
				'covers' => caNavUrl($this->request, 'marlaIntake', 'Intake', 'Covers'),
				'next_idno' => caNavUrl($this->request, 'marlaIntake', 'Intake', 'NextIdno'),
				'new_lot' => caNavUrl($this->request, 'marlaIntake', 'Intake', 'NewLot'),
				'save' => caNavUrl($this->request, 'marlaIntake', 'Intake', 'Save'),
				'lot_exists' => caNavUrl($this->request, 'marlaIntake', 'Intake', 'LotExists'),
				'next_batch' => caNavUrl($this->request, 'marlaIntake', 'Intake', 'NextLotBatch'),
				'idno_exists' => caNavUrl($this->request, 'marlaIntake', 'Intake', 'IdnoExists'),
			],
		]);
		$this->render('intake_html.php');
	}

	# -------------------------------------------------------
	/** Works / canonical catalog records, matching by title, linked copy title, or copy platform. */
	private function localWorks(string $text) : array {
		$esc_like = str_replace(['%', '_'], ['\%', '\_'], $text);
		$like = '%' . $esc_like . '%';
		$prefix = $esc_like . '%';
		$hits = $this->rows("
			SELECT l.occurrence_id, MIN(l.is_preferred = 0) alt_only, MAX(l.name LIKE ?) prefix, MIN(CHAR_LENGTH(l.name)) len
			FROM ca_occurrence_labels l JOIN ca_occurrences o ON o.occurrence_id = l.occurrence_id AND o.deleted = 0
			WHERE l.name LIKE ? GROUP BY l.occurrence_id ORDER BY prefix DESC, len LIMIT 10",
			[$prefix, $like]);
		$ids = array_map('intval', array_column($hits, 'occurrence_id'));

		// Also surface Works whose linked top-level artifacts match by platform or copy label (e.g. typing 'SNES' or 'Controller')
		$extra = $this->rows("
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
		return $this->describeWorks(array_slice($ids, 0, 15));
	}

	/** Card data for Works / canonical catalog records: title, year, IGDB ID, copies, classes, platforms, cover. */
	private function describeWorks(array $ids) : array {
		if (!$ids) { return []; }
		$out = [];
		foreach ($ids as $id) {
			$t = new ca_occurrences($id);
			if (!$t->isLoaded()) { continue; }
			$copies = $this->rows("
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

			// Aggregate common classifications from existing linked copies
			$common_class_ids = [];
			$common_class_labels = [];
			if ($copy_ids) {
				foreach ($this->rows("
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

			// Fetch linked entities (ca_entities_x_occurrences)
			$devs = array_column($this->rows("
				SELECT el.displayname FROM ca_entities_x_occurrences oxe
				JOIN ca_entities e ON e.entity_id = oxe.entity_id AND e.deleted = 0
				JOIN ca_entity_labels el ON el.entity_id = e.entity_id AND el.is_preferred = 1
				JOIN ca_relationship_types rt ON rt.type_id = oxe.type_id AND rt.type_code IN ('developer', 'creator', 'author')
				WHERE oxe.occurrence_id = ? ORDER BY el.displayname", [$id]), 'displayname');
			$pubs = array_column($this->rows("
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

			$work_platform_ids = array_values(array_unique(array_map('intval', array_column($this->rows("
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
	private function worksByIgdbId(array $igdb_ids) : array {
		if (!$igdb_ids) { return []; }
		$map = [];
		foreach ($this->rows("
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
	private function worksByBarcode(string $barcode) : array {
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

		$rows = $this->rows("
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
		$described = $this->describeWorks($occ_ids);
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
	private function worksByExternalId(string $element_code, string $val) : array {
		$rows = $this->rows("
			SELECT DISTINCT a.row_id occurrence_id
			FROM ca_attributes a
			JOIN ca_metadata_elements e ON e.element_id = a.element_id AND e.element_code = ?
			JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id
			JOIN ca_occurrences o ON o.occurrence_id = a.row_id AND a.table_num = 67 AND o.deleted = 0
			WHERE v.value_longtext1 = ?", [$element_code, $val]);
		return $this->describeWorks(array_values(array_unique(array_map('intval', array_column($rows, 'occurrence_id')))));
	}

	public function Search() {
		$raw = trim($this->request->getParameter('q', pString));
		if (mb_strlen($raw) < 2) { return $this->json(['local' => [], 'igdb' => [], 'igdb_available' => $this->sources->haveIGDB()]); }

		$local = [];
		$igdb = [];
		$detected_type = 'text';
		$detected_val = $raw;
		$scanned_barcode = null;
		$barcode_platform = null;

		// 1. Direct Service ID or URL
		if (preg_match('/^igdb:\s*([0-9]+)$/i', $raw, $m)) {
			$detected_type = 'igdb_id';
			$detected_val = (int)$m[1];
			if ($game = $this->sources->getGame((int)$detected_val)) {
				$game['direct_match'] = true;
				$game['badge'] = "Direct IGDB #{$detected_val}";
				$igdb[] = $game;
			}
			$local = $this->worksByExternalId('igdb_id', (string)$detected_val);
		} elseif (preg_match('/^igdb:\s*([a-z0-9_-]+)$/i', $raw, $m)) {
			$detected_type = 'igdb_slug';
			$detected_val = $m[1];
			if ($game = $this->sources->getGameBySlug($detected_val)) {
				$game['direct_match'] = true;
				$game['badge'] = "Direct IGDB: {$detected_val}";
				$igdb[] = $game;
			}
		} elseif (preg_match('#https?://(?:www\.)?igdb\.com/games/([a-z0-9_-]+)#i', $raw, $m)) {
			$detected_type = 'igdb_url';
			$detected_val = $m[1];
			$game = ctype_digit($detected_val) ? $this->sources->getGame((int)$detected_val) : $this->sources->getGameBySlug($detected_val);
			if ($game) {
				$game['direct_match'] = true;
				$game['badge'] = "Direct IGDB: " . (!empty($game['slug']) ? $game['slug'] : $game['igdb_id']);
				$igdb[] = $game;
			}
		} elseif (preg_match('/^(?:wikidata|wd):\s*(Q[0-9]+)$/i', $raw, $m) || preg_match('/^(Q[0-9]{4,})$/i', $raw, $m)) {
			$detected_type = 'wikidata';
			$detected_val = strtoupper($m[1]);
			$local = $this->worksByExternalId('wikidata_id', $detected_val);
		} elseif (preg_match('/^(?:steamgriddb|sgdb):\s*([0-9]+)$/i', $raw, $m) || preg_match('#https?://(?:www\.)?steamgriddb\.com/game/([0-9]+)#i', $raw, $m)) {
			$detected_type = 'steamgriddb';
			$detected_val = (string)(int)$m[1];
			$local = $this->worksByExternalId('steamgriddb_id', $detected_val);
		} elseif (preg_match('/^(?:mobygames|moby):\s*([0-9]+)$/i', $raw, $m)) {
			$detected_type = 'mobygames';
			$detected_val = (string)(int)$m[1];
			$local = $this->worksByExternalId('mobygames_id', $detected_val);
		}

		// 2. ISBN Detection (prefix isbn: or 10 digits/X or 13 digits starting with 978/979)
		$clean_isbn = strtoupper(preg_replace('/[^0-9X]/i', '', $raw));
		$is_isbn_prefix = (bool)preg_match('/^isbn:\s*/i', $raw);
		$is_isbn_10 = (strlen($clean_isbn) === 10 && preg_match('/^[0-9]{9}[0-9X]$/', $clean_isbn));
		$is_isbn_13 = (strlen($clean_isbn) === 13 && preg_match('/^97[89][0-9]{10}$/', $clean_isbn));
		$is_isbn_pattern = $is_isbn_prefix || $is_isbn_10 || $is_isbn_13;

		if ($is_isbn_pattern && $detected_type === 'text') {
			$detected_type = 'isbn';
			$detected_val = $clean_isbn;
			$scanned_barcode = $clean_isbn;

			$local_matches = $this->worksByBarcode($clean_isbn);
			$local = array_merge($local, $local_matches);

			if ($book = $this->sources->searchByIsbn($clean_isbn)) {
				$book['matched_isbn'] = $clean_isbn;
				$igdb[] = $book;
			}
		}

		// 3. UPC / Barcode Detection (prefix upc: / barcode: or 8, 11, 12, 14 digits or non-Bookland 13 digits)
		$clean_upc = preg_replace('/[^0-9]/', '', $raw);
		$len_upc = strlen($clean_upc);
		$is_upc_prefix = (bool)preg_match('/^(?:upc|barcode):\s*/i', $raw);
		$is_upc_pattern = $is_upc_prefix ||
			in_array($len_upc, [8, 11, 12, 14], true) ||
			($len_upc === 13 && substr($clean_upc, 0, 3) !== '978' && substr($clean_upc, 0, 3) !== '979');

		if ($is_upc_pattern && $detected_type === 'text') {
			$canonical_upc = ($len_upc === 14 && substr($clean_upc, 0, 2) === '00') ? substr($clean_upc, -12) : $clean_upc;
			$detected_type = 'barcode';
			$detected_val = $canonical_upc;
			$scanned_barcode = $canonical_upc;

			$local_matches = $this->worksByBarcode($clean_upc);
			$local = array_merge($local, $local_matches);

			$upc_prod = $this->sources->searchByBarcode($clean_upc);
			if ($upc_prod && !empty($upc_prod['title'])) {
				$canonical_upc = !empty($upc_prod['barcode']) ? $upc_prod['barcode'] : $canonical_upc;
				$detected_val = $canonical_upc;
				$scanned_barcode = $canonical_upc;
				$barcode_platform = $upc_prod['platform'] ?? null;

				$clean_title = MarlaGameSources::cleanBarcodeTitle($upc_prod['title'], $clean_upc);
				$igdb_matches = $this->sources->searchGames($clean_title);

				// Filter to the matching platform if identified from retail barcode
				if ($barcode_platform && $igdb_matches) {
					$platform_matches = array_values(array_filter($igdb_matches, function($g) use ($barcode_platform) {
						return MarlaGameSources::gameMatchesPlatform($g, $barcode_platform);
					}));
					if ($platform_matches) {
						$igdb_matches = $platform_matches;
					}
				}

				foreach ($igdb_matches as &$g) {
					$g['matched_barcode'] = $canonical_upc;
					$g['barcode_product_title'] = $upc_prod['title'];
					$g['barcode_platform'] = $barcode_platform;
				}
				unset($g);
				$igdb = array_merge($igdb, $igdb_matches);

				if (!$igdb_matches) {
					$igdb[] = [
						'igdb_id' => null,
						'title' => $clean_title,
						'summary' => $upc_prod['description'],
						'developers' => [],
						'publishers' => array_filter([$upc_prod['brand']]),
						'platforms' => $barcode_platform ? [['name' => $barcode_platform]] : [],
						'game_type' => 0,
						'game_type_label' => $upc_prod['category'] ?: 'Retail Product',
						'popularity' => 0,
						'same_work_ids' => [],
						'cover_thumb' => $upc_prod['images'][0] ?? '',
						'cover_full' => $upc_prod['images'][0] ?? '',
						'matched_barcode' => $canonical_upc,
						'from_barcode' => true,
						'barcode_product_title' => $upc_prod['title'],
						'barcode_platform' => $barcode_platform,
						'url' => '',
					];
				}
			}
		}

		// 4. If plain text or numeric ID query without hit: standard search
		if ($detected_type === 'text') {
			if (ctype_digit($raw) && strlen($raw) >= 1 && strlen($raw) <= 7) {
				if ($game = $this->sources->getGame((int)$raw)) {
					$game['direct_match'] = true;
					$game['badge'] = "Direct IGDB #{$raw}";
					$igdb[] = $game;
				}
			}

			$local_works = $this->localWorks($raw);
			$local = array_merge($local, $local_works);

			$igdb_results = $this->sources->searchGames($raw);
			$igdb = array_merge($igdb, $igdb_results);
		}

		// Deduplicate and decorate IGDB results against catalog
		$in_catalog = $this->worksByIgdbId(array_merge([], ...array_column($igdb, 'same_work_ids')));
		$known = $this->describeWorks(array_values(array_diff(array_unique($in_catalog), array_column($local, 'occurrence_id'))));
		$local = array_merge($local, $known);
		$by_id = array_column($local, null, 'occurrence_id');
		$local_titles = [];
		foreach ($local as $w) { $local_titles[mb_strtolower($w['title'])] = true; }
		foreach ($igdb as &$g) {
			$g['in_catalog'] = null;
			foreach ($g['same_work_ids'] ?? [] as $sid) {
				if (isset($in_catalog[$sid])) { $g['in_catalog'] = $by_id[$in_catalog[$sid]] ?? null; break; }
			}
			$g['title_in_catalog'] = !$g['in_catalog'] && isset($local_titles[mb_strtolower($g['title'] ?? '')]);
		}
		unset($g);

		return $this->json([
			'local' => array_values(array_column($local, null, 'occurrence_id')),
			'igdb' => $igdb,
			'igdb_available' => $this->sources->haveIGDB(),
			'detected_type' => $detected_type,
			'detected_value' => (string)$detected_val,
			'scanned_barcode' => $scanned_barcode,
			'scanned_platform' => $barcode_platform,
		]);
	}

	public function Covers() {
		$igdb_id = $this->request->getParameter('igdb_id', pInteger);
		$title = trim($this->request->getParameter('title', pString));
		$sgdb_game_id = $this->request->getParameter('sgdb_game_id', pInteger);

		$igdb = [];
		if ($igdb_id && ($g = $this->sources->getGame($igdb_id)) && $g['cover_full']) {
			$igdb[] = ['source' => 'igdb', 'url' => $g['cover_full'], 'thumb' => $g['cover_thumb']];
		}
		$games = $title ? $this->sources->steamGridGames($title) : [];
		if (!$sgdb_game_id && $games) { $sgdb_game_id = $games[0]['id']; }
		$posters = $sgdb_game_id ? $this->sources->steamGridPosters($sgdb_game_id) : [];
		return $this->json(['igdb' => $igdb, 'sgdb_games' => $games, 'sgdb_game_id' => $sgdb_game_id ?: null, 'sgdb' => $posters]);
	}

	private function computeNextIdno(string $lot) : string {
		$max = 0;
		foreach ($this->rows("SELECT idno FROM ca_objects WHERE deleted = 0 AND idno LIKE ?", [str_replace(['%', '_'], ['\%', '\_'], $lot) . '.%']) as $r) {
			if (preg_match('/^' . preg_quote($lot, '/') . '\.([0-9]+)$/', $r['idno'], $m)) { $max = max($max, (int)$m[1]); }
		}
		return $lot . '.' . ($max + 1);
	}

	private function lotStub(int $lot_id) : ?string {
		$r = $this->rows("SELECT idno_stub FROM ca_object_lots WHERE lot_id = ? AND deleted = 0", [$lot_id]);
		return $r ? $r[0]['idno_stub'] : null;
	}

	private function depictsTypeId() : ?int {
		$r = $this->rows("SELECT type_id FROM ca_relationship_types WHERE type_code = 'depicts' AND table_num = ?",
			[Datamodel::getTableNum('ca_object_representations_x_occurrences')]);
		return $r ? (int)$r[0]['type_id'] : null;
	}

	/** Is this lot number (YEAR.N) already used? For the live check on the new-lot screen. */
	public function LotExists() {
		$stub = trim($this->request->getParameter('idno_stub', pString));
		return $this->json(['taken' => (bool)$this->rows("SELECT 1 FROM ca_object_lots WHERE idno_stub = ? AND deleted = 0", [$stub])]);
	}

	/** Live check for the accession number box: is it well formed, and is it already used? */
	public function IdnoExists() {
		$idno = trim($this->request->getParameter('idno', pString));
		return $this->json(['valid' => (bool)preg_match(self::ACCESSION_RE, $idno),
		                    'taken' => $idno !== '' && (bool)ca_objects::find(['idno' => $idno, 'deleted' => 0], ['returnAs' => 'count'])]);
	}

	public function NextIdno() {
		$stub = $this->lotStub((int)$this->request->getParameter('lot_id', pInteger));
		return $this->json(['idno' => $stub ? $this->computeNextIdno($stub) : null]);
	}

	# -------------------------------------------------------
	/** A lot year as four digits (404 -> 0404), or null if it is not 1-4 digits. */
	private static function padYear(string $year) : ?string {
		return preg_match('/^[0-9]{1,4}$/', trim($year)) ? str_pad(trim($year), 4, '0', STR_PAD_LEFT) : null;
	}

	/** The next free batch number for a lot year (YEAR.N): the highest N in use plus one. */
	private function freeLotBatch(string $year) : int {
		$max = 0;
		foreach ($this->rows("SELECT idno_stub FROM ca_object_lots WHERE deleted = 0 AND idno_stub LIKE ?", [str_replace(['%', '_'], ['\\%', '\\_'], $year) . '.%']) as $r) {
			if (preg_match('/^' . preg_quote($year, '/') . '\.([0-9]+)$/', $r['idno_stub'], $m)) { $max = max($max, (int)$m[1]); }
		}
		return $max + 1;
	}

	/** The suggested batch number for the year typed on the new-lot form. */
	public function NextLotBatch() {
		$year = self::padYear($this->request->getParameter('year', pString));
		return $this->json(['batch' => $year !== null ? $this->freeLotBatch($year) : null]);
	}

	/**
	 * The donor as an entity of the chosen type (Individual / Organization): an existing one with the
	 * same name and type is reused, otherwise a new one is made. Runs inside the lot's transaction.
	 */
	private function donorEntityId(string $name, int $type_id, bool $is_person, Transaction $trans, ?string &$error, bool &$was_new = false, array $contact = []) : ?int {
		return MarlaDonorHelper::resolveOrUpdateDonor($this->db, $name, $type_id, $is_person, $trans, $error, $was_new, $contact);
	}

	/** Find or create an Entity (Organization or Individual) by display name. */
	public function resolveEntityId(string $name, string $entity_type_idno = 'organization', ?Transaction $trans = null) : ?int {
		$name = trim($name);
		if ($name === '') { return null; }

		foreach ($this->rows("SELECT e.entity_id FROM ca_entities e
		                      JOIN ca_entity_labels l ON l.entity_id = e.entity_id AND l.is_preferred = 1
		                      WHERE e.deleted = 0 AND l.displayname = ? LIMIT 1", [$name]) as $r) {
			return (int)$r['entity_id'];
		}

		$is_person = ($entity_type_idno === 'individual');
		$prefix = $is_person ? 'ind_' : 'org_';
		$slug = trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($name)), '_') ?: 'entity';
		$idno = $prefix . substr($slug, 0, 30);
		for ($n = 2; $this->rows("SELECT 1 FROM ca_entities WHERE idno = ? AND deleted = 0", [$idno]); $n++) {
			$idno = $prefix . substr($slug, 0, 26) . '_' . $n;
		}

		$t = new ca_entities();
		if ($trans) { $t->setTransaction($trans); }
		$t->setMode(ACCESS_WRITE);
		$type_id = caGetListItemID('entity_types', $entity_type_idno) ?: (caGetListItemID('entity_types', 'organization') ?: 1);
		$t->set(['type_id' => $type_id, 'idno' => $idno, 'status' => 0, 'access' => 1]);
		$t->insert();
		if ($t->numErrors()) { return null; }
		$eid = (int)$t->getPrimaryKey();
		if ($is_person) {
			$parts = preg_split('/\s+/u', $name);
			$surname = array_pop($parts);
			$label = ['forename' => join(' ', $parts), 'surname' => $surname, 'displayname' => $name];
		} else {
			$label = ['forename' => '', 'surname' => $name, 'displayname' => $name];
		}
		$t->addLabel($label, ca_locales::getDefaultCataloguingLocaleID(), null, true);
		return $eid;
	}

	/**
	 * Find or create an Organization entity by name.
	 */
	public function resolveOrgEntityId(string $name, ?Transaction $trans = null) : ?int {
		return $this->resolveEntityId($name, 'organization', $trans);
	}

	private function pickRelTypeCode(int $table_num, array $candidates) : string {
		foreach ($candidates as $code) {
			if ($this->rows("SELECT type_id FROM ca_relationship_types WHERE table_num = ? AND type_code = ? LIMIT 1", [$table_num, $code])) {
				return $code;
			}
		}
		return $candidates[0];
	}

	/**
	 * A new lot typed on the intake screen, checked before creation (either standalone via NewLot
	 * or together with an item via Save). Returns [fields, errors].
	 */
	private function checkNewLot() : array {
		$p = function ($name) { return trim($this->request->getParameter($name, pString)); };
		$errors = [];
		$year = self::padYear($p('lot_year'));
		$batch = $p('lot_batch');
		$name = $p('lot_name');
		$donor = self::norm($p('donor_name'));
		$donor_email = $p('donor_email');
		$donor_phone1 = $p('donor_phone1');
		$donor_phone2 = $p('donor_phone2');
		$donor2 = self::norm($p('donor2_name'));
		$on_behalf = self::norm($p('on_behalf_name'));
		$type = null;
		foreach ($this->terms('object_lot_types') as $t) { if ($t['idno'] === $p('lot_type')) { $type = (int)$t['item_id']; } }
		$lot_status_id = null;
		$raw_lot_status = $p('lot_status');
		if ($raw_lot_status !== '') {
			foreach ($this->terms('object_lot_statuses') as $st) {
				if ($st['idno'] === $raw_lot_status || (string)$st['item_id'] === $raw_lot_status) { $lot_status_id = (int)$st['item_id']; }
			}
			if (!$lot_status_id) { $errors[] = _t('Unknown lot status.'); }
		}
		$deed_signed_date = $p('deed_signed_date');
		$iu_foundation_sent_id = (int)$p('iu_foundation_sent_id') ?: null;
		if ($iu_foundation_sent_id && !in_array($iu_foundation_sent_id, $this->itemIds('marla_yes_no'), true)) {
			$errors[] = _t('Unknown IU Foundation status.');
		}
		$entity_type_map = [];
		foreach ($this->terms('entity_types') as $t) { $entity_type_map[$t['idno']] = (int)$t['item_id']; }
		$donor_type_idno = $p('donor_type') ?: 'individual';
		$donor_type = $entity_type_map[$donor_type_idno] ?? null;
		$donor2_type_idno = $p('donor2_type') ?: 'individual';
		$donor2_type = $entity_type_map[$donor2_type_idno] ?? ($entity_type_map['individual'] ?? null);
		$on_behalf_type_idno = $p('on_behalf_type') ?: 'organization';
		$on_behalf_type = $entity_type_map[$on_behalf_type_idno] ?? ($entity_type_map['organization'] ?? null);

		$stub = null;
		if ($year === null) { $errors[] = _t('Enter the lot year (up to four digits, numbers only).'); }
		elseif ($batch !== '' && !preg_match('/^[0-9]{1,6}$/', $batch)) { $errors[] = _t('The batch number is numbers only.'); }
		else {
			// An untouched batch box means automatic: the next free number, as on the regular lot screen.
			$stub = $year . '.' . ($batch !== '' ? $batch : $this->freeLotBatch($year));
			if ($this->rows("SELECT 1 FROM ca_object_lots WHERE idno_stub = ? AND deleted = 0", [$stub])) { $errors[] = _t('Lot %1 already exists.', $stub); }
		}
		if ($name === '') {
			if ($stub && $donor !== '') { $name = "Accession Lot {$stub} ({$donor})"; }
			else { $errors[] = _t('Describe the new lot (or enter Donor 1).'); }
		}
		if (!$type) { $errors[] = _t('Choose how the new lot arrived.'); }
		if ($donor !== '' && !$donor_type) { $errors[] = _t('Choose whether Donor 1 is an individual or an organization.'); }
		if ($donor === '' && ($donor_email !== '' || $donor_phone1 !== '' || $donor_phone2 !== '' || $donor2 !== '')) {
			$errors[] = _t('Enter Donor 1 before adding donor contact details or a second donor.');
		}
		if ($donor2 !== '' && !$donor2_type) { $errors[] = _t('Choose whether Donor 2 is an individual or an organization.'); }
		if ($on_behalf !== '' && !$on_behalf_type) { $errors[] = _t('Choose whether "On behalf of" is an individual or an organization.'); }
		return [[
			'stub' => $stub, 'name' => $name, 'type' => $type, 'lot_status_id' => $lot_status_id,
			'deed_signed_date' => $deed_signed_date, 'iu_foundation_sent_id' => $iu_foundation_sent_id,
			'donor' => $donor, 'donor_type' => $donor_type, 'donor_is_person' => $donor_type_idno === 'individual',
			'donor_email' => $donor_email, 'donor_phone1' => $donor_phone1, 'donor_phone2' => $donor_phone2,
			'donor2' => $donor2, 'donor2_type' => $donor2_type, 'donor2_is_person' => $donor2_type_idno === 'individual',
			'on_behalf' => $on_behalf, 'on_behalf_type' => $on_behalf_type, 'on_behalf_is_person' => $on_behalf_type_idno === 'individual',
		], $errors];
	}

	/** Creates the checked lot (and donors / on-behalf-of) inside the caller's transaction; the lot's id, or null with $error set. */
	private function insertLot(array $lot, Transaction $trans, ?string &$error, array &$donor_info = []) : ?int {
		$t = new ca_object_lots();
		$t->setTransaction($trans);
		$t->setMode(ACCESS_WRITE);
		$fields = ['type_id' => $lot['type'], 'idno_stub' => $lot['stub'], 'status' => 0, 'access' => 0];
		if (!empty($lot['lot_status_id']) && $t->hasField('lot_status_id')) {
			$fields['lot_status_id'] = (int)$lot['lot_status_id'];
		}
		$t->set($fields);
		$t->insert();
		if (!$t->numErrors()) { $t->addLabel(['name' => $lot['name']], ca_locales::getDefaultCataloguingLocaleID(), null, true); }
		if (!$t->numErrors()) {
			if (!empty($lot['deed_signed_date'])) {
				$t->addAttribute(['deed_signed_date' => $lot['deed_signed_date']], 'deed_signed_date');
			}
			if (!empty($lot['iu_foundation_sent_id'])) {
				$t->addAttribute(['iu_foundation_sent' => (int)$lot['iu_foundation_sent_id']], 'iu_foundation_sent');
			}
			$t->update();
		}
		if (!$t->numErrors()) {
			if (!MarlaDonorHelper::syncLotEntities($t, $lot, $this->db, $trans, false, $error, $donor_info)) {
				return null;
			}
		}
		if ($t->numErrors()) { $error = _t('Lot') . ': ' . join('; ', $t->getErrors()); return null; }
		return (int)$t->getPrimaryKey();
	}

	/** Standalone creation of an accession lot / donation batch (without requiring an object yet). */
	public function NewLot() {
		if (!caValidateCSRFToken($this->request)) {
			return $this->json(['ok' => false, 'errors' => [_t('Your session expired. Reload the page and try again.')]]);
		}
		if (!$this->request->user->canDoAction('can_create_ca_object_lots') && !$this->request->user->canDoAction('can_create_ca_objects')) {
			return $this->json(['ok' => false, 'errors' => [_t('Permission denied creating accession lots.')]]);
		}
		[$new_lot_fields, $errors] = $this->checkNewLot();
		if ($errors) {
			return $this->json(['ok' => false, 'errors' => $errors]);
		}
		$trans = new Transaction($this->db);
		$donor_info = [];
		$lot_err = null;
		$lot_id = $this->insertLot($new_lot_fields, $trans, $lot_err, $donor_info);
		if (!$lot_id) {
			$trans->rollback();
			return $this->json(['ok' => false, 'errors' => [$lot_err ?: _t('Could not create lot.')]]);
		}
		$trans->commit();
		$stub = $new_lot_fields['stub'];
		return $this->json([
			'ok' => true,
			'lot' => [
				'lot_id' => $lot_id,
				'idno_stub' => $stub,
				'name' => $new_lot_fields['name'],
				'donors' => $donor_info['all_names'] ?? ($donor_info['name'] ?? ''),
				'donor' => $donor_info ?: null,
				'editor_url' => caEditorUrl($this->request, 'ca_object_lots', $lot_id),
			],
			'next_idno' => $this->computeNextIdno($stub),
			'next_batch' => $this->freeLotBatch(explode('.', $stub)[0]),
			'donors' => $this->donorAutocompleteRows(),
			'csrf' => caGenerateCSRFToken($this->request),
		]);
	}

	# -------------------------------------------------------
	/**
	 * A platform from the form ("id:244" for a MARLA platform, "new:Linux" for one that is not in
	 * the list yet) as a marla_platforms item id. A new one is added to the list, inside the save's
	 * transaction, so a failed save leaves no stray term; the generic icon covers it publicly.
	 */
	private function resolvePlatform(string $token, Transaction $trans, array &$created) : ?int {
		$token = trim($token);
		if (strpos($token, 'id:') === 0) {
			$id = (int)substr($token, 3);
			return in_array($id, $this->itemIds('marla_platforms'), true) ? $id : null;
		}
		if (strpos($token, 'new:') !== 0) { return null; }
		$name = trim(preg_replace('/\s+/u', ' ', substr($token, 4)));
		if ($name === '' || mb_strlen($name) > 60) { return null; }
		$key = mb_strtolower($name);
		if (isset($created[$key])) { return $created[$key]; }
		foreach ($this->terms('marla_platforms') as $t) {
			if (mb_strtolower($t['label']) === $key || mb_strtolower($t['idno']) === $key) { return (int)$t['item_id']; }
		}
		$t_list = new ca_lists();
		$t_list->setTransaction($trans);
		$t_list->setMode(ACCESS_WRITE);
		if (!$t_list->load(['list_code' => 'marla_platforms'])) { return null; }
		$item = $t_list->addItem($name, true, false, null, null, $name, '', 0, 1);
		if (!$item || !$item->getPrimaryKey()) { return null; }
		$item->setMode(ACCESS_WRITE);
		$item->addLabel(['name_singular' => $name, 'name_plural' => $name], ca_locales::getDefaultCataloguingLocaleID(), null, true);
		return $created[$key] = (int)$item->getPrimaryKey();
	}

	private static function norm(string $s) : string {
		return trim(preg_replace('/\s+/u', ' ', $s));
	}

	/** Validate one image file array entry and move it to a temp path with proper extension. */
	private function validateImageUpload(array $f, string $label) : array {
		if (($f['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'] ?? '')) {
			return [null, _t('%1 did not upload. Try again.', $label)];
		}
		if (($f['size'] ?? 0) > 20 * 1024 * 1024) {
			return [null, _t('%1 is over 20 MB.', $label)];
		}
		$info = @getimagesize($f['tmp_name']);
		$ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? null;
		if (!$ext) {
			return [null, _t('%1 must be a JPEG, PNG, GIF or WebP image.', $label)];
		}
		$path = tempnam(sys_get_temp_dir(), 'marla_up_') . '.' . $ext;
		if (!move_uploaded_file($f['tmp_name'], $path)) {
			return [null, _t('%1 could not be stored.', $label)];
		}
		return [['path' => $path, 'name' => basename((string)($f['name'] ?? basename($path)))], null];
	}

	/** Validated local cover upload: [temp path with a proper extension] or [null, error]. */
	private function takeUpload() : array {
		$f = $_FILES['cover_file'] ?? null;
		if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) { return [null, _t('Choose an image file to upload, or pick another cover option.')]; }
		[$saved, $err] = $this->validateImageUpload($f, _t('The cover image'));
		return $err ? [null, $err] : [$saved['path'], null];
	}

	/** Validated physical copy photo uploads: [list of ['path'=>..., 'name'=>...], errors]. */
	private function takeCopyPhotos() : array {
		$raw = $_FILES['copy_photos'] ?? null;
		if (!$raw || empty($raw['name'])) { return [[], []]; }
		$names = is_array($raw['name']) ? $raw['name'] : [$raw['name']];
		$tmps = is_array($raw['tmp_name']) ? $raw['tmp_name'] : [$raw['tmp_name']];
		$errs = is_array($raw['error']) ? $raw['error'] : [$raw['error']];
		$sizes = is_array($raw['size']) ? $raw['size'] : [$raw['size']];

		$saved = [];
		$errors = [];
		foreach ($names as $i => $orig_name) {
			if (($errs[$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE || $orig_name === '') { continue; }
			$entry = [
				'name' => $orig_name,
				'tmp_name' => $tmps[$i] ?? '',
				'error' => $errs[$i] ?? UPLOAD_ERR_NO_FILE,
				'size' => $sizes[$i] ?? 0,
			];
			[$item, $err] = $this->validateImageUpload($entry, _t('Copy photo "%1"', (string)$orig_name));
			if ($err) { $errors[] = $err; }
			elseif ($item) { $saved[] = $item; }
		}
		return [$saved, $errors];
	}

	public function Save() {
		if (!caValidateCSRFToken($this->request)) {
			return $this->json(['ok' => false, 'errors' => [_t('Your session expired. Reload the page and try again.')]]);
		}
		$p = function ($name, $type = pString) { return $this->request->getParameter($name, $type); };
		$list = function ($name) { return array_values(array_filter(array_map('trim', (array)$this->request->getParameter($name, pArray)), 'strlen')); };
		$errors = [];

		// ---- the copy
		$archetype = trim($p('archetype')) ?: 'game';
		$title = trim($p('title'));
		$new_lot = $p('new_lot') === '1';
		$new_lot_fields = null;
		$donor_info = [];
		if ($new_lot) {
			// A lot typed on this screen is created together with the item, below.
			$lot_id = 0;
			[$new_lot_fields, $lot_errors] = $this->checkNewLot();
			$stub = $new_lot_fields['stub'];
			$errors = array_merge($errors, $lot_errors);
		} else {
			$lot_id = (int)$p('lot_id', pInteger);
			$stub = $this->lotStub($lot_id);
		}
		$location_id = (int)$p('location_id', pInteger) ?: null;
		$condition_id = (int)$p('condition_id', pInteger) ?: null;
		$tag_status_id = (int)$p('tag_status_id', pInteger) ?: null;
		$tagged_id = (int)$p('tagged_id', pInteger) ?: null;
		$region_id = (int)$p('region_id', pInteger) ?: null;
		$language_ids = array_values(array_unique(array_filter(array_map('intval', (array)$this->request->getParameter('language_ids', pArray)))));
		$class_ids = array_map('intval', (array)$this->request->getParameter('classification_ids', pArray));
		$condition_notes = trim($p('condition_notes'));
		$is_sealed = $p('is_sealed') === '1';
		$edition = trim($p('edition'));
		$platform_token = trim($p('platform'));
		$upc = trim($p('upc'));
		$isbn = trim($p('isbn'));
		$serial_number = trim($p('serial_number'));
		$mpn_code = trim($p('mpn_code'));
		$provenance_notes = trim($p('provenance_notes'));
		$copy_description = trim(str_replace("\r\n", "\n", $p('copy_description')));
		$copy_release_date = trim($p('copy_release_date'));

		if ($title === '') { $errors[] = _t('Enter the display title.'); }
		if (!$stub && !$new_lot) { $errors[] = _t('Choose the accession lot (donation batch).'); }
		foreach ([[$condition_id, 'marla_condition_grades', 'condition'], [$tag_status_id, 'marla_tag_status', 'label status'],
		          [$tagged_id, 'marla_yes_no', 'label affixed'], [$region_id, 'marla_regions', 'region']] as [$v, $lst, $what]) {
			if ($v && !in_array($v, $this->itemIds($lst))) { $errors[] = _t('Unknown %1.', $what); }
		}
		$language_ids = array_values(array_intersect($language_ids, $this->itemIds('marla_languages')));
		$class_ids = array_values(array_intersect($class_ids, $this->itemIds('marla_classifications')));
		$type_idno = $this->typeIdnoFor($class_ids);
		$type_id = $type_idno ? (int)caGetListItemID('object_types', $type_idno) : null;
		if (!$type_id) { $errors[] = _t('Tick at least one classification (for a game: Game, Video Game, Published Release).'); }
		if ($location_id && !$this->rows("SELECT 1 FROM ca_storage_locations WHERE location_id = ? AND deleted = 0", [$location_id])) {
			$errors[] = _t('Unknown shelf / location.');
		}
		$idno = trim($p('idno'));
		if ($stub) {
			if ($idno === '') { $idno = $this->computeNextIdno($stub); }
			if (!preg_match(self::ACCESSION_RE, $idno)) { $errors[] = _t("Accession number '%1' must look like YEAR.LOT.ITEM (e.g. 2024.12.3).", $idno); }
			elseif (strpos($idno, $stub . '.') !== 0) { $errors[] = _t("Accession number '%1' is not in lot %2.", $idno, $stub); }
			elseif (ca_objects::find(['idno' => $idno, 'deleted' => 0], ['returnAs' => 'count'])) { $errors[] = _t("Accession number '%1' is already used.", $idno); }
		}

		// ---- the Work: an existing one, or a draft the student has edited (prefilled from IGDB or blank)
		$work_mode = $p('work_mode');
		$work_id = null;
		$game = null;			// IGDB's own record, kept for provenance comparison and cover
		$w = null;
		if ($work_mode === 'existing') {
			$work_id = (int)$p('work_id', pInteger);
			if (!$work_id || !ca_occurrences::find(['occurrence_id' => $work_id, 'deleted' => 0], ['returnAs' => 'count'])) { $errors[] = _t('That Work no longer exists.'); }
		} elseif (in_array($work_mode, ['igdb', 'manual'], true)) {
			if ($work_mode === 'igdb') {
				$igdb_id = (int)$p('igdb_id', pInteger);
				if (!($game = $igdb_id ? $this->sources->getGame($igdb_id) : null)) {
					$errors[] = _t('Could not reach IGDB to confirm that game. Try again in a moment.');
				} elseif ($existing = $this->worksByIgdbId($game['same_work_ids'])) {
					$work_id = reset($existing); $game = null; $work_mode = 'existing';	// catalogued meanwhile: link, never duplicate
				}
			}
			if ($work_mode !== 'existing') {
				$w = ['title' => self::norm($p('w_title')), 'date' => self::norm($p('w_date')), 'dev' => self::norm($p('w_dev')),
				      'pub' => self::norm($p('w_pub')), 'desc' => trim(str_replace("\r\n", "\n", $p('w_desc'))),
				      'alts' => array_values(array_filter(array_map('trim', preg_split('/\R/u', $p('w_alts')))))];
				if ($w['title'] === '') { $errors[] = _t('Enter the Work title.'); }
				if (mb_strlen($w['title']) > 255) { $errors[] = _t('The Work title is too long.'); }
			}
		} elseif (in_array($type_idno, self::GAME_TYPES)) {
			$errors[] = _t('Games need a Playable Work. Search for it above, or choose "Not on IGDB" to enter it by hand.');
		}
		$credits = [];
		foreach (array_keys(self::CREDIT_LABELS) as $k) {
			if (($c = self::norm($p("c_{$k}"))) !== '') { $credits[$k] = mb_substr($c, 0, 500); }
		}

		$cover_source = $p('cover_source');
		$cover_url = (string)$p('cover_url');
		$cover_path = null;
		if ($w || (!$work_id && in_array($cover_source, ['openlibrary', 'upload'], true))) {
			if (!in_array($cover_source, ['igdb', 'steamgriddb', 'upload', 'openlibrary', 'none'], true)) { $cover_source = 'none'; }
			if ($cover_source === 'igdb' && !($game && $game['cover_full'])) { $cover_source = 'none'; }
			if ($cover_source === 'steamgriddb' && !MarlaGameSources::isAllowedImageUrl($cover_url)) { $errors[] = _t('Choose a SteamGridDB poster, or another cover option.'); }
			if ($cover_source === 'openlibrary' && !MarlaGameSources::isAllowedImageUrl($cover_url)) { $errors[] = _t('Invalid Open Library cover image.'); }
			if ($cover_source === 'upload' && !$errors) { [$cover_path, $up_err] = $this->takeUpload(); if ($up_err) { $errors[] = $up_err; } }
		}

		$copy_photo_files = [];
		if (!$errors) {
			[$copy_photo_files, $photo_errs] = $this->takeCopyPhotos();
			if ($photo_errs) { $errors = array_merge($errors, $photo_errs); }
		}

		$components_raw = $this->request->getParameter('components_json', pString);
		$components = $components_raw ? json_decode($components_raw, true) : [];
		if (!is_array($components)) { $components = []; }

		// Pre-validate child idnos for intra-batch and database collisions
		if ($stub && count($components) > 0) {
			$seen_comp_keys = [];
			foreach ($components as $c) {
				$ccode = strtoupper(trim((string)($c['code'] ?? '')));
				$cseq = (int)($c['seq'] ?? 1);
				if ($cseq <= 0) { $cseq = 1; }
				if (in_array($ccode, ['A', 'B', 'C', 'D', 'E', 'F'], true)) {
					$key = $ccode . $cseq;
					if (isset($seen_comp_keys[$key])) {
						$errors[] = _t("Duplicate component part '%1' in this item.", $key);
						continue;
					}
					$seen_comp_keys[$key] = true;
					$cidno = $idno . $key;
					if (ca_objects::find(['idno' => $cidno, 'deleted' => 0], ['returnAs' => 'count'])) {
						$errors[] = _t("Component accession number '%1' is already used.", $cidno);
					}
				}
			}
		}

		if ($errors) {
			if ($cover_path) { @unlink($cover_path); }
			foreach ($copy_photo_files as $cp) { @unlink($cp['path']); }
			return $this->json(['ok' => false, 'errors' => $errors]);
		}

		$locale_id = ca_locales::getDefaultCataloguingLocaleID();
		$trans = new Transaction($this->db);
		$fail = function ($model, $what) use (&$errors) {
			if ($model->numErrors()) { $errors[] = "{$what}: " . join('; ', $model->getErrors()); return true; }
			return false;
		};
		$work_created = false;
		$created_platforms = [];

		try {
			if ($new_lot) {
				$lot_err = null;
				if (!($lot_id = $this->insertLot($new_lot_fields, $trans, $lot_err, $donor_info))) { $errors[] = $lot_err; throw new Exception(); }
			}
			$platform_id = $platform_token !== '' ? $this->resolvePlatform($platform_token, $trans, $created_platforms) : null;
			if ($platform_token !== '' && !$platform_id) { $errors[] = _t('Unknown platform for this copy.'); throw new Exception(); }

			// Extract Work-level and Copy-level entities (support arrays and delimited text)
			$w_devs = $this->request->getParameter('w_devs', pArray) ?: [];
			if (!$w_devs && ($raw_wdev = trim($p('w_dev', pString)))) {
				$w_devs = preg_split('/\s*[,;\n]\s*/', $raw_wdev);
			}
			$w_devs = array_values(array_unique(array_filter(array_map('trim', (array)$w_devs))));

			$w_pubs = $this->request->getParameter('w_pubs', pArray) ?: [];
			if (!$w_pubs && ($raw_wpub = trim($p('w_pub', pString)))) {
				$w_pubs = preg_split('/\s*[,;\n]\s*/', $raw_wpub);
			}
			$w_pubs = array_values(array_unique(array_filter(array_map('trim', (array)$w_pubs))));

			$copy_devs = $this->request->getParameter('copy_devs', pArray) ?: [];
			if (!$copy_devs && ($raw_cdev = trim($p('copy_dev', pString)))) {
				$copy_devs = preg_split('/\s*[,;\n]\s*/', $raw_cdev);
			}
			$copy_devs = array_values(array_unique(array_filter(array_map('trim', (array)$copy_devs))));

			$copy_pubs = $this->request->getParameter('copy_pubs', pArray) ?: [];
			if (!$copy_pubs && ($raw_cpub = trim($p('copy_pub', pString)))) {
				$copy_pubs = preg_split('/\s*[,;\n]\s*/', $raw_cpub);
			}
			$copy_pubs = array_values(array_unique(array_filter(array_map('trim', (array)$copy_pubs))));

			// If release-specific entities are not provided, inherit from Work
			if (empty($copy_pubs) && !empty($w_pubs)) {
				$copy_pubs = $w_pubs;
			}
			if (empty($copy_devs) && !empty($w_devs)) {
				$copy_devs = $w_devs;
			}

			if ($w) {
				$t_work = new ca_occurrences();
				$t_work->setTransaction($trans);
				$t_work->set(['type_id' => self::WORK_TYPE, 'idno' => marlaIntakePlugin::newWorkIdno(), 'access' => 1, 'status' => 0]);
				$t_work->insert();
				if ($fail($t_work, _t('Work'))) { throw new Exception(); }
				$t_work->addLabel(['name' => $w['title']], $locale_id, null, true);
				$alts = $w['alts'];
				if (mb_strtolower($title) !== mb_strtolower($w['title'])) { array_unshift($alts, $title); }	// the printed title stays searchable
				$seen = [mb_strtolower($w['title']) => true];
				foreach (array_slice($alts, 0, 20) as $a) {
					$a = mb_substr($a, 0, 255);
					if (isset($seen[mb_strtolower($a)])) { continue; }
					$seen[mb_strtolower($a)] = true;
					$t_work->addLabel(['name' => $a], $locale_id, null, false);
				}

				// platforms: the draft's chips; the copy's own platform is always included
				$work_platforms = [];
				$token_ids = [];
				foreach ($list('w_platforms') as $tok) {
					if (($pid = $this->resolvePlatform($tok, $trans, $created_platforms))) { $work_platforms[$pid] = true; $token_ids[$tok] = $pid; }
				}
				if ($platform_id) { $work_platforms[$platform_id] = true; }
				$igdb_platform_ids = [];
				if ($game) {
					foreach ($game['platforms'] as $gp) {
						if ($gp['marla_item_id']) { $igdb_platform_ids[] = (int)$gp['marla_item_id']; }
						elseif (isset($token_ids['new:' . self::norm($gp['name'])])) { $igdb_platform_ids[] = $token_ids['new:' . self::norm($gp['name'])]; }	// IGDB platform MARLA's list lacked, created above
					}
				}

				// credit line: the IGDB attribution, then each credit the student wrote
				$note = '';
				if ($game) { $note = ($cover_source === 'igdb') ? 'Metadata and box art provided by IGDB (Twitch Interactive).' : 'Metadata provided by IGDB (Twitch Interactive).'; }
				if ($game && $cover_source === 'steamgriddb') { $note .= ' Poster art from SteamGridDB.'; }
				foreach ($credits as $k => $c) { $note .= ' ' . self::CREDIT_LABELS[$k] . ': ' . rtrim($c, '. ') . '.'; }
				$note = trim($note);

				if ($game) { $t_work->addAttribute(['igdb_id' => (string)$game['igdb_id']], 'igdb_id'); $t_work->addAttribute(['source_url' => $game['url']], 'source_url'); }
				if ($isbn !== '') { $t_work->addAttribute(['isbn_code' => $isbn], 'isbn_code'); }
				foreach (['desc' => 'description', 'date' => 'release_date'] as $field => $element) {
					if ($w[$field] !== '') { $t_work->addAttribute([$element => $w[$field]], $element); }
				}
				$dev_summary = !empty($w_devs) ? join(', ', $w_devs) : $w['dev'];
				if ($dev_summary !== '') { $t_work->addAttribute(['developer' => $dev_summary], 'developer'); }
				$pub_summary = !empty($w_pubs) ? join(', ', $w_pubs) : $w['pub'];
				if ($pub_summary !== '') { $t_work->addAttribute(['publisher' => $pub_summary], 'publisher'); }

				if ($note !== '') { $t_work->addAttribute(['attribution_note' => $note], 'attribution_note'); }
				if ($cover_source === 'steamgriddb' && ($sgdb_game_id = $p('sgdb_game_id', pInteger))) {
					$t_work->addAttribute(['steamgriddb_id' => (string)$sgdb_game_id], 'steamgriddb_id');
				}
				foreach (array_keys($work_platforms) as $item_id) { $t_work->addAttribute(['platform' => $item_id], 'platform'); }
				$t_work->update();
				if ($fail($t_work, _t('Work'))) { throw new Exception(); }
				$work_id = (int)$t_work->getPrimaryKey();
				$work_created = true;

				// Link Work Entities (ca_entities_x_occurrences)
				$work_creator_type = ($type_idno === 'publication_text') ? 'individual' : 'organization';
				$work_creator_rel = ($type_idno === 'publication_text')
					? $this->pickRelTypeCode(22, ['author', 'creator', 'developer'])
					: 'developer';
				foreach ($w_devs as $dev_name) {
					if ($eid = $this->resolveEntityId($dev_name, $work_creator_type, $trans)) {
						$t_work->addRelationship('ca_entities', $eid, $work_creator_rel);
					}
				}
				foreach ($w_pubs as $pub_name) {
					if ($eid = $this->resolveOrgEntityId($pub_name, $trans)) {
						$t_work->addRelationship('ca_entities', $eid, 'publisher');
					}
				}

				// Provenance. Anything the student typed or changed is internal; a field left exactly as
				// IGDB gave it is igdb. The comparison uses IGDB's own record, fetched above, not the browser.
				$tdb = $trans->getDb();
				$tdb->query("UPDATE ca_attributes SET value_source = 'internal' WHERE table_num = 67 AND row_id = ?", [$work_id]);
				$set_source = function ($element, $source) use ($tdb, $work_id) {
					$tdb->query("UPDATE ca_attributes SET value_source = ? WHERE table_num = 67 AND row_id = ?
					             AND element_id = (SELECT element_id FROM ca_metadata_elements WHERE element_code = ?)", [$source, $work_id, $element]);
				};
				if ($game) {
					$set_source('igdb_id', 'igdb'); $set_source('source_url', 'igdb');
					$igdb_devs = array_values(array_filter(array_map('trim', $game['developers'] ?? [])));
					$igdb_pubs = array_values(array_filter(array_map('trim', $game['publishers'] ?? [])));
					$same = ['description' => self::norm($game['summary']) === self::norm($w['desc']),
					         'release_date' => $game['release_date'] === $w['date'],
					         'developer' => (count(array_diff($igdb_devs, $w_devs)) === 0 && count(array_diff($w_devs, $igdb_devs)) === 0),
					         'publisher' => (count(array_diff($igdb_pubs, $w_pubs)) === 0 && count(array_diff($w_pubs, $igdb_pubs)) === 0)];
					foreach ($same as $element => $is_same) { if ($is_same) { $set_source($element, 'igdb'); } }
					if (!$credits) { $set_source('attribution_note', 'igdb'); }
					if ($igdb_platform_ids) {
						$tdb->query("UPDATE ca_attributes a JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id
						             SET a.value_source = 'igdb'
						             WHERE a.table_num = 67 AND a.row_id = ? AND a.element_id = (SELECT element_id FROM ca_metadata_elements WHERE element_code = 'platform')
						               AND v.item_id IN (?)", [$work_id, $igdb_platform_ids]);
					}
				}
				if ($cover_source === 'steamgriddb') { $set_source('steamgriddb_id', 'steamgriddb'); }
			}

			if ($is_sealed) {
				$mint_id = caGetListItemID('marla_condition_grades', 'mint');
				$untested_id = caGetListItemID('marla_condition_grades', 'untested');
				if ($mint_id && (!$condition_id || $condition_id === $untested_id)) {
					$condition_id = $mint_id;
				}
				if (stripos($condition_notes, 'factory sealed') === false) {
					$condition_notes = $condition_notes !== '' ? "Factory Sealed. {$condition_notes}" : 'Factory Sealed';
				}
			}

			$t = new ca_objects();
			$t->setTransaction($trans);
			$t->set(['type_id' => $type_id, 'idno' => $idno, 'lot_id' => $lot_id, 'access' => 1, 'status' => 0]);
			$t->insert();
			if ($fail($t, $idno)) { throw new Exception(); }
			$t->addLabel(['name' => $title], $locale_id, null, true);
			$attrs = [
				'platform' => $platform_id,
				'condition_grade' => $condition_id ?: caGetListItemID('marla_condition_grades', 'untested'),
				'tag_status' => $tag_status_id,
				'tagged_flag' => $tagged_id ?: caGetListItemID('marla_yes_no', '2_no'),
				'condition_notes' => $condition_notes,
				'edition_variant' => $edition,
				'region_code' => $region_id,
				'upc_barcode' => $upc,
				'isbn_code' => $isbn,
				'serial_number' => $serial_number,
				'mpn_code' => $mpn_code,
				'provenance_notes' => $provenance_notes,
				'description' => $copy_description,
				'release_date' => $copy_release_date,
			];
			foreach ($attrs as $element => $v) { if ($v !== '' && $v !== null) { $t->addAttribute([$element => $v], $element); } }
			foreach ($language_ids as $lid) { $t->addAttribute(['language' => $lid], 'language'); }
			foreach ($class_ids as $c) { $t->addAttribute(['marla_classification' => $c], 'marla_classification'); }
			$t->update();
			if ($fail($t, $idno)) { throw new Exception(); }
			if ($location_id) { $t->addRelationship('ca_storage_locations', $location_id, 'stored_at'); }
			if ($work_id) { $t->addRelationship('ca_occurrences', $work_id, 'contains_ip'); }

			$is_book_item = ($type_idno === 'publication_text' || $archetype === 'book');
			$copy_authors = $this->request->getParameter('copy_authors', pArray) ?: [];
			if (!$copy_authors && ($raw_cauth = trim((string)$p('copy_author', pString)))) {
				$copy_authors = preg_split('/\s*[,;\n]\s*/', $raw_cauth);
			}
			$copy_authors = array_values(array_unique(array_filter(array_map('trim', (array)$copy_authors))));

			// Link Release Entities (ca_objects_x_entities)
			foreach ($copy_pubs as $pub_name) {
				if ($eid = $this->resolveOrgEntityId($pub_name, $trans)) {
					$t->addRelationship('ca_entities', $eid, 'publisher');
				}
			}
			if ($is_book_item) {
				$book_authors = !empty($copy_authors) ? $copy_authors : $copy_devs;
				$author_rel = $this->pickRelTypeCode(59, ['author', 'creator', 'developer']);
				foreach ($book_authors as $author_name) {
					if ($eid = $this->resolveEntityId($author_name, 'individual', $trans)) {
						$t->addRelationship('ca_entities', $eid, $author_rel);
					}
				}
			} else {
				foreach ($copy_devs as $dev_name) {
					if ($eid = $this->resolveOrgEntityId($dev_name, $trans)) {
						$t->addRelationship('ca_entities', $eid, 'developer');
					}
				}
			}
			if ($fail($t, $idno)) { throw new Exception(); }
			$object_id = (int)$t->getPrimaryKey();
			$trans->getDb()->query("UPDATE ca_attributes SET value_source = 'internal' WHERE table_num = 57 AND row_id = ?", [$object_id]);

			// Create Child Component Parts (A-F) inside the same atomic transaction
			$created_components = [];
			$part_type_map = [
				'A' => caGetListItemID('object_types', 'part_a_content'),
				'B' => caGetListItemID('object_types', 'part_b_box'),
				'C' => caGetListItemID('object_types', 'part_c_manual'),
				'D' => caGetListItemID('object_types', 'part_d_ephemera'),
				'E' => caGetListItemID('object_types', 'part_e_peripheral'),
				'F' => caGetListItemID('object_types', 'part_f_bonus'),
			];

			foreach ($components as $comp) {
				$code = strtoupper(trim((string)($comp['code'] ?? '')));
				if (!isset($part_type_map[$code])) { continue; }
				$seq = (int)($comp['seq'] ?? 1);
				if ($seq <= 0) { $seq = 1; }
				$child_idno = $idno . $code . $seq;
				$comp_name = trim((string)($comp['name'] ?? ''));
				if ($comp_name === '') {
					$default_names = [
						'A' => 'Game Media',
						'B' => 'Game Box / Case',
						'C' => 'Instruction Manual',
						'D' => 'Peripheral / Controller',
						'E' => 'Cable / Adapter',
						'F' => 'Non-Printed Ephemera'
					];
					$comp_name = $default_names[$code] ?? "Part {$code}{$seq}";
				}
				$full_child_title = "[{$title}] {$comp_name}";

				$t_child = new ca_objects();
				$t_child->setTransaction($trans);
				$t_child->set([
					'parent_id' => $object_id,
					'type_id' => $part_type_map[$code],
					'idno' => $child_idno,
					'lot_id' => $lot_id,
					'access' => 1,
					'status' => 0
				]);
				$t_child->insert();
				if ($fail($t_child, $child_idno)) { throw new Exception(); }
				$t_child->addLabel(['name' => $full_child_title], $locale_id, null, true);

				$c_cond = !empty($comp['condition_id']) ? (int)$comp['condition_id'] : ($condition_id ?: caGetListItemID('marla_condition_grades', 'untested'));
				$c_tag = !empty($comp['tagged_id']) ? (int)$comp['tagged_id'] : ($tagged_id ?: caGetListItemID('marla_yes_no', '2_no'));
				$c_tag_status = !empty($comp['tag_status_id']) ? (int)$comp['tag_status_id'] : $tag_status_id;
				$c_notes = trim((string)($comp['notes'] ?? ''));

				$c_attrs = [
					'part_code' => $code,
					'part_sequence' => (string)$seq,
					'condition_grade' => $c_cond,
					'tagged_flag' => $c_tag,
					'tag_status' => $c_tag_status,
					'condition_notes' => $c_notes,
					'platform' => $platform_id,
				];
				if ($code === 'A') {
					$role_val = trim((string)($comp['media_role'] ?? $comp['role'] ?? ''));
					if ($role_val !== '') { $c_attrs['media_role'] = $role_val; }
					if (!empty($comp['rom_md5'])) { $c_attrs['rom_md5'] = strtolower(trim((string)$comp['rom_md5'])); }
					if (!empty($comp['rom_crc32'])) { $c_attrs['rom_crc32'] = strtoupper(trim((string)$comp['rom_crc32'])); }
				}
				foreach ($c_attrs as $el => $val) {
					if ($val !== '' && $val !== null) { $t_child->addAttribute([$el => $val], $el); }
				}
				$t_child->update();
				if ($fail($t_child, $child_idno)) { throw new Exception(); }

				// Storage location: override or inherit from parent
				$c_loc_id = !empty($comp['location_id']) ? (int)$comp['location_id'] : $location_id;
				if ($c_loc_id) {
					$t_child->addRelationship('ca_storage_locations', $c_loc_id, 'stored_at');
				}

				// If Part A (Media), link to Playable Work
				if ($code === 'A') {
					$c_work_id = !empty($comp['work_id']) ? (int)$comp['work_id'] : $work_id;
					if ($c_work_id) {
						$t_child->addRelationship('ca_occurrences', $c_work_id, 'contains_ip');
					}
				}

				if ($fail($t_child, $child_idno)) { throw new Exception(); }
				$child_obj_id = (int)$t_child->getPrimaryKey();
				$trans->getDb()->query("UPDATE ca_attributes SET value_source = 'internal' WHERE table_num = 57 AND row_id = ?", [$child_obj_id]);
				$created_components[] = [
					'id' => $child_obj_id,
					'idno' => $child_idno,
					'name' => $comp_name,
					'code' => $code,
					'seq' => $seq
				];
			}

			$trans->commit();
		} catch (Exception $e) {
			$trans->rollback();
			if ($cover_path) { @unlink($cover_path); }
			foreach ($copy_photo_files as $cp) { @unlink($cp['path']); }
			if (!$errors) { $errors[] = $e->getMessage() ?: _t('Could not save.'); }
			return $this->json(['ok' => false, 'errors' => $errors]);
		}

		// Media attachments after atomic commit: downloaded covers or copy photos never abort a valid DB save.
		$warnings = [];
		$front_type_id = caGetListItemID('object_representation_types', 'front');
		$t_work = $work_id ? new ca_occurrences($work_id) : null;
		if ($work_created && $cover_source !== 'none') {
			$src = ['igdb' => 'igdb', 'steamgriddb' => 'steamgriddb', 'upload' => 'internal', 'openlibrary' => 'openlibrary'][$cover_source] ?? 'internal';
			$path = $cover_path;
			$name = $cover_path ? basename($_FILES['cover_file']['name'] ?? 'cover') : null;
			if (!$path) {
				$url = in_array($cover_source, ['steamgriddb', 'openlibrary']) ? $cover_url : ($game ? $game['cover_full'] : $cover_url);
				$path = MarlaGameSources::download($url);
				$name = basename(parse_url($url, PHP_URL_PATH));
			}
			if ($path) {
				$rep_id = $t_work->addRepresentation($path, $front_type_id, $locale_id, 4, 1, true,
					['source_id' => caGetListItemID('object_representation_sources', $src)], ['type_id' => $this->depictsTypeId(), 'original_filename' => $name]);
				@unlink($path);
				$cover_path = null;
				if (!$rep_id) { $warnings[] = _t('Cover art could not be attached: %1', join('; ', $t_work->getErrors())); }
			} else {
				$warnings[] = _t('Cover art could not be downloaded. Add it later from the Work editor.');
			}
		}

		// Attach uploaded physical copy photos directly to ca_objects (first photo becomes primary)
		$copy_has_own_media = false;
		$t_saved_obj = new ca_objects($object_id);
		$t_saved_obj->setMode(ACCESS_WRITE);
		$internal_src_id = caGetListItemID('object_representation_sources', 'internal');
		foreach ($copy_photo_files as $idx => $cp) {
			$rep_id = $t_saved_obj->addRepresentation(
				$cp['path'],
				$front_type_id,
				$locale_id,
				4,
				1,
				($idx === 0),
				$internal_src_id ? ['source_id' => $internal_src_id] : null,
				['original_filename' => $cp['name']]
			);
			@unlink($cp['path']);
			if (!$rep_id) {
				$warnings[] = _t('Copy photo "%1" could not be attached: %2', $cp['name'], join('; ', $t_saved_obj->getErrors()));
			} else {
				$copy_has_own_media = true;
			}
		}

		// Standalone Book / non-Work cover fallback onto ca_objects if no physical copy photos were attached
		if (!$copy_has_own_media && !$t_work && in_array($cover_source, ['openlibrary', 'upload'], true)) {
			$src = ($cover_source === 'openlibrary') ? 'openlibrary' : 'internal';
			$path = $cover_path;
			$name = $cover_path ? basename($_FILES['cover_file']['name'] ?? 'cover') : null;
			if (!$path && $cover_source === 'openlibrary') {
				$path = MarlaGameSources::download($cover_url);
				$name = basename(parse_url($cover_url, PHP_URL_PATH));
			}
			if ($path) {
				$src_id = caGetListItemID('object_representation_sources', $src);
				$rep_id = $t_saved_obj->addRepresentation($path, $front_type_id, $locale_id, 4, 1, true,
					$src_id ? ['source_id' => $src_id] : null, ['original_filename' => $name]);
				@unlink($path);
				if ($rep_id) { $copy_has_own_media = true; }
				else { $warnings[] = _t('Cover art could not be attached: %1', join('; ', $t_saved_obj->getErrors())); }
			} elseif ($cover_source === 'openlibrary') {
				$warnings[] = _t('Cover art could not be downloaded.');
			}
		}

		// Like the rest of the catalog, the artifact shows its Work's cover only if it has no photos of its own.
		if (!$copy_has_own_media && $t_work && ($rep = $t_work->getPrimaryRepresentation(['thumbnail']))) {
			$t_saved_obj->linkRepresentation((int)$rep['representation_id'], true);
		}

		return $this->json([
			'ok' => true,
			'warnings' => $warnings,
			'object' => ['id' => $object_id, 'idno' => $idno, 'title' => $title,
			             'editor_url' => caEditorUrl($this->request, 'ca_objects', $object_id)],
			'components' => $created_components,
			'work' => $work_id ? ['id' => $work_id, 'title' => $t_work->get('ca_occurrences.preferred_labels.name'), 'created' => $work_created,
			                      'editor_url' => caEditorUrl($this->request, 'ca_occurrences', $work_id)] : null,
			'new_platforms' => array_values(array_filter($this->terms('marla_platforms'), function ($t) use ($created_platforms) {
				return in_array((int)$t['item_id'], $created_platforms, true);
			})),
			'next_idno' => $this->computeNextIdno($stub),
			'lot' => $new_lot ? ['lot_id' => $lot_id, 'idno_stub' => $stub, 'name' => $new_lot_fields['name'], 'donors' => $donor_info['all_names'] ?? ($donor_info['name'] ?? ''), 'donor' => $donor_info ?: null, 'editor_url' => caEditorUrl($this->request, 'ca_object_lots', $lot_id)] : null,
			'next_batch' => $new_lot ? $this->freeLotBatch(explode('.', $stub)[0]) : null,
			'donors' => $new_lot ? $this->donorAutocompleteRows() : null,
			'csrf' => caGenerateCSRFToken($this->request),
		]);
	}
}
