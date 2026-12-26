#!/bin/sh
set -e
# La configuration est figée au démarrage, avec les variables du déploiement.
php artisan config:cache
php artisan route:cache
php artisan view:cache
exec "$@"
