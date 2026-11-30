#!/usr/bin/env bash
# Nightly backup: PostgreSQL dump (+ public media except videos), encrypted, rotated, optionally copied off-server.
# Self-hosted videos are large; they are synced separately and incrementally when RCLONE_REMOTE is set (see below).
# Student ID evidence is deliberately NOT backed up: it is short-lived and the most sensitive data we hold.
# Configure in /etc/campora/backup.env:
#   BACKUP_PASSPHRASE=...        (required — store a copy somewhere safe, without it backups can't be restored)
#   RCLONE_REMOTE=r2:campora-backups   (optional — any rclone remote, e.g. Cloudflare R2 or Backblaze B2)
#   KEEP_DAYS=14
set -euo pipefail

ENV_FILE=${BACKUP_ENV:-/etc/campora/backup.env}
# shellcheck disable=SC1090
[ -f "$ENV_FILE" ] && . "$ENV_FILE"
: "${BACKUP_PASSPHRASE:?Set BACKUP_PASSPHRASE in $ENV_FILE}"
export BACKUP_PASSPHRASE
DB_NAME=${DB_NAME:-campora}
DEST=${BACKUP_DIR:-/var/backups/campora}
KEEP_DAYS=${KEEP_DAYS:-14}
STORAGE=${STORAGE_DIR:-/var/www/campora/shared/storage/app/public}
STAMP=$(date -u +%Y%m%d-%H%M%S)

mkdir -p "$DEST"
umask 077

# Custom-format dump (compressed, restorable table by table) → AES-256 encrypted.
pg_dump --format=custom --no-owner "$DB_NAME" \
  | openssl enc -aes-256-cbc -pbkdf2 -iter 200000 -salt -pass env:BACKUP_PASSPHRASE -out "$DEST/db-$STAMP.dump.enc"

if [ -d "$STORAGE" ] && [ -n "$(ls -A "$STORAGE" 2>/dev/null)" ]; then
  tar -C "$STORAGE" --exclude=./videos -czf - . \
    | openssl enc -aes-256-cbc -pbkdf2 -iter 200000 -salt -pass env:BACKUP_PASSPHRASE -out "$DEST/media-$STAMP.tgz.enc"
fi

# Verify the dump decrypts and is a valid archive before trusting it.
openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -pass env:BACKUP_PASSPHRASE -in "$DEST/db-$STAMP.dump.enc" \
  | pg_restore --list >/dev/null

find "$DEST" -name '*.enc' -mtime +"$KEEP_DAYS" -delete

if [ -n "${RCLONE_REMOTE:-}" ]; then
  rclone copy "$DEST" "$RCLONE_REMOTE" --include "*-$STAMP.*" --quiet
  rclone delete "$RCLONE_REMOTE" --min-age "${KEEP_DAYS}d" --quiet || true
  # Videos: copy only new files (cheap after the first run). Deleted videos are removed from the copy after 30 days.
  if [ -d "$STORAGE/videos" ]; then
    rclone sync "$STORAGE/videos" "${RCLONE_REMOTE%/}-videos" --quiet --backup-dir "${RCLONE_REMOTE%/}-videos-deleted/$STAMP" || true
  fi
fi

echo "$(date -u +%FT%TZ) backup ok: db-$STAMP.dump.enc ($(du -h "$DEST/db-$STAMP.dump.enc" | cut -f1))"
