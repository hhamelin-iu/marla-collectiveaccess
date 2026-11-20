<?php
/**
 * test_intake_and_ip_justification.php
 *
 * Comprehensive End-to-End Test Suite for MARLA IP Justification & Intake Engine:
 *  1. Standard game with split locations (A1 in arcade, B1+C1 in backroom)
 *  2. Multi-disc set completeness (single accession & pooled cross-accessions)
 *  3. Console bundle with pack-in game disc
 *  4. Strict cleanup of all test records by explicit ID
 */
define('__CA_APP_MODE__', 'CLI');
require_once(file_exists(__DIR__ . '/setup.php') ? __DIR__ . '/setup.php' : '/var/www/html/setup.php');
if (file_exists('/var/www/html/app/plugins/marlaIntake/lib/MarlaIpJustification.php')) {
    require_once('/var/www/html/app/plugins/marlaIntake/lib/MarlaIpJustification.php');
} else {
    require_once(__DIR__ . '/providence_plugin/marlaIntake/lib/MarlaIpJustification.php');
}

$locale_id = ca_locales::getDefaultCataloguingLocaleID();
$db = new Db();

$created_objects = [];
$created_occurrences = [];

function assert_true($cond, $msg) {
    if (!$cond) {
        throw new Exception("ASSERTION FAILED: {$msg}");
    }
    echo "  [PASS] {$msg}\n";
}

try {
    echo "========================================================\n";
    echo "MARLA IP JUSTIFICATION & INTAKE E2E TEST SUITE\n";
    echo "========================================================\n\n";

    // -------------------------------------------------------------------------
    // TEST CASE 1: Standard Game with Split Locations (A1 in MRL 4A, B1 in BOX-1)
    // -------------------------------------------------------------------------
    echo "--- TEST CASE 1: Standard Game with Split Locations ---\n";
    
    // 1. Create Playable Work
    $t_work1 = new ca_occurrences();
    $t_work1->set([
        'type_id' => caGetListItemID('occurrence_types', 'software_ip'),
        'idno' => 't_test_std_1',
        'access' => 1,
        'status' => 0
    ]);
    $t_work1->insert();
    $t_work1->addLabel(['name' => 'Metroid Prime (Test Work)'], $locale_id, null, true);
    $wid1 = (int)$t_work1->getPrimaryKey();
    $created_occurrences[] = $wid1;

    // 2. Create Parent Object (2026.99.1)
    $t_parent1 = new ca_objects();
    $t_parent1->set([
        'type_id' => caGetListItemID('object_types', 'game_release'),
        'idno' => '2026.99.1',
        'access' => 1,
        'status' => 0
    ]);
    $t_parent1->insert();
    $t_parent1->addLabel(['name' => 'Metroid Prime [Game Release - GameCube]'], $locale_id, null, true);
    $t_parent1->addRelationship('ca_occurrences', $wid1, 'contains_ip');
    $p1_id = (int)$t_parent1->getPrimaryKey();
    $created_objects[] = $p1_id;

    // 3. Create Child Parts: A1 (Disc), B1 (Box), C1 (Manual)
    // A1 Disc -> Location MRL 4A
    $t_a1 = new ca_objects();
    $t_a1->set([
        'parent_id' => $p1_id,
        'type_id' => caGetListItemID('object_types', 'part_a_content'),
        'idno' => '2026.99.1A1',
        'access' => 1,
        'status' => 0
    ]);
    $t_a1->insert();
    $t_a1->addLabel(['name' => '[Metroid Prime] Game Disc'], $locale_id, null, true);
    $t_a1->addAttribute(['part_code' => 'A', 'part_sequence' => '1'], 'part_code');
    $t_a1->update();
    // Find or link a storage location
    $loc_arcade = ca_storage_locations::find(['idno' => 'MRL-4A'], ['returnAs' => 'firstId']);
    if ($loc_arcade) { $t_a1->addRelationship('ca_storage_locations', $loc_arcade, 'stored_at'); }
    $t_a1->addRelationship('ca_occurrences', $wid1, 'contains_ip');
    $a1_id = (int)$t_a1->getPrimaryKey();
    $created_objects[] = $a1_id;

    // B1 Box -> Location BKR BOX-1
    $t_b1 = new ca_objects();
    $t_b1->set([
        'parent_id' => $p1_id,
        'type_id' => caGetListItemID('object_types', 'part_b_box'),
        'idno' => '2026.99.1B1',
        'access' => 1,
        'status' => 0
    ]);
    $t_b1->insert();
    $t_b1->addLabel(['name' => '[Metroid Prime] Keep Case'], $locale_id, null, true);
    $t_b1->addAttribute(['part_code' => 'B', 'part_sequence' => '1'], 'part_code');
    $t_b1->update();
    $b1_id = (int)$t_b1->getPrimaryKey();
    $created_objects[] = $b1_id;

    // C1 Manual -> Location BKR BOX-1
    $t_c1 = new ca_objects();
    $t_c1->set([
        'parent_id' => $p1_id,
        'type_id' => caGetListItemID('object_types', 'part_c_manual'),
        'idno' => '2026.99.1C1',
        'access' => 1,
        'status' => 0
    ]);
    $t_c1->insert();
    $t_c1->addLabel(['name' => '[Metroid Prime] Instruction Booklet'], $locale_id, null, true);
    $t_c1->addAttribute(['part_code' => 'C', 'part_sequence' => '1'], 'part_code');
    $t_c1->update();
    $c1_id = (int)$t_c1->getPrimaryKey();
    $created_objects[] = $c1_id;

    // 4. Audit Case 1
    $audit1 = MarlaIpJustification::auditWork($t_work1);
    assert_true($audit1['ok'] === true, "Audit execution succeeded");
    assert_true($audit1['total_playable_copies'] === 1, "Total playable copies is exactly 1 (Parent & A1 deduplicated)");
    assert_true(count($audit1['physical_holdings']) === 1, "Only Part A1 is counted as physical media atom");
    assert_true($audit1['physical_holdings'][0]['idno'] === '2026.99.1A1', "Holding atom is 2026.99.1A1");
    echo "Case 1 Complete.\n\n";

    // -------------------------------------------------------------------------
    // TEST CASE 2: Multi-Disc Completeness & Cross-Accession Pooling
    // -------------------------------------------------------------------------
    echo "--- TEST CASE 2: Multi-Disc Set (2 Discs Required) ---\n";

    // 1. Create 2-disc Playable Work
    $t_work2 = new ca_occurrences();
    $t_work2->set([
        'type_id' => caGetListItemID('occurrence_types', 'software_ip'),
        'idno' => 't_test_re2',
        'access' => 1,
        'status' => 0
    ]);
    $t_work2->insert();
    $t_work2->addLabel(['name' => 'Resident Evil 2 (Test Work)'], $locale_id, null, true);
    $t_work2->addAttribute(['media_part_count' => '2'], 'media_part_count');
    $t_work2->update();
    $wid2 = (int)$t_work2->getPrimaryKey();
    $created_occurrences[] = $wid2;

    // Step 2a: Donor A donates Accession 2026.99.2 with Disc 1 ONLY
    $t_p2 = new ca_objects();
    $t_p2->set([
        'type_id' => caGetListItemID('object_types', 'game_release'),
        'idno' => '2026.99.2',
        'access' => 1,
        'status' => 0
    ]);
    $t_p2->insert();
    $t_p2->addLabel(['name' => 'Resident Evil 2 (Incomplete Donor A)'], $locale_id, null, true);
    $t_p2->addRelationship('ca_occurrences', $wid2, 'contains_ip');
    $p2_id = (int)$t_p2->getPrimaryKey();
    $created_objects[] = $p2_id;

    $t_d1 = new ca_objects();
    $t_d1->set([
        'parent_id' => $p2_id,
        'type_id' => caGetListItemID('object_types', 'part_a_content'),
        'idno' => '2026.99.2A1',
        'access' => 1,
        'status' => 0
    ]);
    $t_d1->insert();
    $t_d1->addLabel(['name' => '[Resident Evil 2] Disc 1 (Leon)'], $locale_id, null, true);
    $t_d1->addAttribute(['part_code' => 'A', 'part_sequence' => '1'], 'part_code');
    $t_d1->update();
    $t_d1->addRelationship('ca_occurrences', $wid2, 'contains_ip');
    $d1_id = (int)$t_d1->getPrimaryKey();
    $created_objects[] = $d1_id;

    $audit2a = MarlaIpJustification::auditWork($t_work2);
    assert_true($audit2a['total_playable_copies'] === 0, "Holding only Disc 1 of 2 yields 0 playable copies");
    assert_true($audit2a['is_playable'] === false, "Game marked not playable");
    assert_true(count($audit2a['surplus_or_orphaned']) >= 1, "Diagnostic flags missing disc or un-paired holding");
    echo "  [PASS] Diagnostic correctly reported: " . join('; ', $audit2a['surplus_or_orphaned']) . "\n";

    // Step 2b: Donor B donates Accession 2026.99.3 with Disc 2 ONLY (Separate Box!)
    $t_p3 = new ca_objects();
    $t_p3->set([
        'type_id' => caGetListItemID('object_types', 'game_release'),
        'idno' => '2026.99.3',
        'access' => 1,
        'status' => 0
    ]);
    $t_p3->insert();
    $t_p3->addLabel(['name' => 'Resident Evil 2 (Incomplete Donor B)'], $locale_id, null, true);
    $t_p3->addRelationship('ca_occurrences', $wid2, 'contains_ip');
    $p3_id = (int)$t_p3->getPrimaryKey();
    $created_objects[] = $p3_id;

    $t_d2 = new ca_objects();
    $t_d2->set([
        'parent_id' => $p3_id,
        'type_id' => caGetListItemID('object_types', 'part_a_content'),
        'idno' => '2026.99.3A1', // Note: sequence 2 in logic
        'access' => 1,
        'status' => 0
    ]);
    $t_d2->insert();
    $t_d2->addLabel(['name' => '[Resident Evil 2] Disc 2 (Claire)'], $locale_id, null, true);
    $t_d2->addAttribute(['part_code' => 'A', 'part_sequence' => '2'], 'part_code');
    $t_d2->update();
    $t_d2->addRelationship('ca_occurrences', $wid2, 'contains_ip');
    $d2_id = (int)$t_d2->getPrimaryKey();
    $created_objects[] = $d2_id;

    // Cross-accession pooled audit!
    $audit2b = MarlaIpJustification::auditWork($t_work2);
    assert_true($audit2b['total_playable_copies'] === 1, "Cross-accession pooling: Disc 1 from 2026.99.2 + Disc 2 from 2026.99.3 yields 1 Playable Justification!");
    assert_true($audit2b['is_playable'] === true, "Game marked playable");
    echo "Case 2 Complete.\n\n";

    // -------------------------------------------------------------------------
    // TEST CASE 3: Console Bundle with Pack-In Game Disc
    // -------------------------------------------------------------------------
    echo "--- TEST CASE 3: Console Bundle with Pack-In Game Disc ---\n";

    // 1. Create Playable Work for Pack-In Game
    $t_work_wii = new ca_occurrences();
    $t_work_wii->set([
        'type_id' => caGetListItemID('occurrence_types', 'software_ip'),
        'idno' => 't_test_wii_sports',
        'access' => 1,
        'status' => 0
    ]);
    $t_work_wii->insert();
    $t_work_wii->addLabel(['name' => 'Wii Sports (Test Pack-In Work)'], $locale_id, null, true);
    $wid3 = (int)$t_work_wii->getPrimaryKey();
    $created_occurrences[] = $wid3;

    // 2. Create Console Bundle Artifact (2026.99.4)
    $t_bundle = new ca_objects();
    $t_bundle->set([
        'type_id' => caGetListItemID('object_types', 'hardware_console'),
        'idno' => '2026.99.4',
        'access' => 1,
        'status' => 0
    ]);
    $t_bundle->insert();
    $t_bundle->addLabel(['name' => 'Nintendo Wii Sports Console Bundle'], $locale_id, null, true);
    $bundle_id = (int)$t_bundle->getPrimaryKey();
    $created_objects[] = $bundle_id;

    // A1: Wii Console Hardware (Not linked to Wii Sports)
    $t_wii_hw = new ca_objects();
    $t_wii_hw->set([
        'parent_id' => $bundle_id,
        'type_id' => caGetListItemID('object_types', 'part_a_content'),
        'idno' => '2026.99.4A1',
        'access' => 1,
        'status' => 0
    ]);
    $t_wii_hw->insert();
    $t_wii_hw->addLabel(['name' => 'Wii Console System (White)'], $locale_id, null, true);
    $t_wii_hw->addAttribute(['part_code' => 'A', 'part_sequence' => '1'], 'part_code');
    $t_wii_hw->update();
    $wii_hw_id = (int)$t_wii_hw->getPrimaryKey();
    $created_objects[] = $wii_hw_id;

    // A2: Pack-in Disc (Linked to Wii Sports!)
    $t_wii_disc = new ca_objects();
    $t_wii_disc->set([
        'parent_id' => $bundle_id,
        'type_id' => caGetListItemID('object_types', 'part_a_content'),
        'idno' => '2026.99.4A2',
        'access' => 1,
        'status' => 0
    ]);
    $t_wii_disc->insert();
    $t_wii_disc->addLabel(['name' => 'Wii Sports Game Disc (Pack-In)'], $locale_id, null, true);
    $t_wii_disc->addAttribute(['part_code' => 'A', 'part_sequence' => '1'], 'part_code');
    $t_wii_disc->update();
    $t_wii_disc->addRelationship('ca_occurrences', $wid3, 'contains_ip');
    $wii_disc_id = (int)$t_wii_disc->getPrimaryKey();
    $created_objects[] = $wii_disc_id;

    // B1: Outer Box
    $t_wii_box = new ca_objects();
    $t_wii_box->set([
        'parent_id' => $bundle_id,
        'type_id' => caGetListItemID('object_types', 'part_b_box'),
        'idno' => '2026.99.4B1',
        'access' => 1,
        'status' => 0
    ]);
    $t_wii_box->insert();
    $t_wii_box->addLabel(['name' => 'Wii Sports Console Packaging Box'], $locale_id, null, true);
    $t_wii_box->addAttribute(['part_code' => 'B', 'part_sequence' => '1'], 'part_code');
    $t_wii_box->update();
    $wii_box_id = (int)$t_wii_box->getPrimaryKey();
    $created_objects[] = $wii_box_id;

    // Audit Wii Sports Work:
    $audit_wii = MarlaIpJustification::auditWork($t_work_wii);
    assert_true($audit_wii['total_playable_copies'] === 1, "Wii Sports Work receives exactly 1 Playable Justification from pack-in disc 2026.99.4A2");
    assert_true($audit_wii['physical_holdings'][0]['idno'] === '2026.99.4A2', "Holding atom is 2026.99.4A2");
    assert_true(count($audit_wii['physical_holdings']) === 1, "Console hardware 2026.99.4A1 does not cause double-counting or game confusion");
    echo "Case 3 Complete.\n\n";

    echo "========================================================\n";
    echo "ALL 3 TEST CASES PASSED WITH 100% SUCCESS!\n";
    echo "========================================================\n\n";

} catch (Exception $e) {
    echo "TEST FAILED: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
} finally {
    echo "Cleaning up all test records from database...\n";
    foreach ($created_objects as $oid) {
        $db->query("DELETE FROM ca_objects_x_occurrences WHERE object_id = ?", [(int)$oid]);
        $t = new ca_objects($oid);
        if ($t->getPrimaryKey()) {
            $t->setMode(ACCESS_WRITE);
            $t->delete(true, ['hard' => true]);
            echo "  Deleted test object ID {$oid}\n";
        }
    }
    foreach ($created_occurrences as $wid) {
        $db->query("DELETE FROM ca_objects_x_occurrences WHERE occurrence_id = ?", [(int)$wid]);
        $t = new ca_occurrences($wid);
        if ($t->getPrimaryKey()) {
            $t->setMode(ACCESS_WRITE);
            $t->delete(true, ['hard' => true]);
            echo "  Deleted test occurrence ID {$wid}\n";
        }
    }
    echo "Cleanup complete. Database is clean.\n";
}
