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
			}
		} elseif ($table_name === 'ca_objects') {
			$buf .= $this->renderObjectInspectorWidget($t_item);
		}

		if ($buf) {
			$params['caEditorInspectorAppend'] = ($params['caEditorInspectorAppend'] ?? '') . $buf;
		}

		return $params;
	}

	/**
	 * Render IP justification audit widget for Playable Works in Providence inspector
	 */
	protected function renderOccurrenceAuditInspector(ca_occurrences $t_work) : string {
		$req = $this->getRequest();
		$audit = MarlaIpJustification::auditWork($t_work);
		if (!$audit || empty($audit['ok'])) { return ''; }

		$playable = (int)$audit['total_playable_copies'];
		$required = (int)$audit['required_media_count'];
		$required_roles = $audit['required_media_roles'] ?? [];
		$exact = (int)$audit['exact_binary_copies'];
		$title_lvl = (int)$audit['title_level_copies'];
		$is_installed = !empty($audit['rom_installed_on_flashcart']);
		$flashcart_path = $audit['flashcart_path'] ?? '';
		$holdings = $audit['physical_holdings'] ?? [];
		$surplus = $audit['surplus_or_orphaned'] ?? [];
		$warnings = $audit['warnings'] ?? [];

		$html = '<div class="marla-inspector-box">';
		$html .= '<div class="marla-inspector-header">';
		$html .= '<span class="marla-inspector-title"><i class="fa fa-balance-scale"></i> IP Justification</span>';
		$html .= '<span class="marla-inspector-badge">MARLA Engine</span>';
		$html .= '</div>';

		if ($playable > 0) {
			$html .= '<div class="marla-inspector-status ok">';
			$html .= '<div class="marla-inspector-status-head"><i class="fa fa-check-circle"></i> ' . $playable . ' Playable ' . ($playable === 1 ? 'Copy' : 'Copies') . ' Authorized</div>';
			$html .= '<div class="marla-inspector-status-sub">Strict 1:1 physical backing in arcade collection</div>';
			$html .= '</div>';
		} else {
			$html .= '<div class="marla-inspector-status alert">';
			$html .= '<div class="marla-inspector-status-head"><i class="fa fa-exclamation-triangle"></i> 0 Playable Copies Authorized</div>';
			$html .= '<div class="marla-inspector-status-sub">No complete data-bearing media set found</div>';
			$html .= '</div>';
		}

		if ($required > 1 || count($required_roles) > 0) {
			$html .= '<div class="marla-inspector-card">';
			$html .= '<strong>Set Requirement:</strong> ' . $required . ' media parts per unit';
			if (count($required_roles) > 0) {
				$html .= '<br/><span class="marla-inspector-meta">Roles: ' . htmlspecialchars(join(', ', $required_roles)) . '</span>';
			}
			$html .= '</div>';
		}

		$html .= '<div class="marla-inspector-pills">';
		$html .= '<div class="marla-inspector-pill ok"><strong>' . $exact . '</strong> Binary</div>';
		$html .= '<div class="marla-inspector-pill"><strong>' . $title_lvl . '</strong> Fair Use</div>';
		$html .= '</div>';

		if ($is_installed) {
			if ($playable > 0) {
				$html .= '<div class="marla-inspector-status teal">';
				$html .= '<i class="fa fa-microchip"></i> <strong>Flashcart:</strong> Installed &amp; Justified';
				if ($flashcart_path) {
					$html .= '<div class="marla-inspector-mono">' . htmlspecialchars($flashcart_path) . '</div>';
				}
				$html .= '</div>';
			} else {
				$html .= '<div class="marla-inspector-status alert">';
				$html .= '<i class="fa fa-ban"></i> <strong>ALERT:</strong> Installed on flashcart without physical justification!';
				$html .= '</div>';
			}
		}

		$html .= '<div class="marla-inspector-section">';
		$html .= '<span>Physical Media Atoms</span>';
		$html .= '<span class="marla-inspector-count">' . count($holdings) . '</span>';
		$html .= '</div>';

		if (count($holdings) === 0) {
			$html .= '<div class="marla-inspector-empty">No physical media linked</div>';
		} else {
			$html .= '<div class="marla-inspector-list">';
			foreach ($holdings as $atom) {
				$obj_url = $req ? caNavUrl($req, 'editor/objects', 'ObjectEditor', 'Edit', ['object_id' => $atom['object_id']]) : '#';
				$html .= '<div class="marla-inspector-item">';
				$html .= '<div class="marla-inspector-item-top">';
				$html .= '<a href="' . htmlspecialchars($obj_url) . '" class="marla-inspector-link">' . htmlspecialchars($atom['idno']) . '</a>';
				if (!empty($atom['condition'])) {
					$html .= '<span class="marla-inspector-note">' . htmlspecialchars($atom['condition']) . '</span>';
				}
				$html .= '</div>';
				$html .= '<div class="marla-inspector-row">' . htmlspecialchars($atom['name']) . '</div>';
				$html .= '<div class="marla-inspector-note"><i class="fa fa-map-marker"></i> ' . htmlspecialchars($atom['location']) . '</div>';
				if (!empty($atom['dumped_crc32'])) {
					$html .= '<div class="marla-inspector-mono">CRC: ' . htmlspecialchars($atom['dumped_crc32']) . '</div>';
				}
				$html .= '</div>';
			}
			$html .= '</div>';
		}

		if (count($surplus) > 0 || count($warnings) > 0) {
			$html .= '<div class="marla-inspector-diag">';
			$html .= '<div class="marla-inspector-diag-head"><i class="fa fa-exclamation-circle"></i> Diagnostics:</div>';
			$html .= '<ul>';
			foreach ($surplus as $s) {
				$html .= '<li>' . htmlspecialchars($s) . '</li>';
			}
			foreach ($warnings as $w) {
				$html .= '<li>' . htmlspecialchars($w) . '</li>';
			}
			$html .= '</ul>';
			$html .= '</div>';
		}

		$html .= '</div>';
		return $html;
	}

	/**
	 * Render IP and component breakdown widget for Objects in Providence inspector
	 */
	protected function renderObjectInspectorWidget(ca_objects $t_obj) : string {
		$req = $this->getRequest();
		$oid = (int)$t_obj->getPrimaryKey();
		$parent_id = (int)$t_obj->get('ca_objects.parent_id');
		$part_code = MarlaIpJustification::resolvePartCodeIdno($t_obj);
		$obj_type = $t_obj->getTypeCode();
		$db = $t_obj->getDb();

		$scope_ids = array_filter([$oid, $parent_id]);
		$in_clause = join(',', array_map('intval', $scope_ids));
		$qr = $db->query("SELECT DISTINCT occurrence_id FROM ca_objects_x_occurrences WHERE object_id IN ({$in_clause})");
		$works = [];
		while ($qr->nextRow()) {
			$wid = (int)$qr->get('occurrence_id');
			$t_w = new ca_occurrences($wid);
			if ($t_w->getPrimaryKey()) {
				$works[] = [
					'id' => $wid,
					'idno' => $t_w->get('ca_occurrences.idno'),
					'title' => $t_w->get('ca_occurrences.preferred_labels.name'),
					'audit' => MarlaIpJustification::auditWork($t_w)
				];
			}
		}

		$html = '<div class="marla-inspector-box">';
		$html .= '<div class="marla-inspector-header">';
		$html .= '<span class="marla-inspector-title"><i class="fa fa-sitemap"></i> IP &amp; Component Audit</span>';
		$html .= '<span class="marla-inspector-badge">MARLA</span>';
		$html .= '</div>';

		if ($parent_id > 0) {
			$t_parent = new ca_objects($parent_id);
			$parent_url = $req ? caNavUrl($req, 'editor/objects', 'ObjectEditor', 'Edit', ['object_id' => $parent_id]) : '#';
			$html .= '<div class="marla-inspector-card">';
			$html .= '<div class="marla-inspector-note">Parent Container:</div>';
			$html .= '<a href="' . htmlspecialchars($parent_url) . '" class="marla-inspector-link">' . htmlspecialchars($t_parent->get('ca_objects.idno')) . '</a>';
			$html .= '<div class="marla-inspector-row">' . htmlspecialchars($t_parent->get('ca_objects.preferred_labels.name')) . '</div>';
			$html .= '</div>';

			if ($part_code === 'A' || $obj_type === 'part_a_content') {
				$html .= '<div class="marla-inspector-status ok">';
				$html .= '<div class="marla-inspector-status-head"><i class="fa fa-play-circle"></i> Part A: Data-Bearing Media Atom</div>';
				$html .= '<div class="marla-inspector-status-sub">Contributes directly to Work IP Justification</div>';
				$html .= '</div>';
			} else {
				$part_names = ['B' => 'Part B: Container / Box', 'C' => 'Part C: Manual / Paper', 'D' => 'Part D: Peripheral / Controller', 'E' => 'Part E: Cable / Adapter', 'F' => 'Part F: Non-Printed Bonus / Map'];
				$lbl = $part_names[$part_code] ?? "Part {$part_code}";
				$html .= '<div class="marla-inspector-card">';
				$html .= '<strong>' . htmlspecialchars($lbl) . '</strong>';
				$html .= '<div class="marla-inspector-note">Physical preservation component (non-executing)</div>';
				$html .= '</div>';
			}
		} else {
			$children = $t_obj->getHierarchyChildren();
			$child_cnt = is_array($children) ? count($children) : 0;
			$html .= '<div class="marla-inspector-card">';
			$html .= '<div class="marla-inspector-row"><strong>Component Parts (' . $child_cnt . '):</strong></div>';
			if ($child_cnt === 0) {
				$html .= '<div class="marla-inspector-empty">Standalone loose item (no child breakdown)</div>';
			} else {
				$html .= '<div class="marla-inspector-chips">';
				foreach ($children as $c) {
					$c_url = $req ? caNavUrl($req, 'editor/objects', 'ObjectEditor', 'Edit', ['object_id' => $c['object_id']]) : '#';
					$html .= '<a href="' . htmlspecialchars($c_url) . '" class="marla-inspector-chip">' . htmlspecialchars($c['idno']) . '</a> ';
				}
				$html .= '</div>';
			}
			$html .= '</div>';
		}

		if (count($works) > 0) {
			$html .= '<div class="marla-inspector-section"><span>Linked Playable Work' . (count($works) > 1 ? 's' : '') . '</span></div>';
			foreach ($works as $w) {
				$work_url = $req ? caNavUrl($req, 'editor/occurrences', 'OccurrenceEditor', 'Edit', ['occurrence_id' => $w['id']]) : '#';
				$html .= '<div class="marla-inspector-subcard">';
				$html .= '<a href="' . htmlspecialchars($work_url) . '" class="marla-inspector-link">' . htmlspecialchars($w['title']) . '</a>';
				$html .= '<div class="marla-inspector-note">Work Rights: <strong>' . (int)$w['audit']['total_playable_copies'] . ' Playable ' . ((int)$w['audit']['total_playable_copies'] === 1 ? 'Copy' : 'Copies') . '</strong></div>';
				$html .= '</div>';
			}
		} else {
			$html .= '<div class="marla-inspector-diag"><i class="fa fa-info-circle"></i> No Playable Work linked yet</div>';
		}

		$html .= '</div>';
		return $html;
	}

	public static function newWorkIdno() : string {
		do {
			$idno = substr(str_shuffle(str_repeat('abcdefghjkmnpqrstuvwxyz23456789', 3)), 0, 8);
		} while (ca_occurrences::find(['idno' => $idno], ['returnAs' => 'count']));
		return $idno;
	}
}
