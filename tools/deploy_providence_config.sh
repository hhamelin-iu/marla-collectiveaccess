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

# 2. Local app.conf (component types, unique accession numbers)
podman cp "$PATCH_DIR/app.conf" marla-ca-web:$CONF_LOCAL/app.conf

# 3. Editor screens (Quick Intake tab)
podman cp "$DIR/setup_marla_editor_uis.php" marla-ca-web:/tmp/setup_marla_editor_uis.php
podman exec -u www-data marla-ca-web php /tmp/setup_marla_editor_uis.php | grep -E "ERROR|successfully"

# 4. Clear caches
podman exec marla-ca-web bash -c '
chown -R www-data:www-data /var/www/html/app/conf/local
rm -rf /var/www/html/app/tmp/collectiveaccessCache/*
'

echo "=== Providence deployment complete ==="
