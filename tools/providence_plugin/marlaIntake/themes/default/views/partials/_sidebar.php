<?php
/**
 * Sidebar template mounted by intake_core.js into Providence's #leftNav (#widgets and #leftNavSidebar).
 */
?>
<div id="mi-sidebar-source" style="display:none">
	<div id="mi-widget-tpl">
		<div class="mi-sidebar-widget" id="mi-ctx-widget">
			<div class="mi-sw-head"><i class="fa fa-clipboard-check"></i> Intake Summary</div>
			<div class="mi-sw-row">
				<span class="mi-sw-label">Catalog Record</span>
				<span class="mi-sw-val" id="mi-sw-work">Not selected yet</span>
			</div>
			<div class="mi-sw-row">
				<span class="mi-sw-label">Accession ID</span>
				<span class="mi-sw-val" id="mi-sw-idno">&mdash;</span>
			</div>
			<div class="mi-sw-row">
				<span class="mi-sw-label">Lot / Batch</span>
				<span class="mi-sw-val" id="mi-sw-lot">None</span>
			</div>
			<div class="mi-sw-row">
				<span class="mi-sw-label">Shelf &amp; Condition</span>
				<span class="mi-sw-val" id="mi-sw-shelf">Not set</span>
			</div>
		</div>
	</div>

	<div id="mi-nav-tpl">
		<h2><span>Workflow Steps</span></h2>
		<ul class="arrow selected mi-step-list" id="mi-step-nav">
			<li><a href="#sec-lookup" class="mi-step-link mi-step-active" data-step="lookup"><span>1. Work / Item</span><span class="mi-step-badge" id="mi-nav-badge-lookup">Search</span></a></li>
			<li id="mi-nav-work-li" style="display:none"><a href="#mi-work" class="mi-step-link" data-step="work"><span>2. Catalog Record</span><span class="mi-step-badge" id="mi-nav-badge-work">Draft</span></a></li>
			<li><a href="#sec-copy" class="mi-step-link" data-step="copy"><span><span id="mi-nav-n3">2</span>. Physical Copy</span><span class="mi-step-badge" id="mi-nav-badge-copy">&mdash;</span></a></li>
			<li><a href="#sec-lot" class="mi-step-link" data-step="lot"><span><span id="mi-nav-n4">3</span>. Accession &amp; Shelf</span><span class="mi-step-badge" id="mi-nav-badge-lot">&mdash;</span></a></li>
			<li><a href="#mi-comp-sec" class="mi-step-link" data-step="comp"><span><span id="mi-nav-comp">4</span>. Parts (A&ndash;F)</span><span class="mi-step-badge" id="mi-nav-badge-comp">0</span></a></li>
		</ul>
	</div>
</div>
