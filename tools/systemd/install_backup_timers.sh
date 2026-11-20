#!/usr/bin/env bash
# Install and enable MARLA systemd user backup timers on any host (workstation or Raspberry Pi).
#
# Resolves this repo's absolute path automatically instead of hardcoding a home layout:
#   bash tools/systemd/install_backup_timers.sh
#
# Optional: create ~/.config/marla-backup.env before or after installing to override
# BACKUP_ROOT (e.g. an external USB drive or IU share on the Raspberry Pi), CONTAINER_ENGINE,
# or DB_CONTAINER.
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
CA_ROOT="$(cd "$SCRIPT_DIR/../.." && pwd)"
UNIT_DIR="${XDG_CONFIG_HOME:-$HOME/.config}/systemd/user"

mkdir -p "$UNIT_DIR"

for svc in marla-backup.service marla-backup-verify.service; do
	sed "s|@CA_ROOT@|$CA_ROOT|g" "$SCRIPT_DIR/$svc" > "$UNIT_DIR/$svc"
	echo "Installed $UNIT_DIR/$svc (CA_ROOT=$CA_ROOT)"
done

for tmr in marla-backup.timer marla-backup-verify.timer; do
	cp "$SCRIPT_DIR/$tmr" "$UNIT_DIR/$tmr"
	echo "Installed $UNIT_DIR/$tmr"
done

systemctl --user daemon-reload
systemctl --user enable --now marla-backup.timer marla-backup-verify.timer

echo ""
echo "Active MARLA timers:"
systemctl --user list-timers marla-backup.timer marla-backup-verify.timer --no-pager

if command -v loginctl >/dev/null 2>&1; then
	LINGER="$(loginctl show-user "$USER" -p Linger --value 2>/dev/null || echo no)"
	if [ "$LINGER" != "yes" ]; then
		echo ""
		echo "Note: linger is currently '$LINGER' for $USER."
		echo "For headless hosts (e.g. Raspberry Pi), run: loginctl enable-linger $USER"
	fi
fi
