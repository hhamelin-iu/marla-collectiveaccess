<?php
/**
 * MARLA Intake: search-as-you-type accessioning against the catalog and IGDB, plus
 * save hooks that keep provenance correct for anything entered in Providence.
 *
 * Save hooks (all Providence editors, quick add and the batch editor):
 *  - Values a person adds or changes on an artifact or Work are stamped
 *    value_source = 'internal'. Providence itself leaves value_source empty, and an
 *    edit to an IGDB-filled value would otherwise keep its 'igdb' tag.
 *  - A Work saved without an identifier gets one (8 random characters, the style of
 *    the imported Works), so a second Work created in Providence does not collide
 *    with a blank identifier.
 */
class marlaIntakePlugin extends BaseApplicationPlugin {
	const TABLES = ['ca_objects' => 57, 'ca_occurrences' => 67];

	private $snapshots = [];

	public function __construct($plugin_path) {
		$this->description = _t('MARLA Intake: accession items with live catalog and IGDB search');
		parent::__construct();
	}

	public function checkStatus() {
		return ['description' => $this->getDescription(), 'errors' => [], 'warnings' => [], 'available' => true];
	}

	public function hookRenderMenuBar($menu_bar) {
		$req = $this->getRequest();
		$mod_path = $req ? (string)$req->getModulePath() : '';

		if ($req) {
			$local_css_v = @filemtime(__CA_THEME_DIR__ . '/css/local.css') ?: 1;
			MetaTagManager::addLink('stylesheet', __CA_URL_ROOT__ . '/themes/default/css/local.css?v=' . $local_css_v, 'text/css');
			MetaTagManager::addLink('icon', __CA_URL_ROOT__ . '/themes/default/graphics/favicons/favicon.ico?v=2', 'image/x-icon');
			MetaTagManager::addLink('apple-touch-icon', __CA_URL_ROOT__ . '/themes/default/graphics/favicons/apple-touch-icon.png?v=2', 'image/png');

			// Upstream menuBar.php renders the header quick-search box with no label (WCAG 1.3.1 / 4.1.2).
			// Name it here instead of editing the core template; skipped if upstream ever adds one.
			$quick_search_label = json_encode(_t('Quick search'));
			AssetLoadManager::addComplementaryScript("jQuery(function () { var b = document.getElementById('caQuickSearchFormText'); if (b && !b.hasAttribute('aria-label') && !(b.labels && b.labels.length)) { b.setAttribute('aria-label', {$quick_search_label}); } });");
		}
		if ($req && strpos($mod_path, 'object_lots') !== false) {
			$lot_urls = json_encode([
				'check' => caNavUrl($req, 'marlaIntake', 'Intake', 'LotExists'),
				'nextBatch' => caNavUrl($req, 'marlaIntake', 'Intake', 'NextLotBatch'),
				'lotDonors' => caNavUrl($req, 'marlaIntake', 'Intake', 'LotDonors'),
				'entityEdit' => caNavUrl($req, 'editor/entities', 'EntityEditor', 'Edit', ['entity_id' => 0]),
			]);
			AssetLoadManager::addComplementaryScript("window.MARLA_LOT_URLS = {$lot_urls};");
			MetaTagManager::addScript(__CA_URL_ROOT__ . '/app/plugins/marlaIntake/themes/default/js/lot_editor.js?v=6', 'text/javascript');
		}
		if (($req = $this->getRequest()) && $req->user && $req->user->canDoAction('can_create_ca_objects') && isset($menu_bar['New']['navigation']['objects'])) {
			$cached_menu = (string)Session::getVar('ca_nav_menubar_cache');
			$acq_pos = strpos($cached_menu, 'Acquisition');
			$don_pos = strpos($cached_menu, 'Donation');
			if ($cached_menu !== '' && (
				strpos($cached_menu, 'MARLA Intake') !== false ||
				strpos($cached_menu, '>Occurrences<') === false ||
				strpos($cached_menu, 'Gift / Donation') !== false ||
				strpos($cached_menu, 'Purchase / Lab Acquisition') !== false ||
				($acq_pos !== false && $don_pos !== false && $acq_pos < $don_pos)
			)) {
				Session::setVar('ca_nav_menubar_cache', null);
			}
			require_once(__CA_APP_DIR__ . '/controllers/editor/objects/ObjectEditorController.php');
			$resp = AppController::getInstance()->getResponse();
			$ctrl = new ObjectEditorController($req, $resp, $req->config->get('views_directory') . '/editor/objects');
			$type_nav = $ctrl->_genTypeNav($menu_bar['New']['navigation']['objects']['submenu'] ?? []);
			if (!is_array($type_nav)) { $type_nav = []; }
			usort($type_nav, function ($a, $b) {
				$rank = function ($item) {
					$name = (string)($item['displayName'] ?? '');
					if (stripos($name, 'Physical Artifact') === 0) { return 0; }
					if (stripos($name, 'Artifact Component') === 0) { return 1; }
					return 2;
				};
				return $rank($a) <=> $rank($b);
			});
			$obj_default = ['module' => 'editor/objects', 'controller' => 'ObjectEditor', 'action' => 'Edit'];
			foreach ($type_nav as &$t_item) {
				$t_item['default'] = $obj_default;
			}
			unset($t_item);
			$intake_item = [
				'displayName' => _t('Intake Workflow'),
				'default' => ['module' => 'marlaIntake', 'controller' => 'Intake', 'action' => 'Index'],
				'is_enabled' => 1,
				'requires' => [],
				'parameters' => [],
				'navigation' => [],
			];
			unset($menu_bar['New']['navigation']['objects']['default'], $menu_bar['New']['navigation']['objects']['navigation']);
			$menu_bar['New']['navigation']['objects']['submenu'] = [
				'navigation' => array_merge([$intake_item], $type_nav),
			];
		}
		return $menu_bar;
	}

	/** attribute_id => [element_id, value signature, value_source] for one record. */
	private static function attributeState(int $table_num, int $row_id) : array {
		$qr = (new Db())->query("
			SELECT a.attribute_id, a.element_id, a.value_source,
			       GROUP_CONCAT(CONCAT_WS('|', v.element_id, v.item_id, v.value_longtext1, v.value_decimal1, v.value_integer1)
			                    ORDER BY v.value_id SEPARATOR '#') sig
			FROM ca_attributes a LEFT JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id
			WHERE a.table_num = ? AND a.row_id = ? GROUP BY a.attribute_id", [$table_num, $row_id]);
		$out = [];
		while ($qr->nextRow()) {
			$out[(int)$qr->get('attribute_id')] = [(int)$qr->get('element_id'), (string)$qr->get('sig'), (string)$qr->get('value_source')];
		}
		return $out;
	}

	private const LOT_STATUS_TO_WORKFLOW = [
		'potential_acquisition' => 0, // New
		'pending_intake'        => 1, // Editing in Progress
		'accessioned'           => 2, // Editing Complete
		'cataloged'             => 4, // Completed
	];

	public function hookBeforeSaveItem($params) {
		$table_name = $params['table_name'] ?? '';
		if ($table_name === 'ca_object_lots' && ($t = $params['instance'] ?? null)) {
			$lot_status_id = (int)$t->get('lot_status_id');
			if ($lot_status_id > 0) {
				$lot_idno = caGetListItemIdno($lot_status_id);
				if ($lot_idno && isset(self::LOT_STATUS_TO_WORKFLOW[$lot_idno])) {
					$t->set('status', self::LOT_STATUS_TO_WORKFLOW[$lot_idno]);
				}
			}
			return $params;
		}
		$table_num = self::TABLES[$table_name] ?? null;
		if ($table_num && ($id = (int)($params['id'] ?? 0))) {
			$this->snapshots["{$table_num}:{$id}"] = self::attributeState($table_num, $id);
		}
		return $params;
	}

	public function hookSaveItem($params) {
		$t = $params['instance'] ?? null;
		if (($params['table_name'] ?? '') === 'ca_object_lots' && $t && ($lot_id = (int)$t->getPrimaryKey())) {
			$this->syncLotDonorsFromEditor($t, $params);
			return $params;
		}
		$table_num = self::TABLES[$params['table_name']] ?? null;
		if (!$table_num || !$t || !($id = (int)$t->getPrimaryKey())) { return $params; }

		$before = $this->snapshots["{$table_num}:{$id}"] ?? null;
		unset($this->snapshots["{$table_num}:{$id}"]);
		$db = new Db();
		if ($before === null) {
			// Insert, or the batch editor (which has no before-save hook): stamp what has no source.
			$db->query("UPDATE ca_attributes SET value_source = 'internal'
			            WHERE table_num = ? AND row_id = ? AND (value_source IS NULL OR value_source = '')", [$table_num, $id]);
		} else {
			// Sources of values that disappeared, by signature: Providence can delete and
			// re-add an unchanged value, which keeps its original source.
			$after = self::attributeState($table_num, $id);
			$gone = [];
			foreach (array_diff_key($before, $after) as [$element_id, $sig, $source]) {
				$gone["{$element_id}:{$sig}"] = $source;
			}
			foreach ($after as $attr_id => [$element_id, $sig, $source]) {
				if (isset($before[$attr_id]) && $before[$attr_id][1] === $sig) { continue; }	// unchanged
				// If a curator explicitly set or changed the Source field in Providence, respect their choice.
				$prev_source = $before[$attr_id][2] ?? '';
				if ($source !== '' && $source !== $prev_source) { continue; }
				$new_source = isset($before[$attr_id]) ? 'internal' : ($gone["{$element_id}:{$sig}"] ?? 'internal');
				if ($new_source === '') { $new_source = 'internal'; }
				if ($new_source !== $source) {
					$db->query("UPDATE ca_attributes SET value_source = ? WHERE attribute_id = ?", [$new_source, $attr_id]);
				}
			}
		}

		if ($table_num === 67 && trim((string)$t->get('idno')) === '') {
			$t->set('idno', self::newWorkIdno());
			$t->update();
		}
		return $params;
	}

	protected function syncLotDonorsFromEditor(ca_object_lots $t_lot, array $params) : void {
		$req = $params['request'] ?? $this->getRequest();
		$p = function (string $key) use ($req) : string {
			if ($req && method_exists($req, 'getParameter')) {
				return trim((string)$req->getParameter($key, pString));
			}
			return trim((string)($_POST[$key] ?? ''));
		};
		require_once __DIR__ . '/lib/MarlaDonorHelper.php';
		$d1 = MarlaDonorHelper::norm($p('marla_donor1_name'));
		$d1_type = $p('marla_donor1_type') ?: 'individual';
		$d1_email = $p('marla_donor1_email');
		$d1_p1 = $p('marla_donor1_phone1');
		$d1_p2 = $p('marla_donor1_phone2');
		$d2 = MarlaDonorHelper::norm($p('marla_donor2_name'));
		$d2_type = $p('marla_donor2_type') ?: 'individual';
		$ob = MarlaDonorHelper::norm($p('marla_onbehalf_name'));
		$ob_type = $p('marla_onbehalf_type') ?: 'individual';
		$dirty = $p('marla_lot_donors_dirty') === '1';
		$is_insert = !empty($params['is_insert']);

		$ind_id = (int)caGetListItemID('entity_types', 'individual') ?: 90;
		$org_id = (int)caGetListItemID('entity_types', 'organization') ?: 91;
		$type_id_for = function (string $code) use ($ind_id, $org_id) : int {
			return $code === 'organization' ? $org_id : $ind_id;
		};

		$codonors = [];
		$raw_co_names = $_POST['marla_codonor_name'] ?? [];
		$raw_co_types = $_POST['marla_codonor_type'] ?? [];
		if (is_array($raw_co_names)) {
			foreach ($raw_co_names as $idx => $raw_name) {
				$cname = MarlaDonorHelper::norm((string)$raw_name);
				if ($cname === '') { continue; }
				$ctype = is_array($raw_co_types) && isset($raw_co_types[$idx]) ? (string)$raw_co_types[$idx] : 'individual';
				$codonors[] = [
					'name' => $cname,
					'type' => $type_id_for($ctype),
					'is_person' => $ctype !== 'organization',
				];
			}
		}

		if (!$dirty && (!$is_insert || ($d1 === '' && $d2 === '' && !$codonors && $ob === ''))) {
			return;
		}

		// Ensure the lot has a descriptive preferred label when saved without manually typing one.
		$existing_label = trim((string)$t_lot->get('ca_object_lots.preferred_labels.name'));
		if (($existing_label === '' || $existing_label === '[BLANK]') && $d1 !== '') {
			$stub = trim((string)$t_lot->get('idno_stub'));
			$auto_name = $stub !== '' ? "Accession Lot {$stub} ({$d1})" : "{$d1} Donation";
			$t_lot->setMode(ACCESS_WRITE);
			$t_lot->replaceLabel(['name' => $auto_name], ca_locales::getDefaultCataloguingLocaleID(), null, true);
		}

		$spec = [
			'donor' => $d1,
			'donor_type' => $type_id_for($d1_type),
			'donor_is_person' => $d1_type === 'individual',
			'donor_email' => $d1_email,
			'donor_phone1' => $d1_p1,
			'donor_phone2' => $d1_p2,
			'codonors' => $codonors,
			'donor2' => $d2,
			'donor2_type' => $type_id_for($d2_type),
			'donor2_is_person' => $d2_type === 'individual',
			'on_behalf' => $ob,
			'on_behalf_type' => $type_id_for($ob_type),
			'on_behalf_is_person' => $ob_type === 'individual',
		];
		$err = null;
		$dinfo = [];
		if (!MarlaDonorHelper::syncLotEntities($t_lot, $spec, new Db(), null, ($dirty && !$is_insert), $err, $dinfo) && $err && $req) {
			$req->addActionError(new ApplicationError(1, $err, 'marla_lot_donors', '', false, false));
		}
	}

	public function hookAppendToEditorInspector($params) {
		$t_item = $params['t_item'] ?? null;
		if (!$t_item || !($pk = (int)$t_item->getPrimaryKey())) {
			return $params;
		}

		require_once __DIR__ . '/lib/MarlaIpJustification.php';

		$table_name = $t_item->tableName();
		$buf = '';

		if ($table_name === 'ca_occurrences') {
			$type = $t_item->getTypeCode();
			if (in_array($type, ['software_ip', 'software_build', 'software_package'])) {
				$buf .= $this->renderOccurrenceAuditInspector($t_item);
			} elseif ($type !== 'exhibition') {
				$buf .= $this->renderCopiesInspector($t_item);
			}
		} elseif ($table_name === 'ca_objects') {
			$buf .= $this->renderObjectInspectorWidget($t_item);
		}

		if ($buf) {
			// The panel's styles travel with it (assets/inspector.css): always current, whatever copy
			// of the theme's stylesheet a browser has cached.
			$css = @file_get_contents(__DIR__ . '/assets/inspector.css');
			$params['caEditorInspectorAppend'] = ($params['caEditorInspectorAppend'] ?? '') . ($css ? "<style>{$css}</style>" : '') . $buf;
		}

		return $params;
	}

	/** Escape for HTML. */
	protected static function h($s) : string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

	protected function editUrl(string $table, int $id) : string {
		$req = $this->getRequest();
		if (!$req) { return '#'; }
		return $table === 'ca_objects'
			? caNavUrl($req, 'editor/objects', 'ObjectEditor', 'Edit', ['object_id' => $id])
			: caNavUrl($req, 'editor/occurrences', 'OccurrenceEditor', 'Edit', ['occurrence_id' => $id]);
	}

	protected static function plural(int $n, string $one, string $many) : string { return $n . ' ' . ($n === 1 ? $one : $many); }

	/**
	 * Work of any other kind (a book, a film, a console or accessory model, merchandise): how many
	 * copies the lab holds and where. IP Justification is about games, so it isn't shown here.
	 */
	protected function renderCopiesInspector(ca_occurrences $t_work) : string {
		$h = [self::class, 'h'];
		$qr = (new Db())->query("
			SELECT o.object_id, o.idno, l.name, sl.name location
			FROM ca_objects_x_occurrences x
			JOIN ca_objects o ON o.object_id = x.object_id AND o.deleted = 0
			LEFT JOIN ca_object_labels l ON l.object_id = o.object_id AND l.is_preferred = 1
			LEFT JOIN ca_objects_x_storage_locations xs ON xs.object_id = o.object_id
			LEFT JOIN ca_storage_location_labels sl ON sl.location_id = xs.location_id AND sl.is_preferred = 1
			WHERE x.occurrence_id = ?
			GROUP BY o.object_id ORDER BY o.idno", [(int)$t_work->getPrimaryKey()]);
		$rows = [];
		while ($qr->nextRow()) { $rows[] = $qr->getRow(); }
		$kind = (string)$t_work->getTypeName();
		$html = '<section class="mip-box" aria-labelledby="marla-copies-title">';
		$html .= '<h3 class="mip-title" id="marla-copies-title"><i class="fa fa-archive" aria-hidden="true"></i>Copies in the lab</h3>';
		$html .= '<div class="mip-status ' . ($rows ? 'ok' : 'neutral') . '"><i class="fa ' . ($rows ? 'fa-check-circle' : 'fa-info-circle') . '" aria-hidden="true"></i><div>'
			. '<b>' . ($rows ? self::plural(count($rows), 'copy', 'copies') : 'No copies linked yet') . '</b>'
			. '<span>' . $h($kind) . ($rows ? '' : '. Link an artifact to this Work to count it.') . '</span></div></div>';
		if ($rows) {
			$html .= '<div role="list" class="mip-list">';
			foreach ($rows as $r) {
				$html .= '<div role="listitem" class="mip-li"><div class="mip-line"><a class="mip-link" href="' . $h($this->editUrl('ca_objects', (int)$r['object_id'])) . '">' . $h($r['idno']) . '</a></div>'
					. '<span class="mip-note">' . $h($r['name']) . ($r['location'] ? ' · ' . $h($r['location']) : '') . '</span></div>';
			}
			$html .= '</div>';
		}
		return $html . '</section>';
	}

	/**
	 * Work: how many complete copies back this game, per platform, and what is installed where.
	 */
	protected function renderOccurrenceAuditInspector(ca_occurrences $t_work) : string {
		$a = MarlaIpJustification::auditWork($t_work);
		if (!$a || empty($a['ok'])) { return ''; }
		$h = [self::class, 'h'];
		$copies = (int)$a['total_playable_copies'];
		$installs = $a['installs'] ?? [];
		$unbacked = count(array_filter($installs, function ($i) { return empty($i['backed']); }));
		$problems = array_merge($a['warnings'] ?? [], $a['issues'] ?? []);

		$html = '<section class="mip-box" aria-labelledby="marla-ipj-title">';
		$html .= '<h3 class="mip-title" id="marla-ipj-title"><i class="fa fa-balance-scale" aria-hidden="true"></i>IP Justification</h3>';

		if ($copies > 0 && $unbacked === 0) {
			$html .= '<div class="mip-status ok"><i class="fa fa-check-circle" aria-hidden="true"></i><div>'
				. '<b>Backed by ' . self::plural($copies, 'complete copy', 'complete copies') . '</b>'
				. '<span>' . ($installs ? 'Every install on an arcade station has its own copy.' : 'The lab owns an original copy of this game.') . '</span></div></div>';
		} elseif ($copies > 0) {
			$html .= '<div class="mip-status alert"><i class="fa fa-exclamation-triangle" aria-hidden="true"></i><div>'
				. '<b>' . self::plural($unbacked, 'install isn\'t', 'installs aren\'t') . ' backed</b>'
				. '<span>More stations have this game than the lab has copies for. See problems below.</span></div></div>';
		} elseif ($installs) {
			$html .= '<div class="mip-status alert"><i class="fa fa-exclamation-triangle" aria-hidden="true"></i><div>'
				. '<b>Installed, but no complete copy held</b>'
				. '<span>Back it with a copy, or take it off the station.</span></div></div>';
		} else {
			$html .= '<div class="mip-status neutral"><i class="fa fa-info-circle" aria-hidden="true"></i><div>'
				. '<b>No copy that carries the game</b>'
				. '<span>Only discs, cartridges and systems with built-in games count. Boxes, manuals and controllers don\'t.</span></div></div>';
		}

		// Copies by platform
		if (!empty($a['platforms'])) {
			$html .= '<div class="mip-section">Copies by platform</div><div role="list" class="mip-list">';
			foreach ($a['platforms'] as $p) {
				$html .= '<div role="listitem" class="mip-li"><div class="mip-line"><span>' . $h($p['platform']) . '</span>'
					. '<span class="mip-tag ' . ($p['copies'] > 0 ? 'ok' : 'alert') . '">' . self::plural((int)$p['copies'], 'copy', 'copies') . '</span></div>';
				if ($p['required_parts'] > 1) {
					$html .= '<span class="mip-note">A full set is ' . (int)$p['required_parts'] . ' discs'
						. ($p['required_roles'] ? ' (' . $h(join(', ', $p['required_roles'])) . ')' : '') . '; ' . self::plural((int)$p['parts'], 'disc', 'discs') . ' held.</span>';
				}
				if ($p['installs'] > 0) {
					$html .= '<span class="mip-note">On ' . self::plural((int)$p['installs'], 'station', 'stations') . '.</span>';
				}
				$html .= '</div>';
			}
			$html .= '</div>';
		}

		// Arcade stations: only once the lab has started recording what is on its stations, so the
		// panel stays quiet until then.
		if (!$installs && MarlaIpJustification::stationsRecorded()) {
			$html .= '<div class="mip-section">On arcade stations</div><p class="mip-quiet">Not on any station.</p>';
		} elseif ($installs) {
			$html .= '<div class="mip-section">On arcade stations</div>';
			$html .= '<div role="list" class="mip-list">';
			foreach ($installs as $i) {
				$html .= '<div role="listitem" class="mip-li"><div class="mip-line"><a class="mip-link" href="' . $h($this->editUrl('ca_objects', (int)$i['station_id'])) . '">' . $h($i['station_name']) . '</a>'
					. '<span class="mip-tag ' . ($i['backed'] ? 'ok' : 'alert') . '">' . ($i['backed'] ? 'Backed' : 'Not backed') . '</span></div>'
					. '<span class="mip-note">' . $h($i['platform'] !== '' ? $i['platform'] : 'Platform unknown')
					. ($i['backed'] ? ' · ' . ($i['matches_dump'] ? 'file matches the lab\'s own dump' : 'matched by title') : '') . '</span>';
				if ($i['path'] !== '') { $html .= '<span class="mip-mono">' . $h($i['path']) . '</span>'; }
				$html .= '</div>';
			}
			$html .= '</div>';
		}

		// The parts that were counted
		$holdings = $a['physical_holdings'] ?? [];
		$html .= '<div class="mip-section">Discs and cartridges counted (' . count($holdings) . ')</div>';
		if (!$holdings) {
			$html .= '<p class="mip-quiet">None. Boxes, manuals and controllers don\'t count.</p>';
		} else {
			$html .= '<div role="list" class="mip-list' . '' . '">';
			foreach ($holdings as $at) {
				$html .= '<div role="listitem" class="mip-li"><div class="mip-line"><a class="mip-link" href="' . $h($this->editUrl('ca_objects', (int)$at['object_id'])) . '">' . $h($at['idno']) . '</a>'
					. '<span class="mip-note">' . $h($at['platform']) . '</span></div>'
					. '<span class="mip-note">' . $h($at['name']) . ' · ' . $h($at['location']) . '</span>';
				if ($at['dumped_crc32'] !== '') { $html .= '<span class="mip-mono">Dumped, CRC32 ' . $h($at['dumped_crc32']) . '</span>'; }
				$html .= '</div>';
			}
			$html .= '</div>';
		}

		if ($problems) {
			$html .= '<div class="mip-section">Problems</div><div role="list" class="mip-problems">';
			foreach ($problems as $p) { $html .= '<div role="listitem" class="mip-li">' . $h($p) . '</div>'; }
			$html .= '</div>';
		}
		return $html . '</section>';
	}

	/**
	 * Artifact: its parts or its parent, the Works it carries, and (for stations) what is installed on it.
	 */
	protected function renderObjectInspectorWidget(ca_objects $t_obj) : string {
		$h = [self::class, 'h'];
		$oid = (int)$t_obj->getPrimaryKey();
		$parent_id = (int)$t_obj->get('ca_objects.parent_id');
		$type = $t_obj->getTypeCode();
		$is_station = in_array($type, ['lab_equipment', 'hardware_console', 'hardware_peripheral'], true);
		$html = '';

		if ($is_station) {
			$rows = MarlaIpJustification::auditStation($t_obj);
			$bad = count(array_filter($rows, function ($r) { return !$r['backed']; }));
			if ($rows) {	// quiet until the lab records what is on its stations
				$html .= '<section class="mip-box" aria-labelledby="marla-station-title">';
				$html .= '<h3 class="mip-title" id="marla-station-title"><i class="fa fa-gamepad" aria-hidden="true"></i>Games on this station</h3>';
				if (!$rows) {
					$html .= '<p class="mip-quiet">None recorded.</p><p class="mip-quiet">If this is a flash cart, kiosk or headset, add each game under <em>Games installed on this station</em>.</p>';
				} else {
					$html .= $bad
						? '<div class="mip-status alert"><i class="fa fa-exclamation-triangle" aria-hidden="true"></i><div><b>' . self::plural($bad, 'game isn\'t', 'games aren\'t') . ' backed</b><span>The lab holds no spare complete copy for ' . ($bad === 1 ? 'it' : 'them') . '.</span></div></div>'
						: '<div class="mip-status ok"><i class="fa fa-check-circle" aria-hidden="true"></i><div><b>' . (count($rows) === 1 ? 'Its game is backed' : 'All ' . count($rows) . ' games backed') . '</b><span>' . (count($rows) === 1 ? 'It has' : 'Each has') . ' its own original copy in the collection.</span></div></div>';
					$html .= '<div role="list" class="mip-list' . '' . '">';
					foreach ($rows as $r) {
						$html .= '<div role="listitem" class="mip-li"><div class="mip-line"><a class="mip-link" href="' . $h($this->editUrl('ca_occurrences', $r['work_id'])) . '">' . $h($r['title']) . '</a>'
							. '<span class="mip-tag ' . ($r['backed'] ? 'ok' : 'alert') . '">' . ($r['backed'] ? 'Backed' : 'Not backed') . '</span></div>'
							. '<span class="mip-note">' . $h($r['platform'] ?: 'Platform unknown') . ($r['backed'] && $r['matches_dump'] ? ' · matches the lab\'s dump' : '') . '</span>';
						if ($r['path'] !== '') { $html .= '<span class="mip-mono">' . $h($r['path']) . '</span>'; }
						$html .= '</div>';
					}
					$html .= '</div>';
				}
				$html .= '</section>';
			}
		}

		// Works this artifact carries: its own, its parent's, or for a set, its parts' too (the
		// games built into a mini console are linked to its System part, like a compilation disc)
		$db = $t_obj->getDb();
		$counts = MarlaIpJustification::isMediaObject($t_obj, !$parent_id);
		$children = $parent_id ? [] : ($t_obj->getHierarchyChildren() ?: []);
		$holders = array_merge([$oid, $parent_id], array_map(function ($c) { return (int)$c['object_id']; }, $children));
		$qr = $db->query("SELECT DISTINCT x.occurrence_id FROM ca_objects_x_occurrences x JOIN ca_occurrences o ON o.occurrence_id = x.occurrence_id AND o.deleted = 0 WHERE x.object_id IN (?) ORDER BY x.object_id, x.`rank`, x.relation_id", [array_values(array_filter($holders))]);
		$works = [];
		while ($qr->nextRow()) { $works[] = (int)$qr->get('occurrence_id'); }
		$works = array_values(array_unique($works));
		if (!$works && !$children && !$parent_id) { return $html; }

		$html .= '<section class="mip-box" aria-labelledby="marla-artifact-title">';
		$html .= '<h3 class="mip-title" id="marla-artifact-title"><i class="fa fa-sitemap" aria-hidden="true"></i>This artifact</h3>';
		if ($parent_id) {
			$t_parent = new ca_objects($parent_id);
			$html .= '<p class="mip-note">Part of <a class="mip-link" href="' . $h($this->editUrl('ca_objects', $parent_id)) . '">' . $h($t_parent->get('ca_objects.idno')) . '</a> ' . $h($t_parent->get('ca_objects.preferred_labels.name')) . '</p>';
		} elseif ($children) {
			$html .= '<div class="mip-note">' . self::plural(count($children), 'part', 'parts') . ':</div><div class="mip-chips">';
			foreach ($children as $c) {
				$html .= '<a class="mip-chip" href="' . $h($this->editUrl('ca_objects', (int)$c['object_id'])) . '">' . $h($c['idno']) . '</a>';
			}
			$html .= '</div>';
		}
		if ($works) {
			$html .= '<p class="mip-quiet" style="margin-top:6px">' . ($children
				? 'Its parts that carry the games (discs, cartridges, a built-in system) are what count as copies.'
				: ($counts ? 'Carries the game, so it counts as a copy towards IP Justification.' : 'Doesn\'t carry the game (box, manual or hardware), so it isn\'t counted as a copy.')) . '</p>';
			$html .= '<div role="list" class="mip-list">';
			foreach (array_slice($works, 0, 8) as $wid) {
				$a = MarlaIpJustification::auditWork($wid);
				$n = (int)($a['total_playable_copies'] ?? 0);
				$html .= '<div role="listitem" class="mip-li"><div class="mip-line"><a class="mip-link" href="' . $h($this->editUrl('ca_occurrences', $wid)) . '">' . $h($a['work_title'] ?? '') . '</a>'
					. '<span class="mip-tag ' . ($n > 0 ? 'ok' : 'plain') . '">' . self::plural($n, 'copy', 'copies') . '</span></div></div>';
			}
			$html .= '</div>';
			if (count($works) > 8) { $html .= '<p class="mip-note">and ' . (count($works) - 8) . ' more.</p>'; }
		} else {
			$html .= '<p class="mip-quiet" style="margin-top:6px">Not linked to a Work yet.</p>';
		}
		return $html . '</section>';
	}

	public static function newWorkIdno() : string {
		do {
			$idno = substr(str_shuffle(str_repeat('abcdefghjkmnpqrstuvwxyz23456789', 3)), 0, 8);
		} while (ca_occurrences::find(['idno' => $idno], ['returnAs' => 'count']));
		return $idno;
	}
}
