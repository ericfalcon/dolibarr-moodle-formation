<?php
/**
 * Fiche session : liste des inscriptions + formulaire d'ajout.
 *
 * Logique conditionnelle selon la modalité de la formation (cahier des
 * charges section 5.3) :
 *  - presentiel  : inscription locale uniquement, JAMAIS d'appel API Moodle
 *  - distanciel/mixte : inscription locale + appel réel local_dolibarrsync_enrol_user
 *    (création utilisateur/groupe si besoin, dates de la session)
 */

$gf_dir = __DIR__;
$gf_levels = 1;
require __DIR__ . '/inc/bootstrap.php';

dol_include_once('/gestionformation/class/formation.class.php');
dol_include_once('/gestionformation/class/formationsession.class.php');
dol_include_once('/gestionformation/class/formationinscription.class.php');
dol_include_once('/gestionformation/class/formationsessionrollover.class.php');
dol_include_once('/gestionformation/class/moodleapi.class.php');
dol_include_once('/gestionformation/class/moodleunenroller.class.php');
dol_include_once('/gestionformation/class/bpfcalculator.class.php');
require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';
require_once DOL_DOCUMENT_ROOT . '/societe/class/societe.class.php';

global $db, $langs, $user, $conf;

$langs->loadLangs(['gestionformation@gestionformation']);

if (!$user->hasRight('gestionformation', 'lire')) {
    accessforbidden();
}

$id = GETPOST('id', 'int');
$action = GETPOST('action', 'aZ09');

$session = new FormationSession($db);
if ($session->fetch($id) <= 0) {
    header('Location: list.php');
    exit;
}

$formation = new Formation($db);
$formation->fetch($session->fk_formation);

// Pré-déclaration d'un stagiaire (contact natif Dolibarr, type
// "Stagiaire" sur l'élément formation_session) — utile pour un client
// entreprise, avant même que la facture ne soit payée. Le trigger de
// paiement ira chercher cette pré-déclaration plutôt que de deviner
// une identité.
if ($action == 'addstagiaire' && $user->hasRight('gestionformation', 'creer')) {
    require_once DOL_DOCUMENT_ROOT . '/contact/class/contact.class.php';

    $stagselectedcontactid = GETPOST('stag_fk_contact', 'int');
    $stagcontactid = null;

    if (!empty($stagselectedcontactid)) {
        $stagcontactid = $stagselectedcontactid;
    } else {
        $stagemail = GETPOST('stag_email', 'alpha');
        $stagfirstname = GETPOST('stag_firstname', 'alpha');
        $staglastname = GETPOST('stag_lastname', 'alpha');

        if (!empty($stagemail)) {
            $newstagcontact = new Contact($db);
            $newstagcontact->lastname = $staglastname;
            $newstagcontact->firstname = $stagfirstname;
            $newstagcontact->email = $stagemail;
            $newstagcontact->socid = 0;
            if ($newstagcontact->create($user) > 0) {
                $stagcontactid = $newstagcontact->id;
            } else {
                setEventMessages($newstagcontact->error, $newstagcontact->errors, 'errors');
            }
        }
    }

    if (!empty($stagcontactid)) {
        $resultstag = $session->add_contact($stagcontactid, 'STAGIAIRE', 'external');
        if ($resultstag > 0) {
            setEventMessages($langs->trans('StagiairePredeclared'), null);
        } else {
            setEventMessages($session->error, $session->errors, 'errors');
        }
    }
    header('Location: session_card.php?id=' . $session->id);
    exit;
}

if ($action == 'removestagiaire' && $user->hasRight('gestionformation', 'creer') && GETPOST('linkid', 'int')) {
    $session->delete_contact(GETPOST('linkid', 'int'));
    setEventMessages($langs->trans('StagiaireRemoved'), null);
    header('Location: session_card.php?id=' . $session->id);
    exit;
}

$enrolresult = null;

// Rollover : crée une nouvelle session à partir de celle-ci, reporte les
// inscriptions non abandonnées (sélection possible), ré-inscrit sur
// Moodle si e-learning (nouveau groupe, nouvelles dates — jamais de
// réutilisation de l'ancienne inscription). La session source n'est
// JAMAIS modifiée : son historique reste intact pour la traçabilité.
if ($action == 'dorollover' && $user->hasRight('gestionformation', 'creer')) {
    $newref = GETPOST('new_ref', 'alpha');
    $newdatestart = GETPOST('new_date_debut', 'alpha') ? dol_stringtotime(GETPOST('new_date_debut', 'alpha')) : null;
    $newdateend = GETPOST('new_date_fin', 'alpha') ? dol_stringtotime(GETPOST('new_date_fin', 'alpha')) : null;
    $newgroupname = GETPOST('new_moodle_group_name', 'alpha');
    $neweffectifmax = GETPOST('new_effectif_max', 'int') ?: null;
    $keepids = GETPOST('keep', 'array');
    $keepids = is_array($keepids) ? array_map('intval', $keepids) : [];

    $newsession = new FormationSession($db);
    $newsession->fk_formation = $session->fk_formation;
    $newsession->ref = $newref;
    $newsession->date_debut_globale = $newdatestart;
    $newsession->date_fin_globale = $newdateend;
    $newsession->moodle_group_name = $formation->hasElearningComponent() ? $newgroupname : null;
    $newsession->effectif_max = $neweffectifmax;
    // Même cadre BPF que la session d'origine (sous-traitance, tiers).
    $newsession->bpf_activite = $session->bpf_activite;
    $newsession->fk_soc_donneur_ordre = $session->fk_soc_donneur_ordre;
    $newsession->fk_soc_soustraitant = $session->fk_soc_soustraitant;
    $newsession->statut = 1;

    $resultsession = $newsession->create($user);
    if ($resultsession <= 0) {
        setEventMessages($newsession->error, $newsession->errors, 'errors');
    } else {
        $moodleapi = new MoodleApi($db);
        $inscriptionobjrollover = new FormationInscription($db);
        $sourceinscriptions = $inscriptionobjrollover->fetchAllForSession($session->id);
        $reportedcount = 0;

        foreach ($sourceinscriptions as $srcinsc) {
            if ($srcinsc->statut == 'abandon' || !in_array($srcinsc->id, $keepids, true)) {
                continue;
            }

            $newinsc = new FormationInscription($db);
            $newinsc->fk_session = $newsession->id;
            $newinsc->fk_contact = $srcinsc->fk_contact;
            $newinsc->email = $srcinsc->email;
            $newinsc->firstname = $srcinsc->firstname;
            $newinsc->lastname = $srcinsc->lastname;
            $newinsc->statut = 'inscrit';
            $newinsc->bpf_activite = $srcinsc->bpf_activite;
            $newinsc->fk_soc_donneur_ordre = $srcinsc->fk_soc_donneur_ordre;
            $newinsc->bpf_type_stagiaire = $srcinsc->bpf_type_stagiaire;
            $newinsc->bpf_financement = $srcinsc->bpf_financement;

            if ($formation->hasElearningComponent() && !empty($formation->fk_moodle_course)) {
                if (empty($newsession->moodle_group_name)) {
                    $newsession->moodle_group_name = !empty($newsession->ref) ? $newsession->ref : ('Session_' . $newsession->id);
                }
                $timestart = $newsession->date_debut_globale ?: 0;
                $timeend = $newsession->date_fin_globale ?: 0;

                $rolloverenrolresult = $moodleapi->enrolUser(
                    $formation->fk_moodle_course,
                    $newinsc->email,
                    $newinsc->firstname,
                    $newinsc->lastname,
                    $newsession->moodle_group_name,
                    $timestart,
                    $timeend
                );

                if ($rolloverenrolresult !== false && !empty($rolloverenrolresult['success'])) {
                    $newinsc->fk_moodle_userid = $rolloverenrolresult['userid'];
                    if (empty($newsession->fk_moodle_group) && !empty($rolloverenrolresult['groupid'])) {
                        $newsession->fk_moodle_group = $rolloverenrolresult['groupid'];
                        $newsession->update($user);
                    }
                }
                // Échec Moodle ponctuel : l'inscription locale est quand
                // même créée (visible sans lien Moodle), pas de blocage
                // en cascade sur le reste du report.
            }

            if ($newinsc->create($user) > 0) {
                $reportedcount++;
            }
        }

        $rollovertrace = new FormationSessionRollover($db);
        $rollovertrace->fk_session_source = $session->id;
        $rollovertrace->fk_session_cible = $newsession->id;
        $rollovertrace->nb_inscriptions_reportees = $reportedcount;
        $rollovertrace->create($user);

        setEventMessages($langs->trans('RolloverDone', $reportedcount), null);
        header('Location: session_card.php?id=' . $newsession->id);
        exit;
    }
}

// Ajout d'une inscription.
if ($action == 'addinscription' && $user->hasRight('gestionformation', 'creer')) {
    // Contrôle du plafond effectif_max AVANT toute résolution de contact ou
    // appel Moodle : inutile de créer un compte/groupe Moodle pour une
    // inscription qu'on va de toute façon refuser localement.
    $identityerror = false;
    if (!empty($session->effectif_max)) {
        $sqlcount = 'SELECT COUNT(*) as nb FROM ' . MAIN_DB_PREFIX . 'formation_inscription';
        $sqlcount .= ' WHERE fk_session = ' . (int) $session->id;
        $sqlcount .= ' AND entity IN (' . getEntity('formation_inscription') . ')';
        $resqlcount = $db->query($sqlcount);
        $currentcount = 0;
        if ($resqlcount) {
            $objcount = $db->fetch_object($resqlcount);
            $currentcount = (int) $objcount->nb;
        }
        if ($currentcount >= (int) $session->effectif_max) {
            setEventMessages($langs->trans('SessionFull', $session->effectif_max), null, 'errors');
            $identityerror = true;
        }
    }

    require_once DOL_DOCUMENT_ROOT . '/contact/class/contact.class.php';

    $inscription = new FormationInscription($db);
    $inscription->fk_session = $session->id;
    $inscription->statut = 'inscrit';

    $selectedcontactid = GETPOST('fk_contact', 'int');
    $wantcreatecontact = GETPOST('create_contact', 'alpha') ? true : false;

    if (!$identityerror && !empty($selectedcontactid)) {
        // Contact Dolibarr existant, choisi via la recherche : c'est lui
        // qui fait foi pour l'identité (email/prénom/nom), pas une
        // ressaisie manuelle qui pourrait diverger de sa fiche.
        $existingcontact = new Contact($db);
        if ($existingcontact->fetch($selectedcontactid) > 0) {
            $inscription->fk_contact = $existingcontact->id;
            $inscription->email = $existingcontact->email;
            $inscription->firstname = $existingcontact->firstname;
            $inscription->lastname = $existingcontact->lastname;
        } else {
            setEventMessages($langs->trans('ErrorRecordNotFound'), null, 'errors');
            $identityerror = true;
        }
    } else {
        $inscription->email = GETPOST('email', 'alpha');
        $inscription->firstname = GETPOST('firstname', 'alpha');
        $inscription->lastname = GETPOST('lastname', 'alpha');

        if (empty($inscription->email)) {
            setEventMessages($langs->trans('EmailRequiredIfNoContact'), null, 'errors');
            $identityerror = true;
        }

        if (!$identityerror && $wantcreatecontact) {
            // Création réelle d'un contact Dolibarr (pas juste une ligne
            // locale au module) : socid=0 = contact indépendant, non
            // rattaché à une société (fonctionnalité standard Dolibarr).
            $newcontact = new Contact($db);
            $newcontact->lastname = $inscription->lastname;
            $newcontact->firstname = $inscription->firstname;
            $newcontact->email = $inscription->email;
            $newcontact->socid = 0;

            $contactresult = $newcontact->create($user);
            if ($contactresult > 0) {
                $inscription->fk_contact = $newcontact->id;
                setEventMessages($langs->trans('ContactCreated'), null);
            } else {
                // Échec de création du contact : on prévient mais on
                // n'empêche pas l'inscription de continuer sans lien.
                setEventMessages($newcontact->error, $newcontact->errors, 'warnings');
            }
        }
    }

    if (!$identityerror) {

    // Si la formation a une composante e-learning, on appelle réellement
    // l'API Moodle. Le nom de groupe est généré automatiquement à partir
    // de la référence de la session s'il n'a pas été saisi explicitement
    // (cf. aide contextuelle sur l'écran de création de session) —
    // laisser le champ vide ne doit jamais faire silencieusement retomber
    // en mode local uniquement.
    if ($formation->hasElearningComponent() && !empty($formation->fk_moodle_course)) {
        if (empty($session->moodle_group_name)) {
            $session->moodle_group_name = !empty($session->ref) ? $session->ref : ('Session_' . $session->id);
        }

        $timestart = $session->date_debut_globale ? $session->date_debut_globale : 0;
        $timeend = $session->date_fin_globale ? $session->date_fin_globale : 0;

        $moodleapi = new MoodleApi($db);
        $enrolresult = $moodleapi->enrolUser(
            $formation->fk_moodle_course,
            $inscription->email,
            $inscription->firstname,
            $inscription->lastname,
            $session->moodle_group_name,
            $timestart,
            $timeend
        );

        if ($enrolresult === false) {
            setEventMessages($moodleapi->error, null, 'errors');
        } elseif (empty($enrolresult['success'])) {
            setEventMessages($enrolresult['message'], null, 'errors');
        } else {
            $inscription->fk_moodle_userid = $enrolresult['userid'];

            // Compte Moodle créé à cette occasion : indiquer clairement si
            // le participant recevra ses identifiants (envoi par la tâche
            // planifiée Moodle) ou s'il faut les lui communiquer autrement
            // (réglage désactivé côté Moodle, ex. SSO, ou plugin < 0.10.0).
            // Compte Moodle suspendu par le plugin faute d'inscription
            // active (réglage du plugin) : réactivé par cette inscription.
            if (!empty($enrolresult['accountreactivated'])) {
                setEventMessages($langs->trans('MoodleAccountReactivated', $inscription->email), null);
            }
            if (!empty($enrolresult['usercreated'])) {
                if (!empty($enrolresult['credentialsqueued'])) {
                    setEventMessages($langs->trans('MoodleAccountCreatedCredentialsSent', $inscription->email), null);
                } else {
                    setEventMessages($langs->trans('MoodleAccountCreatedNoCredentials', $inscription->email), null, 'warnings');
                }
            }

            // Persiste le nom de groupe (auto-généré ou non) et l'ID du
            // groupe Moodle sur la session, pour les inscriptions suivantes.
            if (empty($session->fk_moodle_group) && !empty($enrolresult['groupid'])) {
                $session->fk_moodle_group = $enrolresult['groupid'];
            }
            $session->update($user);
        }
    }

    // L'inscription locale est créée dans tous les cas (présentiel compris),
    // sauf si un appel Moodle attendu a explicitement échoué.
    if ($enrolresult === null || !empty($enrolresult['success'])) {
        $result = $inscription->create($user);
        if ($result > 0) {
            setEventMessages($langs->trans('InscriptionCreated'), null);
            header('Location: session_card.php?id=' . $session->id);
            exit;
        } else {
            setEventMessages($inscription->error, $inscription->errors, 'errors');
        }
    }
    } // fin if (!$identityerror)
}

// Données BPF d'une inscription (ajustement de la sous-traitance de la
// session, type de stagiaire, financement, montant, heures).
if ($action == 'savebpf' && $user->hasRight('gestionformation', 'creer') && GETPOST('iid', 'int')) {
    $inscbpf = new FormationInscription($db);
    if ($inscbpf->fetch(GETPOST('iid', 'int')) > 0 && (int) $inscbpf->fk_session === (int) $session->id) {
        $activite = GETPOST('bpf_activite', 'aZ09');
        $inscbpf->bpf_activite = in_array($activite, BpfCalculator::ACTIVITES, true) ? $activite : null;
        $effective = $inscbpf->bpf_activite ?: ($session->bpf_activite ?: BpfCalculator::ACTIVITE_PROPRE);
        $inscbpf->fk_soc_donneur_ordre = $inscbpf->bpf_activite === BpfCalculator::ACTIVITE_RECUE && GETPOST('fk_soc_donneur_ordre', 'int') > 0
            ? GETPOST('fk_soc_donneur_ordre', 'int') : null;
        $type = GETPOST('bpf_type_stagiaire', 'aZ09');
        $inscbpf->bpf_type_stagiaire = in_array($type, BpfCalculator::TYPES_STAGIAIRE, true) ? $type : null;
        $financement = GETPOST('bpf_financement', 'aZ09');
        $inscbpf->bpf_financement = $effective !== BpfCalculator::ACTIVITE_RECUE && isset(BpfCalculator::FINANCEMENTS[$financement]) ? $financement : null;
        $montant = price2num(GETPOST('montant_ht', 'alphanohtml'));
        $inscbpf->montant_ht = $montant !== '' ? (float) $montant : null;
        $heures = price2num(GETPOST('heures_realisees', 'alphanohtml'));
        $inscbpf->heures_realisees = $heures !== '' ? (float) $heures : null;
        if ($inscbpf->update($user) > 0) {
            setEventMessages($langs->trans('BpfInscriptionSaved'), null);
        } else {
            setEventMessages($inscbpf->error, $inscbpf->errors, 'errors');
        }
    }
    header('Location: ' . $_SERVER['PHP_SELF'] . '?id=' . $session->id);
    exit;
}

// Suppression d'une inscription : bloquée si un émargement existe
// (preuve jamais perdue). Pour une formation liée à un cours Moodle et un
// participant inscrit dans Moodle, la désinscription Moodle est faite
// d'abord (retrait du groupe de la session, suspension de l'inscription
// au cours s'il ne suit aucune autre session de ce cours) ; si elle
// échoue, rien n'est supprimé, pour ne jamais laisser un accès Moodle
// actif sans inscription Dolibarr. L'utilisateur peut alors confirmer
// une suppression dans Dolibarr seul (action confirm_deletelocal :
// plugin Moodle pas encore à jour, plateforme injoignable…).
$forcelocal = $action == 'confirm_deletelocal' && GETPOST('confirm', 'alpha') == 'yes';
if (($action == 'deleteinscription' || $forcelocal) && $user->hasRight('gestionformation', 'creer') && GETPOST('iid', 'int')) {
    $inscriptiontodelete = new FormationInscription($db);
    if ($inscriptiontodelete->fetch(GETPOST('iid', 'int')) > 0 && (int) $inscriptiontodelete->fk_session === (int) $session->id) {
        $sqlcheck = 'SELECT COUNT(*) as nb FROM ' . MAIN_DB_PREFIX . 'formation_emargement WHERE fk_inscription = ' . (int) $inscriptiontodelete->id;
        $resqlcheck = $db->query($sqlcheck);
        $nbemargements = $resqlcheck ? (int) $db->fetch_object($resqlcheck)->nb : 0;

        if ($nbemargements > 0) {
            setEventMessages($langs->trans('CannotDeleteInscriptionHasEmargements', $nbemargements), null, 'errors');
        } else {
            $moodlemessages = [];
            $candelete = true;
            $inmoodle = $formation->hasElearningComponent() && !empty($formation->fk_moodle_course) && !empty($inscriptiontodelete->fk_moodle_userid);

            if ($inmoodle && !$forcelocal) {
                $unenrol = MoodleUnenroller::unenrol($db, new MoodleApi($db), $inscriptiontodelete, $session, (int) $formation->fk_moodle_course);
                if ($unenrol['success']) {
                    if ($unenrol['groupremoved']) {
                        $moodlemessages[] = $langs->trans('MoodleUnenrolGroupRemoved', $unenrol['groupname']);
                    }
                    if ($unenrol['suspended']) {
                        $moodlemessages[] = $langs->trans('MoodleUnenrolSuspended');
                    } elseif (!$unenrol['suspend']) {
                        $moodlemessages[] = $langs->trans('MoodleUnenrolKeptActive');
                    }
                    if ($unenrol['accountsuspended']) {
                        $moodlemessages[] = $langs->trans('MoodleUnenrolAccountSuspended');
                    }
                } else {
                    $candelete = false;
                    $errors = [$langs->trans('MoodleUnenrolFailed', $unenrol['error'])];
                    if ($unenrol['outdated']) {
                        $errors[] = $langs->trans('MoodleUnenrolOutdatedPlugin');
                    }
                    setEventMessages(null, $errors, 'errors');
                    header('Location: session_card.php?id=' . $session->id . '&action=askdeletelocal&iid=' . $inscriptiontodelete->id . '&token=' . newToken());
                    exit;
                }
            }

            if ($candelete) {
                $result = $inscriptiontodelete->delete($user);
                if ($result > 0) {
                    if ($inmoodle && $forcelocal) {
                        setEventMessages($langs->trans('InscriptionDeletedLocalOnly'), null, 'warnings');
                    } else {
                        setEventMessages($langs->trans('InscriptionDeleted'), $moodlemessages);
                    }
                } else {
                    setEventMessages($inscriptiontodelete->error, $inscriptiontodelete->errors, 'errors');
                }
            }
        }
    }
    header('Location: session_card.php?id=' . $session->id);
    exit;
}

llxHeader('', $langs->trans('Session'));

gestionformation_breadcrumb([
    ['label' => $langs->trans('Formations'), 'url' => gestionformation_url('list.php')],
    ['label' => $formation->ref, 'url' => gestionformation_url('card.php') . '?id=' . $formation->id],
    ['label' => $langs->trans('Sessions'), 'url' => gestionformation_url('session.php') . '?id=' . $formation->id],
    ['label' => $session->ref, 'url' => null],
]);

$titleactions = '<a class="butAction" href="seance.php?id=' . $session->id . '">' . $langs->trans('Seances') . '</a>';
$titleactions .= ' <a class="butAction" href="emargement_pdf.php?session=' . $session->id . '" target="_blank" rel="noopener">' . $langs->trans('EmargementPdfSessionButton') . '</a>';
if ($formation->hasElearningComponent() && !empty($formation->fk_moodle_course)) {
    $titleactions .= ' <a class="butAction" href="progression.php?id=' . $session->id . '">' . $langs->trans('ProgressTracking') . '</a>';
}
if ($user->hasRight('gestionformation', 'creer')) {
    $titleactions .= ' <a class="butAction" href="#" onclick="document.getElementById(\'rolloverform\').style.display=\'block\'; window.scrollTo(0, document.body.scrollHeight); return false;">' . $langs->trans('Rollover') . '</a>';
}
print load_fiche_titre($session->ref . ' — ' . $formation->label, $titleactions, 'generic');

// Désinscription Moodle en échec : proposer la suppression dans Dolibarr seul.
if ($action == 'askdeletelocal' && $user->hasRight('gestionformation', 'creer') && GETPOST('iid', 'int')) {
    $formconfirm = new Form($db);
    print $formconfirm->formconfirm(
        $_SERVER['PHP_SELF'] . '?id=' . $session->id . '&iid=' . GETPOST('iid', 'int'),
        $langs->trans('DeleteInscriptionLocalOnly'),
        $langs->trans('ConfirmDeleteInscriptionLocalOnly'),
        'confirm_deletelocal',
        '',
        'no',
        1
    );
}

print '<table class="border centpercent">';
print '<tr><td class="titlefield">' . $langs->trans('Formation') . '</td><td><a href="card.php?id=' . $formation->id . '">' . dol_escape_htmltag($formation->ref) . ' — ' . dol_escape_htmltag($formation->label) . '</a></td></tr>';
print '<tr><td>' . $langs->trans('DateStart') . '</td><td>' . ($session->date_debut_globale ? dol_print_date($session->date_debut_globale, 'day') : '') . '</td></tr>';
print '<tr><td>' . $langs->trans('DateEnd') . '</td><td>' . ($session->date_fin_globale ? dol_print_date($session->date_fin_globale, 'day') : '') . '</td></tr>';
if ($formation->hasElearningComponent()) {
    print '<tr><td>' . $langs->trans('GroupName') . '</td><td>' . dol_escape_htmltag($session->moodle_group_name) . '</td></tr>';
}
$sessionactivite = $session->bpf_activite ?: BpfCalculator::ACTIVITE_PROPRE;
print '<tr><td>' . $langs->trans('BpfActivite') . '</td><td>' . $langs->trans('BpfActivite_' . $sessionactivite);
$bpfsocid = $sessionactivite === BpfCalculator::ACTIVITE_RECUE ? $session->fk_soc_donneur_ordre : ($sessionactivite === BpfCalculator::ACTIVITE_DONNEE ? $session->fk_soc_soustraitant : null);
if ($bpfsocid) {
    $bpfsoc = new Societe($db);
    if ($bpfsoc->fetch($bpfsocid) > 0) {
        print ' — ' . $bpfsoc->getNomUrl(1);
    }
}
if ($sessionactivite === BpfCalculator::ACTIVITE_DONNEE && $session->montant_soustraitance_ht !== null && $session->montant_soustraitance_ht !== '') {
    print ' — ' . price($session->montant_soustraitance_ht) . ' ' . $langs->trans('HT');
}
print ' <a href="session.php?id=' . $formation->id . '&action=edit&sid=' . $session->id . '">' . img_edit() . '</a></td></tr>';
print '</table>';

// Liste des inscriptions.
print '<br><h3>' . $langs->trans('Inscriptions') . '</h3>';

$inscriptionobj = new FormationInscription($db);
$inscriptions = $inscriptionobj->fetchAllForSession($session->id);

print '<div class="div-table-responsive">';
print '<table class="liste centpercent">';
print '<tr class="liste_titre">';
print '<td>' . $langs->trans('Lastname') . '</td>';
print '<td>' . $langs->trans('Firstname') . '</td>';
print '<td>Email</td>';
print '<td>' . $langs->trans('Status') . '</td>';
print '<td class="right">Moodle</td>';
print '<td>' . $langs->trans('Bpf') . '</td>';
print '<td class="right"></td>';
print '</tr>';

if (empty($inscriptions)) {
    print '<tr><td colspan="7" class="opacitymedium">' . $langs->trans('NoRecordFound') . '</td></tr>';
}

foreach ($inscriptions as $insc) {
    print '<tr class="oddeven">';
    print '<td>' . dol_escape_htmltag($insc->lastname) . '</td>';
    print '<td>' . dol_escape_htmltag($insc->firstname) . '</td>';
    print '<td>' . dol_escape_htmltag($insc->email) . '</td>';
    print '<td>' . $langs->trans('Statut' . ucfirst($insc->statut)) . '</td>';
    print '<td class="right">' . ($insc->fk_moodle_userid ? 'userid=' . (int) $insc->fk_moodle_userid : '<span class="opacitymedium">—</span>') . '</td>';

    // Résumé BPF : ce qui diffère de la session est mis en évidence.
    $bpfparts = [];
    if ($insc->bpf_activite) {
        $bpfparts[] = '<strong>' . $langs->trans('BpfActivite_' . $insc->bpf_activite) . '</strong>';
    }
    if ($insc->bpf_financement) {
        $bpfparts[] = $langs->trans('BpfFinancement_' . $insc->bpf_financement);
    }
    if ($insc->montant_ht !== null && $insc->montant_ht !== '') {
        $bpfparts[] = price($insc->montant_ht) . ' ' . $langs->trans('HT');
    }
    if ($insc->heures_realisees !== null && $insc->heures_realisees !== '') {
        $bpfparts[] = price2num($insc->heures_realisees) . ' h';
    }
    print '<td>' . ($bpfparts ? implode(' · ', $bpfparts) : '<span class="opacitymedium">' . $langs->trans('BpfNotSet') . '</span>');
    if ($user->hasRight('gestionformation', 'creer')) {
        print ' <a href="' . $_SERVER['PHP_SELF'] . '?id=' . $session->id . '&action=editbpf&iid=' . $insc->id . '&token=' . newToken() . '#bpfform">' . img_edit() . '</a>';
    }
    print '</td>';
    print '<td class="right">';
    print '<a class="button smallpaddingimp" href="attestation.php?type=entree&iid=' . $insc->id . '" target="_blank">' . $langs->trans('AttestationEntree') . '</a> ';
    print '<a class="button smallpaddingimp" href="attestation.php?type=fin&iid=' . $insc->id . '" target="_blank">' . $langs->trans('AttestationFin') . '</a> ';
    print '<a class="button smallpaddingimp button-cancel" href="' . $_SERVER['PHP_SELF'] . '?id=' . $session->id . '&action=deleteinscription&iid=' . $insc->id . '&token=' . newToken() . '" onclick="return confirm(\'' . dol_escape_js($langs->trans('ConfirmDeleteInscription')) . '\');">' . $langs->trans('Delete') . '</a></td>';
    print '</tr>';
}

print '</table>';
print '</div>';

// Formulaire BPF d'une inscription.
if ($action == 'editbpf' && $user->hasRight('gestionformation', 'creer')) {
    $inscedit = null;
    foreach ($inscriptions as $candidate) {
        if ((int) $candidate->id === (int) GETPOST('iid', 'int')) {
            $inscedit = $candidate;
        }
    }
    if ($inscedit) {
        $form = new Form($db);
        print '<br><h3 id="bpfform">' . $langs->trans('BpfInscriptionTitle', dol_escape_htmltag(trim($inscedit->firstname . ' ' . $inscedit->lastname))) . '</h3>';
        print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '?id=' . $session->id . '">';
        print '<input type="hidden" name="token" value="' . newToken() . '">';
        print '<input type="hidden" name="action" value="savebpf">';
        print '<input type="hidden" name="iid" value="' . (int) $inscedit->id . '">';
        print '<table class="border centpercent">';

        print '<tr><td class="titlefield">' . $langs->trans('BpfActivite') . '</td><td><select name="bpf_activite" id="insc_bpf_activite">';
        print '<option value="">' . $langs->trans('BpfSameAsSession', $langs->transnoentitiesnoconv('BpfActivite_' . $sessionactivite)) . '</option>';
        foreach (BpfCalculator::ACTIVITES as $code) {
            print '<option value="' . $code . '"' . ($inscedit->bpf_activite === $code ? ' selected' : '') . '>' . $langs->trans('BpfActivite_' . $code) . '</option>';
        }
        print '</select></td></tr>';
        print '<tr id="insc_bpf_donneur"><td>' . $langs->trans('BpfDonneurOrdre') . '</td><td>' . $form->select_company($inscedit->fk_soc_donneur_ordre, 'fk_soc_donneur_ordre', '', 1) . '</td></tr>';

        print '<tr><td>' . $langs->trans('BpfTypeStagiaire') . '</td><td><select name="bpf_type_stagiaire">';
        print '<option value="">' . $langs->trans('BpfTypeStagiaireAuto') . '</option>';
        foreach (BpfCalculator::TYPES_STAGIAIRE as $code) {
            print '<option value="' . $code . '"' . ($inscedit->bpf_type_stagiaire === $code ? ' selected' : '') . '>' . $langs->trans('BpfTypeStagiaire_' . $code) . '</option>';
        }
        print '</select></td></tr>';

        print '<tr id="insc_bpf_financement"><td>' . $langs->trans('BpfFinancement') . '</td><td><select name="bpf_financement">';
        print '<option value="">&nbsp;</option>';
        foreach (array_keys(BpfCalculator::FINANCEMENTS) as $code) {
            if ($code === 'organisme_formation') {
                continue; // automatique pour la sous-traitance reçue
            }
            print '<option value="' . $code . '"' . ($inscedit->bpf_financement === $code ? ' selected' : '') . '>' . $langs->trans('BpfFinancement_' . $code) . '</option>';
        }
        print '</select></td></tr>';

        print '<tr><td>' . $langs->trans('BpfMontantHt') . '</td><td><input type="text" name="montant_ht" class="width100" value="'
            . ($inscedit->montant_ht !== null && $inscedit->montant_ht !== '' ? price2num($inscedit->montant_ht) : '') . '"> ' . $langs->trans('HT')
            . ' <span class="opacitymedium">' . $langs->trans('BpfMontantHtHelp') . '</span></td></tr>';
        print '<tr><td>' . $langs->trans('HeuresRealisees') . '</td><td><input type="number" step="0.25" min="0" name="heures_realisees" class="width75" value="'
            . ($inscedit->heures_realisees !== null && $inscedit->heures_realisees !== '' ? (float) $inscedit->heures_realisees : '') . '"> '
            . '<span class="opacitymedium">' . $langs->trans('HeuresRealiseesHelp') . '</span></td></tr>';
        print '</table>';
        print '<div class="center"><br><input type="submit" class="button button-save" value="' . $langs->trans('Save') . '"> ';
        print '<a class="button button-cancel" href="' . $_SERVER['PHP_SELF'] . '?id=' . $session->id . '">' . $langs->trans('Cancel') . '</a></div>';
        print '</form>';
        print '<script>
        (function () {
            var sel = document.getElementById("insc_bpf_activite");
            var sessionActivite = ' . json_encode($sessionactivite) . ';
            function sync() {
                var a = sel.value || sessionActivite;
                document.getElementById("insc_bpf_donneur").style.display = sel.value === "soustraitance_recue" ? "" : "none";
                document.getElementById("insc_bpf_financement").style.display = a === "soustraitance_recue" ? "none" : "";
            }
            sel.addEventListener("change", sync);
            sync();
        })();
        </script>';
    }
}

// Formulaire d'ajout.
if ($user->hasRight('gestionformation', 'creer')) {
    print '<br><h3>' . $langs->trans('AddInscription') . '</h3>';

    if ($formation->hasElearningComponent() && !empty($formation->fk_moodle_course)) {
        print '<p class="opacitymedium">' . $langs->trans('WillCallMoodleApi') . '</p>';
    } else {
        print '<p class="opacitymedium">' . $langs->trans('LocalOnlyNoMoodleCall') . '</p>';
    }

    // Recherche d'un contact Dolibarr existant (nom, prénom ou email).
    // Simple aller-retour GET, sans JS : pas de dépendance à un widget
    // ajax pour rester robuste sur toutes les versions de Dolibarr.
    $contactsearch = GETPOST('contact_search', 'alpha');
    $contactresults = [];
    if (!empty($contactsearch)) {
        $sql = 'SELECT rowid, firstname, lastname, email FROM ' . MAIN_DB_PREFIX . 'socpeople';
        $sql .= " WHERE (lastname LIKE '%" . $db->escape($contactsearch) . "%'";
        $sql .= " OR firstname LIKE '%" . $db->escape($contactsearch) . "%'";
        $sql .= " OR email LIKE '%" . $db->escape($contactsearch) . "%')";
        $sql .= ' AND entity IN (' . getEntity('contact') . ')';
        $sql .= ' ORDER BY lastname ASC LIMIT 20';
        $resql = $db->query($sql);
        if ($resql) {
            while ($obj = $db->fetch_object($resql)) {
                $contactresults[$obj->rowid] = trim($obj->lastname . ' ' . $obj->firstname) . ($obj->email ? ' (' . $obj->email . ')' : '');
            }
        }
    }

    print '<form method="GET" action="' . $_SERVER['PHP_SELF'] . '" style="margin-bottom: 10px;">';
    print '<input type="hidden" name="id" value="' . $session->id . '">';
    print '<input type="text" name="contact_search" placeholder="' . $langs->trans('SearchContact') . '" value="' . dol_escape_htmltag($contactsearch) . '">';
    print ' <input type="submit" class="button smallpaddingimp" value="' . $langs->trans('Search') . '">';
    print '</form>';

    print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '?id=' . $session->id . '">';
    print '<input type="hidden" name="token" value="' . newToken() . '">';
    print '<input type="hidden" name="action" value="addinscription">';

    print '<table class="border centpercent">';

    if (!empty($contactresults)) {
        print '<tr><td class="titlefield">' . $langs->trans('ExistingContact') . '</td><td>';
        print '<select name="fk_contact">';
        print '<option value="">-- ' . $langs->trans('NewContact') . ' --</option>';
        foreach ($contactresults as $cid => $clabel) {
            print '<option value="' . $cid . '">' . dol_escape_htmltag($clabel) . '</option>';
        }
        print '</select>';
        print '</td></tr>';
        print '<tr><td colspan="2" class="opacitymedium">' . $langs->trans('OrFillManually') . '</td></tr>';
    }

    print '<tr><td class="titlefield">Email</td><td><input type="email" name="email" class="minwidth300"></td></tr>';
    print '<tr><td>' . $langs->trans('Firstname') . '</td><td><input type="text" name="firstname"></td></tr>';
    print '<tr><td>' . $langs->trans('Lastname') . '</td><td><input type="text" name="lastname"></td></tr>';
    print '<tr><td>' . $langs->trans('CreateDolibarrContact') . '</td><td><input type="checkbox" name="create_contact" value="1"> <span class="opacitymedium">' . $langs->trans('CreateDolibarrContactHelp') . '</span></td></tr>';
    print '</table>';

    print '<div class="center"><br><input type="submit" class="button button-save" value="' . $langs->trans('AddInscription') . '"></div>';
    print '</form>';
}

// Stagiaires prédéclarés (contacts natifs, type Stagiaire sur cette
// session) — pour un client entreprise, avant paiement de la facture.
if ($user->hasRight('gestionformation', 'creer')) {
    $stagsearch = GETPOST('stag_search', 'alpha');
    $stagresults = [];
    if (!empty($stagsearch)) {
        $sql = 'SELECT rowid, firstname, lastname, email FROM ' . MAIN_DB_PREFIX . 'socpeople';
        $sql .= " WHERE (lastname LIKE '%" . $db->escape($stagsearch) . "%'";
        $sql .= " OR firstname LIKE '%" . $db->escape($stagsearch) . "%'";
        $sql .= " OR email LIKE '%" . $db->escape($stagsearch) . "%')";
        $sql .= ' AND entity IN (' . getEntity('contact') . ')';
        $sql .= ' ORDER BY lastname ASC LIMIT 20';
        $resqlstag = $db->query($sql);
        if ($resqlstag) {
            while ($objstag = $db->fetch_object($resqlstag)) {
                $stagresults[$objstag->rowid] = trim($objstag->lastname . ' ' . $objstag->firstname) . ($objstag->email ? ' (' . $objstag->email . ')' : '');
            }
        }
    }

    print '<br><div style="padding: 15px; background: #f8f8f8; border-radius: 6px;">';
    print '<h3>' . $langs->trans('PredeclaredStagiaires') . '</h3>';
    print '<p class="opacitymedium">' . $langs->trans('PredeclaredStagiairesHelp') . '</p>';

    $currentstagiaires = $session->liste_contact(-1, 'external', 0, 'STAGIAIRE');
    if (is_array($currentstagiaires) && !empty($currentstagiaires)) {
        print '<table class="noborder centpercent" style="margin-bottom: 10px;">';
        foreach ($currentstagiaires as $cs) {
            print '<tr><td>' . dol_escape_htmltag(trim(($cs['lastname'] ?? '') . ' ' . ($cs['firstname'] ?? ''))) . '</td>';
            print '<td>' . dol_escape_htmltag($cs['email'] ?? '') . '</td>';
            print '<td class="right"><a class="button smallpaddingimp button-cancel" href="session_card.php?id=' . $session->id . '&action=removestagiaire&linkid=' . (int) $cs['rowid'] . '&token=' . newToken() . '">' . $langs->trans('Remove') . '</a></td></tr>';
        }
        print '</table>';
    } else {
        print '<p class="opacitymedium">' . $langs->trans('NoStagiairePredeclared') . '</p>';
    }

    print '<form method="GET" action="' . $_SERVER['PHP_SELF'] . '" style="margin-bottom: 10px;">';
    print '<input type="hidden" name="id" value="' . $session->id . '">';
    print '<input type="text" name="stag_search" value="' . dol_escape_htmltag($stagsearch) . '" placeholder="' . $langs->trans('SearchContact') . '">';
    print ' <input type="submit" class="button smallpaddingimp" value="' . $langs->trans('Search') . '">';
    print '</form>';

    print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '?id=' . $session->id . '">';
    print '<input type="hidden" name="token" value="' . newToken() . '">';
    print '<input type="hidden" name="action" value="addstagiaire">';

    if (!empty($stagresults)) {
        print '<select name="stag_fk_contact">';
        print '<option value="">-- ' . $langs->trans('NewContact') . ' --</option>';
        foreach ($stagresults as $cid => $clabel) {
            print '<option value="' . $cid . '">' . dol_escape_htmltag($clabel) . '</option>';
        }
        print '</select> ';
        print '<span class="opacitymedium">' . $langs->trans('OrFillManually') . '</span><br><br>';
    }

    print '<input type="email" name="stag_email" placeholder="Email" class="minwidth200"> ';
    print '<input type="text" name="stag_firstname" placeholder="' . $langs->trans('Firstname') . '" class="minwidth150"> ';
    print '<input type="text" name="stag_lastname" placeholder="' . $langs->trans('Lastname') . '" class="minwidth150"> ';
    print '<input type="submit" class="button smallpaddingimp" value="' . $langs->trans('PredeclareStagiaire') . '">';
    print '</form>';
    print '</div>';
}

// Formulaire de rollover, caché par défaut (révélé par le bouton du titre).
if ($user->hasRight('gestionformation', 'creer')) {
    $rolloverinscriptionobj = new FormationInscription($db);
    $rolloverinscriptions = $rolloverinscriptionobj->fetchAllForSession($session->id);

    print '<div id="rolloverform" style="display:none; margin-top: 30px; padding: 15px; background: #f8f8f8; border-radius: 6px;">';
    print '<h3>' . $langs->trans('Rollover') . '</h3>';
    print '<p class="opacitymedium">' . $langs->trans('RolloverHelp') . '</p>';

    print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '?id=' . $session->id . '">';
    print '<input type="hidden" name="token" value="' . newToken() . '">';
    print '<input type="hidden" name="action" value="dorollover">';

    print '<table class="border centpercent">';
    print '<tr><td class="fieldrequired titlefield">' . $langs->trans('Ref') . '</td><td><input type="text" name="new_ref" required></td></tr>';
    print '<tr><td>' . $langs->trans('DateStart') . '</td><td><input type="date" name="new_date_debut"></td></tr>';
    print '<tr><td>' . $langs->trans('DateEnd') . '</td><td><input type="date" name="new_date_fin"></td></tr>';
    if ($formation->hasElearningComponent()) {
        print '<tr><td>' . $langs->trans('GroupName') . ' <span class="opacitymedium">(' . $langs->trans('MoodleGroupHelp') . ')</span></td><td><input type="text" name="new_moodle_group_name"></td></tr>';
    }
    print '<tr><td>' . $langs->trans('MaxAttendees') . '</td><td><input type="number" name="new_effectif_max" value="' . (int) $session->effectif_max . '"></td></tr>';
    print '</table>';

    if (!empty($rolloverinscriptions)) {
        print '<p style="margin-top: 15px;"><strong>' . $langs->trans('RolloverKeepWho') . '</strong></p>';
        print '<label><input type="checkbox" id="rollover_toggle_all" checked onclick="document.querySelectorAll(\'.rollover-keep-cb\').forEach(function(cb){cb.checked=this.checked;}.bind(this));"> ' . $langs->trans('All') . '</label>';
        print '<table class="noborder centpercent" style="margin-top: 5px;">';
        foreach ($rolloverinscriptions as $ri) {
            if ($ri->statut == 'abandon') {
                continue; // jamais reporté, pas d'intérêt à l'afficher comme choix
            }
            print '<tr><td style="width:30px;"><input type="checkbox" class="rollover-keep-cb" name="keep[]" value="' . $ri->id . '" checked></td>';
            print '<td>' . dol_escape_htmltag($ri->lastname) . ' ' . dol_escape_htmltag($ri->firstname) . ' <span class="opacitymedium">(' . dol_escape_htmltag($ri->email) . ')</span></td></tr>';
        }
        print '</table>';
    }

    print '<div class="center"><br><input type="submit" class="button button-save" value="' . $langs->trans('RolloverConfirm') . '"></div>';
    print '</form>';
    print '</div>';
}

llxFooter();
$db->close();
