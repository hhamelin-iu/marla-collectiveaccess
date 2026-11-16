<?php
/**
 * Step 3/4: Accession lot (existing or quick-create with donors), accession number, shelf location, and condition.
 */
?>
<div class="bundleLabel" id="sec-lot">
	<span class="formLabelText"><span id="mi-n4">3</span>. Accession and shelf</span>
	<div class="bundleContainer">
		<div class="caItemList">
			<div class="labelInfo">
				<div class="mi-grid">
					<div class="formLabel">
						<div class="mi-split"><label for="mi-lot">Accession lot</label> <button type="button" class="mi-link" id="mi-newlot-link">+ new lot</button></div>
						<select id="mi-lot"></select>
						<div id="mi-newlot-flag" style="display:none">New lot <b id="mi-newlot-no"></b>, created when you save</div>
					</div>
					<div class="formLabel">
						<label for="mi-idno">Accession number</label><br/>
						<input type="text" id="mi-idno" autocomplete="off">
						<div class="mi-meta" id="mi-idno-msg"></div>
					</div>
					<div class="formLabel">
						<label for="mi-location">Shelf / storage location</label><br/>
						<select id="mi-location"></select>
					</div>
					<div class="formLabel">
						<label for="mi-condition">Condition</label><br/>
						<select id="mi-condition"></select>
					</div>
				</div>
			</div>

			<div class="labelInfo" id="mi-newlot" style="display:none">
				<div class="mi-grid mi-nl1">
					<div class="formLabel"><label for="mi-nl-year">Lot number</label><br/><span class="mi-lotno"><input type="text" id="mi-nl-year" maxlength="4" autocomplete="off" placeholder="Year"><span>.</span><input type="text" id="mi-nl-batch" maxlength="6" autocomplete="off" placeholder="Batch" title="Numbered automatically. Change it only to use a different number."></span></div>
					<div class="formLabel"><label for="mi-nl-name">Lot name / description</label><br/><input type="text" id="mi-nl-name" placeholder="Optional if Donor 1 filled (e.g. Jane Smith donation)"></div>
					<div class="formLabel"><label for="mi-nl-type">Arrived as</label><br/><select id="mi-nl-type"></select></div>
				</div>
				<div class="mi-grid mi-nl3" style="margin-top:4px">
					<div class="formLabel"><label for="mi-nl-status">Lot status</label><br/><select id="mi-nl-status"></select></div>
					<div class="formLabel"><label for="mi-nl-deed-date">Deed of gift signed date</label><br/><input type="date" id="mi-nl-deed-date"></div>
					<div class="formLabel"><label for="mi-nl-iuf">Sent to IU Foundation?</label><br/><select id="mi-nl-iuf"></select></div>
				</div>
				<div class="mi-grid mi-nl2" style="margin-top:4px">
					<div class="formLabel"><label for="mi-nl-donor">Donor 1 (optional)</label><br/><span class="mi-ta"><input type="text" id="mi-nl-donor" autocomplete="off" placeholder="Search donor or enter new"><div id="mi-donor-sug" class="mi-tasug" style="display:none"></div></span></div>
					<div class="formLabel"><label for="mi-nl-donor-type">Donor 1 is</label><br/><select id="mi-nl-donor-type"></select></div>
				</div>
				<div class="mi-grid mi-nl4" style="margin-top:4px">
					<div class="formLabel"><label for="mi-nl-email">Donor 1 E-mail (optional)</label><br/><input type="email" id="mi-nl-email" placeholder="donor@example.com"></div>
					<div class="formLabel"><label for="mi-nl-phone1">Phone 1 (optional)</label><br/><input type="tel" id="mi-nl-phone1" placeholder="(317) 555-0100"></div>
					<div class="formLabel"><label for="mi-nl-phone2">Phone 2 (optional)</label><br/><input type="tel" id="mi-nl-phone2" placeholder="Secondary phone"></div>
				</div>
				<div class="mi-grid mi-nl2" style="margin-top:4px">
					<div class="formLabel"><label for="mi-nl-donor2">Donor 2 / Co-donor(s) (optional, comma-separated)</label><br/><span class="mi-ta"><input type="text" id="mi-nl-donor2" autocomplete="off" placeholder="Search or enter additional donor(s)"><div id="mi-donor2-sug" class="mi-tasug" style="display:none"></div></span></div>
					<div class="formLabel"><label for="mi-nl-donor2-type">Donor 2 is</label><br/><select id="mi-nl-donor2-type"></select></div>
				</div>
				<div class="mi-grid mi-nl2" style="margin-top:4px">
					<div class="formLabel"><label for="mi-nl-onbehalf">On behalf of (if different, optional)</label><br/><span class="mi-ta"><input type="text" id="mi-nl-onbehalf" autocomplete="off" placeholder="Studio, organization, or person represented"><div id="mi-onbehalf-sug" class="mi-tasug" style="display:none"></div></span></div>
					<div class="formLabel"><label for="mi-nl-onbehalf-type">On behalf is</label><br/><select id="mi-nl-onbehalf-type"></select></div>
				</div>
				<div class="mi-meta" id="mi-nl-donor-msg"></div>
				<div class="mi-meta" id="mi-nl-idno-msg"></div>
				<div style="margin-top:6px; display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
					<button type="button" class="mi-btn2" id="mi-nl-saveonly">Save batch only (no item yet)</button>
					<span class="mi-meta" style="margin-top:0">Record a batch without items yet, or keep open to save together with your first item.</span>
				</div>
			</div>

			<div class="labelInfo">
				<div class="mi-compact">
					<div class="formLabel"><label for="mi-cnotes">Condition / Catalog Notes</label><br/><input type="text" id="mi-cnotes" placeholder="Scratches, sticker residue, untested..."></div>
					<div class="formLabel"><label for="mi-tagged">Labeled</label><br/><select id="mi-tagged"></select></div>
					<div class="formLabel"><label for="mi-tag-status">Label Notes</label><br/><select id="mi-tag-status"></select></div>
				</div>
			</div>
		</div>
	</div>
</div>
