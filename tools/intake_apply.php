<?php
/**
 * Applies a validated intake plan produced by intake_batch.py.
 * Runs inside marla-ca-web:  php intake_apply.php /tmp/intake_plan.json
 *
 * Everything happens in one database transaction: if any record fails, nothing
 * is kept. Prints one JSON line with the created records.
 */
define('__CA_APP_MODE__', 'CLI');
require_once(file_exists(__DIR__ . '/setup.php') ? __DIR__ . '/setup.php' : '/var/www/html/setup.php');
// Work idnos come from the intake plugin so every path mints them the same way.
require_once(__CA_APP_DIR__ . '/plugins/marlaIntake/marlaIntakePlugin.php');

const WORK_TYPE = 'software_ip';
const STORED_AT = 'stored_at';
const CONTAINS_IP = 'contains_ip';

$plan = json_decode(file_get_contents($argv[1] ?? ''), true);
if (!is_array($plan)) {
	echo json_encode(['success' => false, 'errors' => ['plan file unreadable']]), "\n";
	exit(1);
}

$locale_id = ca_locales::getDefaultCataloguingLocaleID();
$trans = new Transaction();
$errors = [];
$created_works = [];
$created_objects = [];
$work_ids = [];

function fail($model, $what) {
	global $errors;
	if ($model->numErrors()) { $errors[] = "{$what}: " . join('; ', $model->getErrors()); return true; }
	return false;
}

function addAttrs($model, $attrs) {
	foreach ($attrs as $element => $values) {
		foreach ($values as $v) {
			$model->addAttribute([$element => $v], $element);
		}
	}
}

// 1. New Works
foreach ($plan['new_works'] as $w) {
	$idno = marlaIntakePlugin::newWorkIdno();
	$t = new ca_occurrences();
	$t->setTransaction($trans);
	$t->set(['type_id' => WORK_TYPE, 'idno' => $idno, 'access' => 1, 'status' => 0]);
	$t->insert();
	if (fail($t, "Work '{$w['title']}'")) { break; }
	$t->addLabel(['name' => $w['title']], $locale_id, null, true);
	addAttrs($t, ['platform' => $w['platforms']]);
	$t->update();
	if (fail($t, "Work '{$w['title']}' attributes")) { break; }
	$work_ids[$w['key']] = (int)$t->getPrimaryKey();
	$created_works[] = ['occurrence_id' => (int)$t->getPrimaryKey(), 'idno' => $idno, 'title' => $w['title']];
}

// 2. Artifacts and component parts (rows are in file order, so parents come first)
$idno_to_id = [];
if (!$errors) {
	foreach ($plan['objects'] as $o) {
		$parent_id = null;
		if ($o['parent_idno']) {
			$parent_id = $idno_to_id[$o['parent_idno']] ?? null;
			if (!$parent_id) {
				$p = ca_objects::find(['idno' => $o['parent_idno'], 'deleted' => 0], ['returnAs' => 'firstId', 'transaction' => $trans]);
				$parent_id = $p ? (int)$p : null;
			}
			if (!$parent_id) { $errors[] = "Row {$o['row']}: parent {$o['parent_idno']} not found"; break; }
		}
		$t = new ca_objects();
		$t->setTransaction($trans);
		$t->set(['type_id' => $o['type_id'], 'idno' => $o['idno'], 'lot_id' => $o['lot_id'], 'parent_id' => $parent_id, 'access' => 1, 'status' => 0]);
		$t->insert();
		if (fail($t, "Row {$o['row']} ({$o['idno']})")) { break; }
		$t->addLabel(['name' => $o['title']], $locale_id, null, true);
		addAttrs($t, $o['attrs']);
		$t->update();
		if (fail($t, "Row {$o['row']} ({$o['idno']}) attributes")) { break; }

		if ($o['location_id']) {
			$t->addRelationship('ca_storage_locations', $o['location_id'], STORED_AT);
		}
		$work_id = $o['work_id'] ?: ($o['work_key'] ? ($work_ids[$o['work_key']] ?? null) : null);
		if ($work_id) {
			$t->addRelationship('ca_occurrences', $work_id, CONTAINS_IP);
		}
		if (fail($t, "Row {$o['row']} ({$o['idno']}) relationships")) { break; }

		$idno_to_id[$o['idno']] = (int)$t->getPrimaryKey();
		$created_objects[] = ['object_id' => (int)$t->getPrimaryKey(), 'idno' => $o['idno'], 'title' => $o['title']];
	}
}

// 3. Provenance: everything entered by staff is curatorial ('internal')
if (!$errors) {
	$db = $trans->getDb();
	$obj_ids = array_column($created_objects, 'object_id');
	$occ_ids = array_column($created_works, 'occurrence_id');
	if ($obj_ids) {
		$db->query("UPDATE ca_attributes SET value_source = 'internal' WHERE table_num = 57 AND row_id IN (?) AND (value_source IS NULL OR value_source = '')", [$obj_ids]);
	}
	if ($occ_ids) {
		$db->query("UPDATE ca_attributes SET value_source = 'internal' WHERE table_num = 67 AND row_id IN (?) AND (value_source IS NULL OR value_source = '')", [$occ_ids]);
	}
}

// 4. Providence set for reviewing and batch editing the new records
$set_id = null;
if (!$errors && $created_objects) {
	$t_set = new ca_sets();
	$t_set->setTransaction($trans);
	$t_set->set(['set_code' => substr($plan['set_code'], 0, 100), 'table_num' => Datamodel::getTableNum('ca_objects'),
	             'type_id' => 'user', 'user_id' => 1, 'access' => 0, 'status' => 0]);
	$t_set->insert();
	if (!fail($t_set, 'Intake set')) {
		$t_set->addLabel(['name' => $plan['set_name']], $locale_id, null, true);
		foreach ($created_objects as $rank => $co) {
			$t_set->addItem($co['object_id'], null, null, $rank + 1);
		}
		fail($t_set, 'Intake set items');
		$set_id = (int)$t_set->getPrimaryKey();
	}
}

if ($errors) {
	$trans->rollback();
	echo json_encode(['success' => false, 'errors' => $errors, 'works' => [], 'objects' => []]), "\n";
	exit(1);
}
$trans->commit();
echo json_encode(['success' => true, 'works' => $created_works, 'objects' => $created_objects, 'set_id' => $set_id, 'set_name' => $plan['set_name']]), "\n";
