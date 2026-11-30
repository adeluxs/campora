#!/usr/bin/env bash
# Proves the latest backup can actually be restored: decrypts it into a throwaway database, checks that core
# tables have rows and migrations are present, then drops it. Runs monthly from cron; run it by hand any time.
set -euo pipefail

ENV_FILE=${BACKUP_ENV:-/etc/campora/backup.env}
# shellcheck disable=SC1090
[ -f "$ENV_FILE" ] && . "$ENV_FILE"
: "${BACKUP_PASSPHRASE:?Set BACKUP_PASSPHRASE in $ENV_FILE}"
export BACKUP_PASSPHRASE
DEST=${BACKUP_DIR:-/var/backups/campora}
SCRATCH=${SCRATCH_DB:-campora_restore_test}

LATEST=$(ls -1t "$DEST"/db-*.dump.enc 2>/dev/null | head -1)
[ -n "$LATEST" ] || { echo "No backups found in $DEST"; exit 1; }

dropdb --if-exists "$SCRATCH"
createdb "$SCRATCH"
trap 'dropdb --if-exists "$SCRATCH"' EXIT

openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -pass env:BACKUP_PASSPHRASE -in "$LATEST" \
  | pg_restore --no-owner --dbname="$SCRATCH" --exit-on-error

q() { psql -tA -d "$SCRATCH" -c "$1"; }
MIGRATIONS=$(q "select count(*) from migrations")
USERS=$(q "select count(*) from users")
VIDEOS=$(q "select count(*) from videos")
UNIS=$(q "select count(*) from universities")
[ "$MIGRATIONS" -gt 0 ] && [ "$UNIS" -gt 0 ] || { echo "RESTORE CHECK FAILED: migrations=$MIGRATIONS universities=$UNIS"; exit 1; }

echo "$(date -u +%FT%TZ) restore ok from $(basename "$LATEST"): migrations=$MIGRATIONS users=$USERS videos=$VIDEOS universities=$UNIS"
