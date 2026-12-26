#!/bin/sh
# Restaure une sauvegarde dans une base VIDE. Usage : restore.sh <nom-du-fichier> <base-cible>
set -eu
[ $# -eq 2 ] || { echo "Usage : restore.sh <fichier> <base>"; rclone lsf "$BACKUP_REMOTE"; exit 1; }
: "${BACKUP_PASSPHRASE:?phrase de chiffrement manquante}"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
rclone copy "$BACKUP_REMOTE/$1" "$tmp"
openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -pass env:BACKUP_PASSPHRASE -in "$tmp/$1" -out "$tmp/base.dump"
# Pas de --clean : la restauration échoue sur une base déjà remplie au lieu de l'écraser.
pg_restore --exit-on-error --single-transaction --dbname="$2" "$tmp/base.dump"
echo "Base restaurée dans $2"
