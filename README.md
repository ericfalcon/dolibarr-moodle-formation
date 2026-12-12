# dolibarr-moodle-formation

[![CI](https://github.com/ericfalcon/dolibarr-moodle-formation/actions/workflows/ci.yml/badge.svg)](https://github.com/ericfalcon/dolibarr-moodle-formation/actions/workflows/ci.yml)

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

🟢 MVP fonctionnel, testé en conditions réelles sur une instance Moodle/IOMAD (24/08).

- [x] Cahier des charges technique
- [x] Plugin Moodle — fonctions externes de base (`enrol_user`, `get_course_catalog`, `get_platform_capabilities`, `get_enrolment_status`)
- [x] Module Dolibarr — modèle de données (Formation, Session, Séance, Inscription) et catalogue de formations
- [x] Import du catalogue Moodle existant (sélection réelle, plus de saisie d'ID à la main)
- [x] Sessions et inscriptions avec appel réel à `enrol_user` (création utilisateur/groupe, rôle étudiant, dates) pour les formations distancielles/mixtes
- [x] Distribution du plugin Moodle embarquée dans le module Dolibarr (téléchargement manuel)
- [x] Téléchargement du plugin Moodle (zip prêt à installer) depuis l'écran de configuration du module, avec lien direct vers l'installeur de plugins Moodle
- [x] Émargement présentiel : lien personnel / QR code avec signature sur smartphone, signature sur l'appareil du formateur, feuille d'émargement PDF
- [x] Bilan pédagogique et financier (BPF) pré-rempli, avec distinction de la sous-traitance (réalisée pour un autre organisme / confiée à un sous-traitant) et export CSV
- [x] Compatibilité PostgreSQL du schéma (MySQL/MariaDB et PostgreSQL)
- [x] IOMAD : liaison tiers Dolibarr ↔ entreprise IOMAD, suspension/réactivation, rapport d'achèvement par entreprise
- [ ] IOMAD : gestion des licences, création d'entreprise depuis Dolibarr à valider en conditions réelles
- [x] Rollover de session (reconduction d'une session avec ses inscrits)
- [x] Désinscription synchronisée : la suppression d'une inscription retire le participant du groupe Moodle de la session et suspend son inscription au cours (jamais de suppression : notes, journaux et achèvement sont conservés)
- [x] Éditeur LHEO / EDOF intégré (copie figée du projet [editeur-LHEO](https://github.com/ericfalcon/editeur-LHEO)) : fiches enregistrées dans Dolibarr, pré-remplies depuis la formation, ses sessions et la société

### Tests et intégration continue

Chaque push sur `main` et chaque pull request lancent [GitHub Actions](.github/workflows/ci.yml) :

| Tâche | Contenu |
|---|---|
| Dolibarr (PHP 7.4, 8.1, 8.3, 8.4) | syntaxe PHP du module, tests unitaires `tests/dolibarr` (limiteur d'emails, créneau d'émargement, client `MoodleApi`, BPF, éditeur LHEO, fichiers de langue fr_FR / en_US) |
| Empaquetage | construction des deux zips, vérification que le zip Moodle embarqué correspond aux sources |
| Moodle 4.5 (PHP 8.1, 8.3) et 5.3 (PHP 8.3, 8.4) | `moodle-plugin-ci` : syntaxe, norme de codage Moodle, PHPDoc, validation, tests PHPUnit du plugin |
| Intégration : Dolibarr 18 ↔ Moodle 4.5, 21 ↔ 4.5, 22 ↔ 5.1, 23 ↔ 5.2, 24 ↔ 5.3 | installation réelle des deux logiciels (dernière version de chaque branche, PostgreSQL 17), déploiement du module depuis son zip, parcours de l'interface dans Chromium (pages, BPF, export CSV, inscriptions, reconduction, PDF, éditeur LHEO), puis scénario de bout en bout : inscriptions et désinscriptions synchronisées, suspension et réactivation du compte Moodle. Voir [tests/integration](tests/integration/README.md) |

En local :

```bash
composer install && vendor/bin/phpunit          # tests du module Dolibarr
```

Les tests du plugin Moodle (`moodle/local_dolibarrsync/tests`) s'exécutent dans une instance Moodle de test (voir la [documentation PHPUnit de Moodle](https://moodledev.io/general/development/tools/phpunit)).

Compatibilité : plugin Moodle **4.2 ou plus récent** (testé sur 4.5 LTS, 5.1, 5.2 et 5.3), module Dolibarr **18 ou plus récent** (testé sur 18, 21, 22, 23 et 24), PHP 7.4 à 8.4.

Diffusion du module sur DoliStore : voir [`docs/dolistore/fiche.md`](docs/dolistore/fiche.md).

### Build

Deux scripts d'empaquetage, voir [`scripts/README.md`](./scripts/README.md) — **ne jamais utiliser le "Download ZIP" de GitHub pour installer**, il zippe tout le monorepo et casse la structure attendue par les deux plateformes.

```bash
./scripts/build_dolibarr_module.sh   # -> dist/module_gestionformation-x.y.z.zip
./scripts/build_moodle_plugin.sh     # -> dist/local_dolibarrsync-x.y.z.zip
```

## Auteur

Eric Falcon — [passionanimation.fr](https://passionanimation.fr)

## Licence

Distribué sous licence [GNU GPL v3 ou ultérieure](./LICENSE) (GPL-3.0-or-later), comme Moodle et Dolibarr.
