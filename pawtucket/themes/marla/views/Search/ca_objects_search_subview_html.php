<?php
/* ----------------------------------------------------------------------
 * themes/marla/views/Search/ca_objects_search_subview_html.php :
 * Renders Physical Artifacts (ca_objects) in MultiSearch as a responsive
 * 4-column card grid. Prioritizes non-game artifacts (consoles, peripherals,
 * books/guides, tabletop games, merch), regional title variants, and
 * multi-copy lab holdings so the section complements Playable Works
 * rather than duplicating 1-to-1 single-copy game cards verbatim.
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
	$vs_full_url        = caNavUrl($this->request, '', 'Search', 'objects', ['search' => $vs_clean_search]);

	$o_icons_conf = caGetIconsConfig();
	if (!($vs_default_placeholder = $o_icons_conf->get("placeholder_media_icon"))) {
		$vs_default_placeholder = "<i class='fa fa-image fa-2x' aria-label='placeholder image'></i>";
	}
	$vs_default_placeholder_tag = "<div class='bResultItemImgPlaceholder'>".$vs_default_placeholder."</div>";

	$vn_total_hits = (int)$qr_results->numHits();
	if ($vn_total_hits > 0) {
		$t_list_item = new ca_list_items();

		// First pass (up to 48 hits): count copies per Work and classify cards so
		// hardware, books, accessories, merch, regional variants, and multi-copy
		// holdings surface ahead of 1-to-1 single-copy game cards already shown in Playable Works.
		$va_rows = [];
		$va_occ_counts = [];
		$qr_results->seek($vn_start);
		$vn_scan = 0;
		while ($qr_results->nextHit() && $vn_scan < 48) {
			$vn_id = (int)$qr_results->get('ca_objects.object_id');
			$vn_occ_id = (int)$qr_results->get('ca_occurrences.occurrence_id');
			if ($vn_occ_id > 0) {
				$va_occ_counts[$vn_occ_id] = ($va_occ_counts[$vn_occ_id] ?? 0) + 1;
			}
			$vs_raw_title = $qr_results->get('ca_objects.preferred_labels.name') ?: 'Untitled Artifact';
			$vs_display_title = $vs_raw_title;
			if (preg_match('/^\[(.*?)\](?:\s*(?:Game Box|Game Disc.*|Cartridge.*))?$/i', $vs_raw_title, $va_m)) {
				$vs_display_title = trim($va_m[1]);
			}
			$vs_occ_title = trim((string)$qr_results->get('ca_occurrences.preferred_labels.name'));
			$t_list_item->load($qr_results->get("type_id"));
			$vs_typecode = (string)$t_list_item->get("idno");

			if (!($vs_thumbnail = $qr_results->get('ca_object_representations.media.medium', ["checkAccess" => $va_access_values]))) {
				if ($vs_type_placeholder = caGetPlaceholder($vs_typecode, "placeholder_media_icon")) {
					$vs_thumbnail = "<div class='bResultItemImgPlaceholder'>".$vs_type_placeholder."</div>";
				} else {
					$vs_thumbnail = $vs_default_placeholder_tag;
				}
			}

			$vs_plat_raw = $qr_results->get('ca_objects.platform');
			if (!$vs_plat_raw) {
				$vs_plat_raw = $qr_results->get('ca_occurrences.platform');
			}

			$va_rows[] = [
				'id' => $vn_id,
				'occ_id' => $vn_occ_id,
				'typecode' => $vs_typecode,
				'display_title' => $vs_display_title,
				'occ_title' => $vs_occ_title,
				'label_link' => caDetailLink($this->request, $vs_display_title, '', 'ca_objects', $vn_id),
				'rep_link' => caDetailLink($this->request, $vs_thumbnail, '', 'ca_objects', $vn_id),
				'source_badge' => marlaGetThumbnailSourceBadgeHtml($qr_results, 'ca_objects', $vs_thumbnail, $this->request, $vn_id),
				'meta_html' => marlaGetGameMetaHtml($qr_results, 'ca_objects'),
				'holding_html' => function_exists('marlaGetArtifactHoldingHtml') ? marlaGetArtifactHoldingHtml($qr_results) : '',
				'platforms_html' => marlaGetPlatformIconsHtml($vs_plat_raw, $this->request->getThemeUrlPath()),
			];
			$vn_scan++;
		}

		$va_tier_non_game = [];
		$va_tier_variants = [];
		$va_tier_standard = [];
		foreach ($va_rows as $va_r) {
			$vb_is_non_game = ($va_r['typecode'] !== '' && $va_r['typecode'] !== 'game_release');
			$vb_is_unlinked = ($va_r['occ_id'] === 0);
			$vb_is_multicopy = ($va_r['occ_id'] > 0 && ($va_occ_counts[$va_r['occ_id']] ?? 0) > 1);
			$vb_is_variant_title = ($va_r['occ_title'] !== '' && strcasecmp($va_r['display_title'], $va_r['occ_title']) !== 0);
			if ($vb_is_non_game || $vb_is_unlinked) {
				$va_tier_non_game[] = $va_r;
			} elseif ($vb_is_variant_title || $vb_is_multicopy) {
				$va_tier_variants[] = $va_r;
			} else {
				$va_tier_standard[] = $va_r;
			}
		}

		// Show non-game physical artifacts (hardware, accessories, books, tabletop, merch) first,
		// then regional variants / multi-copy holdings, then standard game releases up to $vn_hits_per_block
		$va_display_rows = array_slice(array_merge($va_tier_non_game, $va_tier_variants, $va_tier_standard), 0, $vn_hits_per_block);
?>
		<div class="marla-search-section-header">
			<div>
				<h2 class="marla-search-section-title">
					<a href="<?= $vs_full_url; ?>" target="_self">
						<i class="fa fa-archive" aria-hidden="true" style="color:#990000;"></i>
						Physical Artifacts in Lab <span class="marla-search-section-count">(<?= $vn_total_hits; ?>)</span>
					</a>
				</h2>
				<p class="marla-search-section-subtitle">
					Concrete consoles, accessories, books, tabletop sets, regional variants, and individual accessioned copies held in the archive.
				</p>
			</div>
			<a class="rvt-button rvt-button--secondary marla-search-section-cta" href="<?= $vs_full_url; ?>" target="_self">
				<i class="fa fa-sliders" aria-hidden="true"></i>&nbsp;Filter &amp; View All <?= $vn_total_hits; ?> <?= ($vn_total_hits === 1) ? 'Artifact' : 'Artifacts'; ?> &rarr;
			</a>
		</div>

		<div class="marla-multisearch-grid">
<?php
		foreach ($va_display_rows as $va_r) {
?>
			<div class="marla-multisearch-card-col">
				<div class="bResultItem" id="objRow<?= (int)$va_r['id']; ?>">
					<div class="bResultItemContent">
						<div class="text-center bResultItemImg"><?= $va_r['rep_link'] . $va_r['source_badge']; ?></div>
						<div class="bResultItemText">
							<div class="bResultItemTitle"><?= $va_r['label_link']; ?></div>
							<?= $va_r['meta_html']; ?>
							<?= $va_r['holding_html']; ?>
							<?= $va_r['platforms_html']; ?>
						</div>
					</div>
				</div>
			</div>
<?php
		}
?>
		</div>

<?php if ($vn_total_hits > count($va_display_rows)) { ?>
		<div class="marla-search-section-footer">
			<a class="rvt-button rvt-button--secondary" href="<?= $vs_full_url; ?>" target="_self">
				Explore &amp; Filter All <?= $vn_total_hits; ?> Physical Artifacts &rarr;
			</a>
		</div>
<?php } ?>
<?php
	}
?>
