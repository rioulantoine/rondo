# Idées d'évolution

Des pistes au-delà du cahier des charges, classées par intérêt pour un restaurant. Chacune indique ce qu'elle apporte et ce qu'elle demande. Rien n'est commencé.

## Hygiène

**Sondes de température connectées.** Des capteurs dans les frigos et chambres froides envoient un relevé toutes les quelques minutes. Rondo les enregistre automatiquement et alerte dès qu'une valeur sort des bornes, y compris la nuit. C'est la fonction qui fait gagner le plus de temps et qui protège le stock en cas de panne. Demande : choisir un modèle de capteur (LoRaWAN ou Wi-Fi), un point d'entrée serveur pour recevoir les mesures.

**Rappels de relevés.** Une notification sur la tablette ou les téléphones quand un relevé ou une tâche n'a pas été fait à l'heure prévue (par exemple, les froids non relevés à 10 h). Demande : notifications web (déjà possibles en application installée sur iPhone depuis iOS 16.4).

**Lecture des étiquettes fournisseurs.** Photographier l'étiquette d'une livraison pour remplir automatiquement le produit, le lot et la DLC dans la traçabilité. Demande : reconnaissance de texte, à faire valider par la personne avant enregistrement.

**Plan de maîtrise sanitaire.** Générer le document de plan de maîtrise sanitaire de l'établissement à partir des points de contrôle, des tâches et des procédures déjà saisis dans Rondo. Utile lors d'un premier contrôle ou d'une ouverture.

**Fiches allergènes reliées à la carte.** Une carte des plats avec leurs allergènes, consultable par les clients en scannant un code à table, et mise à jour en un seul endroit.

## Équipe et temps de travail

**Échanges de créneaux entre collègues.** Proposer son créneau, le collègue accepte, le responsable valide, le planning se met à jour. Prévu dans la v1, à reprendre en priorité.

**Préparation de la paie.** Un export mensuel par salarié (heures normales, heures supplémentaires, heures de nuit, dimanches et jours fériés, absences) au format attendu par le cabinet comptable ou le logiciel de paie. Demande : valider les règles avec un expert de la convention HCR.

**Compteurs de congés et de repos.** Suivre les congés payés, les repos compensateurs et les jours fériés travaillés de chaque salarié, et prévenir avant un dépassement.

**Formation et habilitations.** Rappeler l'échéance d'une formation (hygiène, premiers secours, permis d'exploitation) et garder les attestations dans la fiche de l'employé.

**Disponibilités des extras.** Les extras indiquent leurs disponibilités ; le responsable compose le planning en voyant qui est libre.

## Salle et réservations

**Plan de salle et placement.** Placer chaque réservation sur une table, voir l'occupation du service d'un coup d'œil, éviter les doubles attributions. Prévu dans la v1.

**Rappel avant la réservation.** Un SMS ou un e-mail la veille avec un lien de confirmation ou d'annulation. C'est le levier le plus efficace contre les no-shows.

**Liste d'attente.** Quand un service est complet, proposer au client de s'inscrire ; il est prévenu si une table se libère.

**Empreinte bancaire pour les grandes tables.** Pour les groupes au-delà d'un seuil, demander une garantie par carte, débitée seulement en cas de no-show. Demande : un prestataire de paiement (Stripe).

**Réservation depuis Google.** Rendre les créneaux réservables depuis la fiche Google du restaurant. Demande : passer par un partenaire agréé.

## Pilotage

**Tableau de bord du responsable.** Taux de conformité des relevés, tâches faites, heures travaillées face aux heures prévues, couverts et no-shows, semaine par semaine.

**Prévision de fréquentation.** Estimer les couverts d'un service à partir de l'historique des réservations, du jour de la semaine et de la météo, pour ajuster le planning.

**Plusieurs établissements.** Un même responsable passe d'un restaurant à l'autre sans se reconnecter et voit une synthèse de tous ses établissements.

## Produit et confiance

**Paiement de l'abonnement.** Ouvrir les offres avec Stripe, factures automatiques, gestion de la fin d'essai. Bloquant pour la commercialisation.

**Comptes nominatifs pour les responsables.** Un identifiant par responsable au lieu d'un mot de passe partagé par l'établissement, avec un journal des connexions.

**Application native.** Une version App Store et Google Play, si l'application installable ne suffit plus (notifications fiables, accès hors ligne plus complet).

**Autres langues.** Le nom Rondo se dit dans toutes les langues ; l'interface pourrait suivre en anglais et en espagnol pour les équipes saisonnières.
