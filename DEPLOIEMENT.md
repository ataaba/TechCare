# Déployer ATAABA TechCare sur Dokploy

## Avant de commencer
- Un serveur avec au moins 4 Go de mémoire (l'antivirus en prend environ 2).
- Un nom de domaine, un compte d'envoi d'e-mails (SMTP).
- Deux espaces R2 : un pour les photos et vidéos, un autre pour les sauvegardes, avec des clés différentes.

## Mise en route
1. Dans Dokploy, créer une application « Docker Compose » sur le dépôt, fichier `compose.production.yaml`.
2. Renseigner les variables ci-dessous.
3. Attacher le domaine au service `web`, port `8080`, avec HTTPS.
4. Déployer. La base est créée et migrée automatiquement.
5. Dans le terminal du service `web` :
   - `php artisan techcare:create-super-admin "Nom" adresse@exemple.sn`
   - `php artisan techcare:create-tenant "ATAABA" ataaba --admin-name="Nom" --admin-email=admin@exemple.sn` pour créer l’entreprise ATAABA.

## Variables

| Variable | Contenu |
|---|---|
| `APP_KEY` | `base64:` suivi du résultat de `openssl rand -base64 32`. Ne jamais la changer ensuite. |
| `APP_URL` | `https://votre-domaine` |
| `DB_OWNER_PASSWORD`, `DB_APP_PASSWORD` | Deux mots de passe longs et différents |
| `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` | Compte SMTP |
| `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_BUCKET`, `AWS_ENDPOINT` | Espace R2 des médias |
| `BACKUP_PASSPHRASE` | Phrase de chiffrement. **La garder aussi hors du serveur** : sans elle, les sauvegardes sont illisibles. |
| `BACKUP_BUCKET`, `BACKUP_ACCESS_KEY_ID`, `BACKUP_SECRET_ACCESS_KEY`, `BACKUP_ENDPOINT` | Espace R2 des sauvegardes |
| `SIGNUP_ENABLED` | `false` tant que les offres ne sont pas commercialisées |
| `DEXPAY_PUBLIC_KEY`, `DEXPAY_SECRET_KEY` | Clés réelles de l’application DexPay dédiée. Vides : les abonnements se règlent à la main. |

Sur R2, la règle CORS de l'espace des médias doit autoriser `PUT` depuis `APP_URL`.

## Sauvegardes
Le service `backup` envoie chaque jour une copie chiffrée de la base et garde 30 jours. Ses journaux indiquent « Sauvegarde envoyée » ou « ÉCHEC » : à vérifier après le premier déploiement, puis régulièrement.
Les photos et vidéos ne sont pas dans cette copie : elles restent sur R2.

## Restaurer (à essayer une fois par trimestre)
Dans le terminal du service `backup` :

```sh
restore.sh                     # liste les sauvegardes
createdb essai                 # toujours dans une base vide
restore.sh techcare-AAAAMMJJTHHMMSSZ.dump.enc essai
```

Contrôler la base `essai`, puis la supprimer avec `dropdb essai`. En cas de sinistre : déployer sur un serveur neuf, arrêter `web`, `worker` et `scheduler`, vider la base `techcare` (`dropdb techcare && createdb techcare`), restaurer dedans, redéployer.
