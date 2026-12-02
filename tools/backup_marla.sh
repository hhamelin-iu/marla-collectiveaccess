#!/usr/bin/env bash
# MARLA nightly backup: MariaDB dump + media volume, with retention and verification.
# Works with Podman or Docker. Run by the systemd user timers in tools/systemd/.
#
# Dumps contain donor contact details: everything is written owner-only (umask 077).
# On failure the script exits non-zero (systemd marks the unit failed: check with
# `systemctl --user --failed`) and writes FAILED to $BACKUP_ROOT/LAST_RUN.
#
#   bash tools/backup_marla.sh                  # nightly run (dump, media sync, prune)
#   bash tools/backup_marla.sh --verify-restore # also restore the dump into a throwaway
#                                               # MariaDB container and compare row counts
#
# Optional per-host overrides can be placed in ~/.config/marla-backup.env:
#   BACKUP_ROOT=/mnt/second-disk/marla-backups   # ideally not the disk the catalog is on
#   CONTAINER_ENGINE=docker   # or podman (auto-detected if unset)
#   DB_CONTAINER=marla-ca-db
#   MARIADB_IMAGE=docker.io/library/mariadb:10.11
#
# Retention: 7 daily, 4 weekly (Sunday), 6 monthly (1st).
set -euo pipefail
umask 077

DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
CA_ROOT="$(dirname "$DIR")"

if [ -f "$HOME/.config/marla-backup.env" ]; then
	set -a
	# shellcheck disable=SC1091
	. "$HOME/.config/marla-backup.env"
	set +a
fi
if [ -f "$CA_ROOT/.env" ]; then
	set -a
	# shellcheck disable=SC1091
	. "$CA_ROOT/.env"
	set +a
fi

BACKUP_ROOT="${BACKUP_ROOT:-$HOME/marla-backups}"
DB_CONTAINER="${DB_CONTAINER:-marla-ca-db}"
DB_USER="${DB_USER:-ca_user}"
DB_PASS="${DB_PASS:-${CA_DB_PASSWORD:?CA_DB_PASSWORD is not set: copy .env.example to .env}}"
DB_NAME="${DB_NAME:-collectiveaccess}"
MARIADB_IMAGE="${MARIADB_IMAGE:-docker.io/library/mariadb:10.11}"
KEEP_DAILY="${KEEP_DAILY:-7}"
KEEP_WEEKLY="${KEEP_WEEKLY:-4}"
KEEP_MONTHLY="${KEEP_MONTHLY:-6}"

# Auto-detect container engine (supports both Podman on workstation and Docker/Podman on Raspberry Pi)
if [ -z "${CONTAINER_ENGINE:-}" ]; then
	if command -v podman >/dev/null 2>&1 && podman ps --format '{{.Names}}' 2>/dev/null | grep -qx "$DB_CONTAINER"; then
		CONTAINER_ENGINE="podman"
	elif command -v docker >/dev/null 2>&1 && docker ps --format '{{.Names}}' 2>/dev/null | grep -qx "$DB_CONTAINER"; then
		CONTAINER_ENGINE="docker"
	elif command -v podman >/dev/null 2>&1; then
		CONTAINER_ENGINE="podman"
	elif command -v docker >/dev/null 2>&1; then
		CONTAINER_ENGINE="docker"
	else
		echo "ERROR: neither podman nor docker found in PATH" >&2
		exit 1
	fi
fi

STAMP="$(date +%Y%m%d-%H%M)"
mkdir -p "$BACKUP_ROOT"/{daily,weekly,monthly,media}
chmod 700 "$BACKUP_ROOT" "$BACKUP_ROOT"/{daily,weekly,monthly,media}
DUMP="$BACKUP_ROOT/daily/collectiveaccess-$STAMP.sql.gz"

log() { echo "[$(date '+%F %T')] $*"; }
fail() { rm -f "$DUMP.part"; echo "FAILED $(date '+%F %T') line $1" > "$BACKUP_ROOT/LAST_RUN"; log "ERROR: backup FAILED at line $1" >&2; }
trap 'fail $LINENO' ERR

# The password reaches mariadb through the environment, not the command line (ps).
export MYSQL_PWD="$DB_PASS"

# 1. Database dump (consistent snapshot, no table locks)
log "Dumping $DB_NAME via $CONTAINER_ENGINE ($DB_CONTAINER)"
"$CONTAINER_ENGINE" exec -e MYSQL_PWD "$DB_CONTAINER" mariadb-dump -u "$DB_USER" --single-transaction --triggers "$DB_NAME" | gzip > "$DUMP.part"
mv "$DUMP.part" "$DUMP"

# 2. Verify the dump is complete
gzip -t "$DUMP"
zcat "$DUMP" | tail -1 | grep -q "Dump completed" || { log "ERROR: dump incomplete: $DUMP"; fail $LINENO; exit 1; }
log "Dump OK: $DUMP ($(du -h "$DUMP" | cut -f1))"

# 3. Promote to weekly / monthly
if [ "$(date +%u)" = 7 ]; then cp "$DUMP" "$BACKUP_ROOT/weekly/"; fi
if [ "$(date +%d)" = 01 ]; then cp "$DUMP" "$BACKUP_ROOT/monthly/"; fi

# 4. Media: incremental mirror (originals are irreplaceable scans)
if [ -d "$CA_ROOT/volumes/media" ]; then
	# An empty or unmounted source would make --delete wipe the mirror: refuse instead.
	if [ -z "$(find "$CA_ROOT/volumes/media" -type f -print -quit)" ]; then
		log "ERROR: $CA_ROOT/volumes/media has no files; not mirroring over the backup"; fail $LINENO; exit 1
	fi
	log "Syncing media"
	rsync -a --chmod=Du=rwx,Dgo=,Fu=rw,Fgo= --delete-after "$CA_ROOT/volumes/media/" "$BACKUP_ROOT/media/"
else
	log "Skipping media sync ($CA_ROOT/volumes/media not present)"
fi

# 5. Retention
prune() { find "$1" -maxdepth 1 -name '*.sql.gz' -printf '%T@ %p\n' | sort -rn | tail -n +"$(( $2 + 1 ))" | cut -d' ' -f2- | xargs -r rm -f; }
prune "$BACKUP_ROOT/daily" "$KEEP_DAILY"
prune "$BACKUP_ROOT/weekly" "$KEEP_WEEKLY"
prune "$BACKUP_ROOT/monthly" "$KEEP_MONTHLY"

# 6. Optional restore test (throwaway MariaDB container, no published ports)
if [ "${1:-}" = "--verify-restore" ]; then
	log "Restore test into throwaway container ($MARIADB_IMAGE)"
	TEST=marla-restore-test
	"$CONTAINER_ENGINE" rm -f "$TEST" >/dev/null 2>&1 || true
	"$CONTAINER_ENGINE" run -d --name "$TEST" -e MARIADB_ROOT_PASSWORD=restoretest -e MARIADB_DATABASE=restore "$MARIADB_IMAGE" >/dev/null
	trap '"$CONTAINER_ENGINE" rm -f "$TEST" >/dev/null 2>&1 || true' EXIT
	for i in $(seq 1 30); do "$CONTAINER_ENGINE" exec "$TEST" mariadb -uroot -prestoretest -e "SELECT 1" >/dev/null 2>&1 && break; sleep 2; done
	zcat "$DUMP" | "$CONTAINER_ENGINE" exec -i "$TEST" mariadb -uroot -prestoretest restore
	for t in ca_objects ca_occurrences ca_attributes ca_object_representations; do
		live=$("$CONTAINER_ENGINE" exec -e MYSQL_PWD "$DB_CONTAINER" mariadb -N -u "$DB_USER" "$DB_NAME" -e "SELECT count(*) FROM $t")
		rest=$("$CONTAINER_ENGINE" exec "$TEST" mariadb -N -uroot -prestoretest restore -e "SELECT count(*) FROM $t")
		[ "$live" = "$rest" ] && log "  $t: $rest rows OK" || { log "  ERROR $t: live $live vs restored $rest"; fail $LINENO; exit 1; }
	done
	log "Restore test passed"
fi

echo "OK $(date '+%F %T') $DUMP" > "$BACKUP_ROOT/LAST_RUN"
log "Backup complete"
