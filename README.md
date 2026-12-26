# ATAABA TechCare

Spécifications : [backend.md](backend.md) et [frontend.md](frontend.md).

## Prérequis

PHP 8.4 (`pdo_pgsql`, `intl`, `gd`, `zip`, `exif`), Composer, Node 22, Docker.

Sur ce poste, PHP 8.4 est dans `C:\php84`. Dans Git Bash : `export PATH="/c/php84:$PATH"`.
Dans PowerShell : `$env:Path = "C:\php84;$env:Path"`.

## Installer

```bash
docker compose up -d --wait postgres redis mailpit
composer setup
php artisan db:seed --database=pgsql_owner   # données de démonstration
php artisan db:seed --class=TestCompanySeeder --database=pgsql_owner   # entreprise d'essai (/teranga), mot de passe provisoire Bienvenue2026!
```

## Lancer

```bash
composer dev
```

Comptes de démonstration (mot de passe `password`) : `admin@`, `operations@`, `assistante@`,
`technicien@`, `caisse@example.com`. L'administrateur doit activer la double authentification.

Les e-mails (dont les invitations) s'affichent dans Mailpit : http://localhost:8025.

## État actuel

Le backend du lot 1 est en place, sans les écrans React : ouvrir une page métier dans le navigateur
donne une erreur « Unable to locate file in Vite manifest » tant que la page n'existe pas.
Les tests vérifient les routes et les données renvoyées.

Antivirus : `docker compose up -d clamav` (premier démarrage long), ou `ANTIVIRUS=none` en local.

## Commandes utiles

```bash
php artisan migrate --database=pgsql_owner   # les migrations utilisent le propriétaire
php artisan techcare:create-tenant "Nom" slug
composer test                                # style, analyse statique, tests
```

Toute table métier doit porter `tenant_id`, utiliser `BelongsToTenant` et activer
`RowLevelSecurity::enable()` dans sa migration.
