<?php
/**
 * Step 1: Universal Lookup against catalog, IGDB, UPC, and Open Library ISBNs.
 */
?>
<div class="sectionBox mi-section" id="sec-lookup">
	<div class="bundleLabel mi-bundle-head">
		<h2>1. Work / Item</h2>
	</div>
	<div class="bundleContainer mi-bundle-body">
		<input type="text" id="mi-q" autocomplete="off" placeholder="Title, item name, barcode, ISBN, or igdb:ID">
		<div id="mi-status" class="mi-meta"></div>
		<div id="mi-results" class="mi-results" style="display:none"></div>
		<div id="mi-chosen" style="display:none; margin-top:10px"></div>
	</div>
</div>
