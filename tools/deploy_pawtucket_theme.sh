#!/bin/bash
# Deploy MARLA Pawtucket child theme (pawtucket/themes/marla) + plugin (marlaTheme)
# Works both when bind-mounted via compose.yaml and against legacy non-mounted containers.
set -e

DIR="$(cd "$(dirname "$0")" && pwd)"
ROOT="$(cd "$DIR/.." && pwd)"
PAW_DIR="$ROOT/pawtucket"

echo "Deploying MARLA child theme, plugin, and config to marla-ca-pawtucket..."

# Seed fallback conf and font assets from themes/default so Configuration::load() and AssetLoadManager resolve them in themes/marla
podman exec marla-ca-pawtucket sh -c '
  mkdir -p /var/www/html/themes/marla/conf /var/www/html/themes/marla/assets/pawtucket/css
  cp -rn /var/www/html/themes/default/conf/* /var/www/html/themes/marla/conf/ 2>/dev/null || true
  cp -rn /var/www/html/themes/default/assets/pawtucket/css/fonts.css /var/www/html/themes/marla/assets/pawtucket/css/ 2>/dev/null || true
  cp -rn /var/www/html/themes/default/assets/pawtucket/css/theme.css /var/www/html/themes/marla/assets/pawtucket/css/ 2>/dev/null || true
  cp -rn /var/www/html/themes/default/assets/pawtucket/fonts /var/www/html/themes/marla/assets/pawtucket/ 2>/dev/null || true
'
podman cp "$PAW_DIR/themes/marla" marla-ca-pawtucket:/var/www/html/themes/
podman cp "$PAW_DIR/plugins/marlaTheme" marla-ca-pawtucket:/var/www/html/app/plugins/
podman cp "$PAW_DIR/conf/local/app.conf" marla-ca-pawtucket:/var/www/html/app/conf/local/app.conf
podman cp "$PAW_DIR/conf/local/headers.conf" marla-ca-pawtucket:/var/www/html/app/conf/local/headers.conf
podman exec marla-ca-pawtucket mkdir -p /var/www/html/themes/marla/views/mediaViewers
podman cp "$ROOT/shared/media_viewer/MarlaGallery.php" marla-ca-pawtucket:/var/www/html/app/lib/Media/MediaViewers/MarlaGallery.php
podman cp "$ROOT/shared/media_viewer/MarlaGalleryView.php" marla-ca-pawtucket:/var/www/html/themes/marla/views/mediaViewers/MarlaGallery.php
podman exec marla-ca-pawtucket chown -R www-data:www-data /var/www/html/themes/marla /var/www/html/app/plugins/marlaTheme /var/www/html/app/conf/local/app.conf /var/www/html/app/conf/local/headers.conf /var/www/html/app/lib/Media/MediaViewers/MarlaGallery.php

# Ensure active theme in setup.php selects 'marla' and remove any legacy injected MARLA helpers from core themeHelpers.php
podman exec -i marla-ca-pawtucket php <<'EOF'
<?php
$setup = "/var/www/html/setup.php";
$c = file_get_contents($setup);
$new = preg_replace(
    '/\$_CA_THEMES_BY_DEVICE\s*=\s*\[[^\]]+\];/s',
    "\$_CA_THEMES_BY_DEVICE = [\n\t'_default_' => getenv('CA_THEME') ?: 'marla'\n];",
    $c,
    1
);
if ($new && $new !== $c) {
    file_put_contents($setup, $new);
    echo "Updated setup.php default theme to marla\n";
}

$th = "/var/www/html/app/helpers/themeHelpers.php";
$tc = file_get_contents($th);
if (strpos($tc, "function marlaGetPlatformList") !== false) {
    $cleaned = preg_replace('/\R*#\s*-+\R+\/\*\*\R+\s*\*\s*Parse platform string.*$/s', "\n", $tc, 1);
    if ($cleaned && $cleaned !== $tc && strpos($cleaned, "function marlaGetPlatformList") === false) {
        file_put_contents($th, $cleaned);
        echo "Removed legacy injected MARLA helpers from app/helpers/themeHelpers.php\n";
    }
}
EOF

# Bump CSS cache-busting asset suffix and clear runtime caches
STAMP=$(date +%Y%m%d%H%M)
podman exec marla-ca-pawtucket sed -i "s/^asset_suffix.*/asset_suffix = $STAMP/" /var/www/html/themes/marla/conf/assets.conf
podman exec marla-ca-pawtucket rm -rf /var/www/html/app/tmp/*
podman exec marla-ca-pawtucket rm -rf /tmp/caCache* /tmp/*Cache* 2>/dev/null || true

echo "Deployment complete (asset_suffix=$STAMP)."
