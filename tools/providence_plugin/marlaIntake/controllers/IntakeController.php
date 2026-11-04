<?php
/**
 * MARLA Intake screen (New > MARLA Intake).
 *
 * The Playable Work field is a search box over the catalog's own Works and IGDB at
 * once. Choosing an IGDB result creates the Work at that moment, filled and tagged
 * from IGDB, and the person holding the item confirms the match. Choosing an existing
 * Work just links it. Nothing is enriched later.
 *
 *   Index     the form
 *   Search    ?q=      catalog Works + IGDB games (JSON)
 *   Covers    ?igdb_id=&title=&sgdb_game_id=   cover choices: IGDB, SteamGridDB (JSON)
 *   NextIdno  ?lot_id= next free accession number in a lot (JSON)
 *   Save      POST     creates the artifact (and Work), one transaction (JSON)
 */
require_once(__CA_APP_DIR__ . '/plugins/marlaIntake/lib/MarlaGameSources.php');
require_once(__CA_APP_DIR__ . '/plugins/marlaIntake/marlaIntakePlugin.php');

class IntakeController extends ActionController {
	const WORK_TYPE = 'software_ip';
	const GAME_TYPES = ['game_release', 'tabletop_game'];	// must link a Work
	const OBJECT_TYPES = ['game_release', 'tabletop_game', 'hardware_console', 'hardware_peripheral', 'publication_text', 'promotional_merch'];
	const ACCESSION_RE = '/^[12][0-9]{3}\.[0-9]+\.[0-9]+$/';
	const IGDB_ATTRIBUTION = 'Metadata and box art provided by IGDB (Twitch Interactive)';
	const SGDB_ATTRIBUTION = 'Metadata provided by IGDB (Twitch Interactive); poster art from SteamGridDB';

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

	private function itemIds(string $list_code) : array {
		return array_map('intval', array_column($this->terms($list_code), 'item_id'));
	}

	# -------------------------------------------------------
	public function Index() {
		$types = array_values(array_filter($this->terms('object_types'), function ($t) { return in_array($t['idno'], self::OBJECT_TYPES); }));
		usort($types, function ($a, $b) { return array_search($a['idno'], self::OBJECT_TYPES) <=> array_search($b['idno'], self::OBJECT_TYPES); });

		// Default classifications per type: whatever most artifacts of that type already carry.
		$class_defaults = [];
		foreach ($this->rows("
				SELECT o.type_id, v.item_id, COUNT(*) n, t.total FROM ca_objects o
				JOIN (SELECT type_id, COUNT(*) total FROM ca_objects WHERE deleted = 0 AND parent_id IS NULL GROUP BY type_id) t ON t.type_id = o.type_id
				JOIN ca_attributes a ON a.table_num = 57 AND a.row_id = o.object_id
				JOIN ca_metadata_elements e ON e.element_id = a.element_id AND e.element_code = 'marla_classification'
				JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id
				WHERE o.deleted = 0 AND o.parent_id IS NULL GROUP BY o.type_id, v.item_id") as $r) {
			if ($r['n'] >= 0.5 * $r['total']) { $class_defaults[(int)$r['type_id']][] = (int)$r['item_id']; }
		}

		$this->view->setVar('data', [
			'types' => $types,
			'class_defaults' => $class_defaults,
			'lots' => $this->rows("
				SELECT l.lot_id, l.idno_stub, ll.name FROM ca_object_lots l
				LEFT JOIN ca_object_lot_labels ll ON ll.lot_id = l.lot_id AND ll.is_preferred = 1
				WHERE l.deleted = 0 ORDER BY (l.idno_stub = '0.1'), l.lot_id DESC"),
			'locations' => $this->rows("
				SELECT s.location_id, s.idno, sl.name FROM ca_storage_locations s
				LEFT JOIN ca_storage_location_labels sl ON sl.location_id = s.location_id AND sl.is_preferred = 1
				WHERE s.deleted = 0 AND s.idno <> '' ORDER BY s.idno"),
			'platforms' => $this->terms('marla_platforms'),
			'conditions' => $this->terms('marla_condition_grades'),
			'tag_statuses' => $this->terms('marla_tag_status'),
			'yes_no' => $this->terms('marla_yes_no'),
			'classifications' => $this->terms('marla_classifications'),
			'have_igdb' => $this->sources->haveIGDB(),
			'have_sgdb' => $this->sources->haveSteamGridDB(),
			'csrf' => caGenerateCSRFToken($this->request),
			'urls' => [
				'search' => caNavUrl($this->request, 'marlaIntake', 'Intake', 'Search'),
				'covers' => caNavUrl($this->request, 'marlaIntake', 'Intake', 'Covers'),
				'next_idno' => caNavUrl($this->request, 'marlaIntake', 'Intake', 'NextIdno'),
				'save' => caNavUrl($this->request, 'marlaIntake', 'Intake', 'Save'),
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
				'platform_ids' => array_map('intval', $t->get('ca_occurrences.platform', ['returnAsArray' => true, 'idsOnly' => true]) ?: []),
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

	public function NextIdno() {
		$stub = $this->lotStub((int)$this->request->getParameter('lot_id', pInteger));
		return $this->json(['idno' => $stub ? $this->computeNextIdno($stub) : null]);
	}

	# -------------------------------------------------------
	public function Save() {
		if (!caValidateCSRFToken($this->request)) {
			return $this->json(['ok' => false, 'errors' => [_t('Your session expired. Reload the page and try again.')]]);
		}
		$p = function ($name, $type = pString) { return $this->request->getParameter($name, $type); };
		$errors = [];

		$title = trim($p('title'));
		$type_idno = null;
		foreach ($this->terms('object_types') as $t) { if ((int)$t['item_id'] === (int)$p('type_id', pInteger)) { $type_idno = $t['idno']; } }
		$type_id = in_array($type_idno, self::OBJECT_TYPES) ? (int)$p('type_id', pInteger) : null;
		$lot_id = (int)$p('lot_id', pInteger);
		$stub = $this->lotStub($lot_id);
		$platform_id = (int)$p('platform_id', pInteger) ?: null;
		$location_id = (int)$p('location_id', pInteger) ?: null;
		$condition_id = (int)$p('condition_id', pInteger) ?: null;
		$tag_status_id = (int)$p('tag_status_id', pInteger) ?: null;
		$tagged_id = (int)$p('tagged_id', pInteger) ?: null;
		$class_ids = array_map('intval', (array)$this->request->getParameter('classification_ids', pArray));
		$condition_notes = trim($p('condition_notes'));
		$edition = trim($p('edition'));

		if ($title === '') { $errors[] = _t('Enter the title as printed on the item.'); }
		if (!$type_id) { $errors[] = _t('Choose what kind of item this is.'); }
		if (!$stub) { $errors[] = _t('Choose the accession lot (donation batch).'); }
		foreach ([[$platform_id, 'marla_platforms', 'platform'], [$condition_id, 'marla_condition_grades', 'condition'],
		          [$tag_status_id, 'marla_tag_status', 'label status'], [$tagged_id, 'marla_yes_no', 'label affixed']] as [$v, $list, $what]) {
			if ($v && !in_array($v, $this->itemIds($list))) { $errors[] = _t('Unknown %1.', $what); }
		}
		$class_ids = array_values(array_intersect($class_ids, $this->itemIds('marla_classifications')));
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

		// The Work: an existing one, one created from IGDB now, or one entered by hand.
		$work_mode = $p('work_mode');
		$work_id = null;
		$game = null;
		if ($work_mode === 'existing') {
			$work_id = (int)$p('work_id', pInteger);
			if (!$work_id || !ca_occurrences::find(['occurrence_id' => $work_id, 'deleted' => 0], ['returnAs' => 'count'])) { $errors[] = _t('That Work no longer exists.'); }
		} elseif ($work_mode === 'igdb') {
			$igdb_id = (int)$p('igdb_id', pInteger);
			if (!($game = $igdb_id ? $this->sources->getGame($igdb_id) : null)) {
				$errors[] = _t('Could not load that game from IGDB. Try again, or enter the Work by hand.');
			} elseif ($existing = $this->worksByIgdbId($game['same_work_ids'])) {
				$work_id = reset($existing); $game = null; $work_mode = 'existing';	// already catalogued: link, never duplicate
			}
		} elseif ($work_mode === 'manual') {
			if (($work_title = trim($p('work_title'))) === '') { $errors[] = _t('Enter the Work title.'); }
		} elseif (in_array($type_idno, self::GAME_TYPES)) {
			$errors[] = _t('Games need a Playable Work. Search for it above, or choose "Not on IGDB" to enter it by hand.');
		}
		$cover_source = $p('cover_source');
		$cover_url = $p('cover_url');
		if ($cover_source === 'steamgriddb' && !MarlaGameSources::isAllowedImageUrl((string)$cover_url)) { $errors[] = _t('Choose a SteamGridDB poster or switch back to the IGDB cover.'); }

		if ($errors) { return $this->json(['ok' => false, 'errors' => $errors]); }

		$locale_id = ca_locales::getDefaultCataloguingLocaleID();
		$trans = new Transaction($this->db);
		$fail = function ($model, $what) use (&$errors) {
			if ($model->numErrors()) { $errors[] = "{$what}: " . join('; ', $model->getErrors()); return true; }
			return false;
		};
		$work_created = false;

		try {
			if (!$work_id && in_array($work_mode, ['igdb', 'manual'])) {
				$t_work = new ca_occurrences();
				$t_work->setTransaction($trans);
				$t_work->set(['type_id' => self::WORK_TYPE, 'idno' => marlaIntakePlugin::newWorkIdno(), 'access' => 1, 'status' => 0]);
				$t_work->insert();
				if ($fail($t_work, _t('Work'))) { throw new Exception(); }
				$work_title = $game ? $game['title'] : $work_title;
				$t_work->addLabel(['name' => $work_title], $locale_id, null, true);
				$alt = $game ? $game['alternative_names'] : [];
				if (mb_strtolower($title) !== mb_strtolower($work_title)) { array_unshift($alt, $title); }	// printed title stays searchable
				$seen = [mb_strtolower($work_title) => true];
				foreach (array_slice($alt, 0, 15) as $a) {
					if (isset($seen[mb_strtolower($a)])) { continue; }
					$seen[mb_strtolower($a)] = true;
					$t_work->addLabel(['name' => mb_substr($a, 0, 255)], $locale_id, null, false);
				}

				$work_platforms = [];
				if ($game) {
					foreach ($game['platforms'] as $gp) { if ($gp['marla_item_id']) { $work_platforms[$gp['marla_item_id']] = true; } }
					$t_work->addAttribute(['igdb_id' => (string)$game['igdb_id']], 'igdb_id');
					if ($game['summary']) { $t_work->addAttribute(['description' => $game['summary']], 'description'); }
					if ($game['release_date']) { $t_work->addAttribute(['release_date' => $game['release_date']], 'release_date'); }
					if ($game['developers']) { $t_work->addAttribute(['developer' => join(', ', $game['developers'])], 'developer'); }
					if ($game['publishers']) { $t_work->addAttribute(['publisher' => join(', ', $game['publishers'])], 'publisher'); }
					$t_work->addAttribute(['source_url' => $game['url']], 'source_url');
					$t_work->addAttribute(['attribution_note' => $cover_source === 'steamgriddb' ? self::SGDB_ATTRIBUTION : self::IGDB_ATTRIBUTION], 'attribution_note');
					if ($cover_source === 'steamgriddb' && ($sgdb_game_id = $p('sgdb_game_id', pInteger))) {
						$t_work->addAttribute(['steamgriddb_id' => (string)$sgdb_game_id], 'steamgriddb_id');
					}
				}
				$igdb_platforms = $work_platforms;
				if ($platform_id) { $work_platforms[$platform_id] = true; }
				foreach (array_keys($work_platforms) as $item_id) { $t_work->addAttribute(['platform' => $item_id], 'platform'); }
				$t_work->update();
				if ($fail($t_work, _t('Work'))) { throw new Exception(); }
				$work_id = (int)$t_work->getPrimaryKey();
				$work_created = true;

				// Provenance: IGDB values are tagged igdb (SteamGridDB ID steamgriddb); a
				// platform IGDB does not list for the game, and a hand-entered Work, are internal.
				$tdb = $trans->getDb();
				$tdb->query("UPDATE ca_attributes SET value_source = 'internal' WHERE table_num = 67 AND row_id = ?", [$work_id]);
				if ($game) {
					$tdb->query("UPDATE ca_attributes a JOIN ca_metadata_elements e ON e.element_id = a.element_id
					             SET a.value_source = IF(e.element_code = 'steamgriddb_id', 'steamgriddb', 'igdb')
					             WHERE a.table_num = 67 AND a.row_id = ? AND e.element_code <> 'platform'", [$work_id]);
					if ($igdb_platforms) {
						$tdb->query("UPDATE ca_attributes a JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id
						             SET a.value_source = 'igdb'
						             WHERE a.table_num = 67 AND a.row_id = ? AND a.element_id = (SELECT element_id FROM ca_metadata_elements WHERE element_code = 'platform')
						               AND v.item_id IN (?)", [$work_id, array_keys($igdb_platforms)]);
					}
				}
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
			if (!$errors) { $errors[] = $e->getMessage() ?: _t('Could not save.'); }
			return $this->json(['ok' => false, 'errors' => $errors]);
		}

		// Cover art, after the records are safely saved: a failed download is only a warning.
		$warnings = [];
		$t_work = $work_id ? new ca_occurrences($work_id) : null;
		if ($work_created && $game && $cover_source !== 'none') {
			$url = $cover_source === 'steamgriddb' ? $cover_url : $game['cover_full'];
			$src = $cover_source === 'steamgriddb' ? 'steamgriddb' : 'igdb';
			if ($url && ($path = MarlaGameSources::download($url))) {
				$rep_id = $t_work->addRepresentation($path, caGetListItemID('object_representation_types', 'front'), $locale_id, 4, 1, true,
					['source_id' => caGetListItemID('object_representation_sources', $src)], ['type_id' => $this->depictsTypeId(), 'original_filename' => basename(parse_url($url, PHP_URL_PATH))]);
				@unlink($path);
				if (!$rep_id) { $warnings[] = _t('Cover art could not be attached: %1', join('; ', $t_work->getErrors())); }
			} elseif ($url) {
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
			'next_idno' => $this->computeNextIdno($stub),
			'csrf' => caGenerateCSRFToken($this->request),
		]);
	}
}
