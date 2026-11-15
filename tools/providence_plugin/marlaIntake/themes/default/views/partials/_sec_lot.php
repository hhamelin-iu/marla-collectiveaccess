<?php
/**
 * Step 3/4: Accession lot (existing or quick-create with donors), accession number, shelf location, and condition.
 */
?>
<div class="sectionBox mi-section" id="sec-lot">
	<div class="bundleLabel mi-bundle-head">
		<h2><span id="mi-n4">3</span>. Accession and shelf</h2>
	</div>
	<div class="bundleContainer mi-bundle-body">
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
				<div><label for="mi-nl-name">Lot name / description</label><input type="text" id="mi-nl-name" placeholder="Optional if Donor 1 filled (e.g. Jane Smith donation)"></div>
				<div><label for="mi-nl-type">Arrived as</label><select id="mi-nl-type"></select></div>
			</div>
			<div class="mi-grid mi-nl3">
				<div><label for="mi-nl-status">Lot status</label><select id="mi-nl-status"></select></div>
				<div><label for="mi-nl-deed-date">Deed of gift signed date</label><input type="date" id="mi-nl-deed-date"></div>
				<div><label for="mi-nl-iuf">Sent to IU Foundation?</label><select id="mi-nl-iuf"></select></div>
			</div>
			<div class="mi-grid mi-nl2">
				<div><label for="mi-nl-donor">Donor 1 (optional)</label><span class="mi-ta"><input type="text" id="mi-nl-donor" autocomplete="off" placeholder="Search donor or enter new"><div id="mi-donor-sug" class="mi-tasug" style="display:none"></div></span></div>
				<div><label for="mi-nl-donor-type">Donor 1 is</label><select id="mi-nl-donor-type"></select></div>
			</div>
			<div class="mi-grid mi-nl4">
				<div><label for="mi-nl-email">Donor 1 E-mail (optional)</label><input type="email" id="mi-nl-email" placeholder="donor@example.com"></div>
				<div><label for="mi-nl-phone1">Phone 1 (optional)</label><input type="tel" id="mi-nl-phone1" placeholder="(317) 555-0100"></div>
				<div><label for="mi-nl-phone2">Phone 2 (optional)</label><input type="tel" id="mi-nl-phone2" placeholder="Secondary phone"></div>
			</div>
			<div class="mi-grid mi-nl2">
				<div><label for="mi-nl-donor2">Donor 2 / Co-donor(s) (optional, comma-separated)</label><span class="mi-ta"><input type="text" id="mi-nl-donor2" autocomplete="off" placeholder="Search or enter additional donor(s)"><div id="mi-donor2-sug" class="mi-tasug" style="display:none"></div></span></div>
				<div><label for="mi-nl-donor2-type">Donor 2 is</label><select id="mi-nl-donor2-type"></select></div>
			</div>
			<div class="mi-grid mi-nl2">
				<div><label for="mi-nl-onbehalf">On behalf of (if different, optional)</label><span class="mi-ta"><input type="text" id="mi-nl-onbehalf" autocomplete="off" placeholder="Studio, organization, or person represented"><div id="mi-onbehalf-sug" class="mi-tasug" style="display:none"></div></span></div>
				<div><label for="mi-nl-onbehalf-type">On behalf is</label><select id="mi-nl-onbehalf-type"></select></div>
			</div>
			<div class="mi-meta" id="mi-nl-donor-msg"></div>
			<div class="mi-meta" id="mi-nl-idno-msg"></div>
			<div class="mi-nl-actions">
				<button type="button" class="mi-btn mi-btn-sec" id="mi-nl-saveonly">Save batch only (no item yet)</button>
				<span class="mi-meta" style="margin-top:0">Use this to record a batch without items yet, or keep open to save together with your first item below.</span>
			</div>
		</div>
		<div class="mi-compact">
			<div><label for="mi-cnotes">Condition / Catalog Notes</label><input type="text" id="mi-cnotes" placeholder="Scratches, sticker residue, untested..."></div>
			<div><label for="mi-tagged">Labeled</label><select id="mi-tagged"></select></div>
			<div><label for="mi-tag-status">Label Notes</label><select id="mi-tag-status"></select></div>
		</div>
	</div>
</div>
