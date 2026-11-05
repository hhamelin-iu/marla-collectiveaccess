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

	public static function newWorkIdno() : string {
		do {
			$idno = substr(str_shuffle(str_repeat('abcdefghjkmnpqrstuvwxyz23456789', 3)), 0, 8);
		} while (ca_occurrences::find(['idno' => $idno], ['returnAs' => 'count']));
		return $idno;
	}
}
