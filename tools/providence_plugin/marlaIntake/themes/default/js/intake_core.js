/*
 * MARLA Intake Core: shared state, utilities, form initialization, Providence sidebar integration,
 * classification & details drawers, copy photo uploads, and Save handler.
 */
(function ($) {
	var MI = window.MarlaIntake = window.MarlaIntake || {};

	MI.D = window.MARLA_INTAKE_DATA || {};
	MI.state = {
		W: null,
		draft: {plats: [], sugg: []},
		prefill: null,
		cover: {source: 'none', url: '', sgdb_game_id: null},
		coverFile: null,
		covers: [],
		sgdb: [],
		copyPhotoFiles: [],
		newLotMode: false,
		platformsById: {},
		classesTouched: false,
		classIdsByIdno: {},
		classIdnoById: {},
		lastScannedBarcode: null,
		lastScannedIsbn: null,
		lastScannedPlatform: null,
		selectedWorkTitle: ''
	};

	MI.esc = function (s) { return $('<div>').text(s == null ? '' : s).html(); };
	MI.norm = function (s) { return $.trim((s || '').replace(/\s+/g, ' ')); };
	MI.padYear = function (y) { y = $.trim(y); return /^[0-9]{2}$/.test(y) ? '20' + y : y; };
	MI.store = function (k, v) { try { localStorage.setItem(k, v); } catch (e) {} };
	MI.recall = function (k) { try { return localStorage.getItem(k); } catch (e) { return null; } };

	MI.showFeedback = function (cls, html, focusBottom) {
		var box = '<div class="mi-msg ' + cls + '">' + html + '</div>';
		$('#mi-msg').html(box);
		$('#mi-msg-bottom').html(box);
		if (focusBottom && $('#mi-msg-bottom').length) {
			var el = $('#mi-msg-bottom')[0];
			if (el && el.scrollIntoView) { el.scrollIntoView({behavior: 'smooth', block: 'nearest'}); }
		}
	};

	MI.clearFeedback = function () { $('#mi-msg, #mi-msg-bottom').empty(); };

	MI.fill = function ($sel, rows, key, label, blank) {
		$sel.empty();
		if (blank != null) { $sel.append($('<option>').val('').text(blank)); }
		var getLabel = typeof label === 'function' ? label : function (r) { return r[label]; };
		(rows || []).forEach(function (r) { $sel.append($('<option>').val(r[key]).text(getLabel(r))); });
	};

	MI.lotLabel = function (r) {
		var name = r.name ? r.name.replace(/^Accession Lot [0-9.]+ ?/, '') : '';
		if (r.donors && name.toLowerCase().indexOf(r.donors.toLowerCase()) < 0) { name = (name ? name + ' \u00b7 ' : '') + r.donors; }
		return r.idno_stub + (name ? ' - ' + name : '');
	};

	MI.locLabel = function (l) {
		return l.idno + (l.name && l.name !== l.idno ? ' - ' + l.name : '');
	};

	MI.getCheckedClassIdnos = function () {
		var list = [];
		var S = MI.state;
		$('#mi-classes input:checked').each(function () {
			var code = S.classIdnoById[parseInt(this.value, 10)];
			if (code) { list.push(code); }
		});
		return list;
	};

	MI.updateRoleLabelsFromClasses = function () {
		var idnos = MI.getCheckedClassIdnos();
		var isLit = idnos.indexOf('Literature') >= 0 && idnos.indexOf('VG') < 0 && idnos.indexOf('Game') < 0;
		var isHw = idnos.indexOf('Hardware') >= 0 || idnos.indexOf('Accessory') >= 0 || idnos.indexOf('Platform') >= 0 || idnos.indexOf('Tool') >= 0;
		if (isLit) {
			$('#mi-w-dev-label').html('Creator(s) <span class="mi-hint">(author; comma-separated)</span>');
			$('#mi-w-pub-label').html('Publisher(s) <span class="mi-hint">(comma-separated)</span>');
			$('#mi-copy-dev-label').html('Override Creator <span class="mi-hint" id="mi-copy-dev-hint">(author; optional)</span>');
		} else if (isHw) {
			$('#mi-w-dev-label').html('Creator(s) <span class="mi-hint">(maker / designer; comma-separated)</span>');
			$('#mi-w-pub-label').html('Publisher(s) <span class="mi-hint">(brand / distributor; comma-separated)</span>');
			$('#mi-copy-dev-label').html('Override Creator <span class="mi-hint" id="mi-copy-dev-hint">(maker; optional)</span>');
		} else {
			$('#mi-w-dev-label').html('Creator(s) <span class="mi-hint">(developer / maker; comma-separated)</span>');
			$('#mi-w-pub-label').html('Publisher(s) <span class="mi-hint">(comma-separated)</span>');
			$('#mi-copy-dev-label').html('Override Creator <span class="mi-hint" id="mi-copy-dev-hint">(optional)</span>');
		}
	};

	MI.setClassesByIds = function (ids) {
		var S = MI.state;
		if (S.classesTouched) { return; }
		var wanted = ids.map(function (x) { return parseInt(x, 10); }).filter(Boolean);
		$('#mi-classes input').each(function () { this.checked = wanted.indexOf(parseInt(this.value, 10)) >= 0; });
		MI.updateRoleLabelsFromClasses();
	};

	MI.setClassesByIdnos = function (idnos) {
		var S = MI.state;
		MI.setClassesByIds(idnos.map(function (k) { return S.classIdsByIdno[k]; }).filter(Boolean));
	};

	MI.setAutoClasses = function (on) { MI.setClassesByIdnos(on ? ['Game', 'VG', 'Release'] : []); };
	MI.setBookClasses = function () { MI.setClassesByIdnos(['Literature', 'Release']); };

	MI.updateDetailsBadge = function () {
		var bits = [];
		if ($('#mi-region').val()) { bits.push('Region'); }
		if ($.trim($('#mi-serial').val())) { bits.push('S/N'); }
		if ($.trim($('#mi-mpn').val())) { bits.push('MPN'); }
		if ($('#mi-languages input:checked').length) { bits.push($('#mi-languages input:checked').length + ' Lang'); }
		if ($.trim($('#mi-copy-date').val())) { bits.push('Date'); }
		if ($.trim($('#mi-provenance').val()) || $.trim($('#mi-copy-desc').val())) { bits.push('Notes'); }
		$('#mi-details-badge').text(bits.length ? '(' + bits.join(', ') + ')' : '');
	};

	MI.renderCopyPhotos = function () {
		var $g = $('#mi-copy-photo-grid').empty();
		MI.state.copyPhotoFiles.forEach(function (file, i) {
			var $thumb = $('<div class="mi-photo-thumb">');
			var img = document.createElement('img');
			var reader = new FileReader();
			reader.onload = function (ev) { img.src = ev.target.result; };
			reader.readAsDataURL(file);
			var $rm = $('<button type="button" title="Remove photo">&times;</button>').on('click', function () {
				MI.state.copyPhotoFiles.splice(i, 1);
				MI.renderCopyPhotos();
			});
			$thumb.append(img, $rm, $('<div>').text(i === 0 ? 'Primary' : ('Photo ' + (i + 1))));
			$g.append($thumb);
		});
	};

	MI.addCopyPhotoFileList = function (fileList) {
		Array.prototype.slice.call(fileList || []).forEach(function (f) {
			if (/^image\/(jpeg|png|gif|webp)$/i.test(f.type)) { MI.state.copyPhotoFiles.push(f); }
		});
		MI.renderCopyPhotos();
	};

	MI.clearCopyPhotos = function () {
		MI.state.copyPhotoFiles = [];
		$('#mi-copy-photos').val('');
		MI.renderCopyPhotos();
	};

	MI.mountSidebar = function () {
		var $src = $('#mi-sidebar-source');
		if (!$src.length) { return; }
		var $leftNav = $('#leftNav');
		if ($leftNav.length) {
			var $widgets = $('#widgets');
			if (!$widgets.length) {
				$widgets = $('<div id="widgets"></div>').prependTo($leftNav);
			}
			$widgets.html($('#mi-widget-tpl').html());
			$('#leftNavSidebar').prepend($('#mi-nav-tpl').html());
			$('#leftNav').on('click', '#mi-step-nav a.mi-step-link', function (e) {
				e.preventDefault();
				var href = $(this).attr('href');
				var $target = $(href);
				if ($target.length && $target.is(':visible')) {
					$target[0].scrollIntoView({behavior: 'smooth', block: 'start'});
					$('#mi-step-nav a.mi-step-link').removeClass('mi-step-active');
					$(this).addClass('mi-step-active');
				}
			});
		}
		$src.remove();
	};

	MI.updateSidebar = function () {
		var S = MI.state;
		var workLabel = 'Not selected yet';
		var lookupBadge = 'Search';
		var lookupDone = false;
		if (S.W) {
			if (S.W.mode === 'existing') {
				workLabel = S.selectedWorkTitle || ('Work #' + S.W.work_id);
				lookupBadge = 'Linked';
				lookupDone = true;
			} else {
				workLabel = $.trim($('#mi-w-title').val()) || 'New catalog record';
				lookupBadge = 'Draft';
				lookupDone = true;
			}
		}
		$('#mi-sw-work').text(workLabel);
		$('#mi-nav-badge-lookup').text(lookupBadge).toggleClass('done', lookupDone);
		$('#mi-nav-work-li').toggle($('#mi-work').is(':visible'));

		var copyTitle = $.trim($('#mi-title').val());
		$('#mi-nav-badge-copy').text(copyTitle ? 'Ready' : '\u2014').toggleClass('done', !!copyTitle);

		var idno = $.trim($('#mi-idno').val());
		$('#mi-sw-idno').text(idno || '\u2014');
		$('#mi-nav-badge-lot').text(idno || '\u2014').toggleClass('done', !!idno);

		if (S.newLotMode) {
			var stub = $('#mi-newlot-no').text() || 'New batch';
			$('#mi-sw-lot').text(stub + ' (new)');
		} else {
			var lotVal = $('#mi-lot').val();
			var lotTxt = lotVal ? $.trim($('#mi-lot option:selected').text()) : 'None selected';
			$('#mi-sw-lot').text(lotTxt);
		}

		var locTxt = $('#mi-location').val() ? $.trim($('#mi-location option:selected').text()) : 'Not shelved';
		var condTxt = $('#mi-condition').val() ? $.trim($('#mi-condition option:selected').text()) : '';
		$('#mi-sw-shelf').text(condTxt ? (locTxt + ' \u00b7 ' + condTxt) : locTxt);

		var partCount = $('#mi-comp-tbody tr.mi-comp-row').length;
		$('#mi-nav-badge-comp').text(String(partCount)).toggleClass('done', partCount > 0);
	};

	MI.resetWholeForm = function () {
		var S = MI.state;
		S.W = null; S.draft = {plats: [], sugg: []}; S.prefill = null; S.coverFile = null;
		S.cover = {source: 'none', url: '', sgdb_game_id: null};
		S.lastScannedBarcode = null; S.lastScannedIsbn = null; S.lastScannedPlatform = null;
		S.selectedWorkTitle = '';
		MI.clearCopyPhotos();
		$('#mi-serial, #mi-upc, #mi-isbn').val('');
		$('#mi-q, #mi-title, #mi-edition, #mi-cnotes, #mi-copy-pub, #mi-copy-dev, #mi-mpn, #mi-provenance, #mi-copy-desc, #mi-copy-date').val('');
		$('#mi-region').val(''); $('#mi-languages input').prop('checked', false);
		$('#mi-sealed').prop('checked', false).trigger('change');
		$('#mi-title').removeData('autofilled');
		$('#mi-results, #mi-chosen, #mi-work').hide();
		MI.setStepNumbers(false);
		MI.clearComponents();
		S.classesTouched = false;
		$('#mi-classes input').prop('checked', false);
		MI.updateRoleLabelsFromClasses();
		MI.fillPlatforms();
		MI.updateDetailsBadge();
		MI.updateCopyEntityHints([], []);
		MI.updateSidebar();
		$('#mi-q').focus();
	};

	MI.runSave = function (keepCopyContext) {
		var D = MI.D, S = MI.state;
		var $btn = keepCopyContext ? $('#mi-save-dup') : $('#mi-save');
		var origText = $btn.text();

		if (MI.highlightDupComponents()) {
			MI.showFeedback('mi-err', 'Fix duplicate Component Part Letter + Part # before saving.', true);
			return;
		}

		MI.clearFeedback();
		$('#mi-save, #mi-save-dup, #mi-top-save').prop('disabled', true);
		$btn.text('Saving...');

		var fd = new FormData(), add = function (k, v) { fd.append(k, v == null ? '' : v); };
		add('csrfToken', D.csrf);

		if (S.W) {
			add('work_mode', S.W.mode);
			if (S.W.mode === 'existing') { add('work_id', S.W.work_id); }
			else {
				if (S.W.igdb_id) { add('igdb_id', S.W.igdb_id); }
				add('w_title', $('#mi-w-title').val()); add('w_date', $('#mi-w-date').val());
				add('w_dev', $('#mi-w-dev').val()); add('w_pub', $('#mi-w-pub').val());
				add('w_alts', $('#mi-w-alts').val()); add('w_desc', $('#mi-w-desc').val());
				S.draft.plats.forEach(function (p) { fd.append('w_platforms[]', p.key); });
				add('cover_source', S.cover.source); add('cover_url', S.cover.url);
				if (S.cover.sgdb_game_id) { add('sgdb_game_id', S.cover.sgdb_game_id); }
				if (S.cover.source === 'upload' && S.coverFile) { fd.append('cover_file', S.coverFile); }
				$('.mi-f[data-key]').each(function () {
					var v = $.trim($(this).find('.mi-credit').val());
					if (v) { add('c_' + $(this).data('key'), v); }
				});
			}
		}

		add('title', $('#mi-title').val()); add('platform', $('#mi-platform').val()); add('edition', $('#mi-edition').val());
		add('copy_pub', $('#mi-copy-pub').val()); add('copy_dev', $('#mi-copy-dev').val());
		add('upc', $('#mi-upc').val()); add('isbn', $('#mi-isbn').val());
		add('region_id', $('#mi-region').val());
		$('#mi-languages input:checked').each(function () { fd.append('language_ids[]', this.value); });
		add('serial_number', $('#mi-serial').val());
		add('mpn_code', $('#mi-mpn').val());
		add('provenance_notes', $('#mi-provenance').val());
		add('copy_description', $('#mi-copy-desc').val());
		add('copy_release_date', $('#mi-copy-date').val());
		if ($('#mi-sealed').is(':checked')) { add('is_sealed', '1'); }

		if (S.newLotMode) {
			MI.appendNewLotParams(add);
		} else { add('lot_id', $('#mi-lot').val()); }
		add('idno', $('#mi-idno').val()); add('location_id', $('#mi-location').val());
		add('condition_id', $('#mi-condition').val()); add('tag_status_id', $('#mi-tag-status').val()); add('tagged_id', $('#mi-tagged').val());
		add('condition_notes', $('#mi-cnotes').val());
		$('#mi-classes input:checked').each(function () { fd.append('classification_ids[]', this.value); });
		add('components_json', JSON.stringify(MI.serializeComponents()));
		S.copyPhotoFiles.forEach(function (file) { fd.append('copy_photos[]', file); });

		$.ajax({url: D.urls.save, type: 'POST', data: fd, processData: false, contentType: false, dataType: 'json'}).done(function (r) {
			if (r.csrf) { D.csrf = r.csrf; }
			if (!r.ok) {
				MI.showFeedback('mi-err', '<b>Could not save:</b><ul>' + (r.errors || []).map(function (e) { return '<li>' + MI.esc(e) + '</li>'; }).join('') + '</ul>', true);
				return;
			}
			var msg = 'Saved <a href="' + MI.esc(r.object.editor_url) + '" target="_blank"><b>' + MI.esc(r.object.idno) + '</b> ' + MI.esc(r.object.title) + '</a>';
			if (r.components && r.components.length) {
				msg += ' + ' + r.components.length + ' part(s) (' + r.components.map(function (c) { return MI.esc(c.code + c.seq); }).join(', ') + ')';
			}
			if (r.work) { msg += (r.work.created ? ' and created catalog entry ' : ' (linked to catalog entry ') + '<a href="' + MI.esc(r.work.editor_url) + '" target="_blank">' + MI.esc(r.work.title) + '</a>' + (r.work.created ? '' : ')'); }
			if (r.warnings && r.warnings.length) { msg += '<br>' + r.warnings.map(MI.esc).join('<br>'); }
			MI.showFeedback('mi-ok', msg, false);

			$('#mi-log-wrap').show();
			var partInfo = (r.components && r.components.length) ? ' [' + r.components.length + ' parts]' : '';
			$('#mi-log').prepend('<li>' + MI.esc(r.object.idno) + ' - ' + MI.esc(r.object.title) + partInfo + '</li>');

			if (r.new_platforms && r.new_platforms.length) {
				r.new_platforms.forEach(function (p) { D.platforms.push(p); S.platformsById[p.item_id] = p.label; });
				$('#mi-plat-list').html(D.platforms.map(function (p) { return '<option value="' + MI.esc(p.label) + '">'; }).join(''));
			}
			if (r.lot) {
				MI.applyCreatedLot(r);
			}

			MI.clearCopyPhotos();
			$('#mi-serial, #mi-upc, #mi-isbn').val('');
			MI.updateDetailsBadge();
			if (!keepCopyContext) {
				MI.resetWholeForm();
				$('#mi-idno').val(r.next_idno || ''); $('#mi-idno-msg').text('');
			} else {
				if (S.W && S.W.mode !== 'existing' && r.work) {
					S.W = {mode: 'existing', work_id: r.work.id, platformIds: []};
					S.selectedWorkTitle = r.work.title || $.trim($('#mi-title').val()) || 'Linked Catalog Record';
					$('#mi-work').hide(); MI.setStepNumbers(false);
					$('#mi-chosen').show().html('<div class="mi-chosen"><div>' +
						'<div class="mi-t" style="font-size:15px;font-weight:600">' + MI.esc(S.selectedWorkTitle) + '</div>' +
						'<div class="mi-meta">Linked to catalog #' + MI.esc(String(r.work.id)) + ' (ready for next copy).</div>' +
						'<div style="margin-top:6px"><button type="button" class="mi-link" id="mi-change">Change record</button></div></div></div>');
					$('#mi-change').on('click', MI.resetPick);
				}
				$('#mi-cnotes').val($('#mi-sealed').is(':checked') ? 'Factory Sealed' : '');
				$('#mi-idno').val(r.next_idno || ''); $('#mi-idno-msg').text('');
				$('#mi-title').focus().select();
			}
			MI.updateSidebar();
		}).fail(function () {
			MI.showFeedback('mi-err', 'No reply from the server. Search Find &gt; Objects for ' + MI.esc($('#mi-idno').val()) + ' before retrying.', true);
		}).always(function () {
			$('#mi-save, #mi-save-dup, #mi-top-save').prop('disabled', false);
			$btn.text(origText);
		});
	};

	MI.initCore = function () {
		var D = MI.D, S = MI.state;
		(D.platforms || []).forEach(function (p) { S.platformsById[p.item_id] = p.label; });

		MI.fill($('#mi-lot'), D.lots, 'lot_id', MI.lotLabel, 'Choose the lot / donation batch...');
		MI.fill($('#mi-nl-type'), D.lot_types, 'idno', 'label');
		MI.fill($('#mi-nl-status'), D.lot_statuses || [], 'idno', 'label');
		var defStatus = (D.lot_statuses || []).filter(function (s) { return String(s.is_default) === '1'; })[0];
		if (defStatus) { $('#mi-nl-status').val(defStatus.idno); }
		MI.fill($('#mi-nl-iuf'), D.yes_no || [], 'item_id', 'label', 'Not set');
		MI.fill($('#mi-nl-donor-type'), D.donor_types, 'idno', 'label');
		MI.fill($('#mi-nl-donor2-type'), D.donor_types, 'idno', 'label');
		MI.fill($('#mi-nl-onbehalf-type'), D.donor_types, 'idno', 'label');
		if ($('#mi-nl-onbehalf-type option[value="organization"]').length) { $('#mi-nl-onbehalf-type').val('organization'); }
		$('#mi-nl-year').val(D.lot_year); $('#mi-nl-batch').val(D.next_batch);
		MI.fill($('#mi-location'), D.locations, 'location_id', MI.locLabel, 'Not shelved yet');
		MI.fill($('#mi-condition'), D.conditions, 'item_id', 'label');
		MI.fill($('#mi-tag-status'), D.tag_statuses, 'item_id', 'label', 'None');
		MI.fill($('#mi-tagged'), D.yes_no, 'item_id', 'label');
		MI.fill($('#mi-region'), D.regions || [], 'item_id', 'label', '(unspecified)');
		(D.languages || []).forEach(function (lang) {
			$('#mi-languages').append($('<label>').append($('<input type="checkbox">').val(lang.item_id), ' ' + lang.label));
		});
		$('#mi-plat-list').html((D.platforms || []).map(function (p) { return '<option value="' + MI.esc(p.label) + '">'; }).join(''));
		$('#mi-entity-list').html((D.entities || []).map(function (e) { return '<option value="' + MI.esc(e.name) + '">'; }).join(''));

		var CLASS_GROUPS = [
			['Media', ['Game', 'VG', 'BG', 'TTRPG', 'Literature', 'Film', 'Music']],
			['Hardware', ['Hardware', 'Platform', 'Accessory', 'Parts', 'Dedicated Mini']],
			['Extras', ['Supplemental', 'Ephemera', 'Merchandise', 'Toy', 'Tool']],
			['Status', ['Release', 'Bootleg', 'Reproduction', 'Student Work']]
		];
		var groupedClass = {};
		CLASS_GROUPS.forEach(function (g) { g[1].forEach(function (idno) { groupedClass[idno] = true; }); });
		var classGroupsRendered = CLASS_GROUPS.map(function (g) {
			return [g[0], (D.classifications || []).filter(function (c) { return g[1].indexOf(c.idno) >= 0; })
				.sort(function (a, b) { return g[1].indexOf(a.idno) - g[1].indexOf(b.idno); })];
		});
		classGroupsRendered.push(['Other', (D.classifications || []).filter(function (c) { return !groupedClass[c.idno]; })]);
		classGroupsRendered.forEach(function (g) {
			if (!g[1].length) { return; }
			var $g = $('<div class="mi-cgroup">').append($('<h4>').text(g[0])).appendTo('#mi-classes');
			g[1].forEach(function (c) {
				$g.append($('<label>').append($('<input type="checkbox">').val(c.item_id), ' ', MI.esc(c.label)));
			});
		});

		var untestedCond = (D.conditions || []).filter(function (x) { return x.idno === 'untested'; })[0];
		if (untestedCond) { $('#mi-condition').val(untestedCond.item_id); }
		var no = (D.yes_no || []).filter(function (x) { return x.idno === '2_no'; })[0]; if (no) { $('#mi-tagged').val(no.item_id); }

		[['#mi-lot', 'mi-lot'], ['#mi-location', 'mi-location'], ['#mi-condition', 'mi-condition'], ['#mi-tag-status', 'mi-tag-status'], ['#mi-tagged', 'mi-tagged']].forEach(function (p) {
			var v = MI.recall(p[1]);
			if (v !== null && $(p[0] + ' option[value="' + v + '"]').length) { $(p[0]).val(v); }
			$(p[0]).on('change', function () { MI.store(p[1], this.value); MI.updateSidebar(); });
		});

		(D.classifications || []).forEach(function (c) {
			var id = parseInt(c.item_id, 10);
			S.classIdsByIdno[c.idno] = id;
			S.classIdnoById[id] = c.idno;
		});

		$('#mi-classes').on('change', 'input', function () {
			S.classesTouched = true;
			MI.updateRoleLabelsFromClasses();
		});

		$('#mi-details-body').on('input change', 'input, select, textarea', MI.updateDetailsBadge);
		$('#mi-details-toggle').on('click', function () {
			var $b = $('#mi-details-body');
			var open = !$b.is(':visible');
			$b.toggle(open);
			$(this).attr('aria-expanded', open ? 'true' : 'false');
			$(this).contents().first()[0].textContent = (open ? '- ' : '+ ') + 'Physical Details, Identifiers & Provenance ';
		});

		$('#mi-sealed').on('change', function () {
			var sealed = this.checked;
			$('#mi-sealed-note').toggle(sealed);
			if (sealed) {
				var mint = ((D.conditions || []).filter(function (c) { return c.idno === 'mint'; })[0] || {}).item_id;
				if (mint) { $('#mi-condition').val(mint); }
				var notes = $.trim($('#mi-cnotes').val());
				if (notes.toLowerCase().indexOf('factory sealed') < 0) {
					$('#mi-cnotes').val(notes ? 'Factory Sealed. ' + notes : 'Factory Sealed');
				}
				MI.clearComponents();
			} else {
				if ($.trim($('#mi-cnotes').val()) === 'Factory Sealed') { $('#mi-cnotes').val(''); }
			}
			$('#mi-comp-sec button, #mi-comp-sec input, #mi-comp-sec select').prop('disabled', sealed);
			MI.updateSidebar();
		});

		$('#mi-copy-dropzone').on('click', function () { $('#mi-copy-photos').click(); })
			.on('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); $('#mi-copy-photos').click(); } })
			.on('dragover dragenter', function (e) { e.preventDefault(); $(this).addClass('mi-drag'); })
			.on('dragleave drop', function (e) { e.preventDefault(); $(this).removeClass('mi-drag'); })
			.on('drop', function (e) {
				var dt = e.originalEvent.dataTransfer;
				if (dt && dt.files) { MI.addCopyPhotoFileList(dt.files); }
			});
		$('#mi-copy-photos').on('change', function () { MI.addCopyPhotoFileList(this.files); });

		$('#mi-save').on('click', function () { MI.runSave(false); });
		$('#mi-top-save').on('click', function () { MI.runSave(false); });
		$('#mi-save-dup').on('click', function () { MI.runSave(true); });
		$('#mi-top-reset').on('click', function () {
			MI.clearFeedback();
			MI.resetWholeForm();
		});
		$('#mi-title, #mi-idno, #mi-w-title').on('input change', MI.updateSidebar);
	};

	$(function () {
		MI.initCore();
		MI.initLot();
		MI.initComponents();
		MI.initLookup();
		MI.mountSidebar();
		MI.updateSidebar();
		$('#mi-q').focus();
	});
})(jQuery);
