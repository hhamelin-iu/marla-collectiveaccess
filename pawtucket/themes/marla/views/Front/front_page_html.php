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
$vs_marketing_url = function_exists('marlaGetMarketingUrl') ? marlaGetMarketingUrl($this->request) : 'https://marla.iu.edu';
$vs_browse_url = caNavUrl($this->request, '', 'Browse', 'occurrences');
$vs_artifacts_url = caNavUrl($this->request, '', 'Browse', 'objects');
$vs_search_url = caNavUrl($this->request, '', 'MultiSearch', 'Index');
$vs_vg_url = caNavUrl($this->request, '', 'Browse', 'occurrences');
$vn_ttrpg_type_id = (int)caGetListItemID('object_types', 'tabletop_game');
$vs_ttrpg_url = $vn_ttrpg_type_id ? caNavUrl($this->request, '', 'Browse', 'objects', ['facet' => 'type_facet', 'id' => $vn_ttrpg_type_id]) : $vs_artifacts_url;
$vs_hardware_url = caNavUrl($this->request, '', 'Browse', 'products');
// Playable Works are the content kinds; hardware and merchandise models are counted apart.
$vs_content_kind_ids = join(',', marlaKindTypeIds(MARLA_CONTENT_KINDS) ?: [0]);

// Live published counts for accurate hero and category copy
$o_front_db = new Db();
$vn_works_total = 0;
$vn_artifacts_total = 0;
$qr_wc = $o_front_db->query("SELECT COUNT(*) c FROM ca_occurrences WHERE deleted = 0 AND access = 1 AND type_id IN ({$vs_content_kind_ids})");
if ($qr_wc && $qr_wc->nextRow()) { $vn_works_total = (int)$qr_wc->get('c'); }
$qr_ac = $o_front_db->query("SELECT COUNT(*) c FROM ca_objects WHERE deleted = 0 AND access = 1 AND parent_id IS NULL");
if ($qr_ac && $qr_ac->nextRow()) { $vn_artifacts_total = (int)$qr_ac->get('c'); }
$vs_works_count_fmt = $vn_works_total > 0 ? number_format($vn_works_total) : '1,000+';
$vs_artifacts_count_fmt = $vn_artifacts_total > 0 ? number_format($vn_artifacts_total) : '1,300+';

// Build Featured Highlights: prefer curated frontPage set if present; otherwise showcase
// Playable Works (ca_occurrences) with cover art that MARLA physically holds in the lab.
$vb_has_curated_set = false;
$qr_set_chk = $o_front_db->query("SELECT s.set_id FROM ca_sets s JOIN ca_set_items si ON si.set_id = s.set_id WHERE s.deleted = 0 AND s.set_code = 'frontPage' LIMIT 1");
if ($qr_set_chk && $qr_set_chk->nextRow()) { $vb_has_curated_set = true; }

$va_featured_cards = [];
if (!$vb_has_curated_set) {
	// Deterministic daily rotation of 8 Playable Works with cover art and owned physical copies
	$vn_seed = (int)date('Ymd');
	$qr_fw = $o_front_db->query("
		SELECT o.occurrence_id, l.name
		FROM ca_occurrences o
		JOIN ca_occurrence_labels l ON l.occurrence_id = o.occurrence_id AND l.is_preferred = 1
		JOIN ca_object_representations_x_occurrences oxr ON oxr.occurrence_id = o.occurrence_id
		JOIN ca_object_representations r ON r.representation_id = oxr.representation_id AND r.deleted = 0 AND r.access = 1
		JOIN ca_objects_x_occurrences oxo ON oxo.occurrence_id = o.occurrence_id
		JOIN ca_objects obj ON obj.object_id = oxo.object_id AND obj.deleted = 0 AND obj.access = 1
		WHERE o.deleted = 0 AND o.access = 1 AND o.type_id IN ({$vs_content_kind_ids})
		GROUP BY o.occurrence_id, l.name
		ORDER BY CRC32(CONCAT(o.occurrence_id, '-', ?))
		LIMIT 8
	", [$vn_seed]);
	$va_fw_ids = [];
	$va_fw_titles = [];
	while ($qr_fw && $qr_fw->nextRow()) {
		$vn_oid = (int)$qr_fw->get('occurrence_id');
		$va_fw_ids[] = $vn_oid;
		$va_fw_titles[$vn_oid] = $qr_fw->get('name');
	}
	if (!empty($va_fw_ids)) {
		$va_fw_imgs = caGetDisplayImagesForAuthorityItems('ca_occurrences', $va_fw_ids, [
			'version' => 'mediumlarge',
			'checkAccess' => $va_access_values
		]);
		foreach ($va_fw_ids as $vn_oid) {
			$t_w = new ca_occurrences($vn_oid);
			$vs_owned_plat = '';
			$vs_raw_plats = $t_w->get('ca_objects.platform', ['convertCodesToDisplayText' => true, 'delimiter' => ';']);
			foreach (preg_split('/\s*;\s*/', (string)$vs_raw_plats) as $vs_p) {
				$vs_p = trim($vs_p);
				if ($vs_p !== '' && !in_array(strtolower($vs_p), ['none', 'n/a', 'print', 'multi-platform'])) {
					$vs_owned_plat = $vs_p;
					break;
				}
			}
			$va_featured_cards[] = [
				'title' => $va_fw_titles[$vn_oid] ?: 'Untitled Work',
				'pill' => $vs_owned_plat ?: 'Playable Work',
				'media' => $va_fw_imgs[$vn_oid] ?? '',
				'url' => caDetailUrl($this->request, 'ca_occurrences', $vn_oid),
			];
		}
	}
}
?>

<div class="marla-front-container">
	<!-- Hero: what this is, how big it is, and a search box -->
	<section class="marla-hero" aria-labelledby="marla-hero-title">
		<p class="marla-hero__eyebrow">Media Arts Research and Learning Arcade &middot; <?= (function_exists('marlaOfficialBranding') && marlaOfficialBranding($this->request)) ? 'IU Indianapolis' : 'Proof of concept'; ?></p>
		<h1 id="marla-hero-title" class="marla-hero__title">Replayable Object Menagerie (ROM) Collection</h1>
		<p class="marla-hero__lead">
			Every game, console, tabletop game and piece of play hardware the arcade keeps, catalogued for research, teaching and play. Look up a title to see which platform the lab has it on and which shelf it is on.
		</p>
		<ul class="marla-hero__stats">
			<li><strong><?= $vs_works_count_fmt; ?></strong> <span>playable works</span></li>
			<li><strong><?= $vs_artifacts_count_fmt; ?></strong> <span>physical artifacts</span></li>
			<li><strong>IT&nbsp;420</strong> <span>the arcade room</span></li>
		</ul>

		<div class="marla-hero__search-box">
			<form action="<?= $vs_search_url; ?>" method="get" class="rvt-flex rvt-gap-sm marla-search-form" target="_self" role="search" aria-label="Search the collection">
				<div class="rvt-input-group" style="flex-grow: 1; margin: 0;">
					<div class="rvt-input-group__prepend [ rvt-p-all-sm rvt-flex rvt-items-center rvt-justify-center rvt-color-crimson-500 ]">
						<svg xmlns="http://www.w3.org/2000/svg" aria-hidden="true" fill="currentColor" focusable="false" height="18" viewBox="0 0 16 16" width="18">
							<path d="M7 2a5 5 0 1 0 0 10A5 5 0 0 0 7 2ZM0 7a7 7 0 1 1 12.606 4.192l3.101 3.1-1.414 1.415-3.1-3.1A7 7 0 0 1 0 7Z"/>
						</svg>
					</div>
					<input class="rvt-text-input rvt-input-group__input" type="text" name="search" placeholder="Try a title, a console or a publisher" aria-label="Search the ROM Collection" />
					<div class="rvt-input-group__append">
						<button class="rvt-button rvt-button--solid" type="submit">Search</button>
					</div>
				</div>
			</form>
			<div class="marla-hero__actions">
				<a class="marla-hero__btn marla-hero__btn--primary" href="<?= $vs_browse_url; ?>" target="_self">Browse playable works</a>
				<a class="marla-hero__btn" href="<?= $vs_artifacts_url; ?>" target="_self">Browse physical artifacts</a>
				<a class="marla-hero__link" href="<?= $vs_marketing_url; ?>/about/" target="_self">About MARLA</a>
				<a class="marla-hero__link" href="<?= $vs_marketing_url; ?>/contact/" target="_self">Visit the lab</a>
			</div>
		</div>
	</section>

	<!-- Featured Highlights Showcase -->
	<?php
	if (empty($va_featured_cards) && $qr_res && $qr_res->numHits()) {
		$vn_count = 0;
		while ($qr_res->nextHit()) {
			$vn_object_id = (int)$qr_res->get("ca_objects.object_id");
			$vs_title = $qr_res->get("ca_objects.preferred_labels.name") ?: "Untitled Object";
			if (strpos($vs_title, ';') !== false) {
				$va_parts = explode(';', $vs_title);
				$vs_title = trim(end($va_parts));
			}
			$vs_title = preg_replace('/^\[(.*?)\]\s*(Game Box|Game Disc.*|Cartridge.*)?$/i', '$1', $vs_title);

			$vs_platform = trim((string)$qr_res->get("ca_objects.platform", ['convertCodesToDisplayText' => true]));
			if ($vs_platform === '' || in_array(strtolower($vs_platform), ['none', 'n/a'])) {
				$vs_type_raw = trim((string)$qr_res->get("ca_objects.type_id", ['convertCodesToDisplayText' => true]));
				if (stripos($vs_type_raw, 'Book') !== false || stripos($vs_type_raw, 'Text') !== false) { $vs_platform = 'Book / Guide'; }
				elseif (stripos($vs_type_raw, 'Console') !== false) { $vs_platform = 'Console / System'; }
				elseif (stripos($vs_type_raw, 'Peripheral') !== false) { $vs_platform = 'Accessory'; }
				elseif (stripos($vs_type_raw, 'Tabletop') !== false) { $vs_platform = 'Tabletop / Board Game'; }
				else { $vs_platform = $vs_type_raw ?: 'Archive Item'; }
			}
			$vs_media_tag = $qr_res->get("ca_object_representations.media.mediumlarge", array("checkAccess" => $va_access_values));
			if (!$vs_media_tag) {
				$vs_media_tag = $qr_res->get("ca_object_representations.media.large", array("checkAccess" => $va_access_values));
			}
			$va_featured_cards[] = [
				'title' => $vs_title,
				'pill' => $vs_platform,
				'media' => $vs_media_tag,
				'url' => caDetailUrl($this->request, 'ca_objects', $vn_object_id),
			];
			$vn_count++;
			if ($vn_count >= 8) { break; }
		}
	}
	if (!empty($va_featured_cards)) { ?>
	<section class="marla-featured-section rvt-m-bottom-xxl">
		<div class="marla-section-header rvt-m-bottom-md rvt-flex rvt-justify-between rvt-items-end rvt-flex-wrap rvt-gap-sm">
			<div>
				<h2 class="marla-section-title">Featured Highlights</h2>
				<p class="marla-section-subtitle">Daily rotating selections from playable works held in the MARLA lab.</p>
			</div>
			<a class="rvt-link rvt-text-bold" href="<?= $vs_browse_url; ?>" target="_self">Explore all playable works &rarr;</a>
		</div>

		<div class="marla-featured-grid">
			<?php foreach ($va_featured_cards as $va_card) { ?>
			<article class="marla-game-card">
				<a href="<?= $va_card['url']; ?>" class="marla-game-card__media-link" target="_self" tabindex="-1" aria-hidden="true">
					<div class="marla-game-card__media-wrapper">
						<?php if ($va_card['media']) { ?>
							<?= $va_card['media']; ?>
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
					<?php if ($va_card['pill']) { ?>
						<span class="marla-platform-pill"><?= htmlspecialchars($va_card['pill']); ?></span>
					<?php } ?>
					<h3 class="marla-game-card__title">
						<a href="<?= $va_card['url']; ?>" target="_self"><?= htmlspecialchars($va_card['title']); ?></a>
					</h3>
				</div>
			</article>
			<?php } ?>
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
					Browse <?= $vs_works_count_fmt; ?> cataloged playable works across cartridges, optical discs, packaging, and digital media spanning five decades of interactive entertainment.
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
					Explore the consoles, handhelds, controllers, accessories, and merchandise the lab holds, each listed once by model with every copy beneath it.
				</p>
				<a class="rvt-button rvt-button--secondary rvt-m-top-sm" href="<?= $vs_hardware_url; ?>" target="_self">Browse Hardware &amp; Merchandise</a>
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
