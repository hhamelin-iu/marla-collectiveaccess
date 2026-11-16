<?php
/**
 * Step 1: Universal Lookup against catalog, IGDB, UPC, and Open Library ISBNs.
 */
?>
<div class="bundleLabel" id="sec-lookup">
	<span class="formLabelText">1. Work / Item</span>
	<div class="bundleContainer">
		<div class="caItemList">
			<div class="labelInfo">
				<div class="formLabel">
					<label for="mi-q">Search Catalog, IGDB, Barcode (UPC/EAN), or ISBN</label><br/>
					<input type="text" id="mi-q" autocomplete="off" placeholder="Title, item name, barcode, ISBN, or igdb:ID">
				</div>
				<div id="mi-status" class="mi-meta"></div>
				<div id="mi-results" class="mi-results" style="display:none"></div>
				<div id="mi-chosen" style="display:none; margin-top:6px"></div>
			</div>
		</div>
	</div>
</div>
