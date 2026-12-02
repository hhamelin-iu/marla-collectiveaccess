<?php
/**
 * migrate_existing_entries_to_new_structure.php
 *
 * Migrates existing catalog entries in MARLA to reflect the modernized
 * 6-tier metadata architecture and component naming standard:
 *
 * 1. CHILD PART LABELS & ROLES:
 *    - Standardizes Part A (Media) labels to "Game Disc" or "Game Cartridge" (removes "Game Cart", "Game Disc / Cart").
 *    - Ensures all Part A parts have an explicit `media_role` attribute (e.g. "Primary Media", "Disc 1", etc.).
 *    - Standardizes Part B (Packaging) labels from "Game Box / Keep Case" to "Game Box / Case".
 *    - Standardizes Part C (Manual) labels from generic "Game Manual" / "Manual" / "Instruction Booklet" to "Instruction Manual".
 *
 * 2. COMPILATION PACKAGES & WORK CONTAINMENT:
 *    - Upgrades retail bundle and compilation occurrences from `software_ip` to `software_package`.
 *    - Establishes `package_contains_work` relationships (table 69, rel_id 112) linking the package
 *      to its constituent `software_ip` playable works.
 *    - Creates missing constituent works where necessary and links them.
 */

define('__CA_APP_MODE__', 'CLI');
require_once(file_exists(__DIR__ . '/setup.php') ? __DIR__ . '/setup.php' : '/var/www/html/setup.php');

$db = new Db();
$locale_id = ca_locales::getDefaultCataloguingLocaleID() ?: 1;

echo "====================================================================\n";
echo "MARLA: MIGRATING EXISTING ENTRIES TO NEW METADATA STRUCTURE\n";
echo "====================================================================\n\n";

// --- STEP 1: Standardize Child Part Labels and Attributes -----------------
echo "=== STEP 1: Standardizing Child Part Labels and Attributes ===\n";

$qr_parts = $db->query("
    SELECT o.object_id, o.idno, o.parent_id, li.idno AS type_idno, l.label_id, l.name
    FROM ca_objects o
    JOIN ca_list_items li ON li.item_id = o.type_id
    JOIN ca_object_labels l ON l.object_id = o.object_id AND l.is_preferred = 1
    WHERE o.deleted = 0 AND li.idno IN ('part_a_content', 'part_b_box', 'part_c_manual')
    ORDER BY o.object_id ASC
");

$updated_parts = 0;
$updated_roles = 0;

while ($qr_parts->nextRow()) {
    $oid = (int)$qr_parts->get('object_id');
    $type_idno = $qr_parts->get('type_idno');
    $label_id = (int)$qr_parts->get('label_id');
    $current_name = (string)$qr_parts->get('name');

    // Extract title prefix if in "[Game Title] Suffix" format
    $prefix = '';
    $suffix = $current_name;
    if (preg_match('/^(\[[^\]]+\]\s*)(.*)$/', $current_name, $m)) {
        $prefix = $m[1];
        $suffix = trim($m[2]);
    }

    $new_suffix = $suffix;

    if ($type_idno === 'part_a_content') {
        // Part A: Media Carrier
        if ($suffix === 'Game Cart') {
            $new_suffix = 'Game Cartridge';
        } elseif ($suffix === 'Game Cart 1') {
            $new_suffix = 'Game Cartridge 1';
        } elseif ($suffix === 'Game Cart 2') {
            $new_suffix = 'Game Cartridge 2';
        } elseif ($suffix === 'Game Disc / Cart') {
            $new_suffix = 'Game Disc';
        } elseif ($suffix === 'Disc ?') {
            $new_suffix = 'Disc 1';
        }

        // Ensure media_role is set
        $t_obj = new ca_objects($oid);
        $role = $t_obj->get('ca_objects.media_role');
        if (!$role) {
            $inferred_role = 'Primary Media';
            if (preg_match('/(?:Disc|Cartridge)\s*(\d+)/i', $new_suffix, $rm)) {
                $inferred_role = 'Disc ' . $rm[1];
            } elseif (stripos($new_suffix, 'Disc') !== false) {
                $inferred_role = 'Primary Media';
            }
            $t_obj->setMode(ACCESS_WRITE);
            $t_obj->addAttribute(['media_role' => $inferred_role], 'media_role');
            $t_obj->update();
            $updated_roles++;
        }
    } elseif ($type_idno === 'part_b_box') {
        // Part B: Packaging
        if ($suffix === 'Game Box / Keep Case') {
            $new_suffix = 'Game Box / Case';
        }
    } elseif ($type_idno === 'part_c_manual') {
        // Part C: Manuals (only standardize generic manual names, keep ephemera like inserts)
        if (in_array($suffix, ['Game Manual', 'Instruction Booklet', 'Manual'])) {
            $new_suffix = 'Instruction Manual';
        }
    }

    if ($new_suffix !== $suffix) {
        $new_full_name = $prefix . $new_suffix;
        $db->query("UPDATE ca_object_labels SET name = ? WHERE label_id = ?", [$new_full_name, $label_id]);
        echo "  Updated [{$type_idno}] #{$oid}: '{$current_name}' -> '{$new_full_name}'\n";
        $updated_parts++;
    }
}

echo "Step 1 Complete: {$updated_parts} part labels standardized, {$updated_roles} media_roles populated.\n\n";

// --- STEP 2: Upgrading Compilations to software_package & Linking Works ---
echo "=== STEP 2: Upgrading Compilations to software_package & Linking Contained Works ===\n";

$pkg_type_id = (int)caGetListItemID('occurrence_types', 'software_package');
$work_type_id = (int)caGetListItemID('occurrence_types', 'software_ip');

if (!$pkg_type_id) {
    die("ERROR: software_package occurrence type not found!\n");
}

/**
 * Mapping of known compilations in the catalog to their constituent playable works
 */
$compilations_map = [
    391 => [
        'title' => 'Namco Museum',
        'works' => ['Pac-Man', 'Galaga', 'Galaxian', 'Dig Dug', 'Pole Position', 'Rally-X']
    ],
    151 => [
        'title' => 'Namco Museum: Virtual Arcade',
        'works' => ['Pac-Man', 'Galaga', 'Dig Dug', 'Xevious', 'Mappy', 'Ridge Racer']
    ],
    418 => [
        'title' => 'Sonic Mega Collection Plus',
        'works' => ['Sonic the Hedgehog', 'Sonic the Hedgehog 2', 'Sonic the Hedgehog 3', 'Sonic & Knuckles']
    ],
    446 => [
        'title' => 'Sega GT 2002 & JSRF: Jet Set Radio Future',
        'works' => ['Sega GT 2002', 'Jet Set Radio Future']
    ],
    454 => [
        'title' => "Kirby's Dream Collection: Special Edition",
        'works' => ["Kirby's Dream Land", "Kirby's Adventure", "Kirby's Dream Land 2", "Kirby Super Star", "Kirby's Dream Land 3", "Kirby 64: The Crystal Shards"]
    ],
    462 => [
        'title' => 'Metroid Prime Trilogy',
        'works' => ['Metroid Prime', 'Metroid Prime 2: Echoes', 'Metroid Prime 3: Corruption']
    ],
    303 => [
        'title' => 'Tetris & Dr. Mario',
        'works' => ['Tetris', 'Dr. Mario']
    ],
    601 => [
        'title' => 'Pac-Man Collection',
        'works' => ['Pac-Man', 'Pac-Attack', 'Pac-Man Arrangement', 'Pac-Mania']
    ],
    55 => [
        'title' => 'Die Hard Trilogy',
        'works' => ['Die Hard', 'Die Hard 2: Die Harder', 'Die Hard with a Vengeance']
    ],
    65 => [
        'title' => "Dragon's Lair Trilogy",
        'works' => ["Dragon's Lair", "Dragon's Lair II: Time Warp", 'Space Ace']
    ],
    496 => [
        'title' => 'Guitar Hero I & II Dual Pack',
        'works' => ['Guitar Hero', 'Guitar Hero II']
    ]
];

function findOrCreatePlayableWork($title, $pkg_occ, $work_type_id, $locale_id) {
    global $db;
    $title = trim($title);
    $qr = $db->query("
        SELECT o.occurrence_id 
        FROM ca_occurrences o
        JOIN ca_occurrence_labels l ON l.occurrence_id = o.occurrence_id AND l.is_preferred = 1
        WHERE o.deleted = 0 AND l.name = ?
        LIMIT 1
    ", [$title]);

    if ($qr->nextRow()) {
        return (int)$qr->get('occurrence_id');
    }

    // Create Work with random 8-char idno stub
    $idno = substr(md5($title . time() . mt_rand()), 0, 8);
    $t_w = new ca_occurrences();
    $t_w->setMode(ACCESS_WRITE);
    $t_w->set([
        'type_id' => $work_type_id,
        'idno' => $idno,
        'status' => 0,
        'access' => 1
    ]);
    // Inherit platform from package
    $plat = $pkg_occ->get('ca_occurrences.platform');
    if ($plat) {
        $t_w->addAttribute(['platform' => $plat], 'platform');
    }
    $t_w->insert();
    if ($t_w->numErrors()) {
        echo "    Warning: Failed to create work '{$title}': " . join('; ', $t_w->getErrors()) . "\n";
        return null;
    }
    $wid = (int)$t_w->getPrimaryKey();
    $t_w->addLabel(['name' => $title], $locale_id, null, true);
    echo "    Created missing Playable Work '{$title}' (id={$wid})\n";
    return $wid;
}

$pkgs_upgraded = 0;
$links_created = 0;

foreach ($compilations_map as $pkg_id => $data) {
    $t_pkg = new ca_occurrences($pkg_id);
    if (!$t_pkg->getPrimaryKey()) {
        continue;
    }

    // 1. Upgrade type to software_package
    if ($t_pkg->getTypeCode() !== 'software_package') {
        $t_pkg->setMode(ACCESS_WRITE);
        $t_pkg->changeType('software_package');
        if ($t_pkg->numErrors()) {
            echo "  Error upgrading {$data['title']}: " . join('; ', $t_pkg->getErrors()) . "\n";
            continue;
        }
        echo "  Upgraded #{$pkg_id} '{$data['title']}' to software_package\n";
        $pkgs_upgraded++;
    }

    // 2. Link constituent works via package_contains_work
    foreach ($data['works'] as $w_title) {
        $wid = findOrCreatePlayableWork($w_title, $t_pkg, $work_type_id, $locale_id);
        if (!$wid) {
            continue;
        }

        // Check if relationship already exists
        $qr_rel = $db->query("
            SELECT relation_id FROM ca_occurrences_x_occurrences
            WHERE occurrence_left_id = ? AND occurrence_right_id = ?
        ", [$pkg_id, $wid]);

        if (!$qr_rel->nextRow()) {
            $t_pkg->setMode(ACCESS_WRITE);
            $t_pkg->addRelationship('ca_occurrences', $wid, 'package_contains_work');
            $t_pkg->update();
            if ($t_pkg->numErrors()) {
                echo "    Error linking {$data['title']} -> {$w_title}: " . join('; ', $t_pkg->getErrors()) . "\n";
            } else {
                echo "    Linked {$data['title']} (Package) -> {$w_title} (Work)\n";
                $links_created++;
            }
        }
    }
}

echo "Step 2 Complete: {$pkgs_upgraded} packages upgraded, {$links_created} containment relationships established.\n\n";

echo "====================================================================\n";
echo "MIGRATION COMPLETED SUCCESSFULLY!\n";
echo "====================================================================\n";
