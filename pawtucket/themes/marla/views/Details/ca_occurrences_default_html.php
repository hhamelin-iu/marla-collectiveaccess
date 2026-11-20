<?php
/* ----------------------------------------------------------------------
 * themes/default/views/Details/ca_occurrences_default_html.php : 
 * MARLA Playable Work (ca_occurrences / ROMIndex) Detail View
 * ----------------------------------------------------------------------
 * CollectiveAccess Open-source collections management software
 * ----------------------------------------------------------------------
 */

$t_item = $this->getVar("item");
$vn_occurrence_id = (int)$t_item->get('ca_occurrences.occurrence_id');
$vs_title = $t_item->get('ca_occurrences.preferred_labels.name');
$vs_idno = $t_item->get('ca_occurrences.idno');
$vs_type = $t_item->get('ca_occurrences.type_id', ['convertCodesToDisplayText' => true]);
if ($vs_title) {
	MetaTagManager::setWindowTitle($vs_title . ' | MARLA ROM Collection');
}

$vs_platform = $t_item->get('ca_occurrences.platform', ['convertCodesToDisplayText' => true, 'delimiter' => ', ']);
$vs_release_date = $t_item->get('ca_occurrences.release_date');
$vs_developer = $t_item->get('ca_occurrences.developer');
$vs_publisher = $t_item->get('ca_occurrences.publisher');
$vs_edition = $t_item->get('ca_occurrences.edition_variant');
$vs_region = $t_item->get('ca_occurrences.region_code', ['convertCodesToDisplayText' => true]);
$vs_description = $t_item->get('ca_occurrences.description', ['convertLineBreaks' => false]);

$o_db = $t_item->getDb();

// Fetch linked Work Entities (ca_entities_x_occurrences)
$va_work_developers = [];
$qr_wd = $o_db->query("
	SELECT el.displayname, e.entity_id FROM ca_entities_x_occurrences oxe
	JOIN ca_entities e ON e.entity_id = oxe.entity_id AND e.deleted = 0
	JOIN ca_entity_labels el ON el.entity_id = e.entity_id AND el.is_preferred = 1
	JOIN ca_relationship_types rt ON rt.type_id = oxe.type_id AND rt.type_code IN ('developer', 'creator')
	WHERE oxe.occurrence_id = ?
	ORDER BY el.displayname
", [$vn_occurrence_id]);
while ($qr_wd->nextRow()) {
	$va_work_developers[] = ['id' => (int)$qr_wd->get('entity_id'), 'name' => $qr_wd->get('displayname')];
}
if (!$va_work_developers && $vs_developer) {
	foreach (array_filter(array_map('trim', preg_split('/\s*[,;\/]\s*/', $vs_developer))) as $dname) {
		$va_work_developers[] = ['id' => null, 'name' => $dname];
	}
}

$va_work_publishers = [];
$qr_wp = $o_db->query("
	SELECT el.displayname, e.entity_id FROM ca_entities_x_occurrences oxe
	JOIN ca_entities e ON e.entity_id = oxe.entity_id AND e.deleted = 0
	JOIN ca_entity_labels el ON el.entity_id = e.entity_id AND el.is_preferred = 1
	JOIN ca_relationship_types rt ON rt.type_id = oxe.type_id AND rt.type_code = 'publisher'
	WHERE oxe.occurrence_id = ?
	ORDER BY el.displayname
", [$vn_occurrence_id]);
while ($qr_wp->nextRow()) {
	$va_work_publishers[] = ['id' => (int)$qr_wp->get('entity_id'), 'name' => $qr_wp->get('displayname')];
}
if (!$va_work_publishers && $vs_publisher) {
	foreach (array_filter(array_map('trim', preg_split('/\s*[,;\/]\s*/', $vs_publisher))) as $pname) {
		$va_work_publishers[] = ['id' => null, 'name' => $pname];
	}
}

// External Authorities & Attribution
$vs_igdb = $t_item->get('ca_occurrences.igdb_id');
$vs_steamgrid = $t_item->get('ca_occurrences.steamgriddb_id');
$vs_moby = $t_item->get('ca_occurrences.mobygames_id');
$vs_wikidata = $t_item->get('ca_occurrences.wikidata_id');
$vs_attribution = $t_item->get('ca_occurrences.attribution_note');
$vs_source_url = $t_item->get('ca_occurrences.source_url');

// Year extraction
$vs_year = "";
if ($vs_release_date && preg_match('/\b(19\d\d|20\d\d)\b/', $vs_release_date, $va_m)) {
	$vs_year = $va_m[1];
}

// Breadcrumb & Browse URL
$vs_browse_url = caNavUrl($this->request, '', 'Browse', 'occurrences');

// Fetch contained playable works if this is a software_package compilation (ca_occurrences_x_occurrences)
$va_contained_works = [];
$qr_cw = $o_db->query("
	SELECT o.occurrence_id, o.idno, l.name, li.idno as type_idno
	FROM ca_occurrences_x_occurrences oxo
	JOIN ca_occurrences o ON o.occurrence_id = oxo.occurrence_right_id AND o.deleted = 0
	JOIN ca_list_items li ON li.item_id = o.type_id
	JOIN ca_occurrence_labels l ON l.occurrence_id = o.occurrence_id AND l.is_preferred = 1
	JOIN ca_relationship_types rt ON rt.type_id = oxo.type_id AND rt.type_code = 'package_contains_work'
	WHERE oxo.occurrence_left_id = ?
	ORDER BY oxo.rank, l.name
", [$vn_occurrence_id]);
while ($qr_cw->nextRow()) {
	$vn_cw_id = (int)$qr_cw->get('occurrence_id');
	$t_cw = new ca_occurrences($vn_cw_id);
	$va_contained_works[] = [
		'id' => $vn_cw_id,
		'idno' => $qr_cw->get('idno'),
		'name' => $qr_cw->get('name'),
		'platform' => $t_cw->get('ca_occurrences.platform', ['convertCodesToDisplayText' => true, 'delimiter' => ', ']),
		'release_date' => $t_cw->get('ca_occurrences.release_date'),
		'developer' => $t_cw->get('ca_occurrences.developer'),
		'url' => caDetailUrl($this->request, 'ca_occurrences', $vn_cw_id),
	];
}

// Fetch parent package(s) if this playable work is contained in a software_package compilation
$va_parent_packages = [];
$qr_pp = $o_db->query("
	SELECT o.occurrence_id, o.idno, l.name, li.idno as type_idno
	FROM ca_occurrences_x_occurrences oxo
	JOIN ca_occurrences o ON o.occurrence_id = oxo.occurrence_left_id AND o.deleted = 0
	JOIN ca_list_items li ON li.item_id = o.type_id
	JOIN ca_occurrence_labels l ON l.occurrence_id = o.occurrence_id AND l.is_preferred = 1
	JOIN ca_relationship_types rt ON rt.type_id = oxo.type_id AND rt.type_code = 'package_contains_work'
	WHERE oxo.occurrence_right_id = ?
	ORDER BY oxo.rank, l.name
", [$vn_occurrence_id]);
while ($qr_pp->nextRow()) {
	$vn_pp_id = (int)$qr_pp->get('occurrence_id');
	$t_pp = new ca_occurrences($vn_pp_id);
	$va_pp_obj_ids = array_values(array_unique(array_filter($t_pp->get('ca_objects.object_id', ['returnAsArray' => true]) ?: [])));
	$vb_pp_floor = false;
	$vb_pp_storage = false;
	$va_pp_owned_plats = [];
	foreach ($va_pp_obj_ids as $vn_pp_oid) {
		$t_po = new ca_objects((int)$vn_pp_oid);
		if (!$t_po->getPrimaryKey() || (int)$t_po->get('deleted') === 1) { continue; }
		list($vs_pst) = marlaFloorStatus($t_po->get('ca_storage_locations.idno', ['delimiter' => ', ']));
		if ($vs_pst === 'floor') { $vb_pp_floor = true; }
		elseif ($vs_pst === 'storage') { $vb_pp_storage = true; }
		foreach (preg_split('/[;,]\s*/', (string)$t_po->get('ca_objects.platform', ['convertCodesToDisplayText' => true, 'delimiter' => ', '])) as $vs_ptok) {
			$vs_ptok = trim($vs_ptok);
			if ($vs_ptok && !in_array(strtolower($vs_ptok), ['none', 'n/a', 'print', 'multi-platform', 'multi platform'])) {
				$va_pp_owned_plats[$vs_ptok] = true;
			}
		}
	}
	$va_parent_packages[] = [
		'id' => $vn_pp_id,
		'idno' => $qr_pp->get('idno'),
		'name' => $qr_pp->get('name'),
		'platform' => $t_pp->get('ca_occurrences.platform', ['convertCodesToDisplayText' => true, 'delimiter' => ', ']),
		'developer' => $t_pp->get('ca_occurrences.developer'),
		'release_date' => $t_pp->get('ca_occurrences.release_date'),
		'copy_count' => count($va_pp_obj_ids),
		'has_floor' => $vb_pp_floor,
		'has_storage' => $vb_pp_storage,
		'owned_platforms' => array_keys($va_pp_owned_plats),
		'url' => caDetailUrl($this->request, 'ca_occurrences', $vn_pp_id),
	];
}

// Fetch linked physical artifacts (ca_objects) with Parent Rollup & Deduplication
$va_raw_object_ids = $t_item->get('ca_objects.object_id', ['returnAsArray' => true]) ?: [];
$va_parent_map = [];

foreach ($va_raw_object_ids as $vn_raw_id) {
	$t_raw = new ca_objects($vn_raw_id);
	if (!$t_raw->getPrimaryKey()) { continue; }
	$vn_parent_id = (int)$t_raw->get('ca_objects.parent_id');
	if ($vn_parent_id > 0) {
		$va_parent_map[$vn_parent_id] = true;
	} else {
		$va_parent_map[$vn_raw_id] = true;
	}
}
$va_object_ids = array_keys($va_parent_map);
$va_physical_artifacts = [];

if (is_array($va_object_ids) && count($va_object_ids) > 0) {
	foreach ($va_object_ids as $vn_obj_id) {
		$t_obj = new ca_objects($vn_obj_id);
		if (!$t_obj->getPrimaryKey()) { continue; }

		$va_children = $t_obj->getHierarchyChildren();
		$va_components_summary = [];
		if (is_array($va_children) && count($va_children) > 0) {
			foreach ($va_children as $child) {
				$t_child = new ca_objects($child['object_id']);
				$child_name = $t_child->get('ca_objects.preferred_labels.name');
				if (preg_match('/^\[.*?\]\s*(.*)$/', $child_name, $m)) {
					$child_name = trim($m[1]);
				}
				$va_components_summary[] = [
					'idno' => $t_child->get('ca_objects.idno'),
					'name' => $child_name,
					'part_type' => $t_child->get('ca_objects.part_type', ['convertCodesToDisplayText' => true]),
					'url' => caDetailUrl($this->request, 'ca_objects', $child['object_id']),
				];
			}
		}

		$va_copy_publishers = [];
		$qr_cp = $o_db->query("
			SELECT el.displayname FROM ca_objects_x_entities oxe
			JOIN ca_entities e ON e.entity_id = oxe.entity_id AND e.deleted = 0
			JOIN ca_entity_labels el ON el.entity_id = e.entity_id AND el.is_preferred = 1
			JOIN ca_relationship_types rt ON rt.type_id = oxe.type_id AND rt.type_code = 'publisher'
			WHERE oxe.object_id = ? ORDER BY el.displayname", [$vn_obj_id]);
		while ($qr_cp->nextRow()) { $va_copy_publishers[] = $qr_cp->get('displayname'); }

		$va_copy_developers = [];
		$qr_cd = $o_db->query("
			SELECT el.displayname FROM ca_objects_x_entities oxe
			JOIN ca_entities e ON e.entity_id = oxe.entity_id AND e.deleted = 0
			JOIN ca_entity_labels el ON el.entity_id = e.entity_id AND el.is_preferred = 1
			JOIN ca_relationship_types rt ON rt.type_id = oxe.type_id AND rt.type_code = 'developer'
			WHERE oxe.object_id = ? ORDER BY el.displayname", [$vn_obj_id]);
		while ($qr_cd->nextRow()) { $va_copy_developers[] = $qr_cd->get('displayname'); }

		$va_physical_artifacts[] = [
			'object_id' => $vn_obj_id,
			'idno' => $t_obj->get('ca_objects.idno'),
			'title' => $t_obj->get('ca_objects.preferred_labels.name'),
			'type' => $t_obj->get('ca_objects.type_id', ['convertCodesToDisplayText' => true]),
			'platform' => $t_obj->get('ca_objects.platform', ['convertCodesToDisplayText' => true, 'delimiter' => ', ']),
			'publishers' => $va_copy_publishers,
			'developers' => $va_copy_developers,
			'storage_location' => $t_obj->get('ca_storage_locations.preferred_labels', ['delimiter' => ' ➔ ']),
			'location_idno' => $t_obj->get('ca_storage_locations.idno', ['delimiter' => ', ']),
			'type_code' => $t_obj->getTypeCode(),
			'condition_grade' => $t_obj->get('ca_objects.condition_grade', ['convertCodesToDisplayText' => true]),
			'tagged_flag' => $t_obj->get('ca_objects.tagged_flag', ['convertCodesToDisplayText' => true]),
			'tag_status' => $t_obj->get('ca_objects.tag_status', ['convertCodesToDisplayText' => true]),
			'url' => caDetailUrl($this->request, 'ca_objects', $vn_obj_id),
			'components' => $va_components_summary,
		];
	}
}

// Calculate distinct owned platforms from linked physical artifacts
$va_owned_platforms = [];
if (is_array($va_physical_artifacts)) {
	foreach ($va_physical_artifacts as $art) {
		if (!empty($art['platform'])) {
			$va_tokens = preg_split('/[;,]\s*/', $art['platform']);
			foreach ($va_tokens as $vs_token) {
				$vs_tok = trim($vs_token);
				if ($vs_tok && !in_array(strtolower($vs_tok), ['none', 'n/a', 'print', 'multi-platform', 'multi platform'])) {
					$va_owned_platforms[$vs_tok] = ($va_owned_platforms[$vs_tok] ?? 0) + 1;
				}
			}
		}
	}
}

// Fetch Software Builds & Digital Preservation Data (ROMIndex)
$va_child_builds = [];
$o_db = $t_item->getDb();
$qr_b = $o_db->query("SELECT occurrence_id FROM ca_occurrences WHERE parent_id = ? AND deleted = 0", [$vn_occurrence_id]);
while ($qr_b->nextRow()) {
	$vn_bid = (int)$qr_b->get('occurrence_id');
	$t_b = new ca_occurrences($vn_bid);
	$va_child_builds[] = [
		'id' => $vn_bid,
		'idno' => $t_b->get('ca_occurrences.idno'),
		'title' => $t_b->get('ca_occurrences.preferred_labels.name'),
		'platform' => $t_b->get('ca_occurrences.platform', ['convertCodesToDisplayText' => true]),
		'version' => $t_b->get('ca_occurrences.edition_variant'),
		'md5' => $t_b->get('ca_occurrences.rom_md5'),
		'crc32' => $t_b->get('ca_occurrences.rom_crc32'),
		'installed' => in_array(strtolower((string)$t_b->get('ca_occurrences.rom_installed_flag')), ['1', 'yes', 'y', 'true']),
		'flashcart_path' => $t_b->get('ca_occurrences.flashcart_path'),
	];
}

$vs_work_md5 = $t_item->get('ca_occurrences.rom_md5');
$vs_work_crc32 = $t_item->get('ca_occurrences.rom_crc32');
$vs_work_installed = in_array(strtolower((string)$t_item->get('ca_occurrences.rom_installed_flag')), ['1', 'yes', 'y', 'true']);
$vs_work_flashcart = $t_item->get('ca_occurrences.flashcart_path');

if (count($va_child_builds) === 0 && ($vs_work_md5 || $vs_work_crc32 || $vs_work_installed || $vs_work_flashcart)) {
	$va_child_builds[] = [
		'id' => $vn_occurrence_id,
		'idno' => $vs_idno,
		'title' => $vs_edition ? $vs_title . ' (' . $vs_edition . ')' : $vs_title . ' (Canonical Build)',
		'platform' => $vs_platform,
		'version' => $vs_edition ?: 'Canonical Release',
		'md5' => $vs_work_md5,
		'crc32' => $vs_work_crc32,
		'installed' => $vs_work_installed,
		'flashcart_path' => $vs_work_flashcart,
	];
}

// Badge logic: Software Package vs Playable Work vs Publication/Merch
$vb_all_publications = count($va_physical_artifacts) > 0;
foreach ($va_physical_artifacts as $art) {
	if (!in_array($art['type_code'], ['publication_text', 'promotional_merch'])) { $vb_all_publications = false; }
}

$vs_type_code = $t_item->getTypeCode();
if ($vs_type_code === 'software_package') {
	$vs_work_badge = 'Software Package / Compilation';
	$vs_badge_color = '#7c3aed';
} elseif ($vb_all_publications) {
	$vs_work_badge = 'Work';
	$vs_badge_color = '#475569';
} else {
	$vs_work_badge = 'Playable Work';
	$vs_badge_color = '#2b547e';
}
$vs_prev_url = $this->getVar('previousURL');
$vn_prev_id = (int)$this->getVar('previousID');
$vs_next_url = $this->getVar('nextURL');
$vn_next_id = (int)$this->getVar('nextID');

$vs_prev_title = '';
if ($vn_prev_id > 0) {
	$t_prev = new ca_occurrences($vn_prev_id);
	$vs_prev_title = $t_prev->get('ca_occurrences.preferred_labels.name');
}
$vs_next_title = '';
if ($vn_next_id > 0) {
	$t_next = new ca_occurrences($vn_next_id);
	$vs_next_title = $t_next->get('ca_occurrences.preferred_labels.name');
}
?>

<div class="row marla-detail-row">
	<?php if (($vn_prev_id > 0 && $vs_prev_url) || ($vn_next_id > 0 && $vs_next_url)) { ?>
	<div class='col-xs-12 marla-nav-round-mobile'>
		<?php if ($vn_prev_id > 0 && $vs_prev_url) { ?>
			<a href="<?= $vs_prev_url; ?>" class="marla-nav-round-btn marla-nav-round-btn--sm" title="Previous<?= $vs_prev_title ? ': ' . htmlspecialchars($vs_prev_title) : ''; ?>" aria-label="Previous<?= $vs_prev_title ? ': ' . htmlspecialchars($vs_prev_title) : ''; ?>">
				<i class="fa fa-chevron-left" aria-hidden="true"></i>
			</a>
		<?php } else { ?>
			<span></span>
		<?php } ?>
		<?php if ($vn_next_id > 0 && $vs_next_url) { ?>
			<a href="<?= $vs_next_url; ?>" class="marla-nav-round-btn marla-nav-round-btn--sm" title="Next<?= $vs_next_title ? ': ' . htmlspecialchars($vs_next_title) : ''; ?>" aria-label="Next<?= $vs_next_title ? ': ' . htmlspecialchars($vs_next_title) : ''; ?>">
				<i class="fa fa-chevron-right" aria-hidden="true"></i>
			</a>
		<?php } ?>
	</div>
	<?php } ?>

	<div class='navLeftRight col-xs-1 col-sm-1 col-md-1 col-lg-1'>
		<?php if ($vn_prev_id > 0 && $vs_prev_url) { ?>
		<div class="marla-nav-round-wrap marla-nav-round-wrap--left">
			<a href="<?= $vs_prev_url; ?>" class="marla-nav-round-btn" title="Previous<?= $vs_prev_title ? ': ' . htmlspecialchars($vs_prev_title) : ''; ?>" aria-label="Previous<?= $vs_prev_title ? ': ' . htmlspecialchars($vs_prev_title) : ''; ?>">
				<i class="fa fa-chevron-left" aria-hidden="true"></i>
			</a>
		</div>
		<?php } ?>
	</div><!-- end col -->

	<div class='col-xs-12 col-sm-10 col-md-10 col-lg-10'>
		<div class="marla-work-detail-container" style="max-width: 1240px; margin: 0 auto;">

	<!-- Main Work Header -->
	<div class="marla-work-header" style="border-bottom: 2px solid #990000; padding-bottom: 1rem; margin-bottom: 1.75rem;">
		<div>
			<div style="display: flex; align-items: center; gap: 8px; margin-bottom: 6px;">
				<span class="rvt-badge rvt-badge--info" style="background-color: <?= $vs_badge_color; ?>; color: #fff; font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.5px; font-weight: 700;">
					<?= $vs_work_badge; ?>
				</span>
				<?php if ($vs_idno) { ?>
					<span style="font-family: monospace; font-size: 0.85rem; font-weight: 700; color: #555; background: #eef2f5; padding: 2px 8px; border-radius: 3px;">
						Identifier: <?= htmlspecialchars($vs_idno); ?>
					</span>
				<?php } ?>
			</div>
			<h1 style="font-size: 2rem; font-weight: 800; color: #111; margin: 0 0 0.25rem 0; line-height: 1.2;">
				<?= htmlspecialchars($vs_title); ?>
			</h1>
			<div style="font-size: 1rem; color: #555; display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin-top: 4px;">
				<?php if ($vs_year) { ?>
					<span><i class="fa fa-calendar" style="color: #666;"></i> <strong>Date Issued:</strong> <?= htmlspecialchars($vs_year); ?></span>
				<?php } ?>
				<?php if (!empty($va_work_developers)) { ?>
					<span>&bull;</span>
					<span><i class="fa fa-code" style="color: #666;"></i> <strong>Creator:</strong> <?= htmlspecialchars(join(', ', array_column($va_work_developers, 'name'))); ?></span>
				<?php } elseif ($vs_developer) { ?>
					<span>&bull;</span>
					<span><i class="fa fa-code" style="color: #666;"></i> <strong>Creator:</strong> <?= htmlspecialchars($vs_developer); ?></span>
				<?php } ?>
			</div>
			<?php
				// Single-line availability summary rolled up across direct physical copies (or parent compilations)
				$vn_copy_count = count($va_physical_artifacts);
				$vb_has_floor = false;
				$vb_has_storage = false;
				foreach ($va_physical_artifacts as $art) {
					list($vs_st) = marlaFloorStatus($art['location_idno']);
					if ($vs_st === 'floor') { $vb_has_floor = true; }
					elseif ($vs_st === 'storage') { $vb_has_storage = true; }
				}

				$va_owned_packages = array_values(array_filter($va_parent_packages, function ($p) { return ($p['copy_count'] ?? 0) > 0; }));
				$vb_via_compilation = ($vn_copy_count === 0 && count($va_owned_packages) > 0);
				$vs_jump_href = '#physical-artifacts';
				$vs_jump_label = '';

				if ($vb_via_compilation) {
					$vb_pkg_floor = false;
					$vb_pkg_storage = false;
					$va_pkg_plats = [];
					foreach ($va_owned_packages as $op) {
						if (!empty($op['has_floor'])) { $vb_pkg_floor = true; }
						if (!empty($op['has_storage'])) { $vb_pkg_storage = true; }
						foreach (($op['owned_platforms'] ?? []) as $pl) { $va_pkg_plats[$pl] = true; }
					}
					if ($vb_pkg_floor) {
						$vs_avail_mod = 'floor';
						$vs_avail_icon = 'fa-check-circle';
						$vs_avail_text = 'Available in the MARLA Lab (IT 420) via compilation';
					} elseif ($vb_pkg_storage) {
						$vs_avail_mod = 'storage';
						$vs_avail_icon = 'fa-archive';
						$vs_avail_text = 'In archive storage via compilation: ask lab staff to retrieve';
					} else {
						$vs_avail_mod = 'unknown';
						$vs_avail_icon = 'fa-cubes';
						$vs_avail_text = 'In MARLA collection via compilation';
					}
					if (count($va_owned_packages) === 1) {
						$vs_jump_href = $va_owned_packages[0]['url'];
						$vs_jump_label = 'Included in ' . $va_owned_packages[0]['name'];
					} else {
						$vs_jump_href = '#related-compilations';
						$vs_jump_label = 'Included in ' . count($va_owned_packages) . ' compilations';
					}
					if (count($va_pkg_plats) > 0) {
						$vs_jump_label .= ' (' . join(', ', array_keys($va_pkg_plats)) . ')';
					}
				} elseif ($vn_copy_count === 0) {
					$vs_avail_mod = 'none';
					$vs_avail_icon = 'fa-info-circle';
					$vs_avail_text = 'No physical copy in the MARLA Lab collection yet';
				} elseif ($vb_has_floor) {
					$vs_avail_mod = 'floor';
					$vs_avail_icon = 'fa-check-circle';
					$vs_avail_text = 'Available in the MARLA Lab (IT 420)';
				} elseif ($vb_has_storage) {
					$vs_avail_mod = 'storage';
					$vs_avail_icon = 'fa-archive';
					$vs_avail_text = 'In archive storage: ask lab staff to retrieve';
				} else {
					$vs_avail_mod = 'unknown';
					$vs_avail_icon = 'fa-map-marker';
					$vs_avail_text = 'In MARLA collection: location not yet recorded';
				}

				if (!$vb_via_compilation && $vn_copy_count > 0) {
					$vs_jump_label = $vn_copy_count . ($vn_copy_count === 1 ? ' copy' : ' copies');
					if (count($va_owned_platforms) > 0) {
						$vs_jump_label .= ' (' . join(', ', array_keys($va_owned_platforms)) . ')';
					}
				}
			?>
			<div class="marla-inlab marla-inlab--<?= $vs_avail_mod; ?>" role="region" aria-label="Availability in the MARLA Lab">
				<span class="marla-inlab__status">
					<i class="fa <?= $vs_avail_icon; ?>" aria-hidden="true"></i>
					<span><?= htmlspecialchars($vs_avail_text); ?></span>
				</span>
				<?php if ($vs_jump_label !== '') { ?>
					<a class="marla-inlab__jump" href="<?= htmlspecialchars($vs_jump_href); ?>">
						<?= htmlspecialchars($vs_jump_label); ?> <i class="fa <?= ($vb_via_compilation && count($va_owned_packages) === 1) ? 'fa-arrow-right' : 'fa-arrow-down'; ?>" aria-hidden="true"></i>
					</a>
				<?php } ?>
			</div>
		</div>
	</div>

	<!-- Two-Column Layout: Media + Metadata -->
	<div class="row">
		<!-- Left Column: Representation Viewer / Artwork -->
		<div class="col-xs-12 col-md-5 col-lg-5" style="margin-bottom: 1.5rem;">
			<?php
				$vs_rep_viewer = trim((string)$this->getVar('representationViewer'));
				$vs_rep_thumbs = trim((string)caObjectRepresentationThumbnails($this->request, $this->getVar("representation_id"), $t_item, array("returnAs" => "bsCols", "linkTo" => "basic", "bsColClasses" => "smallpadding col-sm-3 col-md-3 col-xs-4")));
				$va_fallback_cover = null;
				if ($vs_rep_viewer === '' && count($va_parent_packages) > 0) {
					$va_access_vals = caGetUserAccessValues($this->request);
					foreach ($va_parent_packages as $pkg) {
						$t_pkg_media = new ca_occurrences((int)$pkg['id']);
						$vs_pkg_img = $t_pkg_media->getPrimaryRepresentation(['large'], null, ['checkAccess' => $va_access_vals]);
						if (is_array($vs_pkg_img) && !empty($vs_pkg_img['tags']['large'])) {
							$va_fallback_cover = [
								'tag' => $vs_pkg_img['tags']['large'],
								'name' => $pkg['name'],
								'url' => $pkg['url'],
							];
							break;
						}
					}
				}
			?>
			<div class="marla-media-box" style="background: #ffffff; border: 1px solid #e0e0e0; border-radius: 6px; padding: 12px; box-shadow: 0 2px 6px rgba(0,0,0,0.06);">
				<?php if ($vs_rep_viewer !== '') { ?>
					<?= $vs_rep_viewer; ?>
					<?php if ($vs_rep_thumbs !== '') { ?>
						<div style="margin-top: 10px;">
							<?= $vs_rep_thumbs; ?>
						</div>
					<?php } ?>
				<?php } elseif ($va_fallback_cover) { ?>
					<div class="marla-media-fallback">
						<a href="<?= htmlspecialchars($va_fallback_cover['url']); ?>" title="View compilation: <?= htmlspecialchars($va_fallback_cover['name']); ?>">
							<?= $va_fallback_cover['tag']; ?>
						</a>
						<div class="marla-media-fallback__caption">
							<i class="fa fa-cubes" aria-hidden="true"></i>
							Cover art from <a href="<?= htmlspecialchars($va_fallback_cover['url']); ?>"><?= htmlspecialchars($va_fallback_cover['name']); ?></a>
						</div>
					</div>
				<?php } else { ?>
					<div class="marla-media-placeholder" aria-label="No cover artwork available">
						<i class="fa fa-gamepad" aria-hidden="true"></i>
						<span>No cover artwork recorded</span>
					</div>
				<?php } ?>
			</div>
		</div>

		<!-- Right Column: Description & Metadata Table -->
		<div class="col-xs-12 col-md-7 col-lg-7">
			<div style="background: #ffffff; border: 1px solid #e0e0e0; border-radius: 6px; padding: 1.5rem; box-shadow: 0 2px 6px rgba(0,0,0,0.06); margin-bottom: 1.5rem;">
				<!-- Description -->
				<?php if ($vs_description) { ?>
					<div style="margin-bottom: 1.5rem;">
						<label style="font-weight: 700; text-transform: uppercase; font-size: 0.85rem; letter-spacing: 0.5px; color: #555; display: block; margin-bottom: 0.5rem;">
							Description
						</label>
						<?php
							$vs_clean_desc = preg_replace('/<br\s*\/?>/i', "\n", (string)$vs_description);
							$vs_clean_desc = preg_replace('/<\/?p\s*\/?>/i', "\n\n", $vs_clean_desc);
							$vs_clean_desc = strip_tags($vs_clean_desc);
							$vs_clean_desc = preg_replace("/\n{3,}/", "\n\n", trim($vs_clean_desc));
						?>
						<div class="trimText" style="line-height: 1.6; color: #333; font-size: 0.95rem;">
							<?= nl2br(htmlspecialchars($vs_clean_desc, ENT_QUOTES, 'UTF-8')); ?>
						</div>
					</div>
				<?php } ?>

				<!-- Metadata Key-Value List -->
				<div class="marla-meta-table" style="font-size: 0.925rem;">
					<?php if (count($va_parent_packages) > 0) { ?>
					<div style="display: flex; padding: 0.5rem 0; border-bottom: 1px solid #f0f0f0; align-items: flex-start;">
						<div style="width: 140px; font-weight: 600; color: #555; padding-top: 2px;">Part of</div>
						<div style="flex-grow: 1; color: #111;">
							<div style="display: flex; flex-wrap: wrap; gap: 6px; align-items: center;">
								<?php foreach ($va_parent_packages as $pkg) { ?>
									<a href="<?= $pkg['url']; ?>" style="display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border-radius: 999px; background: #fdf4ff; color: #7c3aed; font-weight: 600; text-decoration: none; border: 1px solid #d8b4fe; font-size: 0.8rem; line-height: 1.3;">
										<i class="fa fa-cubes" aria-hidden="true"></i> <?= htmlspecialchars($pkg['name']); ?>
									</a>
								<?php } ?>
							</div>
						</div>
					</div>
					<?php } ?>
					<?php if ($vs_platform) { ?>
					<div style="display: flex; padding: 0.5rem 0; border-bottom: 1px solid #f0f0f0; align-items: flex-start;">
						<div style="width: 140px; font-weight: 600; color: #555; padding-top: 3px;">Released Platforms</div>
						<div style="flex-grow: 1; color: #111;">
							<div class="marla-detail-platforms" style="display: flex; flex-wrap: wrap; gap: 6px; align-items: center; margin-bottom: 4px;">
								<?= marlaGetPlatformIconsHtml($vs_platform, $this->request->getThemeUrlPath()); ?>
							</div>
							<div style="font-size: 0.875rem; color: #444; line-height: 1.4;"><?= htmlspecialchars($vs_platform); ?></div>
						</div>
					</div>
					<?php } ?>

					<?php if (!empty($va_work_developers)) { ?>
					<div style="display: flex; padding: 0.45rem 0; border-bottom: 1px solid #f0f0f0;">
						<div style="width: 140px; font-weight: 600; color: #555;">Creator(s)</div>
						<div style="flex-grow: 1; color: #111;">
							<?php
								$dev_htmls = [];
								foreach ($va_work_developers as $d) {
									$dev_htmls[] = $d['id'] ? '<a href="' . caNavUrl($this->request, '', 'Browse', 'occurrences', ['facet' => 'developer_facet', 'id' => (int)$d['id']]) . '" style="color: #006298; text-decoration: none; font-weight: 500;">' . htmlspecialchars($d['name']) . '</a>' : htmlspecialchars($d['name']);
								}
								echo join(', ', $dev_htmls);
							?>
						</div>
					</div>
					<?php } elseif ($vs_developer) { ?>
					<div style="display: flex; padding: 0.45rem 0; border-bottom: 1px solid #f0f0f0;">
						<div style="width: 140px; font-weight: 600; color: #555;">Creator</div>
						<div style="flex-grow: 1; color: #111;"><?= htmlspecialchars($vs_developer); ?></div>
					</div>
					<?php } ?>

					<?php if (!empty($va_work_publishers)) { ?>
					<div style="display: flex; padding: 0.45rem 0; border-bottom: 1px solid #f0f0f0;">
						<div style="width: 140px; font-weight: 600; color: #555;">Publisher(s)</div>
						<div style="flex-grow: 1; color: #111;">
							<?php
								$pub_htmls = [];
								foreach ($va_work_publishers as $p) {
									$pub_htmls[] = $p['id'] ? '<a href="' . caNavUrl($this->request, '', 'Browse', 'occurrences', ['facet' => 'publisher_facet', 'id' => (int)$p['id']]) . '" style="color: #006298; text-decoration: none; font-weight: 500;">' . htmlspecialchars($p['name']) . '</a>' : htmlspecialchars($p['name']);
								}
								echo join(', ', $pub_htmls);
							?>
						</div>
					</div>
					<?php } elseif ($vs_publisher) { ?>
					<div style="display: flex; padding: 0.45rem 0; border-bottom: 1px solid #f0f0f0;">
						<div style="width: 140px; font-weight: 600; color: #555;">Publisher</div>
						<div style="flex-grow: 1; color: #111;"><?= htmlspecialchars($vs_publisher); ?></div>
					</div>
					<?php } ?>

					<?php if ($vs_release_date) { ?>
					<div style="display: flex; padding: 0.45rem 0; border-bottom: 1px solid #f0f0f0;">
						<div style="width: 140px; font-weight: 600; color: #555;">Date Issued</div>
						<div style="flex-grow: 1; color: #111;"><?= htmlspecialchars($vs_release_date); ?></div>
					</div>
					<?php } ?>

					<?php if ($vs_edition) { ?>
					<div style="display: flex; padding: 0.45rem 0; border-bottom: 1px solid #f0f0f0;">
						<div style="width: 140px; font-weight: 600; color: #555;">Edition / Variant</div>
						<div style="flex-grow: 1; color: #111;"><?= htmlspecialchars($vs_edition); ?></div>
					</div>
					<?php } ?>

					<?php if ($vs_region) { ?>
					<div style="display: flex; padding: 0.45rem 0; border-bottom: 1px solid #f0f0f0;">
						<div style="width: 140px; font-weight: 600; color: #555;">Region</div>
						<div style="flex-grow: 1; color: #111;"><?= htmlspecialchars($vs_region); ?></div>
					</div>
					<?php } ?>

					<!-- External Authority IDs -->
					<?php
					$va_auth_links = [];
					if ($vs_igdb) {
						$va_auth_links[] = "<a href='https://www.igdb.com/games/{$vs_igdb}' target='_blank' rel='noopener' class='rvt-badge' style='background:#5856d6; color:#fff; text-decoration:none;'>IGDB #{$vs_igdb} <i class='fa fa-external-link'></i></a>";
					}
					if ($vs_steamgrid) {
						$va_auth_links[] = "<a href='https://www.steamgriddb.com/game/{$vs_steamgrid}' target='_blank' rel='noopener' class='rvt-badge' style='background:#1b2838; color:#fff; text-decoration:none;'>SteamGridDB #{$vs_steamgrid} <i class='fa fa-external-link'></i></a>";
					}
					if ($vs_moby) {
						$va_auth_links[] = "<a href='https://www.mobygames.com/game/{$vs_moby}' target='_blank' rel='noopener' class='rvt-badge' style='background:#006298; color:#fff; text-decoration:none;'>MobyGames #{$vs_moby} <i class='fa fa-external-link'></i></a>";
					}
					if ($vs_wikidata) {
						$va_auth_links[] = "<a href='https://www.wikidata.org/wiki/{$vs_wikidata}' target='_blank' rel='noopener' class='rvt-badge' style='background:#339966; color:#fff; text-decoration:none;'>Wikidata {$vs_wikidata} <i class='fa fa-external-link'></i></a>";
					}
					?>
					<?php if (count($va_auth_links) > 0) { ?>
					<div style="display: flex; padding: 0.45rem 0; border-bottom: 1px solid #f0f0f0; align-items: center;">
						<div style="width: 140px; font-weight: 600; color: #555;">Identifiers</div>
						<div style="flex-grow: 1; display: flex; flex-wrap: wrap; gap: 6px;">
							<?= implode(' ', $va_auth_links); ?>
						</div>
					</div>
					<?php } ?>

					<?php if ($vs_attribution) { ?>
					<div style="display: flex; padding: 0.45rem 0; font-size: 0.85rem; color: #666;">
						<div style="width: 140px; font-weight: 600; color: #555;">Source / Attribution</div>
						<div style="flex-grow: 1;">
							<?= htmlspecialchars($vs_attribution); ?>
							<?php if ($vs_source_url) { ?>
								(<a href="<?= htmlspecialchars($vs_source_url); ?>" target="_blank" rel="noopener">Source Link <i class="fa fa-external-link"></i></a>)
							<?php } ?>
						</div>
					</div>
					<?php } ?>
				</div>
			</div>
		</div>
	</div>

	<?php
	$vb_has_related = (
		(isset($va_parent_packages) && count($va_parent_packages) > 0) ||
		(isset($va_contained_works) && count($va_contained_works) > 0)
	);
	if ($vb_has_related) {
	?>
	<!-- Full-Width Section: Related -->
	<style>
		/* Centered platform icons in Related cards and detail views */
		.marla-detail-platforms .bResultItemPlatforms,
		.marla-meta-table .bResultItemPlatforms {
			border-top: none !important;
			padding-top: 0 !important;
			margin: 0 !important;
			display: inline-flex !important;
			align-items: center !important;
			gap: 5px !important;
			line-height: 1 !important;
		}
		.marla-detail-platforms .platform-icon-wrapper,
		.marla-meta-table .platform-icon-wrapper {
			display: inline-flex !important;
			align-items: center !important;
			justify-content: center !important;
			padding: 0 !important;
			margin: 0 !important;
			line-height: 1 !important;
			height: 16px !important;
		}
		.marla-detail-platforms .platform-icon,
		.marla-meta-table .platform-icon {
			display: block !important;
			height: 15px !important;
			width: auto !important;
			max-height: 15px !important;
			max-width: 22px !important;
			margin: 0 !important;
			vertical-align: middle !important;
		}
	</style>
	<div class="row" id="related-compilations" style="margin-top: 1.5rem;">
		<div class="col-xs-12">
			<div style="background: #ffffff; border: 1px solid #d4dbe0; border-radius: 8px; overflow: hidden; box-shadow: 0 2px 8px rgba(0,0,0,0.05);">
				<div style="background: #f8fafc; border-bottom: 1px solid #e2e8f0; padding: 1rem 1.5rem; display: flex; justify-content: space-between; align-items: center;">
					<h2 style="font-size: 1.2rem; font-weight: 800; color: #1e293b; margin: 0; display: flex; align-items: center; gap: 8px;">
						<i class="fa fa-link" style="color: #4f46e5;"></i> Related
					</h2>
				</div>

				<div style="padding: 1.5rem;">
					<?php if (count($va_parent_packages) > 0) { ?>
					<div>
						<div style="font-size: 0.85rem; font-weight: 700; color: #475569; text-transform: uppercase; letter-spacing: 0.5px; margin: 0 0 12px 0; display: flex; align-items: center; gap: 8px;">
							<i class="fa fa-cubes" style="color: #6366f1;"></i> Compilations &amp; Bundles
							<span class="rvt-badge" style="font-size: 0.7rem; background: #6366f1; color: #fff; font-weight: 700;">
								<?= count($va_parent_packages); ?>
							</span>
						</div>
						<div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(290px, 1fr)); gap: 14px;">
							<?php foreach ($va_parent_packages as $pkg) { ?>
								<div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 6px; padding: 14px 16px; display: flex; flex-direction: column; justify-content: space-between; box-shadow: 0 1px 3px rgba(0,0,0,0.04);">
									<div>
										<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
											<span class="rvt-badge" style="font-size: 0.7rem; background: #6366f1; color: #fff; font-weight: 700;">
												Compilation
											</span>
											<span style="font-family: monospace; font-size: 0.75rem; color: #64748b; background: #f1f5f9; padding: 2px 6px; border-radius: 3px;">
												ID: <?= htmlspecialchars($pkg['idno']); ?>
											</span>
										</div>
										<h4 style="font-size: 1.05rem; font-weight: 800; color: #0f172a; margin: 0 0 6px 0; line-height: 1.3;">
											<a href="<?= $pkg['url']; ?>" style="color: #1e293b; text-decoration: none;">
												<?= htmlspecialchars($pkg['name']); ?>
											</a>
										</h4>
										<?php if ($pkg['platform']) { ?>
											<div class="marla-detail-platforms" style="display: flex; align-items: center; gap: 6px; font-size: 0.85rem; color: #475569; margin-bottom: 4px; line-height: 1.4;">
												<?= marlaGetPlatformIconsHtml($pkg['platform'], $this->request->getThemeUrlPath()); ?>
												<span style="display: inline-flex; align-items: center;"><?= htmlspecialchars($pkg['platform']); ?></span>
											</div>
										<?php } ?>
										<?php if ($pkg['developer'] || $pkg['release_date']) { ?>
											<div style="font-size: 0.8rem; color: #64748b; margin-top: 4px;">
												<?= htmlspecialchars(join(' • ', array_filter([$pkg['developer'], $pkg['release_date']]))); ?>
											</div>
										<?php } ?>
									</div>
									<div style="margin-top: 12px; padding-top: 10px; border-top: 1px solid #f1f5f9; display: flex; justify-content: flex-end;">
										<a href="<?= $pkg['url']; ?>" class="rvt-button rvt-button--secondary" style="font-size: 0.8rem; padding: 5px 12px; text-decoration: none; color: #4f46e5; border: 1px solid #c7d2fe; border-radius: 4px; background: #fff; font-weight: 600;">
											View Compilation &rarr;
										</a>
									</div>
								</div>
							<?php } ?>
						</div>
					</div>
					<?php } ?>

					<?php if (count($va_parent_packages) > 0 && count($va_contained_works) > 0) { ?>
					<hr style="border: 0; border-top: 1px solid #e2e8f0; margin: 1.5rem 0;">
					<?php } ?>

					<?php if (count($va_contained_works) > 0) { ?>
					<div>
						<div style="font-size: 0.85rem; font-weight: 700; color: #475569; text-transform: uppercase; letter-spacing: 0.5px; margin: 0 0 12px 0; display: flex; align-items: center; gap: 8px;">
							<i class="fa fa-gamepad" style="color: #0284c7;"></i> Included Playable Works
							<span class="rvt-badge" style="font-size: 0.7rem; background: #0284c7; color: #fff; font-weight: 700;">
								<?= count($va_contained_works); ?>
							</span>
						</div>
						<div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(290px, 1fr)); gap: 14px;">
							<?php foreach ($va_contained_works as $cw) { ?>
								<div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 6px; padding: 14px 16px; display: flex; flex-direction: column; justify-content: space-between; box-shadow: 0 1px 3px rgba(0,0,0,0.04);">
									<div>
										<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
											<span class="rvt-badge" style="font-size: 0.7rem; background: #0284c7; color: #fff; font-weight: 700;">
												Playable Work
											</span>
											<span style="font-family: monospace; font-size: 0.75rem; color: #64748b; background: #f1f5f9; padding: 2px 6px; border-radius: 3px;">
												ID: <?= htmlspecialchars($cw['idno']); ?>
											</span>
										</div>
										<h4 style="font-size: 1.05rem; font-weight: 800; color: #0f172a; margin: 0 0 6px 0; line-height: 1.3;">
											<a href="<?= $cw['url']; ?>" style="color: #1e293b; text-decoration: none;">
												<?= htmlspecialchars($cw['name']); ?>
											</a>
										</h4>
										<?php if ($cw['platform']) { ?>
											<div class="marla-detail-platforms" style="display: flex; align-items: center; gap: 6px; font-size: 0.85rem; color: #475569; margin-bottom: 4px; line-height: 1.4;">
												<?= marlaGetPlatformIconsHtml($cw['platform'], $this->request->getThemeUrlPath()); ?>
												<span style="display: inline-flex; align-items: center;"><?= htmlspecialchars($cw['platform']); ?></span>
											</div>
										<?php } ?>
										<?php if ($cw['developer'] || $cw['release_date']) { ?>
											<div style="font-size: 0.8rem; color: #64748b; margin-top: 4px;">
												<?= htmlspecialchars(join(' • ', array_filter([$cw['developer'], $cw['release_date']]))); ?>
											</div>
										<?php } ?>
									</div>
									<div style="margin-top: 12px; padding-top: 10px; border-top: 1px solid #f1f5f9; display: flex; justify-content: flex-end;">
										<a href="<?= $cw['url']; ?>" class="rvt-button rvt-button--secondary" style="font-size: 0.8rem; padding: 5px 12px; text-decoration: none; color: #0284c7; border: 1px solid #bae6fd; border-radius: 4px; background: #fff; font-weight: 600;">
											View Game Record &rarr;
										</a>
									</div>
								</div>
							<?php } ?>
						</div>
					</div>
					<?php } ?>
				</div>
			</div>
		</div>
	</div>
	<?php } ?>

	<?php if (count($va_child_builds) > 0) { ?>
	<!-- Full-Width Section: Software Builds & Digital Preservation (ROMIndex) -->
	<div class="row" style="margin-top: 1.5rem;">
		<div class="col-xs-12">
			<div style="background: #ffffff; border: 1px solid #d4dbe0; border-radius: 8px; overflow: hidden; box-shadow: 0 2px 8px rgba(0,0,0,0.05);">
				<div style="background: #f8fafc; border-bottom: 1px solid #e2e8f0; padding: 1.1rem 1.5rem; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px;">
					<div>
						<h2 style="font-size: 1.2rem; font-weight: 800; color: #1e293b; margin: 0; display: flex; align-items: center; gap: 8px;">
							<i class="fa fa-microchip" style="color: #0284c7;"></i> Software Builds &amp; Preservation Registry (ROMIndex)
							<span class="rvt-badge rvt-badge--info" style="font-size: 0.75rem; background: #0284c7; color: #fff;">
								<?= count($va_child_builds); ?> <?= count($va_child_builds) === 1 ? 'Build' : 'Builds'; ?> Documented
							</span>
						</h2>
						<p style="margin: 3px 0 0 0; color: #64748b; font-size: 0.85rem;">
							Canonical ROM/ISO revisions, cryptographic checksums (Sanni OSCR / No-Intro), and lab flashcart deployments.
						</p>
					</div>
				</div>

				<div style="padding: 1rem 1.5rem; overflow-x: auto;">
					<table style="width: 100%; border-collapse: collapse; font-size: 0.85rem;">
						<thead>
							<tr style="background: #f1f5f9; border-bottom: 2px solid #cbd5e1; text-align: left; font-size: 0.775rem; text-transform: uppercase; letter-spacing: 0.5px; color: #475569;">
								<th style="padding: 8px 10px;">Build / Revision</th>
								<th style="padding: 8px 10px;">Platform</th>
								<th style="padding: 8px 10px;">CRC32 Checksum</th>
								<th style="padding: 8px 10px;">MD5 Checksum</th>
								<th style="padding: 8px 10px;">Lab Flashcart Status</th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ($va_child_builds as $b) { ?>
								<tr style="border-bottom: 1px solid #f1f5f9;">
									<td style="padding: 8px 10px; font-weight: 600; color: #0f172a;">
										<?= htmlspecialchars($b['title']); ?>
										<?php if ($b['version']) { ?>
											<span style="font-size: 0.75rem; color: #64748b; font-weight: 400;">(<?= htmlspecialchars($b['version']); ?>)</span>
										<?php } ?>
									</td>
									<td style="padding: 8px 10px; color: #334155;">
										<?= htmlspecialchars($b['platform'] ?: 'Multi-Platform'); ?>
									</td>
									<td style="padding: 8px 10px; font-family: monospace; font-size: 0.8rem; color: #0369a1;">
										<?= $b['crc32'] ? htmlspecialchars($b['crc32']) : '<span style="color:#94a3b8">-</span>'; ?>
									</td>
									<td style="padding: 8px 10px; font-family: monospace; font-size: 0.8rem; color: #475569;">
										<?= $b['md5'] ? htmlspecialchars($b['md5']) : '<span style="color:#94a3b8">-</span>'; ?>
									</td>
									<td style="padding: 8px 10px;">
										<?php if ($b['installed']) { ?>
											<span class="rvt-badge" style="background: #dcfce7; color: #166534; font-weight: 600; font-size: 0.75rem;">
												<i class="fa fa-check-circle"></i> Playable on Arcade Kiosk / Flashcart
											</span>
											<?php if ($b['flashcart_path']) { ?>
												<div style="font-family: monospace; font-size: 0.75rem; color: #64748b; margin-top: 2px;">
													<?= htmlspecialchars($b['flashcart_path']); ?>
												</div>
											<?php } ?>
										<?php } else { ?>
											<span class="rvt-badge" style="background: #f1f5f9; color: #64748b; font-size: 0.75rem;">
												Archival Reference
											</span>
										<?php } ?>
									</td>
								</tr>
							<?php } ?>
						</tbody>
					</table>
				</div>
			</div>
		</div>
	</div>
	<?php } ?>

	<!-- Full-Width Section: Physical Artifacts & Lab Holdings -->
	<div id="physical-artifacts" class="row" style="margin-top: 1.5rem; margin-bottom: 2.5rem; scroll-margin-top: 80px;">
		<div class="col-xs-12">
			<div style="background: #ffffff; border: 1px solid #d4dbe0; border-radius: 8px; overflow: hidden; box-shadow: 0 2px 8px rgba(0,0,0,0.05);">
				<!-- Header -->
				<div style="background: #f7f9fa; border-bottom: 1px solid #d4dbe0; padding: 1.25rem 1.5rem; display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 12px;">
					<div>
						<h2 style="font-size: 1.25rem; font-weight: 800; color: #111; margin: 0; display: flex; align-items: center; gap: 8px;">
							<i class="fa fa-archive" style="color: #990000;"></i> Physical Artifacts in MARLA Collection
							<span class="rvt-badge rvt-badge--info" style="font-size: 0.8rem; background: #990000; color: #ffffff;">
								<?= count($va_physical_artifacts); ?> <?= count($va_physical_artifacts) === 1 ? 'Copy' : 'Copies'; ?>
							</span>
						</h2>
						<p style="margin: 4px 0 0 0; color: #666; font-size: 0.875rem;">
							Physical game releases, cartridges, media, packaging, and accessories preserved in the arcade research archive.
						</p>

						<!-- Owned Platforms Breakdown -->
						<div style="margin-top: 10px; display: flex; align-items: center; flex-wrap: wrap; gap: 8px;">
							<span style="font-size: 0.825rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #475569;">
								Owned in Lab Archive:
							</span>
							<?php if (count($va_owned_platforms) > 0) { ?>
								<?php foreach ($va_owned_platforms as $vs_plat_name => $vn_copy_cnt) { 
									$vs_cnt_label = $vn_copy_cnt . ($vn_copy_cnt === 1 ? ' copy' : ' copies');
								?>
									<?= marlaGetPlatformBadgeHtml($vs_plat_name, $this->request->getThemeUrlPath(), $vs_cnt_label, true); ?>
								<?php } ?>
							<?php } else { ?>
								<span style="font-size: 0.85rem; color: #64748b; font-style: italic;">No physical platform copies accessioned yet</span>
							<?php } ?>
						</div>
					</div>
					<div>
						<a href="<?= caNavUrl($this->request, '', 'Browse', 'objects'); ?>" class="rvt-button rvt-button--plain" style="font-size: 0.85rem; text-decoration: none;">
							Browse All Artifacts &rarr;
						</a>
					</div>
				</div>

				<!-- Artifacts List / Grid -->
				<div style="padding: 1.5rem;">
					<?php if (count($va_physical_artifacts) > 0) { ?>
						<div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 1.25rem;">
							<?php foreach ($va_physical_artifacts as $art) { ?>
								<div class="marla-artifact-card" style="border: 1px solid #e2e8f0; border-radius: 6px; padding: 1.25rem; background: #fafbfc; display: flex; flex-direction: column; justify-content: space-between; transition: transform 0.15s ease, box-shadow 0.15s ease;">
									<div>
										<!-- Top Meta: Accession Pill & Condition Grade -->
										<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.6rem;">
											<span style="font-family: monospace; font-size: 0.85rem; font-weight: 700; background: #e2e8f0; color: #1a202c; padding: 3px 8px; border-radius: 4px;">
												<?= htmlspecialchars($art['idno']); ?>
											</span>
											<?php if ($art['condition_grade']) { ?>
												<span class="rvt-badge" style="background: #e6f4ea; color: #137333; font-weight: 700; font-size: 0.75rem;">
													Condition: <?= htmlspecialchars($art['condition_grade']); ?>
												</span>
											<?php } ?>
										</div>

										<!-- Owned Platform Badge for this Artifact -->
										<?php if (!empty($art['platform'])) { ?>
											<div style="margin-bottom: 0.65rem;">
												<?= marlaGetPlatformBadgeHtml($art['platform'], $this->request->getThemeUrlPath()); ?>
											</div>
										<?php } ?>

										<!-- Title -->
										<h3 style="font-size: 1.1rem; font-weight: 700; color: #006298; margin: 0 0 0.5rem 0; line-height: 1.3;">
											<a href="<?= $art['url']; ?>" style="color: inherit; text-decoration: none;">
												<?= htmlspecialchars($art['title']); ?>
											</a>
										</h3>

										<!-- Storage Location -->
										<?php if ($art['storage_location']) { ?>
											<div style="font-size: 0.85rem; color: #4a5568; margin-bottom: 0.65rem; display: flex; align-items: center; gap: 6px;">
												<i class="fa fa-map-marker" style="color: #990000;"></i>
												<strong>Location:</strong> <?= htmlspecialchars($art['storage_location']); ?>
											</div>
										<?php } ?>

										<!-- Release Publisher & Developer -->
										<?php if (!empty($art['publishers'])) { ?>
											<div style="font-size: 0.825rem; color: #4a5568; margin-bottom: 0.45rem; display: flex; align-items: center; gap: 6px;">
												<i class="fa fa-building-o" style="color: #64748b;"></i>
												<strong>Pub:</strong> <?= htmlspecialchars(join(', ', $art['publishers'])); ?>
											</div>
										<?php } ?>
										<?php if (!empty($art['developers'])) { ?>
											<div style="font-size: 0.825rem; color: #4a5568; margin-bottom: 0.45rem; display: flex; align-items: center; gap: 6px;">
												<i class="fa fa-code" style="color: #64748b;"></i>
												<strong>Creator / Contributor:</strong> <?= htmlspecialchars(join(', ', $art['developers'])); ?>
											</div>
										<?php } ?>

										<!-- Included Component Parts -->
										<?php if (count($art['components']) > 0) { ?>
											<div style="margin-top: 0.75rem; padding-top: 0.75rem; border-top: 1px dashed #cbd5e0;">
												<div style="font-size: 0.775rem; font-weight: 700; text-transform: uppercase; color: #718096; letter-spacing: 0.5px; margin-bottom: 6px;">
													Parts (<?= count($art['components']); ?>)
												</div>
												<div style="display: flex; flex-wrap: wrap; gap: 4px;">
													<?php foreach ($art['components'] as $comp) { ?>
														<a href="<?= $comp['url']; ?>" title="<?= htmlspecialchars($comp['idno']); ?>" style="font-size: 0.775rem; background: #edf2f7; color: #2d3748; padding: 2px 7px; border-radius: 3px; text-decoration: none; border: 1px solid #e2e8f0;">
															<i class="fa fa-cube" style="font-size: 0.7rem; color: #718096;"></i> <?= htmlspecialchars($comp['name']); ?>
														</a>
													<?php } ?>
												</div>
											</div>
										<?php } ?>
									</div>

									<!-- Action Link -->
									<div style="margin-top: 1.25rem; padding-top: 0.75rem; border-top: 1px solid #edf2f7;">
										<a href="<?= $art['url']; ?>" class="rvt-button rvt-button--secondary rvt-button--small" style="width: 100%; text-align: center; text-decoration: none; font-size: 0.85rem; padding: 6px 12px;">
											View Physical Artifact &amp; Parts &rarr;
										</a>
									</div>
								</div>
							<?php } ?>
						</div>
					<?php } else { ?>
						<div style="background: #f8fafc; border: 1px dashed #cbd5e1; border-radius: 6px; padding: 2rem; text-align: center; color: #64748b;">
							<i class="fa fa-info-circle fa-2x" style="color: #94a3b8; margin-bottom: 0.5rem;"></i>
							<div style="font-weight: 600; font-size: 1rem; color: #334155;">No physical copies currently accessioned</div>
							<p style="margin: 0.25rem 0 0 0; font-size: 0.875rem;">
								This playable work is cataloged in the MARLA ROM Index. Physical copies have not yet been accessioned into the lab archive.
							</p>
						</div>
					<?php } ?>
				</div>
			</div>
		</div>
	</div>
</div><!-- end marla-work-detail-container -->
	</div><!-- end col-xs-12 col-sm-10 col-md-10 col-lg-10 -->

	<div class='navLeftRight col-xs-1 col-sm-1 col-md-1 col-lg-1'>
		<?php if ($vn_next_id > 0 && $vs_next_url) { ?>
		<div class="marla-nav-round-wrap marla-nav-round-wrap--right">
			<a href="<?= $vs_next_url; ?>" class="marla-nav-round-btn" title="Next<?= $vs_next_title ? ': ' . htmlspecialchars($vs_next_title) : ''; ?>" aria-label="Next<?= $vs_next_title ? ': ' . htmlspecialchars($vs_next_title) : ''; ?>">
				<i class="fa fa-chevron-right" aria-hidden="true"></i>
			</a>
		</div>
		<?php } ?>
	</div><!-- end col -->
</div><!-- end row -->

<script type='text/javascript'>
	jQuery(document).ready(function() {
		if (jQuery.fn.readmore) {
			jQuery('.trimText').readmore({
				speed: 75,
				maxHeight: 140,
				moreLink: '<a href="#" style="color: #990000; font-weight: 600; font-size: 0.875rem; display: inline-block; margin-top: 4px;">Read more &darr;</a>',
				lessLink: '<a href="#" style="color: #990000; font-weight: 600; font-size: 0.875rem; display: inline-block; margin-top: 4px;">Read less &uarr;</a>'
			});
		}
	});
</script>

<style>
/* Flanking Round Arrow Navigation */
@media (min-width: 768px) {
	.marla-detail-row {
		display: flex !important;
		align-items: stretch !important;
	}
	.marla-nav-round-mobile {
		display: none !important;
	}
	.navLeftRight {
		position: relative !important;
		padding: 0 !important;
	}
	.marla-nav-round-wrap {
		display: flex !important;
		justify-content: center !important;
		align-items: center !important;
		padding-top: 15px !important;
		position: sticky !important;
		top: 90px !important;
		z-index: 50 !important;
	}
}

@media (max-width: 767px) {
	.marla-nav-round-mobile {
		display: flex !important;
		justify-content: space-between !important;
		align-items: center !important;
		margin-bottom: 0.75rem !important;
		padding: 0 4px !important;
	}
	.navLeftRight {
		display: none !important;
	}
}

.marla-nav-round-btn {
	display: inline-flex !important;
	align-items: center !important;
	justify-content: center !important;
	width: 48px !important;
	height: 48px !important;
	border-radius: 50% !important;
	background: #ffffff !important;
	border: 1px solid #d0d7de !important;
	color: #334155 !important;
	box-shadow: 0 2px 8px rgba(15, 23, 42, 0.08), 0 1px 3px rgba(15, 23, 42, 0.04) !important;
	text-decoration: none !important;
	transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1) !important;
	cursor: pointer !important;
}

.marla-nav-round-btn--sm {
	width: 40px !important;
	height: 40px !important;
}

.marla-nav-round-btn i {
	font-size: 1.15rem !important;
	line-height: 1 !important;
	color: #334155 !important;
	transition: color 0.2s ease !important;
}

.marla-nav-round-wrap--left .marla-nav-round-btn i {
	margin-right: 2px !important;
}

.marla-nav-round-wrap--right .marla-nav-round-btn i {
	margin-left: 2px !important;
}

.marla-nav-round-btn:hover,
.marla-nav-round-btn:focus {
	background: #990000 !important;
	border-color: #990000 !important;
	color: #ffffff !important;
	box-shadow: 0 6px 16px rgba(153, 0, 0, 0.28), 0 2px 4px rgba(153, 0, 0, 0.12) !important;
	text-decoration: none !important;
}

.marla-nav-round-wrap--left .marla-nav-round-btn:hover {
	transform: translateX(-3px) scale(1.05) !important;
}

.marla-nav-round-wrap--right .marla-nav-round-btn:hover {
	transform: translateX(3px) scale(1.05) !important;
}

.marla-nav-round-btn:hover i,
.marla-nav-round-btn:focus i {
	color: #ffffff !important;
}

/* Single-line availability summary (Work header) */
.marla-inlab {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	justify-content: space-between;
	gap: 6px 14px;
	margin: 0.75rem 0 0 0;
	padding: 8px 12px;
	border: 1px solid #d8dee4;
	border-left: 4px solid #64748b;
	border-radius: 6px;
	background: #f8fafc;
	font-size: 0.9rem;
	line-height: 1.35;
}
.marla-inlab__status {
	display: inline-flex;
	align-items: center;
	gap: 8px;
	font-weight: 600;
	color: #1e293b;
}
.marla-inlab--floor { border-left-color: #1e7e34; background: #f3faf5; border-color: #cde8d5; }
.marla-inlab--floor .marla-inlab__status i { color: #1e7e34; }
.marla-inlab--storage { border-left-color: #9a6700; background: #fefbf2; border-color: #ecd9a8; }
.marla-inlab--storage .marla-inlab__status i { color: #9a6700; }
.marla-inlab--unknown .marla-inlab__status i { color: #64748b; }
.marla-inlab--none .marla-inlab__status { color: #64748b; font-weight: 500; }
.marla-inlab--none .marla-inlab__status i { color: #94a3b8; }
.marla-inlab__jump {
	font-size: 0.85rem;
	font-weight: 600;
	color: #006298 !important;
	text-decoration: none !important;
	white-space: nowrap;
}
.marla-inlab__jump:hover,
.marla-inlab__jump:focus-visible {
	text-decoration: underline !important;
	color: #004d77 !important;
}
/* MARLA Badge Component */
.marla-badge {
	display: inline-flex !important;
	align-items: center !important;
	gap: 0.4rem !important;
	padding: 0.25rem 0.65rem !important;
	border-radius: 9999px !important;
	font-size: 0.825rem !important;
	font-weight: 600 !important;
	line-height: 1 !important;
	text-decoration: none !important;
	vertical-align: middle !important;
	transition: all 0.15s ease-in-out !important;
	white-space: nowrap !important;
}

.marla-badge--platform {
	background: #f1f5f9 !important;
	color: #1e293b !important;
	border: 1px solid #cbd5e1 !important;
}
.marla-badge--platform:hover {
	background: #e2e8f0 !important;
	color: #0f172a !important;
}

.marla-badge--platform-owned {
	background: #eef5fc !important;
	border: 1px solid #b9d5ed !important;
	color: #006298 !important;
}
.marla-badge--platform-owned:hover {
	background: #e0effa !important;
	color: #004d77 !important;
}

.marla-platform-badge-icon {
	display: inline-block !important;
	height: 14px !important;
	max-height: 14px !important;
	width: auto !important;
	max-width: 18px !important;
	margin: 0 !important;
	padding: 0 !important;
	vertical-align: middle !important;
	object-fit: contain !important;
	line-height: 1 !important;
}
</style>
