# dolibarr-moodle-formation

Connecteur de gestion de formation entre **Dolibarr** et **Moodle / IOMAD**.

Ce monorepo contient deux composants indépendants qui communiquent exclusivement via les web services REST de Moodle :

| Composant | Emplacement | Rôle |
|---|---|---|
| Module Dolibarr `gestionformation` | [`dolibarr/gestionformation`](./dolibarr/gestionformation) | Pilotage métier : catalogue de formations (présentiel / distanciel / mixte), sessions, séances, inscriptions, émargement, facturation, reporting |
| Plugin Moodle `local_dolibarrsync` | [`moodle/local_dolibarrsync`](./moodle/local_dolibarrsync) | API métier consolidée au-dessus du core Moodle et d'IOMAD (optionnel) : inscription, gestion de groupes, catalogue de cours |

## Principes directeurs

- **Dolibarr est la source de vérité métier.** Moodle/IOMAD n'est qu'un exécutant pédagogique.
- **Fonctionne avec ou sans IOMAD.** Le plugin Moodle détecte dynamiquement la présence d'IOMAD (`get_platform_capabilities`) et le module Dolibarr adapte son interface en conséquence.
- **Le présentiel ne dépend jamais de Moodle.** Une formation 100% présentielle fonctionne sans aucun appel à l'API Moodle.
- **Aucune action destructive automatique.** Toute suspension ou suppression côté Moodle/IOMAD est proposée par détection (crons), jamais exécutée sans validation humaine.
- **Installation manuelle du plugin Moodle.** Le module Dolibarr propose le téléchargement du zip versionné, mais n'installe jamais rien à distance sur le serveur Moodle.

## Documentation

Le cahier des charges technique complet est disponible dans [`docs/cahier_des_charges_dolibarr_moodle_iomad.docx`](./docs/cahier_des_charges_dolibarr_moodle_iomad.docx).

## Statut du projet

🚧 En cours de conception / développement initial.

- [x] Cahier des charges technique
- [ ] Plugin Moodle — fonctions externes de base (`enrol_user`, `get_course_catalog`, `get_platform_capabilities`)
- [ ] Module Dolibarr — modèle de données et catalogue de formations
- [ ] Import du catalogue Moodle existant
- [ ] Émargement présentiel (QR code)
- [ ] Support IOMAD (Company, licences, reporting)
- [ ] Pont EDOF/LHEO

## Auteur

Eric Falcon — [passionanimation.fr](https://passionanimation.fr)
