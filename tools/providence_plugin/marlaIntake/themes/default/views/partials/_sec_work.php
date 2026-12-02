<?php
/**
 * Step 2 (conditional): Draft Canonical Catalog Record (ca_occurrences / Work) created on Save.
 */
?>
<div class="bundleLabel" id="mi-work" style="display:none">
	<span class="formLabelText">1b. New Catalog Record <span class="mi-hint" id="mi-work-note"></span></span>
	<span class="iconButton"><button type="button" class="mi-link" id="mi-change2">Search again</button></span>
	<div class="bundleContainer">
		<div class="caItemList">
			<div class="labelInfo">
				<div class="mi-meta" style="margin:0 0 6px">Shared across copies. Edit any field; use + source to credit manual changes.</div>

				<div class="mi-grid">
					<div class="mi-f" data-key="title">
						<div class="formLabel"><label for="mi-w-title">Title</label> <a href="#" class="mi-link mi-srclink">+ source</a></div>
						<div class="mi-ctl"><input type="text" id="mi-w-title"><a href="#" class="mi-link mi-pencil" title="Edit this" aria-label="Edit this">&#9998;</a></div>
						<input type="text" class="mi-credit" id="mi-c-title" placeholder="Source?" aria-label="Source for title" style="display:none">
					</div>
					<div class="mi-f" data-key="date">
						<div class="formLabel"><label for="mi-w-date">Date Issued</label> <a href="#" class="mi-link mi-srclink">+ source</a></div>
						<div class="mi-ctl"><input type="text" id="mi-w-date" placeholder="e.g. 1991, 2016-02-26"><a href="#" class="mi-link mi-pencil" title="Edit this" aria-label="Edit this">&#9998;</a></div>
						<input type="text" class="mi-credit" id="mi-c-date" placeholder="Source?" aria-label="Source for date issued" style="display:none">
					</div>
					<div class="mi-f" data-key="dev">
						<div class="formLabel"><label for="mi-w-dev" id="mi-w-dev-label">Creator(s) <span class="mi-hint">(comma-separated)</span></label> <a href="#" class="mi-link mi-srclink">+ source</a></div>
						<div class="mi-ctl"><input type="text" id="mi-w-dev" list="mi-entity-list" placeholder="e.g. Nintendo, HAL Laboratory, 8BitDo"><a href="#" class="mi-link mi-pencil" title="Edit this" aria-label="Edit this">&#9998;</a></div>
						<input type="text" class="mi-credit" id="mi-c-dev" placeholder="Source?" aria-label="Source for creators" style="display:none">
					</div>
					<div class="mi-f" data-key="pub">
						<div class="formLabel"><label for="mi-w-pub" id="mi-w-pub-label">Publisher(s) <span class="mi-hint">(comma-separated)</span></label> <a href="#" class="mi-link mi-srclink">+ source</a></div>
						<div class="mi-ctl"><input type="text" id="mi-w-pub" list="mi-entity-list" placeholder="e.g. Sega, Nintendo, DK Publishing"><a href="#" class="mi-link mi-pencil" title="Edit this" aria-label="Edit this">&#9998;</a></div>
						<input type="text" class="mi-credit" id="mi-c-pub" placeholder="Source?" aria-label="Source for publishers" style="display:none">
					</div>
				</div>

				<div class="mi-f" data-key="alts" style="margin-top:6px">
					<div class="formLabel"><label for="mi-w-alts">Alternative Title(s) <span class="mi-hint">(one per line)</span></label> <a href="#" class="mi-link mi-srclink">+ source</a></div>
					<div class="mi-ctl mi-ctl-ta"><textarea id="mi-w-alts" rows="2"></textarea><a href="#" class="mi-link mi-pencil" title="Edit this" aria-label="Edit this">&#9998;</a></div>
					<input type="text" class="mi-credit" id="mi-c-alts" placeholder="Source?" aria-label="Source for alternative titles" style="display:none">
				</div>

				<div class="mi-f" data-key="desc" style="margin-top:6px">
					<div class="formLabel"><label for="mi-w-desc">Description</label> <a href="#" class="mi-link mi-srclink">+ source</a></div>
					<div class="mi-ctl mi-ctl-ta"><textarea id="mi-w-desc" rows="3"></textarea><a href="#" class="mi-link mi-pencil" title="Edit this" aria-label="Edit this">&#9998;</a></div>
					<input type="text" class="mi-credit" id="mi-c-desc" placeholder="Source?" aria-label="Source for description" style="display:none">
				</div>

				<div class="mi-f" data-key="platforms" id="mi-w-plat-wrap" style="margin-top:6px">
					<div class="formLabel"><span>Platforms / compatible systems</span> <a href="#" class="mi-link mi-srclink">+ source</a></div>
					<div id="mi-w-plats" class="mi-chips"></div>
					<div id="mi-w-sug" class="mi-chips" style="margin-top:4px"></div>
					<div class="mi-addplat">
						<input type="text" id="mi-w-plat-add" list="mi-plat-list" placeholder="Add a platform..." aria-label="Add a platform">
						<button type="button" class="mi-btn2" id="mi-w-plat-btn">Add</button>
					</div>
					<datalist id="mi-plat-list"></datalist>
					<datalist id="mi-entity-list"></datalist>
					<input type="text" class="mi-credit" id="mi-c-platforms" placeholder="Source?" aria-label="Source for platforms" style="display:none">
				</div>

				<div class="mi-f" data-key="cover" style="margin-top:6px">
					<div class="formLabel"><span>Reference image / cover art</span> <a href="#" class="mi-link mi-srclink">+ source</a></div>
					<div id="mi-covers" class="mi-covers"></div>
					<div id="mi-sgdb" style="margin-top:6px">
						<span class="mi-meta">None loaded.</span>
						<button type="button" class="mi-btn2" id="mi-sgdb-load" style="margin-left:8px">Load from SteamGridDB</button>
						<span id="mi-sgdb-match" style="display:none; margin-left:8px"></span>
					</div>
					<input type="file" id="mi-cover-file" aria-label="Upload a cover image" accept="image/jpeg,image/png,image/gif,image/webp" style="display:none; margin-top:6px">
					<input type="text" class="mi-credit" id="mi-c-cover" placeholder="Cover source?" aria-label="Source for cover image" style="display:none">
				</div>
			</div>
		</div>
	</div>
</div>
