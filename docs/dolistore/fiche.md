# Soumission DoliStore — Gestion de formations

Éléments à reporter sur DoliStore lors de la création de la fiche produit.

- Archive à envoyer : `dist/module_gestionformation-0.15.0.zip`, produite par `./scripts/build_dolibarr_module.sh`.
- Logo : `logo-512.png`. Captures : dossier `captures/`.

## Avant de soumettre

- [ ] **Numéro du module (`numero = 193066`)** : vérifier qu'il est réservé à ce module dans la liste officielle des numéros de modules du wiki Dolibarr (page « List of modules id »), sinon en réserver un et le remplacer partout. Ce numéro sert aussi de préfixe aux droits (19306601…) et aux clés `Module193066Name` / `Module193066Desc` des fichiers de langue.
- [ ] Compte vendeur DoliStore, prix, catégorie (suggestion : Ressources humaines / Formation).
- [ ] Relire les règles de validation de DoliStore : elles n'ont pas pu être consultées pendant la préparation (site inaccessible depuis l'environnement de travail).

## Fiche produit (français)

**Nom** : Gestion de formations — BPF, émargement signé, Moodle

**Résumé** : Gérez votre organisme de formation dans Dolibarr : catalogue, sessions, émargement signé sur smartphone, attestations, BPF pré-rempli, offres Mon Compte Formation (LHEO) et synchronisation facultative avec Moodle / IOMAD.

**Description** :

Gestion de formations est conçu pour les organismes de formation français qui facturent avec Dolibarr.

- **Catalogue** : formations en présentiel, à distance ou mixtes, durée, spécialité NSF, objectif, produit/service lié pour les devis et factures.
- **Sessions et séances** : dates, lieux, formateurs, effectif maximum, inscriptions à partir des contacts Dolibarr, reconduction d'une session avec ses stagiaires.
- **Émargement** : chaque stagiaire reçoit un lien personnel ou scanne un QR code et signe sur son smartphone ; le formateur peut aussi faire signer sur sa tablette et signer lui-même. Feuille d'émargement PDF horodatée, avec l'empreinte de chaque signature.
- **Attestations** d'entrée et de fin de formation conformes à l'article L.6353-1 du Code du travail, envoi par email.
- **Bilan pédagogique et financier** (cerfa 10443) pré-rempli à partir des sessions, inscriptions et émargements, y compris la sous-traitance (réalisée pour un autre organisme ou confiée à un sous-traitant), avec export CSV.
- **Offres Mon Compte Formation** : éditeur LHEO / EDOF intégré, fiches pré-remplies depuis la formation et ses sessions, export XML.
- **Moodle / IOMAD (facultatif)** : inscription automatique des stagiaires, suivi de la progression et du temps de connexion, présence aux classes virtuelles déduite des journaux Moodle. Le plugin Moodle nécessaire est fourni avec le module.
- **Limite d'envoi** d'emails par minute, compatible avec les hébergeurs mutualisés.

Prérequis : Dolibarr 18 ou plus récent, PHP 7.4 à 8.4, MySQL/MariaDB ou PostgreSQL. Moodle 4.2 ou plus récent pour la synchronisation.

Licence GPL v3 ou ultérieure.

## Product page (English)

**Name**: Training management — BPF, e-signed attendance, Moodle

**Summary**: Run your French training organisation in Dolibarr: catalogue, sessions, attendance signed on a smartphone, certificates, pre-filled annual training report (BPF), Mon Compte Formation offers (LHEO) and optional Moodle / IOMAD synchronisation.

**Description**:

Training management is designed for French training organisations that invoice with Dolibarr.

- **Catalogue**: classroom, online or blended courses, duration, NSF speciality, objective, linked service product for quotes and invoices.
- **Sessions and sittings**: dates, places, trainers, maximum attendees, enrolments from Dolibarr contacts, session rollover with its trainees.
- **Attendance**: each trainee gets a personal link or scans a QR code and signs on their smartphone; the trainer can also collect signatures on a tablet and sign. Timestamped PDF attendance sheet, with the fingerprint of each signature.
- **Certificates** of entry and completion compliant with article L.6353-1 of the French Labour Code, sent by email.
- **Annual training report** (BPF, cerfa 10443) pre-filled from sessions, enrolments and attendance, including subcontracting, with CSV export.
- **Mon Compte Formation offers**: embedded LHEO / EDOF editor, records pre-filled from the course and its sessions, XML export.
- **Moodle / IOMAD (optional)**: automatic enrolment of trainees, progress and connection time tracking, attendance at live online sessions derived from Moodle logs. The required Moodle plugin is shipped with the module.
- **Email rate limit** per minute, suitable for shared hosting.

Requirements: Dolibarr 18 or later, PHP 7.4 to 8.4, MySQL/MariaDB or PostgreSQL. Moodle 4.2 or later for synchronisation.

GPL v3 or later licence.

## Captures

| Fichier | Contenu |
|---|---|
| `00-modules.png` | Le module dans la liste des modules Dolibarr |
| `01-formation.png` | Fiche formation |
| `02-session.png` | Session : inscriptions, BPF, attestations |
| `03-emargement.png` | Émargement : liens personnels et QR codes |
| `04-bpf.png` | Bilan pédagogique et financier |
| `05-lheo.png` | Éditeur LHEO / EDOF intégré |
| `06-signature-smartphone.png` | Signature du stagiaire sur smartphone |
| `07-configuration.png` | Configuration du module et de Moodle |
