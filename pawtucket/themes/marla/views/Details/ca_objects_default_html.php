<?php
/* ----------------------------------------------------------------------
 * themes/default/views/Details/ca_objects_default_html.php : 
 * MARLA ROM Collection Object Detail View
 * ----------------------------------------------------------------------
 * CollectiveAccess
 * Open-source collections management software
 * ----------------------------------------------------------------------
 */

	$t_object 			= $this->getVar("item");
	$va_comments 		= $this->getVar("comments");
	$va_tags 			= $this->getVar("tags_array");
	$vn_comments_enabled = $this->getVar("commentsEnabled");
	$vn_share_enabled 	= $this->getVar("shareEnabled");
	$vn_pdf_enabled 	= $this->getVar("pdfEnabled");
	$vn_id 				= (int)$t_object->get('ca_objects.object_id');
	$va_access_values 	= caGetUserAccessValues($this->request);
	$vs_obj_win_title   = trim((string)$t_object->get('ca_objects.preferred_labels'));
	$vs_obj_win_idno    = trim((string)$t_object->get('ca_objects.idno'));
	if ($vs_obj_win_title !== '') {
		MetaTagManager::setWindowTitle($vs_obj_win_title . ($vs_obj_win_idno !== '' ? " ({$vs_obj_win_idno})" : '') . ' | MARLA ROM Collection');
	}

	if (!function_exists('marlaCleanPartTitle')) {
		function marlaCleanPartTitle($title_raw) {
			if (preg_match('/^\[.*?\]\s*(.*)$/', $title_raw, $m)) {
				return trim($m[1]);
			}
			return $title_raw;
		}
	}

	if (!function_exists('marlaFormatPartType')) {
		function marlaFormatPartType($part_code_raw) {
			if (preg_match('~^([A-F])\s*-\s*([^(/]+)~', $part_code_raw, $m)) {
				return "Part " . $m[1] . ": " . trim($m[2]);
			}
			return $part_code_raw ?: 'Component Part';
		}
	}

	// Object category info
	$vn_type_id = (int)$t_object->get('ca_objects.type_id');
	$vs_type_name = $t_object->getTypeName();
	$vs_type_browse_url = caNavUrl($this->request, '', 'Browse', 'objects', ['facet' => 'type_facet', 'id' => $vn_type_id]);

	// Classification tags (read raw item_ids directly via getAttributesByElement)
	$va_classifications = [];
	foreach (($t_object->getAttributesByElement('marla_classification') ?: []) as $o_attr) {
		foreach ($o_attr->getValues() as $o_val) {
			$vn_item_id = (int)$o_val->getItemID();
			if (!$vn_item_id) { continue; }
			$vs_label = trim((string)caGetListItemByIDForDisplay($vn_item_id));
			if ($vs_label === '') { continue; }
			$va_classifications[] = [
				'id' => $vn_item_id,
				'label' => $vs_label,
			];
		}
	}

	// Platform info & icons (read raw item_id directly instead of reverse-looking up display text)
	$vn_platform_id = 0;
	foreach (($t_object->getAttributesByElement('platform') ?: []) as $o_attr) {
		foreach ($o_attr->getValues() as $o_val) {
			$vn_platform_id = (int)$o_val->getItemID();
			if ($vn_platform_id) { break 2; }
		}
	}
	$vs_platform = $t_object->get('ca_objects.platform', ['convertCodesToDisplayText' => true]);
	$vs_platform_browse_url = $vn_platform_id ? caNavUrl($this->request, '', 'Browse', 'objects', ['facet' => 'platform_facet', 'id' => $vn_platform_id]) : null;
	$vs_platform_icons_html = $vs_platform ? marlaGetPlatformIconsHtml($vs_platform, $this->request->getThemeUrlPath()) : '';

	// Parent / Child relationship
	$vn_parent_id = (int)$t_object->get('ca_objects.parent_id');
	$t_parent = null;
	if ($vn_parent_id > 0) {
		$t_parent = new ca_objects($vn_parent_id);
	}

	// Children (component parts)
	$va_children = $t_object->getHierarchyChildren();

	$va_display_parts = [];
	$vs_parts_heading = "";
	$vs_parts_subheading = "";
	if (is_array($va_children) && sizeof($va_children) > 0) {
		$va_display_parts = $va_children;
		$vs_parts_heading = "Parts";
		$vs_parts_subheading = "Physical parts included with this item";
	} elseif ($t_parent && $t_parent->getPrimaryKey()) {
		$va_siblings = $t_parent->getHierarchyChildren();
		if (is_array($va_siblings) && sizeof($va_siblings) > 1) {
			$va_display_parts = $va_siblings;
			$vs_parts_heading = "All Parts in this Set";
			$vs_parts_subheading = "Part of " . htmlspecialchars($t_parent->get('ca_objects.preferred_labels'));
		}
	}

	// Storage & Location
	$vs_storage_location = $t_object->get('ca_storage_locations.preferred_labels', ['delimiter' => ' ➔ ']);

	// Tag status
	$vs_tagged_flag = $t_object->get('ca_objects.tagged_flag', ['convertCodesToDisplayText' => true]);
	$vs_tag_status = $t_object->get('ca_objects.tag_status', ['convertCodesToDisplayText' => true]);

	// Condition
	$vs_condition_grade = $t_object->get('ca_objects.condition_grade', ['convertCodesToDisplayText' => true]);
	$vs_condition_notes = $t_object->get('ca_objects.condition_notes');

	// External Authorities
	$vs_mobygames_id = $t_object->get('ca_objects.mobygames_id');
	$vs_consolevariations_id = $t_object->get('ca_objects.consolevariations_id');
	$vs_bgg_id = $t_object->get('ca_objects.bgg_id');
	$vs_isbn = $t_object->get('ca_objects.isbn');
	$vs_upc = $t_object->get('ca_objects.upc_barcode');
	$vs_serial = $t_object->get('ca_objects.serial_number');
	$vs_mpn = $t_object->get('ca_objects.model_part_number');
	$vs_source_url = $t_object->get('ca_objects.source_url');
	$vs_attribution = $t_object->get('ca_objects.attribution_note');

	// Next / Previous navigation
	$vs_prev_url = $this->getVar('previousURL');
	$vn_prev_id = (int)$this->getVar('previousID');
	$vs_next_url = $this->getVar('nextURL');
	$vn_next_id = (int)$this->getVar('nextID');

	$vs_prev_title = '';
	if ($vn_prev_id > 0) {
		$t_prev = new ca_objects($vn_prev_id);
		if ($t_prev && $t_prev->getPrimaryKey()) {
			$vs_prev_title = $t_prev->get('ca_objects.preferred_labels');
			if (!$vs_prev_title) {
				$vs_prev_title = $t_prev->get('ca_objects.preferred_labels.name');
			}
		}
	}
	$vs_next_title = '';
	if ($vn_next_id > 0) {
		$t_next = new ca_objects($vn_next_id);
		if ($t_next && $t_next->getPrimaryKey()) {
			$vs_next_title = $t_next->get('ca_objects.preferred_labels');
			if (!$vs_next_title) {
				$vs_next_title = $t_next->get('ca_objects.preferred_labels.name');
			}
		}
	}
?>

<div class="row marla-detail-row">
	<?php if (($vn_prev_id > 0 && $vs_prev_url) || ($vn_next_id > 0 && $vs_next_url)) { ?>
	<div class='col-xs-12 marla-nav-round-mobile'>
		<?php if ($vn_prev_id > 0 && $vs_prev_url) { ?>
			<a href="<?= $vs_prev_url; ?>" class="marla-nav-round-btn marla-nav-round-btn--sm" title="Previous<?= $vs_prev_title ? ': ' . htmlspecialchars($vs_prev_title) : ''; ?>" aria-label="Previous<?= $vs_prev_title ? ': ' . htmlspecialchars($vs_prev_title) : ''; ?>">
				<i class="fa fa-chevron-left" aria-hidden="true"></i>
			</a>
		<?php } else { ?>
			<span></span>
		<?php } ?>
		<?php if ($vn_next_id > 0 && $vs_next_url) { ?>
			<a href="<?= $vs_next_url; ?>" class="marla-nav-round-btn marla-nav-round-btn--sm" title="Next<?= $vs_next_title ? ': ' . htmlspecialchars($vs_next_title) : ''; ?>" aria-label="Next<?= $vs_next_title ? ': ' . htmlspecialchars($vs_next_title) : ''; ?>">
				<i class="fa fa-chevron-right" aria-hidden="true"></i>
			</a>
		<?php } ?>
	</div>
	<?php } ?>

	<div class='navLeftRight col-xs-1 col-sm-1 col-md-1 col-lg-1'>
		<?php if ($vn_prev_id > 0 && $vs_prev_url) { ?>
		<div class="marla-nav-round-wrap marla-nav-round-wrap--left">
			<a href="<?= $vs_prev_url; ?>" class="marla-nav-round-btn" title="Previous<?= $vs_prev_title ? ': ' . htmlspecialchars($vs_prev_title) : ''; ?>" aria-label="Previous<?= $vs_prev_title ? ': ' . htmlspecialchars($vs_prev_title) : ''; ?>">
				<i class="fa fa-chevron-left" aria-hidden="true"></i>
			</a>
		</div>
		<?php } ?>
	</div><!-- end col -->

	<div class='col-xs-12 col-sm-10 col-md-10 col-lg-10'>
		<div class="container marla-detail-container">

			<?php if ($t_parent && $t_parent->getPrimaryKey()) { 
				$vs_parent_title = $t_parent->get('ca_objects.preferred_labels');
				$vs_parent_idno = $t_parent->get('ca_objects.idno');
				$vs_parent_url = caDetailUrl($this->request, 'ca_objects', $vn_parent_id);
			?>
			<!-- Component Part Notice: Links back to Parent Item -->
			<div class="rvt-alert rvt-alert--info rvt-m-bottom-lg" role="alert" style="border-left: 4px solid #006298; background: #f0f7fb; padding: 1rem 1.25rem; margin-bottom: 1.5rem; border-radius: 4px;">
				<div style="display: flex; align-items: center; gap: 0.75rem;">
					<i class="fa fa-sitemap" style="font-size: 1.25rem; color: #006298;"></i>
					<div>
						<strong>Physical Component Part:</strong> This item is a cataloged component of 
						<a href="<?= $vs_parent_url; ?>" style="font-weight: 700; color: #006298; text-decoration: underline;">
							<?= htmlspecialchars($vs_parent_title); ?> (<?= htmlspecialchars($vs_parent_idno); ?>)
						</a>.
					</div>
				</div>
			</div>
			<?php } ?>

			<div class="row">
				<!-- Left Column: Media Viewer & Tools -->
				<div class='col-sm-6 col-md-6 col-lg-5 col-lg-offset-1'>
					<?php
						$vs_obj_rep_viewer = trim((string)$this->getVar('representationViewer'));
						if ($vs_obj_rep_viewer !== '') {
							print $vs_obj_rep_viewer;
						} else {
							print "<div class='marla-media-placeholder' aria-label='No photo available'><i class='fa fa-archive' aria-hidden='true'></i><span>No item photo recorded</span></div>";
						}
					?>
					<div id="detailAnnotations"></div>
					<?= caObjectRepresentationThumbnails($this->request, $this->getVar("representation_id"), $t_object, array("returnAs" => "bsCols", "linkTo" => "basic", "bsColClasses" => "smallpadding col-sm-3 col-md-3 col-xs-4", "primaryOnly" => $this->getVar('representationViewerPrimaryOnly') ? 1 : 0)); ?>

					<?php if ($vn_comments_enabled || $vn_share_enabled || $vn_pdf_enabled) { ?>
						<div id="detailTools" style="margin-top: 1.5rem;">
							<?php if ($vn_comments_enabled) { ?>
								<div class="detailTool"><a href='#' onclick='jQuery("#detailComments").slideToggle(); return false;'><span class="glyphicon glyphicon-comment"></span><?= _t('Comments and Tags'); ?> (<?= sizeof($va_comments) + sizeof($va_tags); ?>)</a></div>
								<div id='detailComments'><?= $this->getVar("itemComments"); ?></div>
							<?php } ?>
							<?php if ($vn_share_enabled) { ?>
								<div class="detailTool"><span class="glyphicon glyphicon-share-alt"></span><?= $this->getVar("shareLink"); ?></div>
							<?php } ?>
							<?php if ($vn_pdf_enabled) { ?>
								<div class='detailTool'><span class='glyphicon glyphicon-file'></span><?= caDetailLink($this->request, "Download as PDF", "faDownload", "ca_objects",  $vn_id, array('view' => 'pdf', 'export_format' => '_pdf_ca_objects_summary')); ?></div>
							<?php } ?>
						</div>
					<?php } ?>
				</div>

				<!-- Right Column: Metadata, Badges & Attributes -->
				<div class='col-sm-6 col-md-6 col-lg-6'>
					<h1 class="marla-detail-title" style="font-size: 2rem; font-weight: 700; margin-top: 0; line-height: 1.25; color: #111;">
						<?= htmlspecialchars($t_object->get('ca_objects.preferred_labels')); ?>
					</h1>

					<!-- Badges Row: Category, Platform, Classifications, Tag Status -->
					<div class="marla-badges-row" style="display: flex; flex-wrap: wrap; gap: 0.5rem; align-items: center; margin: 1rem 0 1.25rem 0;">
						<!-- Object Category -->
						<?php if ($vs_type_name) { ?>
							<a href="<?= $vs_type_browse_url; ?>" class="marla-badge marla-badge--category" title="Filter by category: <?= htmlspecialchars($vs_type_name); ?>">
								<i class="fa fa-folder-open-o" aria-hidden="true"></i> <?= htmlspecialchars($vs_type_name); ?>
							</a>
						<?php } ?>

						<!-- Platform Badge -->
						<?php if ($vs_platform) { ?>
							<?= marlaGetPlatformBadgeHtml($vs_platform, $this->request->getThemeUrlPath(), "", false, $vs_platform_browse_url); ?>
						<?php } ?>

						<!-- Classification Tags -->
						<?php foreach ($va_classifications as $va_tag) { 
							$vn_class_id = (int)$va_tag['id'];
							$vs_tag = $va_tag['label'];
							if ($vn_class_id > 0) {
								$vs_class_url = caNavUrl($this->request, '', 'Browse', 'objects', ['facet' => 'classification_facet', 'id' => $vn_class_id]);
						?>
							<a href="<?= $vs_class_url; ?>" class="marla-badge marla-badge--tag" title="Browse classification: <?= htmlspecialchars($vs_tag); ?>">
								#<?= htmlspecialchars($vs_tag); ?>
							</a>
						<?php } else { ?>
							<span class="marla-badge marla-badge--tag">#<?= htmlspecialchars($vs_tag); ?></span>
						<?php } } ?>

						<!-- Physically Tagged Badge (Staff Only) -->
						<?php if ($this->request->isLoggedIn()) { ?>
							<?php if ($vs_tagged_flag === 'Yes') { ?>
								<span class="marla-badge marla-badge--tagged" title="Accession label affixed (Staff Only)">
									<i class="fa fa-check-circle" style="color: #1e7e34;"></i> Physically Tagged
								</span>
							<?php } elseif ($vs_tag_status) { ?>
								<span class="marla-badge marla-badge--tag-warning" title="Tag status: <?= htmlspecialchars($vs_tag_status); ?> (Staff Only)">
									<i class="fa fa-tag"></i> <?= htmlspecialchars($vs_tag_status); ?>
								</span>
							<?php } ?>
						<?php } ?>
					</div>

					<hr style="margin: 1rem 0;">

					<!-- Core Details Table -->
					<div class="marla-meta-table" style="margin-bottom: 1.5rem;">
						<div class="marla-meta-row" style="display: flex; padding: 0.4rem 0; border-bottom: 1px solid #f0f0f0;">
							<div style="width: 140px; font-weight: 600; color: #555;">Accession Identifier</div>
							<div style="flex-grow: 1; font-family: monospace; font-size: 1.05rem; font-weight: 700; color: #990000;">
								<?= htmlspecialchars($t_object->get('ca_objects.idno')); ?>
							</div>
						</div>

						<?php if ($vs_part_code = $t_object->get('ca_objects.part_code', ['convertCodesToDisplayText' => true])) { ?>
						<div class="marla-meta-row" style="display: flex; padding: 0.4rem 0; border-bottom: 1px solid #f0f0f0;">
							<div style="width: 140px; font-weight: 600; color: #555;">Part Type</div>
							<div style="flex-grow: 1;"><?= htmlspecialchars($vs_part_code); ?></div>
						</div>
						<?php } ?>

						<?php if ($vs_date = $t_object->get('ca_objects.release_date')) { ?>
						<div class="marla-meta-row" style="display: flex; padding: 0.4rem 0; border-bottom: 1px solid #f0f0f0;">
							<div style="width: 140px; font-weight: 600; color: #555;">Date Issued</div>
							<div style="flex-grow: 1;"><?= htmlspecialchars($vs_date); ?></div>
						</div>
						<?php } ?>

						<?php if ($vs_dev = $t_object->get('ca_objects.developer')) { ?>
						<div class="marla-meta-row" style="display: flex; padding: 0.4rem 0; border-bottom: 1px solid #f0f0f0;">
							<div style="width: 140px; font-weight: 600; color: #555;">Creator</div>
							<div style="flex-grow: 1;"><?= htmlspecialchars($vs_dev); ?></div>
						</div>
						<?php } ?>

						<?php if ($vs_pub = $t_object->get('ca_objects.publisher')) { ?>
						<div class="marla-meta-row" style="display: flex; padding: 0.4rem 0; border-bottom: 1px solid #f0f0f0;">
							<div style="width: 140px; font-weight: 600; color: #555;">Publisher</div>
							<div style="flex-grow: 1;"><?= htmlspecialchars($vs_pub); ?></div>
						</div>
						<?php } ?>

						<?php if ($vs_ed = $t_object->get('ca_objects.edition_variant')) { ?>
						<div class="marla-meta-row" style="display: flex; padding: 0.4rem 0; border-bottom: 1px solid #f0f0f0;">
							<div style="width: 140px; font-weight: 600; color: #555;">Edition / Variant</div>
							<div style="flex-grow: 1;"><?= htmlspecialchars($vs_ed); ?></div>
						</div>
						<?php } ?>

						<?php if ($vs_region = $t_object->get('ca_objects.region_code', ['convertCodesToDisplayText' => true])) { ?>
						<div class="marla-meta-row" style="display: flex; padding: 0.4rem 0; border-bottom: 1px solid #f0f0f0;">
							<div style="width: 140px; font-weight: 600; color: #555;">Region</div>
							<div style="flex-grow: 1;"><?= htmlspecialchars($vs_region); ?></div>
						</div>
						<?php } ?>

						<?php if ($vs_lang = $t_object->get('ca_objects.language', ['convertCodesToDisplayText' => true, 'delimiter' => ', '])) { ?>
						<div class="marla-meta-row" style="display: flex; padding: 0.4rem 0; border-bottom: 1px solid #f0f0f0;">
							<div style="width: 140px; font-weight: 600; color: #555;">Language</div>
							<div style="flex-grow: 1;"><?= htmlspecialchars($vs_lang); ?></div>
						</div>
						<?php } ?>

						<?php if ($vs_storage_location) { ?>
						<div class="marla-meta-row" style="display: flex; padding: 0.4rem 0; border-bottom: 1px solid #f0f0f0;">
							<div style="width: 140px; font-weight: 600; color: #555;">Storage Location</div>
							<div style="flex-grow: 1; font-weight: 600; color: #006298;">
								<i class="fa fa-map-marker"></i> <?= htmlspecialchars($vs_storage_location); ?>
							</div>
						</div>
						<?php } ?>

						<?php if ($vs_condition_grade) { ?>
						<div class="marla-meta-row" style="display: flex; padding: 0.4rem 0; border-bottom: 1px solid #f0f0f0;">
							<div style="width: 140px; font-weight: 600; color: #555;">Condition</div>
							<div style="flex-grow: 1;">
								<span class="rvt-badge"><?= htmlspecialchars($vs_condition_grade); ?></span>
								<?php if ($vs_condition_notes && $this->request->isLoggedIn()) { ?>
									<div style="font-size: 0.825rem; color: #666; margin-top: 0.35rem; background: #fffbe6; border-left: 3px solid #faad14; padding: 0.35rem 0.5rem; border-radius: 2px;">
										<div style="font-weight: 600; color: #873800; font-size: 0.75rem; margin-bottom: 2px;"><i class="fa fa-lock"></i> Staff Condition Report:</div>
										<?= nl2br(htmlspecialchars($vs_condition_notes)); ?>
									</div>
								<?php } ?>
							</div>
						</div>
						<?php } ?>
					</div>

					<!-- Description -->
					<?php if ($vs_desc = $t_object->get('ca_objects.description')) { ?>
						<div class="unit" style="margin-bottom: 1.5rem;">
							<label style="font-weight: 700; text-transform: uppercase; font-size: 0.85rem; letter-spacing: 0.5px; color: #555;">Description</label>
							<div class="trimText" style="line-height: 1.6; color: #333; margin-top: 0.35rem;">
								<?= nl2br($vs_desc); ?>
							</div>
						</div>
					<?php } ?>

					<!-- External Authority IDs & Commercial Codes -->
					<?php 
					$va_authorities = array_filter([
						'MobyGames' => $vs_mobygames_id ? "<a href='https://www.mobygames.com/game/{$vs_mobygames_id}' target='_blank' rel='noopener'>ID #{$vs_mobygames_id} <i class='fa fa-external-link'></i></a>" : null,
						'ConsoleVariations' => $vs_consolevariations_id ? "<a href='https://consolevariations.com/' target='_blank' rel='noopener'>{$vs_consolevariations_id} <i class='fa fa-external-link'></i></a>" : null,
						'BoardGameGeek' => $vs_bgg_id ? "<a href='https://boardgamegeek.com/boardgame/{$vs_bgg_id}' target='_blank' rel='noopener'>ID #{$vs_bgg_id} <i class='fa fa-external-link'></i></a>" : null,
						'ISBN' => $vs_isbn,
						'UPC / Barcode' => $vs_upc,
						'Serial #' => $vs_serial,
						'Part / Model #' => $vs_mpn,
						'Source' => $vs_source_url ? "<a href='{$vs_source_url}' target='_blank' rel='noopener'>View Source <i class='fa fa-external-link'></i></a>" : null
					]);

					if (sizeof($va_authorities) > 0) { ?>
						<div class="marla-authorities-box" style="margin: 1.5rem 0; padding: 1rem; background: #fdfdfd; border: 1px dashed #ccc; border-radius: 4px;">
							<div style="font-weight: 700; text-transform: uppercase; font-size: 0.8rem; letter-spacing: 0.5px; color: #555; margin-bottom: 0.5rem;">
								Identifiers
							</div>
							<div style="display: flex; flex-wrap: wrap; gap: 1rem; font-size: 0.875rem;">
								<?php foreach ($va_authorities as $vs_k => $vs_v) { ?>
									<div><strong><?= htmlspecialchars($vs_k); ?>:</strong> <?= $vs_v; ?></div>
								<?php } ?>
							</div>
							<?php if ($vs_attribution) { ?>
								<div style="margin-top: 0.5rem; font-size: 0.8rem; color: #777;">
									<em>Attribution: <?= htmlspecialchars($vs_attribution); ?></em>
								</div>
							<?php } ?>
						</div>
					<?php } ?>

					<hr style="margin: 1.5rem 0;">

					<!-- Related Authorities (Entities, Occurrences/ROMs, Places) -->
					<div class="row">
						<div class="col-sm-12">
							<?php
							$va_rel_entities = $t_object->get('ca_entities', ['returnWithStructure' => true]);
							if (is_array($va_rel_entities) && sizeof($va_rel_entities) > 0) {
							?>
							<div class="unit">
								<label><?= (sizeof($va_rel_entities) === 1) ? 'Creator / Contributor' : 'Creators / Contributors'; ?></label>
								<?php
								$va_ent_lines = [];
								foreach ($va_rel_entities as $va_rel) {
									$vn_ent_id = (int)($va_rel['entity_id'] ?? 0);
									$vs_ent_name = trim((string)($va_rel['displayname'] ?? $va_rel['label'] ?? ''));
									$vs_rel_type = trim((string)($va_rel['relationship_typename'] ?? ''));
									if (!$vn_ent_id || $vs_ent_name === '') { continue; }
									$vs_ent_url = caNavUrl($this->request, '', 'Browse', 'occurrences', ['facet' => 'entity_facet', 'id' => $vn_ent_id]);
									$vs_line = '<a href="' . $vs_ent_url . '">' . htmlspecialchars($vs_ent_name) . '</a>';
									if ($vs_rel_type !== '') {
										$vs_line .= ' (' . htmlspecialchars($vs_rel_type) . ')';
									}
									$va_ent_lines[] = $vs_line;
								}
								echo join('<br/>', $va_ent_lines);
								?>
							</div>
							<?php } ?>
							
							{{{<ifcount code="ca_occurrences" min="1"><div class="unit">
								<label>Work Record</label>
								<unit relativeTo="ca_occurrences" delimiter="<br/>"><l>^ca_occurrences.preferred_labels</l> (^relationship_typename)</unit>
							</div></ifcount>}}}
							
							{{{<ifcount code="ca_places" min="1"><div class="unit">
								<label>Place of Origin</label>
								<unit relativeTo="ca_places" delimiter="<br/>"><l>^ca_places.preferred_labels</l> (^relationship_typename)</unit>
							</div></ifcount>}}}
						</div>
					</div>

				</div><!-- end col -->
			</div><!-- end row -->

			<!-- Included Component Parts (Multi-part sets) Full-Width Section -->
			<?php if (is_array($va_display_parts) && sizeof($va_display_parts) > 0) { ?>
			<div class="row marla-parts-fullwidth-row" style="margin-top: 2.25rem;">
				<div class="col-xs-12 col-sm-12 col-md-12 col-lg-12">
					<div class="marla-parts-card">
						<div class="marla-parts-card-header">
							<div class="marla-parts-card-title-group">
								<h2 class="marla-parts-card-title">
									<i class="fa fa-cubes" style="color: #990000;"></i> <?= $vs_parts_heading; ?>
								</h2>
								<span class="marla-parts-count-pill"><?= sizeof($va_display_parts); ?></span>
							</div>
							<div class="marla-parts-card-subtitle">
								<?= $vs_parts_subheading; ?>
							</div>
						</div>
						<div class="marla-parts-grid">
							<?php foreach ($va_display_parts as $va_part_row) { 
								$vn_part_id = (int)$va_part_row['object_id'];
								$vb_is_current = ($vn_part_id === $vn_id);
								$t_part = ($vb_is_current) ? $t_object : new ca_objects($vn_part_id);
								$vs_part_url = caDetailUrl($this->request, 'ca_objects', $vn_part_id);
								$vs_part_raw_title = $t_part->get('ca_objects.preferred_labels');
								$vs_part_clean_title = marlaCleanPartTitle($vs_part_raw_title);
								$vs_part_idno = $t_part->get('ca_objects.idno');
								$vs_part_raw_code = $t_part->get('ca_objects.part_code', ['convertCodesToDisplayText' => true]);
								$vs_part_clean_type = marlaFormatPartType($vs_part_raw_code);
								$vs_part_location = $t_part->get('ca_storage_locations.preferred_labels', ['delimiter' => ' ➔ ']);
								$vs_part_condition = $t_part->get('ca_objects.condition_grade', ['convertCodesToDisplayText' => true]);
							?>
							<div class="marla-part-card<?= $vb_is_current ? ' marla-part-card--current' : ''; ?>">
								<div class="marla-part-card-body">
									<div class="marla-part-meta-header">
										<span class="marla-part-idno-badge"><?= htmlspecialchars($vs_part_idno); ?></span>
										<span class="marla-part-type-badge"><?= htmlspecialchars($vs_part_clean_type); ?></span>
									</div>
									<h4 class="marla-part-title">
										<?php if ($vb_is_current) { ?>
											<span><?= htmlspecialchars($vs_part_clean_title); ?></span>
										<?php } else { ?>
											<a href="<?= $vs_part_url; ?>" title="<?= htmlspecialchars($vs_part_raw_title); ?>">
												<?= htmlspecialchars($vs_part_clean_title); ?>
											</a>
										<?php } ?>
									</h4>
									<?php if ($vs_part_location || $vs_part_condition) { ?>
									<div class="marla-part-details">
										<?php if ($vs_part_location) { ?>
											<div class="marla-part-detail-item">
												<i class="fa fa-map-marker"></i> <?= htmlspecialchars($vs_part_location); ?>
											</div>
										<?php } ?>
										<?php if ($vs_part_condition) { ?>
											<div class="marla-part-detail-item">
												<i class="fa fa-check-square-o"></i> Condition: <?= htmlspecialchars($vs_part_condition); ?>
											</div>
										<?php } ?>
									</div>
									<?php } ?>
								</div>
								<div class="marla-part-card-footer">
									<?php if ($vb_is_current) { ?>
										<span class="marla-part-current-badge"><i class="fa fa-check-circle"></i> Currently Viewing</span>
									<?php } else { ?>
										<a href="<?= $vs_part_url; ?>" class="marla-part-view-link">
											View Component &rarr;
										</a>
									<?php } ?>
								</div>
							</div>
							<?php } ?>
						</div>
					</div>
				</div>
			</div>
			<?php } ?>
		</div><!-- end container -->
	</div><!-- end col -->

	<div class='navLeftRight col-xs-1 col-sm-1 col-md-1 col-lg-1'>
		<?php if ($vn_next_id > 0 && $vs_next_url) { ?>
		<div class="marla-nav-round-wrap marla-nav-round-wrap--right">
			<a href="<?= $vs_next_url; ?>" class="marla-nav-round-btn" title="Next<?= $vs_next_title ? ': ' . htmlspecialchars($vs_next_title) : ''; ?>" aria-label="Next<?= $vs_next_title ? ': ' . htmlspecialchars($vs_next_title) : ''; ?>">
				<i class="fa fa-chevron-right" aria-hidden="true"></i>
			</a>
		</div>
		<?php } ?>
	</div><!-- end col -->
</div><!-- end row -->

<style>
/* Flanking Round Arrow Navigation */
@media (min-width: 768px) {
	.marla-detail-row {
		display: flex !important;
		align-items: stretch !important;
	}
	.marla-nav-round-mobile {
		display: none !important;
	}
	.navLeftRight {
		position: relative !important;
		padding: 0 !important;
	}
	.marla-nav-round-wrap {
		display: flex !important;
		justify-content: center !important;
		align-items: center !important;
		padding-top: 15px !important;
		position: sticky !important;
		top: 90px !important;
		z-index: 50 !important;
	}
}

@media (max-width: 767px) {
	.marla-nav-round-mobile {
		display: flex !important;
		justify-content: space-between !important;
		align-items: center !important;
		margin-bottom: 0.75rem !important;
		padding: 0 4px !important;
	}
	.navLeftRight {
		display: none !important;
	}
}

.marla-nav-round-btn {
	display: inline-flex !important;
	align-items: center !important;
	justify-content: center !important;
	width: 48px !important;
	height: 48px !important;
	border-radius: 50% !important;
	background: #ffffff !important;
	border: 1px solid #d0d7de !important;
	color: #334155 !important;
	box-shadow: 0 2px 8px rgba(15, 23, 42, 0.08), 0 1px 3px rgba(15, 23, 42, 0.04) !important;
	text-decoration: none !important;
	transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1) !important;
	cursor: pointer !important;
}

.marla-nav-round-btn--sm {
	width: 40px !important;
	height: 40px !important;
}

.marla-nav-round-btn i {
	font-size: 1.15rem !important;
	line-height: 1 !important;
	color: #334155 !important;
	transition: color 0.2s ease !important;
}

.marla-nav-round-wrap--left .marla-nav-round-btn i {
	margin-right: 2px !important;
}

.marla-nav-round-wrap--right .marla-nav-round-btn i {
	margin-left: 2px !important;
}

.marla-nav-round-btn:hover,
.marla-nav-round-btn:focus {
	background: #990000 !important;
	border-color: #990000 !important;
	color: #ffffff !important;
	box-shadow: 0 6px 16px rgba(153, 0, 0, 0.28), 0 2px 4px rgba(153, 0, 0, 0.12) !important;
	text-decoration: none !important;
}

.marla-nav-round-wrap--left .marla-nav-round-btn:hover {
	transform: translateX(-3px) scale(1.05) !important;
}

.marla-nav-round-wrap--right .marla-nav-round-btn:hover {
	transform: translateX(3px) scale(1.05) !important;
}

.marla-nav-round-btn:hover i,
.marla-nav-round-btn:focus i {
	color: #ffffff !important;
}

<style>
/* MARLA Object Detail Styles */
.marla-badge {
	display: inline-flex;
	align-items: center;
	gap: 0.35rem;
	padding: 0.25rem 0.65rem;
	border-radius: 9999px;
	font-size: 0.825rem;
	font-weight: 600;
	line-height: 1.3;
	text-decoration: none;
	transition: all 0.15s ease-in-out;
}
.marla-badge--category {
	background: #990000;
	color: #fff !important;
}
.marla-badge--category:hover {
	background: #7a0000;
	color: #fff !important;
}
.marla-badge--platform {
	background: #f0f0f0;
	color: #333 !important;
	border: 1px solid #d0d0d0;
	display: inline-flex !important;
	align-items: center !important;
	vertical-align: middle;
	line-height: 1;
}
.marla-badge--platform:hover {
	background: #e4e4e4;
	color: #111 !important;
}
.marla-badge--platform .bResultItemPlatforms {
	display: inline-flex !important;
	align-items: center !important;
	justify-content: center !important;
	margin: 0 !important;
	padding: 0 !important;
	border: none !important;
	line-height: 1 !important;
	vertical-align: middle !important;
}
.marla-badge--platform .platform-icon-wrapper {
	display: inline-flex !important;
	align-items: center !important;
	justify-content: center !important;
	padding: 0 !important;
	margin: 0 !important;
	line-height: 1 !important;
	vertical-align: middle !important;
}
.marla-badge--platform .platform-icon {
	display: inline-block !important;
	height: 15px !important;
	max-height: 15px !important;
	width: auto !important;
	margin: 0 !important;
	vertical-align: middle !important;
	opacity: 0.85 !important;
}
.marla-badge--tag {
	background: #eef4f8;
	color: #006298 !important;
	border: 1px solid #d0e2ec;
}
.marla-badge--tag:hover {
	background: #006298;
	color: #fff !important;
}
.marla-badge--tagged {
	background: #e8f5e9;
	color: #1e7e34;
	border: 1px solid #c8e6c9;
}
.marla-badge--tag-warning {
	background: #fff8e1;
	color: #f57f17;
	border: 1px solid #ffe082;
}

/* MARLA Component Parts Section */
.marla-parts-card {
	background: #ffffff;
	border: 1px solid #dcdcdc;
	border-top: 4px solid #990000;
	border-radius: 4px;
	box-shadow: 0 1px 4px rgba(0, 0, 0, 0.05);
	padding: 1.5rem;
	margin-bottom: 2rem;
}
.marla-parts-card-header {
	display: flex;
	justify-content: space-between;
	align-items: center;
	flex-wrap: wrap;
	gap: 0.75rem;
	padding-bottom: 1rem;
	margin-bottom: 1.25rem;
	border-bottom: 1px solid #eef0f2;
}
.marla-parts-card-title-group {
	display: flex;
	align-items: center;
	gap: 0.65rem;
}
.marla-parts-card-title {
	margin: 0;
	font-size: 1.35rem;
	font-weight: 700;
	color: #111111;
	display: flex;
	align-items: center;
	gap: 0.5rem;
}
.marla-parts-count-pill {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	background: #990000;
	color: #ffffff;
	font-size: 0.85rem;
	font-weight: 700;
	min-width: 1.6rem;
	height: 1.6rem;
	padding: 0 0.45rem;
	border-radius: 9999px;
}
.marla-parts-card-subtitle {
	font-size: 0.9rem;
	color: #555555;
}
.marla-parts-grid {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
	gap: 1.25rem;
}
.marla-part-card {
	background: #fafbfc;
	border: 1px solid #e1e4e8;
	border-left: 4px solid #006298;
	border-radius: 4px;
	padding: 1.15rem;
	display: flex;
	flex-direction: column;
	justify-content: space-between;
	transition: all 0.15s ease-in-out;
}
.marla-part-card:hover {
	background: #ffffff;
	border-color: #006298;
	box-shadow: 0 3px 8px rgba(0, 98, 152, 0.12);
}
.marla-part-card--current {
	background: #fffdfd;
	border-color: #ffd6db;
	border-left: 4px solid #990000;
	box-shadow: 0 1px 4px rgba(153, 0, 0, 0.08);
}
.marla-part-meta-header {
	display: flex;
	justify-content: space-between;
	align-items: center;
	gap: 0.5rem;
	flex-wrap: wrap;
	margin-bottom: 0.65rem;
}
.marla-part-idno-badge {
	font-family: 'Azeret Mono', Monaco, Consolas, monospace;
	font-size: 0.85rem;
	font-weight: 700;
	color: #990000;
	background: #fff5f6;
	padding: 0.2rem 0.5rem;
	border: 1px solid #ffd6db;
	border-radius: 3px;
}
.marla-part-type-badge {
	font-size: 0.75rem;
	font-weight: 700;
	text-transform: uppercase;
	letter-spacing: 0.5px;
	background: #eef4f8;
	color: #006298;
	padding: 0.2rem 0.55rem;
	border: 1px solid #d0e2ec;
	border-radius: 3px;
}
.marla-part-title {
	margin: 0 0 0.5rem 0;
	font-size: 1.05rem;
	font-weight: 700;
	line-height: 1.35;
}
.marla-part-title a {
	color: #111111;
	text-decoration: none;
}
.marla-part-title a:hover {
	color: #006298;
	text-decoration: underline;
}
.marla-part-title span {
	color: #990000;
}
.marla-part-details {
	font-size: 0.825rem;
	color: #555555;
	line-height: 1.5;
	margin-top: 0.35rem;
}
.marla-part-detail-item {
	display: flex;
	align-items: center;
	gap: 0.4rem;
	margin-top: 0.2rem;
}
.marla-part-detail-item i {
	color: #006298;
	width: 14px;
	text-align: center;
}
.marla-part-card-footer {
	margin-top: 0.85rem;
	padding-top: 0.65rem;
	border-top: 1px dashed #e8e8e8;
	display: flex;
	justify-content: flex-end;
}
.marla-part-view-link {
	font-size: 0.85rem;
	font-weight: 600;
	color: #006298;
	text-decoration: none;
	display: inline-flex;
	align-items: center;
	gap: 0.25rem;
}
.marla-part-view-link:hover {
	color: #990000;
	text-decoration: underline;
}
.marla-part-current-badge {
	font-size: 0.8rem;
	font-weight: 600;
	color: #990000;
	background: #fff5f6;
	border: 1px solid #ffd6db;
	padding: 0.2rem 0.6rem;
	border-radius: 3px;
	display: inline-flex;
	align-items: center;
	gap: 0.35rem;
}
</style>

<script type='text/javascript'>
	jQuery(document).ready(function() {
		$('.trimText').readmore({
		  speed: 75,
		  maxHeight: 140
		});
	});
</script>
