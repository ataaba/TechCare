#!/bin/sh
# Sauvegarde chiffrée de la base. Variables : PG*, BACKUP_PASSPHRASE, BACKUP_REMOTE, BACKUP_KEEP_DAYS.
set -eu
: "${BACKUP_PASSPHRASE:?phrase de chiffrement manquante}"
: "${BACKUP_REMOTE:?destination manquante}"
name="techcare-$(date -u +%Y%m%dT%H%M%SZ).dump.enc"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
# Deux étapes : un échec de pg_dump ne doit pas produire une archive tronquée.
pg_dump --format=custom --file="$tmp/base.dump"
openssl enc -aes-256-cbc -pbkdf2 -iter 200000 -salt -pass env:BACKUP_PASSPHRASE -in "$tmp/base.dump" -out "$tmp/$name"
rclone copy "$tmp/$name" "$BACKUP_REMOTE"
# La purge ne passe qu'après une sauvegarde réussie.
rclone delete --min-age "${BACKUP_KEEP_DAYS:-30}d" --include 'techcare-*.dump.enc' "$BACKUP_REMOTE"
echo "Sauvegarde envoyée : $name"
