<?php
/**
 * Step 2/3: Physical Copy metadata, classifications, factory sealed toggle, optional details drawer, and photos.
 */
?>
<div class="sectionBox mi-section" id="sec-copy">
	<div class="bundleLabel mi-bundle-head">
		<h2><span id="mi-n3">2</span>. This physical copy</h2>
	</div>
	<div class="bundleContainer mi-bundle-body">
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
	</div>
</div>
