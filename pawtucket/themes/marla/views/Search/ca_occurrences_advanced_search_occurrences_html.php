<?php
	MetaTagManager::setWindowTitle('Advanced Search: Playable Works | MARLA ROM Collection');
?>
<div class="row marla-adv-search">
	<div class="col-sm-8" style="border-right: 1px solid #e2e8f0; padding-right: 2rem;">
		<h1 style="font-size: 1.75rem; font-weight: 800; color: #111; margin-top: 0;">Advanced Search: Playable Works</h1>
		<p style="color: #475569; margin-bottom: 1.5rem;">Filter canonical games and software works across the MARLA catalog.</p>
{{{form}}}
		<div class="advancedContainer">
			<div class="row">
				<div class="advancedSearchField col-sm-12">
					<label for="_fulltext" class="formLabel">Keyword</label>
					{{{_fulltext%width=100%&height=1}}}
				</div>
			</div>
			<div class="row">
				<div class="advancedSearchField col-sm-12">
					<label for="ca_occurrences_preferred_labels_name" class="formLabel">Title</label>
					{{{ca_occurrences.preferred_labels.name%width=100%}}}
				</div>
			</div>
			<div class="row">
				<div class="advancedSearchField col-sm-6">
					<label for="ca_occurrences_platform" class="formLabel">Platform</label>
					{{{ca_occurrences.platform%width=100%&height=34px}}}
				</div>
				<div class="advancedSearchField col-sm-6">
					<label for="ca_occurrences_release_date" class="formLabel">Date Issued (e.g. 1995 or 1990-1999)</label>
					{{{ca_occurrences.release_date%width=100%&useDatePicker=0}}}
				</div>
			</div>
			<div class="row">
				<div class="advancedSearchField col-sm-6">
					<label for="ca_entities_preferred_labels_displayname" class="formLabel">Creator / Publisher</label>
					{{{ca_entities.preferred_labels.displayname%width=100%}}}
				</div>
				<div class="advancedSearchField col-sm-6">
					<label for="ca_occurrences_edition_variant" class="formLabel">Edition / Variant</label>
					{{{ca_occurrences.edition_variant%width=100%}}}
				</div>
			</div>
			<div class="advancedFormSubmit" style="margin-top: 1.25rem; display: flex; gap: 0.75rem;">
				<span class="rvt-button rvt-button--solid">{{{submit%label=Search Works}}}</span>
				<span class="rvt-button rvt-button--secondary">{{{reset%label=Reset}}}</span>
			</div>
		</div>
{{{/form}}}
	</div>
	<div class="col-sm-4" style="padding-left: 1.5rem;">
		<h2 style="font-size: 1.15rem; font-weight: 700; color: #1e293b; margin-top: 0;">Search Tips</h2>
		<ul style="color: #475569; font-size: 0.9rem; line-height: 1.6; padding-left: 1.2rem;">
			<li>Use <strong>Playable Works</strong> to search by game title, release decade, or studio.</li>
			<li>Looking for a specific shelf copy, console, book, or accession ID? Try <a href="<?= caNavUrl($this->request, '', 'Search', 'advanced', ['objects' => null]); ?>" style="color: #990000; font-weight: 600;">Physical Artifacts Advanced Search</a>.</li>
			<li>You can also facet interactively in <a href="<?= caNavUrl($this->request, '', 'Browse', 'occurrences'); ?>" style="color: #990000; font-weight: 600;">Browse Playable Works</a>.</li>
		</ul>
	</div>
</div>
