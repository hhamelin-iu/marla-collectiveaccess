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

	/**
	 * New-lot screen only. CollectiveAccess numbers a new lot automatically and shows the next number
	 * as the text "<2 on save>" in span#idno_stub_lot, with no way to change it. Replace that text with
	 * a small number box that stays automatic until the student edits it:
	 *  - untouched, nothing extra is submitted and the server numbers the lot as before;
	 *  - edited, the box is submitted as idno_stub_lot and the server uses it;
	 *  - either way the full number (year.number) is checked against existing lots as they type, and
	 *    the server still refuses a duplicate when saving.
	 * The year box is untouched; the suggested number follows it. Only a NEW lot has the span.
	 */
	private const LOT_SERIAL_JS = <<<'JS'
document.addEventListener('DOMContentLoaded', function () {
	var span = document.getElementById('idno_stub_lot');
	var year = document.getElementById('idno_stub_year');
	if (year && year.tagName === 'INPUT') { year.placeholder = 'Year'; }
	if (span && span.tagName === 'INPUT') { span.placeholder = 'Batch'; return; }	// existing lot: plain inputs already
	if (!span || span.tagName !== 'SPAN' || !year) { return; }
	var checkUrl = __CHECK_URL__;
	var input = document.createElement('input');
	input.type = 'text'; input.maxLength = 6; input.autocomplete = 'off'; input.placeholder = 'Batch';
	input.title = 'Numbered automatically. Change it only to use a different number.';
	input.style.cssText = 'width:4.5em; margin-left:2px;';
	var note = document.createElement('span');
	note.style.cssText = 'margin-left:8px; font-size:12px;';
	span.parentNode.insertBefore(input, span);
	span.parentNode.insertBefore(note, span.nextSibling);
	span.style.display = 'none';	// core keeps writing "<N on save>" here; it is only read now
	var suggested = '', edited = false, timer = null, seq = 0;
	function say(text, color) { note.textContent = text; note.style.color = color || ''; }
	function check() {
		clearTimeout(timer);
		if (!edited) { say(''); return; }
		var n = input.value.trim();
		if (!/^[0-9]+$/.test(n)) { say('Numbers only', '#b91c1c'); return; }
		timer = setTimeout(function () {
			var mine = ++seq, idno = year.value.trim() + '.' + n;
			fetch(checkUrl + (checkUrl.indexOf('?') < 0 ? '?' : '&') + 'idno_stub=' + encodeURIComponent(idno), {credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}})	// CA only skips its page layout for AJAX requests
				.then(function (r) { return r.json(); })
				.then(function (d) { if (mine === seq) { say(idno + (d.taken ? ' is already used' : ' is free'), d.taken ? '#b91c1c' : '#15803d'); } })
				.catch(function () { if (mine === seq) { say(''); } });
		}, 250);
	}
	function sync() {
		var m = (span.textContent || '').match(/<\s*(\d+)\s[^>]*>/);
		if (!m) { return; }
		suggested = m[1];
		if (!edited) { input.value = suggested; }
		check();
	}
	input.addEventListener('input', function () { edited = true; input.name = input.value.trim() ? 'idno_stub_lot' : ''; check(); });
	input.addEventListener('change', function () {
		if (!input.value.trim()) { edited = false; input.name = ''; input.value = suggested; check(); }	// emptied: back to automatic
	});
	new MutationObserver(sync).observe(span, {childList: true, characterData: true, subtree: true});
	sync();
});
JS;

	public function hookRenderMenuBar($menu_bar) {
		// Every editor: same text box widths in Firefox as in Chromium (see themes/default/css/editor_fields.css).
		if (($req = $this->getRequest()) && strpos((string)$req->getModulePath(), 'editor') === 0) {
			MetaTagManager::addLink('stylesheet', __CA_URL_ROOT__ . '/app/plugins/marlaIntake/themes/default/css/editor_fields.css?v=1', 'text/css');
		}
		if (($req = $this->getRequest()) && strpos((string)$req->getModulePath(), 'object_lots') !== false) {
			AssetLoadManager::addComplementaryScript(str_replace('__CHECK_URL__', json_encode(caNavUrl($req, 'marlaIntake', 'Intake', 'LotExists')), self::LOT_SERIAL_JS));
		}
		if (($req = $this->getRequest()) && $req->user && $req->user->canDoAction('can_create_ca_objects')) {
			$menu_bar['New']['navigation'] = array_merge([
				'marla_intake' => [
					'displayName' => _t('MARLA Intake (search IGDB)'),
					'default' => ['module' => 'marlaIntake', 'controller' => 'Intake', 'action' => 'Index'],
					'is_enabled' => 1, 'requires' => [], 'parameters' => [],
				],
			], $menu_bar['New']['navigation'] ?? []);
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

	public function hookBeforeSaveItem($params) {
		$table_num = self::TABLES[$params['table_name']] ?? null;
		if ($table_num && ($id = (int)($params['id'] ?? 0))) {
			$this->snapshots["{$table_num}:{$id}"] = self::attributeState($table_num, $id);
		}
		return $params;
	}

	public function hookSaveItem($params) {
		$table_num = self::TABLES[$params['table_name']] ?? null;
		$t = $params['instance'] ?? null;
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

		$html = '<div class="marla-inspector-box" style="margin-top: 15px; padding-top: 10px; border-top: 2px solid #0284c7; font-size: 11px; line-height: 1.4; color: #1e293b;">';
		$html .= '<div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 6px;">';
		$html .= '<span style="font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; font-size: 10px; color: #0369a1;"><i class="fa fa-balance-scale" style="margin-right: 4px;"></i> IP Justification</span>';
		$html .= '<span style="font-size: 9px; font-weight: 600; color: #64748b; background: #e2e8f0; padding: 1px 5px; border-radius: 3px;">MARLA Engine</span>';
		$html .= '</div>';

		// Playable status badge
		if ($playable > 0) {
			$html .= '<div style="background: #ecfdf5; border: 1px solid #6ee7b7; border-radius: 4px; padding: 6px 8px; margin-bottom: 8px;">';
			$html .= '<div style="font-weight: 800; font-size: 12px; color: #065f46; display: flex; align-items: center; gap: 5px;">';
			$html .= '<i class="fa fa-check-circle" style="color: #059669; font-size: 14px;"></i> ' . $playable . ' Playable ' . ($playable === 1 ? 'Copy' : 'Copies') . ' Authorized';
			$html .= '</div>';
			$html .= '<div style="font-size: 10px; color: #047857; margin-top: 2px;">Strict 1:1 physical backing in arcade collection</div>';
			$html .= '</div>';
		} else {
			$html .= '<div style="background: #fff1f2; border: 1px solid #fca5a5; border-radius: 4px; padding: 6px 8px; margin-bottom: 8px;">';
			$html .= '<div style="font-weight: 800; font-size: 12px; color: #9f1239; display: flex; align-items: center; gap: 5px;">';
			$html .= '<i class="fa fa-exclamation-triangle" style="color: #dc2626; font-size: 14px;"></i> 0 Playable Copies Authorized';
			$html .= '</div>';
			$html .= '<div style="font-size: 10px; color: #be123c; margin-top: 2px;">No complete data-bearing media set found</div>';
			$html .= '</div>';
		}

		// Set Requirement
		if ($required > 1 || count($required_roles) > 0) {
			$html .= '<div style="background: #f1f5f9; border: 1px solid #cbd5e1; border-radius: 3px; padding: 4px 6px; margin-bottom: 6px; font-size: 10px;">';
			$html .= '<strong>Set Requirement:</strong> ' . $required . ' media parts per unit';
			if (count($required_roles) > 0) {
				$html .= '<br/><span style="color: #64748b;">Roles: ' . htmlspecialchars(join(', ', $required_roles)) . '</span>';
			}
			$html .= '</div>';
		}

		// Match breakdown pills
		$html .= '<div style="display: flex; gap: 4px; margin-bottom: 8px; font-size: 10px;">';
		$html .= '<div style="flex: 1; background: #f0fdf4; border: 1px solid #bbf7d0; padding: 3px 5px; border-radius: 3px; color: #166534; text-align: center;">';
		$html .= '<strong>' . $exact . '</strong> Binary';
		$html .= '</div>';
		$html .= '<div style="flex: 1; background: #f8fafc; border: 1px solid #e2e8f0; padding: 3px 5px; border-radius: 3px; color: #334155; text-align: center;">';
		$html .= '<strong>' . $title_lvl . '</strong> Fair Use';
		$html .= '</div>';
		$html .= '</div>';

		// Flashcart status
		if ($is_installed) {
			if ($playable > 0) {
				$html .= '<div style="background: #f0fdfa; border: 1px solid #99f6e4; color: #0f766e; padding: 4px 6px; border-radius: 3px; margin-bottom: 8px; font-size: 10px;">';
				$html .= '<i class="fa fa-microchip"></i> <strong>Flashcart:</strong> Installed &amp; Justified';
				if ($flashcart_path) {
					$html .= '<div style="font-family: monospace; font-size: 9px; color: #134e4a; margin-top: 2px; word-break: break-all;">' . htmlspecialchars($flashcart_path) . '</div>';
				}
				$html .= '</div>';
			} else {
				$html .= '<div style="background: #fef2f2; border: 1px solid #f87171; color: #991b1b; padding: 4px 6px; border-radius: 3px; margin-bottom: 8px; font-size: 10px;">';
				$html .= '<i class="fa fa-ban"></i> <strong>ALERT:</strong> Installed on flashcart without physical justification!';
				$html .= '</div>';
			}
		}

		// Physical media breakdown
		$html .= '<div style="font-weight: 700; font-size: 10px; color: #475569; text-transform: uppercase; margin-bottom: 4px; display: flex; justify-content: space-between;">';
		$html .= '<span>Physical Media Atoms</span>';
		$html .= '<span style="color: #0284c7;">' . count($holdings) . '</span>';
		$html .= '</div>';

		if (count($holdings) === 0) {
			$html .= '<div style="color: #94a3b8; font-style: italic; font-size: 10px; margin-bottom: 8px;">No physical media linked</div>';
		} else {
			$html .= '<div style="max-height: 140px; overflow-y: auto; margin-bottom: 8px; border: 1px solid #e2e8f0; border-radius: 4px; background: #ffffff;">';
			foreach ($holdings as $atom) {
				$obj_url = $req ? caNavUrl($req, 'editor/objects', 'ObjectEditor', 'Edit', ['object_id' => $atom['object_id']]) : '#';
				$html .= '<div style="padding: 4px 6px; border-bottom: 1px solid #f1f5f9; font-size: 10px;">';
				$html .= '<div style="display: flex; justify-content: space-between; align-items: baseline;">';
				$html .= '<a href="' . htmlspecialchars($obj_url) . '" style="font-weight: 700; color: #0284c7; text-decoration: none;">' . htmlspecialchars($atom['idno']) . '</a>';
				if (!empty($atom['condition'])) {
					$html .= '<span style="color: #64748b; font-size: 9px;">' . htmlspecialchars($atom['condition']) . '</span>';
				}
				$html .= '</div>';
				$html .= '<div style="color: #334155; font-size: 10px;">' . htmlspecialchars($atom['name']) . '</div>';
				$html .= '<div style="color: #64748b; font-size: 9px;"><i class="fa fa-map-marker"></i> ' . htmlspecialchars($atom['location']) . '</div>';
				if (!empty($atom['dumped_crc32'])) {
					$html .= '<div style="font-family: monospace; font-size: 9px; color: #0369a1;">CRC: ' . htmlspecialchars($atom['dumped_crc32']) . '</div>';
				}
				$html .= '</div>';
			}
			$html .= '</div>';
		}

		// Warnings / Surplus / Diagnostics
		if (count($surplus) > 0 || count($warnings) > 0) {
			$html .= '<div style="background: #fffbeb; border: 1px solid #fde68a; border-radius: 4px; padding: 5px 6px; font-size: 10px; color: #92400e;">';
			$html .= '<div style="font-weight: 700;"><i class="fa fa-exclamation-circle"></i> Diagnostics:</div>';
			$html .= '<ul style="margin: 2px 0 0 12px; padding: 0;">';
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
		$part_code = strtoupper(trim((string)$t_obj->get('ca_objects.part_code')));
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

		$html = '<div class="marla-inspector-box" style="margin-top: 15px; padding-top: 10px; border-top: 2px solid #0284c7; font-size: 11px; line-height: 1.4; color: #1e293b;">';
		$html .= '<div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 6px;">';
		$html .= '<span style="font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; font-size: 10px; color: #0369a1;"><i class="fa fa-sitemap" style="margin-right: 4px;"></i> IP &amp; Component Audit</span>';
		$html .= '<span style="font-size: 9px; font-weight: 600; color: #64748b; background: #e2e8f0; padding: 1px 5px; border-radius: 3px;">MARLA</span>';
		$html .= '</div>';

		// Component or Parent identification
		if ($parent_id > 0) {
			$t_parent = new ca_objects($parent_id);
			$parent_url = $req ? caNavUrl($req, 'editor/objects', 'ObjectEditor', 'Edit', ['object_id' => $parent_id]) : '#';
			$html .= '<div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 4px; padding: 5px 7px; margin-bottom: 8px;">';
			$html .= '<div style="font-size: 10px; color: #64748b;">Parent Container:</div>';
			$html .= '<a href="' . htmlspecialchars($parent_url) . '" style="font-weight: 700; color: #0284c7; text-decoration: none; font-size: 11px;">' . htmlspecialchars($t_parent->get('ca_objects.idno')) . '</a>';
			$html .= '<div style="font-size: 10px; color: #334155;">' . htmlspecialchars($t_parent->get('ca_objects.preferred_labels.name')) . '</div>';
			$html .= '</div>';

			// Part role badge
			if ($part_code === 'A' || $obj_type === 'part_a_content') {
				$html .= '<div style="background: #ecfdf5; border: 1px solid #6ee7b7; color: #065f46; padding: 4px 6px; border-radius: 3px; margin-bottom: 8px; font-size: 10px; font-weight: 700;">';
				$html .= '<i class="fa fa-play-circle" style="color: #059669;"></i> Part A: Data-Bearing Media Atom';
				$html .= '<div style="font-weight: normal; font-size: 9px; color: #047857;">Contributes directly to Work IP Justification</div>';
				$html .= '</div>';
			} else {
				$part_names = ['B' => 'Part B: Container / Box', 'C' => 'Part C: Manual / Paper', 'D' => 'Part D: Ephemera', 'E' => 'Part E: Peripheral / Cable', 'F' => 'Part F: Bonus / Art'];
				$lbl = $part_names[$part_code] ?? "Part {$part_code}";
				$html .= '<div style="background: #f8fafc; border: 1px solid #cbd5e1; color: #475569; padding: 4px 6px; border-radius: 3px; margin-bottom: 8px; font-size: 10px;">';
				$html .= '<strong>' . htmlspecialchars($lbl) . '</strong>';
				$html .= '<div style="font-size: 9px; color: #64748b;">Physical preservation component (non-executing)</div>';
				$html .= '</div>';
			}
		} else {
			// Parent item
			$children = $t_obj->getHierarchyChildren();
			$child_cnt = is_array($children) ? count($children) : 0;
			$html .= '<div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 4px; padding: 5px 7px; margin-bottom: 8px;">';
			$html .= '<div style="font-size: 10px; font-weight: 700; color: #334155; margin-bottom: 2px;">Component Parts (' . $child_cnt . '):</div>';
			if ($child_cnt === 0) {
				$html .= '<div style="font-size: 10px; color: #64748b; font-style: italic;">Standalone loose item (no child breakdown)</div>';
			} else {
				$html .= '<div style="display: flex; flex-wrap: wrap; gap: 3px;">';
				foreach ($children as $c) {
					$c_url = $req ? caNavUrl($req, 'editor/objects', 'ObjectEditor', 'Edit', ['object_id' => $c['object_id']]) : '#';
					$html .= '<a href="' . htmlspecialchars($c_url) . '" style="background: #ffffff; border: 1px solid #cbd5e1; padding: 1px 4px; border-radius: 3px; font-size: 9px; font-weight: 600; color: #0284c7; text-decoration: none;">' . htmlspecialchars($c['idno']) . '</a> ';
				}
				$html .= '</div>';
			}
			$html .= '</div>';
		}

		// Linked Playable Works
		if (count($works) > 0) {
			$html .= '<div style="font-weight: 700; font-size: 10px; color: #475569; text-transform: uppercase; margin-bottom: 4px;">Linked Playable Work' . (count($works) > 1 ? 's' : '') . ':</div>';
			foreach ($works as $w) {
				$work_url = $req ? caNavUrl($req, 'editor/occurrences', 'OccurrenceEditor', 'Edit', ['occurrence_id' => $w['id']]) : '#';
				$html .= '<div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 4px; padding: 5px 6px; margin-bottom: 4px;">';
				$html .= '<a href="' . htmlspecialchars($work_url) . '" style="font-weight: 700; color: #0284c7; text-decoration: none; font-size: 11px;">' . htmlspecialchars($w['title']) . '</a>';
				$html .= '<div style="font-size: 10px; color: #64748b; margin-top: 2px;">';
				$html .= 'Work Rights: <strong>' . (int)$w['audit']['total_playable_copies'] . ' Playable ' . ((int)$w['audit']['total_playable_copies'] === 1 ? 'Copy' : 'Copies') . '</strong>';
				$html .= '</div>';
				$html .= '</div>';
			}
		} else {
			$html .= '<div style="background: #fffbeb; border: 1px solid #fde68a; border-radius: 3px; padding: 4px 6px; font-size: 10px; color: #92400e;">';
			$html .= '<i class="fa fa-info-circle"></i> No Playable Work linked yet';
			$html .= '</div>';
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
