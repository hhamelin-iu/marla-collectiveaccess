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
				<a class="rvt-button rvt-button--secondary" href="<?= $vs_browse_url; ?>" target="_self">Browse Playable Works</a>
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

<style>
/* ==========================================================================
   MARLA Front Page Rivet Styles
   ========================================================================== */
.marla-front-container {
	padding-top: 1rem;
	padding-bottom: 3rem;
}

/* Hero Section */
.marla-hero {
	border-bottom: 1px solid #e0e0e0;
	padding-bottom: 2.5rem;
}

.marla-hero__title {
	font-family: var(--rvt-font-family-sans, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif) !important;
	font-weight: 700 !important;
	color: #14181a !important;
	font-size: 2.25rem !important;
	line-height: 1.2 !important;
	margin-top: 0 !important;
	margin-bottom: 0.75rem !important;
	text-transform: uppercase !important;
	letter-spacing: 0.02em !important;
}

.marla-hero__lead {
	font-size: 1.125rem !important;
	line-height: 1.6 !important;
	color: #343c42 !important;
	max-width: 52rem;
	margin: 0 !important;
	font-weight: 350 !important;
}

.marla-hero__search-box {
	max-width: 48rem;
}

.marla-search-form .rvt-input-group {
	display: flex !important;
	flex-direction: row !important;
	align-items: stretch !important;
	box-shadow: 0 1px 3px rgba(0, 0, 0, 0.08);
	border: 1px solid #b9c1c6;
	border-radius: 4px;
	overflow: hidden;
	height: 48px !important;
	background-color: #ffffff;
}

.marla-search-form .rvt-input-group__prepend {
	display: flex !important;
	align-items: center !important;
	justify-content: center !important;
	height: 100% !important;
	padding: 0 0.85rem !important;
	border: none !important;
	margin: 0 !important;
	color: #990000 !important;
}

.marla-search-form .rvt-text-input {
	flex-grow: 1 !important;
	height: 100% !important;
	border: none !important;
	outline: none !important;
	box-shadow: none !important;
	font-size: 1.05rem !important;
	padding: 0 0.85rem !important;
	margin: 0 !important;
	line-height: normal !important;
	display: flex !important;
	align-items: center !important;
}

.marla-search-form .rvt-input-group__append {
	display: flex !important;
	align-items: stretch !important;
	height: 100% !important;
	margin: 0 !important;
	padding: 0 !important;
	border: none !important;
}

.marla-search-form .rvt-button,
.marla-search-form .rvt-button--solid {
	height: 100% !important;
	min-height: 100% !important;
	display: flex !important;
	align-items: center !important;
	justify-content: center !important;
	border: none !important;
	outline: none !important;
	box-shadow: none !important;
	background-color: #990000 !important;
	color: #ffffff !important;
	border-radius: 0 !important;
	padding: 0 1.75rem !important;
	margin: 0 !important;
	font-size: 1rem !important;
	font-weight: 600 !important;
	line-height: 1 !important;
	cursor: pointer !important;
	transition: background-color 0.15s ease !important;
}

.marla-search-form .rvt-button:hover,
.marla-search-form .rvt-button--solid:hover {
	background-color: #7a0000 !important;
	color: #ffffff !important;
}

.marla-search-form .rvt-button:focus,
.marla-search-form .rvt-button--solid:focus {
	outline: 2px solid #510606 !important;
	outline-offset: -2px !important;
}

/* Section Headers */
.marla-section-title {
	font-family: var(--rvt-font-family-sans, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif) !important;
	font-weight: 700 !important;
	color: #14181a !important;
	font-size: 1.5rem !important;
	line-height: 1.25 !important;
	margin: 0 0 0.25rem 0 !important;
	text-transform: uppercase !important;
	letter-spacing: 0.02em !important;
}

.marla-section-subtitle {
	color: #465367 !important;
	font-size: 0.95rem !important;
	margin: 0 !important;
	font-weight: 350 !important;
}

/* Featured Grid */
.marla-featured-grid {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
	gap: 1.5rem;
	margin-top: 1rem;
}

.marla-game-card {
	background-color: #ffffff;
	border: 1px solid #e0e0e0;
	border-radius: 6px;
	overflow: hidden;
	display: flex;
	flex-direction: column;
	transition: transform 0.15s ease, box-shadow 0.15s ease, border-color 0.15s ease;
	box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
}

.marla-game-card:hover {
	transform: translateY(-3px);
	box-shadow: 0 6px 12px rgba(0, 0, 0, 0.08);
	border-color: #b9c1c6;
}

.marla-game-card__media-link {
	display: block;
	background-color: #f7f9fb;
	text-decoration: none !important;
}

.marla-game-card__media-wrapper {
	aspect-ratio: 3 / 4;
	width: 100%;
	display: flex;
	align-items: center;
	justify-content: center;
	overflow: hidden;
	background-color: #f7f9fb;
}

.marla-game-card__media-wrapper img {
	width: 100% !important;
	height: 100% !important;
	object-fit: cover !important;
	display: block !important;
}

.marla-game-card__placeholder {
	aspect-ratio: 3 / 4;
	width: 100%;
	display: flex;
	align-items: center;
	justify-content: center;
	background-color: #f7f9fb;
}

.marla-game-card__body {
	padding: 1rem;
	display: flex;
	flex-direction: column;
	flex-grow: 1;
}

.marla-platform-pill {
	display: inline-block;
	background-color: #f9f3eb;
	color: #6d0808;
	font-size: 0.75rem;
	font-weight: 650;
	letter-spacing: 0.02em;
	padding: 2px 8px;
	border-radius: 4px;
	margin-bottom: 0.5rem;
	align-self: flex-start;
}

.marla-game-card__title {
	font-size: 1rem !important;
	font-weight: 650 !important;
	line-height: 1.35 !important;
	margin: 0 !important;
	flex-grow: 1;
}

.marla-game-card__title a {
	color: #14181a !important;
	text-decoration: none !important;
}

.marla-game-card__title a:hover {
	color: #990000 !important;
	text-decoration: underline !important;
}

/* Categories Grid */
.marla-categories-grid {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
	gap: 1.5rem;
}

.marla-info-card {
	background-color: #ffffff;
	border: 1px solid #e0e0e0;
	border-radius: 6px;
	padding: 1.5rem;
	display: flex;
	flex-direction: column;
	box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
}

.marla-info-card__icon {
	margin-bottom: 1rem;
}

.marla-info-card__title {
	font-size: 1.2rem !important;
	font-weight: 700 !important;
	color: #14181a !important;
	margin: 0 0 0.5rem 0 !important;
}

.marla-info-card__text {
	color: #343c42 !important;
	font-size: 0.95rem !important;
	line-height: 1.5 !important;
	margin: 0 0 1rem 0 !important;
	flex-grow: 1;
}

.marla-info-card .rvt-button {
	align-self: flex-start;
}
</style>
