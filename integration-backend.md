# Intégration frontend ↔ backend

Fichier de reprise : le lire avant de continuer les écrans, le mettre à jour après chaque lot.
Maquette validée : https://claude.ai/artifact/FMzQCiuzE4yJc3pegXEZ2T (direction : `frontend.md`).

## Conventions
- Pages dans `resources/js/pages/<nom du rendu Inertia>.tsx` ; le nom doit correspondre à `Inertia::render(...)`.
- Données : props du contrôleur. Écriture : `useForm` / `<Form>` d'Inertia vers les routes web ; les erreurs viennent de la validation Laravel.
- Droits : `usePage().props.auth.permissions` sert à masquer, le serveur revérifie.
- Menu : `resources/js/lib/navigation.ts`, n'ajouter une entrée que lorsque la page existe.
- Communs : `PageHeader`, `TicketWire`, `Logo`, `lib/format.ts` (F CFA, dates de Dakar), `lib/tickets.ts` (statuts).
- Style : classes `panel`, `circuit`, `enter`, `stagger`, `grow-x`, `grow-y`, `flow`, `pulse-amber` (`resources/css/app.css`).
- Logo : déposer `public/images/logo.svg` (ou `.png`, `.webp`) ; sinon un emplacement « Logo » s'affiche.
- Après chaque lot : `npm run types:check`, `npm run build`, tests PHP concernés.

## Avancement
| Lot | Écrans | État |
|---|---|---|
| F1 | Thème, logo, structure, connexion, tableau de bord (`DashboardController`), liste des dossiers | fait |
| F2 | Fiche dossier (`tickets/show`), ordre de travail (`tickets/work-order`), création de dossier, thème « eau versée » (`lib/theme-transition.ts`) | fait |
| F3 | Clients (`customers/*`), catalogue (`catalog/*`), entreprise (`company/*`) | fait |
| F4 | Facturation (`billing/*`), rapports (`dashboard/kpis`), garanties (`warranty/ticket`) | fait |
| F5 | Stock, planning, contrats, prospects, commissions | fait |
| F6 | Pages publiques : accueil (`welcome`), demande (`public/request`), suivi (`client/*`), inscription (`platform/signup`) | fait |
| F7 | Console (`platform/dashboard`), réglages du compte en français (`settings/*`, sessions), autres écrans de connexion en français | fait |

## À savoir
- Le menu n'affiche que les pages déjà écrites.
- Communs ajoutés en F2 : `Field`, `Action`, `Panel` (`components/field.tsx`), `SignaturePad`, `MediaGallery` ; les refus généraux du serveur s'affichent dans la structure.
- Listes avec ajout et modification : composant `Crud` (`components/crud.tsx`) ; import : `CsvImport` ; `Pagination`.
- Messages du serveur en français : `lang/fr/` et `lang/fr.json`.
- Réservation de pièces (ordre de travail), transfert de garde et rattachement au contrat (fiche), déplacement d'un créneau (planning) : faits.
- Parcours complet vérifié dans le navigateur (le 26/12/2026) : demande publique, qualification, réception, diagnostic, devis accepté par le client, intervention avec pièce, contrôle, facture, encaissement, remise, clôture, avis.
- Les écrans ne proposent le diagnostic, le devis et la facture que lorsque le serveur les acceptera (`diagnosticOpen`, `quoteOpen`, `canInvoice`).
- `INERTIA_SSR_ENABLED=false` désactive le rendu côté serveur (utile si une page reste bloquée en développement).
- Double authentification facultative (`REQUIRE_ADMIN_TWO_FACTOR=true` pour l'imposer aux administrateurs). Un compte au mot de passe provisoire (`users.must_change_password`) passe d'abord par `/premiere-connexion`.
- Paramètres : cinq onglets (entreprise, fonctionnement, horaires et délais, documents, e-mails) ; composants dans `features/company/rules.tsx`.
- Accueil sur tablette : `/accueil` (`tickets/desk`), plein écran, remise à zéro après chaque demande.
- Gros fichiers (> 5 Mo) : envoi en morceaux avec reprise (`lib/resumable-upload.tsx`) quand `MEDIA_DISK` est compatible S3. En production, le stockage (R2) doit autoriser les `PUT` du domaine (règle CORS).
- Assistance : bouton « Assistance » de la console, lecture seule tant que l'entreprise l'autorise.
- Installation sur téléphone : `public/manifest.webmanifest` et `public/icons/` (icône provisoire, à remplacer par le logo).
- Le tableau des lots ne couvre pas la tablette de l'atelier : le technicien utilise les pages existantes.
- Pages publiques : accueil, `/aide`, `/confidentialite`, `/conditions` (`pages/legal/`). Les passages « À compléter » doivent être remplis et relus avant la mise en ligne ; contact : `SUPPORT_EMAIL`, `SUPPORT_PHONE`.
