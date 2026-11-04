<?php
/**
 * Adds the "Needs Reviewed" value to the Providence workflow status list
 * (list workflow_statuses, item value 5). Idempotent.
 * Run inside marla-ca-web:  php add_review_status.php
 */
define('__CA_APP_MODE__', 'CLI');
require_once(file_exists(__DIR__ . '/setup.php') ? __DIR__ . '/setup.php' : '/var/www/html/setup.php');

$t_list = new ca_lists();
$t_list->load(['list_code' => 'workflow_statuses']);
if (!$t_list->getPrimaryKey()) { echo json_encode(['success' => false, 'error' => 'workflow_statuses list not found']), "\n"; exit(1); }

$existing = ca_list_items::find(['list_id' => $t_list->getPrimaryKey(), 'idno' => 'needs_reviewed'], ['returnAs' => 'firstId']);
if ($existing) { echo json_encode(['success' => true, 'item_id' => (int)$existing, 'created' => false, 'item_value' => 5]), "\n"; exit(0); }

$t_list->setMode(ACCESS_WRITE);
$t_item = $t_list->addItem('5', true, false, null, null, 'needs_reviewed');
if (!$t_item) { echo json_encode(['success' => false, 'error' => join('; ', $t_list->getErrors())]), "\n"; exit(1); }
$t_item->setMode(ACCESS_WRITE);
$t_item->addLabel(['name_singular' => 'Needs Reviewed', 'name_plural' => 'Needs Reviewed'], ca_locales::getDefaultCataloguingLocaleID(), null, true);
CompositeCache::flush();
echo json_encode(['success' => !$t_item->numErrors(), 'item_id' => (int)$t_item->getPrimaryKey(), 'created' => true, 'item_value' => 5, 'errors' => $t_item->getErrors()]), "\n";
