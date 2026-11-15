/*
 * Lot Editor enhancements for Providence ObjectLotEditor:
 *  - Editable idno_stub_lot input (auto-incremented unless user overrides + live duplicate check)
 *  - Streamlined Donor 1 / Co-donor / On-behalf-of autocomplete & inline entity management
 * Expects window.MARLA_LOT_URLS = { check, nextBatch, lotDonors, entityEdit } injected by marlaIntakePlugin.
 */
document.addEventListener('DOMContentLoaded', function () {
	var urls = window.MARLA_LOT_URLS;
	if (!urls) { return; }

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
	var d1P1 = document.getElementById('mld_d1_phone1') || document.getElementById('mld_d1_p1');
	var d1P2 = document.getElementById('mld_d1_phone2') || document.getElementById('mld_d1_p2');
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
