<?php
	MetaTagManager::setWindowTitle('Advanced Search: Physical Artifacts | MARLA ROM Collection');
?>
<div class="row marla-adv-search">
	<div class="col-sm-8" style="border-right: 1px solid #e2e8f0; padding-right: 2rem;">
		<h1 style="font-size: 1.75rem; font-weight: 800; color: #111; margin-top: 0;">Advanced Search: Physical Artifacts</h1>
		<p style="color: #475569; margin-bottom: 1.5rem;">Search physical games, consoles, accessories, books, and lab holdings by accession number, platform, or shelf.</p>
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
					<label for="ca_objects_preferred_labels_name" class="formLabel">Title</label>
					{{{ca_objects.preferred_labels.name%width=100%}}}
				</div>
			</div>
			<div class="row">
				<div class="advancedSearchField col-sm-6">
					<label for="ca_objects_idno" class="formLabel">Accession Number</label>
					{{{ca_objects.idno%width=100%}}}
				</div>
				<div class="advancedSearchField col-sm-6">
					<label for="ca_objects_type_id" class="formLabel">Item Type</label>
					{{{ca_objects.type_id%height=34px&id=ca_objects_type_id}}}
				</div>
			</div>
			<div class="row">
				<div class="advancedSearchField col-sm-6">
					<label for="ca_objects_platform" class="formLabel">Platform / System</label>
					{{{ca_objects.platform%width=100%&height=34px}}}
				</div>
				<div class="advancedSearchField col-sm-6">
					<label for="ca_storage_locations_preferred_labels" class="formLabel">Shelf / Lab Location</label>
					{{{ca_storage_locations.preferred_labels.name%width=100%}}}
				</div>
			</div>
			<div class="advancedFormSubmit" style="margin-top: 1.25rem; display: flex; gap: 0.75rem;">
				<span class="rvt-button rvt-button--solid">{{{submit%label=Search Artifacts}}}</span>
				<span class="rvt-button rvt-button--secondary">{{{reset%label=Reset}}}</span>
			</div>
		</div>
{{{/form}}}
	</div>
	<div class="col-sm-4" style="padding-left: 1.5rem;">
		<h2 style="font-size: 1.15rem; font-weight: 700; color: #1e293b; margin-top: 0;">Search Tips</h2>
		<ul style="color: #475569; font-size: 0.9rem; line-height: 1.6; padding-left: 1.2rem;">
			<li>Enter full or partial accession numbers (e.g. <code>2024.8</code>) to find items from a donation lot.</li>
			<li>Looking for games regardless of specific physical copy? Try <a href="<?= caNavUrl($this->request, '', 'Search', 'advanced', ['occurrences' => null]); ?>" style="color: #990000; font-weight: 600;">Playable Works Advanced Search</a>.</li>
			<li>You can also filter interactively in <a href="<?= caNavUrl($this->request, '', 'Browse', 'objects'); ?>" style="color: #990000; font-weight: 600;">Browse Physical Artifacts</a>.</li>
		</ul>
	</div>
</div>
