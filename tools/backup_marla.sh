#!/usr/bin/env bash
# MARLA nightly backup: MariaDB dump + media volume, with retention and verification.
#
#   bash tools/backup_marla.sh                  # nightly run (dump, media sync, prune)
#   bash tools/backup_marla.sh --verify-restore # also restore the dump into a throwaway
#                                               # MariaDB container and compare row counts
#
# BACKUP_ROOT should be on a different physical disk (or a mounted IU share) than
# collectiveaccess/volumes. Retention: 7 daily, 4 weekly (Sunday), 6 monthly (1st).
set -euo pipefail

DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
CA_ROOT="$(dirname "$DIR")"
BACKUP_ROOT="${BACKUP_ROOT:-$HOME/marla-backups}"
DB_CONTAINER="${DB_CONTAINER:-marla-ca-db}"
DB_USER="${DB_USER:-ca_user}"
if [ -f "$CA_ROOT/.env" ]; then set -a; . "$CA_ROOT/.env"; set +a; fi
DB_PASS="${DB_PASS:-${CA_DB_PASSWORD:?CA_DB_PASSWORD is not set: copy .env.example to .env}}"
DB_NAME="${DB_NAME:-collectiveaccess}"
KEEP_DAILY=7 KEEP_WEEKLY=4 KEEP_MONTHLY=6

STAMP="$(date +%Y%m%d-%H%M)"
mkdir -p "$BACKUP_ROOT"/{daily,weekly,monthly,media}
DUMP="$BACKUP_ROOT/daily/collectiveaccess-$STAMP.sql.gz"

log() { echo "[$(date '+%F %T')] $*"; }

# 1. Database dump (consistent snapshot, no table locks)
log "Dumping $DB_NAME"
podman exec "$DB_CONTAINER" sh -c "mariadb-dump -u '$DB_USER' -p'$DB_PASS' --single-transaction --routines --triggers '$DB_NAME'" | gzip > "$DUMP.part"
mv "$DUMP.part" "$DUMP"

# 2. Verify the dump is complete
gzip -t "$DUMP"
zcat "$DUMP" | tail -1 | grep -q "Dump completed" || { log "ERROR: dump incomplete: $DUMP"; exit 1; }
log "Dump OK: $DUMP ($(du -h "$DUMP" | cut -f1))"

# 3. Promote to weekly / monthly
if [ "$(date +%u)" = 7 ]; then cp "$DUMP" "$BACKUP_ROOT/weekly/"; fi
if [ "$(date +%d)" = 01 ]; then cp "$DUMP" "$BACKUP_ROOT/monthly/"; fi

# 4. Media: incremental mirror (originals are irreplaceable scans)
log "Syncing media"
rsync -a --delete-after "$CA_ROOT/volumes/media/" "$BACKUP_ROOT/media/"

# 5. Retention
prune() { find "$1" -maxdepth 1 -name '*.sql.gz' -printf '%T@ %p\n' | sort -rn | tail -n +"$(( $2 + 1 ))" | cut -d' ' -f2- | xargs -r rm -f; }
prune "$BACKUP_ROOT/daily" $KEEP_DAILY
prune "$BACKUP_ROOT/weekly" $KEEP_WEEKLY
prune "$BACKUP_ROOT/monthly" $KEEP_MONTHLY

# 6. Optional restore test
if [ "${1:-}" = "--verify-restore" ]; then
	log "Restore test into throwaway container"
	TEST=marla-restore-test
	podman rm -f "$TEST" >/dev/null 2>&1 || true
	podman run -d --name "$TEST" -e MARIADB_ROOT_PASSWORD=restoretest -e MARIADB_DATABASE=restore docker.io/library/mariadb:10.11 >/dev/null
	trap 'podman rm -f "$TEST" >/dev/null 2>&1 || true' EXIT
	for i in $(seq 1 30); do podman exec "$TEST" mariadb -uroot -prestoretest -e "SELECT 1" >/dev/null 2>&1 && break; sleep 2; done
	zcat "$DUMP" | podman exec -i "$TEST" mariadb -uroot -prestoretest restore
	for t in ca_objects ca_occurrences ca_attributes ca_object_representations; do
		live=$(podman exec "$DB_CONTAINER" mariadb -N -u "$DB_USER" -p"$DB_PASS" "$DB_NAME" -e "SELECT count(*) FROM $t")
		rest=$(podman exec "$TEST" mariadb -N -uroot -prestoretest restore -e "SELECT count(*) FROM $t")
		[ "$live" = "$rest" ] && log "  $t: $rest rows OK" || { log "  ERROR $t: live $live vs restored $rest"; exit 1; }
	done
	log "Restore test passed"
fi

log "Backup complete"
