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

| Module du cahier des charges | État |
|---|---|
| Connexion, création d'établissement, mot de passe oublié, choix de la personne et code PIN | Fait |
| Hygiène : températures, tâches, traçabilité et DLC, navigation par mois | Fait |
| Rapport PDF de contrôle sanitaire | Fait |
| Pointage : arrivée, départ, pauses, forfait jour, hors planning, signature, position, tablette | Fait |
| Accueil : alertes, messages, service du jour, validations | Fait |
| Planning : semaine, créneaux, publication, alertes légales, planning personnel | Fait |
| Équipe, photos de profil, accès, réglages du pointage | Fait |
| Réservation : page publique, annulation, liste du jour | Fait |
| Application installable, ouverture hors ligne, mise à jour | Fait |
| Pages légales | Fait (identité de l'éditeur à compléter) |
| Hygiène : photos et non-conformités, allergènes, étiquettes 60 × 40 mm | À faire |
| Pointage : file hors ligne, correction des heures, feuilles d'heures signées | À faire |
| Planning : modèle de semaine, génération automatique, échanges de shifts, export agenda | À faire |
| Ressources humaines : incidents, absences, registre du personnel | À faire |
| Pourboires, export comptable, tendances | À faire |
| Réservation : plan de salle, fiches clients, statistiques, réglages, e-mails | À faire |
| Couleurs par établissement, sauvegardes, export complet, durée de conservation | À faire |

Les raccourcis assumés sont signalés dans le code : `grep -rn "shortcut:" backend frontend/src`.

Idées d'évolution au-delà du cahier des charges : [`docs/IDEES.md`](docs/IDEES.md).
