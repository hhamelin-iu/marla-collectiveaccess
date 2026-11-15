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
$vs_marketing_url = function_exists('marlaGetMarketingUrl') ? marlaGetMarketingUrl($this->request) : 'https://marla-test.lore-club.org';

?><!DOCTYPE html>
<html lang="en">
	<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0, minimum-scale=1.0"/>
	<!-- Indiana University Official Favicons -->
	<link rel="icon" type="image/x-icon" href="/favicon.ico?v=iu"/>
	<link rel="shortcut icon" href="https://assets.iu.edu/favicon.ico"/>
	<link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png?v=iu"/>
	<link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png?v=iu"/>
	<link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png?v=iu"/>
	<?= MetaTagManager::getHTML(); ?>
	<?= AssetLoadManager::getLoadHTML($this->request); ?>

	<!-- Indiana University Rivet 3 Design System -->
	<link rel="preconnect" href="https://fonts.googleapis.com" />
	<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin="" />
	<link rel="stylesheet" href="https://unpkg.com/rivet-core@3.0.0-alpha.9/dist/rivet.css"/>
	<link rel="stylesheet" href="https://unpkg.com/rivet-core@3.0.0-alpha.9/dist/rivet-stickers.css"/>
	<link rel="stylesheet" href="https://unpkg.com/rivet-core@3.0.0-alpha.9/dist/rivet-icons.css"/>

	<title><?= (MetaTagManager::getWindowTitle()) ? MetaTagManager::getWindowTitle() : $this->request->config->get("app_display_name"); ?></title>
	
	<script type="text/javascript">
		jQuery(document).ready(function() {
    		jQuery('#browse-menu').on('click mouseover mouseout mousemove mouseenter',function(e) { e.stopPropagation(); });
    	});
	</script>
	<style id="marla-standardized-thumbnails">
/* ==========================================================================
   MARLA - Standardized 3:4 Aspect Ratio Thumbnails & Placeholders
   ========================================================================== */

/* Fix Bootstrap 3 shrinking 1rem to 10px so Rivet 3 renders with 100% precision */
html {
	font-size: 16px !important;
}

#browseResultsContainer,
.jscroll-inner,
.jscroll-added {
	display: flex !important;
	flex-wrap: wrap !important;
	width: 100% !important;
	flex: 0 0 100% !important;
}

#browseResultsContainer {
	margin-top: 20px !important;
	position: relative !important;
}

.bResultItemCol {
	height: auto !important;
	margin-bottom: 24px !important;
	display: flex !important;
	float: none !important;
}

.jscroll-next-parent,
.jscroll-loading {
	width: 100% !important;
	text-align: center !important;
	margin: 20px 0 !important;
	flex: 0 0 100% !important;
}

#browseResultsContainer div[style*="clear:both"],
.jscroll-inner div[style*="clear:both"],
.jscroll-added div[style*="clear:both"] {
	display: none !important;
}

.bResultItem {
	background-color: #FFFFFF !important;
	-webkit-box-shadow: 0 1px 3px rgba(0, 0, 0, 0.12), 0 1px 2px rgba(0, 0, 0, 0.08) !important;
	box-shadow: 0 1px 3px rgba(0, 0, 0, 0.12), 0 1px 2px rgba(0, 0, 0, 0.08) !important;
	border-radius: 6px !important;
	line-height: 1.2em !important;
	padding: 10px !important;
	width: 100% !important;
	height: 100% !important;
	display: flex !important;
	flex-direction: column !important;
	position: relative !important;
	box-sizing: border-box !important;
	transition: -webkit-box-shadow 0.2s ease, box-shadow 0.2s ease, transform 0.2s ease !important;
}

.bResultItem:hover, .bResultItem:focus, .bResultItem:active {
	height: 100% !important;
	margin: 0 !important;
	position: relative !important;
	z-index: 10 !important;
	-webkit-box-shadow: 0 6px 16px rgba(0, 0, 0, 0.15) !important;
	box-shadow: 0 6px 16px rgba(0, 0, 0, 0.15) !important;
	transform: translateY(-2px) !important;
}

.bResultItemExpandedInfo {
	display: none !important;
	height: 0 !important;
	margin: 0 !important;
	padding: 0 !important;
	border: 0 !important;
	overflow: hidden !important;
}

.bResultItemContent {
	height: auto !important;
	flex: 1 1 auto !important;
	display: flex !important;
	flex-direction: column !important;
	overflow: visible !important;
}

.bResultItem:hover .bResultItemContent {
	height: auto !important;
	max-height: none !important;
}

/* Standardized 3:4 Outer Image Frame */
.bResultItem .bResultItemImg,
.bResultItemImg {
	width: 100% !important;
	aspect-ratio: 3 / 4 !important;
	height: auto !important;
	max-height: none !important;
	min-height: 0 !important;
	display: flex !important;
	align-items: center !important;
	justify-content: center !important;
	background-color: #f7f7f7 !important;
	border: 1px solid #eef0f2 !important;
	border-radius: 4px !important;
	overflow: hidden !important;
	margin-bottom: 8px !important;
	padding: 0 !important;
	position: relative !important;
	flex-shrink: 0 !important;
	box-sizing: border-box !important;
}

.bResultItem:hover .bResultItemImg {
	height: auto !important;
	max-height: none !important;
}

.bResultItem .bResultItemImg > a:not(.thumb-source-badge),
.bResultItemImg > a:not(.thumb-source-badge) {
	display: flex !important;
	align-items: center !important;
	justify-content: center !important;
	width: 100% !important;
	height: 100% !important;
	text-decoration: none !important;
	margin: 0 !important;
	padding: 0 !important;
}

/* Artwork image: scaled inside 3:4 frame, zero distortion, zero crop */
.bResultItem .bResultItemImg img,
.bResultItemImg img {
	width: 100% !important;
	height: 100% !important;
	max-width: 100% !important;
	max-height: 100% !important;
	object-fit: contain !important;
	display: block !important;
	margin: auto !important;
	border: none !important;
	border-radius: 2px !important;
}

.bResultItem img {
	max-width: 100% !important;
	max-height: 100% !important;
	object-fit: contain !important;
}

/* Placeholder container: identical 3:4 frame */
.bResultItemImgPlaceholder {
	background-color: transparent !important;
	border: none !important;
	border-radius: 0 !important;
	color: #98a2b3 !important;
	margin: 0 !important;
	padding: 0 !important;
	text-align: center !important;
	width: 100% !important;
	height: 100% !important;
	display: flex !important;
	flex-direction: column !important;
	align-items: center !important;
	justify-content: center !important;
	box-sizing: border-box !important;
}

.bResultItemImgPlaceholder i,
.bResultItemImgPlaceholder .fa {
	font-size: 2.2rem !important;
	color: #b0b7be !important;
	margin: 0 0 6px 0 !important;
	display: block !important;
}

.bResultItemImgPlaceholder::after {
	content: 'No Artwork' !important;
	display: block !important;
	font-size: 10px !important;
	font-weight: 600 !important;
	letter-spacing: 0.05em !important;
	text-transform: uppercase !important;
	color: #adb5bd !important;
}

/* Thumbnail Source Attribution Badge Overlay */
.thumb-source-badge,
a.thumb-source-badge,
span.thumb-source-badge,
.bResultItemImg a.thumb-source-badge,
.bResultItemImg span.thumb-source-badge {
	position: absolute !important;
	bottom: 6px !important;
	right: 6px !important;
	z-index: 5 !important;
	display: inline-flex !important;
	align-items: center !important;
	justify-content: center !important;
	width: auto !important;
	max-width: max-content !important;
	height: auto !important;
	min-width: 0 !important;
	min-height: 0 !important;
	font-size: 8.5px !important;
	font-weight: 700 !important;
	letter-spacing: 0.05em !important;
	line-height: 1 !important;
	text-transform: uppercase !important;
	color: #ffffff !important;
	background-color: rgba(15, 23, 42, 0.78) !important;
	-webkit-backdrop-filter: blur(4px) !important;
	backdrop-filter: blur(4px) !important;
	padding: 2px 6px !important;
	margin: 0 !important;
	border-radius: 3px !important;
	box-shadow: 0 1px 4px rgba(0, 0, 0, 0.35) !important;
	border: 1px solid rgba(255, 255, 255, 0.22) !important;
	text-decoration: none !important;
	cursor: pointer !important;
	pointer-events: auto !important;
	user-select: none !important;
	transition: background-color 0.15s ease, border-color 0.15s ease, transform 0.15s ease !important;
}

.thumb-source-badge:hover,
.thumb-source-badge:focus {
	background-color: rgba(15, 23, 42, 0.94) !important;
	border-color: rgba(255, 255, 255, 0.45) !important;
	color: #ffffff !important;
	text-decoration: none !important;
	transform: translateY(-1px) !important;
}

.thumb-source-badge::after {
	content: attr(data-title) !important;
	position: absolute !important;
	bottom: calc(100% + 5px) !important;
	right: 0 !important;
	background-color: rgba(15, 23, 42, 0.95) !important;
	color: #ffffff !important;
	padding: 4px 8px !important;
	border-radius: 4px !important;
	font-size: 10px !important;
	font-weight: 600 !important;
	letter-spacing: 0.01em !important;
	text-transform: none !important;
	white-space: nowrap !important;
	opacity: 0 !important;
	pointer-events: none !important;
	transition: opacity 0.2s ease, transform 0.2s ease !important;
	transform: translateY(2px) !important;
	box-shadow: 0 4px 10px rgba(0, 0, 0, 0.28) !important;
	z-index: 100 !important;
}

.thumb-source-badge:hover::after,
.thumb-source-badge:focus::after {
	opacity: 1 !important;
	transform: translateY(0) !important;
}

.thumb-source-badge.source-steamgriddb {
	background-color: rgba(14, 30, 48, 0.82) !important;
	border-color: rgba(102, 192, 244, 0.35) !important;
}

.thumb-source-badge.source-igdb {
	background-color: rgba(24, 18, 43, 0.82) !important;
	border-color: rgba(145, 71, 255, 0.35) !important;
}

.thumb-source-badge.source-mobygames {
	background-color: rgba(36, 28, 12, 0.82) !important;
	border-color: rgba(234, 179, 8, 0.35) !important;
}

.thumb-source-badge.source-marla {
	background-color: rgba(43, 13, 16, 0.82) !important;
	border-color: rgba(239, 68, 68, 0.35) !important;
}

/* Card typography & link alignment */
.bResultItem .bResultItemText {
	margin-top: 0 !important;
	padding-top: 8px !important;
	flex-grow: 1 !important;
	display: flex !important;
	flex-direction: column !important;
	width: 100% !important;
	box-sizing: border-box !important;
}

.bResultItemTitle,
.bResultItem .bResultItemTitle {
	font-size: 13px !important;
	font-weight: 700 !important;
	line-height: 1.3em !important;
	margin-bottom: 3px !important;
	word-break: break-word !important;
}

.bResultItemTitle a,
.bResultItem .bResultItemTitle a,
.bResultItem .bResultItemText a {
	color: #1a1a1a !important;
	font-weight: 700 !important;
	line-height: 1.3em !important;
	text-decoration: none !important;
	transition: color 0.15s ease !important;
}

.bResultItemTitle a:hover,
.bResultItem .bResultItemTitle a:hover,
.bResultItem .bResultItemText a:hover {
	color: #0066cc !important;
	text-decoration: underline !important;
}

/* Metadata Subtitle: Year & Developer / Publisher */
.bResultItemMeta {
	display: flex !important;
	align-items: center !important;
	gap: 6px !important;
	font-size: 11px !important;
	color: #6c757d !important;
	margin-bottom: 6px !important;
	line-height: 1.2em !important;
}

.bResultItemYear {
	font-weight: 700 !important;
	color: #495057 !important;
	letter-spacing: 0.02em !important;
	flex-shrink: 0 !important;
}

.bResultItemSep {
	color: #adb5bd !important;
	font-size: 8px !important;
	line-height: 1 !important;
	flex-shrink: 0 !important;
}

.bResultItemDev {
	color: #6c757d !important;
	font-weight: 500 !important;
	white-space: nowrap !important;
	overflow: hidden !important;
	text-overflow: ellipsis !important;
	max-width: 160px !important;
}

/* Platform Icons Row - Styled like Portfolio Software Used */
.bResultItemPlatforms {
	display: flex !important;
	align-items: center !important;
	flex-wrap: wrap !important;
	gap: 8px !important;
	margin-top: auto !important;
	padding-top: 8px !important;
	border-top: 1px solid #edf0f2 !important;
}

.platform-icon-wrapper {
	position: relative !important;
	display: inline-flex !important;
	align-items: center !important;
	justify-content: center !important;
	cursor: pointer !important;
	line-height: 1 !important;
	padding: 2px !important;
}

.platform-icon-wrapper .platform-icon {
	display: inline-block !important;
	height: 15px !important;
	width: auto !important;
	max-height: 15px !important;
	max-width: 20px !important;
	opacity: 0.65 !important;
	transition: opacity 0.2s ease, transform 0.2s ease !important;
	vertical-align: middle !important;
	object-fit: contain !important;
}

.platform-icon-wrapper:hover .platform-icon,
.platform-icon-wrapper:focus .platform-icon {
	opacity: 1 !important;
	transform: scale(1.2) !important;
}

/* Tooltip matching Portfolio Site */
.platform-icon-wrapper::after {
	content: attr(data-title) !important;
	position: absolute !important;
	bottom: 135% !important;
	left: 50% !important;
	transform: translateX(-50%) !important;
	background-color: rgba(33, 37, 41, 0.92) !important;
	color: #ffffff !important;
	padding: 3px 7px !important;
	border-radius: 4px !important;
	font-size: 10px !important;
	font-weight: 600 !important;
	letter-spacing: 0.02em !important;
	white-space: nowrap !important;
	opacity: 0 !important;
	pointer-events: none !important;
	transition: opacity 0.2s ease, transform 0.2s ease !important;
	z-index: 100 !important;
	box-shadow: 0 2px 6px rgba(0, 0, 0, 0.25) !important;
}

.platform-icon-wrapper:hover::after,
.platform-icon-wrapper:focus::after {
	opacity: 1 !important;
	transform: translateX(-50%) translateY(-2px) !important;
}

/* Multi-select checkbox positioning */
.bResultItem .bSetsSelectMultiple,
.bResultListItem .bSetsSelectMultiple {
	position: absolute !important;
	right: 12px !important;
	top: 12px !important;
	z-index: 10 !important;
}

/* List view standardization */
.bResultListItem .bResultListItemImg {
	width: 54px !important;
	height: 72px !important;
	aspect-ratio: 3 / 4 !important;
	overflow: hidden !important;
	margin: 0 12px 0 0 !important;
	float: left !important;
	display: flex !important;
	align-items: center !important;
	justify-content: center !important;
	background-color: #f7f7f7 !important;
	border: 1px solid #e9ecef !important;
	border-radius: 3px !important;
	flex-shrink: 0 !important;
	padding: 0 !important;
	box-sizing: border-box !important;
}

.bResultListItem .bResultListItemImg a {
	display: flex !important;
	align-items: center !important;
	justify-content: center !important;
	width: 100% !important;
	height: 100% !important;
}

.bResultListItem .bResultListItemImg img,
.bResultListItem img {
	max-width: 100% !important;
	max-height: 100% !important;
	width: auto !important;
	height: auto !important;
	object-fit: contain !important;
	display: block !important;
}

.bResultListItemImg .bResultItemImgPlaceholder {
	width: 54px !important;
	height: 72px !important;
	aspect-ratio: 3 / 4 !important;
	padding: 0 !important;
	margin: 0 !important;
	display: flex !important;
	align-items: center !important;
	justify-content: center !important;
	background-color: #f7f7f7 !important;
	border: none !important;
}

.bResultListItemImg .bResultItemImgPlaceholder i,
.bResultListItemImg .bResultItemImgPlaceholder .fa {
	font-size: 1.2rem !important;
	color: #adb5bd !important;
	margin: 0 !important;
}

.bResultListItemImg .bResultItemImgPlaceholder::after {
	display: none !important;
}

/* Multisearch and detail thumbnails */
.multisearch .multisearchResult img {
	width: 100% !important;
	aspect-ratio: 3 / 4 !important;
	height: auto !important;
	object-fit: contain !important;
	background-color: #f7f7f7 !important;
	border-radius: 3px !important;
	margin-bottom: 5px !important;
}

.multisearchImgPlaceholder {
	background-color: #F7F7F7 !important;
	border: 1px dashed #D0D5DD !important;
	border-radius: 4px !important;
	color: #ADB5BD !important;
	padding: 0 !important;
	width: 100% !important;
	aspect-ratio: 3 / 4 !important;
	display: flex !important;
	flex-direction: column !important;
	align-items: center !important;
	justify-content: center !important;
	margin-bottom: 10px !important;
	box-sizing: border-box !important;
}

.multisearchImgPlaceholder i,
.multisearchImgPlaceholder .fa {
	font-size: 2rem !important;
	color: #B0B7BE !important;
	margin-bottom: 4px !important;
}

.multisearchImgPlaceholder::after {
	content: 'No Artwork' !important;
	display: block !important;
	font-size: 9px !important;
	font-weight: 600 !important;
	letter-spacing: 0.05em !important;
	text-transform: uppercase !important;
	color: #ADB5BD !important;
}

#detailRepresentationThumbnails a img {
	border: 1px solid #dddddd !important;
	aspect-ratio: 3 / 4 !important;
	object-fit: contain !important;
	background-color: #f7f7f7 !important;
	border-radius: 3px !important;
	height: auto !important;
	margin: 0 !important;
	padding: 4px !important;
	width: 100% !important;
}

/* ==========================================================================
   MARLA - Indiana University Rivet 3 Theme Integration
   ========================================================================== */

:root {
	--rvt-color-brand-main: #990000;
	--rvt-color-brand-dark: #7a0000;
	--rvt-color-brand-extra-dark: #510606;
	--rvt-color-theme-accent: #990000;
	--rvt-color-theme-text-strong: #1f2528;
	--rvt-color-theme-text: #343c42;
}

body {
	font-family: var(--rvt-font-family-sans, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif) !important;
	color: #14181a !important;
	background-color: #fafafa !important;
}

/* ==========================================================================
   Header & Navigation Responsive Rules (Rivet 3 Standards)
   ========================================================================== */

.rvt-header {
	width: 100% !important;
	max-width: 100vw !important;
	box-sizing: border-box !important;
	position: relative !important;
}

.rvt-header__inner {
	display: flex !important;
	align-items: center !important;
	justify-content: space-between !important;
	gap: 0.75rem !important;
	width: 100% !important;
	max-width: var(--rvt-container-max-width, 78.75rem) !important;
	margin-inline: auto !important;
	padding-inline: clamp(var(--rvt-spacing-sm, 1rem), 3vw, var(--rvt-spacing-xxl, 3rem)) !important;
	box-sizing: border-box !important;
}

/* Header Lockup */
.rvt-lockup,
.rvt-lockup:visited,
.rvt-lockup:hover,
.rvt-lockup:focus {
	display: inline-flex !important;
	align-items: center !important;
	gap: 0.75rem !important;
	min-width: 0 !important;
	flex: 1 1 auto !important;
	max-width: 100% !important;
	text-decoration: none !important;
	color: inherit !important;
	font-weight: normal !important;
}

.rvt-lockup__tab {
	flex-shrink: 0 !important;
}

.rvt-lockup__body {
	min-width: 0 !important;
	flex: 1 1 auto !important;
	overflow: hidden !important;
}

.rvt-lockup__title {
	color: var(--rvt-color-theme-text-strong, #1f2528) !important;
	font-size: 1.25rem !important;
	font-weight: 800 !important;
	line-height: 1.2 !important;
	text-transform: uppercase !important;
	word-break: normal !important;
	overflow-wrap: break-word !important;
}

.rvt-lockup__subtitle {
	color: var(--rvt-color-theme-text, #343c42) !important;
	font-size: 0.9rem !important;
	font-weight: 350 !important;
	font-stretch: 50% !important;
	line-height: 1.2 !important;
	margin-top: 2px !important;
	letter-spacing: normal !important;
	text-transform: uppercase !important;
	white-space: nowrap !important;
	text-overflow: ellipsis !important;
	overflow: hidden !important;
}

/* Header Buttons (Mobile Menu & Search Trigger) */
.rvt-header__buttons {
	display: flex !important;
	align-items: center !important;
	gap: 0.5rem !important;
	margin-left: auto !important;
	flex-shrink: 0 !important;
}

.rvt-header__button {
	align-items: center !important;
	display: flex !important;
	justify-content: center !important;
	flex-shrink: 0 !important;
	width: 2.5rem !important;
	height: 2.5rem !important;
	border-radius: 50% !important;
	border: none !important;
	cursor: pointer !important;
}

/* Header Links */
.rvt-header-menu__link,
.rvt-header-menu__link:visited,
.rvt-header-menu__link:hover,
.rvt-header-menu__link:focus,
.rvt-header-menu__link:active {
	color: var(--rvt-color-theme-text-strong, #1f2528) !important;
	font-weight: 650 !important;
	font-size: 0.875rem !important;
	line-height: 1.25rem !important;
	padding: 8px 0 !important;
	text-decoration: none !important;
}

.rvt-header-menu {
	display: flex !important;
	flex-grow: 1 !important;
	align-items: center !important;
	justify-content: flex-end !important;
	gap: var(--rvt-spacing-sm, 1.5rem) !important;
	margin: 0 !important;
}

.rvt-header-menu__list {
	display: flex !important;
	flex-grow: 1 !important;
	align-items: center !important;
	justify-content: flex-end !important;
	gap: var(--rvt-spacing-sm, 1.5rem) !important;
	list-style: none !important;
	margin: 0 !important;
	padding: 0 !important;
}

.rvt-header-menu__item {
	position: relative !important;
	margin: 0 !important;
}

.rvt-header-menu__item::after {
	content: "" !important;
	position: absolute !important;
	left: 0 !important;
	width: 100% !important;
	height: 2px !important;
	background-color: #990000 !important;
	bottom: -4px !important;
	opacity: 0 !important;
	transition: opacity 0.2s ease, bottom 0.2s ease !important;
	pointer-events: none !important;
}

.rvt-header-menu__item:hover::after,
.rvt-header-menu__item:focus-within::after {
	opacity: 1 !important;
	bottom: -1px !important;
}

/* Responsive Breakpoints: Desktop vs Mobile */
@media screen and (max-width: 46.24rem) {
	/* Hide desktop inline nav controls on mobile */
	.rvt-header__controls {
		display: none !important;
	}

	/* Show mobile hamburger trigger */
	.rvt-header__button--mobile-menu {
		display: flex !important;
	}

	/* Scale title and subtitle so lockup fits gracefully */
	.rvt-lockup__title {
		font-size: 0.95rem !important;
		line-height: 1.15 !important;
	}

	.rvt-lockup__subtitle {
		font-size: 0.725rem !important;
		line-height: 1.15 !important;
	}

	.rvt-lockup {
		gap: 0.5rem !important;
	}

	.rvt-header__buttons {
		gap: 0.35rem !important;
	}
}

@media screen and (min-width: 46.25rem) {
	/* Show desktop inline nav */
	.rvt-header__controls {
		display: flex !important;
		flex-grow: 1 !important;
		align-items: center !important;
		justify-content: flex-end !important;
	}

	/* Hide mobile hamburger trigger */
	.rvt-header__button--mobile-menu {
		display: none !important;
	}
}

@media screen and (max-width: 23rem) {
	/* Very small screens (<368px) */
	.rvt-lockup__title {
		font-size: 0.8rem !important;
		line-height: 1.1 !important;
	}

	.rvt-lockup__subtitle {
		font-size: 0.65rem !important;
	}
}

/* Search Bar Dialog */
.rvt-header__search-bar {
	position: absolute !important;
	left: 0 !important;
	right: 0 !important;
	top: 100% !important;
	width: 100% !important;
	max-width: 100vw !important;
	box-sizing: border-box !important;
	z-index: 999 !important;
}

.rvt-header__search-bar-inner {
	width: 100% !important;
	box-sizing: border-box !important;
}

/* Page Horizontal Overflow Guard */
html {
	max-width: 100vw !important;
	overflow-x: hidden !important;
	box-sizing: border-box !important;
}
/* body must use clip, not hidden: hidden turns body into its own scroll container
   (Firefox), so window never scrolls and jscroll infinite scroll never fires. */
body,
.rvt-page {
	max-width: 100vw !important;
	overflow-x: clip !important;
	box-sizing: border-box !important;
}

/* Breadcrumbs: Native Rivet 3 styling (parent links grey, home icon grey, hover red with underline, active page red with underline) */
.rvt-breadcrumbs {
	font-family: var(--rvt-font-family-mono, "Azeret Mono", Consolas, Monaco, monospace) !important;
	font-size: 0.75rem !important;
	line-height: 1rem !important;
}

.rvt-breadcrumbs li {
	margin-top: 0 !important;
}

.rvt-breadcrumbs li a,
.rvt-breadcrumbs li a:visited {
	color: var(--rvt-color-theme-text, #343c42) !important;
	font-weight: 350 !important;
	text-decoration: none !important;
	display: inline-flex !important;
	align-items: center !important;
	gap: 0.25rem !important;
}

.rvt-breadcrumbs li:first-child a::before {
	background-color: currentColor !important;
}

.rvt-breadcrumbs li a:hover,
.rvt-breadcrumbs li a:focus {
	color: var(--rvt-color-theme-accent, #990000) !important;
	text-decoration: underline !important;
}

.rvt-breadcrumbs li[aria-current="page"] {
	color: var(--rvt-color-theme-accent, #990000) !important;
	font-weight: 650 !important;
	text-decoration: underline !important;
	text-underline-offset: 0.25rem !important;
}

.rvt-breadcrumbs li:not(:first-child)::before {
	background-color: var(--rvt-color-theme-accent, #990000) !important;
}

/* Main Content Wrapper */
main#main-content {
	flex-grow: 1 !important;
	width: 100% !important;
	display: block !important;
}

/* Headings in catalog content matching Rivet typography */
#pageArea h1,
#pageArea H1,
#main h1,
#main H1 {
	font-family: var(--rvt-font-family-sans, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif) !important;
	font-weight: 700 !important;
	color: #14181a !important;
	font-size: 1.75rem !important;
	line-height: 1.2 !important;
	margin-top: 0 !important;
	margin-bottom: 1.25rem !important;
	text-transform: uppercase !important;
	letter-spacing: 0.02em !important;
}

/* Catalog content links */
#main a,
.bResultItem a {
	color: #990000;
	text-decoration: none;
}

#main a:hover,
#main a:focus,
.bResultItem a:hover,
.bResultItem a:focus {
	color: #7a0000;
	text-decoration: underline;
}

/* Align Rivet containers with 100% precision */
.rvt-container {
	box-sizing: border-box !important;
	margin-inline: auto !important;
	max-width: var(--rvt-container-max-width, 78.75rem) !important;
	padding-inline: clamp(var(--rvt-spacing-sm, 1rem), 4vw, var(--rvt-spacing-xxl, 3rem)) !important;
	width: 100% !important;
}

.container {
	box-sizing: content-box !important;
	margin-left: auto !important;
	margin-right: auto !important;
	max-width: var(--rvt-container-max-width, 78.75rem) !important;
	padding-left: clamp(var(--rvt-spacing-sm, 1rem), 4vw, var(--rvt-spacing-xxl, 3rem)) !important;
	padding-right: clamp(var(--rvt-spacing-sm, 1rem), 4vw, var(--rvt-spacing-xxl, 3rem)) !important;
	width: auto !important;
}

.container > .row {
	margin-left: 0 !important;
	margin-right: 0 !important;
}

.container > .row > .col-xs-12 {
	padding-left: 0 !important;
	padding-right: 0 !important;
}

/* Buttons and Facets */
.btn-primary,
button.btn-search,
.btn-search {
	background-color: #990000 !important;
	border-color: #990000 !important;
	color: #ffffff !important;
}

.btn-primary:hover,
button.btn-search:hover,
.btn-search:hover {
	background-color: #7a0000 !important;
	border-color: #7a0000 !important;
}

/* Facet sidebar */
#bRefine {
	border-radius: 6px !important;
	border: 1px solid #e5e7eb !important;
	background-color: #ffffff !important;
	box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05) !important;
}

#bRefine h2, #bRefine h3 {
	color: #111827 !important;
	font-weight: 700 !important;
}

/* Pagination */
.pagination > .active > a,
.pagination > .active > span,
.pagination > .active > a:hover,
.pagination > .active > span:hover {
	background-color: #990000 !important;
	border-color: #990000 !important;
	color: #ffffff !important;
}

.pagination > li > a,
.pagination > li > span {
	color: #990000 !important;
}

/* ==========================================================================
   Indiana University Rivet Footer Overrides (Guaranteed Theme Parity)
   ========================================================================== */
footer.rvt-footer,
.rvt-footer {
	background-color: #990000 !important;
	border-top: 1px solid #6d0808 !important;
	color: #ffffff !important;
	font-family: var(--rvt-font-family-sans, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif) !important;
	font-size: 1rem !important;
	line-height: 1.5 !important;
	margin: 0 !important;
	padding: 0 0 2px 0 !important;
	display: block !important;
}

.rvt-footer .rvt-container {
	box-sizing: content-box !important;
	margin-inline: auto !important;
	max-width: var(--rvt-container-max-width, 78.75rem) !important;
	padding-inline: clamp(var(--rvt-spacing-sm, 1rem), 4vw, var(--rvt-spacing-xxl, 3rem)) !important;
	width: auto !important;
}

/* Resources section */
.rvt-footer-resources {
	display: flex !important;
	flex-direction: row !important;
	flex-wrap: wrap !important;
	gap: 1.5rem !important;
	padding: 3rem 0 !important;
	margin: 0 !important;
	border: 0 !important;
}

/* Contact column */
.rvt-footer-resources__contact {
	flex-grow: 1 !important;
	margin-top: 0.125rem !important;
	margin-bottom: 0 !important;
	padding: 0 !important;
}

.rvt-footer-resources__contact h3 {
	color: #ffffff !important;
	font-family: var(--rvt-font-family-sans, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif) !important;
	font-size: 1.25rem !important; /* 20px */
	font-weight: 800 !important; /* 800 black */
	line-height: 1.5rem !important; /* 24px */
	margin: 0 !important;
	padding: 0 !important;
	text-transform: uppercase !important;
	letter-spacing: normal !important;
}

.rvt-footer-resources__contact p {
	color: #ffffff !important;
	font-family: var(--rvt-font-family-sans, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif) !important;
	font-size: 1rem !important; /* 16px */
	font-weight: 350 !important;
	line-height: 1.35 !important;
	margin: 0.25rem 0 0 0 !important; /* 4px top */
	padding: 0 !important;
}

.rvt-footer-resources__contact p:first-of-type {
	margin-top: 0.5rem !important; /* 8px top */
}

/* Ensure screen-reader headings inside footer do not inherit Bootstrap margins */
.rvt-footer .rvt-sr-only,
footer .rvt-sr-only {
	border: 0 !important;
	clip: rect(0 0 0 0) !important;
	height: 1px !important;
	margin: -1px !important;
	overflow: hidden !important;
	padding: 0 !important;
	position: absolute !important;
	width: 1px !important;
	white-space: nowrap !important;
	line-height: 1 !important;
}

/* Links column */
.rvt-footer-resources__links {
	display: grid !important;
	flex-basis: 30rem !important;
	flex-grow: 2 !important;
	gap: 1.5rem !important;
	grid-template-columns: repeat(auto-fit, minmax(15ch, 1fr)) !important;
	margin: 0 !important;
	padding: 0 !important;
}

.rvt-footer-resources__links h3 {
	color: #ffffff !important;
	font-family: var(--rvt-font-family-sans, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif) !important;
	font-size: 1.125rem !important; /* 18px */
	font-weight: 650 !important; /* 650 bold */
	line-height: 1.5rem !important; /* 24px */
	margin: 0 !important;
	padding: 0 !important;
	text-transform: none !important;
	letter-spacing: normal !important;
}

.rvt-footer-resources__links ul {
	display: flex !important;
	flex-direction: column !important;
	gap: 0.5rem !important; /* 8px */
	list-style: none !important;
	margin: 1rem 0 0 0 !important; /* 16px top */
	padding: 0 !important;
}

.rvt-footer-resources__links li {
	margin: 0 !important;
	padding: 0 !important;
	font-size: 1rem !important;
	line-height: 1.5rem !important;
}

/* Links styling inside footer */
.rvt-footer a:not(.rvt-social-link) {
	color: #ffffff !important;
	font-size: inherit !important;
	font-weight: 350 !important;
	text-decoration: none !important;
}

.rvt-footer a:not(.rvt-social-link):hover,
.rvt-footer a:not(.rvt-social-link):focus {
	color: #f9f3eb !important;
	text-decoration: underline !important;
}

/* Social media section */
.rvt-footer-social {
	display: flex !important;
	flex-direction: row !important;
	justify-content: flex-start !important;
	margin: 0 !important;
	padding: 0 0 1rem 0 !important; /* 16px bottom */
	border: 0 !important;
}

.rvt-footer-social ul {
	display: flex !important;
	flex-direction: row !important;
	flex-wrap: wrap !important;
	gap: 0.5rem !important; /* 8px */
	list-style: none !important;
	margin: 0 !important;
	padding: 0 !important;
}

.rvt-footer-social li {
	margin: 0 !important;
	padding: 0 !important;
}

.rvt-social-link {
	align-items: center !important;
	border: 1px solid #6d0808 !important;
	border-radius: 99999px !important;
	color: #f9f3eb !important;
	display: flex !important;
	flex-direction: row !important;
	height: 1.5rem !important; /* 24px */
	width: 1.5rem !important; /* 24px */
	justify-content: center !important;
	text-decoration: none !important;
	background-color: transparent !important;
	position: relative !important;
	box-sizing: border-box !important;
	margin: 0 !important;
	padding: 0 !important;
}

.rvt-social-link:hover,
.rvt-social-link:focus {
	background-color: #510606 !important;
	border-color: #510606 !important;
	color: #ffffff !important;
	text-decoration: none !important;
}

.rvt-social-link::before {
	background-color: currentColor !important;
}

/* Legal section */
.rvt-footer-legal {
	border-top: 1px solid #6d0808 !important;
	color: #ffffff !important;
	display: flex !important;
	flex-direction: row !important;
	flex-wrap: nowrap !important;
	font-size: 0.875rem !important; /* 14px */
	gap: 1rem !important; /* 16px */
	justify-content: flex-start !important;
	margin: 0 !important;
	padding: 1rem 0 !important; /* 16px 0 */
}

.rvt-footer-legal::before {
	background-color: #ffffff !important;
}

.rvt-footer-legal ul {
	display: flex !important;
	flex-direction: row !important;
	flex-grow: 1 !important;
	flex-wrap: wrap !important;
	gap: 0.5rem 1rem !important; /* 8px 16px */
	justify-content: flex-start !important;
	list-style: none !important;
	margin: 0 !important;
	padding: 2px 0 !important;
	text-align: left !important;
}

.rvt-footer-legal li {
	color: #ffffff !important;
	font-size: 0.875rem !important; /* 14px */
	font-weight: 350 !important;
	line-height: 1.25rem !important; /* 20px */
	margin: 0 !important;
	padding: 0 !important;
	flex-basis: auto !important;
}

.rvt-footer-legal a {
	color: #ffffff !important;
	font-size: 0.875rem !important;
	font-weight: 350 !important;
	text-decoration: none !important;
}

.rvt-footer-legal a:hover,
.rvt-footer-legal a:focus {
	color: #f9f3eb !important;
	text-decoration: underline !important;
}

/* Detail page navigation overlap fix */
#pageArea {
	padding-bottom: 2rem !important;
}

.navLeftRight {
	min-height: 120px !important;
}
	</style>
</head>
<body class="rvt-page">
	<a class="rvt-skip-link" href="#main-content">Skip to main content</a>

	<!-- Indiana University Rivet Header exactly matching marlalab site -->
	<header class="rvt-header" data-site-header="">
		<div class="rvt-header__inner">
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

			<!-- Global Site Navigation -->
			<div class="rvt-header__controls">
				<nav class="rvt-header-menu" data-rvt-priority-nav="" aria-label="Main Site Navigation">
					<ul class="rvt-header-menu__list" data-rvt-priority-nav-links="">
						<li class="rvt-header-menu__item">
							<a class="rvt-header-menu__link" href="<?= $vs_marketing_url; ?>/about/" target="_self">About</a>
						</li>
						<li class="rvt-header-menu__item">
							<a class="rvt-header-menu__link" href="<?= $vs_marketing_url; ?>/collections/" target="_self">Explore Collections</a>
						</li>
						<li class="rvt-header-menu__item">
							<a class="rvt-header-menu__link" href="<?= $vs_marketing_url; ?>/blog/" target="_self">Blog</a>
						</li>
						<li class="rvt-header-menu__item">
							<a class="rvt-header-menu__link" href="<?= $vs_marketing_url; ?>/contact/" target="_self">Contact</a>
						</li>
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
					<li class="rvt-sidenav__item">
						<a class="rvt-sidenav__link" href="<?= $vs_marketing_url; ?>/about/" target="_self">About</a>
					</li>
					<li class="rvt-sidenav__item">
						<a class="rvt-sidenav__link" href="<?= $vs_marketing_url; ?>/collections/" target="_self">Explore Collections</a>
					</li>
					<li class="rvt-sidenav__item">
						<a class="rvt-sidenav__link" href="<?= $vs_marketing_url; ?>/blog/" target="_self">Blog</a>
					</li>
					<li class="rvt-sidenav__item">
						<a class="rvt-sidenav__link" href="<?= $vs_marketing_url; ?>/contact/" target="_self">Contact</a>
					</li>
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

		$va_crumbs = [
			['label' => 'Home', 'url' => $vs_marketing_url . '/'],
			['label' => 'Explore Collections', 'url' => $vs_marketing_url . '/collections/'],
		];

		$vs_front_url = caNavUrl($this->request, '', 'Front', 'Index');
		$vs_works_browse_url = caNavUrl($this->request, '', 'Browse', 'occurrences');
		$vs_artifacts_browse_url = caNavUrl($this->request, '', 'Browse', 'objects');

		if ($vs_controller === 'Front' || ($vs_controller === 'Index' && $vs_action === 'Index')) {
			$va_crumbs[] = ['label' => 'ROM Collection', 'url' => null];
		} elseif ($vs_controller === 'Browse') {
			$va_crumbs[] = ['label' => 'ROM Collection', 'url' => $vs_front_url];
			if ($vs_action === 'occurrences') {
				$va_crumbs[] = ['label' => 'Browse Works', 'url' => null];
			} elseif ($vs_action === 'objects') {
				$va_crumbs[] = ['label' => 'Browse Artifacts', 'url' => null];
			} else {
				$va_crumbs[] = ['label' => 'Browse', 'url' => null];
			}
		} elseif ($vs_controller === 'Detail') {
			$va_crumbs[] = ['label' => 'ROM Collection', 'url' => $vs_front_url];
			if ($vs_action === 'occurrences') {
				$va_crumbs[] = ['label' => 'Browse Works', 'url' => $vs_works_browse_url];
				$t_occ = ($vn_item_id > 0) ? new ca_occurrences($vn_item_id) : null;
				$vs_title = ($t_occ && $t_occ->getPrimaryKey()) ? $t_occ->getLabelForDisplay() : 'Work Detail';
				$va_crumbs[] = ['label' => $vs_title, 'url' => null];
			} elseif ($vs_action === 'objects') {
				$t_obj = ($vn_item_id > 0) ? new ca_objects($vn_item_id) : null;
				if ($t_obj && $t_obj->getPrimaryKey()) {
					$vn_parent_id = (int)$t_obj->get('ca_objects.parent_id');
					if ($vn_parent_id > 0) {
						$t_parent = new ca_objects($vn_parent_id);
						$va_parent_occs = $t_parent->get('ca_occurrences.occurrence_id', ['returnAsArray' => true]);
						if (!empty($va_parent_occs)) {
							$vn_occ_id = reset($va_parent_occs);
							$t_occ = new ca_occurrences($vn_occ_id);
							$va_crumbs[] = ['label' => 'Browse Works', 'url' => $vs_works_browse_url];
							$va_crumbs[] = ['label' => $t_occ->getLabelForDisplay(), 'url' => caDetailUrl($this->request, 'ca_occurrences', $vn_occ_id)];
						} else {
							$va_crumbs[] = ['label' => 'Browse Artifacts', 'url' => $vs_artifacts_browse_url];
						}
						$va_crumbs[] = ['label' => $t_parent->getLabelForDisplay(), 'url' => caDetailUrl($this->request, 'ca_objects', $vn_parent_id)];
						$va_crumbs[] = ['label' => $t_obj->getLabelForDisplay(), 'url' => null];
					} else {
						// Top-level artifact
						$va_occs = $t_obj->get('ca_occurrences.occurrence_id', ['returnAsArray' => true]);
						if (!empty($va_occs)) {
							$vn_occ_id = reset($va_occs);
							$t_occ = new ca_occurrences($vn_occ_id);
							$va_crumbs[] = ['label' => 'Browse Works', 'url' => $vs_works_browse_url];
							$va_crumbs[] = ['label' => $t_occ->getLabelForDisplay(), 'url' => caDetailUrl($this->request, 'ca_occurrences', $vn_occ_id)];
							$va_crumbs[] = ['label' => $t_obj->getLabelForDisplay(), 'url' => null];
						} else {
							$va_crumbs[] = ['label' => 'Browse Artifacts', 'url' => $vs_artifacts_browse_url];
							$va_crumbs[] = ['label' => $t_obj->getLabelForDisplay(), 'url' => null];
						}
					}
				} else {
					$va_crumbs[] = ['label' => 'Browse Artifacts', 'url' => $vs_artifacts_browse_url];
					$va_crumbs[] = ['label' => 'Artifact Detail', 'url' => null];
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
			<div role="main" id="main"><div id="pageArea" <?= caGetPageCSSClasses(); ?>>
