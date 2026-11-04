<?php
/* ----------------------------------------------------------------------
 * themes/default/views/Details/ca_occurrences_default_html.php : 
 * MARLA Playable Work (ca_occurrences / ROMIndex) Detail View
 * ----------------------------------------------------------------------
 * CollectiveAccess Open-source collections management software
 * ----------------------------------------------------------------------
 */

$t_item = $this->getVar("item");
$vn_occurrence_id = (int)$t_item->get('ca_occurrences.occurrence_id');
$vs_title = $t_item->get('ca_occurrences.preferred_labels.name');
$vs_idno = $t_item->get('ca_occurrences.idno');
$vs_type = $t_item->get('ca_occurrences.type_id', ['convertCodesToDisplayText' => true]);

$vs_platform = $t_item->get('ca_occurrences.platform', ['convertCodesToDisplayText' => true, 'delimiter' => ', ']);
$vs_release_date = $t_item->get('ca_occurrences.release_date');
$vs_developer = $t_item->get('ca_occurrences.developer');
$vs_publisher = $t_item->get('ca_occurrences.publisher');
$vs_edition = $t_item->get('ca_occurrences.edition_variant');
$vs_region = $t_item->get('ca_occurrences.region_code', ['convertCodesToDisplayText' => true]);
$vs_description = $t_item->get('ca_occurrences.description');

// External Authorities & Attribution
$vs_igdb = $t_item->get('ca_occurrences.igdb_id');
$vs_steamgrid = $t_item->get('ca_occurrences.steamgriddb_id');
$vs_moby = $t_item->get('ca_occurrences.mobygames_id');
$vs_wikidata = $t_item->get('ca_occurrences.wikidata_id');
$vs_attribution = $t_item->get('ca_occurrences.attribution_note');
$vs_source_url = $t_item->get('ca_occurrences.source_url');

// Year extraction
$vs_year = "";
if ($vs_release_date && preg_match('/\b(19\d\d|20\d\d)\b/', $vs_release_date, $va_m)) {
	$vs_year = $va_m[1];
}

// Breadcrumb & Browse URL
$vs_browse_url = caNavUrl($this->request, '', 'Browse', 'occurrences');

// Fetch linked physical artifacts (ca_objects)
$va_object_ids = $t_item->get('ca_objects.object_id', ['returnAsArray' => true]);
$va_physical_artifacts = [];

if (is_array($va_object_ids) && count($va_object_ids) > 0) {
	foreach ($va_object_ids as $vn_obj_id) {
		$t_obj = new ca_objects($vn_obj_id);
		if (!$t_obj->getPrimaryKey()) { continue; }

		$va_children = $t_obj->getHierarchyChildren();
		$va_components_summary = [];
		if (is_array($va_children) && count($va_children) > 0) {
			foreach ($va_children as $child) {
				$t_child = new ca_objects($child['object_id']);
				$child_name = $t_child->get('ca_objects.preferred_labels.name');
				if (preg_match('/^\[.*?\]\s*(.*)$/', $child_name, $m)) {
					$child_name = trim($m[1]);
				}
				$va_components_summary[] = [
					'idno' => $t_child->get('ca_objects.idno'),
					'name' => $child_name,
					'part_type' => $t_child->get('ca_objects.part_type', ['convertCodesToDisplayText' => true]),
					'url' => caDetailUrl($this->request, 'ca_objects', $child['object_id']),
				];
			}
		}

		$va_physical_artifacts[] = [
			'object_id' => $vn_obj_id,
			'idno' => $t_obj->get('ca_objects.idno'),
			'title' => $t_obj->get('ca_objects.preferred_labels.name'),
			'type' => $t_obj->get('ca_objects.type_id', ['convertCodesToDisplayText' => true]),
			'platform' => $t_obj->get('ca_objects.platform', ['convertCodesToDisplayText' => true, 'delimiter' => ', ']),
			'storage_location' => $t_obj->get('ca_storage_locations.preferred_labels', ['delimiter' => ' ➔ ']),
			'location_idno' => $t_obj->get('ca_storage_locations.idno', ['delimiter' => ', ']),
			'type_code' => $t_obj->getTypeCode(),
			'condition_grade' => $t_obj->get('ca_objects.condition_grade', ['convertCodesToDisplayText' => true]),
			'tagged_flag' => $t_obj->get('ca_objects.tagged_flag', ['convertCodesToDisplayText' => true]),
			'tag_status' => $t_obj->get('ca_objects.tag_status', ['convertCodesToDisplayText' => true]),
			'url' => caDetailUrl($this->request, 'ca_objects', $vn_obj_id),
			'components' => $va_components_summary,
		];
	}
}

// Calculate distinct owned platforms from linked physical artifacts
$va_owned_platforms = [];
if (is_array($va_physical_artifacts)) {
	foreach ($va_physical_artifacts as $art) {
		if (!empty($art['platform'])) {
			$va_tokens = preg_split('/[;,]\s*/', $art['platform']);
			foreach ($va_tokens as $vs_token) {
				$vs_tok = trim($vs_token);
				if ($vs_tok && !in_array(strtolower($vs_tok), ['none', 'n/a', 'print', 'multi-platform', 'multi platform'])) {
					$va_owned_platforms[$vs_tok] = ($va_owned_platforms[$vs_tok] ?? 0) + 1;
				}
			}
		}
	}
}

// Printed guides and merch get a plain "Work" badge, not "Playable Work".
$vb_all_publications = count($va_physical_artifacts) > 0;
foreach ($va_physical_artifacts as $art) {
	if (!in_array($art['type_code'], ['publication_text', 'promotional_merch'])) { $vb_all_publications = false; }
}
$vs_work_badge = $vb_all_publications ? 'Work' : 'Playable Work';
?>

<div class="marla-work-detail-container" style="max-width: 1240px; margin: 0 auto; padding: 0 15px;">
	<!-- Main Work Header -->
	<div class="marla-work-header" style="border-bottom: 2px solid #990000; padding-bottom: 1rem; margin-bottom: 1.75rem;">
		<div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-start; gap: 10px;">
			<div style="flex-grow: 1;">
				<div style="display: flex; align-items: center; gap: 8px; margin-bottom: 6px;">
					<span class="rvt-badge rvt-badge--info" style="background-color: #2b547e; color: #fff; font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.5px; font-weight: 700;">
						<?= $vs_work_badge; ?>
					</span>
					<?php if ($vs_idno) { ?>
						<span style="font-family: monospace; font-size: 0.85rem; font-weight: 700; color: #555; background: #eef2f5; padding: 2px 8px; border-radius: 3px;">
							ID: <?= htmlspecialchars($vs_idno); ?>
						</span>
					<?php } ?>
				</div>
				<h1 style="font-size: 2rem; font-weight: 800; color: #111; margin: 0 0 0.25rem 0; line-height: 1.2;">
					<?= htmlspecialchars($vs_title); ?>
				</h1>
				<!-- In the Lab: what MARLA holds and where it is, before anything else -->
				<div class="marla-inlab" role="region" aria-label="Copies in the MARLA lab">
					<div class="marla-inlab__title"><i class="fa fa-map-marker" aria-hidden="true"></i> In the MARLA Lab</div>
					<?php if (count($va_physical_artifacts) === 0) { ?>
						<div class="marla-inlab__row marla-inlab__row--none">No physical copy in the lab collection yet.</div>
					<?php } ?>
					<?php foreach ($va_physical_artifacts as $art) {
						list($vs_floor_status, $vs_floor_text) = marlaFloorStatus($art['location_idno']);
					?>
						<a class="marla-inlab__row marla-inlab__row--<?= $vs_floor_status; ?>" href="<?= $art['url']; ?>">
							<span class="marla-inlab__platform"><?= htmlspecialchars($art['platform'] ?: $art['type']); ?></span>
							<span class="marla-inlab__where">
								<?php if ($art['storage_location']) { ?><strong><?= htmlspecialchars($art['storage_location']); ?></strong><br><?php } ?>
								<?= $vs_floor_text; ?>
							</span>
							<span class="marla-inlab__id"><?= htmlspecialchars($art['idno']); ?></span>
						</a>
					<?php } ?>
				</div>
				<div style="font-size: 1rem; color: #555; display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin-top: 6px;">
					<?php if ($vs_year) { ?>
						<span><i class="fa fa-calendar" style="color: #666;"></i> <strong>Year:</strong> <?= htmlspecialchars($vs_year); ?></span>
					<?php } ?>
					<?php if ($vs_developer) { ?>
						<span>&bull;</span>
						<span><i class="fa fa-code" style="color: #666;"></i> <strong>Dev:</strong> <?= htmlspecialchars($vs_developer); ?></span>
					<?php } ?>
				</div>
			</div>
			<div>
				{{{previousLink}}}{{{resultsLink}}}{{{nextLink}}}
			</div>
		</div>
	</div>

	<!-- Two-Column Layout: Media + Metadata -->
	<div class="row">
		<!-- Left Column: Representation Viewer / Artwork -->
		<div class="col-xs-12 col-md-5 col-lg-5" style="margin-bottom: 1.5rem;">
			<div class="marla-media-box" style="background: #ffffff; border: 1px solid #e0e0e0; border-radius: 6px; padding: 12px; box-shadow: 0 2px 6px rgba(0,0,0,0.06);">
				{{{representationViewer}}}
				<div style="margin-top: 10px;">
					<?= caObjectRepresentationThumbnails($this->request, $this->getVar("representation_id"), $t_item, array("returnAs" => "bsCols", "linkTo" => "basic", "bsColClasses" => "smallpadding col-sm-3 col-md-3 col-xs-4")); ?>
				</div>
			</div>
		</div>

		<!-- Right Column: Description & Metadata Table -->
		<div class="col-xs-12 col-md-7 col-lg-7">
			<div style="background: #ffffff; border: 1px solid #e0e0e0; border-radius: 6px; padding: 1.5rem; box-shadow: 0 2px 6px rgba(0,0,0,0.06); margin-bottom: 1.5rem;">
				<!-- Description -->
				<?php if ($vs_description) { ?>
					<div style="margin-bottom: 1.5rem;">
						<label style="font-weight: 700; text-transform: uppercase; font-size: 0.85rem; letter-spacing: 0.5px; color: #555; display: block; margin-bottom: 0.5rem;">
							Curatorial Overview
						</label>
						<div class="trimText" style="line-height: 1.6; color: #333; font-size: 0.95rem;">
							<?= nl2br(htmlspecialchars($vs_description)); ?>
						</div>
					</div>
				<?php } ?>

				<!-- Metadata Key-Value List -->
				<div class="marla-meta-table" style="font-size: 0.925rem;">
					<?php if ($vs_platform) { ?>
					<div style="display: flex; padding: 0.5rem 0; border-bottom: 1px solid #f0f0f0; align-items: flex-start;">
						<div style="width: 140px; font-weight: 600; color: #555; padding-top: 3px;">Released Platforms</div>
						<div style="flex-grow: 1; color: #111;">
							<div style="display: flex; flex-wrap: wrap; gap: 6px; align-items: center; margin-bottom: 4px;">
								<?= marlaGetPlatformIconsHtml($vs_platform, $this->request->getThemeUrlPath()); ?>
							</div>
							<div style="font-size: 0.875rem; color: #444; line-height: 1.4;"><?= htmlspecialchars($vs_platform); ?></div>
						</div>
					</div>
					<?php } ?>

					<?php if ($vs_developer) { ?>
					<div style="display: flex; padding: 0.45rem 0; border-bottom: 1px solid #f0f0f0;">
						<div style="width: 140px; font-weight: 600; color: #555;">Developer</div>
						<div style="flex-grow: 1; color: #111;"><?= htmlspecialchars($vs_developer); ?></div>
					</div>
					<?php } ?>

					<?php if ($vs_publisher) { ?>
					<div style="display: flex; padding: 0.45rem 0; border-bottom: 1px solid #f0f0f0;">
						<div style="width: 140px; font-weight: 600; color: #555;">Publisher</div>
						<div style="flex-grow: 1; color: #111;"><?= htmlspecialchars($vs_publisher); ?></div>
					</div>
					<?php } ?>

					<?php if ($vs_release_date) { ?>
					<div style="display: flex; padding: 0.45rem 0; border-bottom: 1px solid #f0f0f0;">
						<div style="width: 140px; font-weight: 600; color: #555;">Release Date</div>
						<div style="flex-grow: 1; color: #111;"><?= htmlspecialchars($vs_release_date); ?></div>
					</div>
					<?php } ?>

					<?php if ($vs_edition) { ?>
					<div style="display: flex; padding: 0.45rem 0; border-bottom: 1px solid #f0f0f0;">
						<div style="width: 140px; font-weight: 600; color: #555;">Edition / Variant</div>
						<div style="flex-grow: 1; color: #111;"><?= htmlspecialchars($vs_edition); ?></div>
					</div>
					<?php } ?>

					<?php if ($vs_region) { ?>
					<div style="display: flex; padding: 0.45rem 0; border-bottom: 1px solid #f0f0f0;">
						<div style="width: 140px; font-weight: 600; color: #555;">Region</div>
						<div style="flex-grow: 1; color: #111;"><?= htmlspecialchars($vs_region); ?></div>
					</div>
					<?php } ?>

					<!-- External Authority IDs -->
					<?php
					$va_auth_links = [];
					if ($vs_igdb) {
						$va_auth_links[] = "<a href='https://www.igdb.com/games/{$vs_igdb}' target='_blank' rel='noopener' class='rvt-badge' style='background:#5856d6; color:#fff; text-decoration:none;'>IGDB #{$vs_igdb} <i class='fa fa-external-link'></i></a>";
					}
					if ($vs_steamgrid) {
						$va_auth_links[] = "<a href='https://www.steamgriddb.com/game/{$vs_steamgrid}' target='_blank' rel='noopener' class='rvt-badge' style='background:#1b2838; color:#fff; text-decoration:none;'>SteamGridDB #{$vs_steamgrid} <i class='fa fa-external-link'></i></a>";
					}
					if ($vs_moby) {
						$va_auth_links[] = "<a href='https://www.mobygames.com/game/{$vs_moby}' target='_blank' rel='noopener' class='rvt-badge' style='background:#006298; color:#fff; text-decoration:none;'>MobyGames #{$vs_moby} <i class='fa fa-external-link'></i></a>";
					}
					if ($vs_wikidata) {
						$va_auth_links[] = "<a href='https://www.wikidata.org/wiki/{$vs_wikidata}' target='_blank' rel='noopener' class='rvt-badge' style='background:#339966; color:#fff; text-decoration:none;'>Wikidata {$vs_wikidata} <i class='fa fa-external-link'></i></a>";
					}
					?>
					<?php if (count($va_auth_links) > 0) { ?>
					<div style="display: flex; padding: 0.45rem 0; border-bottom: 1px solid #f0f0f0; align-items: center;">
						<div style="width: 140px; font-weight: 600; color: #555;">Authority Links</div>
						<div style="flex-grow: 1; display: flex; flex-wrap: wrap; gap: 6px;">
							<?= implode(' ', $va_auth_links); ?>
						</div>
					</div>
					<?php } ?>

					<?php if ($vs_attribution) { ?>
					<div style="display: flex; padding: 0.45rem 0; font-size: 0.85rem; color: #666;">
						<div style="width: 140px; font-weight: 600; color: #555;">Attribution</div>
						<div style="flex-grow: 1;">
							<?= htmlspecialchars($vs_attribution); ?>
							<?php if ($vs_source_url) { ?>
								(<a href="<?= htmlspecialchars($vs_source_url); ?>" target="_blank" rel="noopener">Source Link <i class="fa fa-external-link"></i></a>)
							<?php } ?>
						</div>
					</div>
					<?php } ?>
				</div>
			</div>
		</div>
	</div>

	<!-- Full-Width Section: Physical Artifacts & Lab Holdings -->
	<div class="row" style="margin-top: 1.5rem; margin-bottom: 2.5rem;">
		<div class="col-xs-12">
			<div style="background: #ffffff; border: 1px solid #d4dbe0; border-radius: 8px; overflow: hidden; box-shadow: 0 2px 8px rgba(0,0,0,0.05);">
				<!-- Header -->
				<div style="background: #f7f9fa; border-bottom: 1px solid #d4dbe0; padding: 1.25rem 1.5rem; display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 12px;">
					<div>
						<h2 style="font-size: 1.25rem; font-weight: 800; color: #111; margin: 0; display: flex; align-items: center; gap: 8px;">
							<i class="fa fa-archive" style="color: #990000;"></i> Physical Artifacts in MARLA Collection
							<span class="rvt-badge rvt-badge--info" style="font-size: 0.8rem; background: #990000; color: #ffffff;">
								<?= count($va_physical_artifacts); ?> <?= count($va_physical_artifacts) === 1 ? 'Copy' : 'Copies'; ?>
							</span>
						</h2>
						<p style="margin: 4px 0 0 0; color: #666; font-size: 0.875rem;">
							Physical game releases, cartridges, media, packaging, and accessories preserved in the arcade research archive.
						</p>

						<!-- Owned Platforms Breakdown -->
						<div style="margin-top: 10px; display: flex; align-items: center; flex-wrap: wrap; gap: 8px;">
							<span style="font-size: 0.825rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #475569;">
								Owned in Lab Archive:
							</span>
							<?php if (count($va_owned_platforms) > 0) { ?>
								<?php foreach ($va_owned_platforms as $vs_plat_name => $vn_copy_cnt) { 
									$vs_cnt_label = $vn_copy_cnt . ($vn_copy_cnt === 1 ? ' copy' : ' copies');
								?>
									<?= marlaGetPlatformBadgeHtml($vs_plat_name, $this->request->getThemeUrlPath(), $vs_cnt_label, true); ?>
								<?php } ?>
							<?php } else { ?>
								<span style="font-size: 0.85rem; color: #64748b; font-style: italic;">No physical platform copies accessioned yet</span>
							<?php } ?>
						</div>
					</div>
					<div>
						<a href="<?= caNavUrl($this->request, '', 'Browse', 'objects'); ?>" class="rvt-button rvt-button--plain" style="font-size: 0.85rem; text-decoration: none;">
							Browse All Artifacts &rarr;
						</a>
					</div>
				</div>

				<!-- Artifacts List / Grid -->
				<div style="padding: 1.5rem;">
					<?php if (count($va_physical_artifacts) > 0) { ?>
						<div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 1.25rem;">
							<?php foreach ($va_physical_artifacts as $art) { ?>
								<div class="marla-artifact-card" style="border: 1px solid #e2e8f0; border-radius: 6px; padding: 1.25rem; background: #fafbfc; display: flex; flex-direction: column; justify-content: space-between; transition: transform 0.15s ease, box-shadow 0.15s ease;">
									<div>
										<!-- Top Meta: Accession Pill & Condition Grade -->
										<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.6rem;">
											<span style="font-family: monospace; font-size: 0.85rem; font-weight: 700; background: #e2e8f0; color: #1a202c; padding: 3px 8px; border-radius: 4px;">
												<?= htmlspecialchars($art['idno']); ?>
											</span>
											<?php if ($art['condition_grade']) { ?>
												<span class="rvt-badge" style="background: #e6f4ea; color: #137333; font-weight: 700; font-size: 0.75rem;">
													Condition: <?= htmlspecialchars($art['condition_grade']); ?>
												</span>
											<?php } ?>
										</div>

										<!-- Owned Platform Badge for this Artifact -->
										<?php if (!empty($art['platform'])) { ?>
											<div style="margin-bottom: 0.65rem;">
												<?= marlaGetPlatformBadgeHtml($art['platform'], $this->request->getThemeUrlPath()); ?>
											</div>
										<?php } ?>

										<!-- Title -->
										<h3 style="font-size: 1.1rem; font-weight: 700; color: #006298; margin: 0 0 0.5rem 0; line-height: 1.3;">
											<a href="<?= $art['url']; ?>" style="color: inherit; text-decoration: none;">
												<?= htmlspecialchars($art['title']); ?>
											</a>
										</h3>

										<!-- Storage Location -->
										<?php if ($art['storage_location']) { ?>
											<div style="font-size: 0.85rem; color: #4a5568; margin-bottom: 0.65rem; display: flex; align-items: center; gap: 6px;">
												<i class="fa fa-map-marker" style="color: #990000;"></i>
												<strong>Location:</strong> <?= htmlspecialchars($art['storage_location']); ?>
											</div>
										<?php } ?>

										<!-- Included Component Parts -->
										<?php if (count($art['components']) > 0) { ?>
											<div style="margin-top: 0.75rem; padding-top: 0.75rem; border-top: 1px dashed #cbd5e0;">
												<div style="font-size: 0.775rem; font-weight: 700; text-transform: uppercase; color: #718096; letter-spacing: 0.5px; margin-bottom: 6px;">
													Included Parts &amp; Components (<?= count($art['components']); ?>)
												</div>
												<div style="display: flex; flex-wrap: wrap; gap: 4px;">
													<?php foreach ($art['components'] as $comp) { ?>
														<a href="<?= $comp['url']; ?>" title="<?= htmlspecialchars($comp['idno']); ?>" style="font-size: 0.775rem; background: #edf2f7; color: #2d3748; padding: 2px 7px; border-radius: 3px; text-decoration: none; border: 1px solid #e2e8f0;">
															<i class="fa fa-cube" style="font-size: 0.7rem; color: #718096;"></i> <?= htmlspecialchars($comp['name']); ?>
														</a>
													<?php } ?>
												</div>
											</div>
										<?php } ?>
									</div>

									<!-- Action Link -->
									<div style="margin-top: 1.25rem; padding-top: 0.75rem; border-top: 1px solid #edf2f7;">
										<a href="<?= $art['url']; ?>" class="rvt-button rvt-button--secondary rvt-button--small" style="width: 100%; text-align: center; text-decoration: none; font-size: 0.85rem; padding: 6px 12px;">
											View Physical Artifact &amp; Parts &rarr;
										</a>
									</div>
								</div>
							<?php } ?>
						</div>
					<?php } else { ?>
						<div style="background: #f8fafc; border: 1px dashed #cbd5e1; border-radius: 6px; padding: 2rem; text-align: center; color: #64748b;">
							<i class="fa fa-info-circle fa-2x" style="color: #94a3b8; margin-bottom: 0.5rem;"></i>
							<div style="font-weight: 600; font-size: 1rem; color: #334155;">No physical copies currently accessioned</div>
							<p style="margin: 0.25rem 0 0 0; font-size: 0.875rem;">
								This playable work is cataloged in the MARLA ROM Index. Physical copies have not yet been accessioned into the lab archive.
							</p>
						</div>
					<?php } ?>
				</div>
			</div>
		</div>
	</div>
</div>

<script type='text/javascript'>
	jQuery(document).ready(function() {
		if (jQuery.fn.readmore) {
			jQuery('.trimText').readmore({
				speed: 75,
				maxHeight: 140,
				moreLink: '<a href="#" style="color: #990000; font-weight: 600; font-size: 0.875rem; display: inline-block; margin-top: 4px;">Read more &darr;</a>',
				lessLink: '<a href="#" style="color: #990000; font-weight: 600; font-size: 0.875rem; display: inline-block; margin-top: 4px;">Read less &uarr;</a>'
			});
		}
	});
</script>

<style>
/* In the MARLA Lab strip (Work header) */
.marla-inlab { margin: 0.75rem 0 0.5rem 0; border: 1px solid #d8dee4; border-left: 4px solid #990000; border-radius: 6px; background: #fff; overflow: hidden; }
.marla-inlab__title { font-size: 0.8rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.5px; color: #990000; padding: 8px 12px 4px; }
.marla-inlab__row { display: flex; align-items: center; gap: 12px; padding: 10px 12px; min-height: 48px; border-top: 1px solid #eef1f4; color: #1e293b !important; text-decoration: none !important; }
.marla-inlab__row:hover, .marla-inlab__row:focus-visible { background: #f7f9fa; }
.marla-inlab__row:focus-visible { outline: 3px solid #006298; outline-offset: -3px; }
.marla-inlab__platform { flex: 0 0 auto; font-weight: 800; font-size: 0.95rem; background: #1e293b; color: #fff; padding: 3px 10px; border-radius: 12px; }
.marla-inlab__where { flex: 1 1 auto; font-size: 0.9rem; line-height: 1.35; }
.marla-inlab__where::before { font-family: FontAwesome; margin-right: 6px; }
.marla-inlab__row--floor .marla-inlab__where::before { content: "\f00c"; color: #1e7e34; }
.marla-inlab__row--storage .marla-inlab__where::before { content: "\f187"; color: #8a5a00; }
.marla-inlab__row--unknown .marla-inlab__where::before { content: "\f128"; color: #666; }
.marla-inlab__row--none { color: #555; font-size: 0.9rem; }
.marla-inlab__id { flex: 0 0 auto; font-family: monospace; font-size: 0.8rem; color: #555; }
@media (max-width: 480px) { .marla-inlab__id { display: none; } }
/* MARLA Badge Component */
.marla-badge {
	display: inline-flex !important;
	align-items: center !important;
	gap: 0.4rem !important;
	padding: 0.25rem 0.65rem !important;
	border-radius: 9999px !important;
	font-size: 0.825rem !important;
	font-weight: 600 !important;
	line-height: 1 !important;
	text-decoration: none !important;
	vertical-align: middle !important;
	transition: all 0.15s ease-in-out !important;
	white-space: nowrap !important;
}

.marla-badge--platform {
	background: #f1f5f9 !important;
	color: #1e293b !important;
	border: 1px solid #cbd5e1 !important;
}
.marla-badge--platform:hover {
	background: #e2e8f0 !important;
	color: #0f172a !important;
}

.marla-badge--platform-owned {
	background: #eef5fc !important;
	border: 1px solid #b9d5ed !important;
	color: #006298 !important;
}
.marla-badge--platform-owned:hover {
	background: #e0effa !important;
	color: #004d77 !important;
}

.marla-platform-badge-icon {
	display: inline-block !important;
	height: 14px !important;
	max-height: 14px !important;
	width: auto !important;
	max-width: 18px !important;
	margin: 0 !important;
	padding: 0 !important;
	vertical-align: middle !important;
	object-fit: contain !important;
	line-height: 1 !important;
}
</style>
