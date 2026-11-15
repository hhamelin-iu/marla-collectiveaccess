<?php
/**
 * MARLA Intake form. Single top search matches existing canonical catalog records
 * plus IGDB, UPC, and Open Library ISBNs so copies and variants stay grouped.
 */
$data = $this->getVar('data');
?>
<style>
	/* CollectiveAccess forces box-sizing: content-box !important on every element; everything below assumes border-box. */
	.mi, .mi *, .mi *::before, .mi *::after { box-sizing: border-box !important; }
	.mi { max-width: 1020px; font-size: 13px; color: #1e293b; }
	.mi h1 { font-size: 20px; margin: 4px 0 2px; }
	.mi .mi-sub { color: #64748b; margin-bottom: 12px; }
	.mi section { background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 14px 16px; margin-bottom: 12px; }
	.mi section h2 { font-size: 14px; margin: 0 0 10px; color: #990000; }
	.mi label { display: block; font-weight: 600; margin: 8px 0 3px; }
	.mi .mi-hint { font-weight: 400; color: #64748b; }
	.mi label.mi-split, .mi .mi-f > label { display: flex; justify-content: space-between; align-items: baseline; gap: 8px; }
	.mi label, .mi .mi-link { line-height: 18px; }
	.mi input[type=text], .mi input[type=date], .mi select { height: 32px; }
	.mi textarea { height: auto; }
	.mi input[type=text], .mi input[type=date], .mi select, .mi textarea { width: 100%; box-sizing: border-box; padding: 6px 8px; border: 1px solid #cbd5e1; border-radius: 5px; font-size: 13px; }
	.mi textarea { font-family: inherit; }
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
	.mi .mi-chip.mi-cnt { background: #dbeafe; color: #1e40af; font-weight: 600; }
	.mi .mi-chip.mi-cls { background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1; }
	.mi .mi-chosen { display: flex; gap: 14px; align-items: flex-start; background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 6px; padding: 10px 12px; }
	.mi .mi-chosen img { width: 84px; border-radius: 4px; flex: none; }
	.mi .mi-covers { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 8px; }
	.mi .mi-cover { width: 92px; cursor: pointer; border: 3px solid transparent; border-radius: 5px; text-align: center; font-size: 11px; color: #64748b; }
	.mi .mi-cover img { width: 100%; border-radius: 3px; display: block; }
	.mi .mi-cover.mi-sel { border-color: #990000; }
	.mi .mi-btn { background: #990000; color: #fff; border: 0; border-radius: 5px; padding: 9px 18px; font-size: 14px; font-weight: 600; cursor: pointer; }
	.mi .mi-btn[disabled] { opacity: .5; cursor: default; }
	.mi .mi-btn-sec { background: #1e293b; color: #fff; border: 0; border-radius: 5px; padding: 9px 14px; font-size: 13px; font-weight: 600; cursor: pointer; }
	.mi .mi-btn-sec[disabled] { opacity: .5; cursor: default; }
	.mi .mi-btn2 { background: #fff; color: #990000; border: 1px solid #990000; border-radius: 5px; padding: 5px 12px; font-size: 12px; font-weight: 600; cursor: pointer; }
	.mi .mi-link { background: none; border: 0; color: #006298; cursor: pointer; padding: 0; text-decoration: underline; font-size: 12px; font-weight: 400; }
	.mi .mi-msg { padding: 10px 12px; border-radius: 6px; margin-bottom: 12px; }
	.mi .mi-err { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; }
	.mi .mi-ok { background: #f0fdf4; border: 1px solid #bbf7d0; color: #166534; }
	.mi .mi-locked input[readonly], .mi .mi-locked textarea[readonly] { background: #f8fafc; border-color: #e2e8f0; color: #334155; cursor: default; }
	.mi .mi-f.mi-locked .mi-srclink, .mi .mi-f.mi-locked .mi-credit, .mi .mi-f.mi-locked .mi-addplat, .mi .mi-f.mi-locked #mi-w-sug, .mi .mi-f.mi-locked #mi-sgdb-load,
	.mi .mi-f.mi-locked #mi-sgdb-match, .mi .mi-f.mi-locked #mi-sgdb, .mi .mi-f.mi-locked #mi-w-plats button, .mi .mi-f.mi-locked .mi-cover:not(.mi-sel) { display: none !important; }
	.mi .mi-f.mi-locked .mi-cover { pointer-events: none; }
	.mi .mi-ctl { position: relative; }
	.mi .mi-ctl input[type=text] { padding-right: 30px; }
	.mi .mi-pencil { display: none; position: absolute; right: 9px; top: 50%; transform: translateY(-50%); z-index: 2; text-decoration: none !important; font-size: 15px; line-height: 1; color: #64748b; cursor: pointer; }
	.mi .mi-ctl-ta .mi-pencil { top: 8px; transform: none; right: 22px; }
	.mi .mi-ctl-ta textarea { padding-right: 38px; }
	.mi .mi-ctl-box { display: flex; align-items: flex-start; gap: 8px; }
	.mi .mi-ctl-box .mi-pencil { position: static; transform: none; margin-top: 2px; }
	.mi .mi-pencil:hover { color: #990000; }
	.mi .mi-auto .mi-pencil { display: block; }
	.mi .mi-checks { display: flex; flex-wrap: wrap; gap: 4px 32px; }
	.mi .mi-cgroup h4 { margin: 0 0 3px; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: #64748b; }
	.mi .mi-cgroup label { display: block; font-weight: 400; margin: 2px 0; }
	.mi .mi-log li { margin: 2px 0; }
	.mi .mi-draft-head { display: flex; justify-content: space-between; align-items: baseline; gap: 10px; }
	.mi .mi-f .mi-credit { margin-top: 4px; background: #fffbeb; border-color: #fcd34d; font-size: 12px; }
	.mi .mi-chips { display: flex; flex-wrap: wrap; gap: 4px; align-items: center; margin-top: 2px; }
	.mi .mi-pc { display: inline-flex; align-items: center; gap: 4px; padding: 2px 4px 2px 9px; border-radius: 12px; background: #e0f2fe; color: #075985; font-size: 12px; }
	.mi .mi-f.mi-locked .mi-pc { padding: 2px 9px; justify-content: center; }
	.mi .mi-pc.mi-new { background: #fef3c7; color: #92400e; }
	.mi .mi-pc button { border: 0; background: none; cursor: pointer; font-size: 14px; line-height: 1; color: inherit; padding: 0 4px; }
	.mi .mi-sug { border: 1px dashed #94a3b8; background: #fff; color: #475569; border-radius: 12px; padding: 2px 9px; font-size: 12px; cursor: pointer; }
	.mi .mi-addplat { display: flex; gap: 6px; margin-top: 6px; max-width: 360px; }
	.mi .mi-compact { display: grid; grid-template-columns: 1fr 110px 190px; gap: 0 14px; margin-top: 4px; }
	.mi .mi-compact label { font-size: 11px; font-weight: 500; color: #64748b; margin-top: 6px; }
	.mi .mi-compact input, .mi .mi-compact select { font-size: 12px; padding: 4px 6px; }
	.mi .mi-newlot { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 8px 10px; margin-top: 6px; display: none; }
	.mi .mi-newlot .mi-grid { align-items: end; margin-bottom: 6px; }
	.mi .mi-newlot .mi-nl1 { grid-template-columns: 150px 1fr 190px; }
	.mi .mi-ta { position: relative; display: block; }
	.mi .mi-tasug { position: absolute; left: 0; right: 0; top: 100%; z-index: 20; background: #fff; border: 1px solid #cbd5e1; border-radius: 5px; box-shadow: 0 4px 12px rgba(0,0,0,.12); max-height: 240px; overflow-y: auto; margin-top: 2px; }
	.mi .mi-tasug div { padding: 6px 10px; cursor: pointer; display: flex; justify-content: space-between; gap: 12px; font-size: 13px; }
	.mi .mi-tasug div.mi-act, .mi .mi-tasug div:hover { background: #fef2f2; }
	.mi .mi-tasug small { color: #64748b; font-size: 11px; white-space: nowrap; align-self: center; }
	.mi .mi-lotno { display: flex; align-items: center; gap: 3px; }
	.mi .mi-lotno input { width: 100%; min-width: 0; }
	.mi .mi-newlot .mi-nl2 { grid-template-columns: 1fr 190px; }
	.mi .mi-newlot .mi-nl3 { grid-template-columns: 1fr 170px 170px; }
	.mi .mi-newlot .mi-nl4 { grid-template-columns: 1fr 1fr 1fr; }
	.mi .mi-nl-actions { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-top: 8px; padding-top: 8px; border-top: 1px solid #e2e8f0; }
	.mi #mi-newlot-flag { height: 32px; line-height: 32px; color: #475569; font-size: 12px; }
	.mi-sealed-row { margin-top: 10px; padding: 8px 10px; background: #fffbeb; border: 1px solid #fde68a; border-radius: 6px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px; }
	.mi-sealed-row label { margin: 0; display: inline-flex; align-items: center; gap: 7px; font-weight: 600; color: #92400e; cursor: pointer; }
	.mi-drawer-toggle { display: inline-flex; align-items: center; gap: 6px; margin-top: 10px; background: #f8fafc; border: 1px solid #cbd5e1; color: #334155; padding: 5px 10px; border-radius: 5px; font-size: 12px; font-weight: 600; cursor: pointer; }
	.mi-drawer-body { margin-top: 8px; padding: 10px 12px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; }
	.mi-lang-list { display: flex; flex-wrap: wrap; gap: 6px 14px; padding-top: 4px; }
	.mi-lang-list label { display: inline-flex; align-items: center; gap: 4px; font-weight: 400; margin: 0; font-size: 12px; cursor: pointer; }
	.mi-dropzone { border: 2px dashed #cbd5e1; border-radius: 6px; padding: 12px; text-align: center; background: #f8fafc; color: #475569; cursor: pointer; margin-top: 6px; font-size: 12px; }
	.mi-dropzone.mi-drag { border-color: #990000; background: #fef2f2; color: #990000; }
	.mi-photo-grid { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 8px; }
	.mi-photo-thumb { position: relative; width: 76px; text-align: center; font-size: 10px; color: #64748b; }
	.mi-photo-thumb img { width: 76px; height: 76px; object-fit: cover; border-radius: 4px; border: 1px solid #cbd5e1; display: block; }
	.mi-photo-thumb button { position: absolute; top: -5px; right: -5px; width: 18px; height: 18px; border-radius: 50%; border: 1px solid #991b1b; background: #fff; color: #991b1b; font-size: 11px; line-height: 1; cursor: pointer; padding: 0; }
	.mi-comp-table { width: 100%; border-collapse: collapse; margin-top: 8px; font-size: 12px; background: #fff; border: 1px solid #e2e8f0; border-radius: 6px; }
	.mi-comp-table th { background: #f8fafc; border-bottom: 2px solid #e2e8f0; padding: 7px 8px; text-align: left; font-weight: 600; color: #475569; font-size: 11px; }
	.mi-comp-table td { border-bottom: 1px solid #f1f5f9; padding: 6px 8px; vertical-align: middle; }
	.mi-comp-table tr.mi-comp-dup td { background: #fef2f2; }
	.mi-comp-table input, .mi-comp-table select { font-size: 12px; height: 30px; padding: 3px 6px; }
	.mi-comp-detail-row td { background: #f8fafc; border-bottom: 1px solid #cbd5e1; padding: 8px 10px; }
	.mi-comp-actions { display: flex; gap: 4px; }
	.mi-badge-code { display: inline-flex; align-items: center; justify-content: center; min-width: 28px; height: 26px; padding: 0 4px; border-radius: 4px; font-weight: 700; font-size: 11px; flex-shrink: 0; box-sizing: border-box; }
	.mi-comp-seq { width: 34px !important; height: 28px !important; text-align: center; font-weight: 700; font-size: 12px; box-sizing: border-box !important; -moz-appearance: textfield; appearance: textfield; margin: 0 auto; display: block; padding: 2px 0 !important; }
	.mi-comp-seq::-webkit-outer-spin-button, .mi-comp-seq::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
	.mi-badge-A { background: #dbeafe; color: #1e40af; }
	.mi-badge-B { background: #fef3c7; color: #92400e; }
	.mi-badge-C { background: #e0e7ff; color: #3730a3; }
	.mi-badge-D { background: #fce7f3; color: #9d174d; }
	.mi-badge-E { background: #f1f5f9; color: #475569; }
	.mi-badge-F { background: #dcfce7; color: #166534; }
	.mi-wip-box { background: #f8fafc; border: 1px dashed #cbd5e1; border-radius: 8px; padding: 12px 14px; margin-bottom: 12px; color: #475569; }
	.mi-wip-badge { display: inline-block; padding: 2px 7px; border-radius: 10px; background: #e2e8f0; color: #334155; font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; margin-left: 6px; }
	.mi-save-bar { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; margin-bottom: 12px; }
	@media (max-width: 720px) { .mi .mi-compact, .mi .mi-newlot .mi-nl1, .mi .mi-newlot .mi-nl2, .mi .mi-newlot .mi-nl3, .mi .mi-newlot .mi-nl4 { grid-template-columns: 1fr; } }
</style>

<div class="mi">
	<h1>MARLA Intake</h1>
	<div class="mi-sub">Link an existing catalog record or create a new one. Lot, shelf and condition carry forward between saves.</div>
	<div id="mi-msg"></div>

	<section>
		<h2>1. Work / Item</h2>
		<input type="text" id="mi-q" autocomplete="off" placeholder="Title, item name, barcode, ISBN, or igdb:ID">
		<div id="mi-status" class="mi-meta"></div>
		<div id="mi-results" class="mi-results" style="display:none"></div>
		<div id="mi-chosen" style="display:none; margin-top:10px"></div>
	</section>

	<section id="mi-work" style="display:none">
		<div class="mi-draft-head">
			<h2>2. Canonical Catalog Record <span class="mi-hint" id="mi-work-note"></span></h2>
			<button type="button" class="mi-link" id="mi-change2">Search again</button>
		</div>
		<div class="mi-sub" style="margin:0 0 6px">Shared across copies. Edit any field; use + source to credit manual changes.</div>

		<div class="mi-grid">
			<div class="mi-f" data-key="title">
				<label for="mi-w-title"><span>Title</span> <a href="#" class="mi-link mi-srclink">+ source</a></label>
				<div class="mi-ctl"><input type="text" id="mi-w-title"><a href="#" class="mi-link mi-pencil" title="Edit this" aria-label="Edit this">&#9998;</a></div>
				<input type="text" class="mi-credit" id="mi-c-title" placeholder="Source?" style="display:none">
			</div>
			<div class="mi-f" data-key="date">
				<label for="mi-w-date"><span>Date Issued</span> <a href="#" class="mi-link mi-srclink">+ source</a></label>
				<div class="mi-ctl"><input type="text" id="mi-w-date" placeholder="e.g. 1991, 2016-02-26"><a href="#" class="mi-link mi-pencil" title="Edit this" aria-label="Edit this">&#9998;</a></div>
				<input type="text" class="mi-credit" id="mi-c-date" placeholder="Source?" style="display:none">
			</div>
			<div class="mi-f" data-key="dev">
				<label for="mi-w-dev"><span id="mi-w-dev-label">Creator(s) <span class="mi-hint">(comma-separated)</span></span> <a href="#" class="mi-link mi-srclink">+ source</a></label>
				<div class="mi-ctl"><input type="text" id="mi-w-dev" list="mi-entity-list" placeholder="e.g. Nintendo, HAL Laboratory, 8BitDo"><a href="#" class="mi-link mi-pencil" title="Edit this" aria-label="Edit this">&#9998;</a></div>
				<input type="text" class="mi-credit" id="mi-c-dev" placeholder="Source?" style="display:none">
			</div>
			<div class="mi-f" data-key="pub">
				<label for="mi-w-pub"><span id="mi-w-pub-label">Publisher(s) <span class="mi-hint">(comma-separated)</span></span> <a href="#" class="mi-link mi-srclink">+ source</a></label>
				<div class="mi-ctl"><input type="text" id="mi-w-pub" list="mi-entity-list" placeholder="e.g. Sega, Nintendo, DK Publishing"><a href="#" class="mi-link mi-pencil" title="Edit this" aria-label="Edit this">&#9998;</a></div>
				<input type="text" class="mi-credit" id="mi-c-pub" placeholder="Source?" style="display:none">
			</div>
		</div>

		<div class="mi-f" data-key="alts">
			<label for="mi-w-alts"><span>Alternative Title(s) <span class="mi-hint">(one per line)</span></span> <a href="#" class="mi-link mi-srclink">+ source</a></label>
			<div class="mi-ctl mi-ctl-ta"><textarea id="mi-w-alts" rows="2"></textarea><a href="#" class="mi-link mi-pencil" title="Edit this" aria-label="Edit this">&#9998;</a></div>
			<input type="text" class="mi-credit" id="mi-c-alts" placeholder="Source?" style="display:none">
		</div>

		<div class="mi-f" data-key="desc">
			<label for="mi-w-desc"><span>Description</span> <a href="#" class="mi-link mi-srclink">+ source</a></label>
			<div class="mi-ctl mi-ctl-ta"><textarea id="mi-w-desc" rows="3"></textarea><a href="#" class="mi-link mi-pencil" title="Edit this" aria-label="Edit this">&#9998;</a></div>
			<input type="text" class="mi-credit" id="mi-c-desc" placeholder="Source?" style="display:none">
		</div>

		<div class="mi-f" data-key="platforms" id="mi-w-plat-wrap">
			<label><span>Platforms / compatible systems</span> <a href="#" class="mi-link mi-srclink">+ source</a></label>
			<div id="mi-w-plats" class="mi-chips"></div>
			<div id="mi-w-sug" class="mi-chips" style="margin-top:6px"></div>
			<div class="mi-addplat">
				<input type="text" id="mi-w-plat-add" list="mi-plat-list" placeholder="Add a platform...">
				<button type="button" class="mi-btn2" id="mi-w-plat-btn">Add</button>
			</div>
			<datalist id="mi-plat-list"></datalist>
			<datalist id="mi-entity-list"></datalist>
			<input type="text" class="mi-credit" id="mi-c-platforms" placeholder="Source?" style="display:none">
		</div>

		<div class="mi-f" data-key="cover">
			<label><span>Reference image / cover art</span> <a href="#" class="mi-link mi-srclink">+ source</a></label>
			<div id="mi-covers" class="mi-covers"></div>
			<div id="mi-sgdb" style="margin-top:8px">
				<span class="mi-meta">None loaded.</span>
				<button type="button" class="mi-btn2" id="mi-sgdb-load" style="margin-left:8px">Load from SteamGridDB</button>
				<span id="mi-sgdb-match" style="display:none; margin-left:8px"></span>
			</div>
			<input type="file" id="mi-cover-file" accept="image/jpeg,image/png,image/gif,image/webp" style="display:none; margin-top:8px">
			<input type="text" class="mi-credit" id="mi-c-cover" placeholder="Cover source?" style="display:none">
		</div>
	</section>

	<section>
		<h2><span id="mi-n3">2</span>. This physical copy</h2>
		<div class="mi-grid">
			<div>
				<label for="mi-title">Display Title <span class="mi-hint">(include variant if needed)</span></label>
				<input type="text" id="mi-title">
			</div>
			<div>
				<label for="mi-platform">Platform / System</label>
				<select id="mi-platform"></select>
			</div>
			<div>
				<label for="mi-edition">Edition / Variant</label>
				<input type="text" id="mi-edition">
			</div>
		</div>
		<div class="mi-grid">
			<div>
				<label for="mi-copy-pub" id="mi-copy-pub-label">Override Publisher <span class="mi-hint" id="mi-copy-pub-hint">(optional)</span></label>
				<input type="text" id="mi-copy-pub" list="mi-entity-list" autocomplete="off" placeholder="Inherit from catalog record">
			</div>
			<div>
				<label for="mi-copy-dev" id="mi-copy-dev-label">Override Creator <span class="mi-hint" id="mi-copy-dev-hint">(optional)</span></label>
				<input type="text" id="mi-copy-dev" list="mi-entity-list" autocomplete="off" placeholder="Inherit from catalog record">
			</div>
			<div>
				<label for="mi-upc">UPC / EAN Barcode</label>
				<input type="text" id="mi-upc" autocomplete="off">
			</div>
			<div>
				<label for="mi-isbn">ISBN</label>
				<input type="text" id="mi-isbn" autocomplete="off">
			</div>
		</div>

		<label style="margin-top:8px">Type / Classification</label>
		<div id="mi-classes" class="mi-checks"></div>

		<div class="mi-sealed-row">
			<label><input type="checkbox" id="mi-sealed"> Factory Sealed (catalog as single unit)</label>
			<span class="mi-hint" id="mi-sealed-note" style="display:none">Sets Mint condition, adds "Factory Sealed" to notes, disables parts.</span>
		</div>

		<button type="button" class="mi-drawer-toggle" id="mi-details-toggle" aria-expanded="false">+ Physical Details, Identifiers &amp; Provenance <span class="mi-hint" id="mi-details-badge"></span></button>
		<div class="mi-drawer-body" id="mi-details-body" style="display:none">
			<div class="mi-grid">
				<div>
					<label for="mi-region">Region</label>
					<select id="mi-region"></select>
				</div>
				<div>
					<label for="mi-serial">Serial Number</label>
					<input type="text" id="mi-serial" autocomplete="off">
				</div>
				<div>
					<label for="mi-mpn">Part / Model # (MPN)</label>
					<input type="text" id="mi-mpn" autocomplete="off">
				</div>
				<div>
					<label for="mi-copy-date">Date Issued (Copy Override)</label>
					<input type="text" id="mi-copy-date" autocomplete="off" placeholder="Optional override (YYYY-MM-DD)">
				</div>
			</div>
			<label style="margin-top:8px">Language(s)</label>
			<div id="mi-languages" class="mi-lang-list"></div>
			<div class="mi-grid" style="margin-top:4px">
				<div>
					<label for="mi-provenance">Provenance</label>
					<textarea id="mi-provenance" rows="2" placeholder="Donor context, inscriptions, stickers..."></textarea>
				</div>
				<div>
					<label for="mi-copy-desc">Physical Description</label>
					<textarea id="mi-copy-desc" rows="2" placeholder="Packaging variants, discoloration, markings..."></textarea>
				</div>
			</div>
		</div>

		<div style="margin-top:10px">
			<label>Copy Photos <span class="mi-hint">(optional; first image is primary)</span></label>
			<div class="mi-dropzone" id="mi-copy-dropzone" tabindex="0">
				Drop photos here or click to select (JPEG, PNG, GIF, WebP)
				<input type="file" id="mi-copy-photos" accept="image/jpeg,image/png,image/gif,image/webp" multiple style="display:none">
			</div>
			<div class="mi-photo-grid" id="mi-copy-photo-grid"></div>
		</div>
	</section>

	<section>
		<h2><span id="mi-n4">3</span>. Accession and shelf</h2>
		<div class="mi-grid">
			<div>
				<label for="mi-lot" class="mi-split"><span>Accession lot</span> <button type="button" class="mi-link" id="mi-newlot-link">+ new lot</button></label>
				<select id="mi-lot"></select>
				<div id="mi-newlot-flag" style="display:none">New lot <b id="mi-newlot-no"></b>, created when you save</div>
			</div>
			<div>
				<label for="mi-idno">Accession number</label>
				<input type="text" id="mi-idno" autocomplete="off">
				<div class="mi-meta" id="mi-idno-msg"></div>
			</div>
			<div>
				<label for="mi-location">Shelf / storage location</label>
				<select id="mi-location"></select>
			</div>
			<div>
				<label for="mi-condition">Condition</label>
				<select id="mi-condition"></select>
			</div>
		</div>
		<div class="mi-newlot" id="mi-newlot">
			<div class="mi-grid mi-nl1">
				<div><label for="mi-nl-year">Lot number</label><span class="mi-lotno"><input type="text" id="mi-nl-year" maxlength="4" autocomplete="off" placeholder="Year"><span>.</span><input type="text" id="mi-nl-batch" maxlength="6" autocomplete="off" placeholder="Batch" title="Numbered automatically. Change it only to use a different number."></span></div>
				<div><label for="mi-nl-name">Lot name / description</label><input type="text" id="mi-nl-name" placeholder="Optional if Donor 1 filled (e.g. Jane Smith donation)"></div>
				<div><label for="mi-nl-type">Arrived as</label><select id="mi-nl-type"></select></div>
			</div>
			<div class="mi-grid mi-nl3">
				<div><label for="mi-nl-status">Lot status</label><select id="mi-nl-status"></select></div>
				<div><label for="mi-nl-deed-date">Deed of gift signed date</label><input type="date" id="mi-nl-deed-date"></div>
				<div><label for="mi-nl-iuf">Sent to IU Foundation?</label><select id="mi-nl-iuf"></select></div>
			</div>
			<div class="mi-grid mi-nl2">
				<div><label for="mi-nl-donor">Donor 1 (optional)</label><span class="mi-ta"><input type="text" id="mi-nl-donor" autocomplete="off" placeholder="Search donor or enter new"><div id="mi-donor-sug" class="mi-tasug" style="display:none"></div></span></div>
				<div><label for="mi-nl-donor-type">Donor 1 is</label><select id="mi-nl-donor-type"></select></div>
			</div>
			<div class="mi-grid mi-nl4">
				<div><label for="mi-nl-email">Donor 1 E-mail (optional)</label><input type="email" id="mi-nl-email" placeholder="donor@example.com"></div>
				<div><label for="mi-nl-phone1">Phone 1 (optional)</label><input type="tel" id="mi-nl-phone1" placeholder="(317) 555-0100"></div>
				<div><label for="mi-nl-phone2">Phone 2 (optional)</label><input type="tel" id="mi-nl-phone2" placeholder="Secondary phone"></div>
			</div>
			<div class="mi-grid mi-nl2">
				<div><label for="mi-nl-donor2">Donor 2 / Co-donor(s) (optional, comma-separated)</label><span class="mi-ta"><input type="text" id="mi-nl-donor2" autocomplete="off" placeholder="Search or enter additional donor(s)"><div id="mi-donor2-sug" class="mi-tasug" style="display:none"></div></span></div>
				<div><label for="mi-nl-donor2-type">Donor 2 is</label><select id="mi-nl-donor2-type"></select></div>
			</div>
			<div class="mi-grid mi-nl2">
				<div><label for="mi-nl-onbehalf">On behalf of (if different, optional)</label><span class="mi-ta"><input type="text" id="mi-nl-onbehalf" autocomplete="off" placeholder="Studio, organization, or person represented"><div id="mi-onbehalf-sug" class="mi-tasug" style="display:none"></div></span></div>
				<div><label for="mi-nl-onbehalf-type">On behalf is</label><select id="mi-nl-onbehalf-type"></select></div>
			</div>
			<div class="mi-meta" id="mi-nl-donor-msg"></div>
			<div class="mi-meta" id="mi-nl-idno-msg"></div>
			<div class="mi-nl-actions">
				<button type="button" class="mi-btn mi-btn-sec" id="mi-nl-saveonly">Save batch only (no item yet)</button>
				<span class="mi-meta" style="margin-top:0">Use this to record a batch without items yet, or keep open to save together with your first item below.</span>
			</div>
		</div>
		<div class="mi-compact">
			<div><label for="mi-cnotes">Condition / Catalog Notes</label><input type="text" id="mi-cnotes" placeholder="Scratches, sticker residue, untested..."></div>
			<div><label for="mi-tagged">Labeled</label><select id="mi-tagged"></select></div>
			<div><label for="mi-tag-status">Label Notes</label><select id="mi-tag-status"></select></div>
		</div>
	</section>

	<section id="mi-comp-sec">
		<div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px; gap:12px; flex-wrap:wrap;">
			<h2 style="margin:0; white-space:nowrap;"><span id="mi-n-comp">4</span>. Component Parts (A-F)</h2>
			<div id="mi-comp-presets" style="display:flex; gap:6px; align-items:center; flex-wrap:wrap;">
				<span class="mi-meta" style="font-size:11px; margin-right:2px;">Presets:</span>
				<button type="button" class="mi-btn2" id="mi-scaffold-cib-disc" style="padding:3px 8px; font-size:11px;" title="Complete in Box Disc (Disc + Box/Case + Manual)">CiB Disc</button>
				<button type="button" class="mi-btn2" id="mi-scaffold-disc-box" style="padding:3px 8px; font-size:11px;" title="Disc in Box/Case">Disc + Box</button>
				<button type="button" class="mi-btn2" id="mi-scaffold-loose-disc" style="padding:3px 8px; font-size:11px;" title="Loose Disc">Loose Disc</button>
				<button type="button" class="mi-btn2" id="mi-scaffold-cart-box" style="padding:3px 8px; font-size:11px;" title="Cartridge in Box">Cart + Box</button>
				<button type="button" class="mi-btn2" id="mi-scaffold-loose-cart" style="padding:3px 8px; font-size:11px;" title="Loose Cartridge">Loose Cart</button>
				<span style="color:#cbd5e1; font-size:12px;">|</span>
				<button type="button" class="mi-btn2" id="mi-scaffold-peripheral" style="padding:3px 8px; font-size:11px;" title="Controller / Peripheral + Box">Peripheral + Box</button>
				<button type="button" class="mi-link" id="mi-clear-components" style="margin-left:4px; font-size:11px;" title="Clear all components">Clear</button>
			</div>
		</div>
		<div class="mi-meta" style="margin-bottom:8px;">
			Assigns tripartite sub-numbers (e.g. <code>2024.12.3A1</code>). Parts A confer software IP justification.
		</div>

		<table class="mi-comp-table" id="mi-comp-table">
			<thead>
				<tr>
					<th style="width:140px">Part Type</th>
					<th style="width:52px; text-align:center;" title="Part number within letter">Part #</th>
					<th>Part Description / Label</th>
					<th style="width:125px">Condition</th>
					<th style="width:145px">Storage Override</th>
					<th style="width:92px">Details / Rm</th>
				</tr>
			</thead>
			<tbody id="mi-comp-tbody"></tbody>
		</table>
		<div style="margin-top:8px; display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
			<button type="button" class="mi-btn2" id="mi-add-comp">+ Add Part (A-F)</button>
			<span class="mi-meta" id="mi-comp-hint">Empty creates a single flat record.</span>
		</div>
	</section>

	<div class="mi-wip-box" id="mi-label-wip-box">
		<div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
			<div>
				<strong>Physical Labels &amp; Tagging Queue</strong><span class="mi-wip-badge">WIP Preview</span>
				<div class="mi-meta" style="margin-top:2px">Placeholder UI only: label printing is not wired yet.</div>
			</div>
			<div style="display:flex; gap:6px; align-items:center;">
				<button type="button" class="mi-btn2" disabled style="opacity:.45; cursor:not-allowed;" title="Work in progress">Queue Parent + Parts Labels (WIP)</button>
				<button type="button" class="mi-btn2" disabled style="opacity:.45; cursor:not-allowed;" title="Work in progress">Open Label Print Queue (WIP)</button>
			</div>
		</div>
	</div>

	<div class="mi-save-bar">
		<button type="button" class="mi-btn" id="mi-save">Save &amp; Next Item</button>
		<button type="button" class="mi-btn-sec" id="mi-save-dup" title="Save copy and keep catalog link, platform, classifications, parts, lot, and shelf for the next copy">Save &amp; Keep Copy Context</button>
		<span class="mi-meta">Saves copy and parts together.</span>
	</div>
	<div id="mi-msg-bottom"></div>
	<section id="mi-log-wrap" style="display:none"><h2>Added in this session</h2><ul id="mi-log" class="mi-log"></ul></section>
</div>

<script>
jQuery(function ($) {
	var D = <?= json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
	var W = null;
	var draft = {plats: [], sugg: []}, prefill = null;
	var cover = {source: 'none', url: '', sgdb_game_id: null}, coverFile = null, covers = [], sgdb = [];
	var copyPhotoFiles = [];
	var newLotMode = false;
	var platformsById = {};
	var PART_OPTION_LABELS = {
		A: 'A - Media (Disc/Cart)',
		B: 'B - Box / Case',
		C: 'C - Manual / Docs',
		D: 'D - Peripheral / Ctrl',
		E: 'E - Cable / Adapter',
		F: 'F - Non-Printed Bonus'
	};

	function esc(s) { return $('<div>').text(s == null ? '' : s).html(); }
	function norm(s) { return $.trim((s || '').replace(/\s+/g, ' ')); }
	function padYear(y) { y = $.trim(y); return /^[0-9]{2}$/.test(y) ? '20' + y : y; }
	function store(k, v) { try { localStorage.setItem(k, v); } catch (e) {} }
	function recall(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
	function showFeedback(cls, html, focusBottom) {
		var box = '<div class="mi-msg ' + cls + '">' + html + '</div>';
		$('#mi-msg').html(box);
		$('#mi-msg-bottom').html(box);
		if (focusBottom && $('#mi-msg-bottom').length) {
			var el = $('#mi-msg-bottom')[0];
			if (el && el.scrollIntoView) { el.scrollIntoView({behavior: 'smooth', block: 'nearest'}); }
		}
	}
	function clearFeedback() { $('#mi-msg, #mi-msg-bottom').empty(); }
	D.platforms.forEach(function (p) { platformsById[p.item_id] = p.label; });

	// Populates dropdowns and classifications
	function fill($sel, rows, key, label, blank) {
		$sel.empty();
		if (blank != null) { $sel.append($('<option>').val('').text(blank)); }
		var getLabel = typeof label === 'function' ? label : function (r) { return r[label]; };
		(rows || []).forEach(function (r) { $sel.append($('<option>').val(r[key]).text(getLabel(r))); });
	}
	function lotLabel(r) {
		var name = r.name ? r.name.replace(/^Accession Lot [0-9.]+ ?/, '') : '';
		if (r.donors && name.toLowerCase().indexOf(r.donors.toLowerCase()) < 0) { name = (name ? name + ' \u00b7 ' : '') + r.donors; }
		return r.idno_stub + (name ? ' - ' + name : '');
	}
	function locLabel(l) { return l.idno + (l.name && l.name !== l.idno ? ' - ' + l.name : ''); }
	fill($('#mi-lot'), D.lots, 'lot_id', lotLabel, 'Choose the lot / donation batch...');
	fill($('#mi-nl-type'), D.lot_types, 'idno', 'label');
	fill($('#mi-nl-status'), D.lot_statuses || [], 'idno', 'label');
	var defStatus = (D.lot_statuses || []).filter(function (s) { return String(s.is_default) === '1'; })[0];
	if (defStatus) { $('#mi-nl-status').val(defStatus.idno); }
	fill($('#mi-nl-iuf'), D.yes_no || [], 'item_id', 'label', 'Not set');
	fill($('#mi-nl-donor-type'), D.donor_types, 'idno', 'label');
	fill($('#mi-nl-donor2-type'), D.donor_types, 'idno', 'label');
	fill($('#mi-nl-onbehalf-type'), D.donor_types, 'idno', 'label');
	if ($('#mi-nl-onbehalf-type option[value="organization"]').length) { $('#mi-nl-onbehalf-type').val('organization'); }
	$('#mi-nl-year').val(D.lot_year); $('#mi-nl-batch').val(D.next_batch);
	fill($('#mi-location'), D.locations, 'location_id', locLabel, 'Not shelved yet');
	fill($('#mi-condition'), D.conditions, 'item_id', 'label');
	fill($('#mi-tag-status'), D.tag_statuses, 'item_id', 'label', 'None');
	fill($('#mi-tagged'), D.yes_no, 'item_id', 'label');
	fill($('#mi-region'), D.regions || [], 'item_id', 'label', '(unspecified)');
	(D.languages || []).forEach(function (lang) {
		$('#mi-languages').append($('<label>').append($('<input type="checkbox">').val(lang.item_id), ' ' + lang.label));
	});
	$('#mi-plat-list').html(D.platforms.map(function (p) { return '<option value="' + esc(p.label) + '">'; }).join(''));
	$('#mi-entity-list').html((D.entities || []).map(function (e) { return '<option value="' + esc(e.name) + '">'; }).join(''));

	// Shown as vertical groups so every classification term appears; unlisted terms land in Other.
	var CLASS_GROUPS = [
		['Media', ['Game', 'VG', 'BG', 'TTRPG', 'Literature', 'Film', 'Music']],
		['Hardware', ['Hardware', 'Platform', 'Accessory', 'Parts', 'Dedicated Mini']],
		['Extras', ['Supplemental', 'Ephemera', 'Merchandise', 'Toy', 'Tool']],
		['Status', ['Release', 'Bootleg', 'Reproduction', 'Student Work']]
	];
	var groupedClass = {};
	CLASS_GROUPS.forEach(function (g) { g[1].forEach(function (idno) { groupedClass[idno] = true; }); });
	var classGroupsRendered = CLASS_GROUPS.map(function (g) {
		return [g[0], D.classifications.filter(function (c) { return g[1].indexOf(c.idno) >= 0; })
			.sort(function (a, b) { return g[1].indexOf(a.idno) - g[1].indexOf(b.idno); })];
	});
	classGroupsRendered.push(['Other', D.classifications.filter(function (c) { return !groupedClass[c.idno]; })]);
	classGroupsRendered.forEach(function (g) {
		if (!g[1].length) { return; }
		var $g = $('<div class="mi-cgroup">').append($('<h4>').text(g[0])).appendTo('#mi-classes');
		g[1].forEach(function (c) {
			$g.append($('<label>').append($('<input type="checkbox">').val(c.item_id), ' ', esc(c.label)));
		});
	});
	var untestedCond = D.conditions.filter(function (x) { return x.idno === 'untested'; })[0];
	if (untestedCond) { $('#mi-condition').val(untestedCond.item_id); }
	var no = D.yes_no.filter(function (x) { return x.idno === '2_no'; })[0]; if (no) { $('#mi-tagged').val(no.item_id); }

	[['#mi-lot', 'mi-lot'], ['#mi-location', 'mi-location'], ['#mi-condition', 'mi-condition'], ['#mi-tag-status', 'mi-tag-status'], ['#mi-tagged', 'mi-tagged']].forEach(function (p) {
		var v = recall(p[1]);
		if (v !== null && $(p[0] + ' option[value="' + v + '"]').length) { $(p[0]).val(v); }
		$(p[0]).on('change', function () { store(p[1], this.value); });
	});
	$('#mi-lot').on('change', nextIdno);

	// Classifications helpers (only adapt labels dynamically AFTER user picks Work/classes)
	var classIdsByIdno = {};
	var classIdnoById = {};
	D.classifications.forEach(function (c) {
		var id = parseInt(c.item_id, 10);
		classIdsByIdno[c.idno] = id;
		classIdnoById[id] = c.idno;
	});
	var classesTouched = false;
	function getCheckedClassIdnos() {
		var list = [];
		$('#mi-classes input:checked').each(function () {
			var code = classIdnoById[parseInt(this.value, 10)];
			if (code) { list.push(code); }
		});
		return list;
	}
	function updateRoleLabelsFromClasses() {
		var idnos = getCheckedClassIdnos();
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
	}
	function setClassesByIds(ids) {
		if (classesTouched) { return; }
		var wanted = ids.map(function (x) { return parseInt(x, 10); }).filter(Boolean);
		$('#mi-classes input').each(function () { this.checked = wanted.indexOf(parseInt(this.value, 10)) >= 0; });
		updateRoleLabelsFromClasses();
	}
	function setClassesByIdnos(idnos) {
		setClassesByIds(idnos.map(function (k) { return classIdsByIdno[k]; }).filter(Boolean));
	}
	function setAutoClasses(on) { setClassesByIdnos(on ? ['Game', 'VG', 'Release'] : []); }
	function setBookClasses() { setClassesByIdnos(['Literature', 'Release']); }
	$('#mi-classes').on('change', 'input', function () {
		classesTouched = true;
		updateRoleLabelsFromClasses();
	});

	// Collapsible Physical Details drawer with active field summary badge
	function updateDetailsBadge() {
		var bits = [];
		if ($('#mi-region').val()) { bits.push('Region'); }
		if ($.trim($('#mi-serial').val())) { bits.push('S/N'); }
		if ($.trim($('#mi-mpn').val())) { bits.push('MPN'); }
		if ($('#mi-languages input:checked').length) { bits.push($('#mi-languages input:checked').length + ' Lang'); }
		if ($.trim($('#mi-copy-date').val())) { bits.push('Date'); }
		if ($.trim($('#mi-provenance').val()) || $.trim($('#mi-copy-desc').val())) { bits.push('Notes'); }
		$('#mi-details-badge').text(bits.length ? '(' + bits.join(', ') + ')' : '');
	}
	$('#mi-details-body').on('input change', 'input, select, textarea', updateDetailsBadge);
	$('#mi-details-toggle').on('click', function () {
		var $b = $('#mi-details-body');
		var open = !$b.is(':visible');
		$b.toggle(open);
		$(this).attr('aria-expanded', open ? 'true' : 'false');
		$(this).contents().first()[0].textContent = (open ? '- ' : '+ ') + 'Physical Details, Identifiers & Provenance ';
	});

	// Factory Sealed handler
	$('#mi-sealed').on('change', function () {
		var sealed = this.checked;
		$('#mi-sealed-note').toggle(sealed);
		if (sealed) {
			var mint = (D.conditions.filter(function (c) { return c.idno === 'mint'; })[0] || {}).item_id;
			if (mint) { $('#mi-condition').val(mint); }
			var notes = $.trim($('#mi-cnotes').val());
			if (notes.toLowerCase().indexOf('factory sealed') < 0) {
				$('#mi-cnotes').val(notes ? 'Factory Sealed. ' + notes : 'Factory Sealed');
			}
			clearComponents();
		} else {
			if ($.trim($('#mi-cnotes').val()) === 'Factory Sealed') { $('#mi-cnotes').val(''); }
		}
		$('#mi-comp-sec button, #mi-comp-sec input, #mi-comp-sec select').prop('disabled', sealed);
	});

	// Physical copy photos multi-upload
	function renderCopyPhotos() {
		var $g = $('#mi-copy-photo-grid').empty();
		copyPhotoFiles.forEach(function (file, i) {
			var $thumb = $('<div class="mi-photo-thumb">');
			var img = document.createElement('img');
			var reader = new FileReader();
			reader.onload = function (ev) { img.src = ev.target.result; };
			reader.readAsDataURL(file);
			var $rm = $('<button type="button" title="Remove photo">&times;</button>').on('click', function () {
				copyPhotoFiles.splice(i, 1);
				renderCopyPhotos();
			});
			$thumb.append(img, $rm, $('<div>').text(i === 0 ? 'Primary' : ('Photo ' + (i + 1))));
			$g.append($thumb);
		});
	}
	function addCopyPhotoFileList(fileList) {
		Array.prototype.slice.call(fileList || []).forEach(function (f) {
			if (/^image\/(jpeg|png|gif|webp)$/i.test(f.type)) { copyPhotoFiles.push(f); }
		});
		renderCopyPhotos();
	}
	function clearCopyPhotos() {
		copyPhotoFiles = [];
		$('#mi-copy-photos').val('');
		renderCopyPhotos();
	}
	$('#mi-copy-dropzone').on('click', function () { $('#mi-copy-photos').click(); })
		.on('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); $('#mi-copy-photos').click(); } })
		.on('dragover dragenter', function (e) { e.preventDefault(); $(this).addClass('mi-drag'); })
		.on('dragleave drop', function (e) { e.preventDefault(); $(this).removeClass('mi-drag'); })
		.on('drop', function (e) {
			var dt = e.originalEvent.dataTransfer;
			if (dt && dt.files) { addCopyPhotoFileList(dt.files); }
		});
	$('#mi-copy-photos').on('change', function () { addCopyPhotoFileList(this.files); });

	// Accession number
	var idnoManual = false, idnoCheck = null;
	function nextIdno() {
		if (newLotMode) {
			var y = padYear($('#mi-nl-year').val()), b = $.trim($('#mi-nl-batch').val());
			var stub = /^[0-9]+$/.test(y) && /^[0-9]+$/.test(b) ? y + '.' + b : '';
			$('#mi-newlot-no').text(stub);
			if (!idnoManual) { $('#mi-idno').val(stub ? stub + '.1' : ''); }
			$('#mi-idno-msg').text(''); return;
		}
		var lot = $('#mi-lot').val();
		if (!lot) { $('#mi-idno').val(''); return; }
		$.getJSON(D.urls.next_idno, {lot_id: lot}, function (r) { if (r.idno) { $('#mi-idno').val(r.idno); idnoManual = false; $('#mi-idno-msg').text(''); } });
	}
	nextIdno();
	$('#mi-idno').on('input', function () {
		idnoManual = true; clearTimeout(idnoCheck);
		var v = $.trim(this.value);
		if (!/^[0-9]{4}\.[0-9]+\.[0-9]+$/.test(v)) { $('#mi-idno-msg').text(v ? 'Expected YEAR.LOT.ITEM, e.g. 2024.12.3' : ''); return; }
		idnoCheck = setTimeout(function () {
			$.getJSON(D.urls.idno_exists, {idno: v}, function (r) {
				$('#mi-idno-msg').text(r.taken ? v + ' is already used.' : v + ' is free.').css('color', r.taken ? '#b91c1c' : '#15803d');
			});
		}, 250);
	});

	// Donor, co-donor & on-behalf-of autocomplete inside "+ new lot"
	function setDonorHint(text, color) { $('#mi-nl-donor-msg').text(text || '').css('color', color || ''); }
	function findDonorExact(name) {
		var low = $.trim(name).toLowerCase();
		return low ? (D.donors || []).filter(function (d) { return d.name.toLowerCase() === low; })[0] : null;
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
			(D.donors || []).forEach(function (d) {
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

	function appendNewLotParams(add) {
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
	}
	function applyCreatedLot(r) {
		if (r.donors && Array.isArray(r.donors)) { D.donors = r.donors; }
		else if (r.lot && r.lot.donor && (D.donors || []).every(function (d) { return d.entity_id !== r.lot.donor.entity_id; })) {
			D.donors.push(r.lot.donor);
			D.donors.sort(function (a, b) { return a.name.localeCompare(b.name); });
		}
		D.lots.unshift(r.lot);
		$('#mi-lot').prepend($('<option>').val(r.lot.lot_id).text(lotLabel(r.lot))).val(r.lot.lot_id);
		store('mi-lot', r.lot.lot_id);
		$('#mi-nl-name, #mi-nl-donor, #mi-nl-email, #mi-nl-phone1, #mi-nl-phone2, #mi-nl-donor2, #mi-nl-onbehalf, #mi-nl-deed-date').val('');
		$('#mi-nl-iuf').val('');
		$('#mi-nl-donor-msg').text('');
		batchEdited = false;
		$('#mi-nl-year').val(D.lot_year);
		$('#mi-nl-batch').val(r.next_batch || '');
		lotSay('');
		setNewLot(false);
	}
	$('#mi-nl-saveonly').on('click', function () {
		var $btn = $(this).prop('disabled', true);
		var fd = new FormData();
		var add = function (k, v) { fd.append(k, v == null ? '' : v); };
		add('csrfToken', D.csrf);
		appendNewLotParams(add);
		$.ajax({url: D.urls.new_lot, type: 'POST', data: fd, processData: false, contentType: false, dataType: 'json'}).done(function (r) {
			if (r.csrf) { D.csrf = r.csrf; }
			if (!r.ok) {
				showFeedback('mi-err', '<b>Could not save batch:</b><ul>' + (r.errors || []).map(function (e) { return '<li>' + esc(e) + '</li>'; }).join('') + '</ul>', true);
				return;
			}
			applyCreatedLot(r);
			var link = r.lot.editor_url ? '<a href="' + esc(r.lot.editor_url) + '" target="_blank"><b>' + esc(r.lot.idno_stub) + '</b> ' + esc(r.lot.name) + '</a>' : ('<b>' + esc(r.lot.idno_stub) + '</b> ' + esc(r.lot.name));
			showFeedback('mi-ok', 'Saved donation batch ' + link + (r.lot.donors ? ' (' + esc(r.lot.donors) + ')' : '') + '. You can stop here or continue below to catalog items into it.', true);
		}).fail(function () {
			showFeedback('mi-err', 'Request failed while saving donation batch.', true);
		}).always(function () {
			$btn.prop('disabled', false);
		});
	});

	function setNewLot(on) {
		newLotMode = on;
		$('#mi-lot').toggle(!on); $('#mi-newlot-flag').toggle(on); $('#mi-newlot').toggle(on);
		$('#mi-newlot-link').text(on ? 'use an existing lot' : '+ new lot');
		if (on) { suggestBatch(); $('#mi-nl-name').focus(); }
		nextIdno();
	}
	$('#mi-newlot-link').on('click', function () { setNewLot(!newLotMode); });
	var lotCheck = null, batchEdited = false, lotSeq = 0;
	function lotSay(t, color) { $('#mi-nl-idno-msg').text(t).css('color', color || ''); }
	function checkLot() {
		clearTimeout(lotCheck);
		var y = padYear($('#mi-nl-year').val()), b = $.trim($('#mi-nl-batch').val());
		if (!batchEdited && !(b === '')) { lotSay(''); }
		if (!/^[0-9]+$/.test(y)) { lotSay(y ? 'The year is numbers only' : '', '#b91c1c'); return; }
		if (b !== '' && !/^[0-9]+$/.test(b)) { lotSay('The batch is numbers only', '#b91c1c'); return; }
		if (!batchEdited) { lotSay(''); return; }
		lotCheck = setTimeout(function () {
			var mine = ++lotSeq, idno = y + '.' + b;
			$.getJSON(D.urls.lot_exists, {idno_stub: idno}, function (r) {
				if (mine === lotSeq) { lotSay(idno + (r.taken ? ' is already used' : ' is free'), r.taken ? '#b91c1c' : '#15803d'); }
			});
		}, 250);
	}
	function suggestBatch() {
		var y = padYear($('#mi-nl-year').val());
		if (!/^[0-9]{4}$/.test(y)) { return; }
		$.getJSON(D.urls.next_batch, {year: y}, function (r) { if (r.batch && !batchEdited) { $('#mi-nl-batch').val(r.batch); } checkLot(); nextIdno(); });
	}
	$('#mi-nl-year').on('input', function () { suggestBatch(); checkLot(); nextIdno(); })
		.on('change blur', function () { this.value = padYear(this.value); suggestBatch(); checkLot(); nextIdno(); });
	$('#mi-nl-batch').on('input', function () { batchEdited = true; checkLot(); nextIdno(); })
		.on('change', function () { if (!$.trim(this.value)) { batchEdited = false; suggestBatch(); } });

	// ---- Platform of this copy: the Work's / Catalog Item's platforms first, then everything else
	function releasedForCopy() {
		if (W && W.mode === 'existing') {
			return (W.platformIds || []).filter(function (id) { return platformsById[id]; }).map(function (id) { return {key: 'id:' + id, label: platformsById[id]}; });
		}
		return W ? draft.plats : [];
	}
	function fillPlatforms(preferWorkDefault) {
		var $s = $('#mi-platform'), keep = $s.val();
		$s.empty().append('<option value="">Choose...</option>');
		var released = releasedForCopy(), seen = {};
		if (released.length) {
			var $g = $('<optgroup label="Platforms for this catalog item">');
			released.forEach(function (p) { if (!seen[p.key]) { seen[p.key] = true; $g.append($('<option>').val(p.key).text(p.label)); } });
			$s.append($g);
		}
		var $o = $('<optgroup label="' + (released.length ? 'Other MARLA platforms' : 'MARLA platforms') + '">');
		D.platforms.forEach(function (p) { if (!seen['id:' + p.item_id]) { $o.append($('<option>').val('id:' + p.item_id).text(p.label)); } });
		$s.append($o);
		if (!preferWorkDefault && keep && $s.find('option').filter(function () { return this.value === keep; }).length) { $s.val(keep); }
		else if (lastScannedPlatform) {
			var normTarget = norm(lastScannedPlatform).toLowerCase();
			var found = null;
			$s.find('option').each(function () {
				if (!found && this.value && norm($(this).text()).toLowerCase().indexOf(normTarget) >= 0) {
					found = this.value;
				}
			});
			if (found) { $s.val(found); }
			else if (released.length === 1) { $s.val(released[0].key); }
		}
		else if (released.length === 1) { $s.val(released[0].key); }
		else if (keep && $s.find('option').filter(function () { return this.value === keep; }).length) { $s.val(keep); }
	}
	fillPlatforms();

	// Single #mi-platform change listener
	$('#mi-platform').on('change', function () {
		if (this.value && !$('#mi-sealed').is(':checked')) {
			applyPlatformAutoScaffold($(this).find('option:selected').text());
		}
	});

	// ---- Universal Search: catalog Works/Items, IGDB, UPC, and ISBN together ----
	var timer = null, seq = 0;
	var lastScannedBarcode = null;
	var lastScannedIsbn = null;
	var lastScannedPlatform = null;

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

	function search(q) {
		var my = ++seq;
		$.getJSON(D.urls.search, {q: q}).done(function (r) {
			if (my !== seq) { return; }
			lastScannedBarcode = r.scanned_barcode || (r.detected_type === 'barcode' ? r.detected_value : null);
			lastScannedIsbn = (r.detected_type === 'isbn' ? r.detected_value : null);
			lastScannedPlatform = r.scanned_platform || null;
			render(r, q);
		}).fail(function () { $('#mi-status').text('Search failed. Check the connection and try again.'); });
	}

	function chips(list, cls) { return (list || []).map(function (x) { return '<span class="mi-chip ' + (cls || '') + '">' + esc(x) + '</span>'; }).join(''); }

	function card(img, title, meta, extra) {
		return $('<div class="mi-card" tabindex="0">').html(
			(img ? '<img src="' + esc(img) + '" alt="">' : '<div class="mi-noimg"></div>') +
			'<div><div class="mi-t">' + esc(title) + '</div><div class="mi-meta">' + meta + '</div>' + (extra || '') + '</div>');
	}

	function render(r, q) {
		var $r = $('#mi-results').empty().show();
		var localIds = {};
		$('#mi-status').text(r.igdb_available ? '' : 'IGDB not configured; showing catalog only.');
		if (r.local.length) {
			$r.append('<div class="mi-group">In catalog (link copy)</div>');
			r.local.forEach(function (w) {
				localIds[w.igdb_id] = true;
				var badge = '<span class="mi-chip mi-cnt">' + (w.copies || 0) + (w.copies === 1 ? ' copy' : ' copies') + ' in lab</span>';
				var bits = [];
				if (w.matched_copy_idno) { bits.push('Matched barcode on <b>' + esc(w.matched_copy_idno) + '</b>'); }
				else if (w.copy_idnos && w.copy_idnos.length) { bits.push('Items: ' + esc(w.copy_idnos.join(', ')) + (w.copies > w.copy_idnos.length ? ', ...' : '')); }
				if (w.year) { bits.push(esc(w.year)); }
				if (w.developers && w.developers.length) { bits.push(esc(w.developers.join(', '))); }
				if (w.publishers && w.publishers.length) { bits.push(esc(w.publishers.join(', '))); }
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
					return '<span class="' + cls + '">' + esc(p.name) + '</span>';
				}).join('');
				var badges = [];
				if (g.badge) { badges.push('<span class="mi-chip mi-lab">' + esc(g.badge) + '</span>'); }
				if (g.is_isbn) { badges.push('<span class="mi-chip mi-on">Open Library Book</span>'); }
				if (g.from_barcode) { badges.push('<span class="mi-chip mi-warn">UPC Retail Product</span>'); }

				var people = g.is_isbn
					? (g.authors || g.developers || []).concat(g.publishers || [])
					: (g.developers || []).concat(g.publishers || []);
				var metaParts = [g.game_type_label, g.year, people.join(', ')].filter(Boolean);
				var metaHtml = metaParts.map(esc).join(' &middot; ');
				if (g.barcode_product_title) { metaHtml += (metaHtml ? '<br>' : '') + 'Barcode label: <i>' + esc(g.barcode_product_title) + '</i>'; }
				if (g.title_in_catalog) { metaHtml += (metaHtml ? ' &middot; ' : '') + '<b style="color:#b45309">Same title already in catalog above</b>'; }
				var extra = (badges.length || plats) ? '<div style="margin-top:2px">' + badges.join('') + plats + '</div>' : '';

				var $c = card(g.cover_thumb, g.title, metaHtml, extra)
					.on('click', function () { chooseExternal(g); })
					.on('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); chooseExternal(g); } });
				$r.append($c);
			});
		}

		var createTitle = q;
		$r.append('<div class="mi-group">New entry</div>');
		$r.append(card(null, '+ Create "' + createTitle + '"',
			'Hardware, accessories, books, homebrew, or items not in results')
			.on('click', function () {
				var seed = null;
				if (lastScannedBarcode || lastScannedIsbn || lastScannedPlatform) {
					seed = {
						title: q,
						matched_barcode: lastScannedBarcode,
						matched_isbn: lastScannedIsbn,
						barcode_platform: lastScannedPlatform
					};
				}
				startDraft('manual', seed, q);
			}));
	}
	$('#mi-results').on('keydown', '.mi-card', function (e) {
		var $cards = $('#mi-results .mi-card'), i = $cards.index(this);
		if (e.key === 'ArrowDown' && i < $cards.length - 1) { $cards.eq(i + 1).focus(); e.preventDefault(); }
		else if (e.key === 'ArrowUp') { (i ? $cards.eq(i - 1) : $('#mi-q')).focus(); e.preventDefault(); }
	});

	// ---- What happens once you pick (or skip to manual creation) -------------
	function autofillCopyTitle(t) {
		var cur = $.trim($('#mi-title').val());
		if (!cur || $('#mi-title').data('autofilled')) { $('#mi-title').val(t).data('autofilled', true); }
	}
	$('#mi-title').on('input', function () { $(this).removeData('autofilled'); });

	function updateCopyEntityHints(pubs, devs) {
		var pubTxt = (pubs && pubs.length) ? 'Inherits: ' + pubs.join(', ') : 'Inherit from catalog record';
		var devTxt = (devs && devs.length) ? 'Inherits: ' + devs.join(', ') : 'Inherit from catalog record';
		$('#mi-copy-pub').attr('placeholder', pubTxt);
		$('#mi-copy-dev').attr('placeholder', devTxt);
		$('#mi-copy-pub-hint').text((pubs && pubs.length) ? '(inherits ' + pubs.join(', ') + ')' : '(optional)');
		$('#mi-copy-dev-hint').text((devs && devs.length) ? '(inherits ' + devs.join(', ') + ')' : '(optional)');
	}

	function setStepNumbers(draftShown) {
		$('#mi-n3').text(draftShown ? '3' : '2');
		$('#mi-n4').text(draftShown ? '4' : '3');
		$('#mi-n-comp').text(draftShown ? '5' : '4');
	}

	function resetPick() {
		W = null; prefill = null; draft = {plats: [], sugg: []};
		cover = {source: 'none', url: '', sgdb_game_id: null}; coverFile = null;
		updateCopyEntityHints([], []);
		$('#mi-chosen, #mi-work').hide();
		setStepNumbers(false);
		fillPlatforms();
		if (!$('#mi-sealed').is(':checked')) { clearComponents(); }
		$('#mi-results').show();
		$('#mi-q').focus();
	}
	$('#mi-change2').on('click', resetPick);

	function chooseExisting(w) {
		W = {mode: 'existing', work_id: w.occurrence_id, platformIds: w.platform_ids || [], publishers: w.publishers || [], developers: w.developers || []};
		if (w.common_class_ids && w.common_class_ids.length) {
			setClassesByIds(w.common_class_ids);
		} else {
			setAutoClasses(!!w.igdb_id);
		}
		if (w.matched_barcode || lastScannedBarcode) { $('#mi-upc').val(w.matched_barcode || lastScannedBarcode); }
		if (lastScannedIsbn) { $('#mi-isbn').val(lastScannedIsbn); }
		$('#mi-copy-pub, #mi-copy-dev').val('');
		updateCopyEntityHints(w.publishers || [], w.developers || []);
		$('#mi-work').hide(); setStepNumbers(false);
		fillPlatforms(true);
		if ($('#mi-platform').val() && !$('#mi-sealed').is(':checked')) {
			applyPlatformAutoScaffold($('#mi-platform option:selected').text());
		}
		$('#mi-results').hide();
		var metaBits = [];
		metaBits.push((w.copies || 0) + (w.copies === 1 ? ' copy in lab' : ' copies in lab'));
		if (w.copy_idnos && w.copy_idnos.length) { metaBits.push('Accessions: ' + esc(w.copy_idnos.join(', ')) + (w.copies > w.copy_idnos.length ? ', ...' : '')); }
		if (w.release_date || w.year) { metaBits.push('Date Issued: ' + esc(w.release_date || w.year)); }
		if (w.developers && w.developers.length) { metaBits.push('Creator: ' + esc(w.developers.join(', '))); }
		if (w.publishers && w.publishers.length) { metaBits.push('Publisher: ' + esc(w.publishers.join(', '))); }
		var akaLine = (w.alt_titles && w.alt_titles.length) ? '<div class="mi-meta">Alternative Title(s): ' + esc(w.alt_titles.join(' / ')) + '</div>' : '';
		var descLine = w.description ? '<div class="mi-meta" style="color:#475569; margin-top:4px;">' + esc(w.description) + '</div>' : '';
		$('#mi-chosen').show().html('<div class="mi-chosen">' + (w.cover ? '<img src="' + esc(w.cover) + '" alt="">' : '') +
			'<div><div class="mi-t" style="font-size:16px;font-weight:600">' + esc(w.title) + '</div>' +
			'<div class="mi-meta">' + metaBits.join(' &middot; ') + '</div>' +
			akaLine + descLine +
			'<div style="margin-top:4px">' + chips(w.common_class_labels, 'mi-cls') + chips(w.owned_platforms, 'mi-lab') + '</div>' +
			'<div style="margin-top:6px"><button type="button" class="mi-link" id="mi-change">Change record</button></div></div></div>');
		$('#mi-change').on('click', resetPick);
		autofillCopyTitle(w.title);
		$('#mi-title').focus().select();
	}

	function chooseExternal(g) {
		if (g.in_catalog) { return chooseExisting(g.in_catalog); }
		if (g.title_in_catalog && !window.confirm('Catalog already has "' + g.title + '".\n\nCreate a separate record anyway?')) { return; }

		if (g.matched_barcode || lastScannedBarcode) { $('#mi-upc').val(g.matched_barcode || lastScannedBarcode); }
		if (g.matched_isbn || g.isbn || lastScannedIsbn) { $('#mi-isbn').val(g.matched_isbn || g.isbn || lastScannedIsbn); }
		if (g.is_isbn) {
			startDraft('manual', g, g.title);
		} else if (g.from_barcode || !g.igdb_id) {
			startDraft('manual', g, g.title);
		} else {
			startDraft('igdb', g, g.title);
		}
	}

	// ---- Draft Work (canonical catalog record created on Save) ---------------
	function startDraft(mode, g, fallbackTitle) {
		W = {mode: mode, igdb_id: mode === 'igdb' && g ? g.igdb_id : null};
		if (g && g.is_isbn) { setBookClasses(); }
		else if (mode === 'igdb') { setAutoClasses(true); }
		else if (!classesTouched) { updateRoleLabelsFromClasses(); }

		var devList = g ? (g.is_isbn ? (g.authors || g.developers || []) : (g.developers || [])) : [];
		var pubList = g ? (g.publishers || []) : [];

		prefill = {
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
					var k = 'id:' + gp.marla_item_id, name = platformsById[gp.marla_item_id] || gp.name;
					if (!seen[k]) { seen[k] = true; plats.push({key: k, label: name, isNew: false}); }
				} else if (gp.name) {
					sugg.push(gp.name);
				}
			});
		}
		draft = {plats: plats, sugg: sugg};
		prefill.platKeys = plats.map(function (p) { return p.key; }).sort();

		$('#mi-w-title').val(prefill.title); $('#mi-w-date').val(prefill.date);
		$('#mi-w-dev').val(prefill.dev); $('#mi-w-pub').val(prefill.pub);
		$('#mi-w-alts').val(prefill.alts); $('#mi-w-desc').val(prefill.desc);

		$('.mi-f').each(function () {
			var k = $(this).data('key');
			var auto = (mode === 'igdb') || (!!g && !!prefill[k] && k !== 'platforms');
			if (k === 'platforms') { auto = mode === 'igdb'; }
			if (k === 'cover') { auto = (prefill.cover !== 'none'); }
			$(this).toggleClass('mi-auto mi-locked', auto);
			$(this).find('.mi-credit').hide().val('');
			$(this).find('input, textarea').not('.mi-credit').prop('readonly', auto);
		});

		renderPlats(); renderSugg(); fillPlatforms();
		if ($('#mi-platform').val() && !$('#mi-sealed').is(':checked')) {
			applyPlatformAutoScaffold($('#mi-platform option:selected').text());
		}

		covers = []; sgdb = []; coverFile = null; $('#mi-cover-file').val('');
		if (g && g.cover_thumb && g.cover_full) {
			var covSrc = g.is_isbn ? 'openlibrary' : (mode === 'igdb' ? 'igdb' : 'none');
			if (covSrc !== 'none') {
				covers.push({source: covSrc, thumb: g.cover_thumb, url: g.cover_full, sgdb_game_id: null, label: g.is_isbn ? 'Open Library' : 'IGDB'});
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
		updateCopyEntityHints([], []);
		$('#mi-chosen, #mi-results').hide();
		$('#mi-work').show();
		setStepNumbers(true);
		autofillCopyTitle(prefill.title);
		if (!prefill.title) { $('#mi-w-title').focus(); }
		else { $('#mi-title').focus().select(); }
	}

	// Edit-pencil + credit toggles on Step 2 fields
	function openField($f) {
		$f.removeClass('mi-locked').find('input, textarea').not('.mi-credit').prop('readonly', false);
		var $t = $f.find('input, textarea').not('.mi-credit').first();
		if ($t.length) { $t.focus(); }
	}
	$('#mi-work').on('click', '.mi-pencil', function (e) { e.preventDefault(); openField($(this).closest('.mi-f')); });
	$('#mi-work').on('click', '.mi-srclink', function (e) {
		e.preventDefault();
		var $f = $(this).closest('.mi-f');
		openField($f);
		$f.find('.mi-credit').toggle().filter(':visible').focus();
	});

	function checkCredit(k) {
		if (!prefill || !W || W.mode !== 'igdb') { return; }
		var $f = $('.mi-f[data-key="' + k + '"]');
		var cur = k === 'platforms' ? draft.plats.map(function (p) { return p.key; }).sort().join(',')
			: (k === 'cover' ? cover.source + ':' + cover.url
			: $.trim($f.find('input, textarea').not('.mi-credit').val()));
		var orig = k === 'platforms' ? prefill.platKeys.join(',')
			: (k === 'cover' ? prefill.cover + ':' + (covers[0] ? covers[0].url : '')
			: $.trim(prefill[k] || ''));
		if (cur !== orig) { $f.find('.mi-credit').show(); }
	}
	$('#mi-w-title, #mi-w-date, #mi-w-dev, #mi-w-pub, #mi-w-alts, #mi-w-desc').on('input change', function () {
		checkCredit($(this).closest('.mi-f').data('key'));
		if (this.id === 'mi-w-title') { autofillCopyTitle($.trim(this.value)); }
	});

	// Platforms editor for new canonical catalog record
	function renderPlats() {
		var $p = $('#mi-w-plats').empty();
		draft.plats.forEach(function (pl) {
			var $chip = $('<span class="mi-pc">').toggleClass('mi-new', !!pl.isNew).text(pl.label);
			var $x = $('<button type="button" title="Remove platform">&times;</button>').on('click', function () {
				draft.plats = draft.plats.filter(function (p) { return p.key !== pl.key; });
				renderPlats(); fillPlatforms(); checkCredit('platforms');
			});
			$p.append($chip.append($x));
		});
	}
	function renderSugg() {
		var $s = $('#mi-w-sug').empty();
		if (draft.sugg.length) { $s.append('<span class="mi-meta">Missing platforms (click to add):</span> '); }
		draft.sugg.forEach(function (name) {
			$s.append($('<button type="button" class="mi-sug">').data('name', name).text('+ ' + name));
		});
	}
	function addPlat(name) {
		name = norm(name);
		if (!name) { return; }
		var match = D.platforms.filter(function (p) { return p.label.toLowerCase() === name.toLowerCase(); })[0];
		var obj = match ? {key: 'id:' + match.item_id, label: match.label, isNew: false} : {key: 'new:' + name, label: name, isNew: true};
		if (!draft.plats.some(function (p) { return p.key === obj.key; })) { draft.plats.push(obj); }
		draft.sugg = draft.sugg.filter(function (s) { return s.toLowerCase() !== name.toLowerCase(); });
		renderPlats(); renderSugg(); fillPlatforms();
		if ($('#mi-platform').val() && !$('#mi-sealed').is(':checked')) {
			applyPlatformAutoScaffold($('#mi-platform option:selected').text());
		}
		checkCredit('platforms');
	}
	$('#mi-w-sug').on('click', '.mi-sug', function () { addPlat($(this).data('name')); });
	$('#mi-w-plat-btn').on('click', function () { addPlat($('#mi-w-plat-add').val()); $('#mi-w-plat-add').val('').focus(); });
	$('#mi-w-plat-add').on('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); addPlat(this.value); this.value = ''; } });

	// ---- Cover art picker ----
	function renderCovers() {
		var $c = $('#mi-covers').empty();
		var list = covers.concat(sgdb);
		list.forEach(function (cv, i) {
			var $el = $('<div class="mi-cover">').append($('<img>').attr('src', cv.thumb), $('<div>').text(cv.label));
			if (i === 0 && cover.source === 'none') {
				cover = {source: cv.source, url: cv.url, sgdb_game_id: cv.sgdb_game_id || null};
				$el.addClass('mi-sel');
			} else if (cover.source === cv.source && cover.url === cv.url) {
				$el.addClass('mi-sel');
			}
			$el.on('click', function () {
				cover = {source: cv.source, url: cv.url, sgdb_game_id: cv.sgdb_game_id || null};
				$('#mi-cover-file').hide(); coverFile = null;
				$('.mi-cover').removeClass('mi-sel'); $el.addClass('mi-sel');
				checkCredit('cover');
			});
			$c.append($el);
		});
		var $up = $('<div class="mi-cover" style="border:1px dashed #cbd5e1; padding:12px 6px;">').text('Upload image');
		if (cover.source === 'upload') { $up.addClass('mi-sel'); }
		$up.on('click', function () {
			cover = {source: 'upload', url: '', sgdb_game_id: null};
			$('.mi-cover').removeClass('mi-sel'); $up.addClass('mi-sel');
			$('#mi-cover-file').show().click();
			checkCredit('cover');
		});
		$c.append($up);
		var $no = $('<div class="mi-cover" style="border:1px dashed #cbd5e1; padding:12px 6px;">').text('No cover');
		if (cover.source === 'none') { $no.addClass('mi-sel'); }
		$no.on('click', function () {
			cover = {source: 'none', url: '', sgdb_game_id: null};
			$('.mi-cover').removeClass('mi-sel'); $no.addClass('mi-sel'); $('#mi-cover-file').hide(); coverFile = null;
			checkCredit('cover');
		});
		$c.append($no);
	}
	$('#mi-cover-file').on('change', function () { coverFile = this.files && this.files[0] ? this.files[0] : null; });
	$('#mi-sgdb-load').on('click', function () {
		if (!W || !W.igdb_id) { return; }
		var $b = $(this).prop('disabled', true).text('Loading...');
		$.getJSON(D.urls.covers, {igdb_id: W.igdb_id, title: $('#mi-w-title').val()}).done(function (r) {
			sgdb = (r.steamgriddb || []).map(function (p) { return {source: 'steamgriddb', thumb: p.thumb, url: p.url, sgdb_game_id: r.sgdb_game_id, label: 'SteamGridDB'}; });
			renderCovers();
			if (sgdb.length) { $('#mi-sgdb span.mi-meta').text('Loaded ' + sgdb.length + ' poster(s) from SteamGridDB.'); $b.hide(); }
			else { $('#mi-sgdb span.mi-meta').text('No SteamGridDB posters found.'); $b.text('Retry').prop('disabled', false); }
		}).fail(function () { $b.text('Retry').prop('disabled', false); });
	});

	// ---- Component Parts Table Builder (A-F) -----------------------------------------
	var scaffoldMode = 'none';
	var lastAutoPlatform = null;

	function makePartRow(code, seqNum, defaultName, role, condVal, locVal, notesVal, md5Val, crcVal) {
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
			highlightDupComponents();
		});

		var $badge = $('<span class="mi-badge-code ' + badgeCls + '">').text(code || 'A');
		var $codeCell = $('<td>').append($('<div style="display:flex;align-items:center;gap:4px;">').append($badge, $codeSel));
		var $seqInp = $('<input type="number" min="1" max="99" class="mi-comp-seq">').val(seqNum || 1);
		$seqInp.on('input change', highlightDupComponents);
		var $seqCell = $('<td style="text-align:center;">').append($seqInp);

		var $nameInp = $('<input type="text" class="mi-comp-name" placeholder="Part name...">').val(defaultName || '');
		var $roleInp = $('<input type="text" class="mi-comp-role" placeholder="Role (e.g. Disc 1)">').val(role || '');
		var $roleWrap = $('<div style="margin-top:4px;">').append($roleInp).toggle((code || 'A') === 'A');
		var $descCell = $('<td>').append($nameInp, $roleWrap);

		var $condSel = $('<select class="mi-comp-cond"><option value="">(Same as Parent)</option></select>');
		D.conditions.forEach(function (c) {
			var o = $('<option>').val(c.item_id).text(c.label);
			if (condVal && parseInt(condVal, 10) === parseInt(c.item_id, 10)) { o.prop('selected', true); }
			$condSel.append(o);
		});
		var $condCell = $('<td>').append($condSel);

		var $locSel = $('<select class="mi-comp-loc"><option value="">(Same as Parent)</option></select>');
		D.locations.forEach(function (l) {
			var o = $('<option>').val(l.location_id).text(locLabel(l));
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
			highlightDupComponents();
			updateCompEmptyHint();
		});
		var $actCell = $('<td>').append($('<div class="mi-comp-actions">').append($detBtn, $rmBtn));

		$tr.append($codeCell, $seqCell, $descCell, $condCell, $locCell, $actCell);
		$tr.data('detailRow', $detailRow);
		return [$tr, $detailRow];
	}

	function highlightDupComponents() {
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
	}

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
	}

	function clearComponents() {
		$('#mi-comp-tbody').empty();
		scaffoldMode = 'none';
		updateCompEmptyHint();
	}

	function applyScaffold(parts, mode) {
		if ($('#mi-sealed').is(':checked')) { return; }
		$('#mi-comp-tbody').empty();
		parts.forEach(function (p) {
			var pair = makePartRow(p.code, p.seq || nextSeqFor(p.code), p.name, p.role || '');
			$('#mi-comp-tbody').append(pair[0], pair[1]);
		});
		scaffoldMode = mode || 'custom';
		highlightDupComponents();
	}

	function applyPlatformAutoScaffold(platLabel) {
		if ($('#mi-sealed').is(':checked')) { return; }
		var n = $('#mi-comp-tbody tr.mi-comp-row').length;
		if (n > 0 && scaffoldMode === 'manual') { return; }
		if (n > 0 && lastAutoPlatform === platLabel) { return; }
		var idnos = getCheckedClassIdnos();
		var isLitOnly = idnos.indexOf('Literature') >= 0 && idnos.indexOf('VG') < 0 && idnos.indexOf('Game') < 0;
		var isHwOnly = (idnos.indexOf('Hardware') >= 0 || idnos.indexOf('Accessory') >= 0 || idnos.indexOf('Tool') >= 0) && idnos.indexOf('Game') < 0;
		if (isLitOnly || isHwOnly) { return; }

		var pl = (platLabel || '').toLowerCase();
		var isCart = /(nes|snes|super nintendo|nintendo 64|n64|game boy|gba|gbc|ds|3ds|genesis|mega drive|atari|master system|vita|switch|game gear|turbografx|neo geo|famicom)/i.test(pl);
		var isDisc = /(playstation|ps1|ps2|ps3|ps4|ps5|xbox|gamecube|wii|dreamcast|saturn|sega cd|psp|pc|mac|dos|cd-i|3do)/i.test(pl);
		if (isCart && !isDisc) {
			applyScaffold([
				{code: 'A', seq: 1, name: 'Game Cartridge', role: 'Game Cartridge'},
				{code: 'B', seq: 1, name: 'Retail Box'},
				{code: 'C', seq: 1, name: 'Instruction Manual'}
			], 'auto');
			lastAutoPlatform = platLabel;
		} else if (isDisc) {
			applyScaffold([
				{code: 'A', seq: 1, name: 'Game Disc', role: 'Game Disc'},
				{code: 'B', seq: 1, name: 'Keep Case / Jewel Case'},
				{code: 'C', seq: 1, name: 'Instruction Manual'}
			], 'auto');
			lastAutoPlatform = platLabel;
		}
	}

	$('#mi-add-comp').on('click', function () {
		var code = $('#mi-comp-tbody tr.mi-comp-row').length === 0 ? 'A' : 'D';
		var pair = makePartRow(code, nextSeqFor(code), '');
		$('#mi-comp-tbody').append(pair[0], pair[1]);
		scaffoldMode = 'manual';
		highlightDupComponents();
		pair[0].find('.mi-comp-name').focus();
	});

	$('#mi-scaffold-cib-disc').on('click', function () {
		applyScaffold([{code: 'A', seq: 1, name: 'Game Disc', role: 'Game Disc'}, {code: 'B', seq: 1, name: 'Keep Case / Jewel Case'}, {code: 'C', seq: 1, name: 'Instruction Manual'}], 'manual');
	});
	$('#mi-scaffold-disc-box').on('click', function () {
		applyScaffold([{code: 'A', seq: 1, name: 'Game Disc', role: 'Game Disc'}, {code: 'B', seq: 1, name: 'Keep Case / Jewel Case'}], 'manual');
	});
	$('#mi-scaffold-loose-disc').on('click', function () {
		applyScaffold([{code: 'A', seq: 1, name: 'Loose Game Disc', role: 'Game Disc'}], 'manual');
	});
	$('#mi-scaffold-cart-box').on('click', function () {
		applyScaffold([{code: 'A', seq: 1, name: 'Game Cartridge', role: 'Game Cartridge'}, {code: 'B', seq: 1, name: 'Retail Box'}], 'manual');
	});
	$('#mi-scaffold-loose-cart').on('click', function () {
		applyScaffold([{code: 'A', seq: 1, name: 'Loose Game Cartridge', role: 'Game Cartridge'}], 'manual');
	});
	$('#mi-scaffold-peripheral').on('click', function () {
		applyScaffold([{code: 'D', seq: 1, name: 'Controller / Peripheral'}, {code: 'B', seq: 1, name: 'Original Packaging / Box'}], 'manual');
	});
	$('#mi-clear-components').on('click', function () { clearComponents(); });

	function serializeComponents() {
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
	}

	// ---- Save & Next Item / Save & Keep Copy Context ----------------------------------
	function runSave(keepCopyContext) {
		var $btn = keepCopyContext ? $('#mi-save-dup') : $('#mi-save');
		var origText = $btn.text();

		if (highlightDupComponents()) {
			showFeedback('mi-err', 'Fix duplicate Component Part Letter + Part # before saving.', true);
			return;
		}

		clearFeedback();
		$('#mi-save, #mi-save-dup').prop('disabled', true);
		$btn.text('Saving...');

		var fd = new FormData(), add = function (k, v) { fd.append(k, v == null ? '' : v); };
		add('csrfToken', D.csrf);

		if (W) {
			add('work_mode', W.mode);
			if (W.mode === 'existing') { add('work_id', W.work_id); }
			else {
				if (W.igdb_id) { add('igdb_id', W.igdb_id); }
				add('w_title', $('#mi-w-title').val()); add('w_date', $('#mi-w-date').val());
				add('w_dev', $('#mi-w-dev').val()); add('w_pub', $('#mi-w-pub').val());
				add('w_alts', $('#mi-w-alts').val()); add('w_desc', $('#mi-w-desc').val());
				draft.plats.forEach(function (p) { fd.append('w_platforms[]', p.key); });
				add('cover_source', cover.source); add('cover_url', cover.url);
				if (cover.sgdb_game_id) { add('sgdb_game_id', cover.sgdb_game_id); }
				if (cover.source === 'upload' && coverFile) { fd.append('cover_file', coverFile); }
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

		if (newLotMode) {
			appendNewLotParams(add);
		} else { add('lot_id', $('#mi-lot').val()); }
		add('idno', $('#mi-idno').val()); add('location_id', $('#mi-location').val());
		add('condition_id', $('#mi-condition').val()); add('tag_status_id', $('#mi-tag-status').val()); add('tagged_id', $('#mi-tagged').val());
		add('condition_notes', $('#mi-cnotes').val());
		$('#mi-classes input:checked').each(function () { fd.append('classification_ids[]', this.value); });
		add('components_json', JSON.stringify(serializeComponents()));
		copyPhotoFiles.forEach(function (file) { fd.append('copy_photos[]', file); });

		$.ajax({url: D.urls.save, type: 'POST', data: fd, processData: false, contentType: false, dataType: 'json'}).done(function (r) {
			if (r.csrf) { D.csrf = r.csrf; }
			if (!r.ok) {
				showFeedback('mi-err', '<b>Could not save:</b><ul>' + (r.errors || []).map(function (e) { return '<li>' + esc(e) + '</li>'; }).join('') + '</ul>', true);
				return;
			}
			var msg = 'Saved <a href="' + esc(r.object.editor_url) + '" target="_blank"><b>' + esc(r.object.idno) + '</b> ' + esc(r.object.title) + '</a>';
			if (r.components && r.components.length) {
				msg += ' + ' + r.components.length + ' part(s) (' + r.components.map(function (c) { return esc(c.code + c.seq); }).join(', ') + ')';
			}
			if (r.work) { msg += (r.work.created ? ' and created catalog entry ' : ' (linked to catalog entry ') + '<a href="' + esc(r.work.editor_url) + '" target="_blank">' + esc(r.work.title) + '</a>' + (r.work.created ? '' : ')'); }
			if (r.warnings && r.warnings.length) { msg += '<br>' + r.warnings.map(esc).join('<br>'); }
			showFeedback('mi-ok', msg, false);

			$('#mi-log-wrap').show();
			var partInfo = (r.components && r.components.length) ? ' [' + r.components.length + ' parts]' : '';
			$('#mi-log').prepend('<li>' + esc(r.object.idno) + ' - ' + esc(r.object.title) + partInfo + '</li>');

			if (r.new_platforms && r.new_platforms.length) {
				r.new_platforms.forEach(function (p) { D.platforms.push(p); platformsById[p.item_id] = p.label; });
				$('#mi-plat-list').html(D.platforms.map(function (p) { return '<option value="' + esc(p.label) + '">'; }).join(''));
			}
			if (r.lot) {
				applyCreatedLot(r);
			}

			clearCopyPhotos();
			$('#mi-serial, #mi-upc, #mi-isbn').val('');
			updateDetailsBadge();
			if (!keepCopyContext) {
				W = null; draft = {plats: [], sugg: []}; prefill = null; coverFile = null;
				cover = {source: 'none', url: '', sgdb_game_id: null};
				lastScannedBarcode = null; lastScannedIsbn = null; lastScannedPlatform = null;
				$('#mi-q, #mi-title, #mi-edition, #mi-cnotes, #mi-copy-pub, #mi-copy-dev, #mi-mpn, #mi-provenance, #mi-copy-desc, #mi-copy-date').val('');
				$('#mi-region').val(''); $('#mi-languages input').prop('checked', false);
				$('#mi-sealed').prop('checked', false).trigger('change');
				$('#mi-title').removeData('autofilled');
				$('#mi-results, #mi-chosen, #mi-work').hide();
				setStepNumbers(false);
				clearComponents();
				classesTouched = false;
				$('#mi-classes input').prop('checked', false);
				updateRoleLabelsFromClasses();
				fillPlatforms();
				updateDetailsBadge();
				updateCopyEntityHints([], []);
				$('#mi-idno').val(r.next_idno || ''); $('#mi-idno-msg').text('');
				$('#mi-q').focus();
			} else {
				// Keep canonical catalog link, platform, classifications, components scaffold, region, languages, and lot/shelf for identical items!
				if (W && W.mode !== 'existing' && r.work) {
					W = {mode: 'existing', work_id: r.work.id, platformIds: []};
					$('#mi-work').hide(); setStepNumbers(false);
					$('#mi-chosen').show().html('<div class="mi-chosen"><div>' +
						'<div class="mi-t" style="font-size:15px;font-weight:600">' + esc(r.work.title || $.trim($('#mi-title').val()) || 'Linked Catalog Record') + '</div>' +
						'<div class="mi-meta">Linked to catalog #' + esc(String(r.work.id)) + ' (ready for next copy).</div>' +
						'<div style="margin-top:6px"><button type="button" class="mi-link" id="mi-change">Change record</button></div></div></div>');
					$('#mi-change').on('click', resetPick);
				}
				$('#mi-cnotes').val($('#mi-sealed').is(':checked') ? 'Factory Sealed' : '');
				$('#mi-idno').val(r.next_idno || ''); $('#mi-idno-msg').text('');
				$('#mi-title').focus().select();
			}
		}).fail(function () {
			showFeedback('mi-err', 'No reply from the server. Search Find &gt; Objects for ' + esc($('#mi-idno').val()) + ' before retrying.', true);
		}).always(function () {
			$('#mi-save, #mi-save-dup').prop('disabled', false);
			$btn.text(origText);
		});
	}

	$('#mi-save').on('click', function () { runSave(false); });
	$('#mi-save-dup').on('click', function () { runSave(true); });
	$('#mi-q').focus();
});
</script>
