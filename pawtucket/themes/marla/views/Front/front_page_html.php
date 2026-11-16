<?php
/** ---------------------------------------------------------------------
 * themes/default/views/Front/front_page_html.php : MARLA ROM Collection Home
 * ----------------------------------------------------------------------
 * CollectiveAccess
 * Open-source collections management software
 * ----------------------------------------------------------------------
 */

$va_access_values = $this->getVar("access_values");
$qr_res = $this->getVar('featured_set_items_as_search_result');
$vs_marketing_url = function_exists('marlaGetMarketingUrl') ? marlaGetMarketingUrl($this->request) : 'https://marla-test.lore-club.org';
$vs_browse_url = caNavUrl($this->request, '', 'Browse', 'occurrences');
$vs_artifacts_url = caNavUrl($this->request, '', 'Browse', 'objects');
$vs_search_url = caNavUrl($this->request, '', 'MultiSearch', 'Index');
$vs_vg_url = caNavUrl($this->request, '', 'Browse', 'occurrences');
$vn_ttrpg_type_id = (int)caGetListItemID('object_types', 'tabletop_game');
$vn_hardware_type_id = (int)caGetListItemID('object_types', 'hardware_console');
$vs_ttrpg_url = $vn_ttrpg_type_id ? caNavUrl($this->request, '', 'Browse', 'objects', ['facet' => 'type_facet', 'id' => $vn_ttrpg_type_id]) : $vs_artifacts_url;
$vs_hardware_url = $vn_hardware_type_id ? caNavUrl($this->request, '', 'Browse', 'objects', ['facet' => 'type_facet', 'id' => $vn_hardware_type_id]) : $vs_artifacts_url;
?>

<div class="marla-front-container">
	<!-- Hero Section -->
	<section class="marla-hero rvt-m-bottom-xxl">
		<h1 class="marla-hero__title">Replayable Object Menagerie (ROM) Collection</h1>
		<p class="marla-hero__lead">
			The digital catalog of the Media Arts Research and Learning Arcade (MARLA) at Indiana University Indianapolis. Explore over 1,000 cataloged playable works and 1,400 physical artifacts spanning video games, consoles, tabletop role-playing games (TTRPGs), board games, and play hardware preserved for hands-on research, learning, and play.
		</p>
		
		<!-- Prominent Search & Browse Bar -->
		<div class="marla-hero__search-box rvt-m-top-lg">
			<form action="<?= $vs_search_url; ?>" method="get" class="rvt-flex rvt-gap-sm marla-search-form" target="_self">
				<div class="rvt-input-group" style="flex-grow: 1; margin: 0;">
					<div class="rvt-input-group__prepend [ rvt-p-all-sm rvt-flex rvt-items-center rvt-justify-center rvt-color-crimson-500 ]">
						<svg xmlns="http://www.w3.org/2000/svg" aria-hidden="true" fill="currentColor" focusable="false" height="18" viewBox="0 0 16 16" width="18">
							<path d="M7 2a5 5 0 1 0 0 10A5 5 0 0 0 7 2ZM0 7a7 7 0 1 1 12.606 4.192l3.101 3.1-1.414 1.415-3.1-3.1A7 7 0 0 1 0 7Z"/>
						</svg>
					</div>
					<input class="rvt-text-input rvt-input-group__input" type="text" name="search" placeholder="Search playable works, video games, TTRPGs, board games, consoles, publishers..." aria-label="Search the ROM Collection" />
					<div class="rvt-input-group__append">
						<button class="rvt-button rvt-button--solid" type="submit">Search</button>
					</div>
				</div>
			</form>
			<div class="marla-hero__actions rvt-m-top-md rvt-flex rvt-flex-wrap rvt-items-center rvt-gap-sm">
				<a class="rvt-button rvt-button--secondary" href="<?= $vs_browse_url; ?>" target="_self">Browse Playable Works &rarr;</a>
				<a class="rvt-button rvt-button--plain" href="<?= $vs_artifacts_url; ?>" target="_self">Browse Physical Artifacts &rarr;</a>
				<a class="rvt-button rvt-button--plain" href="<?= $vs_marketing_url; ?>/about/" target="_self">About MARLA &rarr;</a>
				<a class="rvt-button rvt-button--plain" href="<?= $vs_marketing_url; ?>/contact/" target="_self">Visit the Lab &rarr;</a>
			</div>
		</div>
	</section>

	<!-- Featured Highlights Showcase -->
	<?php if ($qr_res && $qr_res->numHits()) { ?>
	<section class="marla-featured-section rvt-m-bottom-xxl">
		<div class="marla-section-header rvt-m-bottom-md rvt-flex rvt-justify-between rvt-items-end rvt-flex-wrap rvt-gap-sm">
			<div>
				<h2 class="marla-section-title">Featured Highlights</h2>
				<p class="marla-section-subtitle">Rotating selections from our video game, tabletop, and hardware archive.</p>
			</div>
			<a class="rvt-link rvt-text-bold" href="<?= $vs_browse_url; ?>" target="_self">Explore all playable works &rarr;</a>
		</div>

		<div class="marla-featured-grid">
			<?php
			$vn_count = 0;
			while ($qr_res->nextHit()) {
				$vn_object_id = (int)$qr_res->get("ca_objects.object_id");
				$vs_title = $qr_res->get("ca_objects.preferred_labels.name");
				if (!$vs_title) {
					$vs_title = "Untitled Object";
				}
				// Clean multi-value or bracketed titles
				if (strpos($vs_title, ';') !== false) {
					$va_parts = explode(';', $vs_title);
					$vs_title = trim(end($va_parts));
				}
				$vs_title = preg_replace('/^\[(.*?)\]\s*(Game Box|Game Disc.*|Cartridge.*)?$/i', '$1', $vs_title);

				$vs_platform = $qr_res->get("ca_objects.platform");
				$vs_media_tag = $qr_res->get("ca_object_representations.media.mediumlarge", array("checkAccess" => $va_access_values));
				$vs_detail_url = caDetailUrl($this->request, 'ca_objects', $vn_object_id);

				if (!$vs_media_tag) {
					$vs_media_tag = $qr_res->get("ca_object_representations.media.large", array("checkAccess" => $va_access_values));
				}
			?>
			<article class="marla-game-card">
				<a href="<?= $vs_detail_url; ?>" class="marla-game-card__media-link" target="_self">
					<div class="marla-game-card__media-wrapper">
						<?php if ($vs_media_tag) { ?>
							<?= $vs_media_tag; ?>
						<?php } else { ?>
							<div class="marla-game-card__placeholder">
								<svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="#990000" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
									<rect x="2" y="6" width="20" height="12" rx="2"/>
									<path d="M6 12h4m-2-2v4m10-2h.01m-3 0h.01"/>
								</svg>
							</div>
						<?php } ?>
					</div>
				</a>
				<div class="marla-game-card__body">
					<?php if ($vs_platform) { ?>
						<span class="marla-platform-pill"><?= htmlspecialchars($vs_platform); ?></span>
					<?php } ?>
					<h3 class="marla-game-card__title">
						<a href="<?= $vs_detail_url; ?>" target="_self"><?= htmlspecialchars($vs_title); ?></a>
					</h3>
				</div>
			</article>
			<?php
				$vn_count++;
				if ($vn_count >= 8) {
					break;
				}
			}
			?>
		</div>
	</section>
	<?php } ?>

	<!-- Explore Categories / Highlights Grid -->
	<section class="marla-categories-section rvt-m-bottom-xxl">
		<h2 class="marla-section-title rvt-m-bottom-md">Explore the Arcade Holdings</h2>
		<div class="marla-categories-grid">
			<div class="marla-info-card">
				<div class="marla-info-card__icon rvt-color-crimson-500">
					<svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
						<rect x="2" y="6" width="20" height="12" rx="2"/>
						<path d="M6 12h4m-2-2v4m7-2h.01m2-2h.01"/>
					</svg>
				</div>
				<h3 class="marla-info-card__title">Video Games</h3>
				<p class="marla-info-card__text">
					Browse over 1,100 cataloged game releases across cartridges, optical discs, packaging, and digital media spanning five decades of interactive entertainment.
				</p>
				<a class="rvt-button rvt-button--secondary rvt-m-top-sm" href="<?= $vs_vg_url; ?>" target="_self">Browse Playable Works</a>
			</div>

			<div class="marla-info-card">
				<div class="marla-info-card__icon rvt-color-crimson-500">
					<!-- Tabletop / Dice SVG icon -->
					<svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
						<rect x="3" y="3" width="18" height="18" rx="2" ry="2"/>
						<circle cx="8.5" cy="8.5" r="1.5" fill="currentColor"/>
						<circle cx="15.5" cy="8.5" r="1.5" fill="currentColor"/>
						<circle cx="12" cy="12" r="1.5" fill="currentColor"/>
						<circle cx="8.5" cy="15.5" r="1.5" fill="currentColor"/>
						<circle cx="15.5" cy="15.5" r="1.5" fill="currentColor"/>
					</svg>
				</div>
				<h3 class="marla-info-card__title">TTRPGs &amp; Board Games</h3>
				<p class="marla-info-card__text">
					Preserving analog play through tabletop role-playing game rulebooks, campaign modules, sourcebooks, board games, and card games available for study and table play.
				</p>
				<a class="rvt-button rvt-button--secondary rvt-m-top-sm" href="<?= $vs_ttrpg_url; ?>" target="_self">Explore Tabletop</a>
			</div>

			<div class="marla-info-card">
				<div class="marla-info-card__icon rvt-color-crimson-500">
					<svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
						<rect x="2" y="3" width="20" height="14" rx="2"/>
						<line x1="8" y1="21" x2="16" y2="21"/>
						<line x1="12" y1="17" x2="12" y2="21"/>
					</svg>
				</div>
				<h3 class="marla-info-card__title">Consoles &amp; Hardware</h3>
				<p class="marla-info-card__text">
					Explore dedicated arcade stations, original home systems, handhelds, CRT monitors, and peripherals set up for authentic play and hardware research.
				</p>
				<a class="rvt-button rvt-button--secondary rvt-m-top-sm" href="<?= $vs_hardware_url; ?>" target="_self">Browse Hardware</a>
			</div>

			<div class="marla-info-card">
				<div class="marla-info-card__icon rvt-color-crimson-500">
					<svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
						<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
						<circle cx="9" cy="7" r="4"/>
						<path d="M23 21v-2a4 4 0 0 0-3-3.87"/>
						<path d="M16 3.13a4 4 0 0 1 0 7.75"/>
					</svg>
				</div>
				<h3 class="marla-info-card__title">Visit MARLA on Campus</h3>
				<p class="marla-info-card__text">
					Located in the Luddy School at 535 W. Michigan St. Come sit on our couch, roll dice, explore classic systems, or conduct hands-on game studies.
				</p>
				<a class="rvt-button rvt-button--secondary rvt-m-top-sm" href="<?= $vs_marketing_url; ?>/contact/" target="_self">Plan Your Visit</a>
			</div>
		</div>
	</section>
</div>
