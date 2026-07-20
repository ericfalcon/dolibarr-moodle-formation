# Changelog — local_dolibarrsync

## 0.1.0 — 2026-07-20

Première version alpha.

- `get_platform_capabilities` : détection IOMAD, version du plugin, fonctionnalités disponibles.
- `get_course_catalog` : liste des cours visibles avec catégorie, résumé, image, companies IOMAD si applicable.
- `enrol_user` : création utilisateur si besoin, création/récupération du groupe, inscription avec dates de début/fin, ajout au groupe — en une seule transaction.
- `get_enrolment_status` : statut d'inscription et de complétion (progression, date de complétion, dernier accès).

Non couvert dans cette version (prévu en 0.2.0) :

- Gestion des Companies IOMAD (création, suspension, suppression).
- Gestion du pool de licences IOMAD.
- Tâche planifiée de remontée des complétions vers le webhook Dolibarr.
