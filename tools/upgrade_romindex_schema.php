<?php
/**
 * upgrade_romindex_schema.php
 *
 * Expands MARLA's CollectiveAccess schema to support:
 * 1. Occurrence Types:
 *    - software_build (Software Build / ROM Expression / Checksum Profile)
 *    - software_package (Published Package / Compilation / Retail Bundle)
 * 2. Occurrence <-> Occurrence Relationships (ca_occurrences_x_occurrences, table 69):
 *    - package_contains_work (Package contains Playable Work / is packaged in)
 * 3. Metadata Elements:
 *    - rom_crc32 (CRC32 Checksum, on ca_occurrences and ca_objects)
 *    - flashcart_path (Kiosk / EverDrive SD path on ca_occurrences)
 *    - media_roles (Comma-delimited or named media roles on ca_occurrences)
 *    - media_part_count (Expected physical media count, default 1 on ca_occurrences)
 *    - media_role (Specific role fulfilled by physical media part on ca_objects)
 */

define('__CA_APP_MODE__', 'CLI');
require_once(file_exists(__DIR__ . '/setup.php') ? __DIR__ . '/setup.php' : '/var/www/html/setup.php');

$db = new Db();
$locale_id = 1; // en_US

echo "=== STEP 1: Ensuring Occurrence Types (software_build, software_package) ===\n";

$t_occ_types = ca_lists::find(['list_code' => 'occurrence_types'], ['returnAs' => 'firstModelInstance']);
if (!$t_occ_types) {
    die("ERROR: occurrence_types list not found!\n");
}
$list_id = $t_occ_types->getPrimaryKey();

function ensureOccurrenceType($idno, $name_sing, $name_plur, $rank = 10) {
    global $db, $list_id, $locale_id;
    $qr = $db->query("SELECT item_id FROM ca_list_items WHERE list_id = ? AND idno = ?", [$list_id, $idno]);
    if ($qr->nextRow()) {
        $item_id = (int)$qr->get('item_id');
        echo "  Found occurrence type '{$idno}' (id={$item_id})\n";
        return $item_id;
    }
    $t_item = new ca_list_items();
    $t_item->setMode(ACCESS_WRITE);
    $t_item->set([
        'list_id' => $list_id,
        'idno' => $idno,
        'enabled' => 1,
        'rank' => $rank,
        'is_default' => 0
    ]);
    $t_item->insert();
    if ($t_item->numErrors()) {
        die("ERROR creating occurrence type {$idno}: " . join('; ', $t_item->getErrors()) . "\n");
    }
    $item_id = (int)$t_item->getPrimaryKey();
    $t_item->addLabel(['name_singular' => $name_sing, 'name_plural' => $name_plur], $locale_id, null, true);
    echo "  Created occurrence type '{$idno}' (id={$item_id})\n";
    return $item_id;
}

$type_work    = ensureOccurrenceType('software_ip', 'Software / Game Intellectual Property (Work)', 'Software / Game Intellectual Properties (Works)', 1);
$type_build   = ensureOccurrenceType('software_build', 'Software Build / ROM Expression', 'Software Builds / ROM Expressions', 2);
$type_package = ensureOccurrenceType('software_package', 'Published Package / Compilation / Bundle', 'Published Packages / Compilations / Bundles', 3);

echo "\n=== STEP 2: Ensuring Occurrence-Occurrence Relationship Types (table 69) ===\n";
$t_occ_x_occ = Datamodel::getTableNum('ca_occurrences_x_occurrences'); // 69

function ensureRelationshipType($table_num, $type_code, $typename, $typename_reverse, $sub_left = null, $sub_right = null, $is_default = 1) {
    global $db, $locale_id;
    
    // First, ensure the root relationship type exists for this table
    $root_code = "root_for_{$table_num}";
    $qr_root = $db->query("SELECT type_id FROM ca_relationship_types WHERE table_num = ? AND parent_id IS NULL", [$table_num]);
    if ($qr_root->nextRow()) {
        $root_id = (int)$qr_root->get('type_id');
    } else {
        $t_root = new ca_relationship_types();
        $t_root->setMode(ACCESS_WRITE);
        $t_root->set([
            'table_num' => $table_num,
            'type_code' => $root_code,
            'parent_id' => null,
            'is_default' => 0,
            'rank' => 0
        ]);
        $t_root->insert();
        if ($t_root->numErrors()) {
            die("ERROR creating root rel type for {$table_num}: " . join('; ', $t_root->getErrors()) . "\n");
        }
        $root_id = (int)$t_root->getPrimaryKey();
        $t_root->addLabel([
            'typename' => $root_code,
            'typename_reverse' => $root_code
        ], $locale_id, null, true);
        echo "  Created root relationship type '{$root_code}' (id={$root_id})\n";
    }

    $qr = $db->query("SELECT type_id FROM ca_relationship_types WHERE table_num = ? AND type_code = ?", [$table_num, $type_code]);
    if ($qr->nextRow()) {
        $type_id = (int)$qr->get('type_id');
        echo "  Found relationship type '{$type_code}' (id={$type_id})\n";
        return $type_id;
    }

    $t_rel = new ca_relationship_types();
    $t_rel->setMode(ACCESS_WRITE);
    $t_rel->set([
        'parent_id' => $root_id,
        'table_num' => $table_num,
        'type_code' => $type_code,
        'rank' => 10,
        'is_default' => $is_default,
        'sub_type_left_id' => $sub_left,
        'sub_type_right_id' => $sub_right,
        'include_subtypes_left' => 1,
        'include_subtypes_right' => 1
    ]);
    $t_rel->insert();
    if ($t_rel->numErrors()) {
        die("ERROR creating rel type {$type_code}: " . join('; ', $t_rel->getErrors()) . "\n");
    }
    $type_id = (int)$t_rel->getPrimaryKey();
    $t_rel->addLabel([
        'typename' => $typename,
        'typename_reverse' => $typename_reverse
    ], $locale_id, null, true);
    echo "  Created relationship type '{$type_code}' (id={$type_id})\n";
    return $type_id;
}

$rel_pkg_work = ensureRelationshipType($t_occ_x_occ, 'package_contains_work', 'contains playable work', 'is packaged in', $type_package, $type_work, 1);

echo "\n=== STEP 3: Ensuring Metadata Elements (rom_crc32, flashcart_path, media_roles, media_part_count, media_role) ===\n";

function ensureTextMetadataElement($element_code, $label_name, $tables = [57], $occ_types = [114, 286, 287]) {
    global $db, $locale_id;
    $t_el = ca_metadata_elements::find(['element_code' => $element_code], ['returnAs' => 'firstModelInstance']);
    if (!$t_el) {
        $t_el = new ca_metadata_elements();
        $t_el->setMode(ACCESS_WRITE);
        $t_el->set('element_code', $element_code);
        $t_el->set('datatype', 1); // Text (1 = Text, 0 = Container)
        $t_el->insert();
        if ($t_el->numErrors()) {
            die("ERROR creating metadata element {$element_code}: " . join('; ', $t_el->getErrors()) . "\n");
        }
        $t_el->addLabel(['name' => $label_name], $locale_id, null, true);
        echo "  Created metadata element '{$element_code}'\n";
    } else {
        echo "  Found metadata element '{$element_code}'\n";
    }

    $el_id = (int)$t_el->getPrimaryKey();
    foreach ($tables as $tnum) {
        if ($tnum == 67) { // ca_occurrences requires explicit type_ids
            foreach ($occ_types as $type_id) {
                $qr = $db->query("SELECT restriction_id FROM ca_metadata_type_restrictions WHERE element_id = ? AND table_num = ? AND type_id = ?", [$el_id, $tnum, $type_id]);
                if (!$qr->nextRow()) {
                    $t_r = new ca_metadata_type_restrictions();
                    $t_r->setMode(ACCESS_WRITE);
                    $t_r->set('table_num', $tnum);
                    $t_r->set('type_id', $type_id);
                    $t_r->set('element_id', $el_id);
                    $t_r->set('include_subtypes', 1);
                    $t_r->insert();
                    echo "    Bound '{$element_code}' to table 67 (occurrence type {$type_id})\n";
                }
            }
        } else {
            $qr = $db->query("SELECT restriction_id FROM ca_metadata_type_restrictions WHERE element_id = ? AND table_num = ?", [$el_id, $tnum]);
            if (!$qr->nextRow()) {
                $t_r = new ca_metadata_type_restrictions();
                $t_r->setMode(ACCESS_WRITE);
                $t_r->set('table_num', $tnum);
                $t_r->set('type_id', null);
                $t_r->set('element_id', $el_id);
                $t_r->set('include_subtypes', 1);
                $t_r->insert();
                echo "    Bound '{$element_code}' to table {$tnum}\n";
            }
        }
    }
    return $el_id;
}

$t_objects = Datamodel::getTableNum('ca_objects'); // 57
$t_occurrences = Datamodel::getTableNum('ca_occurrences'); // 67

// CRC32 Checksum (for both objects and occurrences)
ensureTextMetadataElement('rom_crc32', 'ROM CRC32 Checksum (Sanni OSCR V5 / No-Intro)', [$t_objects, $t_occurrences]);

// Flashcart Path on SD (ca_occurrences)
ensureTextMetadataElement('flashcart_path', 'Flashcart / Kiosk File Path', [$t_occurrences]);

// Media Part Count (total required discs/parts for a complete copy, ca_occurrences)
ensureTextMetadataElement('media_part_count', 'Required Media Parts Count (Discs/Carts, Default 1)', [$t_occurrences]);

// Media Roles (named roles: e.g. "Leon Disc, Claire Disc" or "Disc 1, Disc 2", ca_occurrences)
ensureTextMetadataElement('media_roles', 'Required Media Roles (e.g. Leon Disc, Claire Disc)', [$t_occurrences]);

// Media Role on Physical Part (e.g. "Cartridge", "Disc 1", "Claire Disc", ca_objects)
ensureTextMetadataElement('media_role', 'Physical Media Role (e.g. Disc 1, Claire Disc, Cartridge)', [$t_objects]);

echo "\n=== STEP 4: Ensuring Entity Relationship Types (ca_entities_x_occurrences [22], ca_objects_x_entities [59]) ===\n";
$t_occ_x_ent = Datamodel::getTableNum('ca_entities_x_occurrences'); // 22
$t_obj_x_ent = Datamodel::getTableNum('ca_objects_x_entities'); // 59

// On ca_entities_x_occurrences (Playable Work / IP <-> Entity)
$rel_dev_occ = ensureRelationshipType($t_occ_x_ent, 'developer', 'developed by', 'developer of');
$rel_pub_occ = ensureRelationshipType($t_occ_x_ent, 'publisher', 'published by', 'publisher of');

// On ca_objects_x_entities (Physical Copy / Release <-> Entity)
$rel_pub_obj = ensureRelationshipType($t_obj_x_ent, 'publisher', 'published by', 'publisher of');
$rel_dev_obj = ensureRelationshipType($t_obj_x_ent, 'developer', 'developed by', 'developer of');
$rel_dist_obj = ensureRelationshipType($t_obj_x_ent, 'distributor', 'distributed by', 'distributor of');

echo "\n=== STEP 5: Migrating Legacy Text Developer/Publisher to ca_entities Relationships ===\n";

function splitCompanyNames($str) {
    if (!$str) { return []; }
    $protected = preg_replace('/,\s*(Inc\.?|LLC\.?|Ltd\.?|Corp\.?|Co\.?|GmbH|S\.A\.?|K\.K\.?|B\.V\.?)/i', '###$1', $str);
    $parts = preg_split('/\s*[,;\/\n]\s*/', $protected);
    $result = [];
    foreach ($parts as $p) {
        $p = str_replace('###', ', ', $p);
        $p = trim($p, " \t\n\r\0\x0B");
        if ($p !== '') {
            $result[] = $p;
        }
    }
    return array_values(array_unique($result));
}

function findOrCreateOrgEntity($name) {
    global $db, $locale_id;
    $name = trim($name, " \t\n\r\0\x0B");
    if ($name === '') { return null; }

    $qr = $db->query("
        SELECT e.entity_id FROM ca_entities e
        JOIN ca_entity_labels l ON l.entity_id = e.entity_id AND l.is_preferred = 1
        WHERE e.deleted = 0 AND l.displayname = ? LIMIT 1
    ", [$name]);
    if ($qr->nextRow()) {
        return (int)$qr->get('entity_id');
    }

    $slug = trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($name)), '_') ?: 'entity';
    $idno = 'org_' . substr($slug, 0, 30);
    for ($n = 2; $db->query("SELECT 1 FROM ca_entities WHERE idno = ? AND deleted = 0", [$idno])->nextRow(); $n++) {
        $idno = 'org_' . substr($slug, 0, 26) . '_' . $n;
    }

    $t_ent = new ca_entities();
    $t_ent->setMode(ACCESS_WRITE);
    $org_type_id = caGetListItemID('entity_types', 'organization') ?: 1;
    $t_ent->set([
        'type_id' => $org_type_id,
        'idno' => $idno,
        'status' => 0,
        'access' => 1
    ]);
    $t_ent->insert();
    if ($t_ent->numErrors()) {
        echo "  Warning: Failed to create entity '{$name}': " . join('; ', $t_ent->getErrors()) . "\n";
        return null;
    }
    $eid = (int)$t_ent->getPrimaryKey();
    $t_ent->addLabel([
        'forename' => '',
        'surname' => $name,
        'displayname' => $name
    ], $locale_id, null, true);
    echo "  Created organization entity '{$name}' (id={$eid})\n";
    return $eid;
}

$qr_mig = $db->query("
    SELECT o.occurrence_id,
           MAX(CASE WHEN e.element_code = 'developer' THEN v.value_longtext1 END) AS dev_str,
           MAX(CASE WHEN e.element_code = 'publisher' THEN v.value_longtext1 END) AS pub_str
    FROM ca_occurrences o
    JOIN ca_attributes a ON a.table_num = 67 AND a.row_id = o.occurrence_id
    JOIN ca_metadata_elements e ON e.element_id = a.element_id AND e.element_code IN ('developer', 'publisher')
    JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id
    WHERE o.deleted = 0
    GROUP BY o.occurrence_id
");

$work_migrated = 0;
$rel_migrated = 0;

while ($qr_mig && $qr_mig->nextRow()) {
    $occ_id = (int)$qr_mig->get('occurrence_id');
    $dev_str = (string)$qr_mig->get('dev_str');
    $pub_str = (string)$qr_mig->get('pub_str');
    $t_w = new ca_occurrences($occ_id);
    if (!$t_w->isLoaded()) { continue; }

    $dev_eids = [];
    $pub_eids = [];

    if ($dev_str !== '') {
        $dev_names = splitCompanyNames($dev_str);
        foreach ($dev_names as $dname) {
            if ($eid = findOrCreateOrgEntity($dname)) {
                $dev_eids[] = $eid;
                $qr_chk = $db->query("SELECT relation_id FROM ca_entities_x_occurrences WHERE occurrence_id = ? AND entity_id = ? AND type_id = ?", [$occ_id, $eid, $rel_dev_occ]);
                if (!$qr_chk->nextRow()) {
                    $t_w->addRelationship('ca_entities', $eid, 'developer');
                }
            }
        }
    }
    if ($pub_str !== '') {
        $pub_names = splitCompanyNames($pub_str);
        foreach ($pub_names as $pname) {
            if ($eid = findOrCreateOrgEntity($pname)) {
                $pub_eids[] = $eid;
                $qr_chk = $db->query("SELECT relation_id FROM ca_entities_x_occurrences WHERE occurrence_id = ? AND entity_id = ? AND type_id = ?", [$occ_id, $eid, $rel_pub_occ]);
                if (!$qr_chk->nextRow()) {
                    $t_w->addRelationship('ca_entities', $eid, 'publisher');
                }
            }
        }
    }

    // Propagate default developer and publisher to linked parent physical release objects
    if (!empty($dev_eids) || !empty($pub_eids)) {
        $qr_objs = $db->query("
            SELECT oxo.object_id FROM ca_objects_x_occurrences oxo
            JOIN ca_objects o ON o.object_id = oxo.object_id AND o.deleted = 0
            WHERE oxo.occurrence_id = ? AND (o.parent_id IS NULL OR o.parent_id = 0)
        ", [$occ_id]);
        while ($qr_objs->nextRow()) {
            $obj_id = (int)$qr_objs->get('object_id');
            $t_obj = new ca_objects($obj_id);
            if (!$t_obj->isLoaded()) { continue; }

            foreach ($pub_eids as $peid) {
                $qr_chk = $db->query("SELECT relation_id FROM ca_objects_x_entities WHERE object_id = ? AND entity_id = ? AND type_id = ?", [$obj_id, $peid, $rel_pub_obj]);
                if (!$qr_chk->nextRow()) {
                    $t_obj->addRelationship('ca_entities', $peid, 'publisher');
                    $rel_migrated++;
                }
            }
            foreach ($dev_eids as $deid) {
                $qr_chk = $db->query("SELECT relation_id FROM ca_objects_x_entities WHERE object_id = ? AND entity_id = ? AND type_id = ?", [$obj_id, $deid, $rel_dev_obj]);
                if (!$qr_chk->nextRow()) {
                    $t_obj->addRelationship('ca_entities', $deid, 'developer');
                    $rel_migrated++;
                }
            }
        }
    }

    $work_migrated++;
    if ($work_migrated % 100 === 0) {
        echo "  Processed {$work_migrated} works...\n";
    }
}

echo "Migrated {$work_migrated} works and created {$rel_migrated} release relationships.\n";

echo "\n=== Schema Upgrade Complete! ===\n";
