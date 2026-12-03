#!/usr/bin/env bash
# Copy docker/marla-performance.conf into running containers and reload Apache gracefully
# (no restart, no dropped requests). The Dockerfiles install the same file at build time.
#   bash tools/apply_apache_conf.sh [container ...]   (default: the four MARLA web containers)
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
CONTAINERS=("$@")
[ ${#CONTAINERS[@]} -gt 0 ] || CONTAINERS=(marla-ca-web marla-ca-pawtucket marla-ca-web-staging marla-ca-pawtucket-staging)
for c in "${CONTAINERS[@]}"; do
	podman container exists "$c" || { echo "skip $c (not running)"; continue; }
	podman cp "$ROOT/docker/marla-performance.conf" "$c:/etc/apache2/conf-available/marla-performance.conf"
	podman exec "$c" a2enconf -q marla-performance
	podman exec "$c" apache2ctl -t
	podman exec "$c" apache2ctl graceful
	echo "$c: marla-performance.conf applied"
done
