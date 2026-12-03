<?php
/**
 * Export the schema profile (what `caUtils export-profile` does). In the MARLA containers caUtils
 * connects before setup.php has read CA_DB_PASSWORD from the environment and fails with
 * "Access denied ... (using password: NO)"; this loads setup.php first.
 *
 *   podman cp tools/export_profile.php marla-ca-web:/tmp/export_profile.php
 *   podman exec -u www-data marla-ca-web php /tmp/export_profile.php
 *   podman cp marla-ca-web:/tmp/marla_profile.xml profile/marla_profile.xml
 */
define('__CA_APP_MODE__', 'CLI');
require_once(file_exists(__DIR__ . '/setup.php') ? __DIR__ . '/setup.php' : '/var/www/html/setup.php');
require_once(__CA_LIB_DIR__ . '/ConfigurationExporter.php');
$xml = ConfigurationExporter::exportConfigurationAsXML('MARLA', 'MARLA ROM Collection (exported from the live system)', null, null, null);
file_put_contents('/tmp/marla_profile.xml', $xml);
echo "Wrote /tmp/marla_profile.xml (" . strlen($xml) . " bytes)\n";
