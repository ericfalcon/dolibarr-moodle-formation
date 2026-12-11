# Gestion de formations — module Dolibarr

*English below.*

Module Dolibarr pour les organismes de formation français : catalogue, sessions, émargement, attestations, BPF et diffusion des offres, avec une synchronisation facultative avec Moodle ou IOMAD.

## Fonctions

- Catalogue de formations (présentiel, distanciel, mixte), produit/service lié pour la facturation.
- Sessions, séances, formateurs et inscriptions (contacts Dolibarr), reconduction de session.
- Émargement : lien personnel ou QR code avec signature sur smartphone, signature sur l'appareil du formateur, feuille d'émargement PDF horodatée.
- Attestations d'entrée et de fin de formation (art. L.6353-1 du Code du travail).
- Bilan pédagogique et financier (cerfa 10443) pré-rempli, y compris la sous-traitance, export CSV.
- Éditeur LHEO / EDOF intégré pour préparer les offres Mon Compte Formation.
- Facultatif : synchronisation avec Moodle ou IOMAD (inscriptions et désinscriptions, progression, temps de connexion, présence aux classes virtuelles), grâce au plugin Moodle `local_dolibarrsync` fourni avec le module.

## Installation

1. Accueil > Configuration > Modules > Déployer/installer un module externe : envoyer le fichier `module_gestionformation-x.y.z.zip`.
2. Activer le module « Gestion de formations ».
3. Renseigner la configuration du module (NDA, et pour Moodle : URL, token, puis installer le plugin Moodle téléchargeable depuis la même page).

Prérequis : Dolibarr 18 ou plus récent (testé jusqu'à 24), PHP 7.4 à 8.4, MySQL/MariaDB ou PostgreSQL.

## Licence

GPL version 3 ou ultérieure (voir COPYING). Auteur : Eric Falcon — https://ericfalcon.fr

---

# Training management — Dolibarr module

Dolibarr module for French training organisations: catalogue, sessions, attendance, certificates, annual training report (BPF) and publication of training offers, with optional synchronisation with Moodle or IOMAD.

## Features

- Training catalogue (classroom, online, blended), linked service product for invoicing.
- Sessions, sittings, trainers and enrolments (Dolibarr contacts), session rollover.
- Attendance: personal link or QR code with signature on a smartphone, signature on the trainer's device, timestamped PDF attendance sheet.
- Entry and completion certificates (French Labour Code art. L.6353-1).
- Pre-filled annual training report (BPF, cerfa 10443), including subcontracting, CSV export.
- Embedded LHEO / EDOF editor to prepare Mon Compte Formation offers.
- Optional: synchronisation with Moodle or IOMAD (enrolments and unenrolments, progress, connection time, attendance at live online sessions), through the Moodle plugin `local_dolibarrsync` shipped with the module.

## Installation

1. Home > Setup > Modules > Deploy/install an external module: upload `module_gestionformation-x.y.z.zip`.
2. Enable the "Training management" module.
3. Fill in the module setup (registration number, and for Moodle: URL, token, then install the Moodle plugin downloadable from the same page).

Requirements: Dolibarr 18 or later (tested up to 24), PHP 7.4 to 8.4, MySQL/MariaDB or PostgreSQL.

## Licence

GPL version 3 or later (see COPYING). Author: Eric Falcon — https://ericfalcon.fr
