<?php
/**
 * Feuille d'émargement d'une séance.
 *
 * Présentiel : le formateur coche les présents, horodatage serveur au
 * moment de l'enregistrement (methode='manuel_formateur'). Pas de QR
 * code individuel dans cette première version — prévu en itération
 * suivante (cahier des charges section 5.4/8).
 *
 * Distanciel synchrone : bouton "Rafraîchir depuis Moodle" qui déduit
 * la présence des logs de connexion réels via get_enrolment_status,
 * sans aucune saisie manuelle (methode='distanciel_log').
 */

$gf_dir = __DIR__;
$gf_levels = 1;
require __DIR__ . '/inc/bootstrap.php';

dol_include_once('/gestionformation/class/formation.class.php');
dol_include_once('/gestionformation/class/formationsession.class.php');
dol_include_once('/gestionformation/class/formationseance.class.php');
dol_include_once('/gestionformation/class/formationinscription.class.php');
dol_include_once('/gestionformation/class/formationemargement.class.php');
dol_include_once('/gestionformation/class/moodleapi.class.php');

global $db, $langs, $user, $conf;

$langs->loadLangs(['gestionformation@gestionformation']);

if (!$user->hasRight('gestionformation', 'lire')) {
    accessforbidden();
}

$id = GETPOST('id', 'int');
$action = GETPOST('action', 'aZ09');

$seance = new FormationSeance($db);
if ($seance->fetch($id) <= 0) {
    header('Location: list.php');
    exit;
}

$session = new FormationSession($db);
$session->fetch($seance->fk_session);

$formation = new Formation($db);
$formation->fetch($session->fk_formation);

$inscriptionobj = new FormationInscription($db);
$inscriptions = $inscriptionobj->fetchAllForSession($session->id);

// Envoi par email des liens self-service (un ou plusieurs participants),
// pour les séances présentielles uniquement. N'envoie jamais à quelqu'un
// déjà émargé. Chaque échec d'envoi individuel est signalé mais
// n'empêche pas les envois suivants.
if ($action == 'sendlinks' && $user->hasRight('gestionformation', 'creer') && $seance->type_seance != 'distanciel_synchrone') {
    require_once DOL_DOCUMENT_ROOT . '/core/class/CMailFile.class.php';

    $existingemargementsforsend = (new FormationEmargement($db))->fetchAllForSeance($seance->id);
    $sendids = GETPOST('send', 'array');
    $sendids = is_array($sendids) ? array_map('intval', $sendids) : [];
    $baseurlforsend = gestionformation_url('emargement_public.php', true);

    $sentcount = 0;
    $failcount = 0;

    // Plafond d'emails par minute (cf. FormationMailThrottle) : la page
    // patiente au plus GF_SENDLINKS_MAX_WAIT secondes au total pour que
    // des places se libèrent, puis s'arrête et liste les participants
    // non servis (à resélectionner une minute plus tard). Jamais de
    // double envoi : seuls les participants restants sont listés.
    dol_include_once('/gestionformation/class/mailthrottle.class.php');
    $throttle = new FormationMailThrottle($db);
    $sendlinksdeadline = time() + 50; // sous les délais usuels d'un serveur web
    $notsentnames = [];

    foreach ($inscriptions as $sendinsc) {
        if (!in_array($sendinsc->id, $sendids, true) || isset($existingemargementsforsend[$sendinsc->id])) {
            continue;
        }
        if (empty($sendinsc->email)) {
            continue;
        }

        if (!empty($notsentnames) || !$throttle->acquire(max(0, $sendlinksdeadline - time()), 'emargement')) {
            $notsentnames[] = trim($sendinsc->firstname . ' ' . $sendinsc->lastname) ?: $sendinsc->email;
            continue;
        }

        $tokenvalue = $sendinsc->getOrCreateToken($user);
        $selflink = $baseurlforsend . '?seance=' . $seance->id . '&token=' . urlencode($tokenvalue);

        $horaire = trim(($seance->heure_debut ?: '') . ($seance->heure_fin ? ' - ' . $seance->heure_fin : ''));
        $subject = $langs->trans('EmargementEmailSubject', $formation->label);
        $body = $langs->trans('EmargementEmailBody',
            dol_escape_htmltag($sendinsc->firstname),
            dol_escape_htmltag($formation->label),
            dol_print_date($seance->date_seance, 'day'),
            dol_escape_htmltag($horaire),
            dol_escape_htmltag($seance->lieu ?: '')
        );
        $body .= '<br><br><a href="' . $selflink . '">' . $selflink . '</a>';

        $mail = new CMailFile($subject, $sendinsc->email, getDolGlobalString('MAIN_MAIL_EMAIL_FROM'), $body, [], [], [], '', '', 0, 1);
        $result = $mail->sendfile();

        if ($result) {
            $sentcount++;
        } else {
            $failcount++;
            dol_syslog('gestionformation emargement.php: échec envoi email à ' . $sendinsc->email . ' — ' . $mail->error, LOG_WARNING);
        }
    }

    if ($sentcount > 0) {
        setEventMessages($langs->trans('EmargementEmailsSent', $sentcount), null);
    }
    if ($failcount > 0) {
        setEventMessages($langs->trans('EmargementEmailsFailed', $failcount), null, 'warnings');
    }
    if (!empty($notsentnames)) {
        setEventMessages(
            $langs->trans('EmargementEmailsThrottled', count($notsentnames), $throttle->limit),
            array_map('dol_escape_htmltag', $notsentnames),
            'warnings'
        );
    }
    header('Location: emargement.php?id=' . $seance->id);
    exit;
}

// Suppression d'un émargement : action DISTINCTE et exceptionnelle
// (droit admin_sync, plus élevé que la simple gestion courante), pour
// permettre le nettoyage de données de test ou la correction d'une
// erreur manifeste — jamais accessible par un simple décochage sur
// l'écran d'émargement normal.
if ($action == 'removeemargement' && $user->hasRight('gestionformation', 'admin_sync') && GETPOST('emargementid', 'int')) {
    $emargementtodelete = new FormationEmargement($db);
    if ($emargementtodelete->fetch(GETPOST('emargementid', 'int')) > 0) {
        $result = $emargementtodelete->delete($user);
        if ($result > 0) {
            setEventMessages($langs->trans('EmargementDeleted'), null, 'warnings');
        } else {
            setEventMessages($emargementtodelete->error, $emargementtodelete->errors, 'errors');
        }
    }
    header('Location: emargement.php?id=' . $seance->id);
    exit;
}

// Enregistrement manuel (présentiel) : coche = présent = émargement créé
// s'il n'existe pas déjà. Décoché = pas de trace créée (on ne supprime
// jamais un émargement existant depuis cet écran — une correction
// explicite serait un acte distinct, pas un décochage accidentel).
if ($action == 'save' && $user->hasRight('gestionformation', 'creer')) {
    $existingemargements = (new FormationEmargement($db))->fetchAllForSeance($seance->id);
    $checkedids = GETPOST('present', 'array');
    $checkedids = is_array($checkedids) ? array_map('intval', $checkedids) : [];

    $created = 0;
    foreach ($inscriptions as $insc) {
        if (in_array($insc->id, $checkedids, true) && !isset($existingemargements[$insc->id])) {
            $emargement = new FormationEmargement($db);
            $emargement->fk_seance = $seance->id;
            $emargement->fk_inscription = $insc->id;
            $emargement->methode = 'manuel_formateur';
            $emargement->ip_signature = $_SERVER['REMOTE_ADDR'] ?? null;

            if ($emargement->create($user) > 0) {
                $created++;
                if ($insc->statut == 'inscrit') {
                    $insc->statut = 'present';
                    $insc->update($user);
                }
            }
        }
    }

    setEventMessages($langs->trans('EmargementSaved', $created), null);
    header('Location: emargement.php?id=' . $seance->id);
    exit;
}

// Rafraîchissement automatique depuis les logs Moodle (distanciel synchrone).
$refreshdebug = [];
if ($action == 'refreshmoodle' && $user->hasRight('gestionformation', 'creer')) {
    if (empty($formation->fk_moodle_course)) {
        setEventMessages($langs->trans('NoMoodleCourseLinked'), null, 'errors');
    } else {
        $moodleapi = new MoodleApi($db);
        $existingemargements = (new FormationEmargement($db))->fetchAllForSeance($seance->id);
        // Construction explicite via DateTime + DateTimeZone('Europe/Paris') :
        // cf. correctif identique et son explication dans emargement_public.php
        // (mélange minuit UTC / heures françaises -> décalage de 2h en été).
        $tzparis = new DateTimeZone('Europe/Paris');
        $seancedatestring = date('Y-m-d', $seance->date_seance);
        $seancedaystart = (new DateTime($seancedatestring . ' 00:00:00', $tzparis))->getTimestamp();
        $seancedayend = (new DateTime($seancedatestring . ' 23:59:59', $tzparis))->getTimestamp() + 1;
        $matched = 0;

        foreach ($inscriptions as $insc) {
            if (isset($existingemargements[$insc->id])) {
                $refreshdebug[$insc->id] = $langs->trans('DebugAlreadyMarked');
                continue; // déjà émargé, ne pas re-vérifier
            }

            $status = $moodleapi->getEnrolmentStatus($formation->fk_moodle_course, $insc->email);

            // Ne jamais avaler silencieusement une erreur API : sans ce
            // détail, un "0 trouvé" est indiscernable d'un vrai bug
            // (constaté le 24/08 sur un premier test resté inexpliqué).
            if ($status === false) {
                $refreshdebug[$insc->id] = $langs->trans('DebugApiError') . ' : ' . $moodleapi->error;
            } elseif (empty($status['found'])) {
                $refreshdebug[$insc->id] = $langs->trans('DebugUserNotFoundOnMoodle');
            } elseif (empty($status['lastaccess'])) {
                $refreshdebug[$insc->id] = $langs->trans('DebugNeverAccessed');
            } elseif ($status['lastaccess'] < $seancedaystart || $status['lastaccess'] >= $seancedayend) {
                $refreshdebug[$insc->id] = $langs->trans('DebugAccessOutsideWindow') . ' : ' . dol_print_date($status['lastaccess'], 'dayhour');
            } else {
                $emargement = new FormationEmargement($db);
                $emargement->fk_seance = $seance->id;
                $emargement->fk_inscription = $insc->id;
                $emargement->methode = 'distanciel_log';

                // Durée de connexion du jour (amplitude premier/dernier
                // événement), en plus du simple horodatage — c'est elle
                // qu'on affiche ensuite, pas juste "connecté à 13:09".
                $durationresult = $moodleapi->getDailyConnectionTime($formation->fk_moodle_course, $insc->email, $seancedaystart);
                if ($durationresult && !empty($durationresult['found'])) {
                    $emargement->duree_secondes = $durationresult['totalseconds'];
                }

                if ($emargement->create($user) > 0) {
                    $matched++;
                    $durationlabel = '';
                    if (!empty($emargement->duree_secondes)) {
                        $dh = floor($emargement->duree_secondes / 3600);
                        $dm = floor(($emargement->duree_secondes % 3600) / 60);
                        $durationlabel = ' — ' . ($dh > 0 ? $dh . 'h' : '') . sprintf('%02d', $dm) . 'min';
                    }
                    $refreshdebug[$insc->id] = $langs->trans('DebugMatched') . ' : ' . dol_print_date($status['lastaccess'], 'dayhour') . $durationlabel;
                    if ($insc->statut == 'inscrit') {
                        $insc->statut = 'present';
                        $insc->update($user);
                    }
                } else {
                    $refreshdebug[$insc->id] = $langs->trans('DebugApiError') . ' : ' . $emargement->error;
                }
            }
        }
        setEventMessages($langs->trans('EmargementMoodleRefreshed', $matched), null);
    }
    // Pas de redirection ici (contrairement à l'action 'save') : le
    // diagnostic par participant ($refreshdebug) doit rester affiché
    // sur cette même page plutôt que d'être perdu au fil de l'URL.
}

llxHeader('', $langs->trans('Emargement'));

gestionformation_breadcrumb([
    ['label' => $langs->trans('Formations'), 'url' => gestionformation_url('list.php')],
    ['label' => $formation->ref, 'url' => gestionformation_url('card.php') . '?id=' . $formation->id],
    ['label' => $session->ref, 'url' => gestionformation_url('session_card.php') . '?id=' . $session->id],
    ['label' => $langs->trans('Seances'), 'url' => gestionformation_url('seance.php') . '?id=' . $session->id],
    ['label' => dol_print_date($seance->date_seance, 'day'), 'url' => null],
]);

print load_fiche_titre($langs->trans('EmargementFor') . ' ' . $formation->label . ' — ' . dol_print_date($seance->date_seance, 'day'), '', 'generic');

print '<table class="border centpercent">';
print '<tr><td class="titlefield">' . $langs->trans('Session') . '</td><td><a href="session_card.php?id=' . $session->id . '">' . dol_escape_htmltag($session->ref) . '</a></td></tr>';
print '<tr><td>' . $langs->trans('DateSeance') . '</td><td>' . dol_print_date($seance->date_seance, 'day') . '</td></tr>';
print '<tr><td>' . $langs->trans('HeureDebut') . ' - ' . $langs->trans('HeureFin') . '</td><td>' . dol_escape_htmltag($seance->heure_debut) . ' - ' . dol_escape_htmltag($seance->heure_fin) . '</td></tr>';
print '<tr><td>' . $langs->trans('Lieu') . '</td><td>' . dol_escape_htmltag($seance->lieu) . '</td></tr>';
print '</table>';

$existingemargements = (new FormationEmargement($db))->fetchAllForSeance($seance->id);
$showsignatures = $seance->type_seance != 'distanciel_synchrone';
$existingsignatures = $showsignatures ? (new FormationEmargement($db))->fetchSignaturesForSeance($seance->id) : [];
$cansign = $showsignatures && $user->hasRight('gestionformation', 'creer');

if ($seance->type_seance == 'distanciel_synchrone') {
    print '<div class="right"><a class="button" href="' . $_SERVER['PHP_SELF'] . '?id=' . $seance->id . '&action=refreshmoodle&token=' . newToken() . '">' . $langs->trans('RefreshFromMoodle') . '</a></div>';
    print '<br><p class="opacitymedium">' . $langs->trans('EmargementDistancielHelp') . '</p>';
} else {
    print '<br><p class="opacitymedium">' . $langs->trans('EmargementPresentielHelp') . '</p>';

    // Signature du formateur et feuille PDF signée.
    $formateursig = $seance->fetchFormateurSignature();
    print '<div class="gf-signature-toolbar" style="display:flex;flex-wrap:wrap;gap:12px;align-items:center;margin:10px 0;">';
    print '<span><strong>' . $langs->trans('SignatureFormateurTitle') . ' :</strong> ';
    if ($formateursig) {
        print '<img src="' . dol_escape_htmltag($formateursig['png']) . '" alt="" style="height:40px;vertical-align:middle;border:1px solid #ddd;background:#fff;"> ';
        print '<span class="opacitymedium">' . dol_print_date($formateursig['date'], 'dayhour') . '</span>';
    } else {
        print '<span class="opacitymedium">' . $langs->trans('NotSignedYet') . '</span>';
        if ($cansign) {
            print ' <a class="button smallpaddingimp" href="' . gestionformation_url('emargement_sign.php') . '?seance=' . $seance->id . '&role=formateur">' . $langs->trans('SignAsFormateur') . '</a>';
        }
    }
    print '</span>';
    print '<a class="button" href="' . gestionformation_url('emargement_pdf.php') . '?seance=' . $seance->id . '" target="_blank" rel="noopener">' . img_picto('', 'pdf') . ' ' . $langs->trans('EmargementPdfButton') . '</a>';
    print '</div>';

    // Liens personnels d'émargement self-service, avec QR code rendu
    // ENTIÈREMENT côté navigateur (bibliothèque JS chargée depuis un
    // CDN, mais le lien personnel — donc le token — ne quitte jamais
    // le navigateur du formateur : contrairement à un service externe
    // de génération de QR, aucune donnée personnelle n'est transmise
    // à un tiers). Le lien texte reste affiché en repli fiable si le
    // rendu JS échoue pour une raison ou une autre (jamais testé en
    // conditions réelles avant ce déploiement — vérifier que le QR
    // scanne correctement avec un téléphone).
    if ($user->hasRight('gestionformation', 'creer')) {
        print '<details style="margin-top: 10px;" open><summary style="cursor:pointer;">' . $langs->trans('ShowSelfCheckinLinks') . '</summary>';
        print '<p class="opacitymedium">' . $langs->trans('SelfCheckinLinksHelp', 30) . '</p>';

        print '<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>';

        print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '?id=' . $seance->id . '">';
        print '<input type="hidden" name="token" value="' . newToken() . '">';
        print '<input type="hidden" name="action" value="sendlinks">';

        print '<table class="noborder centpercent"><tr class="liste_titre">';
        print '<td class="center">' . $langs->trans('SendByEmail') . '</td>';
        print '<td>' . $langs->trans('Lastname') . '</td><td>' . $langs->trans('Firstname') . '</td><td>Lien</td><td>QR</td></tr>';

        $baseurl = gestionformation_url('emargement_public.php', true);
        $hasrowstosend = false;

        foreach ($inscriptions as $insctoken) {
            if (isset($existingemargements[$insctoken->id])) {
                continue; // déjà émargé, pas besoin de son lien
            }
            $hasrowstosend = true;
            $tokenvalue = $insctoken->getOrCreateToken($user);
            $selflink = $baseurl . '?seance=' . $seance->id . '&token=' . urlencode($tokenvalue);
            $qrdivid = 'qr_' . $insctoken->id;

            print '<tr class="oddeven">';
            print '<td class="center"><input type="checkbox" name="send[]" value="' . $insctoken->id . '"' . (empty($insctoken->email) ? ' disabled title="' . $langs->trans('NoEmail') . '"' : '') . '></td>';
            print '<td>' . dol_escape_htmltag($insctoken->lastname) . '</td><td>' . dol_escape_htmltag($insctoken->firstname) . '</td>';
            print '<td><input type="text" readonly value="' . dol_escape_htmltag($selflink) . '" class="minwidth300" onclick="this.select();"></td>';
            print '<td><div id="' . $qrdivid . '" style="width:80px;height:80px;"></div></td>';
            print '</tr>';

            print '<script>
            if (typeof QRCode !== "undefined") {
                new QRCode(document.getElementById("' . $qrdivid . '"), {
                    text: ' . json_encode($selflink) . ',
                    width: 80, height: 80
                });
            }
            </script>';
        }
        print '</table>';

        if ($hasrowstosend) {
            print '<div class="center"><br><input type="submit" class="button button-save" value="' . $langs->trans('SendSelectedLinks') . '"></div>';
        }
        print '</form>';
        print '</details>';
    }
}

// Diagnostic détaillé du dernier rafraîchissement Moodle : jamais un
// simple compteur muet, toujours la raison exacte par participant.
if (!empty($refreshdebug)) {
    print '<div class="info" style="margin-top: 10px;"><strong>' . $langs->trans('DebugTitle') . '</strong><ul style="margin: 5px 0 0 20px;">';
    foreach ($inscriptions as $insc) {
        if (isset($refreshdebug[$insc->id])) {
            print '<li>' . dol_escape_htmltag($insc->firstname . ' ' . $insc->lastname) . ' : ' . dol_escape_htmltag($refreshdebug[$insc->id]) . '</li>';
        }
    }
    print '</ul></div>';
}

print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '?id=' . $seance->id . '">';
print '<input type="hidden" name="token" value="' . newToken() . '">';
print '<input type="hidden" name="action" value="save">';

print '<div class="div-table-responsive">';
print '<table class="liste centpercent">';
print '<tr class="liste_titre">';
print '<td class="center">' . $langs->trans('Present') . '</td>';
print '<td>' . $langs->trans('Lastname') . '</td>';
print '<td>' . $langs->trans('Firstname') . '</td>';
print '<td>' . $langs->trans('Methode') . '</td>';
print '<td>' . ($seance->type_seance == 'distanciel_synchrone' ? $langs->trans('ConnectionTimeToday') : $langs->trans('DateHeureSignature')) . '</td>';
if ($showsignatures) {
    print '<td>' . $langs->trans('Signature') . '</td>';
}
if ($user->hasRight('gestionformation', 'admin_sync')) {
    print '<td class="right"></td>';
}
print '</tr>';

if (empty($inscriptions)) {
    print '<tr><td colspan="7" class="opacitymedium">' . $langs->trans('NoRecordFound') . '</td></tr>';
}

$methodelabels = [
    'manuel_formateur' => 'MethodeManuelFormateur',
    'qrcode' => 'MethodeQrcode',
    'distanciel_log' => 'MethodeDistancielLog',
];

foreach ($inscriptions as $insc) {
    $existing = $existingemargements[$insc->id] ?? null;
    print '<tr class="oddeven">';
    print '<td class="center">';
    if ($existing) {
        print img_picto($langs->trans('Present'), 'statut4');
    } else {
        print '<input type="checkbox" name="present[]" value="' . $insc->id . '">';
    }
    print '</td>';
    print '<td>' . dol_escape_htmltag($insc->lastname) . '</td>';
    print '<td>' . dol_escape_htmltag($insc->firstname) . '</td>';
    print '<td>' . ($existing ? $langs->trans($methodelabels[$existing->methode] ?? $existing->methode) : '') . '</td>';

    print '<td>';
    if ($existing && $existing->methode == 'distanciel_log') {
        if (!empty($existing->duree_secondes)) {
            $dh = floor($existing->duree_secondes / 3600);
            $dm = floor(($existing->duree_secondes % 3600) / 60);
            print ($dh > 0 ? $dh . 'h' : '') . sprintf('%02d', $dm) . 'min';
            print ' <span class="opacitymedium">(' . dol_print_date($existing->date_heure_signature, 'dayhour') . ')</span>';
        } else {
            print '<span class="opacitymedium">' . $langs->trans('SingleEventNoTime') . ' (' . dol_print_date($existing->date_heure_signature, 'dayhour') . ')</span>';
        }
    } elseif ($existing) {
        print dol_print_date($existing->date_heure_signature, 'dayhour');
    }
    print '</td>';

    if ($showsignatures) {
        print '<td>';
        if (isset($existingsignatures[$insc->id])) {
            print '<img src="' . dol_escape_htmltag($existingsignatures[$insc->id]['png']) . '" alt="' . dol_escape_htmltag($langs->trans('Signature')) . '" style="height:36px;border:1px solid #ddd;background:#fff;">';
        } elseif ($cansign && $insc->statut != 'abandon') {
            print '<a class="button smallpaddingimp" href="' . gestionformation_url('emargement_sign.php') . '?seance=' . $seance->id . '&role=participant&iid=' . $insc->id . '">' . $langs->trans('SignOnThisDevice') . '</a>';
        }
        print '</td>';
    }

    if ($user->hasRight('gestionformation', 'admin_sync')) {
        print '<td class="right">';
        if ($existing) {
            print '<a class="button smallpaddingimp button-cancel" href="' . $_SERVER['PHP_SELF'] . '?id=' . $seance->id . '&action=removeemargement&emargementid=' . $existing->id . '&token=' . newToken() . '" onclick="return confirm(\'' . dol_escape_js($langs->trans('ConfirmDeleteEmargement')) . '\');">' . $langs->trans('Delete') . '</a>';
        }
        print '</td>';
    }

    print '</tr>';
}

print '</table>';
print '</div>';

if ($seance->type_seance != 'distanciel_synchrone') {
    print '<div class="center"><br><input type="submit" class="button button-save" value="' . $langs->trans('SaveEmargement') . '"></div>';
}

print '</form>';

llxFooter();
$db->close();
