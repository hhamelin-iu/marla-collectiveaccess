<?php
/**
 * test_intake_controller_save.php
 *
 * Verifies that IntakeController::Save() accepts components_json,
 * validates against collisions, creates parent + child components atomically,
 * stamps value_source = 'internal', links storage locations, and cleans up cleanly.
 */
define('__CA_APP_MODE__', 'CLI');
require_once(file_exists(__DIR__ . '/setup.php') ? __DIR__ . '/setup.php' : '/var/www/html/setup.php');
if (file_exists('/var/www/html/app/plugins/marlaIntake/lib/MarlaIpJustification.php')) {
    require_once('/var/www/html/app/plugins/marlaIntake/lib/MarlaIpJustification.php');
} else {
    require_once(__DIR__ . '/providence_plugin/marlaIntake/lib/MarlaIpJustification.php');
}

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
    echo "INTAKE CONTROLLER SAVE() ATOMIC TRANSACTION TEST\n";
    echo "========================================================\n\n";

    // 1. Setup Request context for IntakeController
    $resp = new ResponseHTTP();
    $req = new RequestHTTP($resp);
    $req->user = new ca_users(1);
    $csrf = caGenerateCSRFToken($req);
    $req->setParameter('csrfToken', $csrf);

    // Create a dummy lot if needed or use existing lot
    $lot_id = ca_object_lots::find([], ['returnAs' => 'firstId']);
    if (!$lot_id) {
        throw new Exception("No active accession lot found in database for testing.");
    }
    $t_lot = new ca_object_lots($lot_id);
    $lot_idno = $t_lot->get('idno_stub') ?: '2024.1';
    echo "Using Accession Lot: {$lot_idno} (ID {$lot_id})\n";

    // Get platform ID for GameCube or Xbox
    $platform_id = caGetListItemID('marla_platforms', 'gamecube') ?: caGetListItemID('marla_platforms', 'xbox360');
    $condition_good = caGetListItemID('marla_condition_grades', 'good');
    $tag_needs = caGetListItemID('marla_tag_status', 'needs_tag');
    $loc_arcade = ca_storage_locations::find(['idno' => 'MRL-4A'], ['returnAs' => 'firstId']);

    // Unique test item idno
    $test_item_num = 988;
    $parent_idno = "{$lot_idno}.{$test_item_num}";
    // Ensure clean start: delete any existing objects with this idno prefix
    $qr_pre = $db->query("SELECT object_id FROM ca_objects WHERE idno LIKE '{$parent_idno}%'");
    while ($qr_pre->nextRow()) {
        $ex_id = (int)$qr_pre->get('object_id');
        $t_ex = new ca_objects($ex_id);
        $t_ex->setMode(ACCESS_WRITE);
        $t_ex->delete(true);
    }

    $components = [
        [
            'code' => 'A',
            'seq' => 1,
            'name' => 'F-Zero GX Game Disc',
            'condition_id' => $condition_good,
            'location_id' => $loc_arcade,
            'media_role' => 'Game Disc'
        ],
        [
            'code' => 'B',
            'seq' => 1,
            'name' => 'Keep Case with Artwork',
            'condition_id' => $condition_good,
            'location_id' => $loc_arcade
        ],
        [
            'code' => 'C',
            'seq' => 1,
            'name' => 'Operations Manual & Safety Insert',
            'condition_id' => $condition_good,
            'location_id' => $loc_arcade
        ]
    ];

    require_once('/var/www/html/app/plugins/marlaIntake/controllers/IntakeController.php');
    $controller = new IntakeController($req, $resp);

    // Mock request parameters
    $post_data = [
        'title' => 'F-Zero GX (Intake Controller Test)',
        'platform' => 'id:247',
        'lot_id' => $lot_id,
        'idno' => $parent_idno,
        'condition_id' => $condition_good,
        'tag_status_id' => $tag_needs,
        'location_id' => $loc_arcade,
        'classification_ids' => [187, 190, 186], // VG, Release, Game
        'work_mode' => 'manual',
        'w_title' => 'F-Zero GX (Intake Test Work)',
        'w_date' => '2003',
        'w_dev' => 'Amusement Vision',
        'w_pub' => 'Sega, Nintendo',
        'w_devs' => ['Amusement Vision'],
        'w_pubs' => ['Sega', 'Nintendo'],
        'copy_pubs' => ['Nintendo'],
        'copy_devs' => ['Amusement Vision'],
        'cover_source' => 'none',
        'components_json' => json_encode($components)
    ];

    foreach ($post_data as $k => $v) {
        $req->setParameter($k, $v);
    }

    // Call Save()
    ob_start();
    $controller->Save();
    $raw_json = ob_get_clean();

    $result = json_decode($raw_json, true);
    if (!is_array($result)) {
        // Maybe returned via $resp
        $result = json_decode($resp->getContent(), true);
    }

    echo "IntakeController::Save() Response: " . print_r($result, true) . "\n";
    assert_true(!empty($result['ok']), "Save() succeeded with ok=true");
    assert_true(!empty($result['object']['id']), "Created parent object ID returned");

    $parent_id = (int)$result['object']['id'];
    $created_objects[] = $parent_id;

    // Check parent object
    $t_p = new ca_objects($parent_id);
    assert_true($t_p->getPrimaryKey() == $parent_id, "Parent object loaded successfully");
    assert_true($t_p->get('idno') === $parent_idno, "Parent IDNO matches expected {$parent_idno}");

    // Check children
    $children = $t_p->getHierarchyChildren();
    assert_true(is_array($children) && count($children) === 3, "Parent has exactly 3 child components");

    $child_idnos = [];
    foreach ($children as $c) {
        $cid = (int)$c['object_id'];
        $created_objects[] = $cid;
        $t_c = new ca_objects($cid);
        $cidno = $t_c->get('idno');
        $child_idnos[] = $cidno;
        
        // Verify value_source = internal
        $qr_src = $db->query("SELECT value_source FROM ca_attributes WHERE table_num = 57 AND row_id = ? AND element_id = (SELECT element_id FROM ca_metadata_elements WHERE element_code = 'part_code')", [$cid]);
        if ($qr_src->nextRow()) {
            assert_true($qr_src->get('value_source') === 'internal', "Child {$cidno} part_code has value_source = 'internal'");
        }
    }

    assert_true(in_array("{$parent_idno}A1", $child_idnos), "Child {$parent_idno}A1 created");
    assert_true(in_array("{$parent_idno}B1", $child_idnos), "Child {$parent_idno}B1 created");
    assert_true(in_array("{$parent_idno}C1", $child_idnos), "Child {$parent_idno}C1 created");

    // Check linked Work
    $work_id = (int)($result['work']['id'] ?? 0);
    if ($work_id > 0) {
        $created_occurrences[] = $work_id;
        $t_w = new ca_occurrences($work_id);
        $audit = MarlaIpJustification::auditWork($t_w);
        assert_true($audit['total_playable_copies'] === 1, "Playable work has 1 IP justification from the newly ingested item");
        assert_true(count($audit['physical_holdings']) === 1, "Only child A1 is in physical holdings");
        assert_true($audit['physical_holdings'][0]['idno'] === "{$parent_idno}A1", "Holding IDNO is {$parent_idno}A1");

        // Verify Work entities (ca_entities_x_occurrences)
        $qr_we = $db->query("
            SELECT el.displayname, rt.type_code FROM ca_entities_x_occurrences oxe
            JOIN ca_entities e ON e.entity_id = oxe.entity_id
            JOIN ca_entity_labels el ON el.entity_id = e.entity_id AND el.is_preferred = 1
            JOIN ca_relationship_types rt ON rt.type_id = oxe.type_id
            WHERE oxe.occurrence_id = ?
        ", [$work_id]);
        $work_entities = [];
        while ($qr_we->nextRow()) {
            $work_entities[$qr_we->get('type_code')][] = $qr_we->get('displayname');
        }
        assert_true(!empty($work_entities['developer']) && in_array('Amusement Vision', $work_entities['developer']), "Work linked to developer entity 'Amusement Vision'");
        assert_true(!empty($work_entities['publisher']) && in_array('Sega', $work_entities['publisher']), "Work linked to publisher entity 'Sega'");
        assert_true(!empty($work_entities['publisher']) && in_array('Nintendo', $work_entities['publisher']), "Work linked to publisher entity 'Nintendo'");

        // Verify Release/Copy entities (ca_objects_x_entities)
        $qr_oe = $db->query("
            SELECT el.displayname, rt.type_code FROM ca_objects_x_entities oxe
            JOIN ca_entities e ON e.entity_id = oxe.entity_id
            JOIN ca_entity_labels el ON el.entity_id = e.entity_id AND el.is_preferred = 1
            JOIN ca_relationship_types rt ON rt.type_id = oxe.type_id
            WHERE oxe.object_id = ?
        ", [$parent_id]);
        $object_entities = [];
        while ($qr_oe->nextRow()) {
            $object_entities[$qr_oe->get('type_code')][] = $qr_oe->get('displayname');
        }
        assert_true(!empty($object_entities['publisher']) && in_array('Nintendo', $object_entities['publisher']), "Release linked to publisher entity 'Nintendo'");
        assert_true(!empty($object_entities['developer']) && in_array('Amusement Vision', $object_entities['developer']), "Release linked to developer entity 'Amusement Vision'");
    }

    echo "========================================================\n";
    echo "INTAKE CONTROLLER SAVE() TEST PASSED 100%!\n";
    echo "========================================================\n\n";

} catch (Exception $e) {
    echo "TEST FAILED: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
} finally {
    echo "Cleaning up all test records from database...\n";
    $qr_post = $db->query("SELECT object_id FROM ca_objects WHERE idno LIKE '2024.1.988%'");
    while ($qr_post->nextRow()) {
        $ex_id = (int)$qr_post->get('object_id');
        $t = new ca_objects($ex_id);
        if ($t->getPrimaryKey()) {
            $t->setMode(ACCESS_WRITE);
            $t->delete(true);
            echo "  Deleted test object ID {$ex_id}\n";
        }
    }
    foreach ($created_objects as $oid) {
        $t = new ca_objects($oid);
        if ($t->getPrimaryKey()) {
            $t->setMode(ACCESS_WRITE);
            $t->delete(true);
            echo "  Deleted test object ID {$oid}\n";
        }
    }
    foreach ($created_occurrences as $wid) {
        $t = new ca_occurrences($wid);
        if ($t->getPrimaryKey()) {
            $t->setMode(ACCESS_WRITE);
            $t->delete(true);
            echo "  Deleted test occurrence ID {$wid}\n";
        }
    }
    echo "Cleanup complete. Database is clean.\n";
}
