# Shared by tools/deploy_*.sh. Source it; do not run it.
#
# The MARLA containers bind-mount the theme, plugins and config from a checkout of
# this repo (compose.yaml), so edits are live as soon as they are saved. Deploying
# therefore never copies files INTO a mounted path: it checks the mounts and clears
# caches. Copying onto a mount writes into the repo itself (or fails on :ro mounts).

# check_mounts CONTAINER ROOT [--restart]
#   Fails unless CONTAINER mounts files from ROOT (catches "edited the worktree,
#   deployed to the container that mounts the other checkout").
#   Single-file mounts pin the file's inode: an editor or `sed -i` that saves by
#   rename leaves the container reading the old copy. Those are reported as stale;
#   with --restart the container is restarted so it picks the new files up.
check_mounts() {
	local c="$1" root="$2" restart="${3:-}" mine=0 stale=()
	podman container exists "$c" || { echo "ERROR: no container named $c" >&2; return 1; }
	while read -r src dst; do
		[ -n "$src" ] || continue
		case "$src" in "$root"/*) mine=1 ;; *) continue ;; esac
		[ -f "$src" ] || continue
		local host_sum ctr_sum
		host_sum=$(sha256sum "$src" | cut -d' ' -f1)
		ctr_sum=$(podman exec "$c" sha256sum "$dst" | cut -d' ' -f1)
		[ "$host_sum" = "$ctr_sum" ] || stale+=("$dst")
	done < <(podman inspect "$c" --format '{{range .Mounts}}{{.Source}} {{.Destination}}{{"\n"}}{{end}}')

	if [ "$mine" -eq 0 ]; then
		echo "ERROR: $c does not mount files from $root." >&2
		echo "       It serves a different checkout; deploy from that one." >&2
		return 1
	fi
	if [ "${#stale[@]}" -gt 0 ]; then
		echo "Stale single-file mounts in $c:" >&2; printf '  %s\n' "${stale[@]}" >&2
		if [ "$restart" = "--restart" ]; then
			echo "Restarting $c so it sees the current files..."
			podman restart "$c" >/dev/null
		else
			echo "Rerun with --restart (brief outage for $c) to pick them up." >&2
			return 1
		fi
	fi
}

# clear_cache CONTAINER
clear_cache() {
	podman exec "$1" sh -c 'rm -rf /var/www/html/app/tmp/collectiveaccessCache/* && chown -R www-data:www-data /var/www/html/app/tmp'
}
