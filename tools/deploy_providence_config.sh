#!/usr/bin/env bash
# Refresh the staff CMS (Providence) after a config, theme or plugin change.
#
# tools/providence_patch/*.conf, providence/themes/default/{css,graphics},
# the recentlyCreated widget, shared/media_viewer and the marlaIntake plugin are
# bind-mounted from this checkout (compose.yaml), so the files are already live.
# This script only does what a mount cannot:
#   1. checks the container serves this checkout (and restarts it on --restart if
#      a single-file mount went stale) and that setup.php reads its database
#      settings from the environment (older images had them baked in),
#   2. copies the favicons to the web root (not mounted),
#   3. writes the IGDB / SteamGridDB keys from the gitignored
#      tools/enrichment_config.json to /var/www/marla_secrets.json (outside the web root),
#   4. with --bootstrap, runs the idempotent bootstrap_marla.php --apply
#      (statuses, entity types, roles, editor screens; writes to the database),
#   5. clears caches.
#
#   bash tools/deploy_providence_config.sh [--restart] [--bootstrap]
#   PROVIDENCE_CONTAINER=marla-ca-web-staging bash tools/deploy_providence_config.sh
set -euo pipefail

DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT="$(cd "$DIR/.." && pwd)"
C="${PROVIDENCE_CONTAINER:-marla-ca-web}"
. "$DIR/lib/deploy_common.sh"

RESTART=""; BOOTSTRAP=0
for arg in "$@"; do
	case "$arg" in
		--restart) RESTART=--restart ;;
		--bootstrap) BOOTSTRAP=1 ;;
		*) echo "Unknown option: $arg" >&2; exit 2 ;;
	esac
done

check_mounts "$C" "$ROOT" "$RESTART"
ensure_env_setup "$C" "$ROOT"

# 2. Favicons at the web root
FAV="$ROOT/providence/themes/default/graphics/favicons"
for f in favicon.ico favicon-16x16.png favicon-32x32.png apple-touch-icon.png; do
	podman cp "$FAV/$f" "$C:/var/www/html/$f"
done
podman exec "$C" chown www-data:www-data /var/www/html/favicon.ico /var/www/html/favicon-16x16.png /var/www/html/favicon-32x32.png /var/www/html/apple-touch-icon.png

# 3. API keys for the intake plugin
if [ -f "$DIR/enrichment_config.json" ]; then
	python3 -c '
import json, sys
c = json.load(open(sys.argv[1]))
print(json.dumps({k: c.get(k, "") for k in ("twitch_client_id", "twitch_client_secret", "steamgriddb_api_key")}))
' "$DIR/enrichment_config.json" | podman exec -i "$C" sh -c 'umask 077; cat > /var/www/marla_secrets.json; chown www-data:www-data /var/www/marla_secrets.json'
else
	echo "NOTE: tools/enrichment_config.json not found; leaving /var/www/marla_secrets.json as it is."
fi

# 4. Database bootstrap (opt-in: it writes to the catalog database)
if [ "$BOOTSTRAP" -eq 1 ]; then
	TMP=/tmp/marla-tools
	podman exec "$C" mkdir -p "$TMP"
	for f in bootstrap_marla.php add_review_status.php simplify_entity_types.php simplify_roles.php setup_arcade_stations.php setup_marla_editor_uis.php; do
		podman cp "$DIR/$f" "$C:$TMP/$f"
	done
	podman exec -u www-data "$C" php "$TMP/bootstrap_marla.php" --apply
	podman exec "$C" rm -rf "$TMP"
fi

# 5. Caches
clear_cache "$C"
echo "Providence ($C) refreshed from $ROOT."
