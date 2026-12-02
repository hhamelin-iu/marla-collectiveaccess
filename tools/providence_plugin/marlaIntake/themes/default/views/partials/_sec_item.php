<?php
/**
 * Step 2/3: Physical Copy metadata, classifications, factory sealed toggle, optional details drawer, and photos.
 */
?>
<div class="bundleLabel" id="sec-copy">
	<span class="formLabelText"><span id="mi-n3">2</span>. This physical copy</span>
	<div class="bundleContainer">
		<div class="caItemList">
			<div class="labelInfo">
				<div class="mi-grid">
					<div class="formLabel">
						<label for="mi-title">Display Title <span class="mi-hint">(include variant if needed)</span></label><br/>
						<input type="text" id="mi-title">
					</div>
					<div class="formLabel">
						<label for="mi-platform">Platform / System</label><br/>
						<select id="mi-platform"></select>
					</div>
					<div class="formLabel">
						<label for="mi-edition">Edition / Variant</label><br/>
						<input type="text" id="mi-edition">
					</div>
				</div>
				<div class="mi-grid" style="margin-top:4px">
					<div class="formLabel">
						<label for="mi-copy-pub" id="mi-copy-pub-label">Override Publisher <span class="mi-hint" id="mi-copy-pub-hint">(optional)</span></label><br/>
						<input type="text" id="mi-copy-pub" list="mi-entity-list" autocomplete="off" placeholder="Inherit from catalog record">
					</div>
					<div class="formLabel">
						<label for="mi-copy-dev" id="mi-copy-dev-label">Override Creator <span class="mi-hint" id="mi-copy-dev-hint">(optional)</span></label><br/>
						<input type="text" id="mi-copy-dev" list="mi-entity-list" autocomplete="off" placeholder="Inherit from catalog record">
					</div>
					<div class="formLabel">
						<label for="mi-upc">UPC / EAN Barcode</label><br/>
						<input type="text" id="mi-upc" autocomplete="off">
					</div>
					<div class="formLabel">
						<label for="mi-isbn">ISBN</label><br/>
						<input type="text" id="mi-isbn" autocomplete="off">
					</div>
				</div>
			</div>

			<div class="labelInfo">
				<div class="formLabel">Type / Classification</div>
				<div id="mi-classes" class="mi-checks"></div>
			</div>

			<div class="labelInfo">
				<div class="formLabel" style="margin-bottom:0;">
					<label style="cursor:pointer;"><input type="checkbox" id="mi-sealed"> Factory Sealed (catalog as single unit)</label>
					<span class="mi-hint" id="mi-sealed-note" style="display:none; margin-left:8px;">Sets Mint condition, adds "Factory Sealed" to notes, disables parts.</span>
				</div>
			</div>

			<div class="button labelInfo marla-lot-add-bar">
				<a href="#" id="mi-details-toggle" aria-expanded="false">+ Physical Details, Identifiers &amp; Provenance <span class="mi-hint" id="mi-details-badge"></span></a>
			</div>

			<div class="labelInfo" id="mi-details-body" style="display:none">
				<div class="mi-grid">
					<div class="formLabel">
						<label for="mi-region">Region</label><br/>
						<select id="mi-region"></select>
					</div>
					<div class="formLabel">
						<label for="mi-serial">Serial Number</label><br/>
						<input type="text" id="mi-serial" autocomplete="off">
					</div>
					<div class="formLabel">
						<label for="mi-mpn">Part / Model # (MPN)</label><br/>
						<input type="text" id="mi-mpn" autocomplete="off">
					</div>
					<div class="formLabel">
						<label for="mi-copy-date">Date Issued (Copy Override)</label><br/>
						<input type="text" id="mi-copy-date" autocomplete="off" placeholder="Optional override (YYYY-MM-DD)">
					</div>
				</div>
				<div class="formLabel" style="margin-top:6px">
					Language(s)
					<div id="mi-languages" class="mi-lang-list"></div>
				</div>
				<div class="mi-grid" style="margin-top:4px">
					<div class="formLabel">
						<label for="mi-provenance">Provenance</label><br/>
						<textarea id="mi-provenance" rows="2" placeholder="Donor context, inscriptions, stickers..."></textarea>
					</div>
					<div class="formLabel">
						<label for="mi-copy-desc">Physical Description</label><br/>
						<textarea id="mi-copy-desc" rows="2" placeholder="Packaging variants, discoloration, markings..."></textarea>
					</div>
				</div>
			</div>

			<div class="labelInfo">
				<div class="formLabel">Copy Photos <span class="mi-hint">(optional; first image is primary)</span></div>
				<div class="mi-dropzone" id="mi-copy-dropzone" tabindex="0" role="button" aria-label="Add photos of this copy: drop files here or press Enter to choose">
					Drop photos here or click to select (JPEG, PNG, GIF, WebP)
					<input type="file" id="mi-copy-photos" aria-label="Photos of this copy" accept="image/jpeg,image/png,image/gif,image/webp" multiple style="display:none">
				</div>
				<div class="mi-photo-grid" id="mi-copy-photo-grid"></div>
			</div>
		</div>
	</div>
</div>
