# ChangeLog — Gestion de formations (gestionformation)

## 0.16.1 — 2026-12-11

Vérifié sur Dolibarr 18, 21, 22, 23 et 24 et sur Moodle 4.5, 5.1, 5.2 et 5.3.

- Dolibarr 24 : le jeton CSRF est désormais exigé sur toute action passée en GET. L'export CSV du BPF, l'édition des données BPF d'une inscription et la confirmation après un échec de désinscription Moodle renvoyaient une erreur 403 ; ils transmettent maintenant le jeton. Un test empêche tout nouveau lien de ce type sans jeton.
- Attestations : plus d'avertissement PHP quand le nom de la société n'est pas renseigné.
- Aide à la configuration de Moodle : ajout de la capacité `webservice/rest:use` (sans elle, Moodle refuse tout appel) et de l'étape « Utilisateurs autorisés » du service créé par le plugin.
- Plugin Moodle 0.16.1 : compatibilité Moodle 5.3 (voir son journal des modifications).

## 0.16.0 — 2026-12-11

- Désinscription Moodle : supprimer une inscription d'une formation liée à un cours Moodle retire le participant du groupe Moodle de la session et suspend son inscription au cours, sauf s'il suit une autre session active de ce cours. Rien n'est jamais supprimé dans Moodle (notes, achèvement et journaux conservés).
- Réglage du plugin Moodle (désactivé par défaut) pour suspendre aussi le compte Moodle quand il ne lui reste aucune inscription active ; il est réactivé à la prochaine inscription depuis Dolibarr. Les comptes Moodle ne sont jamais supprimés.
- Réinscrire un participant dont l'inscription Moodle était suspendue la réactive.
- Si la désinscription Moodle échoue, l'inscription n'est pas supprimée ; une confirmation permet de la supprimer dans Dolibarr uniquement.
- Le plugin Moodle `local_dolibarrsync` porte désormais le même numéro de version que le module (0.16.0, fourni avec le module), pour savoir d'un coup d'œil quelles versions vont ensemble. Il est requis pour la désinscription.

## 0.15.0 — 2026-12-11

- Préparation de la diffusion sur DoliStore : traduction anglaise (en_US), icône du module, versions minimales déclarées (Dolibarr 18, PHP 7.4), README, ChangeLog et licence dans le module, archive `module_gestionformation-x.y.z.zip`.
- QR codes d'émargement générés sur le serveur (TCPDF fourni avec Dolibarr) au lieu d'une bibliothèque chargée depuis un CDN externe.
- Scripts `scripts/*.php` utilisables en ligne de commande uniquement.
- Téléchargement du plugin Moodle en tête de la page de configuration, avec les étapes d'installation et un lien vers l'installateur de plugins Moodle.

## 0.14.0 — 2026-12-11

- Éditeur LHEO / EDOF intégré : fiches enregistrées dans Dolibarr, pré-remplies depuis la formation, ses sessions et la société ; relais vers France Compétences et l'API apprentissage.

## 0.13.0 — 2026-12-11

- Bilan pédagogique et financier (cerfa 10443) pré-rempli, avec la sous-traitance (réalisée pour un autre organisme ou confiée à un sous-traitant) et export CSV.
- Formateur des séances.
- Schéma compatible PostgreSQL.

## 0.12.0 — 2026-12-11

- Émargement signé sur smartphone (lien personnel ou QR code), signature sur l'appareil du formateur, signature du formateur, feuille d'émargement PDF.
- Vérification de la version du plugin Moodle installé.

## 0.11.0 — 2026-12-11

- Tests automatisés et intégration continue ; API Privacy du plugin Moodle.

## 0.10.0 — 2026-12-11

- Corrections d'installation, émargement public, identifiants Moodle, plafond d'emails par minute.

## 0.1.0 — 2026-09

- Première version : catalogue, sessions, séances, inscriptions, émargement, attestations, synchronisation Moodle / IOMAD.
