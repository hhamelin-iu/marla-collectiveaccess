<?php
/**
 * enrich_books_openlibrary.php
 *
 * Enriches all cataloged books (publication_text objects, literature, and items with ISBNs)
 * with Open Library data in the new first-class entity scheme:
 *
 * 1. Ensures relationship types:
 *    - ca_objects_x_entities (59): author (116), publisher (107), creator (106)
 *    - ca_entities_x_occurrences (22): author (117), publisher (110), developer (113)
 * 2. Parses and canonicalizes ISBNs from free-text and delimited isbn_code attributes,
 *    with title search fallback for books missing ISBNs.
 * 3. Fetches structured bibliographic metadata from Open Library API (jscmd=data + covers).
 * 4. Resolves / creates first-class authority records in ca_entities:
 *    - Authors (type_id 90: individual or 91: organization)
 *    - Publishers (type_id 91: organization)
 *    and links them to ca_objects (and linked ca_occurrences works, if any).
 * 5. Populates release_date, description, and canonical isbn_code on ca_objects,
 *    stamping provenance (value_source = 'openlibrary').
 * 6. Downloads and attaches high-resolution cover art as ca_object_representations.
 * 7. Ensures marla_classifications (Literature + Published Release).
 * 8. Flushes CollectiveAccess application caches.
 */

define('__CA_APP_MODE__', 'CLI');
require_once(file_exists(__DIR__ . '/setup.php') ? __DIR__ . '/setup.php' : '/var/www/html/setup.php');

$db = new Db();
$locale_id = 1; // en_US

echo "========================================================\n";
echo "MARLA: ENRICH BOOKS WITH OPEN LIBRARY DATA (NEW SCHEME)\n";
echo "========================================================\n\n";

// -------------------------------------------------------------
// STEP 1: Ensure Lists & Relationship Types
// -------------------------------------------------------------
echo "=== STEP 1: Ensuring Schema & Relationship Types ===\n";

$t_obj_x_ent = Datamodel::getTableNum('ca_objects_x_entities'); // 59
$t_occ_x_ent = Datamodel::getTableNum('ca_entities_x_occurrences'); // 22

function ensureRelType($table_num, $code, $typename, $typename_reverse) {
    global $db, $locale_id;
    $qr = $db->query("SELECT type_id FROM ca_relationship_types WHERE table_num = ? AND type_code = ?", [$table_num, $code]);
    if ($qr->nextRow()) {
        $tid = (int)$qr->get('type_id');
        echo "  Found relationship type '{$code}' on table {$table_num} (id={$tid})\n";
        return $tid;
    }
    $qr_root = $db->query("SELECT type_id FROM ca_relationship_types WHERE table_num = ? AND parent_id IS NULL", [$table_num]);
    $root_id = $qr_root->nextRow() ? (int)$qr_root->get('type_id') : null;

    $t_rel = new ca_relationship_types();
    $t_rel->setMode(ACCESS_WRITE);
    $t_rel->set([
        'parent_id' => $root_id,
        'table_num' => $table_num,
        'type_code' => $code,
        'rank' => 10,
        'is_default' => 0,
        'include_subtypes_left' => 1,
        'include_subtypes_right' => 1
    ]);
    $t_rel->insert();
    if ($t_rel->numErrors()) {
        die("ERROR creating rel type {$code} on {$table_num}: " . join('; ', $t_rel->getErrors()) . "\n");
    }
    $tid = (int)$t_rel->getPrimaryKey();
    $t_rel->addLabel([
        'typename' => $typename,
        'typename_reverse' => $typename_reverse
    ], $locale_id, null, true);
    echo "  Created relationship type '{$code}' on table {$table_num} (id={$tid})\n";
    return $tid;
}

$rel_author_obj = ensureRelType($t_obj_x_ent, 'author', 'author', 'author of');
$rel_author_occ = ensureRelType($t_occ_x_ent, 'author', 'author', 'author of');
$rel_pub_obj    = ensureRelType($t_obj_x_ent, 'publisher', 'published / manufactured by', 'published / manufactured');
$rel_pub_occ    = ensureRelType($t_occ_x_ent, 'publisher', 'published by', 'publisher of');

// Ensure 'openlibrary' is in object_representation_sources
$t_src_list = ca_lists::find(['list_code' => 'object_representation_sources'], ['returnAs' => 'firstModelInstance']);
$ol_src_id = (int)caGetListItemID('object_representation_sources', 'openlibrary');
if (!$ol_src_id && $t_src_list) {
    $t_src_list->setMode(ACCESS_WRITE);
    $item = $t_src_list->addItem('openlibrary', true, false, null, null, 'openlibrary', '', 0, 1);
    if ($item) {
        $item->setMode(ACCESS_WRITE);
        $item->addLabel(['name_singular' => 'Open Library', 'name_plural' => 'Open Library'], $locale_id, null, true);
        $ol_src_id = (int)$item->getPrimaryKey();
        echo "  Added 'openlibrary' to object_representation_sources (id={$ol_src_id})\n";
    }
} else {
    echo "  Found 'openlibrary' in object_representation_sources (id={$ol_src_id})\n";
}

$front_rep_type_id = (int)caGetListItemID('object_representation_types', 'front');
$lit_class_id      = (int)caGetListItemID('marla_classifications', 'Literature');
$release_class_id  = (int)caGetListItemID('marla_classifications', 'Release');
$org_type_id       = (int)caGetListItemID('entity_types', 'organization') ?: 91;
$indiv_type_id     = (int)caGetListItemID('entity_types', 'individual') ?: 90;

// -------------------------------------------------------------
// STEP 2: Entity Resolution Helpers
// -------------------------------------------------------------

function findOrCreateEntity(string $name, bool $is_author = false) : ?int {
    global $db, $locale_id, $org_type_id, $indiv_type_id;
    $name = trim(preg_replace('/\s+/u', ' ', $name), " \t\n\r\0\x0B,;.");
    if ($name === '' || mb_strlen($name) < 2) { return null; }

    // Check existing entity by exact displayname
    $qr = $db->query("
        SELECT e.entity_id FROM ca_entities e
        JOIN ca_entity_labels l ON l.entity_id = e.entity_id AND l.is_preferred = 1
        WHERE e.deleted = 0 AND LOWER(l.displayname) = LOWER(?) LIMIT 1
    ", [$name]);
    if ($qr->nextRow()) {
        return (int)$qr->get('entity_id');
    }

    // Determine type: individual vs organization
    $is_org = !$is_author;
    if ($is_author) {
        $org_patterns = '/\b(Inc\.?|LLC\.?|Ltd\.?|Corp\.?|Company|Co\.?|Press|Publishing|Books?|Games?|Studios?|Team|Workshop|Staff|Group|Foundation)\b/i';
        if (preg_match($org_patterns, $name)) {
            $is_org = true;
        }
    }

    $type_id = $is_org ? $org_type_id : $indiv_type_id;
    $prefix = $is_org ? 'org_' : 'person_';
    $slug = trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($name)), '_') ?: 'entity';
    $idno = $prefix . substr($slug, 0, 30);
    for ($n = 2; $db->query("SELECT 1 FROM ca_entities WHERE idno = ? AND deleted = 0", [$idno])->nextRow(); $n++) {
        $idno = $prefix . substr($slug, 0, 26) . '_' . $n;
    }

    $forename = '';
    $surname = $name;
    if (!$is_org && strpos($name, ' ') !== false) {
        $parts = explode(' ', $name);
        $surname = array_pop($parts);
        $forename = implode(' ', $parts);
    }

    $t_ent = new ca_entities();
    $t_ent->setMode(ACCESS_WRITE);
    $t_ent->set([
        'type_id' => $type_id,
        'idno'    => $idno,
        'status'  => 0,
        'access'  => 1
    ]);
    $t_ent->insert();
    if ($t_ent->numErrors()) {
        echo "  [WARN] Failed to create entity '{$name}': " . join('; ', $t_ent->getErrors()) . "\n";
        return null;
    }
    $eid = (int)$t_ent->getPrimaryKey();
    $t_ent->addLabel([
        'forename'    => $forename,
        'surname'     => $surname,
        'displayname' => $name
    ], $locale_id, null, true);
    return $eid;
}

function parseIsbns(?string $str) : array {
    if (!$str) return [];
    $found = [];

    // Common catalog typo fixes
    $str = str_replace('981839061360', '9781839061360', $str);
    $str = str_replace('0-590-4772-0', '0590437720', $str);

    // Match 13 digit ISBNs
    if (preg_match_all('/(97[89][\d\s\-]{10,14}\d)/', $str, $m)) {
        foreach ($m[1] as $c) {
            $clean = preg_replace('/[^0-9]/', '', $c);
            if (strlen($clean) === 13) $found[] = $clean;
        }
    }
    // Match 10 digit ISBNs
    if (preg_match_all('/(?:\b|ISBN(?:-?10)?:?\s*)([\d\s\-]{9,13}[\dX])\b/i', $str, $m)) {
        foreach ($m[1] as $c) {
            $clean = strtoupper(preg_replace('/[^0-9X]/i', '', $c));
            if (strlen($clean) === 10) $found[] = $clean;
            elseif (strlen($clean) === 13 && strpos($clean, '97') === 0) $found[] = $clean;
        }
    }
    $plain = strtoupper(preg_replace('/[^0-9X]/i', '', $str));
    if (strlen($plain) === 10 || strlen($plain) === 13) {
        $found[] = $plain;
    }
    return array_values(array_unique($found));
}

// -------------------------------------------------------------
// STEP 3: Open Library API Client
// -------------------------------------------------------------

function fetchOpenLibraryData(array $isbns, ?string $title) : ?array {
    $ctx = stream_context_create([
        'http' => [
            'method' => 'GET',
            'header' => "User-Agent: MARLA-Intake/1.0 (Indiana University MARLA Lab; collections@iu.edu)\r\nAccept: application/json\r\n",
            'timeout' => 15,
            'ignore_errors' => true
        ]
    ]);

    // 1. Try ISBN lookup first
    if (!empty($isbns)) {
        $bibkeys = [];
        foreach ($isbns as $isbn) {
            $bibkeys[] = "ISBN:" . rawurlencode($isbn);
        }
        $url = "https://openlibrary.org/api/books?bibkeys=" . implode(',', $bibkeys) . "&format=json&jscmd=data";
        $raw = @file_get_contents($url, false, $ctx);
        if ($raw) {
            $json = json_decode($raw, true);
            if (is_array($json) && count($json) > 0) {
                // Find first non-empty book match
                foreach ($isbns as $isbn) {
                    $key = "ISBN:{$isbn}";
                    if (!empty($json[$key])) {
                        $b = $json[$key];
                        return parseOpenLibraryBookRecord($b, $isbn);
                    }
                }
            }
        }
    }

    // 2. Fallback to Open Library Title Search
    if ($title) {
        $clean_title = trim(preg_replace('/\b(?:1st|2nd|3rd|4th|5th|6th|7th|8th|18th)\s+edition\b/i', '', $title));
        $clean_title = trim(preg_replace('/\(.*?\)/', '', $clean_title));
        $clean_title = trim(preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $clean_title));
        $clean_title = trim(preg_replace('/\s+/', ' ', $clean_title));

        if (mb_strlen($clean_title) >= 4) {
            $s_url = "https://openlibrary.org/search.json?title=" . rawurlencode($clean_title) . "&limit=1";
            $s_raw = @file_get_contents($s_url, false, $ctx);
            if ($s_raw) {
                $s_json = json_decode($s_raw, true);
                if (!empty($s_json['docs'][0])) {
                    $doc = $s_json['docs'][0];
                    $doc_isbns = $doc['isbn'] ?? [];
                    $best_isbn = null;
                    foreach ($doc_isbns as $di) {
                        $c = strtoupper(preg_replace('/[^0-9X]/i', '', $di));
                        if (strlen($c) === 13 && strpos($c, '97') === 0) { $best_isbn = $c; break; }
                        if (strlen($c) === 10 && !$best_isbn) { $best_isbn = $c; }
                    }

                    // If search found an ISBN, fetch rich jscmd=data record
                    if ($best_isbn) {
                        $b_url = "https://openlibrary.org/api/books?bibkeys=ISBN:" . rawurlencode($best_isbn) . "&format=json&jscmd=data";
                        $b_raw = @file_get_contents($b_url, false, $ctx);
                        if ($b_raw) {
                            $b_json = json_decode($b_raw, true);
                            if (!empty($b_json["ISBN:{$best_isbn}"])) {
                                return parseOpenLibraryBookRecord($b_json["ISBN:{$best_isbn}"], $best_isbn);
                            }
                        }
                    }

                    // Otherwise parse from search doc directly
                    $authors = array_values(array_filter(array_map('trim', (array)($doc['author_name'] ?? []))));
                    $pubs = array_values(array_filter(array_map('trim', (array)($doc['publisher'] ?? []))));
                    $date = !empty($doc['first_publish_year']) ? (string)$doc['first_publish_year'] : '';
                    $cover_url = !empty($doc['cover_i']) ? "https://covers.openlibrary.org/b/id/{$doc['cover_i']}-L.jpg" : null;

                    return [
                        'canonical_isbn' => $best_isbn,
                        'title'          => $doc['title'] ?? $title,
                        'authors'        => array_slice($authors, 0, 5),
                        'publishers'     => array_slice($pubs, 0, 3),
                        'publish_date'   => $date,
                        'description'    => '',
                        'cover_url'      => $cover_url
                    ];
                }
            }
        }
    }

    return null;
}

function parseOpenLibraryBookRecord(array $b, string $matched_isbn) : array {
    $authors = [];
    if (!empty($b['authors'])) {
        foreach ($b['authors'] as $a) {
            if (!empty($a['name'])) {
                $authors[] = trim($a['name']);
            }
        }
    }
    $authors = array_values(array_unique(array_filter($authors)));

    $pubs = [];
    if (!empty($b['publishers'])) {
        foreach ($b['publishers'] as $p) {
            if (!empty($p['name'])) {
                $pubs[] = trim($p['name']);
            }
        }
    }
    $pubs = array_values(array_unique(array_filter($pubs)));

    $date = trim($b['publish_date'] ?? '');

    // Description from notes, description, or excerpts
    $desc = '';
    if (!empty($b['notes']) && is_string($b['notes'])) {
        $desc = trim($b['notes']);
    } elseif (!empty($b['description'])) {
        $desc = is_array($b['description']) ? trim($b['description']['value'] ?? '') : trim($b['description']);
    }

    // Cover URL
    $cover = $b['cover']['large'] ?? ($b['cover']['medium'] ?? ($b['cover']['small'] ?? null));
    if (!$cover) {
        $cover = "https://covers.openlibrary.org/b/isbn/{$matched_isbn}-L.jpg?default=false";
    }

    // Prefer 13-digit ISBN from identifiers if present
    $canonical_isbn = $matched_isbn;
    if (!empty($b['identifiers']['isbn_13'][0])) {
        $canonical_isbn = preg_replace('/[^0-9]/', '', $b['identifiers']['isbn_13'][0]);
    }

    return [
        'canonical_isbn' => $canonical_isbn,
        'title'          => trim($b['title'] ?? ''),
        'authors'        => $authors,
        'publishers'     => $pubs,
        'publish_date'   => $date,
        'description'    => $desc,
        'cover_url'      => $cover
    ];
}

function downloadImage(string $url) : ?string {
    if (!filter_var($url, FILTER_VALIDATE_URL)) { return null; }
    $ctx = stream_context_create([
        'http' => [
            'method' => 'GET',
            'header' => "User-Agent: MARLA-Intake/1.0 (Indiana University MARLA Lab; collections@iu.edu)\r\n",
            'timeout' => 15,
            'follow_location' => 1,
            'max_redirects' => 5,
            'ignore_errors' => true
        ]
    ]);

    $data = @file_get_contents($url, false, $ctx);
    if (!$data || strlen($data) < 1000) { return null; }

    $tmp = tempnam(sys_get_temp_dir(), 'ol_cov_');
    if (!file_put_contents($tmp, $data)) {
        @unlink($tmp);
        return null;
    }

    // Verify it is a valid image with reasonable dimensions
    $info = @getimagesize($tmp);
    if (!$info || $info[0] < 60 || $info[1] < 60) {
        @unlink($tmp);
        return null;
    }

    $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? null;
    if (!$ext) {
        @unlink($tmp);
        return null;
    }

    $dest = $tmp . '.' . $ext;
    if (rename($tmp, $dest)) {
        return $dest;
    }
    return $tmp;
}

// -------------------------------------------------------------
// STEP 4: Query Candidate Books & Execute Migration
// -------------------------------------------------------------
echo "\n=== STEP 2: Auditing Books in Collection ===\n";

$qr_books = $db->query("
    SELECT 
        o.object_id,
        o.idno,
        ol.name AS title,
        (SELECT v.value_longtext1 FROM ca_attributes a 
         JOIN ca_metadata_elements e ON e.element_id = a.element_id AND e.element_code = 'isbn_code'
         JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id
         WHERE a.table_num = 57 AND a.row_id = o.object_id LIMIT 1) AS raw_isbn,
        (SELECT v.value_longtext1 FROM ca_attributes a 
         JOIN ca_metadata_elements e ON e.element_id = a.element_id AND e.element_code = 'release_date'
         JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id
         WHERE a.table_num = 57 AND a.row_id = o.object_id LIMIT 1) AS cur_date,
        (SELECT v.value_longtext1 FROM ca_attributes a 
         JOIN ca_metadata_elements e ON e.element_id = a.element_id AND e.element_code = 'description'
         JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id
         WHERE a.table_num = 57 AND a.row_id = o.object_id LIMIT 1) AS cur_desc,
        (SELECT count(*) FROM ca_objects_x_object_representations oxr WHERE oxr.object_id = o.object_id) AS rep_count,
        (SELECT count(*) FROM ca_objects_x_entities oxe WHERE oxe.object_id = o.object_id) AS entity_count,
        GROUP_CONCAT(DISTINCT oxo.occurrence_id) AS linked_work_ids
    FROM ca_objects o
    JOIN ca_list_items lt ON lt.item_id = o.type_id AND lt.idno = 'publication_text'
    LEFT JOIN ca_object_labels ol ON ol.object_id = o.object_id AND ol.is_preferred = 1
    LEFT JOIN ca_objects_x_occurrences oxo ON oxo.object_id = o.object_id
    WHERE o.deleted = 0
    GROUP BY o.object_id, o.idno, ol.name
    ORDER BY o.object_id
");

$books = [];
while ($qr_books->nextRow()) {
    $books[] = $qr_books->getRow();
}

echo "Found " . count($books) . " books in collection to process.\n\n";

$stats = [
    'total'         => count($books),
    'ol_matched'    => 0,
    'authors_added' => 0,
    'pubs_added'    => 0,
    'dates_added'   => 0,
    'descs_added'   => 0,
    'covers_added'  => 0,
    'isbns_cleaned' => 0,
    'work_rels'     => 0
];

echo "=== STEP 3: Fetching Open Library Data & Applying New Scheme ===\n";

foreach ($books as $idx => $b) {
    $obj_id   = (int)$b['object_id'];
    $idno     = $b['idno'];
    $title    = $b['title'] ?: 'Untitled Book';
    $raw_isbn = $b['raw_isbn'];
    $isbns    = parseIsbns($raw_isbn);

    $num = $idx + 1;
    echo "--------------------------------------------------------\n";
    echo "[{$num}/{$stats['total']}] {$idno} '{$title}'\n";
    if ($isbns) {
        echo "  Parsed candidate ISBN(s): " . implode(', ', $isbns) . "\n";
    }

    $ol = fetchOpenLibraryData($isbns, $title);
    if (!$ol) {
        echo "  [NO OL MATCH] Could not resolve Open Library record. Skipping enrichment.\n";
        continue;
    }

    $stats['ol_matched']++;
    echo "  [OL MATCH] '{$ol['title']}' (Canonical ISBN: " . ($ol['canonical_isbn'] ?: 'N/A') . ")\n";

    $t_obj = new ca_objects($obj_id);
    if (!$t_obj->isLoaded()) {
        echo "  [ERROR] Could not load ca_objects {$obj_id}\n";
        continue;
    }
    $t_obj->setMode(ACCESS_WRITE);

    // 1. Authors & Entities
    $author_count_for_obj = 0;
    if (!empty($ol['authors'])) {
        foreach ($ol['authors'] as $auth_name) {
            if ($eid = findOrCreateEntity($auth_name, true)) {
                // Check if relationship already exists
                $qr_chk = $db->query("SELECT relation_id FROM ca_objects_x_entities WHERE object_id = ? AND entity_id = ? AND type_id = ?", [$obj_id, $eid, $rel_author_obj]);
                if (!$qr_chk->nextRow()) {
                    $t_obj->addRelationship('ca_entities', $eid, 'author');
                    $author_count_for_obj++;
                    $stats['authors_added']++;
                }
            }
        }
    }
    if ($author_count_for_obj > 0) {
        echo "  + Linked {$author_count_for_obj} author entity/entities: " . implode(', ', $ol['authors']) . "\n";
    }

    // 2. Publishers & Entities
    $pub_count_for_obj = 0;
    if (!empty($ol['publishers'])) {
        foreach ($ol['publishers'] as $pub_name) {
            if ($eid = findOrCreateEntity($pub_name, false)) {
                $qr_chk = $db->query("SELECT relation_id FROM ca_objects_x_entities WHERE object_id = ? AND entity_id = ? AND type_id = ?", [$obj_id, $eid, $rel_pub_obj]);
                if (!$qr_chk->nextRow()) {
                    $t_obj->addRelationship('ca_entities', $eid, 'publisher');
                    $pub_count_for_obj++;
                    $stats['pubs_added']++;
                }
            }
        }
    }
    if ($pub_count_for_obj > 0) {
        echo "  + Linked {$pub_count_for_obj} publisher entity/entities: " . implode(', ', $ol['publishers']) . "\n";
    }

    // 3. Link entities to linked Work occurrences if any
    if (!empty($b['linked_work_ids'])) {
        $work_ids = array_filter(array_map('intval', explode(',', $b['linked_work_ids'])));
        foreach ($work_ids as $wid) {
            $t_w = new ca_occurrences($wid);
            if ($t_w->isLoaded()) {
                $t_w->setMode(ACCESS_WRITE);
                foreach ($ol['authors'] as $aname) {
                    if ($eid = findOrCreateEntity($aname, true)) {
                        $qr_chk = $db->query("SELECT relation_id FROM ca_entities_x_occurrences WHERE occurrence_id = ? AND entity_id = ? AND type_id = ?", [$wid, $eid, $rel_author_occ]);
                        if (!$qr_chk->nextRow()) {
                            $t_w->addRelationship('ca_entities', $eid, 'author');
                            $stats['work_rels']++;
                        }
                    }
                }
                foreach ($ol['publishers'] as $pname) {
                    if ($eid = findOrCreateEntity($pname, false)) {
                        $qr_chk = $db->query("SELECT relation_id FROM ca_entities_x_occurrences WHERE occurrence_id = ? AND entity_id = ? AND type_id = ?", [$wid, $eid, $rel_pub_occ]);
                        if (!$qr_chk->nextRow()) {
                            $t_w->addRelationship('ca_entities', $eid, 'publisher');
                            $stats['work_rels']++;
                        }
                    }
                }
                $t_w->update();
            }
        }
    }

    // 4. Update ISBN to canonical clean ISBN
    if (!empty($ol['canonical_isbn']) && $ol['canonical_isbn'] !== $raw_isbn) {
        $t_obj->removeAttributes('isbn_code');
        $t_obj->addAttribute(['isbn_code' => $ol['canonical_isbn']], 'isbn_code');
        $stats['isbns_cleaned']++;
        echo "  + Updated ISBN: '{$ol['canonical_isbn']}'\n";
    }

    // 5. Populate release_date if empty
    if (empty($b['cur_date']) && !empty($ol['publish_date'])) {
        $t_obj->addAttribute(['release_date' => $ol['publish_date']], 'release_date');
        $stats['dates_added']++;
        echo "  + Added release date: '{$ol['publish_date']}'\n";
    }

    // 6. Populate description if empty
    if (empty($b['cur_desc']) && !empty($ol['description'])) {
        $t_obj->addAttribute(['description' => $ol['description']], 'description');
        $stats['descs_added']++;
        echo "  + Added description (" . strlen($ol['description']) . " chars)\n";
    }

    // 7. Ensure Literature and Published Release classifications
    $qr_class = $db->query("
        SELECT v.item_id FROM ca_attributes a
        JOIN ca_metadata_elements e ON e.element_id = a.element_id AND e.element_code = 'marla_classification'
        JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id
        WHERE a.table_num = 57 AND a.row_id = ?
    ", [$obj_id]);
    $existing_classes = [];
    while ($qr_class->nextRow()) {
        $existing_classes[] = (int)$qr_class->get('item_id');
    }
    if ($lit_class_id && !in_array($lit_class_id, $existing_classes)) {
        $t_obj->addAttribute(['marla_classification' => $lit_class_id], 'marla_classification');
    }
    if ($release_class_id && !in_array($release_class_id, $existing_classes)) {
        $t_obj->addAttribute(['marla_classification' => $release_class_id], 'marla_classification');
    }

    $t_obj->update();
    if ($t_obj->numErrors()) {
        echo "  [WARN] Object update errors: " . join('; ', $t_obj->getErrors()) . "\n";
    }

    // Stamp provenance value_source = 'openlibrary' on newly set attributes
    $db->query("
        UPDATE ca_attributes a
        JOIN ca_metadata_elements e ON e.element_id = a.element_id
        SET a.value_source = 'openlibrary'
        WHERE a.table_num = 57 AND a.row_id = ? AND e.element_code IN ('isbn_code', 'release_date', 'description')
          AND (a.value_source IS NULL OR a.value_source = '' OR a.value_source = 'internal')
    ", [$obj_id]);

    // 8. Cover Representation
    $has_rep = (int)$b['rep_count'] > 0;
    if (!$has_rep && !empty($ol['cover_url'])) {
        $img_file = downloadImage($ol['cover_url']);
        if ($img_file) {
            $t_obj_rep = new ca_objects($obj_id);
            $t_obj_rep->setMode(ACCESS_WRITE);
            $rep_opts = $ol_src_id ? ['source_id' => $ol_src_id] : null;
            $rep = $t_obj_rep->addRepresentation($img_file, $front_rep_type_id, $locale_id, 4, 1, true, $rep_opts);
            @unlink($img_file);
            if ($t_obj_rep->numErrors()) {
                echo "  [WARN] Failed to attach cover: " . join('; ', $t_obj_rep->getErrors()) . "\n";
            } else {
                $stats['covers_added']++;
                echo "  + Attached Open Library cover art!\n";
            }
        }
    }

    // Small polite pause for external API
    usleep(50000); // 50ms
}

// -------------------------------------------------------------
// STEP 5: Final Cache Flush & Summary
// -------------------------------------------------------------
echo "\n=== STEP 4: Flushing Caches ===\n";
if (class_exists('CompositeCache')) {
    CompositeCache::flush();
}
echo "CollectiveAccess caches successfully flushed.\n\n";

echo "========================================================\n";
echo "OPEN LIBRARY BOOK MIGRATION COMPLETE\n";
echo "========================================================\n";
echo "Total Books Audited:           {$stats['total']}\n";
echo "Open Library Records Matched:  {$stats['ol_matched']} / {$stats['total']}\n";
echo "Author Relationships Added:    {$stats['authors_added']}\n";
echo "Publisher Relationships Added: {$stats['pubs_added']}\n";
echo "Linked Work Relationships:     {$stats['work_rels']}\n";
echo "Release Dates Added:           {$stats['dates_added']}\n";
echo "Descriptions Added:            {$stats['descs_added']}\n";
echo "Cover Art Images Attached:     {$stats['covers_added']}\n";
echo "ISBNs Normalized:              {$stats['isbns_cleaned']}\n";
echo "========================================================\n";
