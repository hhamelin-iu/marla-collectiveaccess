<?php
/* ----------------------------------------------------------------------
 * themes/marla/views/Search/ca_occurrences_search_subview_html.php :
 * Renders Playable Works (ca_occurrences) in MultiSearch as a rich 4-column
 * visual card grid (3:4 cover art, Year • Developer, "In lab" owned
 * platforms, and historical release platform icons) instead of a 3-row
 * text-only authority scroller.
 * ----------------------------------------------------------------------
 */

	$qr_results         = $this->getVar('result');
	$va_block_info      = $this->getVar('blockInfo');
	$vs_block           = $this->getVar('block');
	$vn_start           = (int)$this->getVar('start');
	$vn_hits_per_block  = (int)$this->getVar('itemsPerPage') ?: 8;
	$vs_search          = (string)$this->getVar('search');
	$va_access_values   = caGetUserAccessValues($this->request);
	$vs_clean_search    = str_replace("/", "", $vs_search);
	$vs_full_url        = caNavUrl($this->request, '', 'Search', 'occurrences', ['search' => $vs_clean_search]);

	$o_icons_conf = caGetIconsConfig();
	if (!($vs_default_placeholder = $o_icons_conf->get("placeholder_media_icon"))) {
		$vs_default_placeholder = "<i class='fa fa-image fa-2x' aria-label='placeholder image'></i>";
	}
	$vs_default_placeholder_tag = "<div class='bResultItemImgPlaceholder'>".$vs_default_placeholder."</div>";

	$vn_total_hits = (int)$qr_results->numHits();
	if ($vn_total_hits > 0) {
		// Pre-fetch vertical 3:4 display images for the first page of Works
		$va_ids = [];
		$vn_c = 0;
		$qr_results->seek($vn_start);
		while ($qr_results->nextHit() && ($vn_c < $vn_hits_per_block)) {
			$va_ids[] = (int)$qr_results->get('ca_occurrences.occurrence_id');
			$vn_c++;
		}
		$va_images = caGetDisplayImagesForAuthorityItems('ca_occurrences', $va_ids, [
			'version' => 'medium',
			'checkAccess' => $va_access_values
		]);
		$qr_results->seek($vn_start);
?>
		<div class="marla-search-section-header">
			<div>
				<h2 class="marla-search-section-title">
					<a href="<?= $vs_full_url; ?>" target="_self">
						<i class="fa fa-gamepad" aria-hidden="true" style="color:#990000;"></i>
						Playable Works <span class="marla-search-section-count">(<?= $vn_total_hits; ?>)</span>
					</a>
				</h2>
				<p class="marla-search-section-subtitle">
					Canonical game titles &amp; intellectual properties, showing platforms held in the MARLA lab and all historical releases.
				</p>
			</div>
			<a class="rvt-button rvt-button--secondary marla-search-section-cta" href="<?= $vs_full_url; ?>" target="_self">
				<i class="fa fa-sliders" aria-hidden="true"></i>&nbsp;Filter &amp; View All <?= $vn_total_hits; ?> <?= ($vn_total_hits === 1) ? 'Work' : 'Works'; ?> &rarr;
			</a>
		</div>

		<div class="marla-multisearch-grid">
<?php
		$vn_count = 0;
		while ($qr_results->nextHit()) {
			$vn_id = (int)$qr_results->get('ca_occurrences.occurrence_id');
			$vs_title = $qr_results->get('ca_occurrences.preferred_labels.name') ?: 'Untitled Work';
			$vs_label_detail_link = caDetailLink($this->request, $vs_title, '', 'ca_occurrences', $vn_id);

			$vs_thumbnail = !empty($va_images[$vn_id]) ? $va_images[$vn_id] : $vs_default_placeholder_tag;
			$vs_rep_detail_link = caDetailLink($this->request, $vs_thumbnail, '', 'ca_occurrences', $vn_id, null, ['tabindex' => '-1', 'aria-hidden' => 'true']);

			$vs_meta_html = marlaGetGameMetaHtml($qr_results, 'ca_occurrences');
			$vs_owned_html = marlaGetOwnedLineHtml($qr_results);
			$vs_plat_raw = $qr_results->get('ca_occurrences.platform');
			$vs_platforms_html = marlaGetPlatformIconsHtml($vs_plat_raw, $this->request->getThemeUrlPath());
			if ($vs_owned_html && $vs_platforms_html) {
				$vs_platforms_html = str_replace("<div class='bResultItemPlatforms'>", "<div class='bResultItemPlatforms' aria-label='Released on' title='Released on (all platforms)'>", $vs_platforms_html);
			}
			$vs_source_badge_html = marlaGetThumbnailSourceBadgeHtml($qr_results, 'ca_occurrences', $vs_thumbnail, $this->request, $vn_id);
?>
			<div class="marla-multisearch-card-col">
				<div class="bResultItem" id="occRow<?= $vn_id; ?>">
					<div class="bResultItemContent">
						<div class="text-center bResultItemImg"><?= $vs_rep_detail_link . $vs_source_badge_html; ?></div>
						<div class="bResultItemText">
							<div class="bResultItemTitle"><?= $vs_label_detail_link; ?></div>
							<?= $vs_meta_html; ?>
							<?= $vs_owned_html; ?>
							<?= $vs_platforms_html; ?>
						</div>
					</div>
				</div>
			</div>
<?php
			$vn_count++;
			if ($vn_count >= $vn_hits_per_block) { break; }
		}
?>
		</div>

<?php if ($vn_total_hits > $vn_count) { ?>
		<div class="marla-search-section-footer">
			<a class="rvt-button rvt-button--secondary" href="<?= $vs_full_url; ?>" target="_self">
				Explore &amp; Filter All <?= $vn_total_hits; ?> Playable Works &rarr;
			</a>
		</div>
<?php } ?>
<?php
	}
?>
