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
	var urls = __MARLA_LOT_URLS__;
	var span = document.getElementById('idno_stub_lot');
	var year = document.getElementById('idno_stub_year');
	var batchInput = span;
	var batchEdited = false;
	if (year && year.tagName === 'INPUT') { year.placeholder = 'Year'; }
	if (span && span.tagName === 'INPUT') {
		span.placeholder = 'Batch';
	} else if (span && span.tagName === 'SPAN' && year) {
		var input = document.createElement('input');
		input.type = 'text'; input.maxLength = 6; input.autocomplete = 'off'; input.placeholder = 'Batch';
		input.title = 'Numbered automatically. Change it only to use a different number.';
		input.style.cssText = 'width:4.5em; margin-left:2px;';
		var note = document.createElement('span');
		note.style.cssText = 'margin-left:8px; font-size:12px;';
		span.parentNode.insertBefore(input, span);
		span.parentNode.insertBefore(note, span.nextSibling);
		span.style.display = 'none';
		batchInput = input;
		var suggested = '', timer = null, seq = 0;
		function say(text, color) { note.textContent = text; note.style.color = color || ''; }
		function check() {
			clearTimeout(timer);
			if (!batchEdited) { say(''); return; }
			var n = input.value.trim();
			if (!/^[0-9]+$/.test(n)) { say('Numbers only', '#b91c1c'); return; }
			timer = setTimeout(function () {
				var mine = ++seq, idno = year.value.trim() + '.' + n;
				fetch(urls.check + (urls.check.indexOf('?') < 0 ? '?' : '&') + 'idno_stub=' + encodeURIComponent(idno), {credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}})
					.then(function (r) { return r.json(); })
					.then(function (d) { if (mine === seq) { say(idno + (d.taken ? ' is already used' : ' is free'), d.taken ? '#b91c1c' : '#15803d'); } })
					.catch(function () { if (mine === seq) { say(''); } });
			}, 250);
		}
		function sync() {
			var m = (span.textContent || '').match(/<\s*(\d+)\s[^>]*>/);
			if (!m) { return; }
			suggested = m[1];
			if (!batchEdited) { input.value = suggested; }
			check();
		}
		function refreshForYear() {
			var y = year.value.trim();
			if (!/^[0-9]{4}$/.test(y) || batchEdited) { return; }
			fetch(urls.nextBatch + (urls.nextBatch.indexOf('?') < 0 ? '?' : '&') + 'year=' + encodeURIComponent(y), {credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}})
				.then(function (r) { return r.json(); })
				.then(function (d) {
					if (d && d.batch && !batchEdited) {
						suggested = String(d.batch);
						input.value = suggested;
					}
				}).catch(function () {});
		}
		input.addEventListener('input', function () { batchEdited = true; input.name = input.value.trim() ? 'idno_stub_lot' : ''; check(); });
		input.addEventListener('change', function () {
			if (!input.value.trim()) { batchEdited = false; input.name = ''; input.value = suggested; check(); }
		});
		year.addEventListener('input', refreshForYear);
		year.addEventListener('change', refreshForYear);
		new MutationObserver(sync).observe(span, {childList: true, characterData: true, subtree: true});
		sync();
	}

	var form = document.getElementById('ObjectLotEditorForm');
	if (!form) { return; }
	var prefInput = form.querySelector('textarea[name*="Prefname"], input[type="text"][name*="Prefname"], input[type="text"][name*="preferred_labels"]');
	if (prefInput && !prefInput.placeholder) {
		prefInput.placeholder = 'Optional if Donor 1 filled';
	}
	var lotIdInput = form.querySelector('input[name="lot_id"]');
	var lotId = lotIdInput ? parseInt(lotIdInput.value || '0', 10) || 0 : 0;

	var entBundle = Array.prototype.slice.call(form.querySelectorAll('[id$="_bundle"]')).filter(function (sp) {
		var tpl = sp.querySelector('textarea.caNewItemTemplate');
		return tpl && tpl.value.indexOf('EntityEditor') >= 0;
	})[0];

	var bundleBody = entBundle ? entBundle.querySelector('[id$="ObjectLotEditorForm"]') : null;
	var bundleContainer = bundleBody ? bundleBody.querySelector('.bundleContainer') : null;
	var itemList = bundleContainer ? bundleContainer.querySelector('.caItemList') : null;
	var newItemList = bundleContainer ? bundleContainer.querySelector('.caNewItemList') : null;
	var addBtn = bundleContainer ? bundleContainer.querySelector('.caAddItemButton') : null;
	var subLabel = bundleBody ? bundleBody.querySelector('.bundleSubLabel') : null;
	var previewEl = entBundle ? entBundle.querySelector('.bundleContentPreview') : null;

	if (bundleContainer) { bundleContainer.classList.add('marla-lot-has-donors'); }
	if (newItemList) { newItemList.style.display = 'none'; }
	if (addBtn) { addBtn.style.display = 'none'; }
	if (subLabel && lotId <= 0) {
		subLabel.style.display = 'none';
	} else if (subLabel && window.jQuery) {
		jQuery(function () {
			if (!itemList || !itemList.querySelector('.caRelatedItem')) {
				subLabel.style.display = 'none';
			}
		});
	}

	var donorHtml = ''
		+ '<input type="hidden" name="marla_lot_donors_dirty" id="marla_lot_donors_dirty" value="0">'
		+ '<div class="labelInfo">'
		+ '  <div class="formLabel">'
		+ '    <label for="mld_d1_name">Donor 1</label><br>'
		+ '    <span class="marla-lot-donor-inline">'
		+ '      <input type="text" name="marla_donor1_name" id="mld_d1_name" size="46" autocomplete="off" placeholder="Search existing or enter new donor">'
		+ '      <select name="marla_donor1_type" id="mld_d1_type" title="Donor 1 is an Individual or Organization"><option value="individual">Individual</option><option value="organization">Organization</option></select>'
		+ '      <a href="#" class="caEditItemButton" id="mld_d1_edit" style="display:none;" title="Open entity record"><i class="caIcon fas fa-chevron-circle-right hierarchyIcon fa-1x"></i></a>'
		+ '    </span>'
		+ '  </div>'
		+ '  <table class="marla-lot-donor-tbl">'
		+ '    <tr>'
		+ '      <td>'
		+ '        <div class="formLabel">'
		+ '          <label for="mld_d1_email">E-mail</label><br>'
		+ '          <input type="text" inputmode="email" name="marla_donor1_email" id="mld_d1_email" size="30" placeholder="donor@example.com">'
		+ '        </div>'
		+ '      </td>'
		+ '      <td>'
		+ '        <div class="formLabel">'
		+ '          <label for="mld_d1_p1">Phone 1</label><br>'
		+ '          <input type="text" inputmode="tel" name="marla_donor1_phone1" id="mld_d1_p1" size="20" placeholder="(317) 555-0100">'
		+ '        </div>'
		+ '      </td>'
		+ '      <td>'
		+ '        <div class="formLabel">'
		+ '          <label for="mld_d1_p2">Phone 2</label><br>'
		+ '          <input type="text" inputmode="tel" name="marla_donor1_phone2" id="mld_d1_p2" size="20" placeholder="Secondary phone">'
		+ '        </div>'
		+ '      </td>'
		+ '    </tr>'
		+ '  </table>'
		+ '  <div class="formLabelPlain marla-lot-donor-hint" id="mld_hint" style="display:none;"></div>'
		+ '</div>'
		+ '<div id="mld_extra_list">'
		+ '  <div class="labelInfo" id="mld_ob_row" style="display:none;">'
		+ '    <div style="float:right;"><a href="#" class="caDeleteItemButton" id="mld_ob_del" title="Remove on behalf of"><i class="caIcon fas fa-times-circle fa-1x"></i></a></div>'
		+ '    <div class="formLabel">'
		+ '      <label for="mld_ob_name">On behalf of</label><br>'
		+ '      <span class="marla-lot-donor-inline">'
		+ '        <input type="text" name="marla_onbehalf_name" id="mld_ob_name" size="46" autocomplete="off" placeholder="Person, studio, or organization represented">'
		+ '        <select name="marla_onbehalf_type" id="mld_ob_type" title="On behalf of is an Individual or Organization"><option value="individual" selected>Individual</option><option value="organization">Organization</option></select>'
		+ '        <a href="#" class="caEditItemButton" id="mld_ob_edit" style="display:none;" title="Open entity record"><i class="caIcon fas fa-chevron-circle-right hierarchyIcon fa-1x"></i></a>'
		+ '      </span>'
		+ '    </div>'
		+ '  </div>'
		+ '</div>'
		+ '<div class="button labelInfo marla-lot-add-bar">'
		+ '  <a href="#" id="mld_add_co"><i class="caIcon fas fa-plus-circle" style="font-size: 15px;"></i> Add co-donor</a>'
		+ '  <a href="#" id="mld_add_ob"><i class="caIcon fas fa-plus-circle" style="font-size: 15px;"></i> Add on behalf of</a>'
		+ '</div>';

	var wrap = document.createElement('div');
	wrap.className = 'marla-lot-donors';
	if (bundleContainer) {
		wrap.innerHTML = donorHtml;
		if (itemList && itemList.nextSibling) {
			bundleContainer.insertBefore(wrap, itemList.nextSibling);
		} else {
			bundleContainer.appendChild(wrap);
		}
	} else {
		var fallback = document.createElement('span');
		fallback.innerHTML = ''
			+ '<div class="bundleLabel">'
			+ '  <span class="formLabelText">Donors</span>'
			+ '  <div><div class="bundleContainer">' + donorHtml + '</div></div>'
			+ '</div>';
		var ctrlBox = form.querySelector('.control-box');
		if (ctrlBox && ctrlBox.parentNode) {
			ctrlBox.parentNode.insertBefore(fallback, ctrlBox);
		} else {
			form.appendChild(fallback);
		}
	}

	var dirtyEl = document.getElementById('marla_lot_donors_dirty');
	var d1 = document.getElementById('mld_d1_name');
	var d1Type = document.getElementById('mld_d1_type');
	var d1Email = document.getElementById('mld_d1_email');
	var d1P1 = document.getElementById('mld_d1_p1');
	var d1P2 = document.getElementById('mld_d1_p2');
	var d1Edit = document.getElementById('mld_d1_edit');
	var extraList = document.getElementById('mld_extra_list');
	var obRow = document.getElementById('mld_ob_row');
	var ob = document.getElementById('mld_ob_name');
	var obType = document.getElementById('mld_ob_type');
	var obEdit = document.getElementById('mld_ob_edit');
	var obDel = document.getElementById('mld_ob_del');
	var addCoBtn = document.getElementById('mld_add_co');
	var addObBtn = document.getElementById('mld_add_ob');
	var hint = document.getElementById('mld_hint');
	var donorsCatalog = [];

	function entityEditHref(id) {
		return urls.entityEdit.replace(/\/0(\b|\/|$)/, '/' + String(id) + '$1');
	}
	function findExact(name, preferredType) {
		var low = name.trim().toLowerCase();
		if (!low) { return null; }
		var matches = donorsCatalog.filter(function (d) { return d.name.toLowerCase() === low; });
		if (!matches.length) { return null; }
		if (preferredType) {
			var byType = matches.filter(function (d) { return d.type === preferredType; })[0];
			if (byType) { return byType; }
		}
		return matches[0];
	}
	function coDonorInputs() {
		return Array.prototype.slice.call(extraList.querySelectorAll('input[name="marla_codonor_name[]"]'));
	}
	function updatePreview() {
		if (!previewEl) { return; }
		var names = [];
		if (d1.value.trim()) { names.push(d1.value.trim()); }
		coDonorInputs().forEach(function (inp) { if (inp.value.trim()) { names.push(inp.value.trim()); } });
		if (ob.value.trim()) { names.push(ob.value.trim()); }
		previewEl.textContent = names.join(', ');
	}
	function updateEditLink(inp, typeEl, linkEl) {
		var m = findExact(inp.value, typeEl.value);
		if (m && m.entity_id) {
			linkEl.href = entityEditHref(m.entity_id);
			linkEl.style.display = 'inline';
		} else {
			linkEl.style.display = 'none';
		}
	}
	function updateEditLinks() {
		updateEditLink(d1, d1Type, d1Edit);
		updateEditLink(ob, obType, obEdit);
		extraList.querySelectorAll('.mld-co-row').forEach(function (row) {
			updateEditLink(row.querySelector('input'), row.querySelector('select'), row.querySelector('.caEditItemButton'));
		});
	}
	function markDirty() { dirtyEl.value = '1'; }
	[d1, d1Type, d1Email, d1P1, d1P2, ob, obType].forEach(function (el) {
		el.addEventListener('input', function () { markDirty(); updatePreview(); });
		el.addEventListener('change', function () { markDirty(); updatePreview(); });
	});
	function updateD1Hint() {
		var val = d1.value.trim();
		updateEditLink(d1, d1Type, d1Edit);
		updatePreview();
		if (!val) { hint.textContent = ''; hint.style.display = 'none'; return; }
		var exact = findExact(val, d1Type.value);
		if (exact) {
			if (exact.email && !d1Email.value.trim()) { d1Email.value = exact.email; }
			if (exact.phone1 && !d1P1.value.trim()) { d1P1.value = exact.phone1; }
			if (exact.phone2 && !d1P2.value.trim()) { d1P2.value = exact.phone2; }
			hint.textContent = 'Existing ' + exact.type + (exact.email || exact.phone1 ? ' (contact details loaded)' : '');
		} else {
			hint.textContent = 'New ' + d1Type.value + ' entity will be created on Save';
		}
		hint.style.display = 'block';
	}
	function attachAutocomplete(inp, typeEl, onPick) {
		if (!window.jQuery || !jQuery.fn || !jQuery.fn.autocomplete) { return; }
		var $inp = jQuery(inp);
		$inp.autocomplete({
			minLength: 2,
			delay: 0,
			source: function (request, response) {
				var q = (request.term || '').trim().toLowerCase();
				if (q.length < 2) { response([]); return; }
				var indStarts = [], indContains = [], orgStarts = [], orgContains = [];
				donorsCatalog.forEach(function (d) {
					var i = d.name.toLowerCase().indexOf(q);
					if (i < 0) { return; }
					var isOrg = (d.type === 'organization');
					if (i === 0) { (isOrg ? orgStarts : indStarts).push(d); }
					else { (isOrg ? orgContains : indContains).push(d); }
				});
				response(indStarts.concat(indContains, orgStarts, orgContains).slice(0, 12).map(function (d) {
					return { label: d.name, value: d.name, donor: d };
				}));
			},
			focus: function () { return false; },
			select: function (event, ui) {
				var d = ui.item && ui.item.donor;
				if (!d) { return false; }
				inp.value = d.name;
				if (typeEl && d.type) { typeEl.value = d.type; }
				markDirty();
				if (onPick) { onPick(d); }
				updatePreview();
				return false;
			}
		});
		var inst = $inp.autocomplete('instance');
		if (inst) {
			inst._renderItem = function (ul, item) {
				var d = item.donor;
				var sub = [d.type, d.email].filter(Boolean).join(' \u00b7 ');
				var $wrap = jQuery('<div>').append(jQuery('<span>').text(d.name));
				if (sub) {
					$wrap.append(jQuery('<span class="marla-lot-donor-ac-sub">').text(sub));
				}
				return jQuery('<li>').append($wrap).appendTo(ul);
			};
		}
		inp.addEventListener('input', function () { if (onPick) { onPick(null); } });
	}
	function addCoDonorRow(name, type, focusNew) {
		var row = document.createElement('div');
		row.className = 'labelInfo mld-co-row';
		row.innerHTML = ''
			+ '<div style="float:right;"><a href="#" class="caDeleteItemButton" title="Remove co-donor"><i class="caIcon fas fa-times-circle fa-1x"></i></a></div>'
			+ '<div class="formLabel">'
			+ '  <label>Co-donor</label><br>'
			+ '  <span class="marla-lot-donor-inline">'
			+ '    <input type="text" name="marla_codonor_name[]" size="46" autocomplete="off" placeholder="Search existing or enter co-donor">'
			+ '    <select name="marla_codonor_type[]" title="Co-donor is an Individual or Organization"><option value="individual">Individual</option><option value="organization">Organization</option></select>'
			+ '    <a href="#" class="caEditItemButton" style="display:none;" title="Open entity record"><i class="caIcon fas fa-chevron-circle-right hierarchyIcon fa-1x"></i></a>'
			+ '  </span>'
			+ '</div>';
		extraList.insertBefore(row, obRow);
		var inp = row.querySelector('input');
		var sel = row.querySelector('select');
		var editLnk = row.querySelector('.caEditItemButton');
		var delLnk = row.querySelector('.caDeleteItemButton');
		if (name) { inp.value = name; }
		if (type) { sel.value = type; }
		attachAutocomplete(inp, sel, function () { updateEditLink(inp, sel, editLnk); });
		inp.addEventListener('input', function () { markDirty(); updateEditLink(inp, sel, editLnk); updatePreview(); });
		sel.addEventListener('change', function () { markDirty(); updateEditLink(inp, sel, editLnk); });
		delLnk.addEventListener('click', function (e) {
			e.preventDefault();
			if (window.jQuery && jQuery(inp).autocomplete('instance')) { jQuery(inp).autocomplete('destroy'); }
			row.parentNode.removeChild(row);
			markDirty();
			updatePreview();
		});
		updateEditLink(inp, sel, editLnk);
		if (focusNew) { inp.focus(); }
		return row;
	}
	function showObRow(focusNew) {
		extraList.appendChild(obRow);
		obRow.style.display = 'block';
		addObBtn.style.display = 'none';
		if (focusNew) { ob.focus(); }
	}
	function hideObRow() {
		ob.value = '';
		obType.value = 'individual';
		obRow.style.display = 'none';
		addObBtn.style.display = 'inline';
		updateEditLink(ob, obType, obEdit);
		updatePreview();
	}

	addCoBtn.addEventListener('click', function (e) {
		e.preventDefault();
		addCoDonorRow('', 'individual', true);
		markDirty();
	});
	addObBtn.addEventListener('click', function (e) {
		e.preventDefault();
		showObRow(true);
		markDirty();
	});
	obDel.addEventListener('click', function (e) {
		e.preventDefault();
		hideObRow();
		markDirty();
	});

	attachAutocomplete(d1, d1Type, function (picked) {
		if (picked) {
			d1Email.value = picked.email || '';
			d1P1.value = picked.phone1 || '';
			d1P2.value = picked.phone2 || '';
		}
		updateD1Hint();
	});
	attachAutocomplete(ob, obType, function () { updateEditLink(ob, obType, obEdit); });
	d1Type.addEventListener('change', updateD1Hint);
	obType.addEventListener('change', function () { updateEditLink(ob, obType, obEdit); });

	if (itemList) {
		itemList.addEventListener('click', function (e) {
			var del = e.target && e.target.closest ? e.target.closest('.caDeleteItemButton') : null;
			if (!del) { return; }
			var row = del.closest('.caRelatedItem');
			var link = row ? row.querySelector('.caEditItemButton') : null;
			var removed = link ? link.textContent.trim().toLowerCase() : '';
			if (!removed) { return; }
			markDirty();
			if (d1.value.trim().toLowerCase() === removed) {
				d1.value = ''; d1Email.value = ''; d1P1.value = ''; d1P2.value = '';
				updateD1Hint();
			}
			extraList.querySelectorAll('.mld-co-row').forEach(function (coRow) {
				var coInp = coRow.querySelector('input');
				if (coInp && coInp.value.trim().toLowerCase() === removed) {
					if (window.jQuery && jQuery(coInp).autocomplete('instance')) { jQuery(coInp).autocomplete('destroy'); }
					coRow.parentNode.removeChild(coRow);
				}
			});
			if (ob.value.trim().toLowerCase() === removed) {
				hideObRow();
			}
			updatePreview();
		});
	}

	fetch(urls.lotDonors + (urls.lotDonors.indexOf('?') < 0 ? '?' : '&') + 'lot_id=' + encodeURIComponent(String(lotId)), {credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}})
		.then(function (r) { return r.json(); })
		.then(function (data) {
			if (!data || !data.ok) { return; }
			donorsCatalog = data.donors || [];
			if (data.state && lotId > 0) {
				var st = data.state;
				if (st.donor1) {
					d1.value = st.donor1.name || '';
					if (st.donor1.type) { d1Type.value = st.donor1.type; }
					d1Email.value = st.donor1.email || '';
					d1P1.value = st.donor1.phone1 || '';
					d1P2.value = st.donor1.phone2 || '';
				}
				if (Array.isArray(st.codonors) && st.codonors.length) {
					st.codonors.forEach(function (co) {
						addCoDonorRow(co.name || '', co.type || 'individual', false);
					});
				}
				if (st.on_behalf && st.on_behalf.name) {
					ob.value = st.on_behalf.name;
					obType.value = st.on_behalf.type || 'individual';
					showObRow(false);
				}
				dirtyEl.value = '0';
				updateD1Hint();
				updateEditLinks();
			} else {
				updateEditLinks();
			}
		}).catch(function () {});

	form.addEventListener('submit', function () {
		if (prefInput && !prefInput.value.trim() && d1.value.trim()) {
			var yVal = year && year.value ? year.value.trim() : '';
			var bVal = batchInput && batchInput.value ? batchInput.value.trim() : '';
			var stub = (yVal && bVal) ? (yVal + '.' + bVal) : '';
			prefInput.value = (stub ? ('Accession Lot ' + stub + ' (' + d1.value.trim() + ')') : (d1.value.trim() + ' Donation'));
		}
	});
});
JS;

	public function hookRenderMenuBar($menu_bar) {
		// Every editor: same text box widths in Firefox as in Chromium (see themes/default/css/editor_fields.css).
		if (($req = $this->getRequest()) && strpos((string)$req->getModulePath(), 'editor') === 0) {
			MetaTagManager::addLink('stylesheet', __CA_URL_ROOT__ . '/app/plugins/marlaIntake/themes/default/css/editor_fields.css?v=5', 'text/css');
		}
		if (($req = $this->getRequest()) && strpos((string)$req->getModulePath(), 'object_lots') !== false) {
			$lot_urls = json_encode([
				'check' => caNavUrl($req, 'marlaIntake', 'Intake', 'LotExists'),
				'nextBatch' => caNavUrl($req, 'marlaIntake', 'Intake', 'NextLotBatch'),
				'lotDonors' => caNavUrl($req, 'marlaIntake', 'Intake', 'LotDonors'),
				'entityEdit' => caNavUrl($req, 'editor/entities', 'EntityEditor', 'Edit', ['entity_id' => 0]),
			]);
			AssetLoadManager::addComplementaryScript(str_replace('__MARLA_LOT_URLS__', $lot_urls, self::LOT_SERIAL_JS));
		}
		if (($req = $this->getRequest()) && $req->user && $req->user->canDoAction('can_create_ca_objects') && isset($menu_bar['New']['navigation']['objects'])) {
			$cached_menu = (string)Session::getVar('ca_nav_menubar_cache');
			if ($cached_menu !== '' && (strpos($cached_menu, 'MARLA Intake') !== false || strpos($cached_menu, '>Occurrences<') === false)) {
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

	public function hookBeforeSaveItem($params) {
		$table_num = self::TABLES[$params['table_name']] ?? null;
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
				$part_names = ['B' => 'Part B: Container / Box', 'C' => 'Part C: Manual / Paper', 'D' => 'Part D: Peripheral / Controller', 'E' => 'Part E: Cable / Adapter', 'F' => 'Part F: Non-Printed Bonus / Map'];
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
