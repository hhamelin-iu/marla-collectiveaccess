/*
 * MARLA Intake Lookup & Canonical Work Draft Module:
 *  - Universal search (catalog Works/Items, IGDB, UPC barcode, Open Library ISBN)
 *  - Selecting existing Works or seeding Draft Canonical Catalog Records
 *  - Field lock/unlock + source credit attribution, platform chips, and cover/SteamGridDB picker
 */
(function ($) {
	var MI = window.MarlaIntake = window.MarlaIntake || {};
	var timer = null, seq = 0;

	function releasedForCopy() {
		var S = MI.state;
		if (S.W && S.W.mode === 'existing') {
			return (S.W.platformIds || []).filter(function (id) { return S.platformsById[id]; }).map(function (id) { return {key: 'id:' + id, label: S.platformsById[id]}; });
		}
		return S.W ? S.draft.plats : [];
	}

	MI.fillPlatforms = function (preferWorkDefault) {
		var D = MI.D, S = MI.state;
		var $s = $('#mi-platform'), keep = $s.val();
		$s.empty().append('<option value="">Choose...</option>');
		var released = releasedForCopy(), seen = {};
		if (released.length) {
			var $g = $('<optgroup label="Platforms for this catalog item">');
			released.forEach(function (p) { if (!seen[p.key]) { seen[p.key] = true; $g.append($('<option>').val(p.key).text(p.label)); } });
			$s.append($g);
		}
		var $o = $('<optgroup label="' + (released.length ? 'Other MARLA platforms' : 'MARLA platforms') + '">');
		(D.platforms || []).forEach(function (p) { if (!seen['id:' + p.item_id]) { $o.append($('<option>').val('id:' + p.item_id).text(p.label)); } });
		$s.append($o);
		if (!preferWorkDefault && keep && $s.find('option').filter(function () { return this.value === keep; }).length) { $s.val(keep); }
		else if (S.lastScannedPlatform) {
			var normTarget = MI.norm(S.lastScannedPlatform).toLowerCase();
			var found = null;
			$s.find('option').each(function () {
				if (!found && this.value && MI.norm($(this).text()).toLowerCase().indexOf(normTarget) >= 0) {
					found = this.value;
				}
			});
			if (found) { $s.val(found); }
			else if (released.length === 1) { $s.val(released[0].key); }
		}
		else if (released.length === 1) { $s.val(released[0].key); }
		else if (keep && $s.find('option').filter(function () { return this.value === keep; }).length) { $s.val(keep); }
	};

	function chips(list, cls) {
		return (list || []).map(function (x) { return '<span class="mi-chip ' + (cls || '') + '">' + MI.esc(x) + '</span>'; }).join('');
	}

	function card(img, title, meta, extra) {
		return $('<div class="mi-card" tabindex="0">').html(
			(img ? '<img src="' + MI.esc(img) + '" alt="">' : '<div class="mi-noimg"></div>') +
			'<div><div class="mi-t">' + MI.esc(title) + '</div><div class="mi-meta">' + meta + '</div>' + (extra || '') + '</div>');
	}

	function autofillCopyTitle(t) {
		var cur = $.trim($('#mi-title').val());
		if (!cur || $('#mi-title').data('autofilled')) { $('#mi-title').val(t).data('autofilled', true); }
	}

	MI.updateCopyEntityHints = function (pubs, devs) {
		var pubTxt = (pubs && pubs.length) ? 'Inherits: ' + pubs.join(', ') : 'Inherit from catalog record';
		var devTxt = (devs && devs.length) ? 'Inherits: ' + devs.join(', ') : 'Inherit from catalog record';
		$('#mi-copy-pub').attr('placeholder', pubTxt);
		$('#mi-copy-dev').attr('placeholder', devTxt);
		$('#mi-copy-pub-hint').text((pubs && pubs.length) ? '(inherits ' + pubs.join(', ') + ')' : '(optional)');
		$('#mi-copy-dev-hint').text((devs && devs.length) ? '(inherits ' + devs.join(', ') + ')' : '(optional)');
	};

	MI.setStepNumbers = function (draftShown) {
		var n3 = draftShown ? '3' : '2';
		var n4 = draftShown ? '4' : '3';
		var n5 = draftShown ? '5' : '4';
		$('#mi-n3').text(n3);
		$('#mi-n4').text(n4);
		$('#mi-n-comp').text(n5);
		$('#mi-nav-copy').text(n3 + '. Physical Copy');
		$('#mi-nav-lot').text(n4 + '. Accession & Shelf');
		$('#mi-nav-comp-link').text(n5 + '. Component Parts');
		$('#mi-nav-work-li').toggle(!!draftShown);
	};

	MI.resetPick = function () {
		var S = MI.state;
		S.W = null; S.prefill = null; S.draft = {plats: [], sugg: []};
		S.cover = {source: 'none', url: '', sgdb_game_id: null}; S.coverFile = null;
		S.selectedWorkTitle = '';
		MI.updateCopyEntityHints([], []);
		$('#mi-chosen, #mi-work').hide();
		MI.setStepNumbers(false);
		MI.fillPlatforms();
		if (!$('#mi-sealed').is(':checked')) { MI.clearComponents(); }
		$('#mi-results').show();
		MI.updateSidebar();
		$('#mi-q').focus();
	};

	function chooseExisting(w) {
		var S = MI.state;
		S.W = {mode: 'existing', work_id: w.occurrence_id, platformIds: w.platform_ids || [], publishers: w.publishers || [], developers: w.developers || []};
		S.selectedWorkTitle = w.title || '';
		if (w.common_class_ids && w.common_class_ids.length) {
			MI.setClassesByIds(w.common_class_ids);
		} else {
			MI.setAutoClasses(!!w.igdb_id);
		}
		if (w.matched_barcode || S.lastScannedBarcode) { $('#mi-upc').val(w.matched_barcode || S.lastScannedBarcode); }
		if (S.lastScannedIsbn) { $('#mi-isbn').val(S.lastScannedIsbn); }
		$('#mi-copy-pub, #mi-copy-dev').val('');
		MI.updateCopyEntityHints(w.publishers || [], w.developers || []);
		$('#mi-work').hide(); MI.setStepNumbers(false);
		MI.fillPlatforms(true);
		if ($('#mi-platform').val() && !$('#mi-sealed').is(':checked')) {
			MI.applyPlatformAutoScaffold($('#mi-platform option:selected').text());
		}
		$('#mi-results').hide();
		var metaBits = [];
		metaBits.push((w.copies || 0) + (w.copies === 1 ? ' copy in lab' : ' copies in lab'));
		if (w.copy_idnos && w.copy_idnos.length) { metaBits.push('Accessions: ' + MI.esc(w.copy_idnos.join(', ')) + (w.copies > w.copy_idnos.length ? ', ...' : '')); }
		if (w.release_date || w.year) { metaBits.push('Date Issued: ' + MI.esc(w.release_date || w.year)); }
		if (w.developers && w.developers.length) { metaBits.push('Creator: ' + MI.esc(w.developers.join(', '))); }
		if (w.publishers && w.publishers.length) { metaBits.push('Publisher: ' + MI.esc(w.publishers.join(', '))); }
		var akaLine = (w.alt_titles && w.alt_titles.length) ? '<div class="mi-meta">Alternative Title(s): ' + MI.esc(w.alt_titles.join(' / ')) + '</div>' : '';
		var descLine = w.description ? '<div class="mi-meta" style="color:#475569; margin-top:4px;">' + MI.esc(w.description) + '</div>' : '';
		$('#mi-chosen').show().html('<div class="mi-chosen">' + (w.cover ? '<img src="' + MI.esc(w.cover) + '" alt="">' : '') +
			'<div><div class="mi-t" style="font-size:16px;font-weight:600">' + MI.esc(w.title) + '</div>' +
			'<div class="mi-meta">' + metaBits.join(' &middot; ') + '</div>' +
			akaLine + descLine +
			'<div style="margin-top:4px">' + chips(w.common_class_labels, 'mi-cls') + chips(w.owned_platforms, 'mi-lab') + '</div>' +
			'<div style="margin-top:6px"><button type="button" class="mi-link" id="mi-change">Change record</button></div></div></div>');
		$('#mi-change').on('click', MI.resetPick);
		autofillCopyTitle(w.title);
		MI.updateSidebar();
		$('#mi-title').focus().select();
	}

	function checkCredit(k) {
		var S = MI.state;
		if (!S.prefill || !S.W || S.W.mode !== 'igdb') { return; }
		var $f = $('.mi-f[data-key="' + k + '"]');
		var cur = k === 'platforms' ? S.draft.plats.map(function (p) { return p.key; }).sort().join(',')
			: (k === 'cover' ? S.cover.source + ':' + S.cover.url
			: $.trim($f.find('input, textarea').not('.mi-credit').val()));
		var orig = k === 'platforms' ? S.prefill.platKeys.join(',')
			: (k === 'cover' ? S.prefill.cover + ':' + (S.covers[0] ? S.covers[0].url : '')
			: $.trim(S.prefill[k] || ''));
		if (cur !== orig) { $f.find('.mi-credit').show(); }
	}

	function openField($f) {
		$f.removeClass('mi-locked').find('input, textarea').not('.mi-credit').prop('readonly', false);
		var $t = $f.find('input, textarea').not('.mi-credit').first();
		if ($t.length) { $t.focus(); }
	}

	function renderPlats() {
		var S = MI.state;
		var $p = $('#mi-w-plats').empty();
		S.draft.plats.forEach(function (pl) {
			var $chip = $('<span class="mi-pc">').toggleClass('mi-new', !!pl.isNew).text(pl.label);
			var $x = $('<button type="button" title="Remove platform">&times;</button>').on('click', function () {
				S.draft.plats = S.draft.plats.filter(function (p) { return p.key !== pl.key; });
				renderPlats(); MI.fillPlatforms(); checkCredit('platforms');
			});
			$p.append($chip.append($x));
		});
	}

	function renderSugg() {
		var S = MI.state;
		var $s = $('#mi-w-sug').empty();
		if (S.draft.sugg.length) { $s.append('<span class="mi-meta">Missing platforms (click to add):</span> '); }
		S.draft.sugg.forEach(function (name) {
			$s.append($('<button type="button" class="mi-sug">').data('name', name).text('+ ' + name));
		});
	}

	function addPlat(name) {
		var D = MI.D, S = MI.state;
		name = MI.norm(name);
		if (!name) { return; }
		var match = (D.platforms || []).filter(function (p) { return p.label.toLowerCase() === name.toLowerCase(); })[0];
		var obj = match ? {key: 'id:' + match.item_id, label: match.label, isNew: false} : {key: 'new:' + name, label: name, isNew: true};
		if (!S.draft.plats.some(function (p) { return p.key === obj.key; })) { S.draft.plats.push(obj); }
		S.draft.sugg = S.draft.sugg.filter(function (s) { return s.toLowerCase() !== name.toLowerCase(); });
		renderPlats(); renderSugg(); MI.fillPlatforms();
		if ($('#mi-platform').val() && !$('#mi-sealed').is(':checked')) {
			MI.applyPlatformAutoScaffold($('#mi-platform option:selected').text());
		}
		checkCredit('platforms');
	}

	function renderCovers() {
		var S = MI.state;
		var $c = $('#mi-covers').empty();
		var list = S.covers.concat(S.sgdb);
		list.forEach(function (cv, i) {
			var $el = $('<div class="mi-cover">').append($('<img>').attr('src', cv.thumb), $('<div>').text(cv.label));
			if (i === 0 && S.cover.source === 'none') {
				S.cover = {source: cv.source, url: cv.url, sgdb_game_id: cv.sgdb_game_id || null};
				$el.addClass('mi-sel');
			} else if (S.cover.source === cv.source && S.cover.url === cv.url) {
				$el.addClass('mi-sel');
			}
			$el.on('click', function () {
				S.cover = {source: cv.source, url: cv.url, sgdb_game_id: cv.sgdb_game_id || null};
				$('#mi-cover-file').hide(); S.coverFile = null;
				$('.mi-cover').removeClass('mi-sel'); $el.addClass('mi-sel');
				checkCredit('cover');
			});
			$c.append($el);
		});
		var $up = $('<div class="mi-cover" style="border:1px dashed #cbd5e1; padding:12px 6px;">').text('Upload image');
		if (S.cover.source === 'upload') { $up.addClass('mi-sel'); }
		$up.on('click', function () {
			S.cover = {source: 'upload', url: '', sgdb_game_id: null};
			$('.mi-cover').removeClass('mi-sel'); $up.addClass('mi-sel');
			$('#mi-cover-file').show().click();
			checkCredit('cover');
		});
		$c.append($up);
		var $no = $('<div class="mi-cover" style="border:1px dashed #cbd5e1; padding:12px 6px;">').text('No cover');
		if (S.cover.source === 'none') { $no.addClass('mi-sel'); }
		$no.on('click', function () {
			S.cover = {source: 'none', url: '', sgdb_game_id: null};
			$('.mi-cover').removeClass('mi-sel'); $no.addClass('mi-sel'); $('#mi-cover-file').hide(); S.coverFile = null;
			checkCredit('cover');
		});
		$c.append($no);
	}

	function startDraft(mode, g, fallbackTitle) {
		var D = MI.D, S = MI.state;
		S.W = {mode: mode, igdb_id: mode === 'igdb' && g ? g.igdb_id : null};
		S.selectedWorkTitle = g ? g.title : $.trim(fallbackTitle || '');
		if (g && g.is_isbn) { MI.setBookClasses(); }
		else if (mode === 'igdb') { MI.setAutoClasses(true); }
		else if (!S.classesTouched) { MI.updateRoleLabelsFromClasses(); }

		var devList = g ? (g.is_isbn ? (g.authors || g.developers || []) : (g.developers || [])) : [];
		var pubList = g ? (g.publishers || []) : [];

		S.prefill = {
			title: g ? g.title : $.trim(fallbackTitle || ''),
			date: g ? (g.release_date || '') : '',
			dev: devList.join(', '),
			pub: pubList.join(', '),
			alts: g && g.alt_titles ? g.alt_titles.join('\n') : '',
			desc: g ? (g.summary || '') : '',
			platKeys: [],
			cover: g && g.cover_full ? (g.is_isbn ? 'openlibrary' : (mode === 'igdb' ? 'igdb' : 'none')) : 'none'
		};

		var plats = [], sugg = [], seen = {};
		if (g && g.platforms) {
			g.platforms.forEach(function (gp) {
				if (gp.marla_item_id) {
					var k = 'id:' + gp.marla_item_id, name = S.platformsById[gp.marla_item_id] || gp.name;
					if (!seen[k]) { seen[k] = true; plats.push({key: k, label: name, isNew: false}); }
				} else if (gp.name) {
					sugg.push(gp.name);
				}
			});
		}
		S.draft = {plats: plats, sugg: sugg};
		S.prefill.platKeys = plats.map(function (p) { return p.key; }).sort();

		$('#mi-w-title').val(S.prefill.title); $('#mi-w-date').val(S.prefill.date);
		$('#mi-w-dev').val(S.prefill.dev); $('#mi-w-pub').val(S.prefill.pub);
		$('#mi-w-alts').val(S.prefill.alts); $('#mi-w-desc').val(S.prefill.desc);

		$('.mi-f').each(function () {
			var k = $(this).data('key');
			var auto = (mode === 'igdb') || (!!g && !!S.prefill[k] && k !== 'platforms');
			if (k === 'platforms') { auto = mode === 'igdb'; }
			if (k === 'cover') { auto = (S.prefill.cover !== 'none'); }
			$(this).toggleClass('mi-auto mi-locked', auto);
			$(this).find('.mi-credit').hide().val('');
			$(this).find('input, textarea').not('.mi-credit').prop('readonly', auto);
		});

		renderPlats(); renderSugg(); MI.fillPlatforms();
		if ($('#mi-platform').val() && !$('#mi-sealed').is(':checked')) {
			MI.applyPlatformAutoScaffold($('#mi-platform option:selected').text());
		}

		S.covers = []; S.sgdb = []; S.coverFile = null; $('#mi-cover-file').val('');
		S.cover = {source: 'none', url: '', sgdb_game_id: null};
		if (g && g.cover_thumb && g.cover_full) {
			var covSrc = g.is_isbn ? 'openlibrary' : (mode === 'igdb' ? 'igdb' : 'none');
			if (covSrc !== 'none') {
				S.covers.push({source: covSrc, thumb: g.cover_thumb, url: g.cover_full, sgdb_game_id: null, label: g.is_isbn ? 'Open Library' : 'IGDB'});
			}
		}
		renderCovers();
		if (mode === 'igdb' && D.have_sgdb) {
			$('#mi-sgdb').show(); $('#mi-sgdb-load').show().prop('disabled', false).text('Load from SteamGridDB');
			$('#mi-sgdb span.mi-meta').text('None loaded.'); $('#mi-sgdb-match').hide().empty();
		} else { $('#mi-sgdb').hide(); }

		if (g && (g.matched_isbn || g.isbn)) { $('#mi-isbn').val(g.matched_isbn || g.isbn); }
		if (g && g.matched_barcode) { $('#mi-upc').val(g.matched_barcode); }

		var noteText = '(new entry)';
		if (mode === 'igdb') { noteText = '(from IGDB)'; }
		else if (g && g.is_isbn) { noteText = '(from Open Library)'; }
		else if (g && g.from_barcode) { noteText = '(from UPC lookup)'; }
		$('#mi-work-note').text(noteText);
		MI.updateCopyEntityHints([], []);
		$('#mi-chosen, #mi-results').hide();
		$('#mi-work').show();
		MI.setStepNumbers(true);
		autofillCopyTitle(S.prefill.title);
		MI.updateSidebar();
		if (!S.prefill.title) { $('#mi-w-title').focus(); }
		else { $('#mi-title').focus().select(); }
	}

	function chooseExternal(g) {
		var S = MI.state;
		if (g.in_catalog) { return chooseExisting(g.in_catalog); }
		if (g.title_in_catalog && !window.confirm('Catalog already has "' + g.title + '".\n\nCreate a separate record anyway?')) { return; }

		if (g.matched_barcode || S.lastScannedBarcode) { $('#mi-upc').val(g.matched_barcode || S.lastScannedBarcode); }
		if (g.matched_isbn || g.isbn || S.lastScannedIsbn) { $('#mi-isbn').val(g.matched_isbn || g.isbn || S.lastScannedIsbn); }
		if (g.is_isbn || g.from_barcode || !g.igdb_id) {
			startDraft('manual', g, g.title);
		} else {
			startDraft('igdb', g, g.title);
		}
	}

	function render(r, q) {
		var S = MI.state;
		var $r = $('#mi-results').empty().show();
		var localIds = {};
		$('#mi-status').text(r.igdb_available ? '' : 'IGDB not configured; showing catalog only.');
		if (r.local.length) {
			$r.append('<div class="mi-group">In catalog (link copy)</div>');
			r.local.forEach(function (w) {
				localIds[w.igdb_id] = true;
				var badge = '<span class="mi-chip mi-cnt">' + (w.copies || 0) + (w.copies === 1 ? ' copy' : ' copies') + ' in lab</span>';
				var bits = [];
				if (w.matched_copy_idno) { bits.push('Matched barcode on <b>' + MI.esc(w.matched_copy_idno) + '</b>'); }
				else if (w.copy_idnos && w.copy_idnos.length) { bits.push('Items: ' + MI.esc(w.copy_idnos.join(', ')) + (w.copies > w.copy_idnos.length ? ', ...' : '')); }
				if (w.year) { bits.push(MI.esc(w.year)); }
				if (w.developers && w.developers.length) { bits.push(MI.esc(w.developers.join(', '))); }
				if (w.publishers && w.publishers.length) { bits.push(MI.esc(w.publishers.join(', '))); }
				var meta = bits.join(' &middot; ') || 'Canonical catalog entry';
				var extra = '<div style="margin-top:2px">' + badge + chips(w.common_class_labels, 'mi-cls') + chips(w.owned_platforms, 'mi-lab') + '</div>';
				var $c = card(w.cover, w.title, meta, extra)
					.on('click', function () { chooseExisting(w); })
					.on('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); chooseExisting(w); } });
				$r.append($c);
			});
		}

		var unseen = r.igdb.filter(function (g) { return !g.igdb_id || !localIds[g.igdb_id]; });
		if (unseen.length) {
			var headerLabel = 'Matches on IGDB';
			if (r.detected_type === 'isbn') { headerLabel = 'Matches on Open Library (ISBN)'; }
			else if (r.detected_type === 'barcode') { headerLabel = 'Matches by UPC / EAN Barcode'; }
			$r.append('<div class="mi-group">' + headerLabel + ' (creates catalog entry + copy)</div>');

			unseen.forEach(function (g) {
				var plats = (g.platforms || []).map(function (p) {
					var cls = p.marla_item_id ? 'mi-chip mi-on' : 'mi-chip mi-warn';
					return '<span class="' + cls + '">' + MI.esc(p.name) + '</span>';
				}).join('');
				var badges = [];
				if (g.badge) { badges.push('<span class="mi-chip mi-lab">' + MI.esc(g.badge) + '</span>'); }
				if (g.is_isbn) { badges.push('<span class="mi-chip mi-on">Open Library Book</span>'); }
				if (g.from_barcode) { badges.push('<span class="mi-chip mi-warn">UPC Retail Product</span>'); }

				var people = g.is_isbn
					? (g.authors || g.developers || []).concat(g.publishers || [])
					: (g.developers || []).concat(g.publishers || []);
				var metaParts = [g.game_type_label, g.year, people.join(', ')].filter(Boolean);
				var metaHtml = metaParts.map(MI.esc).join(' &middot; ');
				if (g.barcode_product_title) { metaHtml += (metaHtml ? '<br>' : '') + 'Barcode label: <i>' + MI.esc(g.barcode_product_title) + '</i>'; }
				if (g.title_in_catalog) { metaHtml += (metaHtml ? ' &middot; ' : '') + '<b style="color:#b45309">Same title already in catalog above</b>'; }
				var extra = (badges.length || plats) ? '<div style="margin-top:2px">' + badges.join('') + plats + '</div>' : '';

				var $c = card(g.cover_thumb, g.title, metaHtml, extra)
					.on('click', function () { chooseExternal(g); })
					.on('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); chooseExternal(g); } });
				$r.append($c);
			});
		}

		$r.append('<div class="mi-group">New entry</div>');
		$r.append(card(null, '+ Create "' + q + '"',
			'Hardware, accessories, books, homebrew, or items not in results')
			.on('click', function () {
				var seed = null;
				if (S.lastScannedBarcode || S.lastScannedIsbn || S.lastScannedPlatform) {
					seed = {
						title: q,
						matched_barcode: S.lastScannedBarcode,
						matched_isbn: S.lastScannedIsbn,
						barcode_platform: S.lastScannedPlatform
					};
				}
				startDraft('manual', seed, q);
			}));
	}

	function search(q) {
		var S = MI.state, my = ++seq;
		$.getJSON(MI.D.urls.search, {q: q}).done(function (r) {
			if (my !== seq) { return; }
			S.lastScannedBarcode = r.scanned_barcode || (r.detected_type === 'barcode' ? r.detected_value : null);
			S.lastScannedIsbn = (r.detected_type === 'isbn' ? r.detected_value : null);
			S.lastScannedPlatform = r.scanned_platform || null;
			render(r, q);
		}).fail(function () { $('#mi-status').text('Search failed. Check the connection and try again.'); });
	}

	MI.initLookup = function () {
		MI.fillPlatforms();

		$('#mi-platform').on('change', function () {
			if (this.value && !$('#mi-sealed').is(':checked')) {
				MI.applyPlatformAutoScaffold($(this).find('option:selected').text());
			}
		});

		$('#mi-q').on('input', function () {
			clearTimeout(timer);
			var q = $.trim(this.value);
			if (q.length < 2) { $('#mi-results').hide().empty(); $('#mi-status').text(''); return; }

			var clean = q.replace(/[^0-9X]/gi, '');
			var digits = q.replace(/[^0-9]/g, '');
			var isOnlyNum = /^[0-9\s-]+$/.test(q);

			var isIsbn = /^isbn:\s*/i.test(q) ||
				(clean.length === 10 && /^[0-9]{9}[0-9X]$/i.test(clean) && /^([0-9\s-]+[0-9X]|[0-9]{9}[0-9X])$/i.test(q)) ||
				(digits.length === 13 && /^(978|979)/.test(digits) && isOnlyNum);

			var isBarcode = /^(?:upc|barcode):\s*/i.test(q) ||
				(!isIsbn && isOnlyNum && [8, 11, 12, 14].indexOf(digits.length) >= 0) ||
				(!isIsbn && isOnlyNum && digits.length === 13 && !/^(978|979)/.test(digits));

			if (isBarcode) {
				$('#mi-status').text('Searching catalog & UPC...');
			} else if (isIsbn) {
				$('#mi-status').text('Searching catalog & Open Library...');
			} else if (/^(?:igdb:|https?:\/\/.*igdb\.com)/i.test(q)) {
				$('#mi-status').text('Fetching IGDB record...');
			} else if (/^(?:wikidata:|wd:|Q[0-9]{4,})/i.test(q)) {
				$('#mi-status').text('Searching catalog...');
			} else {
				$('#mi-status').text('Searching...');
			}
			timer = setTimeout(function () { search(q); }, 380);
		}).on('keydown', function (e) {
			if (e.key === 'ArrowDown') {
				$('#mi-results .mi-card').first().focus();
				e.preventDefault();
			} else if (e.key === 'Enter') {
				e.preventDefault();
				clearTimeout(timer);
				var q = $.trim(this.value);
				if (q.length >= 2) { search(q); }
			}
		});

		$('#mi-results').on('keydown', '.mi-card', function (e) {
			var $cards = $('#mi-results .mi-card'), i = $cards.index(this);
			if (e.key === 'ArrowDown' && i < $cards.length - 1) { $cards.eq(i + 1).focus(); e.preventDefault(); }
			else if (e.key === 'ArrowUp') { (i ? $cards.eq(i - 1) : $('#mi-q')).focus(); e.preventDefault(); }
		});

		$('#mi-title').on('input', function () { $(this).removeData('autofilled'); });
		$('#mi-change2').on('click', MI.resetPick);

		$('#mi-work').on('click', '.mi-pencil', function (e) { e.preventDefault(); openField($(this).closest('.mi-f')); });
		$('#mi-work').on('click', '.mi-srclink', function (e) {
			e.preventDefault();
			var $f = $(this).closest('.mi-f');
			openField($f);
			$f.find('.mi-credit').toggle().filter(':visible').focus();
		});

		$('#mi-w-title, #mi-w-date, #mi-w-dev, #mi-w-pub, #mi-w-alts, #mi-w-desc').on('input change', function () {
			checkCredit($(this).closest('.mi-f').data('key'));
			if (this.id === 'mi-w-title') { autofillCopyTitle($.trim(this.value)); }
		});

		$('#mi-w-sug').on('click', '.mi-sug', function () { addPlat($(this).data('name')); });
		$('#mi-w-plat-btn').on('click', function () { addPlat($('#mi-w-plat-add').val()); $('#mi-w-plat-add').val('').focus(); });
		$('#mi-w-plat-add').on('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); addPlat(this.value); this.value = ''; } });

		$('#mi-cover-file').on('change', function () { MI.state.coverFile = this.files && this.files[0] ? this.files[0] : null; });
		$('#mi-sgdb-load').on('click', function () {
			var S = MI.state;
			if (!S.W || !S.W.igdb_id) { return; }
			var $b = $(this).prop('disabled', true).text('Loading...');
			$.getJSON(MI.D.urls.covers, {igdb_id: S.W.igdb_id, title: $('#mi-w-title').val()}).done(function (r) {
				S.sgdb = (r.steamgriddb || []).map(function (p) { return {source: 'steamgriddb', thumb: p.thumb, url: p.url, sgdb_game_id: r.sgdb_game_id, label: 'SteamGridDB'}; });
				renderCovers();
				if (S.sgdb.length) { $('#mi-sgdb span.mi-meta').text('Loaded ' + S.sgdb.length + ' poster(s) from SteamGridDB.'); $b.hide(); }
				else { $('#mi-sgdb span.mi-meta').text('No SteamGridDB posters found.'); $b.text('Retry').prop('disabled', false); }
			}).fail(function () { $b.text('Retry').prop('disabled', false); });
		});
	};
})(jQuery);
