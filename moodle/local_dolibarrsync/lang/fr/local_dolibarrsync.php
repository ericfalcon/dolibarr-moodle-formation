<?php
defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'Synchronisation Dolibarr';
$string['manualenrolnotfound'] = 'La méthode d\'inscription manuelle n\'est pas activée sur ce cours.';
$string['studentrolenotfound'] = 'Le rôle "Étudiant" (shortname student) est introuvable sur cette instance Moodle.';
$string['inactivitythreshold'] = 'Seuil d\'inactivité (minutes)';
$string['inactivitythreshold_desc'] = 'Durée d\'inactivité, en minutes, au-delà de laquelle deux actions consécutives sont considérées comme appartenant à des sessions de connexion distinctes. Utilisé pour estimer le temps de connexion (émargement distanciel, suivi de progression, justification d\'heures auprès d\'un financeur). 20 minutes par défaut, ajustable selon vos critères.';
$string['sendnewuserpasswords'] = 'Envoyer les identifiants aux nouveaux comptes';
$string['sendnewuserpasswords_desc'] = 'Quand une inscription depuis Dolibarr crée un compte Moodle, la tâche planifiée « Envoi des mots de passe aux nouveaux utilisateurs » génère un mot de passe, l\'envoie par email au participant et impose son changement à la première connexion. À désactiver si vos utilisateurs se connectent par SSO (CAS, OAuth 2, LDAP…).';
$string['multipleusersemail'] = 'Plusieurs comptes Moodle utilisent l\'adresse {$a} : inscription refusée pour ne pas choisir le mauvais compte. Fusionnez ou corrigez les comptes dans Moodle, puis relancez l\'inscription.';
$string['maxemailsperminute'] = 'Nombre maximal d\'emails d\'identifiants par minute';
$string['maxemailsperminute_desc'] = 'Plafond d\'envoi de la tâche « Envoi des identifiants aux comptes créés depuis Dolibarr », qui tourne chaque minute. Les comptes au-delà attendent le passage suivant. À régler selon la limite de votre serveur de messagerie (25 par défaut). Si Dolibarr utilise le même compte d\'envoi, répartissez la limite entre les deux.';
$string['tasksendcredentials'] = 'Envoi des identifiants aux comptes créés depuis Dolibarr';
