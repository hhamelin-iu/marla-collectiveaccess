/*
 * MARLA Intake Component Parts Builder (A-F):
 *  - Manages tripartite sub-record rows (A: Media, B: Box, C: Manual, D: Peripheral, E: Cable, F: Bonus)
 *  - Duplicate Part Letter + Seq# guard, auto-scaffolds by platform, and JSON serialization for Save
 */
(function ($) {
	var MI = window.MarlaIntake = window.MarlaIntake || {};
	var scaffoldMode = 'none';
	var lastAutoPlatform = null;

	var PART_OPTION_LABELS = {
		A: 'A - Media (Disc/Cart)',
		B: 'B - Box / Case',
		C: 'C - Manual / Docs',
		D: 'D - Peripheral / Ctrl',
		E: 'E - Cable / Adapter',
		F: 'F - Non-Printed Bonus'
	};

	function recalcSequences($targetRow, letter) {
		var maxSeq = 0;
		$('#mi-comp-tbody tr.mi-comp-row').each(function () {
			if (this === $targetRow[0]) { return; }
			if ($(this).find('.mi-comp-code').val() === letter) {
				var s = parseInt($(this).find('.mi-comp-seq').val(), 10) || 0;
				if (s > maxSeq) { maxSeq = s; }
			}
		});
		$targetRow.find('.mi-comp-seq').val(maxSeq + 1);
	}

	function nextSeqFor(letter) {
		var maxSeq = 0;
		$('#mi-comp-tbody tr.mi-comp-row').each(function () {
			if ($(this).find('.mi-comp-code').val() === letter) {
				var s = parseInt($(this).find('.mi-comp-seq').val(), 10) || 0;
				if (s > maxSeq) { maxSeq = s; }
			}
		});
		return maxSeq + 1;
	}

	function updateCompEmptyHint() {
		var n = $('#mi-comp-tbody tr.mi-comp-row').length;
		if (n === 0) {
			$('#mi-comp-hint').text('Empty creates a single flat record.');
		} else {
			$('#mi-comp-hint').text(n + ' part(s) will be created.');
		}
		if (MI.updateSidebar) { MI.updateSidebar(); }
	}

	function makePartRow(code, seqNum, defaultName, role, condVal, locVal, notesVal, md5Val, crcVal) {
		var D = MI.D;
		var badgeCls = 'mi-badge-' + (code || 'A');
		var $tr = $('<tr class="mi-comp-row">');

		var $codeSel = $('<select class="mi-comp-code">');
		['A', 'B', 'C', 'D', 'E', 'F'].forEach(function (letter) {
			var opt = $('<option>').val(letter).text(PART_OPTION_LABELS[letter] || ('Part ' + letter));
			if (letter === code) { opt.prop('selected', true); }
			$codeSel.append(opt);
		});
		$codeSel.on('change', function () {
			var newLetter = this.value;
			$badge.attr('class', 'mi-badge-code ' + 'mi-badge-' + newLetter).text(newLetter);
			$roleWrap.toggle(newLetter === 'A');
			recalcSequences($tr, newLetter);
			MI.highlightDupComponents();
		});

		var $badge = $('<span class="mi-badge-code ' + badgeCls + '">').text(code || 'A');
		var $codeCell = $('<td>').append($('<div style="display:flex;align-items:center;gap:4px;">').append($badge, $codeSel));
		var $seqInp = $('<input type="number" min="1" max="99" class="mi-comp-seq">').val(seqNum || 1);
		$seqInp.on('input change', MI.highlightDupComponents);
		var $seqCell = $('<td style="text-align:center;">').append($seqInp);

		var $nameInp = $('<input type="text" class="mi-comp-name" placeholder="Part name...">').val(defaultName || '');
		var $roleInp = $('<input type="text" class="mi-comp-role" placeholder="Role (e.g. Disc 1)">').val(role || '');
		var $roleWrap = $('<div style="margin-top:4px;">').append($roleInp).toggle((code || 'A') === 'A');
		var $descCell = $('<td>').append($nameInp, $roleWrap);

		var $condSel = $('<select class="mi-comp-cond"><option value="">(Same as Parent)</option></select>');
		(D.conditions || []).forEach(function (c) {
			var o = $('<option>').val(c.item_id).text(c.label);
			if (condVal && parseInt(condVal, 10) === parseInt(c.item_id, 10)) { o.prop('selected', true); }
			$condSel.append(o);
		});
		var $condCell = $('<td>').append($condSel);

		var $locSel = $('<select class="mi-comp-loc"><option value="">(Same as Parent)</option></select>');
		(D.locations || []).forEach(function (l) {
			var o = $('<option>').val(l.location_id).text(MI.locLabel(l));
			if (locVal && parseInt(locVal, 10) === parseInt(l.location_id, 10)) { o.prop('selected', true); }
			$locSel.append(o);
		});
		var $locCell = $('<td>').append($locSel);

		var $detailRow = $('<tr class="mi-comp-detail-row" style="display:none"><td colspan="6">' +
			'<div class="mi-grid">' +
			'<div><label style="margin-top:0;font-size:11px;">Part Condition Notes</label><input type="text" class="mi-comp-notes" placeholder="e.g. Light scratches, torn cover..."></div>' +
			'<div><label style="margin-top:0;font-size:11px;">ROM MD5</label><input type="text" class="mi-comp-md5" placeholder="Optional 32-char hash"></div>' +
			'<div><label style="margin-top:0;font-size:11px;">ROM CRC32</label><input type="text" class="mi-comp-crc" placeholder="Optional 8-char hash"></div>' +
			'</div></td></tr>');
		if (notesVal) { $detailRow.find('.mi-comp-notes').val(notesVal); }
		if (md5Val) { $detailRow.find('.mi-comp-md5').val(md5Val); }
		if (crcVal) { $detailRow.find('.mi-comp-crc').val(crcVal); }

		var $detBtn = $('<button type="button" class="mi-btn2" style="padding:2px 6px;font-size:11px;border-color:#94a3b8;color:#334155;" title="Notes / ROM Hashes">...</button>').on('click', function () {
			$detailRow.toggle();
		});
		var $rmBtn = $('<button type="button" class="mi-btn2" style="padding:2px 7px; font-size:11px; color:#991b1b; border-color:#fca5a5;" title="Remove Part">&#10005;</button>').on('click', function () {
			$detailRow.remove();
			$tr.remove();
			MI.highlightDupComponents();
			updateCompEmptyHint();
		});
		var $actCell = $('<td>').append($('<div class="mi-comp-actions">').append($detBtn, $rmBtn));

		$tr.append($codeCell, $seqCell, $descCell, $condCell, $locCell, $actCell);
		$tr.data('detailRow', $detailRow);
		return [$tr, $detailRow];
	}

	MI.highlightDupComponents = function () {
		var counts = {};
		$('#mi-comp-tbody tr.mi-comp-row').each(function () {
			var k = $(this).find('.mi-comp-code').val() + '_' + (parseInt($(this).find('.mi-comp-seq').val(), 10) || 1);
			counts[k] = (counts[k] || 0) + 1;
		});
		var hasDup = false;
		$('#mi-comp-tbody tr.mi-comp-row').each(function () {
			var k = $(this).find('.mi-comp-code').val() + '_' + (parseInt($(this).find('.mi-comp-seq').val(), 10) || 1);
			var dup = counts[k] > 1;
			$(this).toggleClass('mi-comp-dup', dup);
			if (dup) { hasDup = true; }
		});
		if (hasDup) { $('#mi-comp-hint').html('<b style="color:#991b1b">Duplicate Part Letter + Part # detected! Fix before saving.</b>'); }
		else { updateCompEmptyHint(); }
		return hasDup;
	};

	MI.clearComponents = function () {
		$('#mi-comp-tbody').empty();
		scaffoldMode = 'none';
		lastAutoPlatform = null;
		updateCompEmptyHint();
	};

	MI.applyScaffold = function (parts, mode) {
		if ($('#mi-sealed').is(':checked')) { return; }
		$('#mi-comp-tbody').empty();
		parts.forEach(function (p) {
			var pair = makePartRow(p.code, p.seq || nextSeqFor(p.code), p.name, p.role || '');
			$('#mi-comp-tbody').append(pair[0], pair[1]);
		});
		scaffoldMode = mode || 'custom';
		MI.highlightDupComponents();
	};

	MI.applyPlatformAutoScaffold = function (platLabel) {
		if ($('#mi-sealed').is(':checked')) { return; }
		var n = $('#mi-comp-tbody tr.mi-comp-row').length;
		if (n > 0 && scaffoldMode === 'manual') { return; }
		if (n > 0 && lastAutoPlatform === platLabel) { return; }
		var idnos = MI.getCheckedClassIdnos();
		var isLitOnly = idnos.indexOf('Literature') >= 0 && idnos.indexOf('VG') < 0 && idnos.indexOf('Game') < 0;
		var isHwOnly = (idnos.indexOf('Hardware') >= 0 || idnos.indexOf('Accessory') >= 0 || idnos.indexOf('Tool') >= 0) && idnos.indexOf('Game') < 0;
		if (isLitOnly || isHwOnly) { return; }

		var pl = (platLabel || '').toLowerCase();
		var isCart = /(nes|snes|super nintendo|nintendo 64|n64|game boy|gba|gbc|ds|3ds|genesis|mega drive|atari|master system|vita|switch|game gear|turbografx|neo geo|famicom)/i.test(pl);
		var isDisc = /(playstation|ps1|ps2|ps3|ps4|ps5|xbox|gamecube|wii|dreamcast|saturn|sega cd|psp|pc|mac|dos|cd-i|3do)/i.test(pl);
		if (isCart && !isDisc) {
			MI.applyScaffold([
				{code: 'A', seq: 1, name: 'Game Cartridge', role: 'Game Cartridge'},
				{code: 'B', seq: 1, name: 'Retail Box'},
				{code: 'C', seq: 1, name: 'Instruction Manual'}
			], 'auto');
			lastAutoPlatform = platLabel;
		} else if (isDisc) {
			MI.applyScaffold([
				{code: 'A', seq: 1, name: 'Game Disc', role: 'Game Disc'},
				{code: 'B', seq: 1, name: 'Keep Case / Jewel Case'},
				{code: 'C', seq: 1, name: 'Instruction Manual'}
			], 'auto');
			lastAutoPlatform = platLabel;
		}
	};

	MI.serializeComponents = function () {
		if ($('#mi-sealed').is(':checked')) { return []; }
		var out = [];
		$('#mi-comp-tbody tr.mi-comp-row').each(function () {
			var $row = $(this);
			var $det = $row.data('detailRow');
			out.push({
				code: $row.find('.mi-comp-code').val(),
				seq: parseInt($row.find('.mi-comp-seq').val(), 10) || 1,
				name: $.trim($row.find('.mi-comp-name').val()),
				media_role: $.trim($row.find('.mi-comp-role').val()),
				condition_id: $row.find('.mi-comp-cond').val(),
				location_id: $row.find('.mi-comp-loc').val(),
				notes: $det ? $.trim($det.find('.mi-comp-notes').val()) : '',
				rom_md5: $det ? $.trim($det.find('.mi-comp-md5').val()) : '',
				rom_crc32: $det ? $.trim($det.find('.mi-comp-crc').val()) : ''
			});
		});
		return out;
	};

	MI.initComponents = function () {
		$('#mi-add-comp').on('click', function () {
			var code = $('#mi-comp-tbody tr.mi-comp-row').length === 0 ? 'A' : 'D';
			var pair = makePartRow(code, nextSeqFor(code), '');
			$('#mi-comp-tbody').append(pair[0], pair[1]);
			scaffoldMode = 'manual';
			MI.highlightDupComponents();
			pair[0].find('.mi-comp-name').focus();
		});

		$('#mi-scaffold-cib-disc').on('click', function () {
			MI.applyScaffold([{code: 'A', seq: 1, name: 'Game Disc', role: 'Game Disc'}, {code: 'B', seq: 1, name: 'Keep Case / Jewel Case'}, {code: 'C', seq: 1, name: 'Instruction Manual'}], 'manual');
		});
		$('#mi-scaffold-disc-box').on('click', function () {
			MI.applyScaffold([{code: 'A', seq: 1, name: 'Game Disc', role: 'Game Disc'}, {code: 'B', seq: 1, name: 'Keep Case / Jewel Case'}], 'manual');
		});
		$('#mi-scaffold-loose-disc').on('click', function () {
			MI.applyScaffold([{code: 'A', seq: 1, name: 'Loose Game Disc', role: 'Game Disc'}], 'manual');
		});
		$('#mi-scaffold-cart-box').on('click', function () {
			MI.applyScaffold([{code: 'A', seq: 1, name: 'Game Cartridge', role: 'Game Cartridge'}, {code: 'B', seq: 1, name: 'Retail Box'}], 'manual');
		});
		$('#mi-scaffold-loose-cart').on('click', function () {
			MI.applyScaffold([{code: 'A', seq: 1, name: 'Loose Game Cartridge', role: 'Game Cartridge'}], 'manual');
		});
		$('#mi-scaffold-peripheral').on('click', function () {
			MI.applyScaffold([{code: 'D', seq: 1, name: 'Controller / Peripheral'}, {code: 'B', seq: 1, name: 'Original Packaging / Box'}], 'manual');
		});
		$('#mi-clear-components').on('click', function () { MI.clearComponents(); });
	};
})(jQuery);
