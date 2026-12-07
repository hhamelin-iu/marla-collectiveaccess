<?php
/* ----------------------------------------------------------------------
 * views/pageFormat/pageHeader.php : 
 * ----------------------------------------------------------------------
 * CollectiveAccess
 * Open-source collections management software
 * ----------------------------------------------------------------------
 *
 * Software by Whirl-i-Gig (http://www.whirl-i-gig.com)
 * Copyright 2014-2025 Whirl-i-Gig
 *
 * For more information visit http://www.CollectiveAccess.org
 *
 * This program is free software; you may redistribute it and/or modify it under
 * the terms of the provided license as published by Whirl-i-Gig
 *
 * CollectiveAccess is distributed in the hope that it will be useful, but
 * WITHOUT ANY WARRANTIES whatsoever, including any implied warranty of 
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  
 *
 * This source code is free and modifiable under the terms of 
 * GNU General Public License. (http://www.gnu.org/copyleft/gpl.html). See
 * the "license.txt" file for details, or visit the CollectiveAccess web site at
 * http://www.CollectiveAccess.org
 *
 * ----------------------------------------------------------------------
 */
$lightboxDisplayName = caGetLightboxDisplayName();
$lightbox_sectionHeading = ucFirst($lightboxDisplayName["section_heading"]);

# Collect the user links: they are output twice, once for toggle menu and once for nav
$user_links = array();
if($this->request->isLoggedIn()){
	$user_links[] = '<li role="presentation" class="dropdown-header">'.trim($this->request->user->get("fname")." ".$this->request->user->get("lname")).', '.$this->request->user->get("email").'</li>';
	$user_links[] = '<li class="divider nav-divider"></li>';
	if(caDisplayLightbox($this->request)){
		$user_links[] = "<li>".caNavLink($this->request, $lightbox_sectionHeading, '', '', 'Lightbox', 'Index', array())."</li>";
	}
	$user_links[] = "<li>".caNavLink($this->request, _t('User Profile'), '', '', 'LoginReg', 'profileForm', array())."</li>";
	
	if ($this->request->config->get('use_submission_interface')) {
		$user_links[] = "<li>".caNavLink($this->request, _t('Submit content'), '', '', 'Contribute', 'List', array())."</li>";
	}
	$user_links[] = "<li>".caNavLink($this->request, _t('Logout'), '', '', 'LoginReg', 'Logout', array())."</li>";
} else {	
	if (!$this->request->config->get(['dontAllowRegistrationAndLogin', 'dont_allow_registration_and_login']) || $this->request->config->get('pawtucket_requires_login')) { $user_links[] = "<li><a href='#' onclick='caMediaPanel.showPanel(\"".caNavUrl($this->request, '', 'LoginReg', 'LoginForm', array())."\"); return false;' >"._t("Login")."</a></li>"; }
	if (!$this->request->config->get(['dontAllowRegistrationAndLogin', 'dont_allow_registration_and_login']) && !$this->request->config->get('dontAllowRegistration')) { $user_links[] = "<li><a href='#' onclick='caMediaPanel.showPanel(\"".caNavUrl($this->request, '', 'LoginReg', 'RegisterForm', array())."\"); return false;' >"._t("Register")."</a></li>"; }
}
$has_user_links = (sizeof($user_links) > 0);
$vs_marketing_url = function_exists('marlaGetMarketingUrl') ? marlaGetMarketingUrl($this->request) : 'https://marla.iu.edu';
// IU branding switch: conf/app.conf marla_official_iu_branding (0 = proof of concept, 1 = official).
$vb_official = function_exists('marlaOfficialBranding') && marlaOfficialBranding($this->request);
$vs_catalog_home_url = caNavUrl($this->request, '', 'Front', 'Index');
$vs_nav_ctl = $this->request->getController();
$vs_nav_act = $this->request->getAction();
if ($vb_official) {
	// Matches marla.iu.edu's five-item nav, with Digital Catalog active.
	$va_site_nav = [
		['About', $vs_marketing_url . '/about/', false],
		['Explore Collections', $vs_marketing_url . '/collections/', false],
		['Digital Catalog', $vs_catalog_home_url, true],
		['Blog', $vs_marketing_url . '/blog/', false],
		['Contact', $vs_marketing_url . '/contact/', false],
	];
} else {
	// Proof of concept: the catalog's own sections, and a clearly labelled link out to the official site.
	$va_site_nav = [
		['Catalog', $vs_catalog_home_url, in_array($vs_nav_ctl, ['Front', 'Index'], true)],
		['Playable Works', caNavUrl($this->request, '', 'Browse', 'occurrences'), $vs_nav_ctl === 'Browse' && $vs_nav_act === 'occurrences'],
		['Hardware & Merchandise', caNavUrl($this->request, '', 'Browse', 'products'), $vs_nav_ctl === 'Browse' && $vs_nav_act === 'products'],
		['Artifacts', caNavUrl($this->request, '', 'Browse', 'objects'), $vs_nav_ctl === 'Browse' && $vs_nav_act === 'objects'],
		['Official MARLA site', $vs_marketing_url . '/', false],
	];
}
$vs_favicon_dir = $this->request->getThemeUrlPath() . '/assets/pawtucket/graphics/' . ($vb_official ? 'favicons' : 'favicons-poc');
$vs_favicon_v = $vb_official ? 'iu' : 'poc';

?><!DOCTYPE html>
<html lang="en">
	<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0, minimum-scale=1.0"/>
	<!-- Favicons (local assets only; external assets.iu.edu can stall load). IU trident when
	     official, a neutral placeholder while the catalog is a proof of concept. -->
	<link rel="icon" type="image/x-icon" href="<?= $vs_favicon_dir; ?>/favicon.ico?v=<?= $vs_favicon_v; ?>"/>
	<link rel="shortcut icon" href="<?= $vs_favicon_dir; ?>/favicon.ico?v=<?= $vs_favicon_v; ?>"/>
	<link rel="icon" type="image/png" sizes="32x32" href="<?= $vs_favicon_dir; ?>/favicon-32x32.png?v=<?= $vs_favicon_v; ?>"/>
	<link rel="icon" type="image/png" sizes="16x16" href="<?= $vs_favicon_dir; ?>/favicon-16x16.png?v=<?= $vs_favicon_v; ?>"/>
	<link rel="apple-touch-icon" sizes="180x180" href="<?= $vs_favicon_dir; ?>/apple-touch-icon.png?v=<?= $vs_favicon_v; ?>"/>
<?php if (!$vb_official) { ?>
	<!-- Proof of concept: keep it out of search results, where it could pass for an IU site. -->
	<meta name="robots" content="noindex, nofollow"/>
<?php } ?>
	<?= MetaTagManager::getHTML(); ?>
	<?php
		// Stock Pawtucket's Detail controller always queues the Google Maps bundle, even with no
		// API key and no map on the page. MARLA has no maps, so drop those tags: they are dead
		// weight, throw "google is not defined", and send every visitor's request to Google.
		print preg_replace('~<script[^>]+(maps\.googleapis\.com|ca\.googlemaps\.js|/assets/google/)[^>]*></script>\s*~i', '', AssetLoadManager::getLoadHTML($this->request));
	?>
	<?php $vs_marla_base_css_v = @filemtime(__CA_THEME_DIR__ . '/assets/pawtucket/css/marla-base.css') ?: '1'; ?>
	<!-- Must follow stock main.css (above) and precede Rivet: see the header of marla-base.css -->
	<link rel="stylesheet" href="<?= $this->request->getThemeUrlPath(); ?>/assets/pawtucket/css/marla-base.css?v=<?= $vs_marla_base_css_v; ?>" type="text/css" media="all"/>

	<!-- Indiana University Rivet 3 Design System -->
	<link rel="preconnect" href="https://fonts.googleapis.com" />
	<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin="" />
	<link rel="stylesheet" href="<?= $this->request->getThemeUrlPath(); ?>/assets/vendor/rivet-core-3.0.0-alpha.9/rivet.css"/>
	<link rel="stylesheet" href="<?= $this->request->getThemeUrlPath(); ?>/assets/vendor/rivet-core-3.0.0-alpha.9/rivet-stickers.css"/>
	<link rel="stylesheet" href="<?= $this->request->getThemeUrlPath(); ?>/assets/vendor/rivet-core-3.0.0-alpha.9/rivet-icons.css"/>
	<?php $vs_marla_css_v = @filemtime(__CA_THEME_DIR__ . '/assets/pawtucket/css/marla.css') ?: '1'; ?>
	<link rel="stylesheet" href="<?= $this->request->getThemeUrlPath(); ?>/assets/pawtucket/css/marla.css?v=<?= $vs_marla_css_v; ?>" type="text/css" media="all"/>
	<?php $vs_marla_a11y_css_v = @filemtime(__CA_THEME_DIR__ . '/assets/pawtucket/css/marla-a11y.css') ?: '1'; ?>
	<link rel="stylesheet" href="<?= $this->request->getThemeUrlPath(); ?>/assets/pawtucket/css/marla-a11y.css?v=<?= $vs_marla_a11y_css_v; ?>" type="text/css" media="all"/>
	<?php $vs_marla_detail_css_v = @filemtime(__CA_THEME_DIR__ . '/assets/pawtucket/css/marla-detail.css') ?: '1'; ?>
	<link rel="stylesheet" href="<?= $this->request->getThemeUrlPath(); ?>/assets/pawtucket/css/marla-detail.css?v=<?= $vs_marla_detail_css_v; ?>" type="text/css" media="all"/>

	<title><?= (MetaTagManager::getWindowTitle()) ? MetaTagManager::getWindowTitle() : $this->request->config->get("app_display_name"); ?></title>
	
	<script type="text/javascript">
		jQuery(document).ready(function() {
    		jQuery('#browse-menu').on('click mouseover mouseout mousemove mouseenter',function(e) { e.stopPropagation(); });
    	});
	</script>
</head>
<body class="rvt-page<?= $vb_official ? '' : ' marla-poc'; ?>">
	<a class="rvt-skip-link" href="#main-content">Skip to main content</a>

	<!-- Rivet header (matches marla.iu.edu when official) -->
	<header class="rvt-header" data-site-header="">
		<div class="rvt-header__inner">
<?php if ($vb_official) { ?>
			<!-- IU Lockup & Trident -->
			<a class="rvt-lockup" href="<?= $vs_marketing_url; ?>/" target="_self">
				<div class="rvt-lockup__tab">
					<rvt-logo-iu tab="true"/>
				</div>
				<div class="rvt-lockup__body">
					<div class="rvt-lockup__title">Media Arts Research and Learning Arcade</div>
					<div class="rvt-lockup__subtitle">Indiana University Indianapolis</div>
				</div>
			</a>
<?php } else { ?>
			<!-- Proof of concept: placeholder mark, no IU trident or name -->
			<a class="rvt-lockup marla-poc-lockup" href="<?= $vs_catalog_home_url; ?>" target="_self">
				<div class="marla-poc-mark" aria-hidden="true">
					<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32" width="32" height="32" focusable="false"><rect x="4.5" y="10.5" width="23" height="12" rx="6" fill="#fff"/><path fill="#334155" d="M9.3 15.4h1.7v-1.7h1.2v1.7h1.7v1.2h-1.7v1.7h-1.2v-1.7H9.3z"/><circle cx="20.5" cy="15" r="1.45" fill="#334155"/><circle cx="23" cy="17.9" r="1.45" fill="#334155"/></svg>
				</div>
				<div class="rvt-lockup__body">
					<div class="rvt-lockup__title">MARLA ROM Collection</div>
					<div class="rvt-lockup__subtitle">Proof of concept &middot; not an official Indiana University site</div>
				</div>
			</a>
<?php } ?>

			<!-- Site navigation ($va_site_nav, above: marla.iu.edu's when official, the catalog's own otherwise) -->
			<div class="rvt-header__controls">
				<nav class="rvt-header-menu" data-rvt-priority-nav="" aria-label="Main Site Navigation">
					<ul class="rvt-header-menu__list" data-rvt-priority-nav-links="">
<?php foreach ($va_site_nav as [$vs_nav_label, $vs_nav_url, $vb_nav_active]) { ?>
						<li class="rvt-header-menu__item<?= $vb_nav_active ? ' rvt-header-menu__item--active' : ''; ?>">
							<a class="rvt-header-menu__link" href="<?= htmlspecialchars($vs_nav_url); ?>"<?= $vb_nav_active ? ' aria-current="page"' : ''; ?> target="_self"><?= htmlspecialchars($vs_nav_label); ?></a>
						</li>
<?php } ?>
					</ul>
				</nav>
			</div>

			<!-- Header Buttons: Mobile Menu and Search -->
			<div class="rvt-header__buttons">
				<button aria-label="Toggle menu" class="rvt-header__button rvt-header__button--mobile-menu" data-rvt-dialog-trigger="mobile-menu">
					<svg xmlns="http://www.w3.org/2000/svg" aria-hidden="true" fill="currentColor" focusable="false" height="16" viewBox="0 0 16 16" width="16"><path d="M15 4H1V2h14v2Zm0 5H1V7h14v2ZM1 14h14v-2H1v2Z"/></svg>
				</button>
				<button aria-label="Toggle search bar" class="rvt-header__button" data-rvt-dialog-trigger="search-bar">
					<svg xmlns="http://www.w3.org/2000/svg" aria-hidden="true" fill="currentColor" focusable="false" height="16" viewBox="0 0 16 16" width="16"><path d="M7 2a5 5 0 1 0 0 10A5 5 0 0 0 7 2ZM0 7a7 7 0 1 1 12.606 4.192l3.101 3.1-1.414 1.415-3.1-3.1A7 7 0 0 1 0 7Z"/></svg>
				</button>
			</div>
		</div>

		<!-- Mobile Navigation Drawer -->
		<div aria-describedby="dialog-description" aria-labelledby="dialog-title" aria-modal="true" class="rvt-header__mobile-menu" data-rvt-dialog="mobile-menu" data-rvt-dialog-darken-page="" data-rvt-dialog-disable-page-interaction="" data-rvt-dialog-modal="" hidden="" id="mobile-menu" role="dialog" tabindex="-1">
			<nav aria-label="Global" class="rvt-sidenav" data-rvt-sidenav="">
				<span class="rvt-sidenav__label [ rvt-p-left-sm ]">Site navigation</span>
				<ul class="rvt-sidenav__list [ rvt-p-top-xs ]">
<?php foreach ($va_site_nav as [$vs_nav_label, $vs_nav_url, $vb_nav_active]) { ?>
					<li class="rvt-sidenav__item">
						<a class="rvt-sidenav__link" href="<?= htmlspecialchars($vs_nav_url); ?>"<?= $vb_nav_active ? ' aria-current="page"' : ''; ?> target="_self"><?= htmlspecialchars($vs_nav_label); ?></a>
					</li>
<?php } ?>
				</ul>
			</nav>
			<button aria-label="Toggle menu" class="rvt-header__button rvt-header__button--mobile-menu-close" data-rvt-dialog-close="mobile-menu" role="button">
				<svg xmlns="http://www.w3.org/2000/svg" aria-hidden="true" fill="currentColor" focusable="false" height="16" viewBox="0 0 16 16" width="16"><path d="m3.5 2.086 4.5 4.5 4.5-4.5L13.914 3.5 9.414 8l4.5 4.5-1.414 1.414-4.5-4.5-4.5 4.5L2.086 12.5l4.5-4.5-4.5-4.5L3.5 2.086Z"/></svg>
			</button>
		</div>

		<!-- Search Bar Slide-Down Dialog -->
		<div aria-label="search" aria-modal="true" class="rvt-header__search-bar" data-rvt-dialog="search-bar" data-rvt-dialog-disable-page-interaction="" data-rvt-dialog-modal="" hidden="true" id="search-bar" role="dialog" tabindex="-1">
			<div class="rvt-header__search-bar-inner">
				<form action="<?= caNavUrl($this->request, '', 'MultiSearch', 'Index'); ?>" class="rvt-container" method="get">
					<label class="rvt-label rvt-sr-only" for="search">Search the catalog</label>
					<div class="rvt-input-group [ rvt-m-top-none rvt-gap-xs ]">
						<div class="rvt-input-group__prepend [ rvt-p-all-sm rvt-flex rvt-items-center rvt-justify-center rvt-color-crimson-500 ]">
							<svg xmlns="http://www.w3.org/2000/svg" aria-hidden="true" fill="currentColor" focusable="false" height="16" viewBox="0 0 16 16" width="16">
								<path d="M7 2a5 5 0 1 0 0 10A5 5 0 0 0 7 2ZM0 7a7 7 0 1 1 12.606 4.192l3.101 3.1-1.414 1.415-3.1-3.1A7 7 0 0 1 0 7Z"/>
							</svg>
						</div>
						<input class="rvt-text-input rvt-input-group__input [ rvt-border-all-none ]" id="search" name="search" placeholder="Search the catalog..." type="text"/>
						<div class="rvt-input-group__append [ rvt-flex rvt-gap-xs ]">
							<button class="rvt-button rvt-button--solid" type="submit">
								<span>Search</span>
							</button>
							<button class="rvt-button rvt-sr-only rvt-focusable" data-rvt-dialog-close="search-bar" type="button">
								Close search
							</button>
						</div>
					</div>
				</form>
			</div>
		</div>
	</header>
<?php if (!$vb_official) { ?>
	<!-- Proof of concept notice (IU branding switch off: conf/app.conf marla_official_iu_branding) -->
	<div class="marla-poc-notice" role="note" aria-label="About this site">
		<div class="rvt-container">
			<p><strong>Proof of concept.</strong> This catalog is a working prototype built for MARLA. It has not been reviewed or approved by Indiana University and is not an official IU website. For the official MARLA site, visit <a href="<?= $vs_marketing_url; ?>/">marla.iu.edu</a>.</p>
		</div>
	</div>
<?php } ?>

	<main id="main-content">
		<!-- Hairline Divider Matching MARLA Layout -->
		<div class="rvt-container">
			<hr aria-hidden="true" class="rvt-m-all-none"/>
		</div>

		<!-- Native Rivet Breadcrumbs -->
		<?php
		$vs_controller = $this->request->getController();
		$vs_action = $this->request->getAction();
		$vs_action_extra = urldecode($this->request->getActionExtra());
		// Detail URLs carry the accession number / identifier (use_identifiers_in_urls = 1),
		// or "id:123" for internal IDs. Resolve to the primary key for the breadcrumb.
		$vn_item_id = 0;
		if (preg_match('/^id:(\d+)$/', $vs_action_extra, $va_id_m)) {
			$vn_item_id = (int)$va_id_m[1];
		} elseif (in_array($vs_action, ['occurrences', 'objects']) && strlen($vs_action_extra)) {
			$t_lookup = Datamodel::getInstance(($vs_action === 'objects') ? 'ca_objects' : 'ca_occurrences', true);
			if ($t_lookup && $t_lookup->load(['idno' => $vs_action_extra, 'deleted' => 0])) {
				$vn_item_id = (int)$t_lookup->getPrimaryKey();
			} elseif (ctype_digit($vs_action_extra)) {
				$vn_item_id = (int)$vs_action_extra;
			}
		}

		// Official: the trail starts on marla.iu.edu. Proof of concept: it starts at the catalog.
		$va_crumbs = $vb_official ? [
			['label' => 'Home', 'url' => $vs_marketing_url . '/'],
			['label' => 'Explore Collections', 'url' => $vs_marketing_url . '/collections/'],
		] : [];

		$vs_front_url = $vs_catalog_home_url;
		$vs_works_browse_url = caNavUrl($this->request, '', 'Browse', 'occurrences');
		$vs_artifacts_browse_url = caNavUrl($this->request, '', 'Browse', 'objects');

		if ($vs_controller === 'Front' || ($vs_controller === 'Index' && $vs_action === 'Index')) {
			$va_crumbs[] = ['label' => 'ROM Collection', 'url' => null];
		} elseif ($vs_controller === 'Browse') {
			$va_crumbs[] = ['label' => 'ROM Collection', 'url' => $vs_front_url];
			if ($vs_action === 'occurrences') {
				$va_crumbs[] = ['label' => 'Browse Works', 'url' => null];
			} elseif ($vs_action === 'products') {
				$va_crumbs[] = ['label' => 'Browse Hardware & Merchandise', 'url' => null];
			} elseif ($vs_action === 'objects') {
				$va_crumbs[] = ['label' => 'Browse Artifacts', 'url' => null];
			} else {
				$va_crumbs[] = ['label' => 'Browse', 'url' => null];
			}
		} elseif ($vs_controller === 'Detail') {
			$va_crumbs[] = ['label' => 'ROM Collection', 'url' => $vs_front_url];
			if ($vs_action === 'occurrences') {
				$t_occ = ($vn_item_id > 0) ? new ca_occurrences($vn_item_id) : null;
				$vb_product = $t_occ && $t_occ->getPrimaryKey() && in_array($t_occ->getTypeCode(), MARLA_PRODUCT_KINDS, true);
				$va_crumbs[] = $vb_product
					? ['label' => 'Browse Hardware & Merchandise', 'url' => caNavUrl($this->request, '', 'Browse', 'products')]
					: ['label' => 'Browse Works', 'url' => $vs_works_browse_url];
				$vs_title = ($t_occ && $t_occ->getPrimaryKey()) ? $t_occ->getLabelForDisplay() : 'Work Detail';
				$va_crumbs[] = ['label' => $vs_title, 'url' => null];
			} elseif ($vs_action === 'objects') {
				// Artifacts: Browse Artifacts > [whole item, for parts] > this item.
				// The Work is linked on the page itself, so it is not repeated here.
				$va_crumbs[] = ['label' => 'Browse Artifacts', 'url' => $vs_artifacts_browse_url];
				$t_obj = ($vn_item_id > 0) ? new ca_objects($vn_item_id) : null;
				if ($t_obj && $t_obj->getPrimaryKey()) {
					$vs_obj_label = $t_obj->getLabelForDisplay();
					if ($vn_parent_id = (int)$t_obj->get('ca_objects.parent_id')) {
						$t_parent = new ca_objects($vn_parent_id);
						if (in_array((int)$t_parent->get('access'), caGetUserAccessValues($this->request) ?: [(int)$t_parent->get('access')])) {
							$va_crumbs[] = ['label' => $t_parent->getLabelForDisplay(), 'url' => caDetailUrl($this->request, 'ca_objects', $vn_parent_id)];
						}
						$vs_obj_label = marlaPartTitle($vs_obj_label);
					}
					$va_crumbs[] = ['label' => $vs_obj_label, 'url' => null];
				} else {
					$va_crumbs[] = ['label' => 'Artifact', 'url' => null];
				}
			} else {
				$va_crumbs[] = ['label' => 'Detail', 'url' => null];
			}
		} elseif ($vs_controller === 'Search' || $vs_controller === 'MultiSearch') {
			$va_crumbs[] = ['label' => 'ROM Collection', 'url' => $vs_front_url];
			$va_crumbs[] = ['label' => 'Search Results', 'url' => null];
		} else {
			$va_crumbs[] = ['label' => 'ROM Collection', 'url' => $vs_front_url];
			$va_crumbs[] = ['label' => ucfirst($vs_controller), 'url' => null];
		}
		?>
		<div class="rvt-container [ rvt-m-top-md ]">
			<nav aria-label="Breadcrumbs" role="navigation">
				<ol class="rvt-breadcrumbs">
					<?php foreach ($va_crumbs as $vn_idx => $va_c) { 
						$vb_is_last = ($vn_idx === count($va_crumbs) - 1) || empty($va_c['url']);
						if ($vb_is_last) { ?>
							<li aria-current="page"><?= htmlspecialchars($va_c['label']); ?></li>
						<?php } else { ?>
							<li>
								<a href="<?= htmlspecialchars($va_c['url']); ?>" target="_self"><?= htmlspecialchars($va_c['label']); ?></a>
							</li>
						<?php } 
					} ?>
				</ol>
			</nav>
		</div>

		<div class="rvt-container [ rvt-m-top-md rvt-m-bottom-xxl ]">
			<div id="main"><div id="pageArea" <?= caGetPageCSSClasses(); ?>>
