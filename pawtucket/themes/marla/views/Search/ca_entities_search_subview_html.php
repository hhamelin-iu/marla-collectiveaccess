<?php
/* ----------------------------------------------------------------------
 * themes/marla/views/Search/ca_entities_search_subview_html.php :
 * Compact Creators & Publishers chip cloud in MultiSearch.
 * Clicking a chip searches Playable Works for that developer/publisher.
 * ----------------------------------------------------------------------
 */

	$qr_results         = $this->getVar('result');
	$vn_start           = (int)$this->getVar('start');
	$vn_hits_per_block  = 24;
	$vn_total_hits      = (int)$qr_results->numHits();

	if ($vn_total_hits > 0) {
		$qr_results->seek($vn_start);
?>
		<div class="marla-search-section-header">
			<div>
				<h2 class="marla-search-section-title">
					<i class="fa fa-building-o" aria-hidden="true" style="color:#990000;"></i>
					Related Creators &amp; Publishers <span class="marla-search-section-count">(<?= $vn_total_hits; ?>)</span>
				</h2>
				<p class="marla-search-section-subtitle">
					Developers, publishers, and contributors associated with matching works. Select a studio to browse its playable works.
				</p>
			</div>
		</div>

		<div class="marla-entity-chips">
<?php
		$vn_count = 0;
		while ($qr_results->nextHit()) {
			$vn_entity_id = (int)$qr_results->get('ca_entities.entity_id');
			$vs_name = trim((string)$qr_results->get('ca_entities.preferred_labels.displayname'));
			if (!$vn_entity_id || $vs_name === '') { continue; }
			$vs_work_browse_url = caNavUrl($this->request, '', 'Browse', 'occurrences', ['facet' => 'entity_facet', 'id' => $vn_entity_id]);
?>
			<a href="<?= $vs_work_browse_url; ?>" class="marla-badge marla-badge--tag marla-entity-chip" target="_self" title="Browse playable works linked to <?= htmlspecialchars($vs_name); ?>">
				<i class="fa fa-code" aria-hidden="true"></i>
				<span><?= htmlspecialchars($vs_name); ?></span>
			</a>
<?php
			$vn_count++;
			if ($vn_count >= $vn_hits_per_block) { break; }
		}
?>
		</div>
<?php
	}
?>
