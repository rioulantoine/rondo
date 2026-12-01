# rondo

Le registre du restaurant : hygiène HACCP, pointage, planning, équipe et réservations, dans une seule application utilisable sur téléphone, tablette et ordinateur.

Rondo est la version 2 de « Check ton resto » (dossier `v1/`), conçue par un restaurateur de Pornichet pour son établissement, le Sumo Beach. Cette version sépare le serveur et l'interface, corrige les failles de sécurité relevées dans le cahier des charges et applique la charte graphique Rondo.

![Accueil sur téléphone](preview/telephone/11-accueil.png)

## Ce que fait l'application

**Hygiène (cuisine, salle, bar).** Relevés de température avec bornes par point de contrôle ; un relevé hors bornes exige une action corrective. Tâches de nettoyage par moment de la journée, cochées et signées par la personne identifiée. Traçabilité des produits ouverts (DLC), des lots et des réceptions, avec alertes de J-3 au jour de la date limite. Chaque saisie est une entrée de registre numérotée, datée et visée. Le responsable exporte un rapport PDF par période pour le contrôle sanitaire.

**Pointage.** Arrivée, départ et pauses sur la tablette du restaurant (ou sur le téléphone d'un employé autorisé), avec code PIN et signature. L'heure retenue est celle du serveur. Une arrivée hors planning demande une justification et passe en validation chez le responsable. La position est relevée au moment du pointage seulement, pour signaler un pointage à plus de 150 m de l'établissement.

**Planning.** Semaine par semaine, créneaux par personne et par espace, publication à l'équipe, alertes sur les journées de plus de 10 heures, les semaines de plus de 48 heures et les repos de moins de 11 heures. Chaque employé voit son planning publié.

**Équipe.** Fiches avec photo, postes, droits d'accès, heures contractuelles, formation à l'hygiène, autorisation de pointer depuis son téléphone. Chacun entre avec son code et ne voit que ses espaces.

**Réservations.** Page publique au nom du restaurant (`/r/{code}`), créneaux de 15 minutes dans les plages de service, annulation par lien. Côté salle : la liste du jour, l'ajout au téléphone, les statuts arrivée et no-show.

**Présentation et comptes.** Page de présentation avec les offres, création d'un établissement avec 14 jours d'essai, mentions légales, conditions générales et politique de confidentialité.

Les captures de tous les écrans sont dans [`preview/desktop`](preview/desktop) et [`preview/telephone`](preview/telephone).

## Architecture

```
navigateur (Vue 3)  ──/api──▶  serveur (FlightPHP)  ──REST──▶  Firebase Auth + Firestore
```

- **backend/** : FlightPHP, PHP 8.3 ou plus. Seul à parler à Firebase. Il vérifie l'établissement (Firebase Auth), les codes PIN, les droits de chaque personne et l'heure des pointages. Les écritures concurrentes (deux pointages à la même seconde) sont protégées par une précondition Firestore et rejouées.
  - `src/` : domaine (`Haccp`, `Pointage`, `Planning`, `Reservation`, `Team`) et accès aux données (`Firestore`, `Store`).
  - `routes/` : une route par fichier de module.
- **frontend/** : Vue 3, Vite, vue-router, sans framework CSS. Jetons de la charte dans `src/styles/tokens.css`, styles communs dans `src/styles/base.css`.
- **Données** : identiques à la v1 (collection `checkTaCuisineData`, mêmes clés : `config:{code}:team`, `log:{code}:{espace}:temp:{AAAA-MM}`…). La v1 et la v2 peuvent fonctionner sur la même base pendant la transition.
- **Documents de référence** : `v1/Cahier des charges — Check ton resto.pdf`, `v1/Charte Rondo.html`, `PRODUCT.md` (le produit), `DESIGN.md` (les choix visuels).

### Ce qui a été corrigé par rapport à la v1

| Problème relevé dans la v1 | En v2 |
|---|---|
| PIN stockés et comparés dans le navigateur | Vérifiés par le serveur, jamais renvoyés, 5 essais puis 5 minutes de blocage |
| Permissions contrôlées seulement côté navigateur | Contrôlées par le serveur à chaque requête |
| La page de réservation publique chargeait les coordonnées de tous les clients | Elle ne reçoit que les créneaux libres |
| Annulation d'une réservation avec son simple identifiant | Jeton aléatoire, l'identifiant reste accepté pour les liens déjà envoyés |
| Tablette du restaurant déclarée par un réglage local modifiable | Déclarée par le responsable, reconnue par un cookie serveur |
| Heure de pointage lue sur l'appareil | Heure du serveur |
| Une vingtaine de lectures pour afficher l'accueil | Une seule requête |

## Lancer en local

Toujours avec les émulateurs Firebase, jamais sur la base réelle.

```sh
npm install                     # à la racine : firebase-tools
(cd backend && composer install)
(cd frontend && npm install)

npm run emulators               # terminal 1 : Firestore et Auth émulés (Java requis)
npm run seed                    # établissement de démonstration avec une journée de service
npm run backend:emu             # terminal 2 : API sur localhost:8000
npm run frontend                # terminal 3 : http://localhost:5173
```

Démonstration : code `sumo-beach`, mot de passe `rondo123`. Codes PIN : Léa 1234, Tom 2345, Hugo 3456. Le responsable entre avec le mot de passe de l'établissement.

Contre la base réelle : `npm run backend`, avec les variables `FIREBASE_PROJECT_ID` et `FIREBASE_API_KEY` (valeurs de la v1 par défaut).

## Tests et intégration continue

- `cd backend && composer test` : tests unitaires ; les tests d'intégration Firebase s'exécutent quand `FIRESTORE_EMULATOR_HOST` est défini.
- `cd frontend && npm test && npm run build`
- `.github/workflows/ci.yml` : vérification PHP, PHPUnit sur émulateurs, Vitest, build.

## Avant une mise en ligne

- Compléter l'identité de l'éditeur dans `frontend/src/legal.js` et faire relire les pages légales.
- Faire valider les seuils de durée du travail par un expert (règles générales, pas la convention HCR).
- Verrouiller les règles Firestore : la page publique de réservation s'appuie encore sur l'écriture anonyme de la v1. Le backend aura alors besoin d'un compte de service.
- Brancher l'envoi des e-mails (confirmation de réservation, alerte de température).

## Avancement

Toutes les fonctions du cahier des charges de la v1 sont portées en v2.

| Module | Contenu |
|---|---|
| Comptes | Connexion, création d'établissement, mot de passe oublié, choix de la personne et code PIN |
| Hygiène | Températures, tâches, traçabilité et DLC, photos et non-conformités, allergènes de la carte, étiquettes 60 × 40 mm, rapport PDF |
| Pointage | Arrivée, départ, pauses, forfait jour, hors planning, signature, position, tablette, pointage hors connexion, correction des heures, feuilles d'heures signées et contresignées, archives |
| Planning | Semaine, publication, alertes légales, semaine type, génération automatique, échanges de créneaux, export vers les agendas |
| Ressources humaines | Incidents et renvois, absences justifiées (avec justificatif) et non justifiées, registre unique du personnel, fiches de chaque salarié |
| Finances | Répartition des pourboires, export mensuel pour la comptable, tendances |
| Réservation | Page client, annulation, service du jour, plan de salle, fiches clients et fidélité, statistiques, réglages, e-mails de confirmation |
| Établissement | Équipe, photos, accès, couleurs du restaurant, sauvegardes quotidiennes, restauration, export complet, durée de conservation |
| Application | Installable, ouverture hors ligne, mise à jour, pages légales |

Différences avec la v1 :
- **Pointage hors connexion** : les badgeages sont gardés en mémoire tant que la page reste ouverte (la v1 les écrivait sur l'appareil). Le code PIN n'est ainsi jamais stocké sur la tablette.
- **E-mails** : ils partent du serveur avec la clé publique EmailJS. L'option « API pour applications hors navigateur » doit être activée dans le compte EmailJS.
- **Écrans provisoires** : « Diagnostic » et « Mode démo » ne sont pas repris ; la démonstration passe par les émulateurs (`npm run seed`).

Les raccourcis assumés sont signalés dans le code : `grep -rn "shortcut:" backend frontend/src`.

Idées d'évolution au-delà du cahier des charges : [`docs/IDEES.md`](docs/IDEES.md).
