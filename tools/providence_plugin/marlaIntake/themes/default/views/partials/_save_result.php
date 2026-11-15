<?php
/**
 * Bottom Save bar, duplicate feedback area, and session log.
 */
?>
<div class="control-box rounded mi-bottombar">
	<div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
		<button type="button" class="mi-btn" id="mi-save">Save &amp; Next Item</button>
		<button type="button" class="mi-btn-sec" id="mi-save-dup" title="Save copy and keep catalog link, platform, classifications, parts, lot, and shelf for the next copy">Save &amp; Keep Copy Context</button>
		<span class="mi-meta" style="margin-top:0">Saves copy and parts together.</span>
	</div>
</div>
<div id="mi-msg-bottom"></div>

<div class="sectionBox mi-section" id="mi-log-wrap" style="display:none">
	<div class="bundleLabel mi-bundle-head">
		<h2>Added in this session</h2>
	</div>
	<div class="bundleContainer mi-bundle-body">
		<ul id="mi-log" class="mi-log"></ul>
	</div>
</div>
