<?php
/* ----------------------------------------------------------------------
 * views/Browse/browse_results_html.php : 
 * ----------------------------------------------------------------------
 * CollectiveAccess
 * Open-source collections management software
 * ----------------------------------------------------------------------
 *
 * Software by Whirl-i-Gig (http://www.whirl-i-gig.com)
 * Copyright 2014 Whirl-i-Gig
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

	$qr_res 			= $this->getVar('result');				// browse results (subclass of SearchResult)
	$va_facets 			= $this->getVar('facets');				// array of available browse facets
	$va_criteria 		= $this->getVar('criteria');			// array of browse criteria
	$vs_browse_key 		= $this->getVar('key');					// cache key for current browse
	$va_access_values 	= $this->getVar('access_values');		// list of access values for this user
	$vn_hits_per_block 	= (int)$this->getVar('hits_per_block');	// number of hits to display per block
	$vn_start		 	= (int)$this->getVar('start');			// offset to seek to before outputting results
	$vn_is_advanced		= (int)$this->getVar('is_advanced');
	$vb_showLetterBar	= (int)$this->getVar('showLetterBar');	
	$va_letter_bar		= $this->getVar('letterBar');	
	$vs_letter			= $this->getVar('letter');
	$vn_row_id 			= $this->request->getParameter('row_id', pInteger);
	
	$va_views			= $this->getVar('views');
	$vs_current_view	= $this->getVar('view');
	$va_view_icons		= $this->getVar('viewIcons');
	
	$vs_current_sort	= $this->getVar('sort');
	$vs_sort_dir		= $this->getVar('sort_direction');
	
	$vs_table 			= $this->getVar('table');
	$t_instance			= $this->getVar('t_instance');
	
	$vb_is_search		= ($this->request->getController() == 'Search');

	$vn_result_size 	= $qr_res->numHits();
	
	
	$va_options			= $this->getVar('options');
	$vs_extended_info_template = caGetOption('extendedInformationTemplate', $va_options, null);
	$vb_ajax			= (bool)$this->request->isAjax();
	$va_browse_info = $this->getVar("browseInfo");
	$vs_sort_control_type = caGetOption('sortControlType', $va_browse_info, 'dropdown');
	$o_config = $this->getVar("config");
	$vs_result_col_class = $o_config->get('result_col_class');
	$vs_refine_col_class = $o_config->get('refine_col_class');
	$va_export_formats = $this->getVar('export_formats');
	$va_browse_type_info = $o_config->get($va_browse_info["table"]);
	$va_all_facets = $va_browse_type_info["facets"];	
	$va_add_to_set_link_info = caGetAddToSetInfo($this->request);
	
if (!$vb_ajax) {	// !ajax
	if ($vb_is_search) {
		$vs_active_search = '';
		if (is_array($va_criteria)) {
			foreach ($va_criteria as $va_crit) {
				if (($va_crit['facet_name'] ?? '') === '_search') {
					$vs_active_search = trim((string)($va_crit['value'] ?? ''));
					break;
				}
			}
		}
		if ($vs_active_search === '') {
			$vs_active_search = trim((string)$this->request->getParameter('search', pString));
		}
		$vs_clean_q = str_replace("/", "", $vs_active_search);
		$vs_form_action = caNavUrl($this->request, '', 'Search', ($vs_table === 'ca_objects') ? 'objects' : 'occurrences');
		$vs_multi_url = caNavUrl($this->request, '', 'MultiSearch', 'Index') . ($vs_clean_q !== '' ? '?search=' . urlencode($vs_clean_q) : '');
		$vs_occ_search_url = $vs_clean_q !== '' ? caNavUrl($this->request, '', 'Search', 'occurrences', ['search' => $vs_clean_q]) : caNavUrl($this->request, '', 'Browse', 'occurrences');
		$vs_obj_search_url = $vs_clean_q !== '' ? caNavUrl($this->request, '', 'Search', 'objects', ['search' => $vs_clean_q]) : caNavUrl($this->request, '', 'Browse', 'objects');
?>
<div class="marla-multisearch-header">
	<form action="<?= $vs_form_action; ?>" method="get" class="rvt-flex rvt-gap-sm marla-search-form marla-multisearch-form" target="_self">
		<div class="rvt-input-group" style="flex-grow: 1; margin: 0;">
			<div class="rvt-input-group__prepend [ rvt-p-all-sm rvt-flex rvt-items-center rvt-justify-center rvt-color-crimson-500 ]">
				<svg xmlns="http://www.w3.org/2000/svg" aria-hidden="true" fill="currentColor" focusable="false" height="16" viewBox="0 0 16 16" width="16">
					<path d="M7 2a5 5 0 1 0 0 10A5 5 0 0 0 7 2ZM0 7a7 7 0 1 1 12.606 4.192l3.101 3.1-1.414 1.415-3.1-3.1A7 7 0 0 1 0 7Z"/>
				</svg>
			</div>
			<input class="rvt-text-input rvt-input-group__input" type="text" name="search" value="<?= htmlspecialchars($vs_active_search); ?>" placeholder="Search playable works, physical artifacts, platforms, publishers..." aria-label="Search the ROM Collection" />
			<div class="rvt-input-group__append">
				<button class="rvt-button rvt-button--solid" type="submit">Search</button>
			</div>
		</div>
	</form>
	<nav class="marla-search-tabs" aria-label="Search result views">
		<a href="<?= $vs_multi_url; ?>" class="marla-search-tab" target="_self">
			<i class="fa fa-th-large" aria-hidden="true"></i> All Results Overview
		</a>
		<a href="<?= $vs_occ_search_url; ?>" class="marla-search-tab<?= ($vs_table === 'ca_occurrences') ? ' marla-search-tab--active' : ''; ?>" <?= ($vs_table === 'ca_occurrences') ? 'aria-current="page"' : ''; ?> target="_self">
			<i class="fa fa-gamepad" aria-hidden="true"></i> Playable Works
			<?php if ($vs_table === 'ca_occurrences') { ?><span class="marla-search-tab__count"><?= (int)$vn_result_size; ?></span><?php } ?>
		</a>
		<a href="<?= $vs_obj_search_url; ?>" class="marla-search-tab<?= ($vs_table === 'ca_objects') ? ' marla-search-tab--active' : ''; ?>" <?= ($vs_table === 'ca_objects') ? 'aria-current="page"' : ''; ?> target="_self">
			<i class="fa fa-archive" aria-hidden="true"></i> Physical Artifacts in Lab
			<?php if ($vs_table === 'ca_objects') { ?><span class="marla-search-tab__count"><?= (int)$vn_result_size; ?></span><?php } ?>
		</a>
	</nav>
</div>
<?php
	}
	if ($vs_table === 'ca_objects') {
		// Detect currently active category facet
		$vn_active_type_id = null;
		if (is_array($va_criteria)) {
			foreach ($va_criteria as $va_crit) {
				if (($va_crit['facet_name'] ?? '') === 'type_facet') {
					$vn_active_type_id = (int)($va_crit['id'] ?? 0);
					break;
				}
			}
		}

		$va_pill_defs = [
			['idno' => null,                  'label' => 'All Items',             'icon' => 'fa-th-large'],
			['idno' => 'game_release',        'label' => 'Video Games',           'icon' => 'fa-gamepad'],
			['idno' => 'hardware_console',    'label' => 'Consoles & Systems',    'icon' => 'fa-desktop'],
			['idno' => 'hardware_peripheral', 'label' => 'Accessories',           'icon' => 'fa-plug'],
			['idno' => 'tabletop_game',       'label' => 'Tabletop & Board Games','icon' => 'fa-cube'],
			['idno' => 'publication_text',    'label' => 'Books & Guides',        'icon' => 'fa-book'],
			['idno' => 'promotional_merch',   'label' => 'Merch & Ephemera',      'icon' => 'fa-tag'],
		];
		$va_category_pills = [];
		$vs_pill_ctrl = $vb_is_search ? 'Search' : 'Browse';
		foreach ($va_pill_defs as $va_def) {
			if ($va_def['idno'] === null) {
				$va_params = $vb_is_search ? ['key' => $vs_browse_key, 'clear' => 1] : ['clear' => 1];
				$va_category_pills[] = ['id' => null, 'label' => $va_def['label'], 'icon' => $va_def['icon'], 'url' => caNavUrl($this->request, '', $vs_pill_ctrl, 'objects', $va_params)];
			} elseif ($vn_type_id = (int)caGetListItemID('object_types', $va_def['idno'])) {
				$va_params = $vb_is_search
					? ['facet' => 'type_facet', 'id' => $vn_type_id, 'key' => $vs_browse_key, 'clear' => 1]
					: ['facet' => 'type_facet', 'id' => $vn_type_id];
				$va_category_pills[] = ['id' => $vn_type_id, 'label' => $va_def['label'], 'icon' => $va_def['icon'], 'url' => caNavUrl($this->request, '', $vs_pill_ctrl, 'objects', $va_params)];
			}
		}
?>
<div class="marla-browse-categories" style="margin-bottom: 1.25rem; overflow-x: auto; -webkit-overflow-scrolling: touch; padding: 0.25rem 0;">
	<div style="display: flex; gap: 0.5rem; align-items: center; white-space: nowrap; flex-wrap: wrap;">
		<span style="font-weight: 700; font-size: 0.85rem; text-transform: uppercase; letter-spacing: 0.5px; color: #555; margin-right: 0.25rem;">
			Category:
		</span>
		<?php foreach ($va_category_pills as $va_pill) { 
			$vb_is_active = ($va_pill['id'] === $vn_active_type_id);
			$vs_class = $vb_is_active ? 'marla-cat-pill marla-cat-pill--active' : 'marla-cat-pill';
		?>
			<a href="<?= $va_pill['url']; ?>" class="<?= $vs_class; ?>" target="_self">
				<i class="fa <?= $va_pill['icon']; ?>" aria-hidden="true"></i> <?= htmlspecialchars($va_pill['label']); ?>
			</a>
		<?php } ?>
	</div>
</div>

<style>
.marla-cat-pill {
	display: inline-flex;
	align-items: center;
	gap: 0.4rem;
	padding: 0.4rem 0.85rem;
	font-size: 0.85rem;
	font-weight: 600;
	line-height: 1.2;
	color: #444 !important;
	background: #f7f7f7;
	border: 1px solid #dcdcdc;
	border-radius: 9999px;
	text-decoration: none !important;
	transition: all 0.15s ease-in-out;
}
.marla-cat-pill:hover {
	background: #eaeaea;
	border-color: #b0b0b0;
	color: #111 !important;
}
.marla-cat-pill--active {
	background: #990000 !important;
	border-color: #990000 !important;
	color: #ffffff !important;
	box-shadow: 0 1px 3px rgba(153, 0, 0, 0.25);
}
.marla-cat-pill--active:hover {
	background: #7a0000 !important;
	border-color: #7a0000 !important;
	color: #ffffff !important;
}
</style>
<?php
	}
?>
<div class="row" style="clear:both;">
	<div class='<?php print ($vs_result_col_class) ? $vs_result_col_class : "col-sm-8 col-md-8 col-lg-8"; ?>'>
<?php 
			if($vs_sort_control_type == 'list'){
				if(is_array($va_sorts = $this->getVar('sortBy')) && sizeof($va_sorts)) {
					print "<div id='bSortByList'><ul><li><strong>"._t("Sort by:")."</strong></li>\n";
					$i = 0;
					foreach($va_sorts as $vs_sort => $vs_sort_flds) {
						$i++;
						if ($vs_current_sort === $vs_sort) {
							print "<li class='selectedSort'>{$vs_sort}</li>\n";
						} else {
							print "<li>".caNavLink($this->request, $vs_sort, '', '*', '*', '*', array('view' => $vs_current_view, 'key' => $vs_browse_key, 'sort' => $vs_sort, '_advanced' => $vn_is_advanced ? 1 : 0))."</li>\n";
						}
						if($i < sizeof($va_sorts)){
							print "<li class='divide'>&nbsp;</li>";
						}
					}
					print "<li>".caNavLink($this->request, '<span class="glyphicon glyphicon-sort-by-attributes'.(($vs_sort_dir == 'asc') ? '' : '-alt').'" aria-label="direction" role="button"></span>', '', '*', '*', '*', array('view' => $vs_current_view, 'key' => $vs_browse_key, 'direction' => (($vs_sort_dir == 'asc') ? _t("desc") : _t("asc")), '_advanced' => $vn_is_advanced ? 1 : 0))."</li>";
					print "</ul></div>\n";
				}
			}
?>
		<div class="marla-browse-header-bar">
		<H1>
<?php
			// "1,048 works" / "1 artifact"
			$vs_noun = ($vn_result_size == 1)
				? ($va_browse_info["labelSingular"] ?: $t_instance->getProperty('NAME_SINGULAR'))
				: ($va_browse_info["labelPlural"] ?: $t_instance->getProperty('NAME_PLURAL'));
			print number_format((int)$vn_result_size).' '.$vs_noun;
?>		
		</H1>
			<div class="marla-browse-controls">
<?php
			if(is_array($va_views) && (sizeof($va_views) > 1)){
				print '<div class="marla-view-toggle" role="group" aria-label="Result view mode">';
				foreach($va_views as $vs_view => $va_view_info) {
					$vs_vlabel = ($vs_view === 'images') ? 'Grid' : (($vs_view === 'list') ? 'List' : ucfirst($vs_view));
					$vs_vicon = ($vs_view === 'images') ? 'fa-th-large' : (($vs_view === 'list') ? 'fa-list' : 'fa-eye');
					if ($vs_current_view === $vs_view) {
						print '<span class="marla-view-toggle__btn marla-view-toggle__btn--active" aria-current="true"><i class="fa '.$vs_vicon.'" aria-hidden="true"></i> '.$vs_vlabel.'</span>';
					} else {
						print caNavLink($this->request, '<i class="fa '.$vs_vicon.'" aria-hidden="true"></i> '.$vs_vlabel, 'marla-view-toggle__btn', '*', '*', '*', array('view' => $vs_view, 'key' => $vs_browse_key, 'sort' => $vs_current_sort, 'direction' => $vs_sort_dir));
					}
				}
				print '</div>';
			}
?>
			<div class="btn-group marla-sort-dropdown">
				<button type="button" class="marla-sort-trigger" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
					<i class="fa fa-sort" aria-hidden="true"></i>
					<span>Sort: <?= htmlspecialchars($vs_current_sort ?: 'Relevance'); ?></span>
					<i class="fa fa-caret-down" aria-hidden="true"></i>
				</button>
				<ul class="dropdown-menu dropdown-menu-right" role="menu">
<?php
					if(($vs_table == "ca_objects") && $vn_result_size && (is_array($va_add_to_set_link_info) && sizeof($va_add_to_set_link_info))){
						print "<li role='menuitem'><a href='#' onclick='caMediaPanel.showPanel(\"".caNavUrl($this->request, '', $va_add_to_set_link_info['controller'], 'addItemForm', array("saveLastResults" => 1))."\"); return false;'>"._t("Add all results to %1", $va_add_to_set_link_info['name_singular'])."</a></li>";
						print "<li role='menuitem'><a href='#' onclick='jQuery(\".bSetsSelectMultiple\").toggle(); return false;'>"._t("Select results to add to %1", $va_add_to_set_link_info['name_singular'])."</a></li>";
						print "<li class='divider' role='menuitem'></li>";
					}
					if($vs_sort_control_type == 'dropdown'){
						if(is_array($va_sorts = $this->getVar('sortBy')) && sizeof($va_sorts)) {
							print "<li class='dropdown-header' role='menuitem'>"._t("Sort by:")."</li>\n";
							foreach($va_sorts as $vs_sort => $vs_sort_flds) {
								if ($vs_current_sort === $vs_sort) {
									print "<li role='menuitem'><a href='#'><em>{$vs_sort}</em></a></li>\n";
								} else {
									print "<li role='menuitem'>".caNavLink($this->request, $vs_sort, '', '*', '*', '*', array('view' => $vs_current_view, 'key' => $vs_browse_key, 'sort' => $vs_sort, '_advanced' => $vn_is_advanced ? 1 : 0))."</li>\n";
								}
							}
							print "<li class='divider' role='menuitem'></li>\n";
							print "<li class='dropdown-header' role='menuitem'>"._t("Sort order:")."</li>\n";
							print "<li role='menuitem'>".caNavLink($this->request, (($vs_sort_dir == 'asc') ? '<em>' : '')._t("Ascending").(($vs_sort_dir == 'asc') ? '</em>' : ''), '', '*', '*', '*', array('view' => $vs_current_view, 'key' => $vs_browse_key, 'direction' => 'asc', '_advanced' => $vn_is_advanced ? 1 : 0))."</li>";
							print "<li role='menuitem'>".caNavLink($this->request, (($vs_sort_dir == 'desc') ? '<em>' : '')._t("Descending").(($vs_sort_dir == 'desc') ? '</em>' : ''), '', '*', '*', '*', array('view' => $vs_current_view, 'key' => $vs_browse_key, 'direction' => 'desc', '_advanced' => $vn_is_advanced ? 1 : 0))."</li>";
						}
						
						if ((sizeof($va_criteria) > ($vb_is_search ? 1 : 0)) && is_array($va_sorts) && sizeof($va_sorts)) {
?>
						<li class="divider" role='menuitem'></li>
<?php
						}
					}
					if (sizeof($va_criteria) > ($vb_is_search ? 1 : 0)) {
						print "<li role='menuitem'>".caNavLink($this->request, _t("Start Over"), '', '*', '*', '*', array('view' => $vs_current_view, 'key' => $vs_browse_key, 'clear' => 1, '_advanced' => $vn_is_advanced ? 1 : 0))."</li>";
					}
					if(is_array($va_export_formats) && sizeof($va_export_formats)){
						// Export as PDF links
						print "<li class='divider' role='menuitem'></li>\n";
						print "<li class='dropdown-header' role='menuitem'>"._t("Download results as:")."</li>\n";
						foreach($va_export_formats as $va_export_format){
							print "<li class='".$va_export_format["code"]."' role='menuitem'>".caNavLink($this->request, $va_export_format["name"], "", "*", "*", "*", array("view" => "pdf", "download" => true, "export_format" => $va_export_format["code"], "key" => $vs_browse_key))."</li>";
						}
					}
?>
				</ul>
			</div><!-- end btn-group -->
<?php
			if(is_array($va_facets) && sizeof($va_facets)){
?>
			<button type='button' id='bRefineButton' aria-controls='bRefine' aria-expanded='false'
				onclick='var o = jQuery("#bRefine").toggle().is(":visible"); this.setAttribute("aria-expanded", o ? "true" : "false"); return false;'>
				<i class="fa fa-filter" aria-hidden="true"></i> <?= _t('Filter'); ?><?php
					$vn_active_filters = sizeof($va_criteria) - ($vb_is_search ? 1 : 0);
					if ($vn_active_filters > 0) { print " <span class='bRefineCount'>({$vn_active_filters})</span>"; }
				?>
			</button>
<?php
			}
			if(is_array($va_add_to_set_link_info) && sizeof($va_add_to_set_link_info)){
				print "<a href='#' class='bSetsSelectMultiple' id='bSetsSelectMultipleButton' onclick='jQuery(\"#setsSelectMultiple\").submit(); return false;'><button type='button' class='btn btn-default btn-sm'>"._t("Add selected results to %1", $va_add_to_set_link_info['name_singular'])."</button></a>";
			}
?>
			</div><!-- end marla-browse-controls -->
		</div><!-- end marla-browse-header-bar -->
<?php if ($vs_table === 'ca_occurrences') { ?>
		<p class="marla-legend"><span class="platform-icon-wrapper is-owned" aria-hidden="true"><img class="platform-icon" src="<?= $this->request->getThemeUrlPath(); ?>/assets/pawtucket/graphics/platform-icons/gamepad.svg" alt="" /><span class="platform-icon-check"><i class="fa fa-check"></i></span></span> <span class="sr-only">A ticked platform icon: </span>The lab has a copy on this platform. Plain icons: other platforms the game came out on.</p>
<?php } ?>
		<div class='bCriteria'>
<?php
		if (sizeof($va_criteria) > 0) {
			$i = 0;
			foreach($va_criteria as $va_criterion) {
				print "<strong>".$va_criterion['facet'].':</strong>';
				if ($va_criterion['facet_name'] != '_search') {
					print caNavLink($this->request, '<button type="button" class="btn btn-default btn-sm">'.$va_criterion['value'].' <span class="glyphicon glyphicon-remove-circle" aria-label="Remove filter" role="button"></span></button>', 'browseRemoveFacet', '*', '*', '*', array('removeCriterion' => $va_criterion['facet_name'], 'removeID' => urlencode($va_criterion['id']), 'view' => $vs_current_view, 'key' => $vs_browse_key));
				}else{
					print ' '.$va_criterion['value'];
					$vs_search = $va_criterion['value'];
				}
				$i++;
				if($i < sizeof($va_criteria)){
					print " ";
				}
				$va_current_facet = $va_all_facets[$va_criterion['facet_name']];
				if((sizeof($va_criteria) == 1) && !$vb_is_search && $va_current_facet["show_description_when_first_facet"] && ($va_current_facet["type"] == "authority")){
					$t_authority_table = new $va_current_facet["table"];
					$t_authority_table->load($va_criterion['id']);
					$vs_facet_description = $t_authority_table->get($va_current_facet["show_description_when_first_facet"]);
				}
			}
		}
?>		
		</div>
<?php
		if($vs_facet_description){
			print "<div class='bFacetDescription'>".$vs_facet_description."</div>";
		}

		if($vb_showLetterBar){
			print "<div id='bLetterBar'>";
			foreach(array_keys($va_letter_bar) as $vs_l){
				if(trim($vs_l)){
					print caNavLink($this->request, $vs_l, ($vs_letter == $vs_l) ? 'selectedLetter' : '', '*', '*', '*', array('key' => $vs_browse_key, 'l' => $vs_l))." ";
				}
			}
			print " | ".caNavLink($this->request, _t("All"), (!$vs_letter) ? 'selectedLetter' : '', '*', '*', '*', array('key' => $vs_browse_key, 'l' => 'all')); 
			print "</div>";
		}
?>
		<form id="setsSelectMultiple">
		<div class="row">
			<div id="browseResultsContainer">
<?php
} // !ajax

# --- check if this result page has been cached
# --- key is MD5 of browse key, sort, sort direction, view, page/start, items per page, row_id
$vs_cache_key = md5($vs_browse_key.$vs_current_sort.$vs_sort_dir.$vs_current_view.$vn_start.$vn_hits_per_block.$vn_row_id.$vs_letter);
if(($o_config->get("cache_timeout") > 0) && ExternalCache::contains($vs_cache_key,'browse_results')){
	print ExternalCache::fetch($vs_cache_key, 'browse_results');
}else{
	$vs_result_page = $this->render("Browse/browse_results_{$vs_current_view}_html.php");
	ExternalCache::save($vs_cache_key, $vs_result_page, 'browse_results', $o_config->get("cache_timeout"));
	print $vs_result_page;
}		

if (!$vb_ajax) {	// !ajax
?>
			</div><!-- end browseResultsContainer -->
		</div><!-- end row -->
		</form>
	</div><!-- end col-8 -->
	<div class="<?php print ($vs_refine_col_class) ? $vs_refine_col_class : "col-sm-4 col-md-3 col-md-offset-1 col-lg-3 col-lg-offset-1"; ?>">
<?php
		print $this->render("Browse/browse_refine_subview_html.php");
?>			
	</div><!-- end col-2 -->
	
	
</div><!-- end row -->

<script type="text/javascript">
	jQuery(document).ready(function() {
		jQuery('#browseResultsContainer').jscroll({
			autoTrigger: true,
			loadingHtml: "<?php print caBusyIndicatorIcon($this->request).' '.addslashes(_t('Loading...')); ?>",
			padding: 800,
			nextSelector: 'a.jscroll-next'
		});
<?php
		if($vn_row_id){
?>
			window.setTimeout(function() {
				$("window,body,html").scrollTop( $("#row<?php print $vn_row_id; ?>").offset().top);
			}, 0);
<?php
		}
		if(is_array($va_add_to_set_link_info) && sizeof($va_add_to_set_link_info)){
?>
		jQuery('#setsSelectMultiple').on('submit', function(e){		
			objIDs = [];
			jQuery('#setsSelectMultiple input:checkbox:checked').each(function() {
			   objIDs.push($(this).val());
			});
			objIDsAsString = objIDs.join(';');
			caMediaPanel.showPanel('<?php print caNavUrl($this->request, '', $va_add_to_set_link_info['controller'], 'addItemForm', array("saveSelectedResults" => 1)); ?>/object_ids/' + objIDsAsString);
			e.preventDefault();
			return false;
		});
<?php
		}
?>
	});

</script>
<?php
		print $this->render('Browse/browse_panel_subview_html.php');
} //!ajax
?>
