<?php
/**
 * MARLA Idempotent Configuration Bootstrapper
 *
 * Converges a fresh or existing CollectiveAccess 2.0 installation to the MARLA
 * post-profile configuration in one ordered pass:
 *   1. Workflow review status ("Needs Reviewed", add_review_status.php)
 *   2. Simplified entity types (Individual / Organization, simplify_entity_types.php)
 *   3. Simplified 2-role RBAC (Administrator / User, simplify_roles.php)
 *   4. Arcade stations: games installed per station, disc counts on releases (setup_arcade_stations.php)
 *   5. Accession lot statuses, datepicker settings, & editor UIs (setup_marla_editor_uis.php)
 *
 * Usage:
 *   php tools/bootstrap_marla.php           # Dry run (shows planned commands)
 *   php tools/bootstrap_marla.php --apply   # Execute all bootstrap stages
 */

$apply = in_array('--apply', $argv, true);
$toolsDir = __DIR__;

$stages = [
    [
        'name' => 'Ensure Needs Reviewed workflow status',
        'cmd'  => 'php ' . escapeshellarg($toolsDir . '/add_review_status.php'),
    ],
    [
        'name' => 'Simplify entity types to Individual / Organization',
        'cmd'  => 'php ' . escapeshellarg($toolsDir . '/simplify_entity_types.php') . ' --apply',
    ],
    [
        'name' => 'Configure Administrator / User RBAC roles',
        'cmd'  => 'php ' . escapeshellarg($toolsDir . '/simplify_roles.php') . ' --apply',
    ],
    [
        'name' => 'Arcade stations: games installed per station, disc counts on releases',
        'cmd'  => 'php ' . escapeshellarg($toolsDir . '/setup_arcade_stations.php') . ' --apply',
    ],
    [
        'name' => 'Configure lot statuses, date picker, and MARLA editor UIs',
        'cmd'  => 'php ' . escapeshellarg($toolsDir . '/setup_marla_editor_uis.php'),
    ],
];

echo "MARLA Bootstrapper (" . ($apply ? "APPLY" : "DRY RUN") . ")\n";
foreach ($stages as $i => $stage) {
    $num = $i + 1;
    echo "\n[{$num}/" . count($stages) . "] {$stage['name']}\n";
    echo "  -> {$stage['cmd']}\n";
    if (!$apply) {
        continue;
    }
    passthru($stage['cmd'], $exitCode);
    if ($exitCode !== 0) {
        fwrite(STDERR, "ERROR: Stage {$num} failed with exit code {$exitCode}\n");
        exit($exitCode);
    }
}

echo "\n" . ($apply ? "Bootstrap complete.\n" : "Dry run complete. Re-run with --apply to execute.\n");
