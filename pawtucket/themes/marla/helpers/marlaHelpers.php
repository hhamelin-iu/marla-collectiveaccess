<?php
/**
 * MARLA custom Pawtucket view helpers (platform badges, lab availability, dynamic classification/URLs).
 * Data loading for the detail pages lives in marlaRecords.php; this file renders small pieces of HTML.
 */
require_once(__DIR__ . '/marlaRecords.php');

if (!function_exists('marlaGetPlatformList')) {
function marlaGetPlatformList($ps_platform_string) {
	if (!$ps_platform_string) { return []; }
	$va_tokens = preg_split("/[;,]\\s*/", trim($ps_platform_string));
	$va_platforms = [];
	$va_seen_icons = [];

	foreach ($va_tokens as $vs_token) {
		$vs_raw = trim($vs_token);
		if (!$vs_raw) { continue; }
		$vs_lower = strtolower($vs_raw);
		if (in_array($vs_lower, ["n/a", "none", "print", "canon canoscan lide210", "multi-platform", "multi platform"])) {
			continue;
		}

		$vs_icon = null;
		$vs_label = $vs_raw;

		if (strpos($vs_lower, "switch") !== false) {
			$vs_icon = "switch";
			$vs_label = "Nintendo Switch";
		} elseif (strpos($vs_lower, "wii u") !== false || strpos($vs_lower, "wiiu") !== false) {
			$vs_icon = "wiiu";
			$vs_label = "Wii U";
		} elseif (strpos($vs_lower, "wii") !== false) {
			$vs_icon = "wii";
			$vs_label = "Nintendo Wii";
		} elseif (strpos($vs_lower, "gamecube") !== false) {
			$vs_icon = "gamecube";
			$vs_label = "Nintendo GameCube";
		} elseif (strpos($vs_lower, "3ds") !== false || strpos($vs_lower, "nintendo ds") !== false || $vs_lower === "ds") {
			$vs_icon = "ds";
			$vs_label = "Nintendo DS / 3DS";
		} elseif (strpos($vs_lower, "game boy") !== false || strpos($vs_lower, "gameboy") !== false || $vs_lower === "gba") {
			$vs_icon = "gameboy";
			$vs_label = "Game Boy";
		} elseif (strpos($vs_lower, "nintendo 64") !== false || $vs_lower === "n64") {
			$vs_icon = "nintendo";
			$vs_label = "Nintendo 64";
		} elseif (strpos($vs_lower, "snes") !== false || strpos($vs_lower, "super nintendo") !== false) {
			$vs_icon = "nintendo";
			$vs_label = "Super Nintendo";
		} elseif (strpos($vs_lower, "nes") !== false || strpos($vs_lower, "famicom") !== false) {
			$vs_icon = "nintendo";
			$vs_label = "NES / Famicom";
		} elseif (strpos($vs_lower, "virtual boy") !== false) {
			$vs_icon = "nintendo";
			$vs_label = "Virtual Boy";
		} elseif (strpos($vs_lower, "nintendo") !== false) {
			$vs_icon = "nintendo";
			$vs_label = "Nintendo";
		} elseif (strpos($vs_lower, "ps vita") !== false || strpos($vs_lower, "vita") !== false) {
			$vs_icon = "psvita";
			$vs_label = "PlayStation Vita";
		} elseif (strpos($vs_lower, "psp") !== false || strpos($vs_lower, "portable") !== false) {
			$vs_icon = "psp";
			$vs_label = "PlayStation Portable";
		} elseif (strpos($vs_lower, "playstation 4") !== false || $vs_lower === "ps4") {
			$vs_icon = "playstation4";
			$vs_label = "PlayStation 4";
		} elseif (strpos($vs_lower, "playstation 3") !== false || $vs_lower === "ps3") {
			$vs_icon = "playstation3";
			$vs_label = "PlayStation 3";
		} elseif (strpos($vs_lower, "playstation 2") !== false || $vs_lower === "ps2") {
			$vs_icon = "playstation2";
			$vs_label = "PlayStation 2";
		} elseif (strpos($vs_lower, "playstation") !== false || $vs_lower === "ps1") {
			$vs_icon = "playstation";
			$vs_label = "PlayStation";
		} elseif (strpos($vs_lower, "xbox 360") !== false) {
			$vs_icon = "xbox";
			$vs_label = "Xbox 360";
		} elseif (strpos($vs_lower, "xbox one") !== false) {
			$vs_icon = "xbox";
			$vs_label = "Xbox One";
		} elseif (strpos($vs_lower, "xbox") !== false) {
			$vs_icon = "xbox";
			$vs_label = "Xbox";
		} elseif (strpos($vs_lower, "windows") !== false || $vs_lower === "pc") {
			$vs_icon = "windows";
			$vs_label = "PC / Windows";
		} elseif (strpos($vs_lower, "dos") !== false) {
			$vs_icon = "windows";
			$vs_label = "DOS";
		} elseif (strpos($vs_lower, "commodore") !== false || strpos($vs_lower, "c64") !== false || strpos($vs_lower, "vic-20") !== false || strpos($vs_lower, "128") !== false) {
			$vs_icon = "commodore";
			$vs_label = "Commodore";
		} elseif (strpos($vs_lower, "sega") !== false || strpos($vs_lower, "genesis") !== false || strpos($vs_lower, "saturn") !== false || strpos($vs_lower, "dreamcast") !== false || strpos($vs_lower, "game gear") !== false) {
			$vs_icon = "sega";
			$vs_label = "Sega";
		} elseif (strpos($vs_lower, "atari") !== false) {
			$vs_icon = "atari";
			$vs_label = "Atari";
		} elseif (strpos($vs_lower, "vr") !== false || strpos($vs_lower, "quest") !== false || strpos($vs_lower, "oculus") !== false) {
			$vs_icon = "vr";
			$vs_label = "VR / Meta Quest";
		} elseif (strpos($vs_lower, "android") !== false || strpos($vs_lower, "ios") !== false) {
			$vs_icon = "mobile";
			$vs_label = "Mobile (iOS / Android)";
		} elseif (strpos($vs_lower, "dvd") !== false) {
			$vs_icon = "disc";
			$vs_label = "DVD / Optical";
		} else {
			$vs_icon = "gamepad";
			$vs_label = $vs_raw;
		}

		if (!isset($va_seen_icons[$vs_icon])) {
			$va_seen_icons[$vs_icon] = true;
			$va_platforms[] = [
				"icon" => $vs_icon,
				"label" => $vs_label
			];
		}
	}

	return $va_platforms;
}
}
# ---------------------------------------
/**
 * Render platform icons HTML for browse and search cards
 *
 * @param string $ps_platform_string
 * @param string $ps_theme_url
 * @return string
 */
function marlaGetPlatformIconsHtml($ps_platform_string, $ps_theme_url = "", $pb_decorative = false) {
	if (!$ps_theme_url) { $ps_theme_url = "/themes/marla"; }
	$va_platforms = marlaGetPlatformList($ps_platform_string);
	if (!sizeof($va_platforms)) { return ""; }

	// Icons are images, not controls: no tabindex. When the platform names are printed
	// beside the icons, pass $pb_decorative so screen readers don't hear them twice.
	$vs_html = $pb_decorative ? "<div class='bResultItemPlatforms' aria-hidden='true'>" : "<div class='bResultItemPlatforms'>";
	foreach ($va_platforms as $va_plat) {
		$vs_icon_url = $ps_theme_url . "/assets/pawtucket/graphics/platform-icons/" . $va_plat["icon"] . ".svg";
		$vs_label_escaped = htmlspecialchars($va_plat["label"], ENT_QUOTES, "UTF-8");
		$vs_alt = $pb_decorative ? "" : $vs_label_escaped;
		$vs_html .= "<span class='platform-icon-wrapper' title='{$vs_label_escaped}'>";
		$vs_html .= "<img class='platform-icon' src='{$vs_icon_url}' alt='{$vs_alt}' />";
		$vs_html .= "</span>";
	}
	$vs_html .= "</div>";
	return $vs_html;
}
# ---------------------------------------
/**
 * Floor guidance for a storage location code. MRL-* is the playable arcade room
 * (IT 420); BKR / BOX / ETL are storage that needs staff retrieval.
 *
 * @param string $vs_loc_idno Storage location idno(s), comma-delimited
 * @return array [status code, visitor-facing text]
 */
function marlaFloorStatus($vs_loc_idno) {
	$vs_code = strtoupper(trim(explode(',', (string)$vs_loc_idno)[0]));
	if ($vs_code === '') { return ['unknown', 'Location not yet recorded: ask lab staff']; }
	if (strpos($vs_code, 'MRL') === 0) { return ['floor', 'In the arcade room (IT 420)']; }
	return ['storage', 'In archive storage: ask staff to retrieve'];
}
# ---------------------------------------
/**
 * Cached map of compilation-contained occurrence_id => ['packages' => [...], 'platforms' => [...]]
 * for Works whose physical copies live on a parent compilation (package_contains_work).
 *
 * @return array
 */
function marlaGetCompilationOwnershipMap() {
	static $va_cache = null;
	if ($va_cache !== null) { return $va_cache; }
	$va_cache = [];
	try {
		$o_db = new Db();
		$qr = $o_db->query("
			SELECT oxo.occurrence_right_id AS child_id,
			       pkg.occurrence_id AS pkg_id,
			       pl.name AS pkg_name,
			       GROUP_CONCAT(DISTINCT ll.name_singular ORDER BY ll.name_singular SEPARATOR ';') AS owned_platforms,
			       COUNT(DISTINCT po.object_id) AS copy_count
			FROM ca_occurrences_x_occurrences oxo
			JOIN ca_relationship_types rt ON rt.type_id = oxo.type_id AND rt.type_code = 'package_contains_work'
			JOIN ca_occurrences pkg ON pkg.occurrence_id = oxo.occurrence_left_id AND pkg.deleted = 0 AND pkg.access = 1
			JOIN ca_occurrence_labels pl ON pl.occurrence_id = pkg.occurrence_id AND pl.is_preferred = 1
			JOIN ca_objects_x_occurrences px ON px.occurrence_id = pkg.occurrence_id
			JOIN ca_objects po ON po.object_id = px.object_id AND po.deleted = 0 AND po.access = 1
			LEFT JOIN ca_attributes a ON a.table_num = 57 AND a.row_id = po.object_id
			LEFT JOIN ca_metadata_elements me ON me.element_id = a.element_id AND me.element_code = 'platform'
			LEFT JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id AND me.element_id IS NOT NULL
			LEFT JOIN ca_list_item_labels ll ON ll.item_id = v.item_id AND ll.is_preferred = 1
			GROUP BY oxo.occurrence_right_id, pkg.occurrence_id, pl.name
		");
		while ($qr && $qr->nextRow()) {
			$vn_cid = (int)$qr->get('child_id');
			if (!isset($va_cache[$vn_cid])) {
				$va_cache[$vn_cid] = ['packages' => [], 'platforms' => []];
			}
			$va_cache[$vn_cid]['packages'][] = (string)$qr->get('pkg_name');
			foreach (preg_split('/\s*;\s*/', (string)$qr->get('owned_platforms')) as $vs_p) {
				$vs_p = trim($vs_p);
				if ($vs_p !== '' && !in_array(strtolower($vs_p), ['none', 'n/a', 'print', 'multi-platform', 'multi platform'])) {
					$va_cache[$vn_cid]['platforms'][$vs_p] = true;
				}
			}
		}
	} catch (Exception $e) {
		$va_cache = [];
	}
	return $va_cache;
}
# ---------------------------------------
/**
 * One-line "In lab" summary for a Work browse card: the platforms of the physical
 * copies MARLA holds, kept visually separate from the historical release icons.
 *
 * @param SearchResult $qr_res Current result row (ca_occurrences)
 * @return string
 */
function marlaGetOwnedLineHtml($qr_res) {
	$va_access = marlaAccessValues(null);
	$va_owned = array_flip(marlaPlatformNames($qr_res->get('ca_objects.platform', ['convertCodesToDisplayText' => true, 'delimiter' => ';', 'checkAccess' => $va_access])));
	if (!sizeof($va_owned)) {
		$va_obj_ids = $qr_res->get('ca_objects.object_id', ['returnAsArray' => true, 'checkAccess' => $va_access]);
		$vn_copies = is_array($va_obj_ids) ? count(array_filter($va_obj_ids)) : 0;
		if ($vn_copies > 0) {
			$vs_copy_str = $vn_copies === 1 ? '1 physical copy' : "{$vn_copies} physical copies";
			return "<div class='bResultItemOwned'><span class='bResultItemOwned__label'>In lab:</span> {$vs_copy_str}</div>";
		}
		$vn_occ_id = (int)$qr_res->get('ca_occurrences.occurrence_id');
		$va_comp_map = marlaGetCompilationOwnershipMap();
		if ($vn_occ_id && isset($va_comp_map[$vn_occ_id])) {
			$va_info = $va_comp_map[$vn_occ_id];
			$va_plats = array_keys($va_info['platforms']);
			$vs_pkg_title = htmlspecialchars(join(', ', array_unique($va_info['packages'])), ENT_QUOTES, 'UTF-8');
			$vs_detail = sizeof($va_plats) ? htmlspecialchars(join(', ', $va_plats), ENT_QUOTES, 'UTF-8') . " (compilation)" : "Compilation";
			return "<div class='bResultItemOwned' title='Included in {$vs_pkg_title}'><span class='bResultItemOwned__label'>In lab:</span> {$vs_detail}</div>";
		}
		return "<div class='bResultItemOwned bResultItemOwned--none'>Not in lab collection</div>";
	}
	$vs_list = htmlspecialchars(join(', ', array_keys($va_owned)), ENT_QUOTES, 'UTF-8');
	return "<div class='bResultItemOwned'><span class='bResultItemOwned__label'>In lab:</span> {$vs_list}</div>";
}
# ---------------------------------------
/**
 * Two-line physical holding summary for an Artifact (ca_objects) card:
 * shows its concrete owned platform (or item type), accession number,
 * and shelf location / arcade floor availability so Artifact cards are
 * immediately distinguishable from abstract Playable Work cards.
 *
 * @param SearchResult $qr_res Current result row (ca_objects)
 * @return string
 */
function marlaGetArtifactHoldingHtml($qr_res) {
	$vs_idno = trim((string)$qr_res->get('ca_objects.idno'));
	$vs_primary = join(', ', marlaPlatformNames($qr_res->get('ca_objects.platform', ['convertCodesToDisplayText' => true, 'delimiter' => ';'])));

	$vs_type_raw = trim((string)$qr_res->get('ca_objects.type_id', ['convertCodesToDisplayText' => true]));
	$vs_type_short = $vs_type_raw;
	if (stripos($vs_type_raw, 'Video Game') !== false) {
		$vs_type_short = 'Video Game';
	} elseif (stripos($vs_type_raw, 'Console') !== false) {
		$vs_type_short = 'Console / System';
	} elseif (stripos($vs_type_raw, 'Peripheral') !== false || stripos($vs_type_raw, 'Accessory') !== false) {
		$vs_type_short = 'Accessory';
	} elseif (stripos($vs_type_raw, 'Tabletop') !== false) {
		$vs_type_short = 'Tabletop / Board Game';
	} elseif (stripos($vs_type_raw, 'Book') !== false || stripos($vs_type_raw, 'Text') !== false) {
		$vs_type_short = 'Book / Guide';
	} elseif (stripos($vs_type_raw, 'Promotional') !== false || stripos($vs_type_raw, 'Merch') !== false) {
		$vs_type_short = 'Merch / Ephemera';
	}

	if ($vs_primary === '') {
		$vs_primary = $vs_type_short;
		$vs_type_short = '';
	}

	$vs_loc_idno_raw = trim((string)$qr_res->get('ca_storage_locations.idno', ['delimiter' => ', ']));
	$vs_loc_code = strtoupper(trim(explode(',', $vs_loc_idno_raw)[0] ?? ''));

	$vs_html = "<div class='bResultItemArtifactMeta'>";
	if ($vs_primary !== '' || $vs_idno !== '') {
		$vs_html .= "<div class='bResultItemArtifactCopy'>";
		if ($vs_primary !== '') {
			$vs_html .= "<span class='bResultItemArtifactPlat'>" . htmlspecialchars($vs_primary, ENT_QUOTES, 'UTF-8') . "</span>";
		}
		if ($vs_idno !== '') {
			$vs_html .= "<span class='bResultItemArtifactIdno'>#" . htmlspecialchars($vs_idno, ENT_QUOTES, 'UTF-8') . "</span>";
		}
		$vs_html .= "</div>";
	}

	$va_pills = [];
	if ($vs_type_short !== '' && $vs_type_short !== 'Video Game') {
		$va_pills[] = "<span class='bResultItemArtifactLoc bResultItemArtifactLoc--type'>" . htmlspecialchars($vs_type_short, ENT_QUOTES, 'UTF-8') . "</span>";
	}
	if ($vs_loc_code !== '') {
		list($vs_floor_status, $vs_floor_text) = marlaFloorStatus($vs_loc_idno_raw);
		if ($vs_floor_status === 'floor') {
			$vs_loc_label = ($vs_loc_code === 'MRL') ? "Arcade Floor (IT 420)" : "Arcade ({$vs_loc_code})";
			$vs_loc_class = "bResultItemArtifactLoc--floor";
		} else {
			$vs_loc_label = "Archive ({$vs_loc_code})";
			$vs_loc_class = "bResultItemArtifactLoc--storage";
		}
		$vs_tooltip = htmlspecialchars($vs_floor_text . " [{$vs_loc_code}]", ENT_QUOTES, 'UTF-8');
		$va_pills[] = "<span class='bResultItemArtifactLoc {$vs_loc_class}' title='{$vs_tooltip}'>" . htmlspecialchars($vs_loc_label, ENT_QUOTES, 'UTF-8') . "</span>";
	}
	if (sizeof($va_pills)) {
		$vs_html .= "<div class='bResultItemArtifactPills'>" . join(' ', $va_pills) . "</div>";
	}
	$vs_html .= "</div>";
	return $vs_html;
}
# ---------------------------------------
/**
 * Render platform badge HTML with inline icon and label on a single line
 *
 * @param string $ps_platform_string
 * @param string $ps_theme_url
 * @param string $ps_suffix Optional count or note e.g. "1 copy"
 * @param bool $pb_owned_style Whether to use owned archive badge accent
 * @return string
 */
function marlaGetPlatformBadgeHtml($ps_platform_string, $ps_theme_url = "", $ps_suffix = "", $pb_owned_style = false, $ps_link_url = "") {
	if (!$ps_theme_url) { $ps_theme_url = "/themes/marla"; }
	$va_platforms = marlaGetPlatformList($ps_platform_string);
	if (!sizeof($va_platforms)) { return ""; }

	$vs_extra_class = $pb_owned_style ? " marla-badge--platform-owned" : "";
	$vs_html = "";
	foreach ($va_platforms as $va_plat) {
		$vs_icon_url = $ps_theme_url . "/assets/pawtucket/graphics/platform-icons/" . $va_plat["icon"] . ".svg";
		$vs_label_escaped = htmlspecialchars($va_plat["label"], ENT_QUOTES, "UTF-8");
		$vs_suffix_html = "";
		if ($ps_suffix) {
			$vs_suffix_escaped = htmlspecialchars($ps_suffix, ENT_QUOTES, "UTF-8");
			$vs_suffix_html = " <span class='marla-badge__count'>{$vs_suffix_escaped}</span>";
		}
		$vs_tag = $ps_link_url ? "a" : "span";
		$vs_href = $ps_link_url ? " href='" . htmlspecialchars($ps_link_url, ENT_QUOTES, "UTF-8") . "'" : "";
		$vs_html .= "<{$vs_tag}{$vs_href} class='marla-badge marla-badge--platform{$vs_extra_class}'>";
		$vs_html .= "<img class='marla-platform-badge-icon' src='{$vs_icon_url}' alt='' />";
		$vs_html .= "<span>{$vs_label_escaped}</span>{$vs_suffix_html}";
		$vs_html .= "</{$vs_tag}>";
	}
	return $vs_html;
}
# ---------------------------------------
/**
 * Render release year and developer / publisher metadata line for cards
 *
 * @param SearchResult $qr_res
 * @param string $vs_table
 * @return string
 */
function marlaGetGameMetaHtml($qr_res, $vs_table) {
	$vs_date = $qr_res->get("{$vs_table}.release_date");
	if (!$vs_date && $vs_table === "ca_objects") {
		$vs_date = $qr_res->get("ca_occurrences.release_date");
	}
	$vs_year = "";
	if ($vs_date && preg_match("/\\b(19\\d\\d|20\\d\\d)\\b/", $vs_date, $va_m)) {
		$vs_year = $va_m[1];
	}

	$vs_dev = $qr_res->get("{$vs_table}.developer");
	if (!$vs_dev && $vs_table === "ca_objects") {
		$vs_dev = $qr_res->get("ca_occurrences.developer");
	}
	$vs_pub = $qr_res->get("{$vs_table}.publisher");
	if (!$vs_pub && $vs_table === "ca_objects") {
		$vs_pub = $qr_res->get("ca_occurrences.publisher");
	}

	$vs_credit = $vs_dev ? $vs_dev : $vs_pub;
	$vs_credit_short = $vs_credit;
	if (strpos($vs_credit_short, ";") !== false) {
		$va_parts = explode(";", $vs_credit_short);
		$vs_credit_short = trim($va_parts[0]);
	} elseif (strpos($vs_credit_short, ",") !== false) {
		$va_parts = explode(",", $vs_credit_short);
		$vs_credit_short = trim($va_parts[0]);
	}

	if (!$vs_year && !$vs_credit_short) {
		return "";
	}

	$vs_html = "<div class='bResultItemMeta'>";
	if ($vs_year) {
		$vs_html .= "<span class='bResultItemYear'>{$vs_year}</span>";
	}
	if ($vs_year && $vs_credit_short) {
		$vs_html .= "<span class='bResultItemSep'>&bull;</span>";
	}
	if ($vs_credit_short) {
		$vs_full_credit_escaped = htmlspecialchars($vs_credit, ENT_QUOTES, "UTF-8");
		$vs_short_credit_escaped = htmlspecialchars($vs_credit_short, ENT_QUOTES, "UTF-8");
		$vs_html .= "<span class='bResultItemDev' title='{$vs_full_credit_escaped}'>{$vs_short_credit_escaped}</span>";
	}
	$vs_html .= "</div>";

	return $vs_html;
}
# ---------------------------------------
/**
 * Render thumbnail source badge overlay for game cards
 *
 * @param SearchResult $qr_res
 * @param string $vs_table
 * @param string $vs_thumbnail
 * @param RequestHTTP $po_request
 * @param int $vn_id
 * @return string
 */
function marlaGetThumbnailSourceBadgeHtml($qr_res, $vs_table, $vs_thumbnail, $po_request = null, $vn_id = null) {
	if (!$vs_thumbnail || strpos($vs_thumbnail, 'bResultItemImgPlaceholder') !== false) {
		return '';
	}

	$vs_source_text = $qr_res->get("{$vs_table}.ca_object_representations.source_id", array("convertCodesToDisplayText" => true));
	if (!$vs_source_text) {
		$vs_source_text = $qr_res->get("ca_object_representations.source_id", array("convertCodesToDisplayText" => true));
	}
	if (!$vs_source_text && $vs_table === 'ca_objects') {
		$vs_source_text = $qr_res->get("ca_occurrences.ca_object_representations.source_id", array("convertCodesToDisplayText" => true));
	}
	if (!$vs_source_text && $vs_table === 'ca_occurrences') {
		$vs_source_text = $qr_res->get("ca_objects.ca_object_representations.source_id", array("convertCodesToDisplayText" => true));
	}

	if (!$vs_source_text) {
		return '';
	}

	$vs_source_lower = strtolower(trim($vs_source_text));
	$vs_class = 'source-default';
	if (strpos($vs_source_lower, 'steamgrid') !== false || $vs_source_lower === 'steamgriddb') {
		$vs_badge_text = 'SteamGridDB';
		$vs_tooltip = 'Cover art via SteamGridDB';
		$vs_class = 'source-steamgriddb';
	} elseif (strpos($vs_source_lower, 'igdb') !== false) {
		$vs_badge_text = 'IGDB';
		$vs_tooltip = 'Cover art via IGDB';
		$vs_class = 'source-igdb';
	} elseif (strpos($vs_source_lower, 'moby') !== false) {
		$vs_badge_text = 'MobyGames';
		$vs_tooltip = 'Cover art via MobyGames';
		$vs_class = 'source-mobygames';
	} elseif (strpos($vs_source_lower, 'internal') !== false || strpos($vs_source_lower, 'marla') !== false) {
		$vs_badge_text = 'MARLA';
		$vs_tooltip = 'MARLA curatorial lab photo';
		$vs_class = 'source-marla';
	} elseif (strpos($vs_source_lower, 'open library') !== false || strpos($vs_source_lower, 'openlibrary') !== false) {
		$vs_badge_text = 'Open Library';
		$vs_tooltip = 'Cover art via Open Library';
		$vs_class = 'source-openlibrary';
	} elseif (strpos($vs_source_lower, 'wiki') !== false) {
		$vs_badge_text = 'Wikipedia';
		$vs_tooltip = 'Cover art via Wikipedia / Wikimedia';
		$vs_class = 'source-wikipedia';
	} else {
		$vs_badge_text = trim($vs_source_text);
		$vs_tooltip = "Cover art via {$vs_badge_text}";
		$vs_class = 'source-other';
	}

	$vs_badge_escaped = htmlspecialchars($vs_badge_text, ENT_QUOTES, 'UTF-8');
	$vs_tooltip_escaped = htmlspecialchars($vs_tooltip, ENT_QUOTES, 'UTF-8');

	if ($po_request && $vn_id) {
		$vs_detail_url = caDetailUrl($po_request, $vs_table, $vn_id);
		return "<span class='thumb-source-badge {$vs_class}' onclick=\"window.location.href='{$vs_detail_url}'; return false;\" data-title='{$vs_tooltip_escaped}' aria-label='{$vs_tooltip_escaped}'>{$vs_badge_escaped}</span>";
	}

	return "<span class='thumb-source-badge {$vs_class}' data-title='{$vs_tooltip_escaped}' aria-label='{$vs_tooltip_escaped}'>{$vs_badge_escaped}</span>";
}

/**
 * Returns the official MARLA site base URL without trailing slash.
 * Resolves MARLA_MARKETING_URL env var -> theme/app.conf marla_marketing_url -> default.
 */
function marlaGetMarketingUrl($po_request = null) {
	$vs_env = getenv('MARLA_MARKETING_URL');
	if (is_string($vs_env) && strlen(trim($vs_env))) {
		return rtrim(trim($vs_env), '/');
	}
	if ($po_request && is_object($po_request->config)) {
		$vs_cfg = $po_request->config->get('marla_marketing_url');
		if (is_string($vs_cfg) && strlen(trim($vs_cfg))) {
			return rtrim(trim($vs_cfg), '/');
		}
	}
	return 'https://marla.iu.edu';
}

/**
 * Returns a cached map of marla_classifications identifiers/labels -> list item_id.
 */
function marlaGetClassificationIdMap() {
	static $va_cache = null;
	if ($va_cache !== null) {
		return $va_cache;
	}
	$va_cache = [];
	$o_db = new Db();
	$qr = $o_db->query("
		SELECT li.item_id, li.idno, ll.name_singular, ll.name_plural
		FROM ca_list_items li
		JOIN ca_lists l ON l.list_id = li.list_id AND l.list_code = 'marla_classifications'
		LEFT JOIN ca_list_item_labels ll ON ll.item_id = li.item_id
		WHERE li.deleted = 0 AND li.parent_id IS NOT NULL
	");
	while ($qr->nextRow()) {
		$vn_id = (int)$qr->get('item_id');
		foreach (['idno', 'name_singular', 'name_plural'] as $vs_col) {
			$vs_key = trim((string)$qr->get($vs_col));
			if ($vs_key !== '') {
				$va_cache[$vs_key] = $vn_id;
			}
		}
	}
	return $va_cache;
}
# ---------------------------------------
/**
 * Previous / next result links for detail pages.
 * Returns HTML for the small mobile row and the two desktop side buttons.
 *
 * @return array{mobile:string, prev:string, next:string}
 */
function marlaDetailNav($po_view, string $ps_table) : array {
	$va_links = [];
	foreach (['prev' => ['previousURL', 'previousID', 'Previous', 'left'], 'next' => ['nextURL', 'nextID', 'Next', 'right']] as $vs_key => list($vs_url_var, $vs_id_var, $vs_word, $vs_dir)) {
		$vs_url = (string)$po_view->getVar($vs_url_var);
		$vn_id = (int)$po_view->getVar($vs_id_var);
		if (!$vs_url || $vn_id <= 0) { $va_links[$vs_key] = null; continue; }
		$t = Datamodel::getInstance($ps_table, true);
		$vs_title = ($t && $t->load($vn_id)) ? (string)$t->getLabelForDisplay() : '';
		$va_links[$vs_key] = [
			'url' => $vs_url,
			'label' => htmlspecialchars($vs_word . ($vs_title !== '' ? ": {$vs_title}" : ''), ENT_QUOTES, 'UTF-8'),
			'icon' => "<i class='fa fa-chevron-{$vs_dir}' aria-hidden='true'></i>",
		];
	}
	$fn_btn = function ($va_l, $vs_extra = '') {
		return $va_l ? "<a href='{$va_l['url']}' class='marla-nav-round-btn{$vs_extra}' title='{$va_l['label']}' aria-label='{$va_l['label']}'>{$va_l['icon']}</a>" : '';
	};
	$vs_mobile = ($va_links['prev'] || $va_links['next'])
		? "<nav class='col-xs-12 marla-nav-round-mobile' aria-label='Previous and next result'>" . ($fn_btn($va_links['prev'], ' marla-nav-round-btn--sm') ?: '<span></span>') . $fn_btn($va_links['next'], ' marla-nav-round-btn--sm') . "</nav>"
		: '';
	return [
		'mobile' => $vs_mobile,
		'prev' => $va_links['prev'] ? "<div class='marla-nav-round-wrap marla-nav-round-wrap--left'>" . $fn_btn($va_links['prev']) . "</div>" : '',
		'next' => $va_links['next'] ? "<div class='marla-nav-round-wrap marla-nav-round-wrap--right'>" . $fn_btn($va_links['next']) . "</div>" : '',
	];
}
