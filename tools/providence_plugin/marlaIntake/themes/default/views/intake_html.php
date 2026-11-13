<?php
/**
 * MARLA Intake form. One screen per item: find the game (catalog + IGDB in one search),
 * check or correct the Work (every field editable, each with an optional credit), describe
 * this copy, shelve it, save. Lot, shelf and condition stay filled in between saves.
 */
$data = $this->getVar('data');
?>
<style>
	/* CollectiveAccess forces box-sizing: content-box !important on every element; everything below assumes border-box. */
	.mi, .mi *, .mi *::before, .mi *::after { box-sizing: border-box !important; }
	.mi { max-width: 980px; font-size: 13px; color: #1e293b; }
	.mi h1 { font-size: 20px; margin: 4px 0 2px; }
	.mi .mi-sub { color: #64748b; margin-bottom: 14px; }
	.mi section { background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 14px 16px; margin-bottom: 12px; }
	.mi section h2 { font-size: 14px; margin: 0 0 10px; color: #990000; }
	.mi label { display: block; font-weight: 600; margin: 8px 0 3px; }
	.mi .mi-hint { font-weight: 400; color: #64748b; }
	.mi label.mi-split, .mi .mi-f > label { display: flex; justify-content: space-between; align-items: baseline; gap: 8px; }
	.mi label, .mi .mi-link { line-height: 18px; }
	.mi input[type=text], .mi select { height: 32px; }
	.mi textarea { height: auto; }
	.mi input[type=text], .mi select, .mi textarea { width: 100%; box-sizing: border-box; padding: 6px 8px; border: 1px solid #cbd5e1; border-radius: 5px; font-size: 13px; }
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
	.mi .mi-chosen { display: flex; gap: 12px; align-items: flex-start; }
	.mi .mi-chosen img { width: 90px; border-radius: 4px; }
	.mi .mi-covers { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 8px; }
	.mi .mi-cover { width: 92px; cursor: pointer; border: 3px solid transparent; border-radius: 5px; text-align: center; font-size: 11px; color: #64748b; }
	.mi .mi-cover img { width: 100%; border-radius: 3px; display: block; }
	.mi .mi-cover.mi-sel { border-color: #990000; }
	.mi .mi-btn { background: #990000; color: #fff; border: 0; border-radius: 5px; padding: 9px 18px; font-size: 14px; font-weight: 600; cursor: pointer; }
	.mi .mi-btn[disabled] { opacity: .5; cursor: default; }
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
	.mi #mi-newlot-flag { height: 32px; line-height: 32px; color: #475569; font-size: 12px; }
	.mi-comp-table { width: 100%; border-collapse: collapse; margin-top: 8px; font-size: 12px; background: #fff; border: 1px solid #e2e8f0; border-radius: 6px; }
	.mi-comp-table th { background: #f8fafc; border-bottom: 2px solid #e2e8f0; padding: 7px 8px; text-align: left; font-weight: 600; color: #475569; font-size: 11px; }
	.mi-comp-table td { border-bottom: 1px solid #f1f5f9; padding: 6px 8px; vertical-align: middle; }
	.mi-comp-table input, .mi-comp-table select { font-size: 12px; height: 30px; padding: 3px 6px; }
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
	@media (max-width: 700px) { .mi .mi-compact { grid-template-columns: 1fr; } .mi .mi-newlot .mi-nl1, .mi .mi-newlot .mi-nl2 { grid-template-columns: 1fr; } }
</style>

<div class="mi">
	<h1>MARLA Intake</h1>
	<div class="mi-sub">Search for the game, correct anything that is wrong, describe this copy, and save. Lot, shelf and condition stay filled in for the next item.</div>
	<div id="mi-msg"></div>

	<section>
		<h2>1. Which work is this?</h2>
		<input type="text" id="mi-q" autocomplete="off" placeholder="Type title, scan barcode, or enter ID (e.g. igdb:1020)...">
		<div id="mi-status" class="mi-meta"></div>
		<div id="mi-results" class="mi-results" style="display:none"></div>
		<div id="mi-chosen" style="display:none; margin-top:10px"></div>
	</section>

	<section id="mi-work" style="display:none">
		<div class="mi-draft-head">
			<h2>2. The Work <span class="mi-hint" id="mi-work-note"></span></h2>
			<button type="button" class="mi-link" id="mi-change2">Choose a different game</button>
		</div>
		<div class="mi-sub" style="margin:0 0 4px">Nothing is saved until you press Save. Change anything that is wrong; if the change came from somewhere else, say where in the yellow box.</div>

		<div class="mi-grid">
			<div class="mi-f" data-key="title">
				<label for="mi-w-title"><span>Title</span> <a href="#" class="mi-link mi-srclink">+ source</a></label>
				<div class="mi-ctl"><input type="text" id="mi-w-title"><a href="#" class="mi-link mi-pencil" title="Edit this" aria-label="Edit this">&#9998;</a></div>
				<input type="text" class="mi-credit" id="mi-c-title" placeholder="Where did this come from?" style="display:none">
			</div>
			<div class="mi-f" data-key="date">
				<label for="mi-w-date"><span>Original release date</span> <a href="#" class="mi-link mi-srclink">+ source</a></label>
				<div class="mi-ctl"><input type="text" id="mi-w-date" placeholder="e.g. 2016-02-26 or 2016"><a href="#" class="mi-link mi-pencil" title="Edit this" aria-label="Edit this">&#9998;</a></div>
				<input type="text" class="mi-credit" id="mi-c-date" placeholder="Where did this come from?" style="display:none">
			</div>
			<div class="mi-f" data-key="dev">
				<label for="mi-w-dev"><span>Developer(s) <span class="mi-hint">(original or co-developers)</span></span> <a href="#" class="mi-link mi-srclink">+ source</a></label>
				<div class="mi-ctl"><input type="text" id="mi-w-dev" list="mi-entity-list" placeholder="e.g. Nintendo, HAL Laboratory (comma-separated)"><a href="#" class="mi-link mi-pencil" title="Edit this" aria-label="Edit this">&#9998;</a></div>
				<input type="text" class="mi-credit" id="mi-c-dev" placeholder="Where did this come from?" style="display:none">
			</div>
			<div class="mi-f" data-key="pub">
				<label for="mi-w-pub"><span>Publisher(s) <span class="mi-hint">(original or co-publishers)</span></span> <a href="#" class="mi-link mi-srclink">+ source</a></label>
				<div class="mi-ctl"><input type="text" id="mi-w-pub" list="mi-entity-list" placeholder="e.g. Sega, Nintendo (comma-separated)"><a href="#" class="mi-link mi-pencil" title="Edit this" aria-label="Edit this">&#9998;</a></div>
				<input type="text" class="mi-credit" id="mi-c-pub" placeholder="Where did this come from?" style="display:none">
			</div>
		</div>

		<div class="mi-f" data-key="alts">
			<label for="mi-w-alts"><span>Alternate titles <span class="mi-hint">(one per line; other-language and shortened titles help searching)</span></span> <a href="#" class="mi-link mi-srclink">+ source</a></label>
			<div class="mi-ctl mi-ctl-ta"><textarea id="mi-w-alts" rows="2"></textarea><a href="#" class="mi-link mi-pencil" title="Edit this" aria-label="Edit this">&#9998;</a></div>
			<input type="text" class="mi-credit" id="mi-c-alts" placeholder="Where did this come from?" style="display:none">
		</div>

		<div class="mi-f" data-key="desc">
			<label for="mi-w-desc"><span>Description</span> <a href="#" class="mi-link mi-srclink">+ source</a></label>
			<div class="mi-ctl mi-ctl-ta"><textarea id="mi-w-desc" rows="5"></textarea><a href="#" class="mi-link mi-pencil" title="Edit this" aria-label="Edit this">&#9998;</a></div>
			<input type="text" class="mi-credit" id="mi-c-desc" placeholder="Where did this come from?" style="display:none">
		</div>

		<div class="mi-f" data-key="platforms">
			<label><span>Released on <span class="mi-hint">(every platform this game came out on, not just your copy)</span></span> <a href="#" class="mi-link mi-srclink">+ source</a></label>
			<div class="mi-ctl mi-ctl-box"><div id="mi-w-plats" class="mi-chips"></div><a href="#" class="mi-link mi-pencil" title="Edit this" aria-label="Edit this">&#9998;</a></div>
			<div id="mi-w-sug" class="mi-chips" style="margin-top:4px"></div>
			<div class="mi-addplat">
				<input type="text" id="mi-w-plat-add" list="mi-plat-list" placeholder="Add a platform..." autocomplete="off">
				<button type="button" class="mi-btn2" id="mi-w-plat-btn">Add</button>
			</div>
			<datalist id="mi-plat-list"></datalist>
			<input type="text" class="mi-credit" id="mi-c-platforms" placeholder="Where did this come from?" style="display:none">
		</div>

		<div class="mi-f" data-key="cover">
			<label><span>Cover art <span class="mi-hint">(shown on the public catalog)</span></span> <a href="#" class="mi-link mi-srclink">+ source</a></label>
			<div class="mi-ctl mi-ctl-box"><div id="mi-covers" class="mi-covers"></div><a href="#" class="mi-link mi-pencil" title="Edit this" aria-label="Edit this">&#9998;</a></div>
			<div style="margin-top:6px">
				<button type="button" class="mi-link" id="mi-sgdb-load">Show SteamGridDB posters</button>
				<span id="mi-sgdb-match" style="display:none"> &middot; matched game: <select id="mi-sgdb-game" style="width:auto"></select></span>
			</div>
			<div id="mi-sgdb" class="mi-covers"></div>
			<input type="file" id="mi-cover-file" accept="image/jpeg,image/png,image/gif,image/webp" style="display:none">
			<input type="text" class="mi-credit" id="mi-c-cover" placeholder="Where is this image from?" style="display:none">
		</div>
	</section>

	<section>
		<h2><span id="mi-n3">2</span>. This copy</h2>
		<div class="mi-grid">
			<div>
				<label for="mi-title">Display Title</label>
				<input type="text" id="mi-title" placeholder="Romanized Regional Title">
			</div>
			<div>
				<label for="mi-platform">Platform of this copy</label>
				<select id="mi-platform"></select>
			</div>
			<div>
				<label for="mi-edition">Edition / variant</label>
				<input type="text" id="mi-edition" placeholder="e.g. Greatest Hits, Black Label">
			</div>
		</div>
		<div class="mi-grid" style="margin-top:8px">
			<div>
				<label for="mi-copy-pub" class="mi-split">
					<span>Publisher(s) of this copy <span class="mi-hint">(e.g. regional publisher, distributor)</span></span>
					<button type="button" class="mi-link" id="mi-copy-pub-inherit">same as Work</button>
				</label>
				<input type="text" id="mi-copy-pub" list="mi-entity-list" placeholder="Leave blank to inherit from Work (or enter regional publisher)">
			</div>
			<div>
				<label for="mi-copy-dev" class="mi-split">
					<span>Developer / Port Studio of this copy <span class="mi-hint">(optional)</span></span>
					<button type="button" class="mi-link" id="mi-copy-dev-inherit">same as Work</button>
				</label>
				<input type="text" id="mi-copy-dev" list="mi-entity-list" placeholder="Leave blank to inherit from Work (or enter port studio)">
			</div>
		</div>
		<div class="mi-grid" style="margin-top:8px">
			<div>
				<label for="mi-upc">UPC</label>
				<input type="text" id="mi-upc" autocomplete="off">
			</div>
			<div>
				<label for="mi-isbn">ISBN</label>
				<input type="text" id="mi-isbn" autocomplete="off">
			</div>
		</div>
		<label style="margin-top:8px">Classification</label>
		<div id="mi-classes" class="mi-checks"></div>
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
				<div><label for="mi-nl-name">Lot name / description</label><input type="text" id="mi-nl-name" placeholder="e.g. Jane Smith donation"></div>
				<div><label for="mi-nl-type">Arrived as</label><select id="mi-nl-type"></select></div>
			</div>
			<div class="mi-grid mi-nl2">
				<div><label for="mi-nl-donor">Donor (optional)</label><span class="mi-ta"><input type="text" id="mi-nl-donor" autocomplete="off" placeholder="Start typing to pick an existing donor, or enter a new one"><div id="mi-donor-sug" class="mi-tasug" style="display:none"></div></span></div>
				<div><label for="mi-nl-donor-type">Donor is</label><select id="mi-nl-donor-type"></select></div>
			</div>
			<div class="mi-meta" id="mi-nl-donor-msg"></div>
			<div class="mi-meta" id="mi-nl-idno-msg"></div>
			<div class="mi-meta">The lot is created when you save the item. The batch number is filled in automatically; change it only to use a different number. The deed of gift and other details can be added later in Providence.</div>
		</div>
		<div class="mi-compact">
			<div><label for="mi-cnotes">Initial Condition Report</label><input type="text" id="mi-cnotes"></div>
			<div><label for="mi-tagged">Labeled</label><select id="mi-tagged"></select></div>
			<div><label for="mi-tag-status">Label Notes</label><select id="mi-tag-status"></select></div>
		</div>
	</section>

	<section id="mi-comp-sec">
		<div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px; gap:12px;">
			<h2 style="margin:0; white-space:nowrap;"><span id="mi-n-comp">4</span>. Component Parts Breakdown (A–F)</h2>
			<div style="display:flex; gap:6px; align-items:center; flex-shrink:0;">
				<span class="mi-meta" style="font-size:11px; margin-right:2px;">Presets:</span>
				<button type="button" class="mi-btn2" id="mi-scaffold-cib-disc" style="padding:3px 8px; font-size:11px; white-space:nowrap;" title="Complete in Box Disc (Disc + Box/Case + Manual)">CiB Disc</button>
				<button type="button" class="mi-btn2" id="mi-scaffold-disc-box" style="padding:3px 8px; font-size:11px; white-space:nowrap;" title="Disc in Box/Case">Disc + Box</button>
				<button type="button" class="mi-btn2" id="mi-scaffold-loose-disc" style="padding:3px 8px; font-size:11px; white-space:nowrap;" title="Loose Disc">Loose Disc</button>
				<span style="color:#cbd5e1; font-size:12px; margin:0 2px;">|</span>
				<button type="button" class="mi-btn2" id="mi-scaffold-cart-box" style="padding:3px 8px; font-size:11px; white-space:nowrap;" title="Cartridge in Box">Cart + Box</button>
				<button type="button" class="mi-btn2" id="mi-scaffold-loose-cart" style="padding:3px 8px; font-size:11px; white-space:nowrap;" title="Loose Cartridge">Loose Cart</button>
				<button type="button" class="mi-link" id="mi-clear-components" style="margin-left:4px; font-size:11px;" title="Clear all components (Flat record)">Clear</button>
			</div>
		</div>
		<div class="mi-meta" style="margin-bottom:8px;">
			Each part receives an official tripartite accession sub-number (e.g. <code>2024.12.3A1</code>, <code>2024.12.3B1</code>) and can override shelf location and condition. Primary Media parts (A) confer software IP justification.
		</div>

		<table class="mi-comp-table" id="mi-comp-table">
			<thead>
				<tr>
					<th style="width:105px">Part Letter</th>
					<th style="width:52px; text-align:center;" title="Component number within this part letter (e.g. 1 for Disc 1, 2 for Disc 2)">Part #</th>
					<th>Component Name</th>
					<th style="width:160px">Media Role / Sanni Dump</th>
					<th style="width:160px">Shelf Location</th>
					<th style="width:110px">Condition</th>
					<th style="width:70px">Actions</th>
				</tr>
			</thead>
			<tbody id="mi-comp-tbody">
			</tbody>
		</table>

		<div style="margin-top:10px; display:flex; justify-content:space-between; align-items:center;">
			<div style="display:flex; gap:8px; align-items:center;">
				<button type="button" class="mi-btn2" id="mi-add-comp-btn">+ Add Component Part</button>
				<span class="mi-meta" id="mi-comp-summary">0 components</span>
			</div>
		</div>
	</section>

	<button type="button" class="mi-btn" id="mi-save">Save and start the next item</button>
	<span class="mi-meta" style="margin-left:10px">Parent and all child components will be saved in one atomic transaction.</span>

	<section id="mi-log-box" style="display:none; margin-top:14px">
		<h2>Saved this session</h2>
		<ul id="mi-log" class="mi-log"></ul>
	</section>
</div>

<script>
(function ($) {
	var D = <?= json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
	var csrf = D.csrf;
	var newLotMode = false;
	function padYear(y) { y = $.trim(y); return /^[0-9]{1,4}$/.test(y) ? ('0000' + y).slice(-4) : y; }	// 404 -> 0404
	var STICKY = ['mi-lot', 'mi-location', 'mi-condition', 'mi-tag-status', 'mi-tagged'];
	var W = null;				// {mode: existing|igdb|manual, work_id, igdb_id, platformIds}
	var draft = {plats: [], sugg: []};	// platform chips [{key, label, isNew}] and IGDB platforms MARLA has no term for
	var prefill = null;			// what the draft was filled with, to notice edits
	var cover = {source: 'none', url: '', sgdb_game_id: null};
	var coverFile = null, coverObjectUrl = null;
	var platformsById = {}, platformByName = {};
	function registerPlatform(p) {
		platformsById[p.item_id] = p.label;
		platformByName[p.label.toLowerCase()] = p; platformByName[p.idno.toLowerCase()] = p;
		$('#mi-plat-list').append($('<option>').val(p.label));
	}
	D.platforms.forEach(registerPlatform);

	var $entList = $('<datalist id="mi-entity-list"></datalist>');
	(D.entities || []).forEach(function (e) { $entList.append($('<option>').val(e.name)); });
	$('body').append($entList);

	$('#mi-copy-pub-inherit').on('click', function (e) { e.preventDefault(); $('#mi-copy-pub').val($('#mi-w-pub').val()); });
	$('#mi-copy-dev-inherit').on('click', function (e) { e.preventDefault(); $('#mi-copy-dev').val($('#mi-w-dev').val()); });

	function esc(s) { return $('<div>').text(s == null ? '' : String(s)).html(); }
	function norm(s) { return $.trim(String(s == null ? '' : s).replace(/\s+/g, ' ')); }
	function store(k, v) { try { localStorage.setItem('marlaIntake.' + k, v); } catch (e) {} }
	function load(k) { try { return localStorage.getItem('marlaIntake.' + k); } catch (e) { return null; } }

	function fill(id, items, value, label, blank) {
		var $s = $('#' + id).empty();
		if (blank) { $s.append($('<option value="">').text(blank)); }
		items.forEach(function (i) { $s.append($('<option>').val(i[value]).text(label(i))); });
	}
	function lotLabel(l) {
		var name = l.name ? l.name.replace(/^Accession Lot [0-9.]+ ?/, '') : '';
		if (l.donors && name.toLowerCase().indexOf(l.donors.toLowerCase()) < 0) { name = (name ? name + ' \u00b7 ' : '') + l.donors; }	// the donor, unless the name already says it
		return l.idno_stub + (name ? ' - ' + name : '');
	}
	fill('mi-lot', D.lots, 'lot_id', lotLabel, 'Choose the lot / donation batch...');
	fill('mi-nl-type', D.lot_types, 'idno', function (t) { return t.label; });
	fill('mi-nl-donor-type', D.donor_types, 'idno', function (t) { return t.label; });
	$('#mi-nl-year').val(D.lot_year); $('#mi-nl-batch').val(D.next_batch);
	fill('mi-location', D.locations, 'location_id', function (l) { return l.idno + (l.name && l.name !== l.idno ? ' - ' + l.name : ''); }, 'Not shelved yet');
	fill('mi-condition', D.conditions, 'item_id', function (c) { return c.label; });
	fill('mi-tag-status', D.tag_statuses, 'item_id', function (c) { return c.label; }, 'None');
	fill('mi-tagged', D.yes_no, 'item_id', function (c) { return c.label; });
	// Shown as vertical groups so related boxes sit together; a term not listed lands in Other.
	var CLASS_GROUPS = [
		['Media', ['Game', 'VG', 'BG', 'TTRPG', 'Literature', 'Film', 'Music']],
		['Hardware', ['Hardware', 'Platform', 'Accessory', 'Parts', 'Dedicated Mini']],
		['Extras', ['Supplemental', 'Ephemera', 'Merchandise', 'Toy', 'Tool']],
		['Status', ['Release', 'Bootleg', 'Reproduction', 'Student Work']]
	];
	var grouped = {};
	CLASS_GROUPS.forEach(function (g) { g[1].forEach(function (idno) { grouped[idno] = true; }); });
	var groups = CLASS_GROUPS.map(function (g) {
		return [g[0], D.classifications.filter(function (c) { return g[1].indexOf(c.idno) >= 0; })
			.sort(function (a, b) { return g[1].indexOf(a.idno) - g[1].indexOf(b.idno); })];
	});
	groups.push(['Other', D.classifications.filter(function (c) { return !grouped[c.idno]; })]);
	groups.forEach(function (g) {
		if (!g[1].length) { return; }
		var $g = $('<div class="mi-cgroup">').append($('<h4>').text(g[0])).appendTo('#mi-classes');
		g[1].forEach(function (c) {
			$g.append($('<label>').append($('<input type="checkbox">').val(c.item_id), ' ', esc(c.label)));
		});
	});
	$('#mi-condition').val((D.conditions.filter(function (c) { return c.idno === 'untested'; })[0] || {}).item_id);
	$('#mi-tagged').val((D.yes_no.filter(function (c) { return c.idno === '2_no'; })[0] || {}).item_id);
	STICKY.forEach(function (id) { var v = load(id); if (v !== null && $('#' + id + ' option[value="' + v + '"]').length) { $('#' + id).val(v); } });
	STICKY.forEach(function (id) { $('#' + id).on('change', function () { store(id, $(this).val()); }); });

	// Classification is what the student fills in; the item's record type follows from it
	// on the server. Picking an IGDB game ticks the usual three, unless the student has
	// already changed the boxes themselves.
	var AUTO_CLASSES = ['Game', 'VG', 'Release'];
	var autoIds = D.classifications.filter(function (c) { return AUTO_CLASSES.indexOf(c.idno) >= 0; }).map(function (c) { return parseInt(c.item_id, 10); });
	var BOOK_CLASSES = ['Literature', 'Release'];
	var bookIds = D.classifications.filter(function (c) { return BOOK_CLASSES.indexOf(c.idno) >= 0; }).map(function (c) { return parseInt(c.item_id, 10); });
	var classesTouched = false;
	function setAutoClasses(on) {
		if (classesTouched) { return; }
		$('#mi-classes input').each(function () { this.checked = on && autoIds.indexOf(parseInt(this.value, 10)) >= 0; });
	}
	function setBookClasses() {
		if (classesTouched) { return; }
		$('#mi-classes input').each(function () { this.checked = bookIds.indexOf(parseInt(this.value, 10)) >= 0; });
	}
	$('#mi-classes').on('change', 'input', function () { classesTouched = true; });	// only people fire change events

	function nextIdno() {
		if (newLotMode) {	// a lot being created is empty, so this item is its first
			var y = padYear($('#mi-nl-year').val()), b = $.trim($('#mi-nl-batch').val());
			$('#mi-idno').val(/^[0-9]+$/.test(y) && /^[0-9]+$/.test(b) ? y + '.' + b + '.1' : '');
			$('#mi-newlot-no').text(/^[0-9]+$/.test(y) && /^[0-9]+$/.test(b) ? y + '.' + b : '');
			$('#mi-idno-msg').text('');
			return;
		}
		var lot = $('#mi-lot').val();
		if (!lot) { $('#mi-idno').val(''); $('#mi-idno-msg').text(''); return; }
		$.getJSON(D.urls.next_idno, {lot_id: lot}, function (r) { $('#mi-idno').val(r.idno || ''); $('#mi-idno-msg').text(''); });
	}
	nextIdno();
	$('#mi-lot').on('change', nextIdno);

	// Live check of the accession number, as for the lot number: well formed, in the chosen lot, not already used.
	var idnoTimer = null, idnoSeq = 0;
	function idnoSay(t, color) { $('#mi-idno-msg').text(t).css('color', color || ''); }
	function lotPrefix() {
		if (newLotMode) {
			var y = padYear($('#mi-nl-year').val()), b = $.trim($('#mi-nl-batch').val());
			return /^[0-9]+$/.test(y) && /^[0-9]+$/.test(b) ? y + '.' + b : '';
		}
		var t = $('#mi-lot option:selected').text();
		return $('#mi-lot').val() ? t.split(' - ')[0] : '';
	}
	function checkIdno() {
		clearTimeout(idnoTimer);
		var v = $.trim($('#mi-idno').val());
		if (!v) { idnoSay(''); return; }
		var pre = lotPrefix();
		if (pre && v.indexOf(pre + '.') !== 0) { idnoSay('Not in lot ' + pre + ': it should start with ' + pre + '.', '#b91c1c'); return; }
		idnoTimer = setTimeout(function () {
			var mine = ++idnoSeq;
			$.getJSON(D.urls.idno_exists, {idno: v}, function (r) {
				if (mine !== idnoSeq) { return; }
				if (!r.valid) { idnoSay('Use the form YEAR.LOT.ITEM, e.g. 2024.12.3', '#b91c1c'); }
				else if (r.taken) { idnoSay(v + ' is already used', '#b91c1c'); }
				else { idnoSay(v + ' is free', '#15803d'); }
			});
		}, 250);
	}
	$('#mi-idno').on('input', checkIdno);

	// ---- New lot, without leaving the screen -----------------------------------------
	// Donors: existing ones are suggested as you type (name and type); picking one sets the type. Anything
	// else typed is created on Save.
	var donorTypeLabel = {}; D.donor_types.forEach(function (t) { donorTypeLabel[t.idno] = t.label; });
	var donorMatches = [], donorActive = -1;
	function showDonorSug() {
		var v = norm($('#mi-nl-donor').val()).toLowerCase(), $s = $('#mi-donor-sug').empty();
		donorMatches = !v ? [] : D.donors.filter(function (d) { return d.name.toLowerCase().indexOf(v) >= 0; })
			.sort(function (a, b) { return (b.name.toLowerCase().indexOf(v) === 0) - (a.name.toLowerCase().indexOf(v) === 0) || a.name.localeCompare(b.name); }).slice(0, 8);
		donorActive = -1;
		donorMatches.forEach(function (d, i) {
			$s.append($('<div>').attr('data-i', i).append($('<span>').text(d.name), $('<small>').text(donorTypeLabel[d.type] || d.type)));
		});
		$s.toggle(donorMatches.length > 0);
	}
	function pickDonor(d) {
		$('#mi-nl-donor').val(d.name); $('#mi-nl-donor-type').val(d.type);
		$('#mi-donor-sug').hide(); donorHint();
	}
	function donorHint() {
		var v = norm($('#mi-nl-donor').val()), $m = $('#mi-nl-donor-msg');
		if (!v) { $m.text(''); return; }
		var type = $('#mi-nl-donor-type').val(), typeText = $('#mi-nl-donor-type option:selected').text();
		var same = D.donors.filter(function (d) { return d.name.toLowerCase() === v.toLowerCase(); });
		if (same.some(function (d) { return d.type === type; })) { $m.text('Existing donor: ' + typeText).css('color', '#15803d'); }
		else { $m.text('New donor: will be created as ' + typeText.toLowerCase()).css('color', '#64748b'); }
	}
	$('#mi-nl-donor').on('input', function () {
		var v = norm(this.value).toLowerCase();
		var hit = D.donors.filter(function (d) { return d.name.toLowerCase() === v; });
		if (hit.length && !hit.some(function (d) { return d.type === $('#mi-nl-donor-type').val(); })) { $('#mi-nl-donor-type').val(hit[0].type); }	// an exact existing name brings its own type
		showDonorSug(); donorHint();
	}).on('keydown', function (e) {
		var $items = $('#mi-donor-sug div');
		if (!$items.length || !$('#mi-donor-sug').is(':visible')) { return; }
		if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
			e.preventDefault();
			donorActive = (donorActive + (e.key === 'ArrowDown' ? 1 : -1) + $items.length) % $items.length;
			$items.removeClass('mi-act').eq(donorActive).addClass('mi-act');
		} else if (e.key === 'Enter' && donorActive >= 0) { e.preventDefault(); pickDonor(donorMatches[donorActive]); }
		else if (e.key === 'Escape') { $('#mi-donor-sug').hide(); }
	}).on('blur', function () { setTimeout(function () { $('#mi-donor-sug').hide(); }, 150); donorHint(); })
	  .on('focus', showDonorSug);
	$('#mi-donor-sug').on('mousedown', 'div', function (e) { e.preventDefault(); pickDonor(donorMatches[$(this).data('i')]); });
	$('#mi-nl-donor-type').on('change', donorHint);

	// "+ new lot" swaps the lot choice for the new lot's fields; the lot is created by Save, with the item.
	function setNewLot(on) {
		newLotMode = on;
		$('#mi-lot').toggle(!on); $('#mi-newlot-flag').toggle(on); $('#mi-newlot').toggle(on);
		$('#mi-newlot-link').text(on ? 'use an existing lot' : '+ new lot');
		if (on) { suggestBatch(); $('#mi-nl-name').focus(); }
		nextIdno();
	}
	$('#mi-newlot-link').on('click', function () { setNewLot(!newLotMode); });
	// Same behaviour as the Lot screen: the batch follows the year automatically until it is edited,
	// emptying it goes back to automatic, and the full number is checked against existing lots.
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
		.on('change blur', function () { this.value = padYear(this.value); suggestBatch(); checkLot(); nextIdno(); });	// shown as four digits once you leave the box
	$('#mi-nl-batch').on('input', function () { batchEdited = true; checkLot(); nextIdno(); })
		.on('change', function () { if (!$.trim(this.value)) { batchEdited = false; suggestBatch(); } });

	// ---- Platform of this copy: the Work's platforms first, then everything else -----
	function releasedForCopy() {
		if (W && W.mode === 'existing') {
			return (W.platformIds || []).filter(function (id) { return platformsById[id]; }).map(function (id) { return {key: 'id:' + id, label: platformsById[id]}; });
		}
		return W ? draft.plats : [];
	}
	function fillPlatforms() {
		var $s = $('#mi-platform'), keep = $s.val();
		$s.empty().append('<option value="">Choose...</option>');
		var released = releasedForCopy(), seen = {};
		if (released.length) {
			var $g = $('<optgroup label="Released on (this game)">');
			released.forEach(function (p) { if (!seen[p.key]) { seen[p.key] = true; $g.append($('<option>').val(p.key).text(p.label)); } });
			$s.append($g);
		}
		var $o = $('<optgroup label="' + (released.length ? 'Other MARLA platforms' : 'MARLA platforms') + '">');
		D.platforms.forEach(function (p) { if (!seen['id:' + p.item_id]) { $o.append($('<option>').val('id:' + p.item_id).text(p.label)); } });
		$s.append($o);
		if (keep && $s.find('option').filter(function () { return this.value === keep; }).length) { $s.val(keep); }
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
	}
	fillPlatforms();
	$('#mi-platform').on('change', function () {
		if (this.value) {
			applyPlatformAutoScaffold($(this).find('option:selected').text());
		}
	});

	// ---- Search: catalog Works, IGDB, UPC, and ISBN together ------------------------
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
			$('#mi-status').text('Barcode detected. Searching catalog and UPC database...');
		} else if (isIsbn) {
			$('#mi-status').text('ISBN detected. Searching catalog and Open Library...');
		} else if (/^(?:igdb:|https?:\/\/.*igdb\.com)/i.test(q)) {
			$('#mi-status').text('Direct IGDB ID/URL detected. Fetching exact record...');
		} else if (/^(?:wikidata:|wd:|Q[0-9]{4,})/i.test(q)) {
			$('#mi-status').text('Wikidata ID detected. Searching catalog...');
		} else {
			$('#mi-status').text('Searching the catalog and IGDB...');
		}
		timer = setTimeout(function () { search(q); }, 400);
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
				var extraBadges = '';
				if (w.matched_barcode) { extraBadges += '<span class="mi-chip mi-on">UPC: ' + esc(w.matched_barcode) + '</span>'; }
				if (w.matched_copy_idno) { extraBadges += '<span class="mi-chip mi-lab">Copy: ' + esc(w.matched_copy_idno) + '</span>'; }
				$r.append(card(w.cover, w.title, meta, aka + '<div>' + extraBadges + chips(w.owned_platforms, 'mi-lab') + '</div>').on('click keydown', act(function () { chooseExisting(w); })));
			});
		}
		var fresh = r.igdb.filter(function (g) { return !(g.in_catalog && localIds[g.in_catalog.occurrence_id]); });
		if (fresh.length) {
			$r.append('<div class="mi-group">From External Sources (creates a new Work unless marked In MARLA)</div>');
			fresh.forEach(function (g) {
				var meta = esc(g.year || 'year unknown') + (g.developers && g.developers.length ? ' &middot; ' + esc(g.developers[0]) : '');
				var badge = '';
				if (g.badge && !g.matched_barcode && !g.matched_isbn) { badge += '<span class="mi-chip mi-warn">' + esc(g.badge) + '</span>'; }
				if (g.matched_barcode) { badge += '<span class="mi-chip mi-on">UPC: ' + esc(g.matched_barcode) + '</span>'; }
				if (g.matched_isbn) { badge += '<span class="mi-chip mi-on">ISBN: ' + esc(g.matched_isbn) + '</span>'; }
				if (g.game_type_label) { badge += '<span class="mi-chip mi-warn">' + esc(g.game_type_label) + '</span>'; }
				if (g.in_catalog) { badge += '<span class="mi-chip mi-lab">In MARLA as ' + esc(g.in_catalog.title) + '</span>'; }
				if (g.title_in_catalog) { badge += '<span class="mi-chip mi-warn">A Work with this title is already in the catalog: use it unless this is a different game</span>'; }
				var prodTitle = g.barcode_product_title ? '<div class="mi-meta" style="font-size:11px;color:#0284c7">Product: ' + esc(g.barcode_product_title) + '</div>' : '';
				var plats = (g.platforms || []).map(function (p) { return '<span class="mi-chip">' + esc(p.name) + '</span>'; }).join('');
				$r.append(card(g.cover_thumb, g.title, meta, prodTitle + '<div>' + badge + plats + '</div>').on('click keydown', act(function () { chooseExternal(g); })));
			});
		}
		if (!r.local.length && !fresh.length) { $r.append('<div class="mi-group">No matches for "' + esc(q) + '"</div>'); }
		$r.append(card(null, 'Not on IGDB: enter the Work by hand', 'Start a blank Work titled "' + esc(q) + '" (merch, guides, prototypes, board games...)')
			.on('click keydown', act(function () { chooseManual(q); })));
	}

	function act(fn) { return function (e) { if (e.type === 'click' || e.key === 'Enter') { e.preventDefault(); fn(); } }; }

	function setStepNumbers(draftShown) { $('#mi-n3').text(draftShown ? 3 : 2); $('#mi-n4').text(draftShown ? 4 : 3); }

	function autofillCopyTitle(title) {
		var $t = $('#mi-title');
		if (!$.trim($t.val()) || $t.val() === $t.data('autofilled')) { $t.val(title).data('autofilled', title); }
	}

	function resetPick() {
		W = null; draft = {plats: [], sugg: []}; prefill = null;
		$('#mi-copy-pub, #mi-copy-dev').val('');
		$('#mi-chosen, #mi-work').hide();
		setStepNumbers(false);
		fillPlatforms();
		clearComponents();
		$('#mi-results').show();
		$('#mi-q').focus();
	}
	$('#mi-change2').on('click', resetPick);

	// An existing catalog Work is only linked; its details are edited in the Work editor.
	function chooseExisting(w) {
		W = {mode: 'existing', work_id: w.occurrence_id, platformIds: w.platform_ids || []};
		setAutoClasses(!!w.igdb_id);	// a Work with an IGDB ID is a video game
		if (w.matched_barcode || lastScannedBarcode) {
			$('#mi-upc').val(w.matched_barcode || lastScannedBarcode);
		}
		if (lastScannedIsbn) {
			$('#mi-isbn').val(lastScannedIsbn);
		}
		if (w.publishers && w.publishers.length) {
			$('#mi-copy-pub').val(w.publishers.join(', '));
		} else {
			$('#mi-copy-pub').val('');
		}
		if (w.developers && w.developers.length) {
			$('#mi-copy-dev').val(w.developers.join(', '));
		} else {
			$('#mi-copy-dev').val('');
		}
		$('#mi-work').hide(); setStepNumbers(false);
		fillPlatforms();
		if ($('#mi-platform').val()) {
			applyPlatformAutoScaffold($('#mi-platform option:selected').text());
		}
		$('#mi-results').hide();
		$('#mi-chosen').show().html('<div class="mi-chosen">' + (w.cover ? '<img src="' + esc(w.cover) + '" alt="">' : '') +
			'<div><div class="mi-t" style="font-size:16px;font-weight:600">' + esc(w.title) + '</div>' +
			'<div class="mi-meta">Existing Work' + (w.copies ? ', ' + w.copies + ' in lab: ' : '') + '</div>' + chips(w.owned_platforms, 'mi-lab') +
			'<div class="mi-meta">This copy will be linked to it. To change the Work itself, use its editor after saving.</div>' +
			'<div style="margin-top:6px"><button type="button" class="mi-link" id="mi-change">Choose a different game</button></div></div></div>');
		$('#mi-change').on('click', resetPick);
		autofillCopyTitle(w.title);
		$('#mi-title').focus().select();
	}

	function chooseExternal(g) {
		if (g.in_catalog) { return chooseExisting(g.in_catalog); }	// already catalogued under another title
		if (g.title_in_catalog && !window.confirm('The catalog already has a Work titled "' + g.title + '" (listed at the top).\n\n' +
				'Choose OK only if this copy is a different game that shares the title (e.g. a 2003 game vs the 1993 one). ' +
				'Otherwise press Cancel and pick the catalog Work.')) { return; }

		if (g.matched_barcode || lastScannedBarcode) {
			$('#mi-upc').val(g.matched_barcode || lastScannedBarcode);
		}
		if (g.matched_isbn || g.isbn || lastScannedIsbn) {
			$('#mi-isbn').val(g.matched_isbn || g.isbn || lastScannedIsbn);
		}
		if (g.barcode_platform) {
			lastScannedPlatform = g.barcode_platform;
		}

		if (g.is_isbn) {
			setBookClasses();
			startDraft('manual', g);
		} else {
			setAutoClasses(true);
			startDraft(g.igdb_id ? 'igdb' : 'manual', g);
		}
	}

	function chooseManual(q) {
		setAutoClasses(false);
		if (lastScannedBarcode) {
			$('#mi-upc').val(lastScannedBarcode);
		}
		if (lastScannedIsbn) {
			$('#mi-isbn').val(lastScannedIsbn);
		}
		startDraft('manual', null, q);
	}

	// ---- The draft Work: after an IGDB pre-fill each field is read-only until its own pencil is pressed.
	// Unlocked, the pencil becomes a revert arrow that puts the pre-filled value back and locks it again. ----
	var orig = null;
	var UNDO_ICON = '<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" style="vertical-align:-3px" aria-hidden="true"><path d="M12.5 8c-2.65 0-5.05.99-6.9 2.6L2 7v9h9l-3.62-3.62c1.39-1.16 3.16-1.88 5.12-1.88 3.54 0 6.55 2.31 7.6 5.5l2.37-.78C21.08 11.03 17.15 8 12.5 8z"/></svg>';
	var FIELD_INPUTS = 'input:not([type=file]):not(.mi-credit), textarea';
	function setPencil($f, locked) {
		$f.find('.mi-pencil').html(locked ? '&#9998;' : UNDO_ICON).attr('title', locked ? 'Edit this' : 'Revert to the pre-filled value').attr('aria-label', locked ? 'Edit this' : 'Revert to the pre-filled value');
	}
	function setLocked(on) {
		$('#mi-work').toggleClass('mi-auto', on);
		$('#mi-work .mi-f').each(function () { $(this).toggleClass('mi-locked', on).find(FIELD_INPUTS).prop('readOnly', on); setPencil($(this), on); });
	}
	function revertField(key) {
		switch (key) {
			case 'title': case 'alts': case 'date': case 'dev': case 'pub': case 'desc': $('#mi-w-' + key).val(prefill[key]); break;
			case 'platforms':
				draft.plats = orig.plats.map(function (p) { return $.extend({}, p); }); draft.sugg = orig.sugg.slice();
				renderPlats(); fillPlatforms();
		if ($('#mi-platform').val()) {
			applyPlatformAutoScaffold($('#mi-platform option:selected').text());
		} break;
			case 'cover': showCovers(orig.g); break;
		}
	}
	$('#mi-work').on('click', '.mi-pencil', function (e) {
		e.preventDefault();
		var $f = $(this).closest('.mi-f');
		if ($f.hasClass('mi-locked')) {
			$f.removeClass('mi-locked').find(FIELD_INPUTS).prop('readOnly', false);
			setPencil($f, false);
			$f.find(FIELD_INPUTS).first().focus();
		} else {
			revertField($f.data('key'));
			$f.find('.mi-credit').val('').hide();
			$f.addClass('mi-locked').find(FIELD_INPUTS).prop('readOnly', true);
			setPencil($f, true);
		}
	});

	function startDraft(mode, g, q) {
		W = {mode: mode, igdb_id: g ? (g.igdb_id || '') : ''};
		draft = {plats: [], sugg: []};
		var seen = {};
		if (g && g.platforms) {
			g.platforms.forEach(function (p) {
				if (p.marla_item_id) {
					if (!seen[p.marla_item_id]) { seen[p.marla_item_id] = true; draft.plats.push({key: 'id:' + p.marla_item_id, label: platformsById[p.marla_item_id]}); }
				} else if (!draft.plats.some(function (q) { return q.label.toLowerCase() === norm(p.name).toLowerCase(); })) {
					// IGDB lists it but MARLA's list does not: treated like any other, and added to the list on Save
					draft.plats.push({key: 'new:' + norm(p.name), label: norm(p.name), isNew: true, fromIgdb: true});
				}
			});
		}
		prefill = {
			title: g ? g.title : (q || ''),
			alts: (g && g.alternative_names) ? g.alternative_names.join('\n') : '',
			date: g ? (g.release_date || '') : '',
			dev: (g && g.developers) ? g.developers.join(', ') : '',
			pub: (g && g.publishers) ? g.publishers.join(', ') : '',
			desc: g ? (g.summary || '') : '',
			platforms: draft.plats.map(function (p) { return p.key; }).sort().join('|'), cover: ''
		};
		orig = {g: g, plats: draft.plats.map(function (p) { return $.extend({}, p); }), sugg: draft.sugg.slice()};
		$('#mi-w-title').val(prefill.title); $('#mi-w-alts').val(prefill.alts); $('#mi-w-date').val(prefill.date);
		$('#mi-w-dev').val(prefill.dev); $('#mi-w-pub').val(prefill.pub); $('#mi-w-desc').val(prefill.desc);
		$('#mi-copy-pub').val(prefill.pub); $('#mi-copy-dev').val(prefill.dev);
		$('#mi-work .mi-credit').val('').hide();
		var note = '(entered by hand)';
		if (g) {
			if (g.is_isbn) { note = '(pre-filled from Open Library)'; }
			else if (g.from_barcode) { note = '(pre-filled from UPC barcode)'; }
			else if (g.igdb_id) { note = '(pre-filled from IGDB)'; }
		}
		$('#mi-work-note').text(note);
		$('#mi-results, #mi-chosen').hide();
		$('#mi-work').show(); setStepNumbers(true);
		renderPlats(); fillPlatforms();
		if ($('#mi-platform').val()) {
			applyPlatformAutoScaffold($('#mi-platform option:selected').text());
		}
		showCovers(g);
		autofillCopyTitle(prefill.title);
		setLocked(mode === 'igdb');
		if (mode !== 'igdb') { $('#mi-w-title').focus().select(); }
	}

	function currentValue(key) {
		switch (key) {
			case 'title': return $('#mi-w-title').val(); case 'alts': return $('#mi-w-alts').val(); case 'date': return $('#mi-w-date').val();
			case 'dev': return $('#mi-w-dev').val(); case 'pub': return $('#mi-w-pub').val(); case 'desc': return $('#mi-w-desc').val();
			case 'platforms': return draft.plats.map(function (p) { return p.key; }).sort().join('|');
			case 'cover': return cover.source === 'upload' ? 'upload' : '';
		}
		return '';
	}

	// A change from the prefill opens that field's credit box (IGDB drafts); "+ source" opens it any time.
	function checkCredit(key) {
		if (!prefill || !W || W.mode !== 'igdb') { return; }
		var $f = $('#mi-work .mi-f[data-key="' + key + '"]'), $c = $f.find('.mi-credit');
		var changed = norm(currentValue(key)) !== norm(prefill[key]);
		if (changed) { $c.show(); } else if (!$.trim($c.val())) { $c.hide(); }
	}
	$('#mi-work').on('input change', 'input:not(.mi-credit):not([type=file]), textarea', function () {
		var key = $(this).closest('.mi-f').data('key');
		if (key) { checkCredit(key); }
	});
	$('#mi-work').on('click', '.mi-srclink', function (e) { e.preventDefault(); var $c = $(this).closest('.mi-f').find('.mi-credit'); $c.toggle(); if ($c.is(':visible')) { $c.focus(); } });

	// ---- Released on: platform chips -------------------------------------------------
	function renderPlats() {
		var $p = $('#mi-w-plats').empty();
		draft.plats.forEach(function (p) {
			var flag = p.isNew && !p.fromIgdb;
			$p.append($('<span class="mi-pc' + (flag ? ' mi-new' : '') + '">').text(p.label + (flag ? ' (new)' : ''))
				.append($('<button type="button" title="Remove" aria-label="Remove ' + esc(p.label) + '">').text('×').data('key', p.key)));
		});
		if (!draft.plats.length) { $p.append('<span class="mi-meta">None yet. Add the platforms below.</span>'); }
		var $s = $('#mi-w-sug').empty();
		if (draft.sugg.length) {
			$s.append('<span class="mi-meta">IGDB also lists, not in the MARLA platform list yet (adds it):</span> ');
			draft.sugg.forEach(function (n) { $s.append($('<button type="button" class="mi-sug">').text('+ ' + n).data('name', n)); });
		}
	}
	function addPlat(name) {
		name = norm(name);
		if (!name) { return; }
		var known = platformByName[name.toLowerCase()];
		var key = known ? 'id:' + known.item_id : 'new:' + name;
		if (!draft.plats.some(function (p) { return p.key === key || p.label.toLowerCase() === name.toLowerCase(); })) {
			draft.plats.push({key: key, label: known ? known.label : name, isNew: !known});
		}
		draft.sugg = draft.sugg.filter(function (n) { return n.toLowerCase() !== name.toLowerCase(); });
		renderPlats(); fillPlatforms();
		if ($('#mi-platform').val()) {
			applyPlatformAutoScaffold($('#mi-platform option:selected').text());
		} checkCredit('platforms');
	}
	$('#mi-w-plats').on('click', 'button', function () {
		var key = $(this).data('key');
		draft.plats = draft.plats.filter(function (p) { return p.key !== key; });
		renderPlats(); fillPlatforms();
		if ($('#mi-platform').val()) {
			applyPlatformAutoScaffold($('#mi-platform option:selected').text());
		} checkCredit('platforms');
	});
	$('#mi-w-sug').on('click', '.mi-sug', function () { addPlat($(this).data('name')); });
	$('#mi-w-plat-btn').on('click', function () { addPlat($('#mi-w-plat-add').val()); $('#mi-w-plat-add').val('').focus(); });
	$('#mi-w-plat-add').on('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); addPlat(this.value); this.value = ''; } });

	// ---- Cover: IGDB by default; SteamGridDB, an uploaded file, or none -------------
	function selectCover($el, c) {
		$('#mi-work .mi-cover').removeClass('mi-sel');
		$el.addClass('mi-sel');
		cover = c;
		var $cr = $('#mi-c-cover');
		if (c.source === 'upload') { $cr.show(); } else if (!$.trim($cr.val())) { $cr.hide(); }
	}

	function coverTile(img, caption, c) {
		var $t = $('<div class="mi-cover" tabindex="0">').html((img ? '<img src="' + esc(img) + '" alt="">' : '<div class="mi-noimg" style="width:100%;height:120px"></div>') + esc(caption));
		return $t.on('click keydown', act(function () { selectCover($t, c); }));
	}

	function uploadTile(text) {
		return $('<div class="mi-cover" tabindex="0" id="mi-up-tile">').html('<div class="mi-noimg" style="width:100%;height:120px;display:flex;align-items:center;justify-content:center;font-size:24px">+</div>' + esc(text))
			.on('click keydown', act(function () { $('#mi-cover-file').trigger('click'); }));
	}

	function showCovers(g) {
		coverFile = null;
		if (coverObjectUrl) { URL.revokeObjectURL(coverObjectUrl); coverObjectUrl = null; }
		$('#mi-cover-file').val('');
		$('#mi-sgdb').empty(); $('#mi-sgdb-match').hide();
		$('#mi-sgdb-load').toggle(!!D.have_sgdb);
		var $c = $('#mi-covers').empty();
		cover = {source: 'none', url: '', sgdb_game_id: null};
		if (g && g.cover_thumb) {
			var label = g.is_isbn ? 'Open Library cover' : (g.from_barcode ? 'Retail product photo' : 'IGDB box art');
			var src = g.is_isbn ? 'openlibrary' : 'igdb';
			$c.append(coverTile(g.cover_thumb, label, {source: src, url: g.cover_full || g.cover_thumb, sgdb_game_id: null}).addClass('mi-sel'));
			cover = {source: src, url: g.cover_full || g.cover_thumb, sgdb_game_id: null};
		}
		var $none = coverTile(null, 'No cover for now', {source: 'none', url: '', sgdb_game_id: null});
		$c.append($none, uploadTile('Upload an image'));
		if (cover.source === 'none') { $none.addClass('mi-sel'); }
		$('#mi-c-cover').val('').hide();
	}

	$('#mi-cover-file').on('change', function () {
		var f = this.files && this.files[0];
		if (!f) { return; }
		if (f.size > 20 * 1024 * 1024) { message('mi-err', 'That image is over 20 MB.'); this.value = ''; return; }
		if (coverObjectUrl) { URL.revokeObjectURL(coverObjectUrl); }
		coverFile = f; coverObjectUrl = URL.createObjectURL(f);
		$('#mi-up-tile, #mi-your-tile').remove();
		var $t = coverTile(coverObjectUrl, 'Your image', {source: 'upload', url: '', sgdb_game_id: null}).attr('id', 'mi-your-tile');
		$('#mi-covers').append($t, uploadTile('Choose another'));
		selectCover($t, {source: 'upload', url: '', sgdb_game_id: null});
		$('#mi-c-cover').focus();
	});

	function loadSgdb(gameId) {
		$('#mi-sgdb').html('<span class="mi-meta">Loading SteamGridDB posters...</span>');
		$.getJSON(D.urls.covers, {title: $('#mi-w-title').val() || (prefill && prefill.title) || '', sgdb_game_id: gameId || ''}).done(function (r) {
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

	// ---- Component Parts Builder (A-F) ----------------------------------------------
	var components = [];

	function getNextSeq(code) {
		var max = 0;
		components.forEach(function (c) {
			if (c.code === code && c.seq > max) { max = c.seq; }
		});
		return max + 1;
	}

	function renderComponents() {
		var $tb = $('#mi-comp-tbody').empty();
		if (components.length === 0) {
			$tb.append('<tr><td colspan="7" style="text-align:center; color:#94a3b8; padding:16px;">No component parts defined (Flat single-record object). Click a preset above or "+ Add Component Part".</td></tr>');
			$('#mi-comp-summary').text('Flat record (0 child parts)');
			return;
		}

		components.forEach(function (c, idx) {
			var $tr = $('<tr>');
			
			// Code Select (A-F)
			var $codeSel = $('<select style="flex:1; min-width:48px; height:28px; font-weight:600; padding:2px 4px;">');
			['A', 'B', 'C', 'D', 'E', 'F'].forEach(function (k) {
				$codeSel.append($('<option>').val(k).text(k).prop('selected', c.code === k));
			});
			var $badge = $('<span class="mi-badge-code mi-badge-' + c.code + '">').text(c.code + c.seq);
			$codeSel.on('change', function () {
				c.code = $(this).val();
				c.seq = getNextSeq(c.code);
				if (c.code === 'A' && !c.role) { c.role = 'Primary Media'; }
				renderComponents();
			});
			$tr.append($('<td>').append($('<div style="display:flex; align-items:center; gap:6px;">').append($badge).append($codeSel)));

			// Part #
			var $seqInp = $('<input type="number" min="1" max="99" class="mi-comp-seq" title="Part # (e.g. 1 for ' + c.code + '1, 2 for ' + c.code + '2)">').val(c.seq);
			$seqInp.on('input change', function () {
				c.seq = parseInt($(this).val(), 10) || 1;
				$badge.text(c.code + c.seq);
			});
			$tr.append($('<td style="text-align:center;">').append($seqInp));

			// Component Name
			var $nameInp = $('<input type="text" placeholder="e.g. Game Disc, Box, Manual" style="width:100%">').val(c.name);
			$nameInp.on('input change', function () { c.name = $(this).val(); });
			$tr.append($('<td>').append($nameInp));

			// Role / Sanni Dump (Part A only)
			var $roleCell = $('<td>');
			if (c.code === 'A') {
				var $roleInp = $('<input type="text" placeholder="Role (e.g. Primary Media, Disc 1)" style="width:100%">').val(c.role || '');
				$roleInp.on('input change', function () { c.role = $(this).val(); });
				$roleCell.append($roleInp);
			} else {
				$roleCell.append('<span style="color:#94a3b8; font-size:11px">—</span>');
			}
			$tr.append($roleCell);

			// Shelf Location Override
			var $locSel = $('<select style="width:100%">');
			$locSel.append($('<option value="">').text('(Inherit item shelf)'));
			D.locations.forEach(function (l) {
				var txt = l.idno + (l.name && l.name !== l.idno ? ' - ' + l.name : '');
				$locSel.append($('<option>').val(l.location_id).text(txt).prop('selected', String(c.location_id) === String(l.location_id)));
			});
			$locSel.on('change', function () { c.location_id = $(this).val(); });
			$tr.append($('<td>').append($locSel));

			// Condition Override
			var $condSel = $('<select style="width:100%">');
			$condSel.append($('<option value="">').text('(Inherit condition)'));
			D.conditions.forEach(function (cd) {
				$condSel.append($('<option>').val(cd.item_id).text(cd.label).prop('selected', String(c.condition_id) === String(cd.item_id)));
			});
			$condSel.on('change', function () { c.condition_id = $(this).val(); });
			$tr.append($('<td>').append($condSel));

			// Actions: Duplicate / Delete
			var $actTd = $('<td>');
			var $dupBtn = $('<button type="button" class="mi-btn2" title="Duplicate / Add Next Copy" style="padding:2px 6px">⧉</button>');
			$dupBtn.on('click', function () { duplicateComponent(idx); });
			var $delBtn = $('<button type="button" class="mi-btn2" title="Remove Part" style="padding:2px 6px; color:#991b1b; border-color:#fca5a5;">✕</button>');
			$delBtn.on('click', function () { removeComponent(idx); });
			$actTd.append($('<div class="mi-comp-actions">').append($dupBtn).append($delBtn));
			$tr.append($actTd);

			$tb.append($tr);
		});

		var aCount = components.filter(function (c) { return c.code === 'A'; }).length;
		$('#mi-comp-summary').text(components.length + ' component' + (components.length === 1 ? '' : 's') + ' (' + aCount + ' Media)');
	}

	function duplicateComponent(idx) {
		var src = components[idx];
		var nextSeq = getNextSeq(src.code);
		var newName = src.name.replace(/\b\d+\b/, '').trim();
		if (!newName) { newName = 'Part ' + src.code; }
		newName = newName + ' ' + nextSeq;
		var clone = {
			code: src.code,
			seq: nextSeq,
			name: newName,
			role: src.role,
			location_id: src.location_id,
			condition_id: src.condition_id
		};
		components.splice(idx + 1, 0, clone);
		renderComponents();
	}

	function removeComponent(idx) {
		components.splice(idx, 1);
		renderComponents();
	}

	function detectPlatformMediaType(platName) {
		if (!platName) { return null; }
		var p = norm(platName).toLowerCase();
		var cartRe = /(nintendo 64|\bn64\b|super nintendo|\bsnes\b|\bnes\b|famicom|game boy|\bgb\b|\bgba\b|game boy advance|genesis|mega drive|game gear|master system|atari|neo geo|turbografx|pc engine|virtual boy|pokemon mini|colecovision|intellivision)/i;
		var discRe = /(playstation|\bps1\b|\bps2\b|\bps3\b|\bps4\b|\bps5\b|gamecube|wii|xbox|saturn|dreamcast|sega cd|cd-rom|laserdisc|3do|pc-fx|turbografx-cd|mega-cd|dvd|bluray|blu-ray)/i;
		var cardRe = /(switch|nintendo ds|\b3ds\b|vita)/i;

		if (cartRe.test(p)) { return 'cartridge'; }
		if (discRe.test(p)) { return 'disc'; }
		if (cardRe.test(p)) { return 'card'; }
		return null;
	}

	function scaffoldCibDisc() {
		components = [
			{code: 'A', seq: 1, name: 'Game Disc', role: 'Primary Media', location_id: '', condition_id: ''},
			{code: 'B', seq: 1, name: 'Game Box / Case', role: '', location_id: '', condition_id: ''},
			{code: 'C', seq: 1, name: 'Instruction Manual', role: '', location_id: '', condition_id: ''}
		];
		renderComponents();
	}

	function scaffoldDiscBox() {
		components = [
			{code: 'A', seq: 1, name: 'Game Disc', role: 'Primary Media', location_id: '', condition_id: ''},
			{code: 'B', seq: 1, name: 'Game Box / Case', role: '', location_id: '', condition_id: ''}
		];
		renderComponents();
	}

	function scaffoldLooseDisc() {
		components = [
			{code: 'A', seq: 1, name: 'Game Disc', role: 'Primary Media', location_id: '', condition_id: ''}
		];
		renderComponents();
	}

	function scaffoldCartBox() {
		components = [
			{code: 'A', seq: 1, name: 'Game Cartridge', role: 'Primary Media', location_id: '', condition_id: ''},
			{code: 'B', seq: 1, name: 'Game Box', role: '', location_id: '', condition_id: ''}
		];
		renderComponents();
	}

	function scaffoldLooseCart() {
		components = [
			{code: 'A', seq: 1, name: 'Game Cartridge', role: 'Primary Media', location_id: '', condition_id: ''}
		];
		renderComponents();
	}

	function clearComponents() {
		components = [];
		renderComponents();
	}

	function applyPlatformAutoScaffold(platName) {
		// Only auto-scaffold if components table is currently empty or matches a standard 1-2 part scaffold
		if (components.length > 2 || (components.length > 0 && !components.every(function (c) { return c.code === 'A' || c.code === 'B'; }))) {
			return; // User has custom parts (e.g. Manual, Ephemera) - do not overwrite!
		}
		var type = detectPlatformMediaType(platName);
		if (type === 'disc') {
			scaffoldDiscBox();
		} else if (type === 'cartridge') {
			scaffoldLooseCart();
		} else if (type === 'card') {
			components = [
				{code: 'A', seq: 1, name: 'Game Card', role: 'Primary Media', location_id: '', condition_id: ''},
				{code: 'B', seq: 1, name: 'Game Box / Case', role: '', location_id: '', condition_id: ''}
			];
			renderComponents();
		}
	}

	$('#mi-scaffold-cib-disc').on('click', function (e) { e.preventDefault(); scaffoldCibDisc(); });
	$('#mi-scaffold-disc-box').on('click', function (e) { e.preventDefault(); scaffoldDiscBox(); });
	$('#mi-scaffold-loose-disc').on('click', function (e) { e.preventDefault(); scaffoldLooseDisc(); });
	$('#mi-scaffold-cart-box').on('click', function (e) { e.preventDefault(); scaffoldCartBox(); });
	$('#mi-scaffold-loose-cart').on('click', function (e) { e.preventDefault(); scaffoldLooseCart(); });
	$('#mi-clear-components').on('click', function (e) { e.preventDefault(); clearComponents(); });

	$('#mi-add-comp-btn').on('click', function (e) {
		e.preventDefault();
		var code = 'A';
		if (components.some(function (c) { return c.code === 'A'; })) {
			if (!components.some(function (c) { return c.code === 'B'; })) { code = 'B'; }
			else if (!components.some(function (c) { return c.code === 'C'; })) { code = 'C'; }
			else { code = 'A'; }
		}
		var platMediaType = detectPlatformMediaType($('#mi-platform option:selected').text());
		var defaultMediaName = (platMediaType === 'cartridge') ? 'Game Cartridge' : (platMediaType === 'card' ? 'Game Card' : 'Game Disc');
		var names = {
			'A': defaultMediaName,
			'B': (platMediaType === 'cartridge' ? 'Game Box' : 'Game Box / Case'),
			'C': 'Instruction Manual',
			'D': 'Ephemera / Map',
			'E': 'Peripheral',
			'F': 'Bonus Content'
		};
		components.push({
			code: code,
			seq: getNextSeq(code),
			name: names[code] || ('Part ' + code),
			role: code === 'A' ? 'Primary Media' : '',
			location_id: '',
			condition_id: ''
		});
		renderComponents();
	});

	// Default initialization: start clean / flat (0 child components)
	clearComponents();

	// ---- Save -----------------------------------------------------------------------
	function message(cls, html) { $('#mi-msg').html('<div class="mi-msg ' + cls + '">' + html + '</div>'); $('html, body').scrollTop(0); }

	$('#mi-save').on('click', function () {
		var $b = $(this).prop('disabled', true).text('Saving...');
		var fd = new FormData();
		function add(k, v) { fd.append(k, v == null ? '' : v); }
		add('csrfToken', csrf);
		add('work_mode', W ? W.mode : '');
		var splitTokens = function (str) {
			if (!str) { return []; }
			return str.split(/[,;\n]+/).map(function (s) { return $.trim(s); }).filter(Boolean);
		};
		var copyDevs = splitTokens($('#mi-copy-dev').val());
		var copyPubs = splitTokens($('#mi-copy-pub').val());
		copyDevs.forEach(function (d) { fd.append('copy_devs[]', d); });
		copyPubs.forEach(function (p) { fd.append('copy_pubs[]', p); });
		add('copy_dev', copyDevs.join(', '));
		add('copy_pub', copyPubs.join(', '));

		if (W && W.mode === 'existing') { add('work_id', W.work_id); }
		if (W && W.mode !== 'existing') {
			add('igdb_id', W.igdb_id);
			add('w_title', $('#mi-w-title').val()); add('w_alts', $('#mi-w-alts').val()); add('w_date', $('#mi-w-date').val());
			add('w_dev', $('#mi-w-dev').val()); add('w_pub', $('#mi-w-pub').val()); add('w_desc', $('#mi-w-desc').val());
			var workDevs = splitTokens($('#mi-w-dev').val());
			var workPubs = splitTokens($('#mi-w-pub').val());
			workDevs.forEach(function (d) { fd.append('w_devs[]', d); });
			workPubs.forEach(function (p) { fd.append('w_pubs[]', p); });
			draft.plats.forEach(function (p) { fd.append('w_platforms[]', p.key); });
			['title', 'alts', 'date', 'dev', 'pub', 'desc', 'platforms', 'cover'].forEach(function (k) { add('c_' + k, $('#mi-c-' + k).val()); });
			add('cover_source', cover.source); add('cover_url', cover.url); add('sgdb_game_id', cover.sgdb_game_id || '');
			if (cover.source === 'upload' && coverFile) { fd.append('cover_file', coverFile, coverFile.name); }
		}
		add('title', $('#mi-title').val()); add('platform', $('#mi-platform').val()); add('edition', $('#mi-edition').val());
		add('upc', $('#mi-upc').val()); add('isbn', $('#mi-isbn').val());
		if (newLotMode) {
			add('new_lot', '1'); add('lot_year', $('#mi-nl-year').val()); add('lot_batch', batchEdited ? $('#mi-nl-batch').val() : '');
			add('lot_name', $('#mi-nl-name').val()); add('lot_type', $('#mi-nl-type').val());
			add('donor_name', $('#mi-nl-donor').val()); add('donor_type', $('#mi-nl-donor-type').val());
		} else { add('lot_id', $('#mi-lot').val()); }
		add('idno', $('#mi-idno').val()); add('location_id', $('#mi-location').val());
		add('condition_id', $('#mi-condition').val()); add('tag_status_id', $('#mi-tag-status').val()); add('tagged_id', $('#mi-tagged').val());
		add('condition_notes', $('#mi-cnotes').val());
		$('#mi-classes input:checked').each(function () { fd.append('classification_ids[]', this.value); });
		add('components_json', JSON.stringify(components));

		$.ajax({url: D.urls.save, type: 'POST', data: fd, processData: false, contentType: false, dataType: 'json'}).done(function (r) {
			if (r.csrf) { csrf = r.csrf; }
			if (!r.ok) { message('mi-err', r.errors.map(esc).join('<br>')); return; }
			var o = r.object, w = r.work, np = r.new_platforms || [];
			np.forEach(registerPlatform); D.platforms = D.platforms.concat(np);
			var compCount = (r.components && r.components.length) ? r.components.length : 0;
			var compNames = (r.components && r.components.length) ? ' (' + r.components.map(function (c) { return esc(c.idno); }).join(', ') + ')' : '';
			var compText = compCount ? ' with ' + compCount + ' component parts' + compNames : '';
			var links = '<a href="' + esc(o.editor_url) + '" target="_blank">open in editor</a>' +
				(w ? ' &middot; <a href="' + esc(w.editor_url) + '" target="_blank">Work: ' + esc(w.title) + (w.created ? ' (new)' : '') + '</a>' : '');
			var extra = (np.length ? '<br>Added to the platform list: ' + np.map(function (p) { return esc(p.label); }).join(', ') + '. It shows with a generic icon until a curator assigns one.' : '') +
				(r.warnings.length ? '<br>' + r.warnings.map(esc).join('<br>') : '');
			var lotNote = '';
			if (r.lot) {
				var dn = r.lot.donor;
				lotNote = '<br>New lot <b>' + esc(r.lot.idno_stub) + '</b> created' + (dn ? ' with ' + (dn.new ? 'new ' : 'existing ') + esc(dn.type) + ' donor <b>' + esc(dn.name) + '</b>' : ' (no donor entered)') + '.';
				if (dn && dn.new) { D.donors.push({name: dn.name, type: dn.type}); }
			}
			message('mi-ok', '<b>Saved ' + esc(o.idno) + '</b> ' + esc(o.title) + compText + ' &middot; ' + links + lotNote + extra);
			$('#mi-log-box').show();
			$('#mi-log').prepend('<li><b>' + esc(o.idno) + '</b> ' + esc(o.title) + compText + ' &middot; ' + links + '</li>');
			if (r.lot) {	// the lot made by this save becomes the chosen one for the next items
				$('#mi-lot').prepend($('<option>').val(r.lot.lot_id).text(lotLabel(r.lot))).val(r.lot.lot_id);
				store('mi-lot', r.lot.lot_id);
				$('#mi-nl-name, #mi-nl-donor').val(''); $('#mi-nl-donor-msg').text(''); batchEdited = false; $('#mi-nl-year').val(D.lot_year); $('#mi-nl-batch').val(r.next_batch || ''); lotSay('');
				setNewLot(false);
			}
			clearComponents();
			// Next item: keep the sticky fields, clear the rest.
			W = null; draft = {plats: [], sugg: []}; prefill = null; coverFile = null;
			cover = {source: 'none', url: '', sgdb_game_id: null};
			$('#mi-q, #mi-title, #mi-edition, #mi-cnotes, #mi-upc, #mi-isbn, #mi-copy-pub, #mi-copy-dev').val('');
			$('#mi-title').removeData('autofilled');
			$('#mi-results, #mi-chosen, #mi-work').hide();
			setStepNumbers(false);
			fillPlatforms();
	$('#mi-platform').on('change', function () {
		if (this.value) {
			applyPlatformAutoScaffold($(this).find('option:selected').text());
		}
	});
			classesTouched = false; setAutoClasses(false);
			$('#mi-idno').val(r.next_idno || ''); $('#mi-idno-msg').text('');
			$('#mi-q').focus();
		}).fail(function () {
			message('mi-err', 'No reply from the server. Before saving again, search Find &gt; Objects for ' + esc($('#mi-idno').val()) + ' so the item is not entered twice.');
		}).always(function () { $b.prop('disabled', false).text('Save and start the next item'); });
	});

	$('#mi-q').focus();
})(jQuery);
</script>
