<?php
/**
 * Sidebar template mounted by intake_core.js into Providence's #leftNav (#widgets and #leftNavSidebar)
 * using the same caColorbox, .marla-inspector-box, and #leftNav h2 a.sf-menu-selected markup as editors.
 */
?>
<div id="mi-sidebar-source" style="display:none">
	<div id="mi-widget-tpl">
		<h3 class="nextPrevious"></h3>
		<h4>
			<div id="caColorbox" style="border: 6px solid #FFFFFF;">
				<div class="creatingNew">Creating new Physical Artifact</div>
			</div>
		</h4>
		<div class="marla-inspector-box" id="mi-ctx-widget">
			<div class="marla-inspector-header">
				<span class="marla-inspector-title"><i class="fa fa-clipboard-check"></i> Intake Summary</span>
				<span class="marla-inspector-badge">MARLA</span>
			</div>
			<div class="marla-inspector-card" style="margin-bottom:0;">
				<div class="marla-inspector-row"><strong>Catalog Record:</strong><br><span id="mi-sw-work">Not selected yet</span></div>
				<div class="marla-inspector-row"><strong>Accession ID:</strong> <span id="mi-sw-idno">&mdash;</span></div>
				<div class="marla-inspector-row"><strong>Lot / Batch:</strong><br><span id="mi-sw-lot">None selected</span></div>
				<div class="marla-inspector-row" style="margin-bottom:0;"><strong>Shelf &amp; Condition:</strong><br><span id="mi-sw-shelf">Not shelved</span></div>
			</div>
		</div>
	</div>

	<div id="mi-nav-tpl">
		<div id="mi-step-nav">
			<h2><a href="#sec-lookup" class="sf-menu-selected mi-step-link" data-step="lookup" id="mi-nav-lookup">1. Work / Item</a></h2>
			<h2 id="mi-nav-work-li" style="display:none"><a href="#mi-work" class="mi-step-link" data-step="work" id="mi-nav-work">2. Catalog Record</a></h2>
			<h2><a href="#sec-copy" class="mi-step-link" data-step="copy" id="mi-nav-copy">2. Physical Copy</a></h2>
			<h2><a href="#sec-lot" class="mi-step-link" data-step="lot" id="mi-nav-lot">3. Accession &amp; Shelf</a></h2>
			<h2><a href="#mi-comp-sec" class="mi-step-link" data-step="comp" id="mi-nav-comp-link">4. Component Parts</a></h2>
		</div>
	</div>
</div>
