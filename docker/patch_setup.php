<?php
/**
 * Build-time helper: converts CollectiveAccess setup.php-dist into setup.php
 * driven by container environment variables (CA_DB_HOST, CA_DB_NAME, CA_DB_USER,
 * CA_DB_PASSWORD, CA_ADMIN_EMAIL, CA_DISPLAY_NAME, and optional CA_THEME).
 */
if ($argc < 3) {
    fwrite(STDERR, "Usage: php patch_setup.php <setup.php-dist> <setup.php>\n");
    exit(1);
}

$src = file_get_contents($argv[1]);
if ($src === false) {
    fwrite(STDERR, "Could not read {$argv[1]}\n");
    exit(1);
}

$envMap = [
    "__CA_DB_HOST__"          => "getenv('CA_DB_HOST') ?: 'mariadb'",
    "__CA_DB_PORT__"          => "getenv('CA_DB_PORT') ?: '3306'",
    "__CA_DB_USER__"          => "getenv('CA_DB_USER') ?: 'ca_user'",
    "__CA_DB_PASSWORD__"      => "getenv('CA_DB_PASSWORD') ?: ''",
    "__CA_DB_DATABASE__"      => "getenv('CA_DB_NAME') ?: 'collectiveaccess'",
    "__CA_APP_DISPLAY_NAME__" => "getenv('CA_DISPLAY_NAME') ?: 'MARLA Catalog'",
    "__CA_ADMIN_EMAIL__"      => "getenv('CA_ADMIN_EMAIL') ?: 'marlalab@iu.edu'",
];

foreach ($envMap as $const => $expr) {
    $pattern = "/define\\(\\s*[\"']" . preg_quote($const, '/') . "[\"']\\s*,\\s*[^)]+\\);/";
    $src = preg_replace($pattern, "define(\"{$const}\", {$expr});", $src, 1);
}

// For Pawtucket2: select theme from CA_THEME env var (defaults to 'marla')
$src = preg_replace(
    '/\\$_CA_THEMES_BY_DEVICE\\s*=\\s*\\[[^\\]]+\\];/s',
    "\$_CA_THEMES_BY_DEVICE = [\n\t'_default_' => getenv('CA_THEME') ?: 'marla'\n];",
    $src,
    1
);

if (file_put_contents($argv[2], $src) === false) {
    fwrite(STDERR, "Could not write {$argv[2]}\n");
    exit(1);
}
echo "Generated env-driven {$argv[2]}\n";
