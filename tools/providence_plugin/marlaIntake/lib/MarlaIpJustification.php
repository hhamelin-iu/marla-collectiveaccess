<?php
/**
 * MarlaIpJustification.php
 *
 * MARLA Legal & Archival IP Justification Engine
 *
 * Evaluates physical-to-digital software execution rights:
 * 1. Parent/Child Deduplication: Ensures parent artifacts and child media parts
 *    are never double-counted.
 * 2. Multi-Media Set Completeness: Handles multi-disc/cart sets via semantic roles
 *    (e.g. "Leon Disc", "Claire Disc") or ordinal indices (Discs 1..N).
 * 3. Package & Compilation Propagation: Commercial packages (e.g. "Namco Museum",
 *    "The Orange Box") automatically propagate justifications to their contained works.
 * 4. Dual-Resolution Matching: Distinguishes 100% Cryptographic Binary Matches
 *    (via Sanni OSCR V5 hashes) from Title-Level Fair Use justifications.
 * 5. Flashcart & Kiosk Reconciliation: Audits whether games installed on lab flashcarts
 *    are legally backed by authentic physical holdings in the lab.
 */

class MarlaIpJustification {

    /**
     * Cache table numbers for speed
     */
    protected static $table_objects = 57;
    protected static $table_occurrences = 67;
    protected static $table_occ_x_occ = 69;

    /**
     * Compute full IP justification audit for a given Playable Work (ca_occurrences)
     *
     * @param int|ca_occurrences $work_or_id Occurrence ID or loaded ca_occurrences model
     * @return array Detailed audit structure
     */
    public static function auditWork($work_or_id) {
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

        $work_title = $t_work->get('ca_occurrences.preferred_labels.name');
        $work_idno = $t_work->get('ca_occurrences.idno');
        $work_type = $t_work->getTypeCode();
        $work_platform = $t_work->get('ca_occurrences.platform', ['convertCodesToDisplayText' => true, 'delimiter' => ', ']);
        
        $work_md5 = strtolower(trim((string)$t_work->get('ca_occurrences.rom_md5')));
        $work_sha1 = strtolower(trim((string)$t_work->get('ca_occurrences.rom_sha1')));
        $work_crc32 = strtoupper(trim((string)$t_work->get('ca_occurrences.rom_crc32')));
        $rom_installed = (string)$t_work->get('ca_occurrences.rom_installed_flag');
        $is_installed = in_array(strtolower($rom_installed), ['1', 'yes', 'y', 'true']);
        $flashcart_path = trim((string)$t_work->get('ca_occurrences.flashcart_path'));

        // Required media definition
        $raw_part_count = (int)$t_work->get('ca_occurrences.media_part_count');
        $required_count = $raw_part_count > 0 ? $raw_part_count : 1;
        $raw_roles = (string)$t_work->get('ca_occurrences.media_roles');
        $required_roles = [];
        if (!empty($raw_roles)) {
            $tokens = preg_split('/[,;\n]+/', $raw_roles);
            foreach ($tokens as $tok) {
                $tok = trim($tok);
                if ($tok) { $required_roles[] = $tok; }
            }
        }
        if (count($required_roles) > 0) {
            $required_count = count($required_roles);
        }

        $db = $t_work->getDb();

        // 1. Gather all Child Builds (if this is a parent work)
        $child_builds = [];
        $qr_children = $db->query("
            SELECT occurrence_id, idno 
            FROM ca_occurrences 
            WHERE parent_id = ? AND deleted = 0
        ", [$work_id]);
        while ($qr_children->nextRow()) {
            $bid = (int)$qr_children->get('occurrence_id');
            $t_b = new ca_occurrences($bid);
            $child_builds[] = [
                'occurrence_id' => $bid,
                'idno' => $t_b->get('ca_occurrences.idno'),
                'title' => $t_b->get('ca_occurrences.preferred_labels.name'),
                'type' => $t_b->getTypeCode(),
                'md5' => strtolower(trim((string)$t_b->get('ca_occurrences.rom_md5'))),
                'crc32' => strtoupper(trim((string)$t_b->get('ca_occurrences.rom_crc32'))),
                'installed' => in_array(strtolower((string)$t_b->get('ca_occurrences.rom_installed_flag')), ['1', 'yes', 'y', 'true']),
                'flashcart_path' => trim((string)$t_b->get('ca_occurrences.flashcart_path')),
            ];
        }

        // 2. Gather Parent Packages (compilations containing this work via package_contains_work)
        $parent_packages = [];
        $qr_pkgs = $db->query("
            SELECT oxo.occurrence_left_id AS package_id
            FROM ca_occurrences_x_occurrences oxo
            JOIN ca_relationship_types rt ON oxo.type_id = rt.type_id
            WHERE oxo.occurrence_right_id = ? AND rt.type_code = 'package_contains_work'
        ", [$work_id]);
        while ($qr_pkgs->nextRow()) {
            $pid = (int)$qr_pkgs->get('package_id');
            $t_p = new ca_occurrences($pid);
            if ($t_p->getPrimaryKey()) {
                $parent_packages[] = [
                    'package_id' => $pid,
                    'idno' => $t_p->get('ca_occurrences.idno'),
                    'title' => $t_p->get('ca_occurrences.preferred_labels.name'),
                    'platform' => $t_p->get('ca_occurrences.platform', ['convertCodesToDisplayText' => true]),
                ];
            }
        }

        // 3. Collect Raw Linked Physical Objects (Direct + Child Builds + Parent Packages)
        $occurrence_scope_ids = array_merge([$work_id], array_column($child_builds, 'occurrence_id'), array_column($parent_packages, 'package_id'));
        $raw_object_ids = [];
        if (count($occurrence_scope_ids) > 0) {
            $in_clause = join(',', array_map('intval', $occurrence_scope_ids));
            $qr_objs = $db->query("
                SELECT DISTINCT object_id, occurrence_id 
                FROM ca_objects_x_occurrences 
                WHERE occurrence_id IN ({$in_clause})
            ");
            while ($qr_objs->nextRow()) {
                $raw_object_ids[(int)$qr_objs->get('object_id')][] = (int)$qr_objs->get('occurrence_id');
            }
        }

        // 4. Resolve Physical Media Atoms (Enforce Deduplication Invariant)
        $media_atoms = [];
        $processed_objects = [];

        foreach (array_keys($raw_object_ids) as $oid) {
            if (isset($processed_objects[$oid])) { continue; }
            $t_obj = new ca_objects($oid);
            if (!$t_obj->getPrimaryKey() || (int)$t_obj->get('ca_objects.deleted') === 1) { continue; }

            $parent_id = (int)$t_obj->get('ca_objects.parent_id');
            $obj_type = $t_obj->getTypeCode();
            $part_code = self::resolvePartCodeIdno($t_obj);

            if ($parent_id > 0) {
                // It is a child component part
                if ($part_code === 'A' || $obj_type === 'part_a_content' || self::isMediaObject($t_obj)) {
                    $media_atoms[$oid] = self::extractMediaAtomInfo($t_obj, 'child_part');
                }
                $processed_objects[$oid] = true;
            } else {
                // It is a parent artifact
                $children = $t_obj->getHierarchyChildren();
                if (is_array($children) && count($children) > 0) {
                    // Parent has child parts: ignore parent to prevent double-counting, evaluate children
                    foreach ($children as $ch) {
                        $ch_id = (int)$ch['object_id'];
                        if (isset($processed_objects[$ch_id])) { continue; }
                        $t_ch = new ca_objects($ch_id);
                        $ch_part_code = self::resolvePartCodeIdno($t_ch);
                        $ch_type = $t_ch->getTypeCode();
                        if ($ch_part_code === 'A' || $ch_type === 'part_a_content' || self::isMediaObject($t_ch)) {
                            $media_atoms[$ch_id] = self::extractMediaAtomInfo($t_ch, 'part_of_parent_' . $oid);
                        }
                        $processed_objects[$ch_id] = true;
                    }
                    $processed_objects[$oid] = true;
                } else {
                    // Parent has NO children (standalone flat loose cart or disc)
                    if ($obj_type === 'game_release' || $obj_type === 'part_a_content' || self::isMediaObject($t_obj)) {
                        $media_atoms[$oid] = self::extractMediaAtomInfo($t_obj, 'standalone_parent');
                    }
                    $processed_objects[$oid] = true;
                }
            }
        }

        // 5. Evaluate Multi-Part / Role Matching
        $role_buckets = [];
        $seq_buckets = [];
        $exact_binary_count = 0;
        $title_level_count = 0;

        // Build comparison hash pool (work hashes + all child build hashes)
        $known_md5s = array_filter(array_merge([$work_md5], array_column($child_builds, 'md5')));
        $known_crc32s = array_filter(array_merge([$work_crc32], array_column($child_builds, 'crc32')));

        foreach ($media_atoms as $atom) {
            // Check cryptographic match
            $is_exact = false;
            if (!empty($atom['dumped_md5']) && in_array($atom['dumped_md5'], $known_md5s, true)) {
                $is_exact = true;
            } elseif (!empty($atom['dumped_crc32']) && in_array($atom['dumped_crc32'], $known_crc32s, true)) {
                $is_exact = true;
            }

            if ($is_exact) {
                $exact_binary_count++;
                $atom['match_quality'] = 'exact_binary';
            } else {
                $title_level_count++;
                $atom['match_quality'] = 'title_level';
            }

            // Role assignment
            $assigned_role = $atom['media_role'];
            if (!$assigned_role) {
                // If named roles exist, try matching by title regex
                foreach ($required_roles as $r_target) {
                    if (stripos($atom['name'], $r_target) !== false) {
                        $assigned_role = $r_target;
                        break;
                    }
                }
            }
            if (!$assigned_role) {
                $assigned_role = 'Primary Media';
            }
            $role_buckets[$assigned_role][] = $atom;

            // Sequence assignment
            $seq = $atom['part_sequence'] > 0 ? $atom['part_sequence'] : 1;
            $seq_buckets[$seq][] = $atom;
        }

        // 6. Calculate Total Playable IP Justifications J(W)
        $total_playable = 0;
        $orphaned_diagnostics = [];

        if (count($required_roles) > 1) {
            // Named role set matching: min(|Bucket(r)|) for all required roles
            $role_counts = [];
            foreach ($required_roles as $r_name) {
                $cnt = isset($role_buckets[$r_name]) ? count($role_buckets[$r_name]) : 0;
                $role_counts[$r_name] = $cnt;
            }
            $total_playable = count($role_counts) > 0 ? min($role_counts) : 0;

            foreach ($role_counts as $r_name => $cnt) {
                if ($cnt < $total_playable || ($total_playable === 0 && $cnt > 0)) {
                    $orphaned_diagnostics[] = "Missing complementary parts for role: '{$r_name}' (have {$cnt})";
                }
            }
        } elseif ($required_count > 1) {
            // Numeric sequence matching: min(|Bucket(1..N)|)
            $seq_counts = [];
            for ($s = 1; $s <= $required_count; $s++) {
                $cnt = isset($seq_buckets[$s]) ? count($seq_buckets[$s]) : 0;
                $seq_counts[$s] = $cnt;
            }
            $total_playable = count($seq_counts) > 0 ? min($seq_counts) : 0;

            for ($s = 1; $s <= $required_count; $s++) {
                if ($seq_counts[$s] == 0) {
                    $orphaned_diagnostics[] = "Missing required Part / Disc {$s} of {$required_count}";
                } elseif ($seq_counts[$s] > $total_playable) {
                    $surplus = $seq_counts[$s] - $total_playable;
                    $orphaned_diagnostics[] = "Holding {$surplus} surplus / un-paired copy of Disc {$s}";
                }
            }
        } else {
            // Standard single-media title
            $total_playable = count($media_atoms);
        }

        // 7. Flashcart & Legal Reconciliation
        $warnings = [];
        if ($is_installed) {
            if ($total_playable === 0) {
                $warnings[] = "UNJUSTIFIED FLASHCART DEPLOYMENT: Game is marked installed on lab hardware/flashcart ({$flashcart_path}), but MARLA possesses 0 verified physical media justifications!";
            } elseif ($exact_binary_count === 0 && $total_playable > 0) {
                $warnings[] = "TITLE-LEVEL JUSTIFICATION: Running on flashcart under library fair use; exact physical cartridge checksum has not been dumped/matched yet.";
            }
        }

        return [
            'ok' => true,
            'work_id' => $work_id,
            'work_title' => $work_title,
            'work_idno' => $work_idno,
            'work_type' => $work_type,
            'platform' => $work_platform,
            'required_media_count' => $required_count,
            'required_media_roles' => $required_roles,
            'total_playable_copies' => $total_playable,
            'exact_binary_copies' => $exact_binary_count,
            'title_level_copies' => $title_level_count,
            'is_playable' => ($total_playable > 0),
            'rom_installed_on_flashcart' => $is_installed,
            'flashcart_path' => $flashcart_path,
            'child_builds' => $child_builds,
            'parent_packages' => $parent_packages,
            'physical_holdings' => array_values($media_atoms),
            'surplus_or_orphaned' => $orphaned_diagnostics,
            'warnings' => $warnings,
            'audit_timestamp' => date('Y-m-d H:i:s')
        ];
    }

    /**
     * Resolve ca_objects.part_code to its normalized list item idno ('A'-'F').
     * Handles raw list item IDs returned by CollectiveAccess when convertCodesToDisplayText is false.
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
        if (preg_match('/^([A-F])\b/i', $raw, $m)) {
            return strtoupper($m[1]);
        }
        return strtoupper($raw);
    }

    /**
     * Check if an object qualifies as a data-bearing media atom
     */
    protected static function isMediaObject(ca_objects $t_obj) {
        $type = $t_obj->getTypeCode();
        if (in_array($type, ['part_a_content', 'game_release'])) {
            return true;
        }
        $name = strtolower($t_obj->get('ca_objects.preferred_labels.name'));
        return (bool)preg_match('/\b(cartridge|cart|disc|disk|floppy|cassette|cd-rom|dvd-rom|umd|game card)\b/i', $name);
    }

    /**
     * Extract structured media atom info from ca_objects
     */
    protected static function extractMediaAtomInfo(ca_objects $t_obj, $context_flag = '') {
        $oid = (int)$t_obj->getPrimaryKey();
        $name = $t_obj->get('ca_objects.preferred_labels.name');
        if (preg_match('/^\[.*?\]\s*(.*)$/', $name, $m)) {
            $name = trim($m[1]);
        }

        $seq = (int)$t_obj->get('ca_objects.part_sequence');
        if ($seq <= 0 && preg_match('/(?:disc|disk|cart|part)\s*#?\s*([0-9]+)/i', $name, $sm)) {
            $seq = (int)$sm[1];
        }

        $loc = $t_obj->get('ca_storage_locations.preferred_labels', ['delimiter' => ' ➔ ']);
        $loc_idno = $t_obj->get('ca_storage_locations.idno', ['delimiter' => ', ']);

        return [
            'object_id' => $oid,
            'idno' => $t_obj->get('ca_objects.idno'),
            'name' => $name,
            'part_code' => self::resolvePartCodeIdno($t_obj),
            'part_sequence' => $seq > 0 ? $seq : 1,
            'media_role' => trim((string)$t_obj->get('ca_objects.media_role')),
            'condition' => $t_obj->get('ca_objects.condition_grade', ['convertCodesToDisplayText' => true]),
            'location' => $loc ?: ($loc_idno ?: 'Unassigned'),
            'dumped_md5' => strtolower(trim((string)$t_obj->get('ca_objects.rom_md5'))),
            'dumped_crc32' => strtoupper(trim((string)$t_obj->get('ca_objects.rom_crc32'))),
            'context_origin' => $context_flag
        ];
    }
}
