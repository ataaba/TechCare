# ATAABA TechCare — Backend

Référence : cahier des charges v1.0 du 16/12/2026. Compagnon : [frontend.md](frontend.md), qui suit les mêmes numéros de phase.

## 1. Décisions

| Sujet | Choix |
|---|---|
| Backend | Laravel 13 |
| Frontend | React et TypeScript via Inertia (un seul projet) |
| Base de données | PostgreSQL 18 |
| Files d'attente, cache, sessions | Redis |
| Fichiers | Cloudflare R2 (compatible S3), bucket privé |
| Hébergement | Dokploy (Docker), Cloudflare devant |
| Tests | PHPUnit (fourni par le starter kit) |

Écarts avec le cahier des charges, à faire valider :
- **E-mail client obligatoire** (le cahier le disait facultatif).
- **API REST** : l'interface passe par Inertia. Seules les routes de la section 11 sont exposées en API documentée.
- **Satisfaction** : version minimale dès le lot 1, car le tableau de bord P0 l'utilise.
- **Rendez-vous** : simple date sur le ticket au lot 1, calendrier au lot 2.

## 2. Environnement

- **PHP 8.4**, installé dans `C:\php84` à côté de XAMPP (Laravel 13 demande 8.3 au minimum). Voir le [README](README.md).
- Extensions : `pdo_pgsql`, `intl`, `gd`, `zip`, `redis`.
- Projet créé avec le starter kit React officiel (authentification, double facteur, Inertia, TypeScript, Tailwind, shadcn/ui).
- En local : PostgreSQL et Redis via Docker Compose ; ClamAV sera ajouté en phase 3.
- Trois environnements : local, recette, production.

### Paquets

| Besoin | Paquet |
|---|---|
| Rôles et permissions | `spatie/laravel-permission` (mode *teams*, l'équipe étant le tenant) |
| Journal d'audit | `spatie/laravel-activitylog` |
| PDF | `barryvdh/laravel-dompdf` |
| QR code | `endroid/qr-code` |
| Stockage S3 | `league/flysystem-aws-s3-v3` |
| Documentation API | `dedoc/scramble` |

## 3. Architecture

Monolithe modulaire : un dossier par domaine métier.

```
app/Domains/
  Tenancy/    Identity/   Customers/  Tickets/
  Diagnostics/ Quotes/    WorkOrders/ Billing/
  Notifications/ Reporting/ Media/
      Models/  Actions/  Policies/  Enums/  Events/  Http/
```

Règles :
- Les contrôleurs sont minces : valider (Form Request), autoriser (Policy), appeler une **Action**, répondre.
- Toute règle métier vit dans une Action (`AcceptQuote`, `TransitionTicket`…), écrite une fois et utilisée par le web et l'API.
- Toute Action qui écrit plusieurs lignes utilise une transaction.
- Les effets secondaires (e-mail, PDF, antivirus) partent en file d'attente **après** la validation de la transaction.

## 4. Multi-entreprises (SAA-01)

Une seule base ; chaque table métier porte `tenant_id`.

1. **Résolution** : le tenant vient de l'utilisateur connecté, jamais d'un champ envoyé par le navigateur. Les pages publiques utilisent le slug de l'URL : `/{tenant}/demande`.
2. **Portée globale** : un trait `BelongsToTenant` filtre les lectures et remplit `tenant_id` à la création. Sans tenant actif, la requête échoue.
3. **Base de données** : clés étrangères composites `(tenant_id, id)` pour interdire les liens entre entreprises.
4. **Row Level Security** : second filet. Le tenant est posé sur la connexion (`app.tenant_id`) à chaque requête et chaque tâche, puis retiré. L'application se connecte avec un rôle qui n'est ni propriétaire des tables ni superutilisateur ; les migrations utilisent un autre rôle.
5. **Partout ailleurs** : les tâches transportent `tenant_id` ; les clés de cache et les chemins de fichiers sont préfixés par tenant ; les exports et recherches sont filtrés.

Exception : la table `users` n'est pas sous Row Level Security, car la connexion cherche un compte avant de connaître l'entreprise. Les listes d'utilisateurs passent par `forCurrentTenant()` et `UserPolicy`.

Test obligatoire à chaque phase (REC-04) : avec deux tenants, tout accès croisé (URL, API, fichier, recherche, export) renvoie 404.

## 5. Rôles et droits (SAA-03)

| Rôle | Portée |
|---|---|
| `superadmin` | Plateforme : tenants et offres ; aucune donnée métier sans autorisation |
| `admin` | Toute l'entreprise |
| `operations` | Ses agences : affectations, validations |
| `assistante` | Ses agences : accueil, dossiers, rendez-vous |
| `technicien` | Uniquement les dossiers qui lui sont affectés |
| `caisse` | Encaissements |
| `commercial` | Prospects et contrats (lot 2) |
| Client | Ses propres dossiers, sans compte (section 9) |

| Action | admin | operations | assistante | technicien | caisse |
|---|:-:|:-:|:-:|:-:|:-:|
| Configurer, gérer les utilisateurs | ✓ | | | | |
| Créer un client ou un ticket | ✓ | ✓ | ✓ | | |
| Qualifier et affecter | ✓ | ✓ | | | |
| Saisir diagnostic et intervention | ✓ | ✓ | | ✓ | |
| Créer un devis | ✓ | ✓ | ✓ | | |
| Accorder une remise | ✓ | ✓ | | | |
| Contrôle qualité | ✓ | ✓ | | | |
| Gérer le stock (entrées, sorties, inventaires) | ✓ | ✓ | | | |
| Gérer les contrats (aussi le commercial) | ✓ | ✓ | | | |
| Émettre une facture | ✓ | | ✓ | | ✓ |
| Encaisser | ✓ | | | | ✓ |
| Rembourser, faire un avoir | ✓ | | | | |

Cette matrice est une proposition à confirmer avec le responsable des opérations.

- Permissions nommées `domaine.action` (`quotes.discount`, `payments.refund`).
- Une **Policy** par modèle vérifie dans l'ordre : même tenant, permission, agence, affectation.
- Le frontend reçoit les droits pour masquer les boutons ; le serveur revérifie toujours.

## 6. Données

Conventions : identifiants ULID ; dates en UTC, affichées en `Africa/Dakar` ; montants en **entiers XOF** (`bigint`), jamais de flottants ; suppression logique sauf pour les écritures financières, qui ne se suppriment pas.

| Domaine | Tables |
|---|---|
| Socle | `tenants`, `agencies`, `users`, `agency_user`, rôles et permissions, `settings`, `sequences`, `activity_log` |
| Catalogue | `service_categories`, `catalog_items` (service ou pièce, prix, taxe), `taxes` |
| Clients | `customers` (téléphone unique par tenant, e-mail obligatoire), `contacts`, `equipments` |
| Tickets | `tickets`, `ticket_status_events`, `assignments`, `media`, `receptions`, `custody_transfers` |
| Technique | `diagnostics`, `diagnostic_revisions`, `work_orders`, `checklist_items`, `time_entries`, `quality_checks` |
| Finances | `quotes`, `quote_versions`, `quote_lines`, `invoices`, `invoice_lines`, `credit_notes`, `payments`, `payment_allocations`, `cash_sessions` |
| Divers | `notifications_log`, `otp_codes`, `satisfaction_responses`, `idempotency_keys` |

**Numérotation** : table `sequences` (tenant, type, année, compteur) verrouillée avec `lockForUpdate`. Exemple : `TK-2027-00042`. Les factures n'ont aucun trou.

## 7. Cycle de vie d'un ticket (INT-02)

```
recue → qualifiee → affectee → diagnostic → devis_en_attente → devis_accepte
      → en_intervention → controle_qualite → prete → livree → cloturee
```

Branches : `attente_pieces`, `attente_client`, `devis_refuse`, `non_reparable`, `annulee`, `reouverte_garantie`.

| Règle | Détail |
|---|---|
| Point d'entrée unique | L'Action `TransitionTicket` et elle seule change le statut |
| Trace | Chaque transition enregistre auteur, date et motif ; le motif n'est jamais montré au client |
| Motif obligatoire | Annulation et réouverture |
| Intervention sans devis accepté | Interdite, sauf exception motivée par `admin` ou `operations` |
| Hausse après acceptation | Nouvelle version du devis (avenant) acceptée avant les travaux |
| Échec qualité | Retour à `en_intervention` |
| Accès concurrent | Version sur le ticket : une transition périmée est refusée |

## 8. Règles par domaine

**Demande (CLI-01, CLI-03).** Obligatoires : nom ou raison sociale, contact, téléphone, **e-mail**, catégorie, description. Adresse seulement pour site ou collecte. Consentement horodaté. Canal enregistré (`web`, `accueil`). L'assistante recherche d'abord par téléphone ; les doublons sont signalés, jamais fusionnés automatiquement.

**Réception (INT-03).** État, accessoires, numéro de série, défauts, photos, agent, signature du client. Bon de dépôt PDF avec QR code contenant seulement une URL opaque. Restitution contre signature.

**Diagnostic (INT-04).** Constats, tests, cause, pièces, main-d'œuvre, risques, délai, frais. Chaque modification crée une révision. Aucun mot de passe d'appareil dans les notes.

**Intervention (INT-05).** Ordre de travail, checklist par métier, temps passé, consommables, photos avant/après, rapport, signature de fin, contrôle qualité.

**Devis (FIN-01).** Une version envoyée est figée. Lignes, remise soumise à droit, taxe configurable, validité, conditions. Acceptation par lien sécurisé ou signature à l'accueil.

**Factures (FIN-02).** Une facture émise est immuable ; correction par avoir. Acompte, solde, reçu, PDF.

**Caisse (FIN-03, FIN-05).** Espèces, Wave, Orange Money, virement saisis à la main. Référence unique par mode. Clôture par agent avec écart justifié. Export CSV/XLSX protégé contre l'injection de formules.

**Notifications (NOT-01).** E-mail au lot 1 : accusé, devis, rendez-vous, statut, appareil prêt, reçu, rappel de solde, satisfaction. Modèles par tenant, journal d'envoi, 3 tentatives, aucune donnée sensible.

**Satisfaction.** Après clôture, lien à usage unique : note de 1 à 5 et commentaire.

**Indicateurs (KPI-01).** Demandes par canal et catégorie, backlog, interventions terminées, délai médian (hors annulés), conversion des devis, CA facturé, encaissé, impayés, satisfaction (hors sans réponse). Filtres : période, agence, technicien, service.

## 9. Accès client sans compte (CLI-04)

- Lien signé à durée limitée envoyé par e-mail.
- Sinon : référence et téléphone, puis code OTP par e-mail (6 chiffres, 10 minutes, 5 essais, stocké haché).
- Le client voit les statuts publics, devis, rendez-vous, factures et échanges ; jamais les notes internes.
- Les données client passent par des objets de présentation dédiés (liste blanche de champs).

## 10. Fichiers (CLI-02, SEC-02)

1. Limites configurables : 5 photos de 10 Mo, 2 vidéos de 50 Mo ; JPEG, PNG, WebP, MP4. Aucune pièce jointe obligatoire.
2. Envoi direct vers R2, en zone de **quarantaine**, par URL signée ; reprise en cas d'échec (multipart pour les vidéos).
3. Tâche : vérification du type réel, taille, antivirus ClamAV, suppression des métadonnées des photos.
4. Fichier sain déplacé en zone privée ; consultation par URL signée de quelques minutes, après Policy.

## 11. API (préfixe `/v1`)

| Route | Accès |
|---|---|
| `POST /public/{tenant}/requests` | Public, limité en débit, anti-spam |
| `GET /client/tickets/{id}` | Jeton client |
| `POST /tickets/{id}/assign` | Personnel |
| `POST /tickets/{id}/transition` | Personnel |
| `POST /quotes/{id}/accept` | Jeton client ou personnel |
| `POST /invoices` | Personnel |
| `POST /payments` | Personnel, clé d'idempotence |
| `POST /webhooks/payments` | Signature vérifiée (lot 2) |

Authentification du personnel par Sanctum. Validation, pagination, limites de débit, documentation OpenAPI.

**Réalisé** (le webhook de paiement viendra avec le lot 2) :
- Jeton du personnel : `POST /v1/auth/token` (e-mail, mot de passe, nom de l'appareil, code de double authentification si activée), valable 30 jours ; `DELETE /v1/auth/token`. Désactivation du compte ou changement de mot de passe : les jetons tombent.
- Jeton client, 2 heures, un seul dossier : rendu à la création de la demande, ou via `POST /v1/public/{tenant}/client/code` puis `.../client/token`.
- Ajouts au tableau : `GET /v1/tickets`, `GET /v1/tickets/{id}`, `POST /v1/quotes/{version}/refuse`. Pour un devis, l'identifiant est celui de la version lue.
- Documentation : `/docs/api` (en local seulement), générée depuis le code.

## 12. Sécurité et exploitation

- HTTPS, mots de passe Argon2id, double facteur obligatoire pour les administrateurs, sessions révocables, protection CSRF.
- Secrets dans les variables Dokploy, jamais dans le dépôt. `composer audit` et `npm audit` en CI.
- Journal d'audit en ajout seul : le rôle applicatif ne peut ni modifier ni supprimer.
- Loi sénégalaise n° 2008-12 : notice, accès et rectification, durée de conservation, anonymisation. Formalités CDP à confirmer par ATAABA ; l'hébergement de fichiers hors du Sénégal en fait partie.
- Cibles : disponibilité 99,5 %, p95 API < 800 ms avec 50 utilisateurs.
- Services Dokploy : `web`, `worker`, `scheduler`, `postgres`, `redis`, `clamav`. ClamAV demande à lui seul plusieurs Go de RAM : vérifier le serveur en phase 0.
- Sauvegarde quotidienne chiffrée vers R2, 30 jours, RPO 24 h, RTO 8 h, restauration testée chaque trimestre.

## 13. Roadmap

Une phase est terminée quand ses tests passent (dont le cloisonnement), qu'elle est déployée en recette et que ses écrans ont été essayés.

**État :** le backend des phases 1 à 9 est écrit et testé. Aucun écran métier n'existe encore : les routes renvoient les données Inertia que les pages React recevront.

### Lot 1 — MVP (P0)

**Phase 0 — Fondations**
- [x] PHP 8.4, projet Laravel, dépôt Git
- [x] Docker Compose local, CI (tests, analyse statique, style) — CI à vérifier au premier envoi sur GitHub
- [ ] Premier déploiement sur Dokploy et domaine Cloudflare

**Phase 1 — Authentification et entreprises**
- [x] Tenants, agences, utilisateurs, invitations
- [x] Trait `BelongsToTenant`, RLS, tests d'isolation
- [x] Rôles, permissions, policies, double facteur, audit
- [x] Sessions révocables, audit des connexions, consultation du journal, identifiants d'entreprise réservés

Hors phase 1 : console et compte superadministrateur (lot 3), accès support (lot 2), HTTPS (déploiement).

**Phase 2 — Paramétrage (SAA-02)**
- [x] Nom, logo (affiché sur les documents), coordonnées, fuseau, numérotation à préfixes distincts
- [x] Catégories, catalogue, tarifs, taxes, agences (au moins une active), gestion des utilisateurs
- [x] Modèles : conditions de devis, mentions de facture, de reçu et de bon de dépôt ; objet et introduction des e-mails (`{client}`, `{reference}`, `{entreprise}`)
- [x] Délais par priorité et frais de diagnostic par défaut appliqués
- [x] Émetteur figé sur chaque facture émise

Règles : chaque rubrique de `settings` envoyée remplace la sienne, les autres sont conservées ; un article, une taxe ou une catégorie inactifs ne sont plus proposables.

Limites : devise XOF uniquement ; horaires enregistrés mais pas encore pris en compte dans les délais (SLA, lot 2) ; durée de garantie enregistrée, utilisée au lot 2 ; import CSV des clients et articles disponible (modèle à télécharger, aperçu avant import, erreurs ligne par ligne).

**Phase 3 — Clients et demandes**
- [x] Fiches clients, contacts et équipements (un même numéro de série reste un seul appareil)
- [x] Formulaire public et accueil tablette (routes), notice de confidentialité modifiable
- [x] Envois simultanés sans doublon ni erreur
- [x] Médias : quarantaine, antivirus, métadonnées des photos retirées, reprise automatique après panne (`media:rescan`, toutes les 15 minutes)

Envoi direct avec reprise (morceaux de 5 Mo, adresses signées) actif dès que `MEDIA_DISK=s3` ; sinon envoi par le serveur. Les envois abandonnés sont supprimés après 24 h. Limites : métadonnées des vidéos conservées ; testé contre un serveur compatible S3 local, pas encore contre un compte R2 réel (règle CORS `PUT` à ajouter sur le bucket). En production, le planificateur (`php artisan schedule:work`) et le traitement des files (`queue:work`) doivent tourner.

**Phase 4 — Tickets et suivi**
- [x] Qualification et correction (priorité, catégorie, agence) sans relancer le délai, affectation, rendez-vous (modifiable, annulable)
- [x] Machine à états et historique
- [x] Suivi client (lien et OTP) : statut, rendez-vous, devis, factures, reste à payer, échanges, fichiers
- [x] E-mails, dont l'annonce d'un nouveau message ; dossiers en retard ou sans réponse filtrables

Limites : pas de notification interne au personnel (il filtre les messages sans réponse) ; délais en heures calendaires ; affectation manuelle uniquement ; « réouverte sous garantie » ne vérifie pas encore la durée de garantie (lot 2).

**Phase 5 — Réception et diagnostic**
- [x] Dépôt contre signature, bon de dépôt PDF (agent, signature, QR), étiquette, photos
- [x] Registre des transferts (appareil en dépôt uniquement), bon de restitution ou de fin d'intervention
- [x] Diagnostic avec frais par défaut et historique complet de chaque révision
- [x] Journal d'audit sans empreinte de code ni chemin de signature

Limites : pas d'accès temporaire chiffré pour un mot de passe d'appareil (ne pas le saisir dans les notes) ; le rapport de diagnostic est un texte, sans PDF.

**Phase 6 — Devis**
- [x] Versions, lignes, remises soumises à droit, taxes, délai, conditions, PDF
- [x] Validité comptée à partir de l'envoi ; révision possible pendant l'attente du client
- [x] Acceptation, refus, avenant ; date, canal et signature reportés sur le PDF

Limites : pas de motif de refus saisi par le client ; pas d'alerte au personnel à la réponse (filtre par statut) ; un brouillon ne se supprime pas, il se modifie.

**Phase 7 — Intervention**
- [x] Ordre de travail et checklist créés au démarrage des travaux ; temps, consommables, photos avant/après
- [x] Correction des saisies tant que l'intervention est en cours
- [x] Signature de fin facultative, compte rendu PDF (sans coûts)
- [x] Contrôle qualité avec retour en intervention ; réouverture sous garantie : contrôles à refaire

Limites : la personne qui a fait le travail peut aussi le contrôler si elle en a le droit ; les consommables ne sortent pas d'un stock (lot 2) ; à la réouverture, le compte rendu précédent est remplacé par le suivant (l'ancien texte reste au journal d'audit).

**Phase 8 — Facturation et caisse**
- [x] Factures immuables, acomptes, soldes, avoirs et reçus, chacun en PDF, accessibles au client
- [x] Paiements et remboursements sans doublon ; un remboursement en espèces ne dépasse pas la caisse
- [x] Caisse par agent et par agence, écart justifié, suivi de toutes les caisses par l'administrateur, totaux par mode
- [x] Journaux des encaissements et des ventes (CSV), bornés aux agences de la personne

Exports disponibles en CSV et en XLSX. Limites : mentions légales et règles fiscales à valider par ATAABA avant production ; paiement en ligne (lot 2) ; après une réouverture sous garantie, un travail supplémentaire payant demande un avoir puis une nouvelle facture.

**Phase 9 — Pilotage**
- [x] Indicateurs KPI-01, filtres période, agence, technicien et service ; journées dans le fuseau de l'entreprise
- [x] Responsable des opérations borné à toutes ses agences
- [x] Impayés avec la liste des dossiers à relancer
- [x] Satisfaction : réponse unique, moyenne et commentaires lisibles

Une intervention est comptée à sa première fin, même si le dossier est rouvert.
Limites : pas d'export des indicateurs ni de rapport PDF (EXP-01, P1) ; marge, respect des délais et productivité relèvent de KPI-02 (lot 2) ; la situation des impayés et le backlog sont ceux du jour, quelle que soit la période.

**Phase 10 — Recette et production**
- [ ] Scénarios REC-01 à REC-05 (01 à 04 automatisés), résilience, test de charge
- [ ] Sauvegarde restaurée, guides, PV de mise en production

### Lot 2 — Exploitation (P1)
Stock, planning et SLA, contrats, garantie, prospection, SMS et WhatsApp, paiement intégré, marge et reporting avancé, accès support.

**Stock (STK-01) — réalisé.** Fournisseurs, emplacements par agence, prix d'achat et seuil d'alerte par article, entrées, sorties motivées, inventaires, transferts, réservations par dossier, pièces à numéro de série. La pose d'une pièce sur une intervention la sort du stock, son retrait l'y remet ; les réservations sont libérées en fin de dossier. Stock négatif refusé, sauf réglage `stock.allow_negative`. Droit `stock.manage` : administrateur et responsable d'exploitation. Limites : pas de bons de commande fournisseur ; l'inventaire se saisit article par article.

**Garantie (SAV-01) — réalisé.** À la restitution, une garantie par ligne du devis accepté : durée de l'article, sinon `warranty_days` de l'entreprise ; 0 = aucune. Réclamation sur le dossier d'origine, décision par un responsable (motif obligatoire pour refuser, ou pour accepter hors garantie) ; l'acceptation réouvre le dossier. Coût SAV = pièces et temps saisis depuis la décision, plus frais ajoutés. Les dates sont visibles par le client.

**Planning et SLA (INT-06) — réalisé.** Créneaux atelier, site, collecte et livraison, sans double réservation d'un technicien ; frais de déplacement notés (facturés par une ligne du devis) ; calendrier et liste des retards. Délai cible compté dans les horaires d'ouverture (temps calendaire si aucun horaire), suspendu pendant les attentes client, pièces et réponse au devis. Alerte e-mail unique aux responsables (`sla:alert`, toutes les 15 min). Limite : pas de jours fériés.

**Contrats (CTR-01) — réalisé.** Client entreprise, sites, parc, visites préventives, facturation périodique d'avance, couverture, exclusions, délai propre, plafond d'interventions par période, renouvellement tacite, résiliation, rapport mensuel PDF. Tâche quotidienne `contracts:run` (rattrape les échéances manquées, sans doublon). Droit `contracts.manage` : administrateur, responsable d'exploitation, commercial. Limites : pas de prorata ni de révision de tarif ; la liste des impayés des statistiques ne couvre que les dossiers.

**Prospection (CRM-01) — réalisé.** Prospects avec source, commercial, étapes, notes, relances et conversion en client. Commission mensuelle sur les encaissements nets des clients apportés, taux `commission_rate_bps` (aucun par défaut), validée par l'administrateur avant paiement. Limite : pas de devis formel avant conversion, seulement un montant estimé.

**Reporting avancé (KPI-02) — réalisé.** Pour l'administrateur : marge et coût par métier, coût moyen, retours sous garantie, délais tenus, productivité par technicien, chiffre d'affaires et revenu mensuel récurrent des contrats. Population : dossiers terminés dans la période, annulés exclus. Coût de la main-d'œuvre : réglage `labor_hourly_cost`.

**Messages et paiement en ligne (NOT-01, FIN-03) — préparés, prestataires à brancher.** SMS ou WhatsApp en plus de l'e-mail selon la préférence du client et les réglages `messaging.*`, texte court sans donnée sensible, trois essais, journal d'envoi. Paiement du solde depuis le suivi (`online_payment`), webhook signé, état revérifié auprès du prestataire, sans doublon ; montant inattendu ou dossier déjà réglé : statut `review`. Seules des simulations existent (`log`, `fake`), refusées en production.

### Lot 3 — Commercialisation (P2)
Inscription autonome, essai, offres et quotas, facturation SaaS, suspension, console superadministrateur.

**Réalisé.** Trois offres (modifiables dans la console) avec limites d'utilisateurs, d'agences et de stockage et fonctions activées ; inscription avec essai, fermée par défaut (`SIGNUP_ENABLED`) ; facture mensuelle (`saas:run`), relance, suspension après 10 jours d'impayé (lecture et export seulement, rien n'est supprimé), levée au paiement saisi dans la console. Console `/platform` : volumes, revenu mensuel, impayés, jamais le contenu des dossiers. Superadministrateur créé par `techcare:create-super-admin`. Accès support : ouvert par l'entreprise pour 72 h au plus, lecture seule, chaque consultation tracée. Sessions visibles et révocables dans les réglages. Limites : pas de paiement en ligne de l'abonnement ni de prorata ; une entreprise sans offre n'a aucune limite.

### Reste à faire côté backend
Le code est en place ; restent les opérations sur le serveur (voir `DEPLOIEMENT.md`) :
- premier déploiement sur Dokploy et vérification en conditions réelles ;
- stockage R2, envoi d'e-mails, puis une restauration d'essai depuis R2 ;
- choix des prestataires de SMS et de paiement.

Données personnelles : l'administrateur peut exporter les données d'un client et l'anonymiser (dossiers terminés et soldés). Factures, signatures, photos et descriptions de panne sont conservées ; la durée de conservation reste à fixer.

## 14. À confirmer par ATAABA

Taxes et mentions légales des factures, frais de diagnostic, politique de garantie, délais SLA, matrice des droits, quotas de médias, fournisseur d'e-mail, formalités CDP.

Règles appliquées par défaut, à valider :
- Un appareil peut être restitué même si le solde n'est pas payé.
- La facture reprend exactement le devis accepté ; les frais de diagnostic doivent y figurer comme une ligne.
- Le délai cible est compté en heures calendaires (horaires d'ouverture au lot 2).
