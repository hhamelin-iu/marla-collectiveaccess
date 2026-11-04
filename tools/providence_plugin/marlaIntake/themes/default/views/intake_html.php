<?php
/**
 * MARLA Intake form. One screen per item: find the game (catalog + IGDB in one search),
 * describe this copy, shelve it, save. Lot, shelf, type and condition stay filled in
 * between saves so a donation box can be worked through quickly.
 */
$data = $this->getVar('data');
?>
<style>
	.mi { max-width: 980px; font-size: 13px; color: #1e293b; }
	.mi h1 { font-size: 20px; margin: 4px 0 2px; }
	.mi .mi-sub { color: #64748b; margin-bottom: 14px; }
	.mi section { background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 14px 16px; margin-bottom: 12px; }
	.mi section h2 { font-size: 14px; margin: 0 0 10px; color: #990000; }
	.mi label { display: block; font-weight: 600; margin: 8px 0 3px; }
	.mi .mi-hint { font-weight: 400; color: #64748b; }
	.mi input[type=text], .mi select, .mi textarea { width: 100%; box-sizing: border-box; padding: 6px 8px; border: 1px solid #cbd5e1; border-radius: 5px; font-size: 13px; }
	.mi .mi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 0 14px; }
	.mi #mi-q { font-size: 16px; padding: 9px 10px; }
	.mi .mi-results { border: 1px solid #e2e8f0; border-radius: 6px; margin-top: 6px; max-height: 460px; overflow-y: auto; }
	.mi .mi-group { padding: 6px 10px; background: #f7f9fa; font-weight: 600; color: #475569; border-bottom: 1px solid #e2e8f0; }
	.mi .mi-card { display: flex; gap: 10px; padding: 8px 10px; border-bottom: 1px solid #f1f5f9; cursor: pointer; align-items: flex-start; }
	.mi .mi-card:hover, .mi .mi-card:focus { background: #fef2f2; outline: none; }
	.mi .mi-card img, .mi .mi-noimg { width: 45px; height: 60px; object-fit: cover; border-radius: 3px; background: #e2e8f0; flex: none; }
	.mi .mi-card .mi-t { font-weight: 600; font-size: 14px; }
	.mi .mi-meta { color: #64748b; margin-top: 2px; }
	.mi .mi-chip { display: inline-block; padding: 1px 6px; border-radius: 9px; background: #f1f5f9; margin: 2px 3px 0 0; font-size: 11px; }
	.mi .mi-chip.mi-on { background: #dcfce7; color: #166534; }
	.mi .mi-chip.mi-warn { background: #fef3c7; color: #92400e; }
	.mi .mi-chip.mi-lab { background: #006298; color: #fff; }
	.mi .mi-chosen { display: flex; gap: 12px; align-items: flex-start; }
	.mi .mi-chosen img { width: 90px; border-radius: 4px; }
	.mi .mi-covers { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 8px; }
	.mi .mi-cover { width: 92px; cursor: pointer; border: 3px solid transparent; border-radius: 5px; text-align: center; font-size: 11px; color: #64748b; }
	.mi .mi-cover img { width: 100%; border-radius: 3px; display: block; }
	.mi .mi-cover.mi-sel { border-color: #990000; }
	.mi .mi-btn { background: #990000; color: #fff; border: 0; border-radius: 5px; padding: 9px 18px; font-size: 14px; font-weight: 600; cursor: pointer; }
	.mi .mi-btn[disabled] { opacity: .5; cursor: default; }
	.mi .mi-link { background: none; border: 0; color: #006298; cursor: pointer; padding: 0; text-decoration: underline; font-size: 13px; }
	.mi .mi-msg { padding: 10px 12px; border-radius: 6px; margin-bottom: 12px; }
	.mi .mi-err { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; }
	.mi .mi-ok { background: #f0fdf4; border: 1px solid #bbf7d0; color: #166534; }
	.mi .mi-checks label { display: inline-block; font-weight: 400; margin: 2px 12px 2px 0; }
	.mi .mi-log li { margin: 2px 0; }
</style>

<div class="mi">
	<h1>MARLA Intake</h1>
	<div class="mi-sub">Search for the game, check the details of this copy, and save. Lot, shelf and condition stay filled in for the next item.</div>
	<div id="mi-msg"></div>

	<section>
		<h2>1. Which game or work is this?</h2>
		<input type="text" id="mi-q" autocomplete="off" placeholder="Type the title, e.g. Final Fantasy VII">
		<div id="mi-status" class="mi-meta"></div>
		<div id="mi-results" class="mi-results" style="display:none"></div>
		<div id="mi-chosen" style="display:none; margin-top:10px"></div>
		<div id="mi-cover-box" style="display:none; margin-top:10px">
			<label>Cover art for the new Work <span class="mi-hint">(IGDB box art unless you choose a SteamGridDB poster)</span></label>
			<div id="mi-covers" class="mi-covers"></div>
			<div style="margin-top:6px">
				<button type="button" class="mi-link" id="mi-sgdb-load">Show SteamGridDB posters</button>
				<span id="mi-sgdb-match" style="display:none"> &middot; matched game: <select id="mi-sgdb-game" style="width:auto"></select></span>
			</div>
			<div id="mi-sgdb" class="mi-covers"></div>
		</div>
	</section>

	<section>
		<h2>2. This copy</h2>
		<div class="mi-grid">
			<div>
				<label for="mi-title">Title as printed on the item <span class="mi-hint">(keep regional titles)</span></label>
				<input type="text" id="mi-title">
			</div>
			<div>
				<label for="mi-platform">Platform of this copy</label>
				<select id="mi-platform"></select>
			</div>
			<div>
				<label for="mi-edition">Edition / variant <span class="mi-hint">(optional)</span></label>
				<input type="text" id="mi-edition" placeholder="e.g. Greatest Hits, Black Label">
			</div>
		</div>
		<label>Classification <span class="mi-hint">(picking a game from IGDB ticks Game, Video Game and Published Release; tick whatever else applies)</span></label>
		<div id="mi-classes" class="mi-checks"></div>
	</section>

	<section>
		<h2>3. Accession and shelf</h2>
		<div class="mi-grid">
			<div>
				<label for="mi-lot">Accession lot / donation batch</label>
				<select id="mi-lot"></select>
			</div>
			<div>
				<label for="mi-idno">Accession number <span class="mi-hint">(next free number)</span></label>
				<input type="text" id="mi-idno">
			</div>
			<div>
				<label for="mi-location">Shelf / storage location</label>
				<select id="mi-location"></select>
			</div>
			<div>
				<label for="mi-condition">Condition</label>
				<select id="mi-condition"></select>
			</div>
			<div>
				<label for="mi-tag-status">Physical label status</label>
				<select id="mi-tag-status"></select>
			</div>
			<div>
				<label for="mi-tagged">Current label affixed?</label>
				<select id="mi-tagged"></select>
			</div>
		</div>
		<label for="mi-cnotes">Condition notes <span class="mi-hint">(optional)</span></label>
		<textarea id="mi-cnotes" rows="2"></textarea>
	</section>

	<button type="button" class="mi-btn" id="mi-save">Save and start the next item</button>
	<span class="mi-meta" style="margin-left:10px">Add photos and component parts (box, manual, discs) from the editor link after saving.</span>

	<section id="mi-log-box" style="display:none; margin-top:14px">
		<h2>Saved this session</h2>
		<ul id="mi-log" class="mi-log"></ul>
	</section>
</div>

<script>
(function ($) {
	var D = <?= json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
	var csrf = D.csrf;
	var STICKY = ['mi-lot', 'mi-location', 'mi-condition', 'mi-tag-status', 'mi-tagged'];
	var work = null;	// {mode: existing|igdb|manual, ...}
	var cover = {source: 'igdb', url: '', sgdb_game_id: null};
	var platformsById = {};
	D.platforms.forEach(function (p) { platformsById[p.item_id] = p.label; });

	function esc(s) { return $('<div>').text(s == null ? '' : String(s)).html(); }
	function store(k, v) { try { localStorage.setItem('marlaIntake.' + k, v); } catch (e) {} }
	function load(k) { try { return localStorage.getItem('marlaIntake.' + k); } catch (e) { return null; } }

	function fill(id, items, value, label, blank) {
		var $s = $('#' + id).empty();
		if (blank) { $s.append($('<option value="">').text(blank)); }
		items.forEach(function (i) { $s.append($('<option>').val(i[value]).text(label(i))); });
	}
	fill('mi-lot', D.lots, 'lot_id', function (l) { return l.idno_stub + (l.name ? ' - ' + l.name.replace(/^Accession Lot [0-9.]+ ?/, '') : ''); }, 'Choose a lot...');
	fill('mi-location', D.locations, 'location_id', function (l) { return l.idno + (l.name && l.name !== l.idno ? ' - ' + l.name : ''); }, 'Not shelved yet');
	fill('mi-condition', D.conditions, 'item_id', function (c) { return c.label; });
	fill('mi-tag-status', D.tag_statuses, 'item_id', function (c) { return c.label; }, 'No label / not recorded');
	fill('mi-tagged', D.yes_no, 'item_id', function (c) { return c.label; });
	D.classifications.forEach(function (c) {
		$('#mi-classes').append($('<label>').append($('<input type="checkbox">').val(c.item_id), ' ', esc(c.label)));
	});
	$('#mi-condition').val((D.conditions.filter(function (c) { return c.idno === 'untested'; })[0] || {}).item_id);
	$('#mi-tagged').val((D.yes_no.filter(function (c) { return c.idno === '2_no'; })[0] || {}).item_id);
	STICKY.forEach(function (id) { var v = load(id); if (v !== null && $('#' + id + ' option[value="' + v + '"]').length) { $('#' + id).val(v); } });

	// Classification is what the student fills in; the item's record type follows from it
	// on the server. Picking an IGDB game ticks the usual three, unless the student has
	// already changed the boxes themselves.
	var AUTO_CLASSES = ['Game', 'VG', 'Release'];
	var autoIds = D.classifications.filter(function (c) { return AUTO_CLASSES.indexOf(c.idno) >= 0; }).map(function (c) { return parseInt(c.item_id, 10); });
	var classesTouched = false;
	function setAutoClasses(on) {
		if (classesTouched) { return; }
		$('#mi-classes input').each(function () { this.checked = on && autoIds.indexOf(parseInt(this.value, 10)) >= 0; });
	}
	$('#mi-classes').on('change', 'input', function () { classesTouched = true; });	// only people fire change events

	// Platform of this copy: the Work's release platforms first, then everything else.
	function fillPlatforms(releasedIds, unmapped) {
		var $s = $('#mi-platform').empty().append('<option value="">Choose...</option>');
		// SNES and Super Famicom (etc.) are one MARLA platform: list each once.
		var released = (releasedIds || []).map(Number).filter(function (id, i, all) { return platformsById[id] && all.indexOf(id) === i; });
		if (released.length) {
			var $g = $('<optgroup label="Released on (this game)">');
			released.forEach(function (id) { $g.append($('<option>').val(id).text(platformsById[id])); });
			$s.append($g);
		}
		var $o = $('<optgroup label="' + (released.length ? 'Other MARLA platforms' : 'MARLA platforms') + '">');
		D.platforms.forEach(function (p) { if (released.indexOf(parseInt(p.item_id, 10)) < 0) { $o.append($('<option>').val(p.item_id).text(p.label)); } });
		$s.append($o);
		if (released.length === 1) { $s.val(released[0]); }
		$('#mi-platform-note').remove();
		if (unmapped && unmapped.length) {
			$s.after($('<div id="mi-platform-note" class="mi-meta">').text('Also released on ' + unmapped.join(', ') + ' (not in the MARLA platform list yet; ask a curator to add it).'));
		}
	}
	fillPlatforms([]);

	function nextIdno() {
		var lot = $('#mi-lot').val();
		if (!lot) { $('#mi-idno').val(''); return; }
		$.getJSON(D.urls.next_idno, {lot_id: lot}, function (r) { $('#mi-idno').val(r.idno || ''); });
	}
	nextIdno();
	$('#mi-lot').on('change', nextIdno);
	STICKY.forEach(function (id) { $('#' + id).on('change', function () { store(id, $(this).val()); }); });

	// ---- Search: catalog Works and IGDB together -------------------------------------
	var timer = null, seq = 0;
	$('#mi-q').on('input', function () {
		clearTimeout(timer);
		var q = $.trim(this.value);
		if (q.length < 2) { $('#mi-results').hide().empty(); $('#mi-status').text(''); return; }
		$('#mi-status').text('Searching the catalog and IGDB...');
		timer = setTimeout(function () { search(q); }, 400);
	}).on('keydown', function (e) {
		if (e.key === 'ArrowDown') { $('#mi-results .mi-card').first().focus(); e.preventDefault(); }
	});

	function search(q) {
		var my = ++seq;
		$.getJSON(D.urls.search, {q: q}).done(function (r) {
			if (my !== seq) { return; }
			render(r, q);
		}).fail(function () { $('#mi-status').text('Search failed. Check the connection and try again.'); });
	}

	function chips(list, cls) { return list.map(function (x) { return '<span class="mi-chip ' + (cls || '') + '">' + esc(x) + '</span>'; }).join(''); }

	function card(img, title, meta, extra) {
		return $('<div class="mi-card" tabindex="0">').html(
			(img ? '<img src="' + esc(img) + '" alt="">' : '<div class="mi-noimg"></div>') +
			'<div><div class="mi-t">' + esc(title) + '</div><div class="mi-meta">' + meta + '</div>' + (extra || '') + '</div>');
	}

	function render(r, q) {
		var $r = $('#mi-results').empty().show();
		var localIds = {};
		$('#mi-status').text(r.igdb_available ? '' : 'IGDB is not configured; showing catalog Works only.');
		if (r.local.length) {
			$r.append('<div class="mi-group">Already in the MARLA catalog</div>');
			r.local.forEach(function (w) {
				localIds[w.occurrence_id] = true;
				var meta = esc(w.year || '') + (w.copies ? ' &middot; ' + w.copies + (w.copies === 1 ? ' copy' : ' copies') + ' in lab' : ' &middot; no copies yet');
				var aka = w.alt_titles && w.alt_titles.length ? '<div class="mi-meta">also: ' + esc(w.alt_titles.join(' / ')) + '</div>' : '';
				$r.append(card(w.cover, w.title, meta, aka + chips(w.owned_platforms, 'mi-lab')).on('click keydown', act(function () { chooseExisting(w); })));
			});
		}
		var fresh = r.igdb.filter(function (g) { return !(g.in_catalog && localIds[g.in_catalog.occurrence_id]); });
		if (fresh.length) {
			$r.append('<div class="mi-group">From IGDB (creates a new Work unless marked In MARLA)</div>');
			var plat = parseInt($('#mi-platform').val(), 10);
			fresh.forEach(function (g) {
				var meta = esc(g.year || 'year unknown') + (g.developers.length ? ' &middot; ' + esc(g.developers[0]) : '');
				var badge = (g.game_type_label ? '<span class="mi-chip mi-warn">' + esc(g.game_type_label) + '</span>' : '') +
					(g.in_catalog ? '<span class="mi-chip mi-lab">In MARLA as ' + esc(g.in_catalog.title) + '</span>' : '') +
					(g.title_in_catalog ? '<span class="mi-chip mi-warn">A Work with this title is already in the catalog: use it unless this is a different game</span>' : '');
				var plats = g.platforms.map(function (p) {
					return '<span class="mi-chip' + (p.marla_item_id && p.marla_item_id === plat ? ' mi-on' : '') + '">' + esc(p.name) + '</span>';
				}).join('');
				$r.append(card(g.cover_thumb, g.title, meta, '<div>' + badge + plats + '</div>').on('click keydown', act(function () { chooseIgdb(g); })));
			});
		}
		if (!r.local.length && !fresh.length) { $r.append('<div class="mi-group">No matches for "' + esc(q) + '"</div>'); }
		$r.append(card(null, 'Not on IGDB: enter the Work by hand', 'Use the title "' + esc(q) + '" for a new Work (merch, guides, prototypes, board games...)')
			.on('click keydown', act(function () { chooseManual(q); })));
	}

	function act(fn) { return function (e) { if (e.type === 'click' || e.key === 'Enter') { e.preventDefault(); fn(); } }; }

	function showChosen(img, title, lines) {
		$('#mi-results').hide();
		$('#mi-chosen').show().html('<div class="mi-chosen">' + (img ? '<img src="' + esc(img) + '" alt="">' : '') +
			'<div><div class="mi-t" style="font-size:16px;font-weight:600">' + esc(title) + '</div>' + lines +
			'<div style="margin-top:6px"><button type="button" class="mi-link" id="mi-change">Choose a different game</button></div></div></div>');
		$('#mi-change').on('click', function () { work = null; $('#mi-chosen, #mi-cover-box').hide(); $('#mi-results').show(); $('#mi-q').focus(); });
		// Fill the copy title from the pick, unless the student typed their own.
		var $t = $('#mi-title');
		if (!$.trim($t.val()) || $t.val() === $t.data('autofilled')) { $t.val(title).data('autofilled', title); }
		$('#mi-title').focus().select();
	}

	function chooseExisting(w) {
		work = {mode: 'existing', work_id: w.occurrence_id};
		setAutoClasses(!!w.igdb_id);	// a Work with an IGDB ID is a video game
		$('#mi-cover-box').hide();
		fillPlatforms(w.platform_ids);
		showChosen(w.cover, w.title, '<div class="mi-meta">Existing Work' + (w.copies ? ', ' + w.copies + ' in lab: ' : '') + '</div>' + chips(w.owned_platforms, 'mi-lab'));
	}

	function chooseIgdb(g) {
		if (g.in_catalog) { return chooseExisting(g.in_catalog); }	// already catalogued under another title
		if (g.title_in_catalog && !window.confirm('The catalog already has a Work titled "' + g.title + '" (listed at the top).\n\n' +
				'Choose OK only if this copy is a different game that shares the title (e.g. a 2003 game vs the 1993 one). ' +
				'Otherwise press Cancel and pick the catalog Work.')) { return; }
		work = {mode: 'igdb', igdb_id: g.igdb_id, title: g.title};
		setAutoClasses(true);
		cover = {source: g.cover_full ? 'igdb' : 'none', url: '', sgdb_game_id: null};
		fillPlatforms(g.platforms.map(function (p) { return p.marla_item_id; }).filter(Boolean),
			g.platforms.filter(function (p) { return !p.marla_item_id; }).map(function (p) { return p.name; }));
		var lines = '<div class="mi-meta">New Work from IGDB: ' + esc(g.year) + (g.developers.length ? ' &middot; ' + esc(g.developers.join(', ')) : '') +
			(g.game_type_label ? ' &middot; <b>' + esc(g.game_type_label) + '</b>' : '') + ' &middot; <a href="' + esc(g.url) + '" target="_blank" rel="noopener">IGDB page</a></div>' +
			(g.summary ? '<div class="mi-meta" style="max-width:640px">' + esc(g.summary.length > 260 ? g.summary.slice(0, 260) + '...' : g.summary) + '</div>' : '');
		showChosen(g.cover_thumb, g.title, lines);
		showCovers(g);
	}

	function chooseManual(q) {
		work = {mode: 'manual', title: q};
		setAutoClasses(false);
		$('#mi-cover-box').hide();
		fillPlatforms([]);
		showChosen(null, q, '<div class="mi-meta">New Work entered by hand. Edit the title here if needed:</div><input type="text" id="mi-work-title" style="max-width:420px">');
		$('#mi-work-title').val(q).on('input', function () { work.title = this.value; });
	}

	// ---- Covers: IGDB by default, SteamGridDB on request -----------------------------
	function selectCover($el, c) {
		$('.mi-cover').removeClass('mi-sel');
		$el.addClass('mi-sel');
		cover = c;
	}

	function coverTile(img, caption, c) {
		var $t = $('<div class="mi-cover" tabindex="0">').html((img ? '<img src="' + esc(img) + '" alt="">' : '<div class="mi-noimg" style="width:100%;height:120px"></div>') + esc(caption));
		return $t.on('click keydown', act(function () { selectCover($t, c); }));
	}

	function showCovers(g) {
		$('#mi-cover-box').show();
		$('#mi-sgdb').empty(); $('#mi-sgdb-match').hide();
		$('#mi-sgdb-load').toggle(!!D.have_sgdb).data('title', g.title);
		var $c = $('#mi-covers').empty();
		if (g.cover_thumb) { $c.append(coverTile(g.cover_thumb, 'IGDB box art', {source: 'igdb', url: '', sgdb_game_id: null}).addClass('mi-sel')); }
		$c.append(coverTile(null, 'No cover for now', {source: 'none', url: '', sgdb_game_id: null}));
		if (!g.cover_thumb) { $c.find('.mi-cover').last().addClass('mi-sel'); }
	}

	function loadSgdb(gameId) {
		$('#mi-sgdb').html('<span class="mi-meta">Loading SteamGridDB posters...</span>');
		$.getJSON(D.urls.covers, {title: $('#mi-sgdb-load').data('title'), sgdb_game_id: gameId || ''}).done(function (r) {
			var $g = $('#mi-sgdb-game').empty();
			r.sgdb_games.forEach(function (sg) { $g.append($('<option>').val(sg.id).text(sg.name + (sg.year ? ' (' + sg.year + ')' : ''))); });
			$g.val(r.sgdb_game_id);
			$('#mi-sgdb-match').toggle(r.sgdb_games.length > 0);
			var $s = $('#mi-sgdb').empty();
			if (!r.sgdb.length) { $s.html('<span class="mi-meta">No SteamGridDB posters for this game.</span>'); return; }
			r.sgdb.forEach(function (p) {
				$s.append(coverTile(p.thumb, 'SteamGridDB' + (p.author ? ' / ' + p.author : ''), {source: 'steamgriddb', url: p.url, sgdb_game_id: r.sgdb_game_id}));
			});
		}).fail(function () { $('#mi-sgdb').html('<span class="mi-meta">SteamGridDB did not respond.</span>'); });
	}
	$('#mi-sgdb-load').on('click', function () { loadSgdb(null); });
	$('#mi-sgdb-game').on('change', function () { loadSgdb(this.value); });

	// ---- Save -----------------------------------------------------------------------
	function message(cls, html) { $('#mi-msg').html('<div class="mi-msg ' + cls + '">' + html + '</div>'); $('html, body').scrollTop(0); }

	$('#mi-save').on('click', function () {
		var $b = $(this).prop('disabled', true).text('Saving...');
		var payload = {
			csrfToken: csrf,
			work_mode: work ? work.mode : '',
			work_id: work && work.work_id || '',
			igdb_id: work && work.igdb_id || '',
			work_title: work && work.mode === 'manual' ? work.title : '',
			cover_source: cover.source, cover_url: cover.url, sgdb_game_id: cover.sgdb_game_id || '',
			title: $('#mi-title').val(), platform_id: $('#mi-platform').val(), edition: $('#mi-edition').val(),
			lot_id: $('#mi-lot').val(), idno: $('#mi-idno').val(), location_id: $('#mi-location').val(),
			condition_id: $('#mi-condition').val(), tag_status_id: $('#mi-tag-status').val(), tagged_id: $('#mi-tagged').val(),
			condition_notes: $('#mi-cnotes').val(),
			classification_ids: $('#mi-classes input:checked').map(function () { return this.value; }).get()
		};
		$.post(D.urls.save, payload, null, 'json').done(function (r) {
			if (r.csrf) { csrf = r.csrf; }
			if (!r.ok) { message('mi-err', r.errors.map(esc).join('<br>')); return; }
			var o = r.object, w = r.work;
			var links = '<a href="' + esc(o.editor_url) + '" target="_blank">open it to add photos and parts</a>' +
				(w ? ' &middot; <a href="' + esc(w.editor_url) + '" target="_blank">Work: ' + esc(w.title) + (w.created ? ' (new)' : '') + '</a>' : '');
			message('mi-ok', '<b>Saved ' + esc(o.idno) + '</b> ' + esc(o.title) + ' &middot; ' + links +
				(r.warnings.length ? '<br>' + r.warnings.map(esc).join('<br>') : ''));
			$('#mi-log-box').show();
			$('#mi-log').prepend('<li><b>' + esc(o.idno) + '</b> ' + esc(o.title) + ' &middot; ' + links + '</li>');
			// Next item: keep the sticky fields, clear the rest.
			work = null; cover = {source: 'igdb', url: '', sgdb_game_id: null};
			$('#mi-q, #mi-title, #mi-edition, #mi-cnotes').val('');
			$('#mi-title').removeData('autofilled');
			$('#mi-results, #mi-chosen, #mi-cover-box').hide();
			fillPlatforms([]);
			classesTouched = false; setAutoClasses(false);
			$('#mi-idno').val(r.next_idno || '');
			$('#mi-q').focus();
		}).fail(function () {
			message('mi-err', 'No reply from the server. Before saving again, search Find &gt; Objects for ' + esc($('#mi-idno').val()) + ' so the item is not entered twice.');
		}).always(function () { $b.prop('disabled', false).text('Save and start the next item'); });
	});

	$('#mi-q').focus();
})(jQuery);
</script>
