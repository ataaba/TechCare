#!/bin/sh
# Une sauvegarde par jour (perte maximale admise : 24 h). Un échec réessaie une heure plus tard.
while true; do
    if backup.sh; then sleep 86400; else echo "ÉCHEC de la sauvegarde" >&2; sleep 3600; fi
done
