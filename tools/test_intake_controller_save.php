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
    // Ensure clean start: hard-delete any existing objects with this idno prefix
    $qr_pre = $db->query("SELECT object_id FROM ca_objects WHERE idno LIKE '{$parent_idno}%' ORDER BY parent_id DESC");
    while ($qr_pre->nextRow()) {
        $ex_id = (int)$qr_pre->get('object_id');
        $db->query("DELETE FROM ca_objects_x_occurrences WHERE object_id = ?", [$ex_id]);
        $t_ex = new ca_objects($ex_id);
        $t_ex->setMode(ACCESS_WRITE);
        $t_ex->delete(true, ['hard' => true]);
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

    // Verify resolvePartCodeIdno() resolves numeric item_id back to 'A'
    foreach ($children as $c) {
        $t_c = new ca_objects((int)$c['object_id']);
        if ($t_c->get('idno') === "{$parent_idno}A1") {
            assert_true(MarlaIpJustification::resolvePartCodeIdno($t_c) === 'A', "resolvePartCodeIdno() resolves child A1 to 'A'");
        }
    }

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

    function invoke_intake_save($user, array $post_data) : array {
        $resp = new ResponseHTTP();
        $req = new RequestHTTP($resp);
        $req->user = $user;
        $clear_keys = [
            'title', 'platform', 'lot_id', 'idno', 'condition_id', 'tag_status_id', 'tagged_id',
            'location_id', 'classification_ids', 'work_mode', 'work_id', 'igdb_id', 'w_title',
            'w_date', 'w_dev', 'w_pub', 'w_devs', 'w_pubs', 'copy_pubs', 'copy_devs',
            'copy_authors', 'copy_author', 'cover_source', 'cover_url', 'components_json',
            'archetype', 'isbn', 'upc', 'serial_number', 'mpn_code', 'provenance_notes',
            'copy_description', 'copy_release_date', 'region_id', 'language_ids', 'is_sealed',
            'condition_notes', 'edition', 'new_lot'
        ];
        foreach ($clear_keys as $ck) {
            $req->setParameter($ck, null);
        }
        $req->setParameter('csrfToken', caGenerateCSRFToken($req));
        foreach ($post_data as $k => $v) {
            $req->setParameter($k, $v);
        }
        $ctrl = new IntakeController($req, $resp);
        ob_start();
        $ctrl->Save();
        $raw = ob_get_clean();
        $content = trim((string)$raw) !== '' ? $raw : (string)$resp->getContent();
        $decoded = json_decode($content, true);
        if (!is_array($decoded)) {
            throw new Exception("Invalid JSON returned from Save(): " . $content);
        }
        return $decoded;
    }

    // -------------------------------------------------------------------------
    // TEST CASE 2: Intra-batch duplicate component code+seq must be rejected
    // -------------------------------------------------------------------------
    $dup_idno = "{$lot_idno}.989";
    $dup_res = invoke_intake_save($req->user, [
        'title' => 'Duplicate Component Rejection Test',
        'platform' => '',
        'lot_id' => $lot_id,
        'idno' => $dup_idno,
        'archetype' => 'hardware',
        'classification_ids' => array_values(array_filter([caGetListItemID('marla_classifications', 'Tool')])),
        'work_mode' => '',
        'components_json' => json_encode([
            ['code' => 'D', 'seq' => 1, 'name' => 'Controller 1'],
            ['code' => 'D', 'seq' => 1, 'name' => 'Controller 1 Dup'],
        ]),
    ]);
    $dup_err_text = implode(' ', (array)($dup_res['errors'] ?? []));
    assert_true(empty($dup_res['ok']) && stripos($dup_err_text, 'Duplicate component part') !== false, "Intra-batch duplicate D1 component cleanly rejected with duplicate error: {$dup_err_text}");
    assert_true(!ca_objects::find(['idno' => $dup_idno], ['returnAs' => 'firstId']), "No parent object left behind after duplicate component rejection");

    // -------------------------------------------------------------------------
    // TEST CASE 3: Standalone Book (no Work, Sealed -> Mint, Author link)
    // -------------------------------------------------------------------------
    $book_idno = "{$lot_idno}.990";
    $qr_bpre = $db->query("SELECT object_id FROM ca_objects WHERE idno LIKE '{$book_idno}%' ORDER BY parent_id DESC");
    while ($qr_bpre->nextRow()) {
        $bid = (int)$qr_bpre->get('object_id');
        $db->query("DELETE FROM ca_objects_x_occurrences WHERE object_id = ?", [$bid]);
        $tb = new ca_objects($bid);
        $tb->setMode(ACCESS_WRITE);
        $tb->delete(true, ['hard' => true]);
    }
    $lit_id = caGetListItemID('marla_classifications', 'Literature');
    $rel_id = caGetListItemID('marla_classifications', 'Release');
    $book_res = invoke_intake_save($req->user, [
        'title' => 'Super Mario Strategy Guide (Intake Test)',
        'platform' => '',
        'lot_id' => $lot_id,
        'idno' => $book_idno,
        'archetype' => 'book',
        'isbn' => '9780744010015',
        'serial_number' => 'SN-BOOK-990',
        'mpn_code' => 'MPN-BOOK-990',
        'is_sealed' => '1',
        'classification_ids' => array_values(array_filter([$lit_id, $rel_id])),
        'work_mode' => '',
        'copy_pubs' => ['DK Publishing'],
        'copy_devs' => ['BradyGames'],
        'cover_source' => 'none',
        'components_json' => json_encode([]),
    ]);
    if (empty($book_res['ok'])) { echo "Book Save error: " . print_r($book_res, true) . "\n"; }
    assert_true(!empty($book_res['ok']), "Standalone Book Save() succeeded without Work");
    assert_true(empty($book_res['work']), "Standalone Book did not create/link a software_ip Work");
    $book_id = (int)$book_res['object']['id'];
    $created_objects[] = $book_id;
    $t_book = new ca_objects($book_id);
    $pub_type_id = (int)caGetListItemID('object_types', 'publication_text');
    assert_true((int)$t_book->get('type_id') === $pub_type_id, "Standalone Book mapped to publication_text");
    $cond_val = strtolower(trim((string)$t_book->get('ca_objects.condition_grade', ['returnIdno' => true])));
    assert_true($cond_val === 'mint' || (int)$t_book->get('ca_objects.condition_grade', ['convertCodesToDisplayText' => false]) === (int)caGetListItemID('marla_condition_grades', 'mint'), "Factory Sealed forced condition_grade to mint (got: {$cond_val})");
    assert_true(stripos((string)$t_book->get('ca_objects.condition_notes'), 'Factory Sealed') !== false, "Factory Sealed stamped condition_notes");
    assert_true(trim((string)$t_book->get('ca_objects.serial_number')) === 'SN-BOOK-990', "Saved serial_number");
    assert_true(trim((string)$t_book->get('ca_objects.mpn_code')) === 'MPN-BOOK-990', "Saved mpn_code");

    // -------------------------------------------------------------------------
    // TEST CASE 4: Hardware D (Peripheral) + E (Cable) parts
    // -------------------------------------------------------------------------
    $hw_idno = "{$lot_idno}.991";
    $qr_hpre = $db->query("SELECT object_id FROM ca_objects WHERE idno LIKE '{$hw_idno}%' ORDER BY parent_id DESC");
    while ($qr_hpre->nextRow()) {
        $hid = (int)$qr_hpre->get('object_id');
        $db->query("DELETE FROM ca_objects_x_occurrences WHERE object_id = ?", [$hid]);
        $th = new ca_objects($hid);
        $th->setMode(ACCESS_WRITE);
        $th->delete(true, ['hard' => true]);
    }
    $hw_res = invoke_intake_save($req->user, [
        'title' => 'Nintendo Switch Pro Bundle (Intake Test)',
        'platform' => '',
        'lot_id' => $lot_id,
        'idno' => $hw_idno,
        'archetype' => 'hardware',
        'is_sealed' => '0',
        'condition_id' => $condition_good,
        'classification_ids' => array_values(array_filter([caGetListItemID('marla_classifications', 'Hardware')])),
        'work_mode' => '',
        'components_json' => json_encode([
            ['code' => 'D', 'seq' => 1, 'name' => ''],
            ['code' => 'E', 'seq' => 1, 'name' => ''],
        ]),
    ]);
    if (empty($hw_res['ok'])) { echo "Hardware Save error: " . print_r($hw_res, true) . "\n"; }
    assert_true(!empty($hw_res['ok']), "Hardware bundle Save() succeeded");
    $hw_id = (int)$hw_res['object']['id'];
    $created_objects[] = $hw_id;
    $t_hw = new ca_objects($hw_id);
    $hw_children = $t_hw->getHierarchyChildren();
    $hw_labels = [];
    foreach ($hw_children as $hc) {
        $hcid = (int)$hc['object_id'];
        $created_objects[] = $hcid;
        $t_hc = new ca_objects($hcid);
        $hw_labels[MarlaIpJustification::resolvePartCodeIdno($t_hc)] = $t_hc->get('ca_objects.preferred_labels.name');
    }
    assert_true(($hw_labels['D'] ?? '') === '[Nintendo Switch Pro Bundle (Intake Test)] Peripheral / Controller', "Part D default label is Peripheral / Controller (got: " . ($hw_labels['D'] ?? '') . ")");
    assert_true(($hw_labels['E'] ?? '') === '[Nintendo Switch Pro Bundle (Intake Test)] Cable / Adapter', "Part E default label is Cable / Adapter (got: " . ($hw_labels['E'] ?? '') . ")");

    // -------------------------------------------------------------------------
    // TEST CASE 5: Canonical Grouping for Hardware (2 SNES Controllers -> 1 Work)
    // -------------------------------------------------------------------------
    $ctrl1_idno = "{$lot_idno}.992";
    $ctrl2_idno = "{$lot_idno}.993";
    foreach ([$ctrl1_idno, $ctrl2_idno] as $ci) {
        $qr_cpre = $db->query("SELECT object_id FROM ca_objects WHERE idno LIKE '{$ci}%' ORDER BY parent_id DESC");
        while ($qr_cpre->nextRow()) {
            $cid = (int)$qr_cpre->get('object_id');
            $db->query("DELETE FROM ca_objects_x_occurrences WHERE object_id = ?", [$cid]);
            $tc = new ca_objects($cid);
            $tc->setMode(ACCESS_WRITE);
            $tc->delete(true, ['hard' => true]);
        }
    }
    $hw_cls = array_values(array_filter([
        caGetListItemID('marla_classifications', 'Hardware'),
        caGetListItemID('marla_classifications', 'Accessory')
    ]));
    $ctrl1_res = invoke_intake_save($req->user, [
        'title' => 'SNES Intake Test Controller (Unit 1)',
        'lot_id' => $lot_id,
        'idno' => $ctrl1_idno,
        'classification_ids' => $hw_cls,
        'work_mode' => 'manual',
        'w_title' => 'SNES Intake Test Controller',
        'w_devs' => ['Nintendo'],
        'cover_source' => 'none',
        'components_json' => json_encode([]),
    ]);
    assert_true(!empty($ctrl1_res['ok']) && !empty($ctrl1_res['work']['id']), "Created canonical hardware Work with first controller");
    $ctrl_work_id = (int)$ctrl1_res['work']['id'];
    $created_objects[] = (int)$ctrl1_res['object']['id'];
    $created_occurrences[] = $ctrl_work_id;

    $ctrl2_res = invoke_intake_save($req->user, [
        'title' => 'SNES Intake Test Controller (Unit 2)',
        'lot_id' => $lot_id,
        'idno' => $ctrl2_idno,
        'classification_ids' => $hw_cls,
        'work_mode' => 'existing',
        'work_id' => $ctrl_work_id,
        'components_json' => json_encode([]),
    ]);
    assert_true(!empty($ctrl2_res['ok']), "Linked second controller to existing canonical hardware Work");
    $created_objects[] = (int)$ctrl2_res['object']['id'];

    $s_resp = new ResponseHTTP();
    $s_req = new RequestHTTP($s_resp);
    $s_req->user = $req->user;
    $s_req->setParameter('q', 'SNES Intake Test Controller');
    $s_ctrl = new IntakeController($s_req, $s_resp);
    ob_start();
    $s_ctrl->Search();
    $s_raw = ob_get_clean();
    $s_json = json_decode(trim((string)$s_raw) !== '' ? $s_raw : (string)$s_resp->getContent(), true);
    $found_w = null;
    foreach ($s_json['local'] ?? [] as $lw) {
        if ((int)$lw['occurrence_id'] === $ctrl_work_id) { $found_w = $lw; break; }
    }
    assert_true($found_w !== null, "Search() surfaced canonical hardware Work in local results");
    assert_true((int)$found_w['copies'] === 2, "Search() reports exact grouped copy count = 2");
    assert_true(!empty($found_w['common_class_ids']) && in_array((int)$hw_cls[0], $found_w['common_class_ids'], true), "Search() exposes common_class_ids from linked copies");
    assert_true(in_array($ctrl1_idno, $found_w['copy_idnos'] ?? [], true) && in_array($ctrl2_idno, $found_w['copy_idnos'] ?? [], true), "Search() lists linked copy idnos");

    echo "========================================================\n";
    echo "INTAKE CONTROLLER SAVE() TEST PASSED 100%!\n";
    echo "========================================================\n\n";

} catch (Exception $e) {
    echo "TEST FAILED: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
} finally {
    echo "Cleaning up all test records from database...\n";
    $qr_post = $db->query("SELECT object_id FROM ca_objects WHERE idno LIKE '%.988%' OR idno LIKE '%.989%' OR idno LIKE '%.990%' OR idno LIKE '%.991%' OR idno LIKE '%.992%' OR idno LIKE '%.993%' ORDER BY parent_id DESC");
    while ($qr_post->nextRow()) {
        $ex_id = (int)$qr_post->get('object_id');
        $db->query("DELETE FROM ca_objects_x_occurrences WHERE object_id = ?", [$ex_id]);
        $t = new ca_objects($ex_id);
        if ($t->getPrimaryKey()) {
            $t->setMode(ACCESS_WRITE);
            $t->delete(true, ['hard' => true]);
            echo "  Hard-deleted test object ID {$ex_id}\n";
        }
    }
    foreach (array_reverse($created_objects) as $oid) {
        $db->query("DELETE FROM ca_objects_x_occurrences WHERE object_id = ?", [(int)$oid]);
        $t = new ca_objects($oid);
        if ($t->getPrimaryKey()) {
            $t->setMode(ACCESS_WRITE);
            $t->delete(true, ['hard' => true]);
            echo "  Hard-deleted test object ID {$oid}\n";
        }
    }
    foreach ($created_occurrences as $wid) {
        $db->query("DELETE FROM ca_objects_x_occurrences WHERE occurrence_id = ?", [(int)$wid]);
        $t = new ca_occurrences($wid);
        if ($t->getPrimaryKey()) {
            $t->setMode(ACCESS_WRITE);
            $t->delete(true, ['hard' => true]);
            echo "  Hard-deleted test occurrence ID {$wid}\n";
        }
    }
    echo "Cleanup complete. Database is clean.\n";
}
