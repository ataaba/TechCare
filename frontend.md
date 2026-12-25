# ATAABA TechCare — Frontend

Compagnon : [backend.md](backend.md). Les écrans suivent les mêmes phases : on ne construit que les écrans de la phase en cours.

## 1. Stack

| Besoin | Choix |
|---|---|
| Base | React 19, TypeScript strict, Inertia 3, Vite |
| Style | Tailwind CSS 4, shadcn/ui entièrement rethématisé |
| Animation | Motion, et les View Transitions d'Inertia |
| Tableaux | TanStack Table |
| Graphiques | Recharts |
| Icônes, messages | Lucide, Sonner |
| Polices | Fontsource (hébergées avec l'application) |

## 2. Direction : « le courant passe »

ATAABA répare des réseaux, des installations solaires et des appareils. L'interface reprend cette idée : **un fil parcourt le dossier, et un courant ambre montre où il en est.**

- **L'élément signature** est ce fil. Il relie les étapes d'un ticket ; la partie franchie est alimentée, l'étape active pulse, un blocage (attente de pièces, attente client) coupe le courant. On le retrouve sur la fiche, le suivi client, les listes (version miniature) et l'écran de succès.
- **L'ambre est réservé** à ce qui est actif : étape en cours, action principale, élément sélectionné. S'il est partout, il ne signifie plus rien.
- **Le reste est calme** : surfaces nettes, hiérarchie par la taille et l'espace, pas de dégradés décoratifs ni de grilles de cartes identiques.

## 3. Couleurs

Trois familles : **shadow-grey** (neutre), **verts** (ebony, ash-grey, soft-linen) et **bright-amber** (accent). `ash-grey` et `soft-linen` sont presque identiques : on utilise `soft-linen` pour les fonds clairs et `ash-grey` pour les bordures et textes sur fond sombre.

### Jetons (`resources/css/app.css`)

```css
@theme {
  --color-shadow-grey-50:#f1f2f3; --color-shadow-grey-100:#e3e5e8; --color-shadow-grey-200:#c7cbd1;
  --color-shadow-grey-300:#acb2b9; --color-shadow-grey-400:#9098a2; --color-shadow-grey-500:#747e8b;
  --color-shadow-grey-600:#5d656f; --color-shadow-grey-700:#464c53; --color-shadow-grey-800:#2e3238;
  --color-shadow-grey-900:#17191c; --color-shadow-grey-950:#101213;

  --color-ebony-50:#f2f4f1; --color-ebony-100:#e6e9e2; --color-ebony-200:#cdd2c6;
  --color-ebony-300:#b3bca9; --color-ebony-400:#9aa58d; --color-ebony-500:#818f70;
  --color-ebony-600:#67725a; --color-ebony-700:#4d5643; --color-ebony-800:#34392d;
  --color-ebony-900:#1a1d16; --color-ebony-950:#121410;

  --color-bright-amber-50:#fffae5; --color-bright-amber-100:#fff5cc; --color-bright-amber-200:#ffeb99;
  --color-bright-amber-300:#ffe066; --color-bright-amber-400:#ffd633; --color-bright-amber-500:#ffcc00;
  --color-bright-amber-600:#cca300; --color-bright-amber-700:#997a00; --color-bright-amber-800:#665200;
  --color-bright-amber-900:#332900; --color-bright-amber-950:#241d00;

  --color-ash-grey-50:#f3f5ef; --color-ash-grey-100:#e7ebe0; --color-ash-grey-200:#cfd8c0;
  --color-ash-grey-300:#b7c4a1; --color-ash-grey-400:#9fb082; --color-ash-grey-500:#879d62;
  --color-ash-grey-600:#6c7d4f; --color-ash-grey-700:#515e3b; --color-ash-grey-800:#363f27;
  --color-ash-grey-900:#1b1f14; --color-ash-grey-950:#13160e;

  --color-soft-linen-50:#f3f5ef; --color-soft-linen-100:#e8ecdf; --color-soft-linen-200:#d0d8c0;
  --color-soft-linen-300:#b9c5a0; --color-soft-linen-400:#a1b181; --color-soft-linen-500:#8a9e61;
  --color-soft-linen-600:#6e7e4e; --color-soft-linen-700:#535f3a; --color-soft-linen-800:#373f27;
  --color-soft-linen-900:#1c2013; --color-soft-linen-950:#13160e;
}
```

### Rôles

| Rôle | Clair | Sombre |
|---|---|---|
| Fond | soft-linen-50 | ebony-950 |
| Surface | blanc | ebony-900 |
| Texte | shadow-grey-900 | soft-linen-50 |
| Texte secondaire | shadow-grey-600 | ash-grey-300 |
| Bordure | soft-linen-200 | ebony-800 |
| Navigation | ebony-900 | ebony-900 |
| Action principale | amber-500, texte shadow-grey-950 | identique |
| Action secondaire | ebony-700, texte blanc | ebony-800 |

Erreur et danger : la palette n'a pas de rouge. Ajouter `#c2362b` (clair) et `#ff8478` (sombre). Une couleur n'est jamais le seul indice : toujours un texte ou une icône.

### Contrastes mesurés

| Paire | Rapport | Verdict |
|---|:-:|---|
| shadow-grey-950 sur amber-500 | 12,4 | Excellent |
| shadow-grey-900 sur soft-linen-50 | 16,0 | Excellent |
| shadow-grey-600 sur soft-linen-50 | 5,4 | Correct |
| shadow-grey-500 sur soft-linen-50 | 3,8 | Interdit en petit texte |
| ambre-500 sur blanc | 1,5 | **Interdit** en texte, icône ou bordure utile |
| amber-800 sur soft-linen-50 | 6,9 | Pour un texte ambré sur fond clair |

En thème clair, le fil ambre est posé sur un rail sombre (ebony-800) pour rester visible.

## 4. Typographie et formes

- **Titres** : Bricolage Grotesque, resserrée et affirmée.
- **Texte et interface** : IBM Plex Sans, chiffres tabulaires pour les montants et les références.
- Échelle : 13, 15, 17, 22, 28, 40, 56 px.
- Casse normale partout, alignement à gauche.
- Rayons selon la fonction : champs 8 px, panneaux 14 px, boutons principaux en pilule.
- Espacement sur une grille de 4 px. Ombres réservées à ce qui flotte (menus, fenêtres).

## 5. Mouvement

| Moment | Effet | Durée |
|---|---|---|
| Survol, clic | Retour immédiat, légère pression | 120 ms |
| Menus, panneaux | Ressort depuis leur origine | 220 ms |
| Changement de page | La ligne d'une liste devient l'en-tête de la fiche (View Transitions) | 300 ms |
| Changement de statut | Le courant avance sur le fil jusqu'à la nouvelle étape | 600 ms |
| Envoi d'une demande | Le circuit se ferme, la référence apparaît | 900 ms |
| Tableaux, filtres | Les lignes se réordonnent au lieu de clignoter | 200 ms |

Règles :
- Une animation montre ce qui a changé ; elle ne bloque jamais la saisie.
- Seuls `transform`, `opacity` et le tracé SVG sont animés.
- `prefers-reduced-motion` coupe les déplacements et garde les fondus.
- L'effet spectaculaire va aux écrans client et tablette ; le back-office, utilisé toute la journée, reste vif et bref.

## 6. Mise en page

```
Back-office                               Fiche ticket
┌──────┬──────────────────────────┐       ┌───────────────────────────────┐
│      │ Titre          [Action]  │       │ TK-2027-00042     [Étape suiv.]│
│ Nav  ├──────────────────────────┤       │ ●━━━●━━━●━━━◉───○───○───○     │
│      │ Filtres                  │       ├────────────────────┬──────────┤
│      │ Liste     │ Aperçu       │       │ Diagnostic, devis, │ Client   │
│      │           │ (panneau)    │       │ échanges           │ Appareil │
└──────┴───────────┴──────────────┘       └────────────────────┴──────────┘
```

- Recherche et commandes avec `Ctrl+K`.
- Téléphone : navigation en bas, fil vertical.
- **Tablette d'accueil** : une question par écran, cibles de 56 px minimum, clavier adapté, récapitulatif, remise à zéro après validation et après inactivité. Aucune donnée du client précédent.

## 7. Règles de code

```
resources/js/
  pages/        une page Inertia par écran, rangée par domaine
  features/     composants métier (tickets, quotes, billing…)
  components/   ui/ (shadcn) et composants partagés
  layouts/      app, public, kiosk
  lib/          formats (XOF, dates Africa/Dakar), mouvement
  types/        types des données envoyées par Laravel
```

- TypeScript `strict`, pas de `any`.
- Formulaires avec `useForm` d'Inertia ; les règles de validation sont dans Laravel.
- Durées et ressorts définis une seule fois dans `lib/motion.ts`.
- Textes dans des fichiers de traduction, français d'abord.
- Composants nommés selon le métier (`TicketWire`, `QuoteLines`).

## 8. Qualité

- WCAG 2.1 AA : clavier, focus visible, contrastes, libellés.
- Page courante utilisable en moins de 3 s en 4G : découpage par page, images différées, graphiques chargés à la demande.
- Chaque écran prévoit : chargement, vide, erreur, succès, hors ligne.
- Coupure réseau : brouillon conservé sur l'appareil (effacé après envoi et sur la tablette partagée) ou avertissement clair.
- Boutons qui nomment l'action (« Envoyer le devis », puis « Devis envoyé »).
- Installable en PWA si le temps le permet.

## 9. Écrans par phase

| Phase | Écrans |
|:-:|---|
| 0 | Thème, polices, composants de base, page de démonstration avec le fil |
| 1 | Connexion, double facteur, mot de passe oublié, invitation, structure de l'application, choix d'agence |
| 2 | Paramètres de l'entreprise, agences, utilisateurs et rôles, catalogue |
| 3 | Formulaire public, envoi de médias, accueil tablette, liste et fiche client |
| 4 | Tableau des tickets (liste et colonnes), fiche ticket, affectation, suivi client |
| 5 | Réception avec signature, bon de dépôt, diagnostic (utilisable sur téléphone) |
| 6 | Éditeur de devis, versions, page client d'acceptation |
| 7 | Ordre de travail, checklist, photos avant/après, contrôle qualité, remise |
| 8 | Factures, encaissement, avoirs, clôture de caisse |
| 9 | Tableau de bord, enquête de satisfaction |
| 10 | Corrections issues des tests avec assistante et technicien, guides |

**Par écran** : maquette navigable avec données fictives, validation, branchement au backend, puis états et mobile.
