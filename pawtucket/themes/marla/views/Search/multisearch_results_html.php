<?php
	$va_results = $this->getVar('results');
	$va_result_count = (int)($va_results['_info_']['totalCount'] ?? 0);
	$vs_search_display = trim((string)$this->getVar('searchForDisplay'));
	if ($vs_search_display === '') {
		$vs_search_display = trim((string)$this->getVar('search'));
	}
	$vs_search_url = caNavUrl($this->request, '', 'MultiSearch', 'Index');
	$vs_works_url = caNavUrl($this->request, '', 'Browse', 'occurrences');
	$vs_artifacts_url = caNavUrl($this->request, '', 'Browse', 'objects');
?>
<div class="marla-multisearch-header">
	<div class="marla-multisearch-title-row">
<?php if ($va_result_count > 0) { ?>
		<h1><?= _t("Search results for %1", htmlspecialchars(caUcFirstUTF8Safe($vs_search_display))); ?></h1>
		<div class="jumpLinks marla-multisearch-jumps">
<?php
		foreach ($this->getVar('blockNames') as $vs_block) {
			if (empty($va_results[$vs_block]['count'])) { continue; }
			$vs_label = htmlspecialchars($va_results[$vs_block]['displayName']);
			$vn_count = (int)$va_results[$vs_block]['count'];
			print "<a class='marla-badge marla-badge--platform' href='#{$vs_block}'>{$vs_label} ({$vn_count})</a> ";
		}
?>
		</div>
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
			<input class="rvt-text-input rvt-input-group__input" type="text" name="search" value="<?= htmlspecialchars($vs_search_display); ?>" placeholder="Search playable works, artifacts, platforms, publishers..." aria-label="Search the ROM Collection" />
			<div class="rvt-input-group__append">
				<button class="rvt-button rvt-button--solid" type="submit">Search</button>
			</div>
		</div>
	</form>
</div>

<?php
	if ($va_result_count > 0) {
		foreach ($this->getVar('blockNames') as $vs_block) {
			if (empty($va_results[$vs_block]['count'])) { continue; }
?>
			<a id="<?= htmlspecialchars($vs_block); ?>" name="<?= htmlspecialchars($vs_block); ?>" aria-label="<?= htmlspecialchars($vs_block); ?>"></a>
			<div id="<?= htmlspecialchars($vs_block); ?>Block" class="resultBlock">
				<?= $va_results[$vs_block]['html']; ?>
			</div>
<?php
		}
	} else {
?>
	<div class="marla-multisearch-empty">
<?php if ($vs_search_display === '') { ?>
		<p>Enter a game title, platform, publisher, or keyword above to search playable works, physical artifacts, and people or organizations in the MARLA catalog.</p>
<?php } else { ?>
		<p>No matching playable works, physical artifacts, or creators were found. Try a broader keyword or browse the collection directly.</p>
<?php } ?>
		<div class="rvt-flex rvt-flex-wrap rvt-gap-sm rvt-m-top-md">
			<a class="rvt-button rvt-button--secondary" href="<?= $vs_works_url; ?>" target="_self">Browse Playable Works &rarr;</a>
			<a class="rvt-button rvt-button--plain" href="<?= $vs_artifacts_url; ?>" target="_self">Browse Physical Artifacts &rarr;</a>
		</div>
	</div>
<?php
	}
	TooltipManager::add('#Block', 'Type of record');
?>
