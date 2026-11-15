<?php
/**
 * Step 4/5: Tripartite Component Parts (A-F) builder + Label Queue preview box.
 */
?>
<div class="sectionBox mi-section" id="mi-comp-sec">
	<div class="bundleLabel mi-bundle-head" style="flex-wrap:wrap;">
		<h2><span id="mi-n-comp">4</span>. Component Parts (A-F)</h2>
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
	<div class="bundleContainer mi-bundle-body">
		<div class="mi-meta" style="margin-top:0; margin-bottom:8px;">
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
	</div>
</div>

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
