#!/usr/bin/env bash
set -e

DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PATCH_DIR="$DIR/theme_patch"

echo "=== Deploying Pawtucket Theme Updates ==="

# 1. Configs
podman cp "$PATCH_DIR/browse.conf" marla-ca-pawtucket:/var/www/html/themes/default/conf/browse.conf
podman cp "$PATCH_DIR/search.conf" marla-ca-pawtucket:/var/www/html/themes/default/conf/search.conf
podman cp "$PATCH_DIR/app.conf" marla-ca-pawtucket:/var/www/html/themes/default/conf/app.conf

# 2. Detail views
podman cp "$PATCH_DIR/ca_objects_default_html.php" marla-ca-pawtucket:/var/www/html/themes/default/views/Details/ca_objects_default_html.php
podman cp "$PATCH_DIR/ca_occurrences_default_html.php" marla-ca-pawtucket:/var/www/html/themes/default/views/Details/ca_occurrences_default_html.php

# 3. Front view
podman cp "$PATCH_DIR/front_page_html.php" marla-ca-pawtucket:/var/www/html/themes/default/views/Front/front_page_html.php

# 4. Browse views
podman cp "$PATCH_DIR/browse_results_images_html.php" marla-ca-pawtucket:/var/www/html/themes/default/views/Browse/browse_results_images_html.php
podman cp "$PATCH_DIR/browse_results_html.php" marla-ca-pawtucket:/var/www/html/themes/default/views/Browse/browse_results_html.php

# 5. Page format
podman cp "$PATCH_DIR/pageHeader.php" marla-ca-pawtucket:/var/www/html/themes/default/views/pageFormat/pageHeader.php
podman cp "$PATCH_DIR/pageFooter.php" marla-ca-pawtucket:/var/www/html/themes/default/views/pageFormat/pageFooter.php

# 6. Helpers & CSS
podman cp "$PATCH_DIR/themeHelpers.php" marla-ca-pawtucket:/var/www/html/app/helpers/themeHelpers.php
podman cp "$PATCH_DIR/main.css" marla-ca-pawtucket:/var/www/html/themes/default/assets/pawtucket/css/main.css

# 7. Update BrowseController.php to handle index action
podman exec marla-ca-pawtucket php -r '
$f = "/var/www/html/app/controllers/BrowseController.php";
$code = file_get_contents($f);
if (strpos($code, "function Index()") === false) {
    $target = "public function __call(\$ps_function, \$pa_args) {";
    $replacement = "public function Index() {
        \$va_browse_types = caGetBrowseTypes(array(\x27forMenuBar\x27 => true));
        \$vs_first_target = key(\$va_browse_types);
        if (!\$vs_first_target) { \$vs_first_target = \x27occurrences\x27; }
        \$this->response->setRedirect(caNavUrl(\$this->request, \x27\x27, \x27Browse\x27, \$vs_first_target));
        return;
    }\n\n    " . $target;
    $code = str_replace($target, $replacement, $code);
    file_put_contents($f, $code);
    echo "Added Index() method to BrowseController.php\n";
}
'

# 8. Bump the asset cache-busting suffix so browsers (and visitors' phones) fetch
#    the new CSS/JS instead of a cached copy.
SUFFIX="$(date +%Y%m%d%H%M)"
podman exec marla-ca-pawtucket sed -i "s/^asset_suffix = .*/asset_suffix = $SUFFIX/" /var/www/html/app/conf/assets.conf /var/www/html/themes/default/conf/assets.conf
echo "Asset suffix: $SUFFIX"

# 9. Clear cache & fix permissions in marla-ca-pawtucket
podman exec marla-ca-pawtucket bash -c '
rm -rf /var/www/html/app/tmp/collectiveaccessCache/*
chown -R www-data:www-data /var/www/html/app/tmp
chmod -R 777 /var/www/html/app/tmp
chown -R www-data:www-data /var/www/html/themes/default
'

# 10. Also clear cache in marla-ca-web
podman exec marla-ca-web bash -c '
rm -rf /var/www/html/app/tmp/collectiveaccessCache/*
chown -R www-data:www-data /var/www/html/app/tmp
chmod -R 777 /var/www/html/app/tmp
'

echo "=== Deployment Complete ==="
