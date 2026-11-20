<?php
/**
 * test_intake_barcode_and_ids.php
 *
 * Verifies barcode (UPC), ISBN, and direct service ID lookups in MARLA Intake:
 * 1. MarlaGameSources unit methods (direct ID, slug, barcode, ISBN, allowed image URLs).
 * 2. IntakeController::Search() endpoint:
 *    - Direct IGDB ID (igdb:1020 / 1020)
 *    - Direct IGDB slug (igdb:super-mario-odyssey / URL)
 *    - Local catalog barcode match (710425553677)
 *    - External UPC lookup (045496902971)
 *    - External ISBN lookup via Open Library (9780140328721)
 * 3. IntakeController::Save() persistence of upc_barcode and isbn_code with provenance.
 */
define('__CA_APP_MODE__', 'CLI');
require_once(file_exists(__DIR__ . '/setup.php') ? __DIR__ . '/setup.php' : '/var/www/html/setup.php');
require_once('/var/www/html/app/plugins/marlaIntake/lib/MarlaGameSources.php');
require_once('/var/www/html/app/plugins/marlaIntake/controllers/IntakeController.php');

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
    echo "MARLA INTAKE: BARCODE, ISBN & DIRECT ID TEST SUITE\n";
    echo "========================================================\n\n";

    $sources = new MarlaGameSources('/var/www/html/app/plugins/marlaIntake/conf/igdb_platform_map.json');

    // ---------------------------------------------------------
    // TEST 1: MarlaGameSources Direct Lookups & Utilities
    // ---------------------------------------------------------
    echo "--- TEST 1: MarlaGameSources Direct Lookups & Utilities ---\n";
    
    // 1A: Direct IGDB ID
    $g1020 = $sources->getGame(1020);
    assert_true($g1020 !== null, "getGame(1020) returned a record");
    assert_true(strpos($g1020['title'], 'Grand Theft Auto') !== false, "Game 1020 title contains 'Grand Theft Auto'");
    assert_true(!empty($g1020['release_date']), "Game 1020 has release date");

    // 1B: Direct IGDB Slug
    $gSlug = $sources->getGameBySlug('super-mario-odyssey');
    assert_true($gSlug !== null, "getGameBySlug('super-mario-odyssey') returned a record");
    assert_true($gSlug['igdb_id'] === 26758, "Super Mario Odyssey resolved to IGDB ID 26758");
    assert_true($gSlug['title'] === 'Super Mario Odyssey', "Super Mario Odyssey title matches exactly");

    // 1C: Barcode Title Cleaner
    $raw_title = "Sid Meier s Civilization VI 2K Nintendo Switch 710425553677";
    $cleaned = MarlaGameSources::cleanBarcodeTitle($raw_title, "710425553677");
    assert_true(strpos($cleaned, '710425553677') === false, "cleanBarcodeTitle stripped barcode number");
    assert_true(strpos($cleaned, 'Nintendo Switch') === false, "cleanBarcodeTitle stripped platform token");
    echo "  Cleaned title: '{$cleaned}'\n";

    // 1D: External Barcode Lookup via UPCitemdb
    $upc_res = $sources->searchByBarcode('710425553677');
    assert_true(!empty($upc_res['title']), "searchByBarcode('710425553677') returned product title");
    assert_true(strpos($upc_res['title'], 'Civilization') !== false, "Product title contains 'Civilization'");

    // 1E: External ISBN Lookup via Open Library
    $isbn_res = $sources->searchByIsbn('9780140328721');
    assert_true(!empty($isbn_res['title']), "searchByIsbn('9780140328721') returned title");
    assert_true(strpos($isbn_res['title'], 'Fantastic Mr') !== false || strpos($isbn_res['title'], 'Fox') !== false, "ISBN title matches Fantastic Mr. Fox");
    assert_true(!empty($isbn_res['developers']), "ISBN returned author in developers field");

    // 1F: Allowed Image CDN URLs
    assert_true(MarlaGameSources::isAllowedImageUrl('https://images.igdb.com/igdb/image/upload/t_1080p/co1r7h.jpg'), "IGDB image CDN is allowed");
    assert_true(MarlaGameSources::isAllowedImageUrl('https://cdn2.steamgriddb.com/grid/abc.png'), "SteamGridDB CDN is allowed");
    assert_true(MarlaGameSources::isAllowedImageUrl('https://covers.openlibrary.org/b/id/15152634-L.jpg'), "Open Library cover CDN is allowed");
    assert_true(!MarlaGameSources::isAllowedImageUrl('http://insecure.com/evil.jpg'), "Insecure HTTP URL rejected");
    assert_true(!MarlaGameSources::isAllowedImageUrl('https://evil.com/fake.png'), "Unauthorized host rejected");

    echo "\n";

    // ---------------------------------------------------------
    // TEST 2: IntakeController::Search()
    // ---------------------------------------------------------
    echo "--- TEST 2: IntakeController::Search() Actions ---\n";

    $callSearch = function(string $query) {
        $resp = new ResponseHTTP();
        $req = new RequestHTTP($resp);
        $req->user = new ca_users(1);
        $req->setParameter('q', $query);
        $c = new IntakeController($req, $resp);
        $c->Search();
        $json = json_decode($resp->getContent(), true);
        return $json ?: [];
    };

    // 2A: Direct IGDB ID prefix
    $s_id = $callSearch('igdb:1020');
    assert_true($s_id['detected_type'] === 'igdb_id', "Detected type is igdb_id");
    assert_true(!empty($s_id['igdb']), "Results returned from IGDB");
    assert_true($s_id['igdb'][0]['igdb_id'] === 1020, "First IGDB result is ID 1020");
    assert_true(!empty($s_id['igdb'][0]['direct_match']), "Candidate has direct_match flag");

    // 2B: Direct IGDB Slug
    $s_slug = $callSearch('igdb:super-mario-odyssey');
    assert_true($s_slug['detected_type'] === 'igdb_slug', "Detected type is igdb_slug");
    assert_true(!empty($s_slug['igdb']), "Results returned for slug");
    assert_true($s_slug['igdb'][0]['igdb_id'] === 26758, "Slug resolved to Mario Odyssey ID 26758");

    // 2C: Full IGDB URL
    $s_url = $callSearch('https://www.igdb.com/games/super-mario-odyssey');
    assert_true($s_url['detected_type'] === 'igdb_url', "Detected type is igdb_url");
    assert_true(!empty($s_url['igdb']), "Results returned for IGDB URL");
    assert_true($s_url['igdb'][0]['igdb_id'] === 26758, "URL resolved to Mario Odyssey ID 26758");

    // 2D: Local Barcode Match
    // Object 452 (2024.1.6) has upc_barcode = 710425553677
    $s_barcode_local = $callSearch('710425553677');
    assert_true($s_barcode_local['detected_type'] === 'barcode', "Detected type is barcode");
    assert_true($s_barcode_local['scanned_barcode'] === '710425553677', "scanned_barcode returned in response");
    assert_true(!empty($s_barcode_local['local']), "Local catalog match found for barcode 710425553677");
    assert_true($s_barcode_local['local'][0]['matched_barcode'] === '710425553677', "Local work has matched_barcode stamped");
    assert_true($s_barcode_local['local'][0]['matched_copy_idno'] === '2024.1.6', "Local work points to copy 2024.1.6");

    // 2E: External Barcode Lookup
    // LEGO City Undercover (045496902971)
    $s_barcode_ext = $callSearch('045496902971');
    assert_true($s_barcode_ext['detected_type'] === 'barcode', "Detected type is barcode for 045496902971");
    assert_true(!empty($s_barcode_ext['igdb']), "External barcode returned game matches");
    assert_true(!empty($s_barcode_ext['igdb'][0]['matched_barcode']), "IGDB match has matched_barcode stamped");

    // 2F: External ISBN Lookup
    $s_isbn = $callSearch('9780140328721');
    assert_true($s_isbn['detected_type'] === 'isbn', "Detected type is isbn for 9780140328721");
    assert_true(!empty($s_isbn['igdb']), "Open Library book returned in results");
    assert_true(!empty($s_isbn['igdb'][0]['is_isbn']), "Book candidate has is_isbn flag");
    assert_true($s_isbn['igdb'][0]['isbn'] === '9780140328721', "Book candidate has exact ISBN");

    // 2G: GTIN-14 Barcode Lookup (00045496904838 -> Paper Mario: The Thousand-Year Door for Switch)
    $s_gtin = $callSearch('00045496904838');
    assert_true($s_gtin['detected_type'] === 'barcode', "Detected type for 00045496904838 is barcode (NOT isbn)");
    assert_true($s_gtin['scanned_barcode'] === '045496904838', "scanned_barcode normalized to 12-digit UPC 045496904838");
    assert_true($s_gtin['scanned_platform'] === 'Nintendo Switch', "scanned_platform detected as Nintendo Switch");
    assert_true(!empty($s_gtin['igdb']), "GTIN-14 barcode returned game matches");
    assert_true(count($s_gtin['igdb']) === 1, "GTIN-14 returned EXACT single match for Nintendo Switch");
    assert_true(strpos($s_gtin['igdb'][0]['title'], 'Paper Mario') !== false, "IGDB game title is Paper Mario");
    assert_true($s_gtin['igdb'][0]['year'] === '2024', "Resolved to 2024 Switch Remake, not 2004 GameCube");
    assert_true($s_gtin['igdb'][0]['platforms'][0]['name'] === 'Nintendo Switch', "IGDB match is on Nintendo Switch");
    assert_true($s_gtin['igdb'][0]['matched_barcode'] === '045496904838', "IGDB match has matched_barcode = 045496904838");

    echo "\n";

    // ---------------------------------------------------------
    // TEST 3: IntakeController::Save() with UPC & ISBN
    // ---------------------------------------------------------
    echo "--- TEST 3: IntakeController::Save() with Barcode & ISBN ---\n";

    $resp = new ResponseHTTP();
    $req = new RequestHTTP($resp);
    $req->user = new ca_users(1);
    $csrf = caGenerateCSRFToken($req);
    $req->setParameter('csrfToken', $csrf);

    $lot_id = ca_object_lots::find([], ['returnAs' => 'firstId']);
    $t_lot = new ca_object_lots($lot_id);
    $lot_stub = $t_lot->get('idno_stub') ?: '2024.1';

    $test_item_num = 991;
    $test_idno = "{$lot_stub}.{$test_item_num}";

    // Pre-clean any leftover
    $qr_del = $db->query("SELECT object_id FROM ca_objects WHERE idno LIKE '{$test_idno}%' ORDER BY parent_id DESC");
    while ($qr_del->nextRow()) {
        $did = (int)$qr_del->get('object_id');
        $db->query("DELETE FROM ca_objects_x_occurrences WHERE object_id = ?", [$did]);
        $ex = new ca_objects($did);
        $ex->setMode(ACCESS_WRITE);
        $ex->delete(true, ['hard' => true]);
    }

    $c_test = new IntakeController($req, $resp);
    $test_upc = "045496902971";
    $test_isbn = "9780140328721";

    $post_data = [
        'title' => 'Barcode Integration Test Object',
        'lot_id' => $lot_id,
        'idno' => $test_idno,
        'platform' => 'id:247',
        'edition' => 'First Retail Print',
        'upc' => $test_upc,
        'isbn' => $test_isbn,
        'classification_ids' => [
            caGetListItemID('marla_classifications', 'Game'),
            caGetListItemID('marla_classifications', 'VG'),
            caGetListItemID('marla_classifications', 'Release'),
        ],
        'work_mode' => 'existing',
        'work_id' => 430, // Link to Mario Odyssey work
        'components_json' => json_encode([
            ['code' => 'A', 'seq' => 1, 'name' => 'Media Disc', 'role' => 'Primary Media'],
            ['code' => 'B', 'seq' => 1, 'name' => 'Retail Box with UPC', 'role' => '']
        ])
    ];

    foreach ($post_data as $k => $v) {
        $req->setParameter($k, $v);
    }

    $c_test->Save();
    $res = json_decode($resp->getContent(), true);

    assert_true(!empty($res['ok']), "Save() succeeded for barcode object");
    $saved_object_id = (int)$res['object']['id'];
    $created_objects[] = $saved_object_id;
    echo "  Saved Object ID: {$saved_object_id} ({$test_idno})\n";

    // Verify upc_barcode and isbn_code attributes on ca_objects
    $t_saved = new ca_objects($saved_object_id);
    $read_upc = $t_saved->get('ca_objects.upc_barcode');
    $read_isbn = $t_saved->get('ca_objects.isbn_code');
    assert_true($read_upc === $test_upc, "Read back UPC '{$read_upc}' matches input '{$test_upc}'");
    assert_true($read_isbn === $test_isbn, "Read back ISBN '{$read_isbn}' matches input '{$test_isbn}'");

    // Verify provenance stamping (value_source = 'internal')
    $qr_src = $db->query("
        SELECT e.element_code, a.value_source
        FROM ca_attributes a
        JOIN ca_metadata_elements e ON e.element_id = a.element_id
        WHERE a.table_num = 57 AND a.row_id = ? AND e.element_code IN ('upc_barcode', 'isbn_code')", [$saved_object_id]);
    
    $sources_found = [];
    while ($qr_src->nextRow()) {
        $sources_found[$qr_src->get('element_code')] = $qr_src->get('value_source');
    }
    assert_true(($sources_found['upc_barcode'] ?? '') === 'internal', "upc_barcode stamped value_source = 'internal'");
    assert_true(($sources_found['isbn_code'] ?? '') === 'internal', "isbn_code stamped value_source = 'internal'");

    // Verify child components were also created
    $child_count = count($res['components'] ?? []);
    assert_true($child_count === 2, "Created 2 child component parts (A1 and B1)");
    foreach ($res['components'] as $cc) {
        $created_objects[] = (int)$cc['id'];
    }

    echo "\n";
    echo "========================================================\n";
    echo "ALL BARCODE, ISBN & DIRECT ID TESTS PASSED! (100% SUCCESS)\n";
    echo "========================================================\n";

} catch (Throwable $e) {
    echo "\n[ERROR] Exception: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
} finally {
    // Clean up created objects in reverse order
    if (!empty($created_objects)) {
        echo "\nCleaning up test objects...\n";
        foreach (array_reverse($created_objects) as $obj_id) {
            $db->query("DELETE FROM ca_objects_x_occurrences WHERE object_id = ?", [(int)$obj_id]);
            $t_del = new ca_objects($obj_id);
            if ($t_del->isLoaded()) {
                $t_del->setMode(ACCESS_WRITE);
                $t_del->delete(true, ['hard' => true]);
            }
        }
        echo "Cleaned up " . count($created_objects) . " test objects.\n";
    }
}
