<?php
/**
 * align_work_english_titles.php
 * Promotes English canonical titles for Intellectual Works (ca_occurrences)
 * while preserving regional/foreign titles as alternative labels on Works
 * and maintaining regional titles on physical Artifacts (ca_objects).
 */

require_once('/var/www/html/setup.php');

$o_db = new Db();

echo "=== Aligning Intellectual Works (ca_occurrences) to English / Latin Titles ===\n\n";

$va_actions = [
    // 1. Final Fantasy VII (Occ 75)
    [
        'occ_id' => 75,
        'promote_existing' => 'Final Fantasy VII',
        'demote_existing' => 'ファイナルファンタジーVII',
    ],
    // 2. Final Fantasy X (Occ 76)
    [
        'occ_id' => 76,
        'promote_existing' => 'Final Fantasy X',
        'demote_existing' => 'ファイナルファンタジーX',
    ],
    // 3. Hey You, Pikachu! (Occ 101)
    [
        'occ_id' => 101,
        'promote_existing' => 'Hey You, Pikachu!',
        'demote_existing' => 'ピカチュウげんきでちゅう',
    ],
    // 4. Donkey Kong Country (Occ 509)
    [
        'occ_id' => 509,
        'promote_existing' => 'Donkey Kong Country',
        'demote_existing' => 'Super Donkey Kong',
        'add_alts' => ['スーパードンキーコング'],
    ],
    // 5. Donkey Kong Country 2: Diddy's Kong Quest (Occ 510)
    [
        'occ_id' => 510,
        'new_primary' => "Donkey Kong Country 2: Diddy's Kong Quest",
        'demote_existing' => 'Super Donkey Kong 2',
        'add_alts' => ['スーパードンキーコング2 ディクシー&ディディー'],
    ],
    // 6. Donkey Kong Country 3: Dixie Kong's Double Trouble! (Occ 511)
    [
        'occ_id' => 511,
        'new_primary' => "Donkey Kong Country 3: Dixie Kong's Double Trouble!",
        'demote_existing' => 'Super Donkey Kong 3',
        'add_alts' => ['スーパードンキーコング3 謎のクレミス島'],
    ],
    // 7. Donkey Kong Country 2: Diddy's Kong Quest (Occ 792)
    [
        'occ_id' => 792,
        'new_primary' => "Donkey Kong Country 2: Diddy's Kong Quest",
        'demote_existing' => 'Super Donkey Kong 2: Dixie & Diddy',
    ],
    // 8. Mario Power Tennis (Occ 507)
    [
        'occ_id' => 507,
        'new_primary' => 'Mario Power Tennis',
        'demote_existing' => 'Mario Tennis GC',
    ],
    // 9. Bomberman 64 (Occ 785)
    [
        'occ_id' => 785,
        'new_primary' => 'Bomberman 64',
        'demote_existing' => 'Baku Bomberman',
        'add_alts' => ['爆ボンバーマン'],
    ],
    // 10. Sakura Wars (Occ 445)
    [
        'occ_id' => 445,
        'new_primary' => 'Sakura Wars',
        'demote_existing' => 'Sakura Taisen',
        'add_alts' => ['サクラ大戦'],
    ],
    // 11. Banshee's Last Cry (Occ 466)
    [
        'occ_id' => 466,
        'new_primary' => "Banshee's Last Cry",
        'demote_existing' => 'Kamaitachi no Yoru',
        'add_alts' => ['かまいたちの夜'],
    ],
    // 12. Manabou! Igo Kojirou (Occ 576)
    [
        'occ_id' => 576,
        'new_primary' => 'Manabou! Igo Kojirou',
        'demote_existing' => '学ばう！囲碁小次郎',
        'add_alts' => ['Learn Go with Kojiro', '学ぼう！囲碁小次郎'],
    ],
];

foreach ($va_actions as $va_act) {
    $vn_occ_id = $va_act['occ_id'];
    echo "Processing Occurrence ID: {$vn_occ_id}...\n";

    // 1. Demote existing labels to alternate (is_preferred = 0)
    $o_db->query("UPDATE ca_occurrence_labels SET is_preferred = 0 WHERE occurrence_id = ?", $vn_occ_id);

    // 2. If promoting an existing label by name
    if (isset($va_act['promote_existing'])) {
        $vs_prom = $va_act['promote_existing'];
        $qr = $o_db->query("SELECT label_id FROM ca_occurrence_labels WHERE occurrence_id = ? AND name = ?", $vn_occ_id, $vs_prom);
        if ($qr->nextRow()) {
            $vn_label_id = (int)$qr->get('label_id');
            $o_db->query("UPDATE ca_occurrence_labels SET is_preferred = 1 WHERE label_id = ?", $vn_label_id);
            echo "  Promoted existing label '{$vs_prom}' (label_id={$vn_label_id}) to preferred.\n";
        } else {
            // Insert it
            $vs_sort = mb_substr(trim(strtolower($vs_prom)), 0, 100);
            $o_db->query("INSERT INTO ca_occurrence_labels (occurrence_id, locale_id, name, name_sort, is_preferred, source_info, notes, access) VALUES (?, 1, ?, ?, 1, '', '', 1)", $vn_occ_id, $vs_prom, $vs_sort);
            echo "  Created and set preferred label '{$vs_prom}'.\n";
        }
    }

    // 3. If setting a new primary title
    if (isset($va_act['new_primary'])) {
        $vs_prim = $va_act['new_primary'];
        $qr = $o_db->query("SELECT label_id FROM ca_occurrence_labels WHERE occurrence_id = ? AND name = ?", $vn_occ_id, $vs_prim);
        if ($qr->nextRow()) {
            $vn_label_id = (int)$qr->get('label_id');
            $o_db->query("UPDATE ca_occurrence_labels SET is_preferred = 1 WHERE label_id = ?", $vn_label_id);
            echo "  Promoted existing label '{$vs_prim}' (label_id={$vn_label_id}) to preferred.\n";
        } else {
            $vs_sort = mb_substr(trim(strtolower($vs_prim)), 0, 100);
            $o_db->query("INSERT INTO ca_occurrence_labels (occurrence_id, locale_id, name, name_sort, is_preferred, source_info, notes, access) VALUES (?, 1, ?, ?, 1, '', '', 1)", $vn_occ_id, $vs_prim, $vs_sort);
            echo "  Created and set preferred label '{$vs_prim}'.\n";
        }
    }

    // 4. Add any additional alternate labels
    if (isset($va_act['add_alts']) && is_array($va_act['add_alts'])) {
        foreach ($va_act['add_alts'] as $vs_alt) {
            $qr = $o_db->query("SELECT label_id FROM ca_occurrence_labels WHERE occurrence_id = ? AND name = ?", $vn_occ_id, $vs_alt);
            if (!$qr->nextRow()) {
                $vs_sort = mb_substr(trim(strtolower($vs_alt)), 0, 100);
                $o_db->query("INSERT INTO ca_occurrence_labels (occurrence_id, locale_id, name, name_sort, is_preferred, source_info, notes, access) VALUES (?, 1, ?, ?, 0, '', '', 1)", $vn_occ_id, $vs_alt, $vs_sort);
                echo "  Added alternative label '{$vs_alt}'.\n";
            }
        }
    }
}

echo "\nLabel updates complete.\n";
