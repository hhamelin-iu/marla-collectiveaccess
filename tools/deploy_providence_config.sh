#!/usr/bin/env bash
# Deploys MARLA Providence (staff CMS) configuration overrides to marla-ca-web.
# Container config lives in the image's writable layer, so rerun this after the
# container is recreated.
set -e

DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PATCH_DIR="$DIR/providence_patch"
CONF_LOCAL=/var/www/html/app/conf/local

echo "=== Deploying Providence config overrides ==="

# 1. Accession numbering (YEAR.LOT.ITEM)
podman cp "$PATCH_DIR/multipart_id_numbering.conf" marla-ca-web:$CONF_LOCAL/multipart_id_numbering.conf

# 2. Local app.conf (component types, unique accession numbers) & media_display.conf (MARLA Gallery image viewer)
podman cp "$PATCH_DIR/app.conf" marla-ca-web:$CONF_LOCAL/app.conf
podman cp "$PATCH_DIR/media_display.conf" marla-ca-web:$CONF_LOCAL/media_display.conf
SHARED_VIEWER_DIR="$(cd "$DIR/.." && pwd)/shared/media_viewer"
podman cp "$SHARED_VIEWER_DIR/MarlaGallery.php" marla-ca-web:/var/www/html/app/lib/Media/MediaViewers/MarlaGallery.php
podman cp "$SHARED_VIEWER_DIR/MarlaGalleryView.php" marla-ca-web:/var/www/html/themes/default/views/mediaViewers/MarlaGallery.php
podman exec marla-ca-web chown www-data:www-data /var/www/html/app/lib/Media/MediaViewers/MarlaGallery.php /var/www/html/themes/default/views/mediaViewers/MarlaGallery.php

# 2b. Global Providence UI theme (local.css + MARLA header emblem + favicons) & widgets
PROVIDENCE_DIR="$(cd "$DIR/.." && pwd)/providence"
PROVIDENCE_THEME_DIR="$PROVIDENCE_DIR/themes/default"
podman cp "$PROVIDENCE_THEME_DIR/css/local.css" marla-ca-web:/var/www/html/themes/default/css/local.css
podman cp "$PROVIDENCE_THEME_DIR/graphics/logos/marla_emblem.png" marla-ca-web:/var/www/html/themes/default/graphics/logos/marla_emblem.png
podman cp "$PROVIDENCE_THEME_DIR/graphics/favicons" marla-ca-web:/var/www/html/themes/default/graphics/
for fav in favicon.ico favicon-16x16.png favicon-32x32.png apple-touch-icon.png; do
    podman cp "$PROVIDENCE_THEME_DIR/graphics/favicons/$fav" "marla-ca-web:/var/www/html/$fav"
done
podman cp "$PROVIDENCE_DIR/app/widgets/recentlyCreated/recentlyCreatedWidget.php" marla-ca-web:/var/www/html/app/widgets/recentlyCreated/recentlyCreatedWidget.php
podman exec marla-ca-web chown -R www-data:www-data /var/www/html/themes/default/css/local.css /var/www/html/themes/default/graphics/logos/marla_emblem.png /var/www/html/themes/default/graphics/favicons /var/www/html/app/widgets/recentlyCreated/recentlyCreatedWidget.php /var/www/html/favicon.ico /var/www/html/favicon-16x16.png /var/www/html/favicon-32x32.png /var/www/html/apple-touch-icon.png

# 3. Run idempotent bootstrapper (statuses, entity types, roles, editor UIs)
podman exec marla-ca-web mkdir -p /tmp/marla-tools
for f in bootstrap_marla.php add_review_status.php simplify_entity_types.php simplify_roles.php setup_marla_editor_uis.php; do
    podman cp "$DIR/$f" "marla-ca-web:/tmp/marla-tools/$f"
done
podman exec -u www-data marla-ca-web php /tmp/marla-tools/bootstrap_marla.php --apply | grep -E "ERROR|successfully|Bootstrapping|Added|updated|created|Stage" || true
podman exec marla-ca-web rm -rf /tmp/marla-tools

# 4. MARLA Intake plugin (New > MARLA Intake) and the API keys it needs. The keys
# come from the gitignored enrichment_config.json and are written outside the web root.
podman exec marla-ca-web rm -rf /var/www/html/app/plugins/marlaIntake
podman cp "$DIR/providence_plugin/marlaIntake" marla-ca-web:/var/www/html/app/plugins/marlaIntake
if [ -f "$DIR/enrichment_config.json" ]; then
python3 -c '
import json, sys
c = json.load(open(sys.argv[1]))
print(json.dumps({k: c.get(k, "") for k in ("twitch_client_id", "twitch_client_secret", "steamgriddb_api_key")}))
' "$DIR/enrichment_config.json" | podman exec -i marla-ca-web sh -c 'umask 077; cat > /var/www/marla_secrets.json; chown www-data:www-data /var/www/marla_secrets.json'
fi
podman exec marla-ca-web chown -R www-data:www-data /var/www/html/app/plugins/marlaIntake

# 5. Clear caches
podman exec marla-ca-web bash -c '
chown -R www-data:www-data /var/www/html/app/conf/local
rm -rf /var/www/html/app/tmp/collectiveaccessCache/*
'

echo "=== Providence deployment complete ==="
