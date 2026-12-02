#!/usr/bin/env bash
# Refresh the public catalog (Pawtucket) after a theme, plugin or config change.
#
# pawtucket/themes/marla, pawtucket/plugins/marlaTheme and pawtucket/conf/local/*
# are bind-mounted from this checkout (compose.yaml), so the files are already live.
# This checks the container really serves this checkout, makes sure setup.php
# reads its database settings from the environment, then clears caches.
#
#   bash tools/deploy_pawtucket_theme.sh [--restart]
#   PAWTUCKET_CONTAINER=marla-ca-pawtucket-staging bash tools/deploy_pawtucket_theme.sh
set -euo pipefail

DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT="$(cd "$DIR/.." && pwd)"
C="${PAWTUCKET_CONTAINER:-marla-ca-pawtucket}"
. "$DIR/lib/deploy_common.sh"

check_mounts "$C" "$ROOT" "${1:-}"
ensure_env_setup "$C" "$ROOT"

# setup.php in the image must pick the theme from CA_THEME (compose sets it to marla).
podman exec "$C" grep -q "getenv('CA_THEME')" /var/www/html/setup.php \
	|| echo "WARNING: $C setup.php does not read CA_THEME; the marla theme may not be active." >&2

clear_cache "$C"
echo "Pawtucket ($C) refreshed from $ROOT."
