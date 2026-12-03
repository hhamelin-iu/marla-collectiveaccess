<?php
/* ----------------------------------------------------------------------
 * themes/marla/views/Browse/browse_results_list_html.php :
 * MARLA styled horizontal list view for Browse/Search results
 * ----------------------------------------------------------------------
 */
	$qr_res 			= $this->getVar('result');
	$va_facets 			= $this->getVar('facets');
	$va_criteria 		= $this->getVar('criteria');
	$vs_browse_key 		= $this->getVar('key');
	$va_access_values 	= caGetUserAccessValues($this->request);
	$vn_hits_per_block 	= (int)$this->getVar('hits_per_block');
	$vn_start		 	= (int)$this->getVar('start');
	$vn_row_id		 	= (int)$this->getVar('row_id');
	$vb_row_id_loaded 	= !$vn_row_id;

	$vs_current_view	= $this->getVar('view');
	$vs_current_sort	= $this->getVar('sort');
	$vs_table 			= $this->getVar('table');
	$vs_pk				= $this->getVar('primaryKey');
	$o_config 			= $this->getVar("config");
	$va_options			= $this->getVar('options');

	$o_icons_conf = caGetIconsConfig();
	if(!($vs_default_placeholder = $o_icons_conf->get("placeholder_media_icon"))){
		$vs_default_placeholder = "<i class='fa fa-image fa-2x' aria-label='placeholder image'></i>";
	}
	$vs_default_placeholder_tag = "<div class='bResultItemImgPlaceholder'>".$vs_default_placeholder."</div>";

	if ($vn_start < $qr_res->numHits()) {
		$vn_c = 0;
		$vn_results_output = 0;
		$qr_res->seek($vn_start);

		$va_images = [];
		if ($vs_table != 'ca_objects') {
			$va_ids = [];
			while($qr_res->nextHit() && ($vn_c < $vn_hits_per_block)) {
				$va_ids[] = $qr_res->get($vs_pk);
				$vn_c++;
			}
			$va_images = caGetDisplayImagesForAuthorityItems($vs_table, $va_ids, [
				'version' => 'small',
				'relationshipTypes' => caGetOption('selectMediaUsingRelationshipTypes', $va_options, null),
				'objectTypes' => caGetOption('selectMediaUsingTypes', $va_options, null),
				'checkAccess' => $va_access_values
			]);
			$vn_c = 0;
			$qr_res->seek($vn_start);
		}

		$t_list_item = new ca_list_items();
		print "<div class='col-xs-12 marla-list-results'>";
		while($qr_res->nextHit()) {
			if($vn_c == $vn_hits_per_block){
				if($vb_row_id_loaded){ break; }
				$vn_c = 0;
			}
			$vn_id = $qr_res->get("{$vs_table}.{$vs_pk}");
			if($vn_id == $vn_row_id){ $vb_row_id_loaded = true; }

			$vs_raw_title = $qr_res->get("{$vs_table}.preferred_labels");
			$vs_display_title = $vs_raw_title;
			if ($vs_table === 'ca_objects' && $vs_raw_title) {
				if (preg_match('/^\[(.*?)\](?:\s*(?:Game Box|Game Disc.*|Cartridge.*))?$/i', $vs_raw_title, $va_m)) {
					$vs_display_title = trim($va_m[1]);
				}
			}
			$vs_detail_url = caDetailUrl($this->request, $vs_table, $vn_id);
			$vs_label_detail_link = caDetailLink($this->request, $vs_display_title, '', $vs_table, $vn_id);

			$vs_thumbnail = '';
			if ($vs_table == 'ca_objects') {
				if(!($vs_thumbnail = $qr_res->get('ca_object_representations.media.small', ['checkAccess' => $va_access_values]))){
					$t_list_item->load($qr_res->get("type_id"));
					$vs_typecode = $t_list_item->get("idno");
					$vs_type_placeholder = caGetPlaceholder($vs_typecode, "placeholder_media_icon");
					$vs_thumbnail = "<div class='bResultItemImgPlaceholder'>" . ($vs_type_placeholder ?: $vs_default_placeholder) . "</div>";
				}
			} else {
				$vs_thumbnail = !empty($va_images[$vn_id]) ? $va_images[$vn_id] : $vs_default_placeholder_tag;
			}
			$vs_rep_detail_link = caDetailLink($this->request, $vs_thumbnail, '', $vs_table, $vn_id, null, ['tabindex' => '-1', 'aria-hidden' => 'true']);

			$vs_meta_html = marlaGetGameMetaHtml($qr_res, $vs_table);
			$vs_plat_raw = $qr_res->get("{$vs_table}.platform");
			if (!$vs_plat_raw && $vs_table === 'ca_objects') {
				$vs_plat_raw = $qr_res->get('ca_occurrences.platform');
			}
			$vs_platforms_html = marlaGetPlatformIconsHtml($vs_plat_raw, $this->request->getThemeUrlPath());

			if ($vs_table === 'ca_occurrences') {
				$vs_owned_html = '';
				$vs_platforms_html = marlaGetWorkPlatformsHtml($qr_res, $this->request->getThemeUrlPath());
			} elseif ($vs_table === 'ca_objects' && function_exists('marlaGetArtifactHoldingHtml')) {
				$vs_owned_html = marlaGetArtifactHoldingHtml($qr_res);
			} else {
				$vs_owned_html = '';
			}
?>
			<div class="marla-list-item" id="row<?= (int)$vn_id; ?>">
				<div class="marla-list-item__thumb"><?= $vs_rep_detail_link; ?></div>
				<div class="marla-list-item__body">
					<div class="marla-list-item__title"><?= $vs_label_detail_link; ?></div>
					<?= $vs_meta_html; ?>
					<?= $vs_owned_html; ?>
					<?= $vs_platforms_html; ?>
				</div>
				<div class="marla-list-item__action">
					<a class="marla-list-item__btn" href="<?= htmlspecialchars($vs_detail_url); ?>">View &rarr;</a>
				</div>
			</div>
<?php
			$vn_c++;
			$vn_results_output++;
		}
		print "</div>";
		print "<div style='clear:both'></div>".caNavLink($this->request, _t('Next %1', $vn_hits_per_block), 'jscroll-next', '*', '*', '*', ['s' => $vn_start + $vn_results_output, 'key' => $vs_browse_key, 'view' => $vs_current_view, 'sort' => $vs_current_sort, '_advanced' => $this->getVar('is_advanced') ? 1 : 0]);
	}
?>
