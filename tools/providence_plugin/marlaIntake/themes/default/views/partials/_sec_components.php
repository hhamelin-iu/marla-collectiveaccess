<?php
/**
 * Step 4/5: Tripartite Component Parts (A-F) builder.
 */
?>
<div class="bundleLabel" id="mi-comp-sec">
	<span class="formLabelText"><span id="mi-n-comp">4</span>. Component Parts (A&ndash;F)</span>
	<div class="bundleContainer">
		<div class="caItemList">
			<div class="labelInfo">
				<div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:6px; margin-bottom:6px;">
					<span class="mi-meta" style="margin:0;">Assigns tripartite sub-numbers (e.g. <code>2024.12.3A1</code>). Parts A confer software IP justification.</span>
					<div id="mi-comp-presets" style="display:flex; gap:4px; align-items:center; flex-wrap:wrap;">
						<span class="mi-meta" style="margin:0 2px 0 0;">Presets:</span>
						<button type="button" class="mi-btn2" id="mi-scaffold-cib-disc" title="Complete in Box Disc (Disc + Box/Case + Manual)">CiB Disc</button>
						<button type="button" class="mi-btn2" id="mi-scaffold-disc-box" title="Disc in Box/Case">Disc + Box</button>
						<button type="button" class="mi-btn2" id="mi-scaffold-loose-disc" title="Loose Disc">Loose Disc</button>
						<button type="button" class="mi-btn2" id="mi-scaffold-cart-box" title="Cartridge in Box">Cart + Box</button>
						<button type="button" class="mi-btn2" id="mi-scaffold-loose-cart" title="Loose Cartridge">Loose Cart</button>
						<button type="button" class="mi-btn2" id="mi-scaffold-peripheral" title="Controller / Peripheral + Box">Peripheral + Box</button>
						<button type="button" class="mi-link" id="mi-clear-components" style="margin-left:4px;" title="Clear all components">Clear</button>
					</div>
				</div>

				<table class="mi-comp-table" id="mi-comp-table">
					<thead>
						<tr>
							<th style="width:140px">Part Type</th>
							<th style="width:52px; text-align:center;" title="Part number within letter">Part #</th>
							<th>Part Description / Label</th>
							<th style="width:125px">Condition</th>
							<th style="width:145px">Storage Override</th>
							<th style="width:76px">Details / Rm</th>
						</tr>
					</thead>
					<tbody id="mi-comp-tbody"></tbody>
				</table>
			</div>

			<div class="button labelInfo marla-lot-add-bar" style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:8px;">
				<a href="#" id="mi-add-comp"><i class="caIcon fas fa-plus-circle" style="font-size: 15px;"></i> Add Part (A&ndash;F)</a>
				<span class="mi-meta" id="mi-comp-hint" style="margin:0;">Empty creates a single flat record.</span>
			</div>
		</div>
	</div>
</div>
