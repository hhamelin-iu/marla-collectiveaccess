<?php
/**
 * MarlaIpJustification.php
 *
 * IP Justification: is every game the arcade plays backed by an original copy the lab owns?
 *
 * For a Work it works out, per platform, how many complete playable copies the lab holds, and
 * compares that with what is installed on the arcade's stations.
 *
 * 1. Only the parts that carry the game count. A cartridge or disc counts; a box, manual or
 *    case doesn't. An artifact and its parts are never counted twice.
 * 2. Copies are grouped by platform. A Switch cartridge doesn't back a PC install.
 * 3. Multi-disc releases must be complete. The disc count comes from the release (the Artifact's
 *    "Discs or cartridges in this release", or the highest "Disc N" held). Discs are pooled within a
 *    platform: three Disc 1s and two Disc 2s are two copies. Named discs (Leon, Claire) are matched
 *    by name.
 * 4. Copies of a compilation that contains the game, and copies of the game's builds, count.
 * 5. Installations are recorded on each station (an Artifact: flash cart, kiosk, console, headset)
 *    as "Games installed on this station". Each install on a platform needs its own complete copy
 *    on that platform. If the install records a checksum that matches one of the lab's own dumps,
 *    it is an exact match; otherwise it is matched by title.
 *
 * Staff-only: checksums and file paths never appear on the public site.
 */

class MarlaIpJustification {

	const UNKNOWN_PLATFORM = 'Platform not recorded';

	/** Element ids, resolved once per request. */
	protected static $element_ids = null;

	/** Release declarations (disc count, named discs) per release object id. */
	protected static $release_cache = [];

	/**
	 * Audit one Work.
	 *
	 * @param int|ca_occurrences $work_or_id
	 * @return array {
	 *   ok, work_id, work_title, work_idno, work_type,
	 *   total_playable_copies, is_playable, dumped_parts,
	 *   platforms: [{platform, copies, required_parts, required_roles, parts, installs, issues[]}],
	 *   installs: [{attribute_id, station_id, station_idno, station_name, platform, path, crc32, backed, matches_dump}],
	 *   physical_holdings: [atom...], child_builds, parent_packages,
	 *   issues: [string] (incomplete sets, spare discs), warnings: [string] (installs not backed, etc.),
	 *   surplus_or_orphaned: alias of issues
	 * }
	 */
	public static function auditWork($work_or_id) : array {
		if ($work_or_id instanceof ca_occurrences) {
			$t_work = $work_or_id;
			$work_id = (int)$t_work->getPrimaryKey();
		} else {
			$work_id = (int)$work_or_id;
			$t_work = new ca_occurrences($work_id);
		}
		if (!$work_id || !$t_work->getPrimaryKey()) {
			return ['ok' => false, 'error' => 'Invalid occurrence ID'];
		}
		$db = $t_work->getDb();

		// 1. Builds of this Work, and compilations that contain it
		$child_builds = [];
		$qr = $db->query("SELECT occurrence_id FROM ca_occurrences WHERE parent_id = ? AND deleted = 0", [$work_id]);
		while ($qr->nextRow()) {
			$t_b = new ca_occurrences((int)$qr->get('occurrence_id'));
			$child_builds[] = [
				'occurrence_id' => (int)$t_b->getPrimaryKey(),
				'idno' => $t_b->get('ca_occurrences.idno'),
				'title' => $t_b->get('ca_occurrences.preferred_labels.name'),
				'type' => $t_b->getTypeCode(),
			];
		}
		$parent_packages = [];
		$qr = $db->query("
			SELECT oxo.occurrence_left_id AS package_id
			FROM ca_occurrences_x_occurrences oxo
			JOIN ca_relationship_types rt ON oxo.type_id = rt.type_id
			JOIN ca_occurrences o ON o.occurrence_id = oxo.occurrence_left_id AND o.deleted = 0
			WHERE oxo.occurrence_right_id = ? AND rt.type_code = 'package_contains_work'
		", [$work_id]);
		while ($qr->nextRow()) {
			$t_p = new ca_occurrences((int)$qr->get('package_id'));
			$parent_packages[] = [
				'package_id' => (int)$t_p->getPrimaryKey(),
				'idno' => $t_p->get('ca_occurrences.idno'),
				'title' => $t_p->get('ca_occurrences.preferred_labels.name'),
			];
		}

		// 2. Linked artifacts (this Work, its builds, compilations containing it)
		$scope_ids = array_merge([$work_id], array_column($child_builds, 'occurrence_id'), array_column($parent_packages, 'package_id'));
		$raw_object_ids = [];
		$qr = $db->query("SELECT DISTINCT object_id FROM ca_objects_x_occurrences WHERE occurrence_id IN (?)", [$scope_ids]);
		while ($qr->nextRow()) { $raw_object_ids[] = (int)$qr->get('object_id'); }

		// 3. The parts that carry the game, each counted once
		$atoms = [];
		$seen = [];
		foreach ($raw_object_ids as $oid) {
			if (isset($seen[$oid])) { continue; }
			$t_obj = new ca_objects($oid);
			if (!$t_obj->getPrimaryKey() || (int)$t_obj->get('ca_objects.deleted') === 1) { continue; }
			$seen[$oid] = true;
			$parent_id = (int)$t_obj->get('ca_objects.parent_id');

			if ($parent_id > 0) {
				if (self::isMediaObject($t_obj)) { $atoms[$oid] = self::extractMediaAtomInfo($t_obj, $parent_id); }
				continue;
			}
			$children = $t_obj->getHierarchyChildren() ?: [];
			$media_children = [];
			foreach ($children as $ch) {
				$cid = (int)$ch['object_id'];
				$t_ch = new ca_objects($cid);
				if (!$t_ch->getPrimaryKey() || (int)$t_ch->get('ca_objects.deleted') === 1) { continue; }
				if (self::isMediaObject($t_ch)) { $media_children[$cid] = $t_ch; }
			}
			if ($media_children) {
				// The parent is the set; its media parts are what count.
				foreach ($media_children as $cid => $t_ch) {
					if (isset($seen[$cid])) { continue; }
					$seen[$cid] = true;
					$atoms[$cid] = self::extractMediaAtomInfo($t_ch, $oid);
				}
			} elseif (self::isMediaObject($t_obj, true)) {
				// A loose cartridge or disc, or a release whose only parts are its box and manual.
				$atoms[$oid] = self::extractMediaAtomInfo($t_obj, 0);
			}
		}

		// 4. Complete copies, per platform
		$groups = [];
		foreach ($atoms as $a) { $groups[$a['platform']][] = $a; }
		ksort($groups);

		$platforms = [];
		$issues = [];
		$total = 0;
		foreach ($groups as $plat => $g_atoms) {
			[$required, $roles] = self::releaseShape($g_atoms);
			$g_issues = [];
			if (count($roles) > 1) {
				$buckets = array_fill_keys($roles, 0);
				foreach ($g_atoms as $a) {
					foreach ($roles as $r) {
						if (strcasecmp($a['media_role'], $r) === 0 || stripos($a['name'], $r) !== false) { $buckets[$r]++; break; }
					}
				}
				$copies = min($buckets);
				foreach ($buckets as $r => $n) {
					if ($n === 0) { $g_issues[] = "{$plat}: no '{$r}' disc, so the set is incomplete"; }
					elseif ($copies > 0 && $n > $copies) { $g_issues[] = "{$plat}: " . ($n - $copies) . " spare '{$r}' disc" . ($n - $copies > 1 ? 's' : '') . " without a full set"; }
				}
			} elseif ($required > 1) {
				// Within a release, a disc without a number ("Play Disc") takes the number nobody holds
				// (Discs 2, 3, 4 and a Play Disc are a full set of four).
				$by_release = [];
				foreach ($g_atoms as $k => $a) { $by_release[$a['release_id']][] = $k; }
				foreach ($by_release as $keys) {
					$taken = array_filter(array_map(function ($k) use ($g_atoms) { return $g_atoms[$k]['disc_from_role']; }, $keys));
					if (!$taken) { continue; }
					$free = array_values(array_diff(range(1, $required), $taken));
					$loose = array_values(array_filter($keys, function ($k) use ($g_atoms) { return !$g_atoms[$k]['disc_from_role']; }));
					usort($loose, function ($x, $y) use ($g_atoms) { return $g_atoms[$x]['disc'] <=> $g_atoms[$y]['disc']; });
					foreach ($loose as $k) { $g_atoms[$k]['disc'] = array_shift($free) ?? 0; }
				}
				$buckets = array_fill(1, $required, 0);
				foreach ($g_atoms as $a) {
					if ($a['disc'] >= 1 && $a['disc'] <= $required) { $buckets[$a['disc']]++; }
				}
				$copies = min($buckets);
				foreach ($buckets as $d => $n) {
					if ($n === 0) { $g_issues[] = "{$plat}: disc {$d} of {$required} is missing"; }
					elseif ($copies > 0 && $n > $copies) { $g_issues[] = "{$plat}: " . ($n - $copies) . " spare disc {$d}" . ($n - $copies > 1 ? 's' : '') . " without a full set"; }
				}
			} else {
				$copies = count($g_atoms);
			}
			$total += $copies;
			$issues = array_merge($issues, $g_issues);
			$platforms[$plat] = [
				'platform' => $plat, 'copies' => $copies, 'required_parts' => count($roles) > 1 ? count($roles) : $required,
				'required_roles' => count($roles) > 1 ? $roles : [], 'parts' => count($g_atoms), 'installs' => 0, 'issues' => $g_issues,
			];
		}

		// 5. Installs on the arcade's stations, compared with copies on the same platform
		$installs = self::installsForWorks(array_merge([$work_id], array_column($child_builds, 'occurrence_id')), $db);
		$warnings = [];
		$used = [];
		foreach ($installs as &$in) {
			$plat = $in['install_platform'];
			if ($plat === '') {
				// Use the station's platform; with several, the one the lab holds copies for.
				$cands = $in['station_platforms'];
				$plat = count($cands) === 1 ? $cands[0] : '';
				foreach ($cands as $c) { if (isset($platforms[$c])) { $plat = $c; break; } }
			}
			$in['platform'] = $plat;
			if ($plat === '') {
				$in['backed'] = false;
				$in['matches_dump'] = false;
				$warnings[] = "{$in['station_name']}: can't tell which platform's version is installed. Set the platform on the station or on the install.";
				continue;
			}
			$have = $platforms[$plat]['copies'] ?? 0;
			$used[$plat] = ($used[$plat] ?? 0) + 1;
			if (isset($platforms[$plat])) { $platforms[$plat]['installs']++; }
			$in['backed'] = $used[$plat] <= $have;
			$dumps = [];
			foreach ($groups[$plat] ?? [] as $a) { if ($a['dumped_crc32'] !== '') { $dumps[] = $a['dumped_crc32']; } }
			$in['matches_dump'] = ($in['crc32'] !== '' && in_array($in['crc32'], $dumps, true));
			if ($in['crc32'] !== '' && $dumps && !$in['matches_dump']) {
				$warnings[] = "{$in['station_name']}: the installed file's checksum doesn't match any of the lab's {$plat} dumps.";
			}
		}
		unset($in);
		foreach ($used as $plat => $n) {
			$have = $platforms[$plat]['copies'] ?? 0;
			if ($n > $have) {
				$warnings[] = $have === 0
					? "Installed on {$n} station" . ($n > 1 ? 's' : '') . " for {$plat}, but the lab holds no complete {$plat} copy."
					: "Installed on {$n} stations for {$plat}, but the lab holds only {$have} complete {$plat} " . ($have === 1 ? 'copy' : 'copies') . '.';
			}
		}

		$dumped = 0;
		foreach ($atoms as $a) { if ($a['dumped_crc32'] !== '' || $a['dumped_md5'] !== '') { $dumped++; } }

		return [
			'ok' => true,
			'work_id' => $work_id,
			'work_title' => $t_work->get('ca_occurrences.preferred_labels.name'),
			'work_idno' => $t_work->get('ca_occurrences.idno'),
			'work_type' => $t_work->getTypeCode(),
			'total_playable_copies' => $total,
			'is_playable' => $total > 0,
			'dumped_parts' => $dumped,
			'platforms' => array_values($platforms),
			'installs' => $installs,
			'physical_holdings' => array_values($atoms),
			'child_builds' => $child_builds,
			'parent_packages' => $parent_packages,
			'issues' => $issues,
			'surplus_or_orphaned' => $issues,
			'warnings' => $warnings,
		];
	}

	/**
	 * The installs recorded on one station, each with whether it is backed (from its Work's audit).
	 */
	public static function auditStation(ca_objects $t_station) : array {
		$out = [];
		$sid = (int)$t_station->getPrimaryKey();
		$audits = [];
		foreach (self::installsOnStation($sid, $t_station->getDb()) as $row) {
			$wid = $row['work_id'];
			if (!isset($audits[$wid])) { $audits[$wid] = self::auditWork($wid); }
			$match = null;
			foreach ($audits[$wid]['installs'] ?? [] as $in) {
				if ($in['attribute_id'] === $row['attribute_id']) { $match = $in; break; }
			}
			$out[] = [
				'work_id' => $wid,
				'title' => $audits[$wid]['work_title'] ?? '(missing Work)',
				'platform' => $match['platform'] ?? '',
				'path' => $row['path'],
				'backed' => (bool)($match['backed'] ?? false),
				'matches_dump' => (bool)($match['matches_dump'] ?? false),
				'copies' => (int)($audits[$wid]['total_playable_copies'] ?? 0),
			];
		}
		return $out;
	}

	/** Has any station recorded an install yet? (The panel stays quiet about stations until then.) */
	public static function stationsRecorded() : bool {
		static $yes = null;
		if ($yes === null) {
			$db = new Db();
			$e = self::elementIds($db);
			$yes = !empty($e['arcade_installs'])
				&& (bool)$db->query("SELECT 1 FROM ca_attributes a JOIN ca_objects o ON o.object_id = a.row_id AND o.deleted = 0 WHERE a.table_num = 57 AND a.element_id = ? LIMIT 1", [$e['arcade_installs']])->nextRow();
		}
		return $yes;
	}

	// ------------------------------------------------------------------------------------------

	protected static function elementIds($db) : array {
		if (self::$element_ids === null) {
			self::$element_ids = [];
			$qr = $db->query("SELECT element_code, element_id FROM ca_metadata_elements WHERE element_code IN ('arcade_installs','install_work','install_platform','install_path','install_crc32')");
			while ($qr->nextRow()) { self::$element_ids[$qr->get('element_code')] = (int)$qr->get('element_id'); }
		}
		return self::$element_ids;
	}

	/** Raw install rows for some Works: attribute_id, station_id, work_id, platform item, path, crc32. */
	protected static function installRows($db, string $where, array $params) : array {
		$e = self::elementIds($db);
		if (empty($e['install_work'])) { return []; }
		$qr = $db->query("
			SELECT a.attribute_id, a.row_id AS station_id, w.value_integer1 AS work_id
			FROM ca_attributes a
			JOIN ca_attribute_values w ON w.attribute_id = a.attribute_id AND w.element_id = ?
			JOIN ca_objects s ON s.object_id = a.row_id AND s.deleted = 0
			WHERE a.table_num = 57 AND a.element_id = ? AND {$where}
			ORDER BY a.row_id, a.attribute_id
		", array_merge([$e['install_work'], $e['arcade_installs']], $params));
		$rows = [];
		while ($qr->nextRow()) {
			$rows[(int)$qr->get('attribute_id')] = [
				'attribute_id' => (int)$qr->get('attribute_id'), 'station_id' => (int)$qr->get('station_id'),
				'work_id' => (int)$qr->get('work_id'), 'platform_item_id' => 0, 'path' => '', 'crc32' => '',
			];
		}
		if (!$rows) { return []; }
		$qr = $db->query("SELECT attribute_id, element_id, item_id, value_longtext1 FROM ca_attribute_values WHERE attribute_id IN (?)", [array_keys($rows)]);
		while ($qr->nextRow()) {
			$aid = (int)$qr->get('attribute_id');
			$el = (int)$qr->get('element_id');
			if ($el === ($e['install_platform'] ?? -1)) { $rows[$aid]['platform_item_id'] = (int)$qr->get('item_id'); }
			elseif ($el === ($e['install_path'] ?? -1)) { $rows[$aid]['path'] = trim((string)$qr->get('value_longtext1')); }
			elseif ($el === ($e['install_crc32'] ?? -1)) { $rows[$aid]['crc32'] = strtoupper(trim((string)$qr->get('value_longtext1'))); }
		}
		return array_values($rows);
	}

	protected static function installsOnStation(int $station_id, $db) : array {
		return self::installRows($db, 'a.row_id = ?', [$station_id]);
	}

	protected static function installsForWorks(array $work_ids, $db) : array {
		$out = [];
		$stations = [];
		foreach (self::installRows($db, 'w.value_integer1 IN (?)', [array_map('intval', $work_ids)]) as $r) {
			$sid = $r['station_id'];
			if (!isset($stations[$sid])) {
				$t_s = new ca_objects($sid);
				$stations[$sid] = [
					'idno' => (string)$t_s->get('ca_objects.idno'),
					'name' => (string)$t_s->get('ca_objects.preferred_labels.name'),
					'platforms' => self::platformNames($t_s),
				];
			}
			$out[] = [
				'attribute_id' => $r['attribute_id'],
				'station_id' => $sid,
				'station_idno' => $stations[$sid]['idno'],
				'station_name' => $stations[$sid]['name'],
				'station_platforms' => $stations[$sid]['platforms'],
				'install_platform' => $r['platform_item_id'] ? (string)caGetListItemByIDForDisplay($r['platform_item_id']) : '',
				'platform' => '',
				'path' => $r['path'],
				'crc32' => $r['crc32'],
				'backed' => false,
				'matches_dump' => false,
			];
		}
		return $out;
	}

	/** Platform names on an artifact, as displayed. */
	protected static function platformNames(ca_objects $t_obj) : array {
		$vals = $t_obj->get('ca_objects.platform', ['convertCodesToDisplayText' => true, 'returnAsArray' => true]) ?: [];
		return array_values(array_unique(array_filter(array_map('trim', array_map('strval', $vals)))));
	}

	/**
	 * Disc count and named discs for a platform group: the largest declared on its releases, or
	 * the highest "Disc N" held.
	 */
	protected static function releaseShape(array $atoms) : array {
		$required = 1;
		$roles = [];
		foreach ($atoms as $a) {
			if ($a['release_id'] && !isset(self::$release_cache[$a['release_id']])) {
				$t_r = new ca_objects($a['release_id']);
				$raw_roles = (string)$t_r->get('ca_objects.media_roles');
				self::$release_cache[$a['release_id']] = [
					'count' => (int)$t_r->get('ca_objects.media_part_count'),
					'roles' => array_values(array_filter(array_map('trim', preg_split('/[,;\n]+/', $raw_roles)))),
				];
			}
			$decl = $a['release_id'] ? self::$release_cache[$a['release_id']] : ['count' => 0, 'roles' => []];
			$required = max($required, $decl['count'], $a['disc_from_role']);
			if (count($decl['roles']) > count($roles)) { $roles = $decl['roles']; }
		}
		return [$required, $roles];
	}

	/**
	 * Resolve ca_objects.part_code to its list item idno ('A'-'F').
	 */
	public static function resolvePartCodeIdno(ca_objects $t_obj) : string {
		$raw = trim((string)$t_obj->get('ca_objects.part_code', ['convertCodesToDisplayText' => false]));
		if ($raw === '') { return ''; }
		if (ctype_digit($raw)) {
			$idno = function_exists('caGetListItemIdno') ? trim((string)caGetListItemIdno((int)$raw)) : '';
			if ($idno === '' && ($db = $t_obj->getDb())) {
				$qr = $db->query("SELECT idno FROM ca_list_items WHERE item_id = ? LIMIT 1", [(int)$raw]);
				if ($qr->nextRow()) { $idno = trim((string)$qr->get('idno')); }
			}
			if ($idno !== '') { return strtoupper($idno); }
		}
		if (preg_match('/^([A-F])\b/i', $raw, $m)) { return strtoupper($m[1]); }
		return strtoupper($raw);
	}

	/**
	 * Does this artifact carry the game? Content parts (A) and game releases do; otherwise judge by
	 * name, but never a case, box, manual or cleaner.
	 */
	public static function isMediaObject(ca_objects $t_obj, bool $is_top_level = false) : bool {
		$type = $t_obj->getTypeCode();
		if ($type === 'part_a_content' || $type === 'game_release') { return true; }
		if (!$is_top_level && self::resolvePartCodeIdno($t_obj) === 'A') { return true; }
		$name = strtolower((string)$t_obj->get('ca_objects.preferred_labels.name'));
		if (preg_match('/\b(case|sleeve|holder|cleaner|cleaning|storage|box|manual|insert|poster)\b/', $name)) { return false; }
		return (bool)preg_match('/\b(cartridge|cart|disc|disk|floppy|cassette|cd-rom|dvd-rom|umd|game card)\b/', $name);
	}

	protected static function extractMediaAtomInfo(ca_objects $t_obj, int $parent_id) : array {
		$name = (string)$t_obj->get('ca_objects.preferred_labels.name');
		if (preg_match('/^\[.*?\]\s*(.*)$/', $name, $m)) { $name = trim($m[1]); }

		$platforms = self::platformNames($t_obj);
		if (!$platforms && $parent_id) { $platforms = self::platformNames(new ca_objects($parent_id)); }
		$platform = $platforms ? join(' / ', $platforms) : self::UNKNOWN_PLATFORM;

		$role = trim((string)$t_obj->get('ca_objects.media_role'));
		$disc_from_role = preg_match('/^(?:disc|disk|cd|cart(?:ridge)?)\s*#?\s*(\d+)\b/i', $role, $m) ? (int)$m[1] : 0;
		$seq = (int)$t_obj->get('ca_objects.part_sequence');
		if ($seq <= 0 && preg_match('/(?:disc|disk|cart|part)\s*#?\s*([0-9]+)/i', $name, $sm)) { $seq = (int)$sm[1]; }
		$disc = $disc_from_role ?: ($seq > 0 ? $seq : 1);

		$loc = $t_obj->get('ca_storage_locations.preferred_labels', ['delimiter' => ' → ']);
		if (!$loc && $parent_id) { $loc = (new ca_objects($parent_id))->get('ca_storage_locations.preferred_labels', ['delimiter' => ' → ']); }

		return [
			'object_id' => (int)$t_obj->getPrimaryKey(),
			'release_id' => $parent_id ?: (int)$t_obj->getPrimaryKey(),
			'idno' => (string)$t_obj->get('ca_objects.idno'),
			'name' => $name,
			'platform' => $platform,
			'part_code' => self::resolvePartCodeIdno($t_obj),
			'disc' => $disc,
			'disc_from_role' => $disc_from_role,
			'media_role' => $role,
			'location' => $loc ?: 'No shelf recorded',
			'dumped_md5' => strtolower(trim((string)$t_obj->get('ca_objects.rom_md5'))),
			'dumped_crc32' => strtoupper(trim((string)$t_obj->get('ca_objects.rom_crc32'))),
		];
	}
}
