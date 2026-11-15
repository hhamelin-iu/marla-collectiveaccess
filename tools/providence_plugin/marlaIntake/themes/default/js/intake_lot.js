/*
 * MARLA Intake Lot & Accession Number Module:
 *  - Auto-suggested and duplicate-checked YEAR.LOT.ITEM accession IDs
 *  - Inline "+ new lot" drawer with Donor / Co-donor / On-behalf autocomplete
 *  - Standalone "Save batch only" workflow
 */
(function ($) {
	var MI = window.MarlaIntake = window.MarlaIntake || {};
	var idnoManual = false, idnoCheck = null;
	var lotCheck = null, batchEdited = false, lotSeq = 0;

	MI.nextIdno = function () {
		var D = MI.D, S = MI.state;
		if (S.newLotMode) {
			var y = MI.padYear($('#mi-nl-year').val()), b = $.trim($('#mi-nl-batch').val());
			var stub = /^[0-9]+$/.test(y) && /^[0-9]+$/.test(b) ? y + '.' + b : '';
			$('#mi-newlot-no').text(stub);
			if (!idnoManual) { $('#mi-idno').val(stub ? stub + '.1' : ''); }
			$('#mi-idno-msg').text('');
			MI.updateSidebar();
			return;
		}
		var lot = $('#mi-lot').val();
		if (!lot) { $('#mi-idno').val(''); MI.updateSidebar(); return; }
		$.getJSON(D.urls.next_idno, {lot_id: lot}, function (r) {
			if (r.idno) { $('#mi-idno').val(r.idno); idnoManual = false; $('#mi-idno-msg').text(''); MI.updateSidebar(); }
		});
	};

	function setDonorHint(text, color) { $('#mi-nl-donor-msg').text(text || '').css('color', color || ''); }

	function findDonorExact(name) {
		var low = $.trim(name).toLowerCase();
		return low ? (MI.D.donors || []).filter(function (d) { return d.name.toLowerCase() === low; })[0] : null;
	}

	function donorHint() {
		var name = $.trim($('#mi-nl-donor').val());
		if (!name) { setDonorHint(''); return; }
		var exact = findDonorExact(name);
		if (exact) {
			if (exact.email && !$.trim($('#mi-nl-email').val())) { $('#mi-nl-email').val(exact.email); }
			if (exact.phone1 && !$.trim($('#mi-nl-phone1').val())) { $('#mi-nl-phone1').val(exact.phone1); }
			if (exact.phone2 && !$.trim($('#mi-nl-phone2').val())) { $('#mi-nl-phone2').val(exact.phone2); }
			setDonorHint('Existing donor (' + (exact.type || 'catalog') + (exact.email ? ' \u00b7 contact loaded' : '') + ')');
		} else {
			setDonorHint('New ' + $('#mi-nl-donor-type option:selected').text().toLowerCase() + ' record, created when you save');
		}
	}

	function bindEntitySuggest($input, $sug, $typeSelect, onPick) {
		var matches = [], active = -1;
		function pick(d) {
			$input.val(d.name);
			var tv = d.type || d.type_id;
			if ($typeSelect && tv && $typeSelect.find('option[value="' + tv + '"]').length) { $typeSelect.val(tv); }
			$sug.hide();
			if (onPick) { onPick(d); }
		}
		function show() {
			var raw = $.trim($input.val()), lastPart = raw.indexOf(',') >= 0 ? $.trim(raw.split(',').pop()) : raw;
			var q = lastPart.toLowerCase();
			$sug.empty(); active = -1;
			if (q.length < 2) { $sug.hide(); return; }
			var indStarts = [], indContains = [], orgStarts = [], orgContains = [];
			(MI.D.donors || []).forEach(function (d) {
				var idx = d.name.toLowerCase().indexOf(q);
				if (idx < 0) { return; }
				var isOrg = (d.type === 'organization');
				if (idx === 0) { (isOrg ? orgStarts : indStarts).push(d); }
				else { (isOrg ? orgContains : indContains).push(d); }
			});
			matches = indStarts.concat(indContains, orgStarts, orgContains).slice(0, 12);
			if (!matches.length) { $sug.hide(); return; }
			matches.forEach(function (d, i) {
				var meta = [d.type, d.email].filter(Boolean).join(' \u00b7 ');
				$sug.append($('<div>').data('i', i).append($('<span>').text(d.name), $('<small>').text(meta)));
			});
			$sug.show();
		}
		$input.on('input', function () { show(); if (onPick) { onPick(null); } })
			.on('keydown', function (e) {
				var $items = $sug.find('div');
				if (!$items.length || !$sug.is(':visible')) { return; }
				if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
					e.preventDefault();
					active = (active + (e.key === 'ArrowDown' ? 1 : -1) + $items.length) % $items.length;
					$items.removeClass('mi-act').eq(active).addClass('mi-act');
				} else if (e.key === 'Enter' && active >= 0) {
					e.preventDefault();
					pick(matches[active]);
				} else if (e.key === 'Escape') {
					$sug.hide();
				}
			})
			.on('blur', function () { setTimeout(function () { $sug.hide(); }, 150); if (onPick) { onPick(null); } })
			.on('focus', show);
		$sug.on('mousedown', 'div', function (e) {
			e.preventDefault();
			var d = matches[$(this).data('i')];
			if ($input.attr('id') === 'mi-nl-donor2' && $input.val().indexOf(',') >= 0) {
				var parts = $input.val().split(',');
				parts[parts.length - 1] = ' ' + d.name;
				$input.val(parts.join(',').replace(/^[\s,]+/, ''));
				$sug.hide();
				if (onPick) { onPick(d); }
			} else {
				pick(d);
			}
		});
	}

	function lotSay(t, color) { $('#mi-nl-idno-msg').text(t).css('color', color || ''); }

	function checkLot() {
		clearTimeout(lotCheck);
		var y = MI.padYear($('#mi-nl-year').val()), b = $.trim($('#mi-nl-batch').val());
		if (!batchEdited && !(b === '')) { lotSay(''); }
		if (!/^[0-9]+$/.test(y)) { lotSay(y ? 'The year is numbers only' : '', '#b91c1c'); return; }
		if (b !== '' && !/^[0-9]+$/.test(b)) { lotSay('The batch is numbers only', '#b91c1c'); return; }
		if (!batchEdited) { lotSay(''); return; }
		lotCheck = setTimeout(function () {
			var mine = ++lotSeq, idno = y + '.' + b;
			$.getJSON(MI.D.urls.lot_exists, {idno_stub: idno}, function (r) {
				if (mine === lotSeq) { lotSay(idno + (r.taken ? ' is already used' : ' is free'), r.taken ? '#b91c1c' : '#15803d'); }
			});
		}, 250);
	}

	function suggestBatch() {
		var y = MI.padYear($('#mi-nl-year').val());
		if (!/^[0-9]{4}$/.test(y)) { return; }
		$.getJSON(MI.D.urls.next_batch, {year: y}, function (r) {
			if (r.batch && !batchEdited) { $('#mi-nl-batch').val(r.batch); }
			checkLot();
			MI.nextIdno();
		});
	}

	MI.setNewLot = function (on) {
		MI.state.newLotMode = on;
		$('#mi-lot').toggle(!on); $('#mi-newlot-flag').toggle(on); $('#mi-newlot').toggle(on);
		$('#mi-newlot-link').text(on ? 'use an existing lot' : '+ new lot');
		if (on) { suggestBatch(); $('#mi-nl-name').focus(); }
		MI.nextIdno();
	};

	MI.appendNewLotParams = function (add) {
		add('new_lot', '1');
		add('lot_year', $('#mi-nl-year').val());
		add('lot_batch', batchEdited ? $('#mi-nl-batch').val() : '');
		add('lot_name', $('#mi-nl-name').val());
		add('lot_type', $('#mi-nl-type').val());
		add('lot_status', $('#mi-nl-status').val());
		add('deed_signed_date', $('#mi-nl-deed-date').val());
		add('iu_foundation_sent_id', $('#mi-nl-iuf').val());
		add('donor_name', $('#mi-nl-donor').val());
		add('donor_type', $('#mi-nl-donor-type').val());
		add('donor_email', $('#mi-nl-email').val());
		add('donor_phone1', $('#mi-nl-phone1').val());
		add('donor_phone2', $('#mi-nl-phone2').val());
		add('donor2_name', $('#mi-nl-donor2').val());
		add('donor2_type', $('#mi-nl-donor2-type').val());
		add('on_behalf_name', $('#mi-nl-onbehalf').val());
		add('on_behalf_type', $('#mi-nl-onbehalf-type').val());
	};

	MI.applyCreatedLot = function (r) {
		var D = MI.D;
		if (r.donors && Array.isArray(r.donors)) { D.donors = r.donors; }
		else if (r.lot && r.lot.donor && (D.donors || []).every(function (d) { return d.entity_id !== r.lot.donor.entity_id; })) {
			D.donors.push(r.lot.donor);
			D.donors.sort(function (a, b) { return a.name.localeCompare(b.name); });
		}
		D.lots.unshift(r.lot);
		$('#mi-lot').prepend($('<option>').val(r.lot.lot_id).text(MI.lotLabel(r.lot))).val(r.lot.lot_id);
		MI.store('mi-lot', r.lot.lot_id);
		$('#mi-nl-name, #mi-nl-donor, #mi-nl-email, #mi-nl-phone1, #mi-nl-phone2, #mi-nl-donor2, #mi-nl-onbehalf, #mi-nl-deed-date').val('');
		$('#mi-nl-iuf').val('');
		$('#mi-nl-donor-msg').text('');
		batchEdited = false;
		$('#mi-nl-year').val(D.lot_year);
		$('#mi-nl-batch').val(r.next_batch || '');
		lotSay('');
		MI.setNewLot(false);
	};

	MI.initLot = function () {
		$('#mi-lot').on('change', MI.nextIdno);
		MI.nextIdno();

		$('#mi-idno').on('input', function () {
			idnoManual = true; clearTimeout(idnoCheck);
			var v = $.trim(this.value);
			if (!/^[0-9]{4}\.[0-9]+\.[0-9]+$/.test(v)) { $('#mi-idno-msg').text(v ? 'Expected YEAR.LOT.ITEM, e.g. 2024.12.3' : ''); return; }
			idnoCheck = setTimeout(function () {
				$.getJSON(MI.D.urls.idno_exists, {idno: v}, function (r) {
					$('#mi-idno-msg').text(r.taken ? v + ' is already used.' : v + ' is free.').css('color', r.taken ? '#b91c1c' : '#15803d');
				});
			}, 250);
		});

		bindEntitySuggest($('#mi-nl-donor'), $('#mi-donor-sug'), $('#mi-nl-donor-type'), function (picked) {
			if (picked) {
				if (picked.email) { $('#mi-nl-email').val(picked.email); }
				if (picked.phone1) { $('#mi-nl-phone1').val(picked.phone1); }
				if (picked.phone2) { $('#mi-nl-phone2').val(picked.phone2); }
			}
			donorHint();
		});
		bindEntitySuggest($('#mi-nl-donor2'), $('#mi-donor2-sug'), $('#mi-nl-donor2-type'));
		bindEntitySuggest($('#mi-nl-onbehalf'), $('#mi-onbehalf-sug'), $('#mi-nl-onbehalf-type'));
		$('#mi-nl-donor-type').on('change', donorHint);

		$('#mi-nl-saveonly').on('click', function () {
			var $btn = $(this).prop('disabled', true);
			var fd = new FormData();
			var add = function (k, v) { fd.append(k, v == null ? '' : v); };
			add('csrfToken', MI.D.csrf);
			MI.appendNewLotParams(add);
			$.ajax({url: MI.D.urls.new_lot, type: 'POST', data: fd, processData: false, contentType: false, dataType: 'json'}).done(function (r) {
				if (r.csrf) { MI.D.csrf = r.csrf; }
				if (!r.ok) {
					MI.showFeedback('mi-err', '<b>Could not save batch:</b><ul>' + (r.errors || []).map(function (e) { return '<li>' + MI.esc(e) + '</li>'; }).join('') + '</ul>', true);
					return;
				}
				MI.applyCreatedLot(r);
				var link = r.lot.editor_url ? '<a href="' + MI.esc(r.lot.editor_url) + '" target="_blank"><b>' + MI.esc(r.lot.idno_stub) + '</b> ' + MI.esc(r.lot.name) + '</a>' : ('<b>' + MI.esc(r.lot.idno_stub) + '</b> ' + MI.esc(r.lot.name));
				MI.showFeedback('mi-ok', 'Saved donation batch ' + link + (r.lot.donors ? ' (' + MI.esc(r.lot.donors) + ')' : '') + '. You can stop here or continue below to catalog items into it.', true);
			}).fail(function () {
				MI.showFeedback('mi-err', 'Request failed while saving donation batch.', true);
			}).always(function () {
				$btn.prop('disabled', false);
			});
		});

		$('#mi-newlot-link').on('click', function () { MI.setNewLot(!MI.state.newLotMode); });
		$('#mi-nl-year').on('input', function () { suggestBatch(); checkLot(); MI.nextIdno(); })
			.on('change blur', function () { this.value = MI.padYear(this.value); suggestBatch(); checkLot(); MI.nextIdno(); });
		$('#mi-nl-batch').on('input', function () { batchEdited = true; checkLot(); MI.nextIdno(); })
			.on('change', function () { if (!$.trim(this.value)) { batchEdited = false; suggestBatch(); } });
	};
})(jQuery);
