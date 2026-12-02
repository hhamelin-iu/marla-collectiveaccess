<?php
/* ----------------------------------------------------------------------
 * MARLA Artifact detail (ca_objects): one physical item the lab holds,
 * with its parts (box, manual, cartridge...) and the Work it embodies.
 *
 * Data comes from marlaArtifactRecord() in helpers/marlaRecords.php (access-checked;
 * condition, serial numbers and tag status are staff-only and never loaded here).
 * Styles live in assets/pawtucket/css/marla-detail.css. Keep this file markup-only.
 * ---------------------------------------------------------------------- */

$t_object = $this->getVar('item');
$a = marlaArtifactRecord($t_object, $this->request);
$theme = $this->request->getThemeUrlPath();
$e = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
$nav = marlaDetailNav($this, 'ca_objects');
$browse = function (string $facet, int $id) { return caNavUrl($this->request, '', 'Browse', 'objects', ['facet' => $facet, 'id' => $id]); };

MetaTagManager::setWindowTitle($a['title'] . ($a['idno'] !== '' ? " ({$a['idno']})" : '') . ' | MARLA ROM Collection');

$loc = $a['location'];
$avail = [
	'floor' => ['fa-check-circle', 'Here in the arcade (IT 420)'],
	'storage' => ['fa-archive', 'In archive storage: ask lab staff to bring it out'],
	'unknown' => ['fa-map-marker', 'In the MARLA collection'],
][$loc['status']];
$is_part = (bool)$a['parent'];
?>
<div class="row marla-detail-row">
	<?= $nav['mobile']; ?>
	<div class="navLeftRight col-xs-1"><?= $nav['prev']; ?></div>

	<article class="col-xs-12 col-sm-10 marla-detail" aria-labelledby="marla-title">
		<?php if ($is_part) { ?>
			<p class="marla-notice"><i class="fa fa-sitemap" aria-hidden="true"></i>
				<span>This is one part of <a href="<?= $e($a['parent']['url']); ?>"><?= $e($a['parent']['title']); ?> (<?= $e($a['parent']['idno']); ?>)</a>.</span>
			</p>
		<?php } ?>

		<div class="marla-detail__body marla-detail__body--info-first">
			<div class="marla-detail__info">
				<header>
					<p class="marla-kind<?= $is_part ? ' marla-kind--part' : ''; ?>"><?= $is_part ? 'Part' : 'Artifact'; ?></p>
					<h1 id="marla-title" class="marla-detail__title"><?= $e($is_part ? marlaPartTitle($a['title']) : $a['title']); ?></h1>
				</header>

				<ul class="marla-badges-row" aria-label="Type and platform">
					<?php if ($a['type']['label'] !== '') { ?>
						<li><a href="<?= $browse('type_facet', $a['type']['id']); ?>" class="marla-badge marla-badge--category"><?= $e($a['type']['label']); ?></a></li>
					<?php } ?>
					<?php if ($a['platform']) { ?>
						<li><?= marlaGetPlatformBadgeHtml($a['platform']['label'], $theme, '', false, $browse('platform_facet', $a['platform']['id'])); ?></li>
					<?php } ?>
				</ul>

				<section class="marla-avail marla-avail--<?= $loc['status']; ?>" aria-labelledby="marla-avail-status">
					<h2 id="marla-avail-status" class="marla-avail__status"><i class="fa <?= $avail[0]; ?>" aria-hidden="true"></i> <?= $e($avail[1]); ?></h2>
					<dl class="marla-avail__facts">
						<dt>Shelf</dt>
						<dd class="marla-loc marla-loc--<?= $loc['status']; ?>"><?= $loc['label'] !== '' ? '<span><i class="fa fa-map-marker" aria-hidden="true"></i> ' . $e($loc['label']) . '</span>' : 'Not yet recorded: ask lab staff'; ?></dd>
						<dt>Accession no.</dt>
						<dd><span class="marla-idno"><?= $e($a['idno']); ?></span></dd>
					</dl>
				</section>

				<h2 class="sr-only">Details</h2>
				<dl class="marla-facts">
					<?php if ($a['works']) { ?>
						<dt><?= count($a['works']) === 1 ? 'Game / work' : 'Games / works'; ?></dt>
						<dd><?= join(', ', array_map(function ($w) use ($e) { return '<a href="' . $e($w['url']) . '">' . $e($w['name']) . '</a>'; }, $a['works'])); ?></dd>
					<?php } ?>
					<?php if ($a['classifications']) { ?>
						<dt>Tags</dt>
						<dd><ul class="marla-inline-list">
							<?php foreach ($a['classifications'] as $c) { ?><li><a href="<?= $browse('classification_facet', $c['id']); ?>"><?= $e($c['label']); ?></a></li><?php } ?>
						</ul></dd>
					<?php } ?>
					<?php if ($a['part_type']) { ?><dt>Part type</dt><dd><?= $e(marlaPartTypeLabel($a['part_type'])); ?></dd><?php } ?>
					<?php if ($a['release_date']) { ?><dt>Released</dt><dd><?= $e($a['release_date']); ?></dd><?php } ?>
					<?php if ($a['developer']) { ?><dt>Developer</dt><dd><?= $e($a['developer']); ?></dd><?php } ?>
					<?php if ($a['publisher']) { ?><dt>Publisher</dt><dd><?= $e($a['publisher']); ?></dd><?php } ?>
					<?php if ($a['entities']) { ?>
						<dt>Credits</dt>
						<dd><?= join('<br>', array_map(function ($p) use ($e) {
							return '<a href="' . caNavUrl($this->request, '', 'Browse', 'occurrences', ['facet' => 'entity_facet', 'id' => $p['id']]) . '">' . $e($p['name']) . '</a>' . ($p['type'] !== '' ? ' (' . $e($p['type']) . ')' : '');
						}, $a['entities'])); ?></dd>
					<?php } ?>
					<?php if ($a['edition']) { ?><dt>Edition</dt><dd><?= $e($a['edition']); ?></dd><?php } ?>
					<?php if ($a['region']) { ?><dt>Region</dt><dd><?= $e($a['region']); ?></dd><?php } ?>
					<?php if ($a['language']) { ?><dt>Language</dt><dd><?= $e($a['language']); ?></dd><?php } ?>
					<?php if ($a['places']) { ?><dt>Place of origin</dt><dd><?= $e(join(', ', $a['places'])); ?></dd><?php } ?>
					<?php foreach ($a['identifiers'] as $label => $id) { ?>
						<dt><?= $e($label); ?></dt>
						<dd><?php if ($id['url']) { ?><a href="<?= $e($id['url']); ?>" rel="noopener" target="_blank"><?= $e($id['text']); ?><span class="sr-only"> (opens in a new tab)</span></a><?php } else { ?><?= $e($id['text']); ?><?php } ?></dd>
					<?php } ?>
					<?php if ($a['attribution'] || $a['source_url']) { ?>
						<dt>Sources</dt>
						<dd class="marla-facts__small"><?= $e($a['attribution']); ?><?php if ($a['source_url']) { ?> (<a href="<?= $e($a['source_url']); ?>" rel="noopener" target="_blank">source<span class="sr-only">, opens in a new tab</span></a>)<?php } ?></dd>
					<?php } ?>
				</dl>

				<?php if ($a['description'] !== '') { ?>
					<section class="marla-detail__section" aria-labelledby="marla-desc">
						<h2 id="marla-desc" class="marla-label">Description</h2>
						<div class="trimText marla-prose"><?= nl2br($e(strip_tags($a['description']))); ?></div>
					</section>
				<?php } ?>
			</div>
			<div class="marla-detail__media">
				<?php $viewer = trim((string)$this->getVar('representationViewer')); ?>
				<?php if ($viewer !== '') { ?>
					<?= $viewer; ?>
					<div id="detailAnnotations"></div>
					<?= caObjectRepresentationThumbnails($this->request, $this->getVar('representation_id'), $t_object, ['returnAs' => 'bsCols', 'linkTo' => 'basic', 'bsColClasses' => 'smallpadding col-sm-3 col-md-3 col-xs-4']); ?>
				<?php } else {
					// No photo of this copy: show the game's cover, clearly labelled as such.
					$fallback = null;
					foreach ($a['works'] as $wk) {
						$rep = (new ca_occurrences($wk['id']))->getPrimaryRepresentation(['large'], null, ['checkAccess' => marlaAccessValues($this->request)]);
						if (!empty($rep['tags']['large'])) { $fallback = ['tag' => $rep['tags']['large'], 'work' => $wk]; break; }
					}
				?>
					<?php if ($fallback) { ?>
						<figure class="marla-media-fallback">
							<?= $fallback['tag']; ?>
							<figcaption>Cover art for <a href="<?= $e($fallback['work']['url']); ?>"><?= $e($fallback['work']['name']); ?></a>. There is no photo of this copy yet.</figcaption>
						</figure>
					<?php } else { ?>
						<div class="marla-media-placeholder"><i class="fa fa-archive" aria-hidden="true"></i><span>No photo of this item yet</span></div>
					<?php } ?>
				<?php } ?>
				<?php if ($this->getVar('pdfEnabled')) { ?>
					<p class="marla-tools"><i class="fa fa-file-pdf-o" aria-hidden="true"></i> <?= caDetailLink($this->request, 'Download this record as PDF', '', 'ca_objects', $a['id'], ['view' => 'pdf', 'export_format' => '_pdf_ca_objects_summary']); ?></p>
				<?php } ?>
			</div>

		</div>

		<?php if ($a['parts']) { ?>
			<section class="marla-panel" aria-labelledby="marla-parts">
				<div class="marla-panel__head">
					<h2 id="marla-parts" class="marla-panel__title"><?= $is_part ? 'All parts in this set' : 'Parts'; ?> <span class="marla-count"><?= count($a['parts']); ?></span></h2>
				</div>
				<ul class="marla-card-grid">
					<?php foreach ($a['parts'] as $p) { ?>
						<li class="marla-card<?= $p['current'] ? ' marla-card--current' : ''; ?>">
							<p class="marla-card__kicker"><?= $e($p['part_type']); ?></p>
							<h3 class="marla-card__title">
								<?php if ($p['current']) { ?>
									<span aria-current="page"><?= $e($p['name']); ?> <span class="marla-idno"><?= $e($p['idno']); ?></span></span>
								<?php } else { ?>
									<a href="<?= $e($p['url']); ?>"><?= $e($p['name']); ?> <span class="marla-idno"><?= $e($p['idno']); ?></span></a>
								<?php } ?>
							</h3>
							<?php if ($p['location']['label'] !== '') { ?>
								<p class="marla-card__line marla-loc marla-loc--<?= $p['location']['status']; ?>"><i class="fa fa-map-marker" aria-hidden="true"></i> <?= $e($p['location']['label']); ?></p>
							<?php } ?>
						</li>
					<?php } ?>
				</ul>
			</section>
		<?php } ?>
	</article>

	<div class="navLeftRight col-xs-1"><?= $nav['next']; ?></div>
</div>
<script>
	jQuery(function () {
		if (jQuery.fn.readmore) {
			jQuery('.trimText').readmore({
				speed: 75, maxHeight: 140,
				moreLink: '<a href="#" class="marla-readmore">Read more</a>',
				lessLink: '<a href="#" class="marla-readmore">Read less</a>'
			});
		}
	});
</script>
