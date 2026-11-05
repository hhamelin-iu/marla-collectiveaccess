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
require_once(__CA_APP_DIR__ . '/plugins/marlaIntake/marlaIntakePlugin.php');

class IntakeController extends ActionController {
	const WORK_TYPE = 'software_ip';
	const GAME_TYPES = ['game_release', 'tabletop_game'];	// must link a Work

	/**
	 * Record type from the ticked classifications (the student is never asked for it).
	 * First rule that matches wins; this reproduces how the existing catalog pairs the two.
	 */
	const TYPE_RULES = [
		'publication_text' => ['Literature'],
		'hardware_console' => ['Platform'],
		'hardware_peripheral' => ['Accessory', 'Parts', 'Hardware'],
		'tabletop_game' => ['BG', 'TTRPG'],
		'promotional_merch' => ['Supplemental', 'Ephemera', 'Merchandise', 'Toy', 'Film', 'Music'],
		'game_release' => ['VG', 'Release', 'Game'],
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

		if (!$this->request->user->canDoAction('can_create_ca_objects')) {
			$this->response->setRedirect($this->request->config->get('error_display_url') . '/n/3000?r=' . urlencode($this->request->getFullUrlPath()));
			return;
		}
		$this->sources = new MarlaGameSources(__CA_APP_DIR__ . '/plugins/marlaIntake/conf/igdb_platform_map.json');
		$this->db = new Db();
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
		foreach (self::TYPE_RULES as $type => $idnos) {
			foreach ($idnos as $i) { if (isset($have[$i])) { return $type; } }
		}
		return null;
	}

	private function itemIds(string $list_code) : array {
		return array_map('intval', array_column($this->terms($list_code), 'item_id'));
	}

	# -------------------------------------------------------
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
			'classifications' => $this->terms('marla_classifications'),
			'lot_types' => $this->terms('object_lot_types'),
			'donor_types' => $this->terms('entity_types'),
			'donors' => $this->rows("
				SELECT el.displayname name, li.idno type FROM ca_entities e
				JOIN ca_entity_labels el ON el.entity_id = e.entity_id AND el.is_preferred = 1
				JOIN ca_list_items li ON li.item_id = e.type_id AND li.idno IN ('individual', 'organization')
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
				'save' => caNavUrl($this->request, 'marlaIntake', 'Intake', 'Save'),
				'lot_exists' => caNavUrl($this->request, 'marlaIntake', 'Intake', 'LotExists'),
				'next_batch' => caNavUrl($this->request, 'marlaIntake', 'Intake', 'NextLotBatch'),
				'idno_exists' => caNavUrl($this->request, 'marlaIntake', 'Intake', 'IdnoExists'),
			],
		]);
		$this->render('intake_html.php');
	}

	# -------------------------------------------------------
	/** Works in the catalog, by preferred or alternate title. */
	private function localWorks(string $text) : array {
		$like = '%' . str_replace(['%', '_'], ['\%', '\_'], $text) . '%';
		$hits = $this->rows("
			SELECT l.occurrence_id, MIN(l.is_preferred = 0) alt_only, MAX(l.name LIKE ?) prefix, MIN(CHAR_LENGTH(l.name)) len
			FROM ca_occurrence_labels l JOIN ca_occurrences o ON o.occurrence_id = l.occurrence_id AND o.deleted = 0
			WHERE l.name LIKE ? GROUP BY l.occurrence_id ORDER BY prefix DESC, len LIMIT 8",
			[str_replace(['%', '_'], ['\%', '\_'], $text) . '%', $like]);
		return $this->describeWorks(array_map('intval', array_column($hits, 'occurrence_id')));
	}

	/** Card data for Works: title, year, IGDB ID, copies and owned platforms, cover. */
	private function describeWorks(array $ids) : array {
		if (!$ids) { return []; }
		$out = [];
		foreach ($ids as $id) {
			$t = new ca_occurrences($id);
			if (!$t->isLoaded()) { continue; }
			$copies = $this->rows("
				SELECT o.object_id, o.idno, GROUP_CONCAT(DISTINCT pl.name_singular) platforms FROM ca_objects_x_occurrences x
				JOIN ca_objects o ON o.object_id = x.object_id AND o.deleted = 0
				LEFT JOIN ca_attributes a ON a.table_num = 57 AND a.row_id = o.object_id AND a.element_id = (SELECT element_id FROM ca_metadata_elements WHERE element_code = 'platform')
				LEFT JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id
				LEFT JOIN ca_list_item_labels pl ON pl.item_id = v.item_id AND pl.is_preferred = 1
				WHERE x.occurrence_id = ? GROUP BY o.object_id", [$id]);
			$owned = [];
			foreach ($copies as $c) { foreach (array_filter(explode(',', (string)$c['platforms'])) as $p) { $owned[$p] = true; } }
			$rep = $t->getPrimaryRepresentation(['thumbnail', 'small']);
			$out[] = [
				'occurrence_id' => $id,
				'title' => $t->get('ca_occurrences.preferred_labels.name'),
				'alt_titles' => array_slice($t->get('ca_occurrences.nonpreferred_labels.name', ['returnAsArray' => true]) ?: [], 0, 3),
				'year' => substr((string)$t->get('ca_occurrences.release_date', ['dateFormat' => 'iso8601']), 0, 4),
				'igdb_id' => (string)$t->get('ca_occurrences.igdb_id'),
				'copies' => count($copies),
				'owned_platforms' => array_keys($owned),
				'platform_ids' => array_values(array_unique(array_map('intval', array_column($this->rows("
					SELECT v.item_id FROM ca_attributes a JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id
					WHERE a.table_num = 67 AND a.row_id = ? AND v.item_id IS NOT NULL
					  AND a.element_id = (SELECT element_id FROM ca_metadata_elements WHERE element_code = 'platform')", [$id]), 'item_id')))),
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

	public function Search() {
		$text = trim($this->request->getParameter('q', pString));
		if (mb_strlen($text) < 2) { return $this->json(['local' => [], 'igdb' => []]); }

		$local = $this->localWorks($text);
		$igdb = $this->sources->searchGames($text);
		$in_catalog = $this->worksByIgdbId(array_merge([], ...array_column($igdb, 'same_work_ids')));
		$known = $this->describeWorks(array_values(array_diff(array_unique($in_catalog), array_column($local, 'occurrence_id'))));
		$local = array_merge($local, $known);
		$by_id = array_column($local, null, 'occurrence_id');
		$local_titles = [];
		foreach ($local as $w) { $local_titles[mb_strtolower($w['title'])] = true; }
		foreach ($igdb as &$g) {
			$g['in_catalog'] = null;
			foreach ($g['same_work_ids'] as $sid) {
				if (isset($in_catalog[$sid])) { $g['in_catalog'] = $by_id[$in_catalog[$sid]] ?? null; break; }
			}
			// Same title as a catalog Work but a different IGDB record: usually the same game.
			$g['title_in_catalog'] = !$g['in_catalog'] && isset($local_titles[mb_strtolower($g['title'])]);
		}
		unset($g);
		return $this->json(['local' => $local, 'igdb' => $igdb, 'igdb_available' => $this->sources->haveIGDB()]);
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
	private function donorEntityId(string $name, int $type_id, bool $is_person, Transaction $trans, ?string &$error, bool &$was_new = false) : ?int {
		foreach ($this->rows("SELECT e.entity_id FROM ca_entities e JOIN ca_entity_labels l ON l.entity_id = e.entity_id AND l.is_preferred = 1
		                      WHERE e.deleted = 0 AND e.type_id = ? AND l.displayname = ? LIMIT 1", [$type_id, $name]) as $r) {
			return (int)$r['entity_id'];
		}
		$was_new = true;
		$slug = trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($name)), '_') ?: 'unnamed';
		$idno = 'donor_' . $slug;
		for ($n = 2; $this->rows("SELECT 1 FROM ca_entities WHERE idno = ? AND deleted = 0", [$idno]); $n++) { $idno = 'donor_' . $slug . '_' . $n; }
		$t = new ca_entities();
		$t->setTransaction($trans);
		$t->setMode(ACCESS_WRITE);
		$t->set(['type_id' => $type_id, 'idno' => $idno, 'status' => 0, 'access' => 0]);
		$t->insert();
		if (!$t->numErrors()) {
			if ($is_person) {
				$parts = preg_split('/\s+/u', $name);
				$surname = array_pop($parts);
				$label = ['forename' => join(' ', $parts), 'surname' => $surname, 'displayname' => $name];
			} else {
				$label = ['forename' => '', 'surname' => $name, 'displayname' => $name];
			}
			$t->addLabel($label, ca_locales::getDefaultCataloguingLocaleID(), null, true);
		}
		if ($t->numErrors()) { $error = join(' ', $t->getErrors()); return null; }
		return (int)$t->getPrimaryKey();
	}

	/**
	 * A new lot typed on the intake screen, checked but not yet created (Save creates it with the item,
	 * in one transaction). Returns [fields, errors]; fields has the resolved stub, type ids and name.
	 */
	private function checkNewLot() : array {
		$p = function ($name) { return trim($this->request->getParameter($name, pString)); };
		$errors = [];
		$year = self::padYear($p('lot_year'));
		$batch = $p('lot_batch');
		$name = $p('lot_name');
		$donor = self::norm($p('donor_name'));
		$type = null;
		foreach ($this->terms('object_lot_types') as $t) { if ($t['idno'] === $p('lot_type')) { $type = (int)$t['item_id']; } }
		$donor_type = null;
		foreach ($this->terms('entity_types') as $t) { if ($t['idno'] === $p('donor_type')) { $donor_type = (int)$t['item_id']; } }
		$stub = null;
		if ($year === null) { $errors[] = _t('Enter the lot year (up to four digits, numbers only).'); }
		elseif ($batch !== '' && !preg_match('/^[0-9]{1,6}$/', $batch)) { $errors[] = _t('The batch number is numbers only.'); }
		else {
			// An untouched batch box means automatic: the next free number, as on the regular lot screen.
			$stub = $year . '.' . ($batch !== '' ? $batch : $this->freeLotBatch($year));
			if ($this->rows("SELECT 1 FROM ca_object_lots WHERE idno_stub = ? AND deleted = 0", [$stub])) { $errors[] = _t('Lot %1 already exists.', $stub); }
		}
		if ($name === '') { $errors[] = _t('Describe the new lot, e.g. the donor name.'); }
		if (!$type) { $errors[] = _t('Choose how the new lot arrived.'); }
		if ($donor !== '' && !$donor_type) { $errors[] = _t('Choose whether the donor is an individual or an organization.'); }
		return [['stub' => $stub, 'name' => $name, 'type' => $type, 'donor' => $donor, 'donor_type' => $donor_type,
		         'donor_is_person' => $p('donor_type') === 'individual'], $errors];
	}

	/** Creates the checked lot (and its donor) inside the caller's transaction; the lot's id, or null with $error set. */
	private function insertLot(array $lot, Transaction $trans, ?string &$error, array &$donor_info = []) : ?int {
		$t = new ca_object_lots();
		$t->setTransaction($trans);
		$t->setMode(ACCESS_WRITE);
		$t->set(['type_id' => $lot['type'], 'idno_stub' => $lot['stub'], 'status' => 0, 'access' => 0]);
		$t->insert();
		if (!$t->numErrors()) { $t->addLabel(['name' => $lot['name']], ca_locales::getDefaultCataloguingLocaleID(), null, true); }
		if (!$t->numErrors() && $lot['donor'] !== '') {
			$was_new = false;
			if (($entity_id = $this->donorEntityId($lot['donor'], $lot['donor_type'], $lot['donor_is_person'], $trans, $error, $was_new))) {
				$t->addRelationship('ca_entities', $entity_id, 'donor');
				$donor_info = ['name' => $lot['donor'], 'type' => $lot['donor_is_person'] ? 'individual' : 'organization', 'new' => $was_new];
			} else { $error = $error ?: _t('The donor could not be created.'); return null; }
		}
		if ($t->numErrors()) { $error = _t('Lot') . ': ' . join('; ', $t->getErrors()); return null; }
		return (int)$t->getPrimaryKey();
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

	/** Validated local cover upload: [temp path with a proper extension] or [null, error]. */
	private function takeUpload() : array {
		$f = $_FILES['cover_file'] ?? null;
		if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) { return [null, _t('Choose an image file to upload, or pick another cover option.')]; }
		if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) { return [null, _t('The cover image did not upload. Try again.')]; }
		if ($f['size'] > 20 * 1024 * 1024) { return [null, _t('The cover image is over 20 MB.')]; }
		$info = @getimagesize($f['tmp_name']);
		$ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? null;
		if (!$ext) { return [null, _t('The cover must be a JPEG, PNG, GIF or WebP image.')]; }
		$path = tempnam(sys_get_temp_dir(), 'marla_up_') . '.' . $ext;
		return move_uploaded_file($f['tmp_name'], $path) ? [$path, null] : [null, _t('The cover image could not be stored.')];
	}

	public function Save() {
		if (!caValidateCSRFToken($this->request)) {
			return $this->json(['ok' => false, 'errors' => [_t('Your session expired. Reload the page and try again.')]]);
		}
		$p = function ($name, $type = pString) { return $this->request->getParameter($name, $type); };
		$list = function ($name) { return array_values(array_filter(array_map('trim', (array)$this->request->getParameter($name, pArray)), 'strlen')); };
		$errors = [];

		// ---- the copy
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
		$class_ids = array_map('intval', (array)$this->request->getParameter('classification_ids', pArray));
		$condition_notes = trim($p('condition_notes'));
		$edition = trim($p('edition'));
		$platform_token = trim($p('platform'));

		if ($title === '') { $errors[] = _t('Enter the display title.'); }
		if (!$stub && !$new_lot) { $errors[] = _t('Choose the accession lot (donation batch).'); }
		foreach ([[$condition_id, 'marla_condition_grades', 'condition'], [$tag_status_id, 'marla_tag_status', 'label status'],
		          [$tagged_id, 'marla_yes_no', 'label affixed']] as [$v, $lst, $what]) {
			if ($v && !in_array($v, $this->itemIds($lst))) { $errors[] = _t('Unknown %1.', $what); }
		}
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
		if ($w) {
			if (!in_array($cover_source, ['igdb', 'steamgriddb', 'upload', 'none'], true)) { $cover_source = 'none'; }
			if ($cover_source === 'igdb' && !($game && $game['cover_full'])) { $cover_source = 'none'; }
			if ($cover_source === 'steamgriddb' && !MarlaGameSources::isAllowedImageUrl($cover_url)) { $errors[] = _t('Choose a SteamGridDB poster, or another cover option.'); }
			if ($cover_source === 'upload' && !$errors) { [$cover_path, $up_err] = $this->takeUpload(); if ($up_err) { $errors[] = $up_err; } }
		}
		if ($errors) { return $this->json(['ok' => false, 'errors' => $errors]); }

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
				foreach (['desc' => 'description', 'date' => 'release_date', 'dev' => 'developer', 'pub' => 'publisher'] as $field => $element) {
					if ($w[$field] !== '') { $t_work->addAttribute([$element => $w[$field]], $element); }
				}
				if ($note !== '') { $t_work->addAttribute(['attribution_note' => $note], 'attribution_note'); }
				if ($cover_source === 'steamgriddb' && ($sgdb_game_id = $p('sgdb_game_id', pInteger))) {
					$t_work->addAttribute(['steamgriddb_id' => (string)$sgdb_game_id], 'steamgriddb_id');
				}
				foreach (array_keys($work_platforms) as $item_id) { $t_work->addAttribute(['platform' => $item_id], 'platform'); }
				$t_work->update();
				if ($fail($t_work, _t('Work'))) { throw new Exception(); }
				$work_id = (int)$t_work->getPrimaryKey();
				$work_created = true;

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
					$same = ['description' => self::norm($game['summary']) === self::norm($w['desc']),
					         'release_date' => $game['release_date'] === $w['date'],
					         'developer' => join(', ', $game['developers']) === $w['dev'],
					         'publisher' => join(', ', $game['publishers']) === $w['pub']];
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

			$t = new ca_objects();
			$t->setTransaction($trans);
			$t->set(['type_id' => $type_id, 'idno' => $idno, 'lot_id' => $lot_id, 'access' => 1, 'status' => 0]);
			$t->insert();
			if ($fail($t, $idno)) { throw new Exception(); }
			$t->addLabel(['name' => $title], $locale_id, null, true);
			$attrs = ['platform' => $platform_id, 'condition_grade' => $condition_id ?: caGetListItemID('marla_condition_grades', 'untested'),
			          'tag_status' => $tag_status_id, 'tagged_flag' => $tagged_id ?: caGetListItemID('marla_yes_no', '2_no'),
			          'condition_notes' => $condition_notes, 'edition_variant' => $edition];
			foreach ($attrs as $element => $v) { if ($v) { $t->addAttribute([$element => $v], $element); } }
			foreach ($class_ids as $c) { $t->addAttribute(['marla_classification' => $c], 'marla_classification'); }
			$t->update();
			if ($fail($t, $idno)) { throw new Exception(); }
			if ($location_id) { $t->addRelationship('ca_storage_locations', $location_id, 'stored_at'); }
			if ($work_id) { $t->addRelationship('ca_occurrences', $work_id, 'contains_ip'); }
			if ($fail($t, $idno)) { throw new Exception(); }
			$object_id = (int)$t->getPrimaryKey();
			$trans->getDb()->query("UPDATE ca_attributes SET value_source = 'internal' WHERE table_num = 57 AND row_id = ?", [$object_id]);
			$trans->commit();
		} catch (Exception $e) {
			$trans->rollback();
			if ($cover_path) { @unlink($cover_path); }
			if (!$errors) { $errors[] = $e->getMessage() ?: _t('Could not save.'); }
			return $this->json(['ok' => false, 'errors' => $errors]);
		}

		// Cover art, after the records are safely saved: a failed download is only a warning.
		$warnings = [];
		$t_work = $work_id ? new ca_occurrences($work_id) : null;
		if ($work_created && $cover_source !== 'none') {
			$src = ['igdb' => 'igdb', 'steamgriddb' => 'steamgriddb', 'upload' => 'internal'][$cover_source];
			$path = $cover_path;
			$name = $cover_path ? basename($_FILES['cover_file']['name'] ?? 'cover') : null;
			if (!$path) {
				$url = $cover_source === 'steamgriddb' ? $cover_url : $game['cover_full'];
				$path = MarlaGameSources::download($url);
				$name = basename(parse_url($url, PHP_URL_PATH));
			}
			if ($path) {
				$rep_id = $t_work->addRepresentation($path, caGetListItemID('object_representation_types', 'front'), $locale_id, 4, 1, true,
					['source_id' => caGetListItemID('object_representation_sources', $src)], ['type_id' => $this->depictsTypeId(), 'original_filename' => $name]);
				@unlink($path);
				if (!$rep_id) { $warnings[] = _t('Cover art could not be attached: %1', join('; ', $t_work->getErrors())); }
			} else {
				$warnings[] = _t('Cover art could not be downloaded. Add it later from the Work editor.');
			}
		}
		// Like the rest of the catalog, the artifact shows its Work's cover until it has its own photos.
		if ($t_work && ($rep = $t_work->getPrimaryRepresentation(['thumbnail']))) {
			(new ca_objects($object_id))->linkRepresentation((int)$rep['representation_id'], true);
		}

		return $this->json([
			'ok' => true,
			'warnings' => $warnings,
			'object' => ['id' => $object_id, 'idno' => $idno, 'title' => $title,
			             'editor_url' => caEditorUrl($this->request, 'ca_objects', $object_id)],
			'work' => $work_id ? ['id' => $work_id, 'title' => $t_work->get('ca_occurrences.preferred_labels.name'), 'created' => $work_created,
			                      'editor_url' => caEditorUrl($this->request, 'ca_occurrences', $work_id)] : null,
			'new_platforms' => array_values(array_filter($this->terms('marla_platforms'), function ($t) use ($created_platforms) {
				return in_array((int)$t['item_id'], $created_platforms, true);
			})),
			'next_idno' => $this->computeNextIdno($stub),
			'lot' => $new_lot ? ['lot_id' => $lot_id, 'idno_stub' => $stub, 'name' => $new_lot_fields['name'], 'donors' => $donor_info['name'] ?? '', 'donor' => $donor_info ?: null] : null,
			'next_batch' => $new_lot ? $this->freeLotBatch(explode('.', $stub)[0]) : null,
			'csrf' => caGenerateCSRFToken($this->request),
		]);
	}
}
