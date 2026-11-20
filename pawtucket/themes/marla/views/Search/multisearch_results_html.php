<?php
	$va_results = $this->getVar('results');
	$va_result_count = (int)($va_results['_info_']['totalCount'] ?? 0);
	$vs_search_raw = trim((string)$this->getVar('search'));
	$vs_search_display = trim((string)$this->getVar('searchForDisplay'));
	if ($vs_search_display === '') {
		$vs_search_display = $vs_search_raw;
	}
	$vs_clean_query = str_replace("/", "", $vs_search_raw !== '' ? $vs_search_raw : $vs_search_display);

	$vs_search_url = caNavUrl($this->request, '', 'MultiSearch', 'Index');
	$vs_works_browse_url = caNavUrl($this->request, '', 'Browse', 'occurrences');
	$vs_artifacts_browse_url = caNavUrl($this->request, '', 'Browse', 'objects');
	$vs_works_search_url = $vs_clean_query !== '' ? caNavUrl($this->request, '', 'Search', 'occurrences', ['search' => $vs_clean_query]) : $vs_works_browse_url;
	$vs_artifacts_search_url = $vs_clean_query !== '' ? caNavUrl($this->request, '', 'Search', 'objects', ['search' => $vs_clean_query]) : $vs_artifacts_browse_url;

	$vn_works_count = (int)($va_results['occurrences']['count'] ?? 0);
	$vn_artifacts_count = (int)($va_results['objects']['count'] ?? 0);
	$vn_entities_count = (int)($va_results['entities']['count'] ?? 0);
?>
<div class="marla-multisearch-header">
	<div class="marla-multisearch-title-row">
<?php if ($va_result_count > 0) { ?>
		<h1><?= _t("Search results for &ldquo;%1&rdquo;", htmlspecialchars($vs_search_display)); ?></h1>
<?php } elseif ($vs_search_display === '') { ?>
		<h1><?= _t("Search the ROM Collection"); ?></h1>
<?php } else { ?>
		<h1><?= _t("No results for &ldquo;%1&rdquo;", htmlspecialchars($vs_search_display)); ?></h1>
<?php } ?>
	</div>

	<form action="<?= $vs_search_url; ?>" method="get" class="rvt-flex rvt-gap-sm marla-search-form marla-multisearch-form" target="_self">
		<div class="rvt-input-group" style="flex-grow: 1; margin: 0;">
			<div class="rvt-input-group__prepend [ rvt-p-all-sm rvt-flex rvt-items-center rvt-justify-center rvt-color-crimson-500 ]">
				<svg xmlns="http://www.w3.org/2000/svg" aria-hidden="true" fill="currentColor" focusable="false" height="16" viewBox="0 0 16 16" width="16">
					<path d="M7 2a5 5 0 1 0 0 10A5 5 0 0 0 7 2ZM0 7a7 7 0 1 1 12.606 4.192l3.101 3.1-1.414 1.415-3.1-3.1A7 7 0 0 1 0 7Z"/>
				</svg>
			</div>
			<input class="rvt-text-input rvt-input-group__input" type="text" name="search" value="<?= htmlspecialchars($vs_search_display); ?>" placeholder="Search playable works, physical artifacts, platforms, publishers..." aria-label="Search the ROM Collection" />
			<div class="rvt-input-group__append">
				<button class="rvt-button rvt-button--solid" type="submit">Search</button>
			</div>
		</div>
	</form>

<?php if ($va_result_count > 0) { ?>
	<!-- Search Scope Tabs: Overview vs Filterable Works vs Filterable Physical Artifacts -->
	<nav class="marla-search-tabs" aria-label="Search result views">
		<a href="<?= $vs_search_url . '?search=' . urlencode($vs_clean_query); ?>" class="marla-search-tab marla-search-tab--active" aria-current="page" target="_self">
			<i class="fa fa-th-large" aria-hidden="true"></i> All Results
			<span class="marla-search-tab__count"><?= $va_result_count; ?></span>
		</a>
		<a href="<?= $vs_works_search_url; ?>" class="marla-search-tab" target="_self" title="Open filterable Playable Works search with platform, shelf, creator, and decade facets">
			<i class="fa fa-gamepad" aria-hidden="true"></i> Playable Works
			<span class="marla-search-tab__count"><?= $vn_works_count; ?></span>
		</a>
		<a href="<?= $vs_artifacts_search_url; ?>" class="marla-search-tab" target="_self" title="Open filterable Physical Artifacts search with item type, classification, platform, and shelf facets">
			<i class="fa fa-archive" aria-hidden="true"></i> Physical Artifacts in Lab
			<span class="marla-search-tab__count"><?= $vn_artifacts_count; ?></span>
		</a>
<?php if ($vn_entities_count > 0) { ?>
		<a href="#entities" class="marla-search-tab marla-search-tab--jump" target="_self">
			<i class="fa fa-building-o" aria-hidden="true"></i> Creators &amp; Publishers
			<span class="marla-search-tab__count"><?= $vn_entities_count; ?></span>
		</a>
<?php } ?>
	</nav>
<?php } ?>
</div>

<?php
	if ($va_result_count > 0) {
		foreach ($this->getVar('blockNames') as $vs_block) {
			if (empty($va_results[$vs_block]['count'])) { continue; }
?>
			<a id="<?= htmlspecialchars($vs_block); ?>" name="<?= htmlspecialchars($vs_block); ?>" aria-label="<?= htmlspecialchars($vs_block); ?>"></a>
			<div id="<?= htmlspecialchars($vs_block); ?>Block" class="resultBlock marla-search-block">
				<?= $va_results[$vs_block]['html']; ?>
			</div>
<?php
		}
	} else {
?>
	<div class="marla-multisearch-empty">
<?php if ($vs_search_display === '') { ?>
		<p>Enter a game title, platform, publisher, or keyword above to search playable works, physical artifacts, and creators in the MARLA catalog.</p>
<?php } else { ?>
		<p>No matching playable works, physical artifacts, or creators were found. Try a broader keyword or browse the collection directly.</p>
<?php } ?>
		<div class="rvt-flex rvt-flex-wrap rvt-gap-sm rvt-m-top-md">
			<a class="rvt-button rvt-button--secondary" href="<?= $vs_works_browse_url; ?>" target="_self">Browse Playable Works &rarr;</a>
			<a class="rvt-button rvt-button--plain" href="<?= $vs_artifacts_browse_url; ?>" target="_self">Browse Physical Artifacts &rarr;</a>
		</div>
	</div>
<?php
	}
	TooltipManager::add('#Block', 'Type of record');
?>
