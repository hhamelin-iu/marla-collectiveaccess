<?php
/* ----------------------------------------------------------------------
 * MARLA Work detail (ca_occurrences): one game, compilation, book, film, recording, or product
 * model (console, accessory, merchandise),
 * with every public copy the lab holds.
 *
 * Data comes from marlaWorkRecord() in helpers/marlaRecords.php (access-checked).
 * Styles live in assets/pawtucket/css/marla-detail.css. Keep this file markup-only.
 * ---------------------------------------------------------------------- */

$t_item = $this->getVar('item');
$w = marlaWorkRecord($t_item, $this->request);
$theme = $this->request->getThemeUrlPath();
$e = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
$nav = marlaDetailNav($this, 'ca_occurrences');

MetaTagManager::setWindowTitle($w['title'] . ' | MARLA ROM Collection');

$avail_text = [
	'floor' => in_array($t_item->getTypeCode(), ['software_ip', 'software_package', 'tabletop_work'], true) ? 'Playable here in the arcade (IT 420)' : 'Here in the arcade (IT 420)',
	'storage' => 'In archive storage: ask lab staff to bring it out',
	'unknown' => 'In the MARLA collection',
	'none' => 'The lab does not hold a copy yet',
][$w['availability']['status']];
$avail_icon = ['floor' => 'fa-check-circle', 'storage' => 'fa-archive', 'unknown' => 'fa-map-marker', 'none' => 'fa-info-circle'][$w['availability']['status']];

$copy_count = count($w['copies']);
$owned = $w['availability']['owned'];
if ($w['via_package']) {
	$owning = array_values(array_filter($w['packages'], function ($p) { return $p['copies'] > 0; }));
	$jump_href = (count($owning) === 1) ? $owning[0]['url'] : '#in-compilations';
	$jump_text = ((count($owning) === 1) ? 'Included in ' . $owning[0]['name'] : 'Included in ' . count($owning) . ' compilations')
		. ($owned ? ' (' . join(', ', array_keys($owned)) . ')' : '');
} elseif ($copy_count) {
	$jump_href = '#copies';
	$jump_text = $copy_count . ($copy_count === 1 ? ' copy' : ' copies') . ($owned ? ' (' . join(', ', array_keys($owned)) . ')' : '');
} else {
	$jump_href = $jump_text = '';
}

// Where the copies are, for the visitor box: shelf label => floor|storage.
$shelves = [];
foreach ($w['copies'] as $c) {
	if ($c['location']['label'] !== '') { $shelves[$c['location']['label']] = $c['location']['status']; }
}
$unshelved = count(array_filter($w['copies'], function ($c) { return $c['location']['label'] === ''; }));

// Copies a visitor can't tell apart (same title, platform, shelf and publisher) share one card.
$copy_groups = [];
foreach ($w['copies'] as $c) {
	$key = mb_strtolower($c['title']) . '|' . join(',', $c['platforms']) . '|' . $c['location']['label'] . '|' . join(',', $c['publishers']);
	$copy_groups[$key][] = $c;
}

$browse_entity = function (array $list, string $facet) use ($e) {
	return join(', ', array_map(function ($p) use ($e, $facet) {
		return $p['id'] ? '<a href="' . caNavUrl($this->request, '', 'Browse', 'occurrences', ['facet' => $facet, 'id' => $p['id']]) . '">' . $e($p['name']) . '</a>' : $e($p['name']);
	}, $list));
};

$related_card = function (array $r, string $kind) use ($e, $theme) { ?>
	<li class="marla-card">
		<p class="marla-card__kicker"><?= $e($kind); ?></p>
		<h3 class="marla-card__title"><a href="<?= $e($r['url']); ?>"><?= $e($r['name']); ?></a></h3>
		<?php if ($r['platforms']) { ?>
			<p class="marla-card__line marla-card__platforms"><?= marlaGetPlatformIconsHtml(join(';', $r['platforms']), $theme, true); ?> <?= $e(join(', ', $r['platforms'])); ?></p>
		<?php } ?>
		<?php if ($r['developer'] || $r['year']) { ?>
			<p class="marla-card__line marla-card__muted"><?= $e(join(' · ', array_filter([$r['developer'], $r['year']]))); ?></p>
		<?php } ?>
		<?php if ($r['copies']) { ?>
			<p class="marla-card__line marla-card__owned">In the lab: <?= $r['copies']; ?> <?= $r['copies'] === 1 ? 'copy' : 'copies'; ?></p>
		<?php } ?>
	</li>
<?php };
?>
<div class="row marla-detail-row">
	<?= $nav['mobile']; ?>
	<div class="navLeftRight col-xs-1"><?= $nav['prev']; ?></div>

	<article class="col-xs-12 col-sm-10 marla-detail" aria-labelledby="marla-title">
		<header class="marla-detail__header">
			<p class="marla-kind marla-kind--<?= $w['kind_class']; ?>"><?= $e($w['kind']); ?></p>
			<h1 id="marla-title" class="marla-detail__title"><?= $e($w['title']); ?></h1>
			<?php if ($w['year'] || $w['developers']) { ?>
				<p class="marla-detail__byline">
					<?= $e(join(' · ', array_filter([$w['year'], join(', ', array_column($w['developers'], 'name'))]))); ?>
				</p>
			<?php } ?>
			<section class="marla-avail marla-avail--<?= $w['availability']['status']; ?>" aria-labelledby="marla-avail-status">
				<h2 id="marla-avail-status" class="marla-avail__status"><i class="fa <?= $avail_icon; ?>" aria-hidden="true"></i> <?= $e($avail_text); ?></h2>
				<?php if ($owned || $shelves || ($copy_count && $unshelved)) { ?>
					<dl class="marla-avail__facts">
						<?php if ($owned) { ?>
							<dt>Lab's copy is on</dt>
							<dd><?php foreach ($owned as $plat => $n) { ?><?= marlaGetPlatformBadgeHtml($plat, $theme, $n > 1 ? "×{$n}" : '', true); ?> <?php } ?></dd>
						<?php } ?>
						<?php if ($shelves || $unshelved) { ?>
							<dt><?= count($shelves) > 1 ? 'Shelves' : 'Shelf'; ?></dt>
							<dd><ul class="marla-avail__shelves">
								<?php foreach ($shelves as $label => $status) { ?>
									<li class="marla-loc marla-loc--<?= $status; ?>"><i class="fa fa-map-marker" aria-hidden="true"></i> <?= $e($label); ?></li>
								<?php } ?>
								<?php if ($unshelved && $shelves) { ?><li class="marla-loc"><?= $unshelved; ?> more not yet shelved</li><?php } ?>
								<?php if (!$shelves) { ?><li class="marla-loc">Not yet recorded: ask lab staff</li><?php } ?>
							</ul></dd>
						<?php } ?>
					</dl>
				<?php } ?>
				<?php if ($jump_text) { ?>
					<a class="marla-avail__jump" href="<?= $e($jump_href); ?>"><?= $e($jump_text); ?> <i class="fa fa-arrow-down" aria-hidden="true"></i></a>
				<?php } ?>
			</section>
		</header>

		<div class="marla-detail__body">
			<div class="marla-detail__media">
				<?php
					$viewer = trim((string)$this->getVar('representationViewer'));
					$fallback = null;
					if ($viewer === '') {
						// No art of its own: borrow the cover of a compilation that contains it.
						foreach ($w['packages'] as $pkg) {
							$t_pkg = new ca_occurrences($pkg['id']);
							$rep = $t_pkg->getPrimaryRepresentation(['large'], null, ['checkAccess' => marlaAccessValues($this->request)]);
							if (!empty($rep['tags']['large'])) { $fallback = ['tag' => $rep['tags']['large'], 'pkg' => $pkg]; break; }
						}
					}
				?>
				<?php if ($viewer !== '') { ?>
					<?= $viewer; ?>
					<?= caObjectRepresentationThumbnails($this->request, $this->getVar('representation_id'), $t_item, ['returnAs' => 'bsCols', 'linkTo' => 'basic', 'bsColClasses' => 'smallpadding col-sm-3 col-md-3 col-xs-4']); ?>
				<?php } elseif ($fallback) { ?>
					<figure class="marla-media-fallback">
						<?= $fallback['tag']; ?>
						<figcaption>Cover art from <a href="<?= $e($fallback['pkg']['url']); ?>"><?= $e($fallback['pkg']['name']); ?></a></figcaption>
					</figure>
				<?php } else { ?>
					<div class="marla-media-placeholder"><i class="fa fa-gamepad" aria-hidden="true"></i><span>No cover art recorded</span></div>
				<?php } ?>
			</div>

			<div class="marla-detail__info">
				<?php if ($w['description'] !== '') { ?>
					<section class="marla-detail__section" aria-labelledby="marla-desc">
						<h2 id="marla-desc" class="marla-label">Description</h2>
						<div class="trimText marla-prose"><?= nl2br($e($w['description'])); ?></div>
					</section>
				<?php } ?>

				<h2 class="sr-only">Details</h2>
				<dl class="marla-facts">
					<?php if ($w['packages']) { ?>
						<dt>Part of</dt>
						<dd><?= join(', ', array_map(function ($p) use ($e) { return '<a href="' . $e($p['url']) . '">' . $e($p['name']) . '</a>'; }, $w['packages'])); ?></dd>
					<?php } ?>
					<?php if ($w['platforms']) { ?>
						<dt>Released on</dt>
						<dd class="marla-facts__platforms"><?= marlaGetPlatformIconsHtml(join(';', $w['platforms']), $theme, true); ?> <span><?= $e(join(', ', $w['platforms'])); ?></span></dd>
					<?php } ?>
					<?php if ($w['developers']) { ?>
						<dt><?= count($w['developers']) === 1 ? 'Developer' : 'Developers'; ?></dt>
						<dd><?= $browse_entity($w['developers'], 'developer_facet'); ?></dd>
					<?php } ?>
					<?php if ($w['publishers']) { ?>
						<dt><?= count($w['publishers']) === 1 ? 'Publisher' : 'Publishers'; ?></dt>
						<dd><?= $browse_entity($w['publishers'], 'publisher_facet'); ?></dd>
					<?php } ?>
					<?php if ($w['release_date']) { ?><dt>Released</dt><dd><?= $e($w['release_date']); ?></dd><?php } ?>
					<?php if ($w['edition']) { ?><dt>Edition</dt><dd><?= $e($w['edition']); ?></dd><?php } ?>
					<?php if ($w['region']) { ?><dt>Region</dt><dd><?= $e($w['region']); ?></dd><?php } ?>
					<?php if ($w['authorities']) { ?>
						<dt>Elsewhere</dt>
						<dd><ul class="marla-inline-list">
							<?php foreach ($w['authorities'] as $name => $a) { ?>
								<li><a href="<?= $e($a['url']); ?>" rel="noopener" target="_blank"><?= $e($name); ?><span class="sr-only"> record <?= $e($a['id']); ?> (opens in a new tab)</span></a></li>
							<?php } ?>
						</ul></dd>
					<?php } ?>
					<dt>Catalog ID</dt><dd><code><?= $e($w['idno']); ?></code></dd>
					<?php if ($w['attribution']) { ?>
						<dt>Sources</dt>
						<dd class="marla-facts__small"><?= $e($w['attribution']); ?><?php if ($w['source_url']) { ?> (<a href="<?= $e($w['source_url']); ?>" rel="noopener" target="_blank">source<span class="sr-only">, opens in a new tab</span></a>)<?php } ?></dd>
					<?php } ?>
				</dl>
			</div>
		</div>

		<?php if ($w['packages']) { ?>
			<section id="in-compilations" class="marla-panel" aria-labelledby="marla-in-pkg">
				<h2 id="marla-in-pkg" class="marla-panel__title">Included in</h2>
				<ul class="marla-card-grid"><?php foreach ($w['packages'] as $p) { $related_card($p, 'Compilation'); } ?></ul>
			</section>
		<?php } ?>

		<?php if ($w['contains']) { ?>
			<section class="marla-panel" aria-labelledby="marla-contains">
				<h2 id="marla-contains" class="marla-panel__title">Games in this compilation</h2>
				<ul class="marla-card-grid"><?php foreach ($w['contains'] as $c) { $related_card($c, 'Game'); } ?></ul>
			</section>
		<?php } ?>

		<section id="copies" class="marla-panel" aria-labelledby="marla-copies">
			<div class="marla-panel__head">
				<h2 id="marla-copies" class="marla-panel__title">The lab's copies <span class="marla-count"><?= $copy_count; ?></span></h2>
				<a class="marla-panel__more" href="<?= caNavUrl($this->request, '', 'Browse', 'objects'); ?>">Browse all artifacts</a>
			</div>
			<?php if ($copy_count) { ?>
				<ul class="marla-card-grid marla-card-grid--wide">
					<?php foreach ($copy_groups as $group) { $c = $group[0]; $n = count($group); ?>
						<li class="marla-card marla-copy">
							<?php if ($n === 1) { ?>
								<h3 class="marla-card__title"><a href="<?= $e($c['url']); ?>"><?= $e($c['title']); ?> <span class="marla-idno"><?= $e($c['idno']); ?></span></a></h3>
							<?php } else { ?>
								<h3 class="marla-card__title"><?= $e($c['title']); ?> <span class="marla-copy__n"><?= $n; ?> copies</span></h3>
							<?php } ?>
							<?php if ($c['platforms']) { ?><p class="marla-card__line"><?= marlaGetPlatformBadgeHtml(join(';', $c['platforms']), $theme); ?></p><?php } ?>
							<p class="marla-card__line marla-loc marla-loc--<?= $c['location']['status']; ?>">
								<i class="fa fa-map-marker" aria-hidden="true"></i>
								<?= $c['location']['label'] !== '' ? $e($c['location']['label']) : 'Shelf not yet recorded'; ?>
							</p>
							<?php if ($c['publishers']) { ?><p class="marla-card__line marla-card__muted">Publisher: <?= $e(join(', ', $c['publishers'])); ?></p><?php } ?>
							<?php if ($c['developers'] && !$w['developers']) { ?><p class="marla-card__line marla-card__muted">Developer: <?= $e(join(', ', $c['developers'])); ?></p><?php } ?>
							<?php if ($n === 1 && $c['parts']) { ?>
								<details class="marla-parts-mini">
									<summary><?= count($c['parts']); ?> <?= count($c['parts']) === 1 ? 'part' : 'parts'; ?></summary>
									<ul><?php foreach ($c['parts'] as $part) { ?><li><a href="<?= $e($part['url']); ?>"><?= $e($part['name']); ?></a></li><?php } ?></ul>
								</details>
							<?php } elseif ($n > 1) { ?>
								<p class="marla-copy__label">Accession numbers</p>
								<ul class="marla-copy__idnos">
									<?php foreach ($group as $g) { ?>
										<li><a href="<?= $e($g['url']); ?>" class="marla-idno"><?= $e($g['idno']); ?></a><?php if ($g['parts']) { ?> <span class="marla-card__muted"><?= count($g['parts']); ?> <?= count($g['parts']) === 1 ? 'part' : 'parts'; ?></span><?php } ?></li>
									<?php } ?>
								</ul>
							<?php } ?>
						</li>
					<?php } ?>
				</ul>
			<?php } else { ?>
				<p class="marla-empty">
					<?= $w['via_package'] ? 'The lab holds this game as part of a compilation listed above.' : 'The lab has catalogued this work but does not hold a physical copy yet.'; ?>
				</p>
			<?php } ?>
		</section>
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
