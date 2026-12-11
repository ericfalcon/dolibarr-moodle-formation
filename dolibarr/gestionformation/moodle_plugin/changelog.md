# Changelog — local_dolibarrsync

## 0.16.1 — 2026-12-11

Vérifié sur Moodle 4.5, 5.1, 5.2 et 5.3 (tests PHPUnit du plugin et essais de bout en bout avec Dolibarr 22, 23 et 24).

- Moodle 5.3 : la tâche d'envoi des identifiants échouait (« Comparisons of text column conditions are not allowed ») ; les comparaisons sur `user_preferences.value` passent par `sql_compare_text()`.
- Moodle 5.3 : `user_create_user()` et `user_update_user()`, dépréciées, sont remplacées par `\core\user::create_user()` et `update_user()` quand elles existent (classe `\local_dolibarrsync\compat`).
- `get_enrolment_status` et `get_company_completion_report` : `completion_info::is_enabled()` était appelée avec le cours au lieu d'une activité (avertissement PHP, exception en mode débogage sous Moodle 5.3).
- Tests compatibles PHPUnit 11 (attributs `CoversClass` / `CoversFunction`).

## 0.16.0 — 2026-12-11

- Numérotation alignée sur le module Dolibarr `gestionformation` : le plugin et le module portent toujours le même numéro de version, même si l'un des deux n'a pas changé (d'où le passage direct de 0.11.0 à 0.16.0).

- Nouvelle fonction externe `local_dolibarrsync_unenrol_user` : retire un participant du groupe de sa session et, à la demande de Dolibarr, suspend son inscription manuelle au cours. Jamais de désinscription définitive (notes, achèvement et journaux conservés). Recherche du compte par l'ID Moodle connu de Dolibarr, sinon par email. Idempotente.
- Nouveau réglage `suspendidleaccounts` (désactivé par défaut) : après une désinscription, le compte Moodle est suspendu s'il ne lui reste aucune inscription active sur la plateforme. Jamais supprimé, jamais pour un administrateur du site. Il est réactivé automatiquement par la prochaine inscription depuis Dolibarr ; un compte suspendu par un administrateur reste suspendu. Préférence utilisateur déclarée dans l'API Privacy.
- `enrol_user` : une inscription existante suspendue est réactivée (avant, Moodle mettait à jour les dates mais la laissait suspendue). Nouveau champ de retour `accountreactivated`.
- `get_platform_capabilities` annonce la fonctionnalité `unenrol`.

## 0.11.0 — 2026-12-11

- **Moodle 4.2 minimum** : les fonctions externes utilisent l'API `\core_external` (Moodle 4.2+) au lieu de `lib/externallib.php`, déprécié et refusé par Moodle 4.5 en tests.
- API Privacy (RGPD) : déclaration de la préférence utilisateur et des données transmises à Dolibarr, export des préférences.
- Tests PHPUnit (calcul du temps de connexion, `enrol_user`, tâche d'envoi des identifiants, API Privacy) et intégration continue GitHub Actions.
- Conformité à la norme de codage Moodle (en-têtes GPL, PHPDoc, longueur de ligne).

## 0.10.0 — 2026-12-11

- `enrol_user` : un compte Moodle créé lors d'une inscription reçoit désormais ses identifiants. Le compte est mis en file d'attente pour la nouvelle tâche planifiée `\local_dolibarrsync\task\send_credentials` (chaque minute), qui génère le mot de passe, l'envoie par email et impose son changement à la première connexion. Avant, le mot de passe aléatoire n'était communiqué à personne.
- Plafond d'envoi : la tâche envoie au plus `maxemailsperminute` emails par passage (25 par défaut, réglable). Les comptes au-delà attendent le passage suivant, les plus anciens d'abord.
- Nouveau réglage `sendnewuserpasswords` (activé par défaut) pour désactiver cet envoi sur les sites en SSO.
- `enrol_user` renvoie un nouveau champ `credentialsqueued`.
- `enrol_user` : les erreurs sont renvoyées sous forme structurée (`success=false` et message) au lieu d'une exception. `rollback()` relançait l'exception avant le `return`.
- `enrol_user` : la recherche du compte par email ignore la casse et se limite aux comptes locaux. Si plusieurs comptes partagent l'adresse, l'inscription est refusée avec un message explicite au lieu d'une erreur technique.

> Entrées 0.3.0 à 0.9.0 non reportées ici : voir l'historique Git.

## 0.2.0 — 2026-08-24

- `get_daily_connection_time` : temps de connexion estimé pour une journée donnée (amplitude entre premier et dernier événement de log sur le cours), utilisé pour l'affichage du temps de connexion du jour côté Dolibarr.
- `enrol_user` : correction du rôle assigné (rôle "Étudiant" explicite au lieu de `null`, qui laissait l'inscription sans rôle sur certaines configurations).
- `enrol_user` : correction du flag `groupcreated`, qui reflétait à tort la présence de l'utilisateur dans le groupe plutôt que la création réelle du groupe.
- Ajout du dossier `lang/en/` obligatoire (fallback requis par le validateur de plugin Moodle, absent en 0.1.0).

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
