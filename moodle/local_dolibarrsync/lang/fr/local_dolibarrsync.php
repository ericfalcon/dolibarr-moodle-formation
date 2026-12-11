<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Language strings for local_dolibarrsync.
 *
 * @package    local_dolibarrsync
 * @copyright  2026 Eric Falcon
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['inactivitythreshold'] = 'Seuil d\'inactivité (minutes)';
$string['inactivitythreshold_desc'] = 'Durée d\'inactivité, en minutes, au-delà de laquelle deux actions consécutives sont considérées comme appartenant à des sessions de connexion distinctes. Utilisé pour estimer le temps de connexion (émargement distanciel, suivi de progression, justification d\'heures auprès d\'un financeur). 20 minutes par défaut, ajustable selon vos critères.';
$string['manualenrolnotfound'] = 'La méthode d\'inscription manuelle n\'est pas activée sur ce cours.';
$string['maxemailsperminute'] = 'Nombre maximal d\'emails d\'identifiants par minute';
$string['maxemailsperminute_desc'] = 'Plafond d\'envoi de la tâche « Envoi des identifiants aux comptes créés depuis Dolibarr », qui tourne chaque minute. Les comptes au-delà attendent le passage suivant. À régler selon la limite de votre serveur de messagerie (25 par défaut). Si Dolibarr utilise le même compte d\'envoi, répartissez la limite entre les deux.';
$string['multipleusersemail'] = 'Plusieurs comptes Moodle utilisent l\'adresse {$a} : inscription refusée pour ne pas choisir le mauvais compte. Fusionnez ou corrigez les comptes dans Moodle, puis relancez l\'inscription.';
$string['pluginname'] = 'Synchronisation Dolibarr';
$string['privacy:metadata:dolibarr'] = 'Le plugin transmet des données à l\'instance Dolibarr de l\'organisme de formation, via le service web, pour la gestion administrative des formations (inscriptions, suivi, attestations).';
$string['privacy:metadata:dolibarr:competencyresult'] = 'Résultat agrégé des compétences du cours, utilisé pour les attestations de fin de formation.';
$string['privacy:metadata:dolibarr:completion'] = 'Statut d\'inscription et d\'achèvement du cours (progression, date d\'achèvement).';
$string['privacy:metadata:dolibarr:connectiontime'] = 'Temps de connexion estimé à partir des journaux Moodle (dates de premier et dernier accès, durée cumulée).';
$string['privacy:metadata:dolibarr:email'] = 'Adresse email du participant, qui sert de clé de correspondance entre Moodle et Dolibarr.';
$string['privacy:metadata:dolibarr:firstname'] = 'Prénom du participant.';
$string['privacy:metadata:dolibarr:lastname'] = 'Nom du participant.';
$string['privacy:metadata:preference:sendcredentials'] = 'Indique qu\'un compte créé depuis Dolibarr attend l\'envoi de ses identifiants par email. Supprimée dès l\'envoi.';
$string['privacy:metadata:preference:suspendedbysync'] = 'Indique que le compte a été suspendu par le plugin car il ne lui restait aucune inscription active après une désinscription depuis Dolibarr. Supprimée à la réactivation du compte.';
$string['sendnewuserpasswords'] = 'Envoyer les identifiants aux nouveaux comptes';
$string['sendnewuserpasswords_desc'] = 'Quand une inscription depuis Dolibarr crée un compte Moodle, la tâche planifiée « Envoi des mots de passe aux nouveaux utilisateurs » génère un mot de passe, l\'envoie par email au participant et impose son changement à la première connexion. À désactiver si vos utilisateurs se connectent par SSO (CAS, OAuth 2, LDAP…).';
$string['studentrolenotfound'] = 'Le rôle "Étudiant" (shortname student) est introuvable sur cette instance Moodle.';
$string['suspendidleaccounts'] = 'Suspendre les comptes sans inscription active';
$string['suspendidleaccounts_desc'] = 'Quand une inscription est supprimée dans Dolibarr, le participant est retiré du groupe de la session et son inscription au cours est suspendue. Avec cette option, son compte Moodle est aussi suspendu s\'il ne lui reste aucune inscription active sur la plateforme (le compte n\'est jamais supprimé). Le compte est réactivé automatiquement à sa prochaine inscription depuis Dolibarr. Les administrateurs du site et les comptes suspendus par un administrateur ne sont jamais concernés.';
$string['tasksendcredentials'] = 'Envoi des identifiants aux comptes créés depuis Dolibarr';
