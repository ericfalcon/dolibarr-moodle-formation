<?php
/**
 * Logique des tâches cron du module, factorisée ici pour être appelée
 * en mode "method" par le planificateur Dolibarr (dans le même
 * processus PHP, sans passer par le shell — évite d'avoir besoin
 * d'activer $dolibarr_cron_allow_cli dans conf.php) ET, si besoin un
 * jour, depuis un script CLI classique (scripts/sync_check.php,
 * scripts/send_reminders.php restent disponibles comme fins wrappers
 * autour de ces mêmes méthodes).
 */

require_once DOL_DOCUMENT_ROOT . '/core/class/CMailFile.class.php';

class FormationCronJobs
{
    /**
     * Attente maximale pour obtenir une place d'envoi (plafond d'emails
     * par minute, cf. FormationMailThrottle). Large : une tâche cron
     * peut patienter. Au-delà (autre processus qui sature l'envoi),
     * la tâche s'arrête proprement et le reste part au passage suivant.
     */
    const MAIL_MAX_WAIT_SECONDS = 300;

    /**
     * Détecte les tiers fermés (Company IOMAD à suspendre), archive les
     * sessions expirées, suspend les inscriptions Moodle expirées.
     * @return int 0 en cas de succès (convention Dolibarr)
     */
    public function syncCheck()
    {
        global $db, $user, $conf;

        try {
            dol_include_once('/gestionformation/class/formationcompanylink.class.php');
            dol_include_once('/gestionformation/class/formationsession.class.php');
            dol_include_once('/gestionformation/class/formationinscription.class.php');
            dol_include_once('/gestionformation/class/formationsynclog.class.php');
            dol_include_once('/gestionformation/class/moodleapi.class.php');

            if (empty($user->id)) {
                $user->id = 0;
            }

            $nbtiersflagged = 0;
            $nbsessionsarchived = 0;

            // 1. Tiers fermés avec un rattachement Company actif.
            $sql = 'SELECT cl.rowid as linkid, cl.fk_soc, cl.company_shortname, s.nom';
            $sql .= ' FROM ' . MAIN_DB_PREFIX . 'formation_company_link cl';
            $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'societe s ON s.rowid = cl.fk_soc';
            $sql .= " WHERE cl.statut = 'actif' AND s.status = 0";
            $sql .= ' AND cl.entity IN (' . getEntity('formation_company_link') . ')';

            $resql = $db->query($sql);
            if ($resql) {
                while ($obj = $db->fetch_object($resql)) {
                    $link = new FormationCompanyLink($db);
                    if ($link->fetch($obj->linkid) > 0) {
                        $link->statut = 'a_suspendre';
                        if ($link->update($user) > 0) {
                            $nbtiersflagged++;

                            $log = new FormationSyncLog($db);
                            $log->type_action = 'detection_a_suspendre';
                            $log->fk_objet_source = $obj->fk_soc;
                            $log->fk_objet_cible = $link->fk_iomad_companyid;
                            $log->resultat = 'Tiers "' . $obj->nom . '" détecté fermé, company "' . $obj->company_shortname . '" (id ' . $link->fk_iomad_companyid . ') signalée à suspendre.';
                            $log->create($user);
                        }
                    }
                }
            }

            // 2. Sessions expirées depuis plus de 7 jours -> archivage local.
            $archivethresholddays = 7;
            $cutoff = dol_now() - ($archivethresholddays * 86400);

            $sql = 'SELECT rowid FROM ' . MAIN_DB_PREFIX . 'formation_session';
            $sql .= ' WHERE statut = 1 AND date_fin_globale IS NOT NULL AND date_fin_globale < ' . (int) $cutoff;
            $sql .= ' AND entity IN (' . getEntity('formation_session') . ')';

            $resql = $db->query($sql);
            if ($resql) {
                while ($obj = $db->fetch_object($resql)) {
                    $session = new FormationSession($db);
                    if ($session->fetch($obj->rowid) > 0) {
                        $session->statut = 9; // Archived
                        if ($session->update($user) > 0) {
                            $nbsessionsarchived++;

                            $log = new FormationSyncLog($db);
                            $log->type_action = 'session_archivee';
                            $log->fk_objet_source = $session->id;
                            $log->resultat = 'Session "' . $session->ref . '" archivée automatiquement (fin dépassée depuis plus de ' . $archivethresholddays . ' jours).';
                            $log->create($user);
                        }
                    }
                }
            }

            // 3. Inscriptions expirées -> 'termine' localement, puis
            // suspension Moodle (jamais de suppression).
            $nbinscriptionsterminees = 0;

            $sql = 'SELECT i.rowid FROM ' . MAIN_DB_PREFIX . 'formation_inscription i';
            $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'formation_session s ON s.rowid = i.fk_session';
            $sql .= " WHERE i.statut IN ('inscrit', 'present')";
            $sql .= ' AND s.date_fin_globale IS NOT NULL AND s.date_fin_globale < ' . (int) dol_now();
            $sql .= ' AND i.fk_moodle_userid IS NOT NULL';
            $sql .= ' AND i.entity IN (' . getEntity('formation_inscription') . ')';

            $resql = $db->query($sql);
            if ($resql) {
                while ($obj = $db->fetch_object($resql)) {
                    $inscription = new FormationInscription($db);
                    if ($inscription->fetch($obj->rowid) > 0) {
                        $inscription->statut = 'termine';
                        if ($inscription->update($user) > 0) {
                            $nbinscriptionsterminees++;
                        }
                    }
                }
            }

            $moodleapi = new MoodleApi($db);
            $suspendresult = $moodleapi->suspendExpiredEnrolments();

            $log = new FormationSyncLog($db);
            $log->type_action = 'suspend_expired_enrolments';
            if ($suspendresult !== false) {
                $log->resultat = (int) $suspendresult['suspendedcount'] . ' inscription(s) Moodle suspendue(s) ; ' . $nbinscriptionsterminees . ' statut(s) local(aux) passé(s) à "terminé".';
            } else {
                $log->resultat = 'Échec appel Moodle suspend_expired_enrolments : ' . $moodleapi->error . ' ; ' . $nbinscriptionsterminees . ' statut(s) local(aux) passé(s) à "terminé" malgré tout.';
            }
            $log->create($user);

            dol_syslog('gestionformation syncCheck: ' . $nbtiersflagged . ' tiers signalé(s), ' . $nbsessionsarchived . ' session(s) archivée(s), ' . $nbinscriptionsterminees . ' inscription(s) terminée(s).');

            return 0;
        } catch (\Throwable $e) {
            dol_syslog('gestionformation syncCheck: exception ' . $e->getMessage(), LOG_ERR);
            return 0; // ne jamais faire échouer le planificateur Dolibarr lui-même
        }
    }

    /**
     * Envoie un email de rappel aux inscrits la veille d'une séance,
     * une seule fois par séance.
     * @return int 0 en cas de succès (convention Dolibarr)
     */
    public function sendReminders()
    {
        global $db, $user, $conf, $langs;

        try {
            dol_include_once('/gestionformation/class/formationseance.class.php');
            dol_include_once('/gestionformation/class/formationsession.class.php');
            dol_include_once('/gestionformation/class/formation.class.php');
            dol_include_once('/gestionformation/class/formationinscription.class.php');
            dol_include_once('/gestionformation/class/formationsynclog.class.php');

            if (empty($user->id)) {
                $user->id = 0;
            }
            $langs->loadLangs(['gestionformation@gestionformation']);

            $reminderdaysbefore = 1;
            $windowstart = dol_now() + ($reminderdaysbefore * 86400);
            $windowend = $windowstart + 86400;

            $sql = 'SELECT rowid FROM ' . MAIN_DB_PREFIX . 'formation_seance';
            $sql .= ' WHERE (rappel_envoye IS NULL OR rappel_envoye = 0)';
            $sql .= ' AND date_seance >= ' . (int) $windowstart . ' AND date_seance < ' . (int) $windowend;
            $sql .= ' AND entity IN (' . getEntity('formation_seance') . ')';

            $resql = $db->query($sql);
            $nbseancesrappelees = 0;
            $nbemailsenvoyes = 0;
            $nbemailsechoues = 0;
            $plafondatteint = false;

            dol_include_once('/gestionformation/class/mailthrottle.class.php');
            $throttle = new FormationMailThrottle($db);

            if ($resql) {
                while (!$plafondatteint && $obj = $db->fetch_object($resql)) {
                    $seance = new FormationSeance($db);
                    if ($seance->fetch($obj->rowid) <= 0) {
                        continue;
                    }

                    $session = new FormationSession($db);
                    $session->fetch($seance->fk_session);

                    $formation = new Formation($db);
                    $formation->fetch($session->fk_formation);

                    $inscriptionobj = new FormationInscription($db);
                    $inscriptions = $inscriptionobj->fetchAllForSession($session->id);

                    $horaire = trim(($seance->heure_debut ?: '') . ($seance->heure_fin ? ' - ' . $seance->heure_fin : ''));
                    $lieuoudistanciel = $seance->type_seance == 'distanciel_synchrone'
                        ? $langs->trans('TypeSeanceDistancielSynchrone')
                        : ($seance->lieu ?: '');

                    foreach ($inscriptions as $insc) {
                        if ($insc->statut == 'abandon' || empty($insc->email)) {
                            continue;
                        }

                        $subject = $langs->trans('ReminderEmailSubject', $formation->label);
                        $body = $langs->trans('ReminderEmailBody',
                            dol_escape_htmltag($insc->firstname),
                            dol_escape_htmltag($formation->label),
                            dol_print_date($seance->date_seance, 'day'),
                            dol_escape_htmltag($horaire),
                            dol_escape_htmltag($lieuoudistanciel)
                        );

                        // Plafond d'emails par minute : attend une place libre.
                        // Si l'attente maximale est dépassée, la séance n'est
                        // PAS marquée rappelée et la tâche s'arrête : elle
                        // sera reprise au passage suivant.
                        if (!$throttle->acquire(self::MAIL_MAX_WAIT_SECONDS, 'rappel')) {
                            $plafondatteint = true;
                            break;
                        }

                        $mail = new CMailFile($subject, $insc->email, getDolGlobalString('MAIN_MAIL_EMAIL_FROM'), $body, [], [], [], '', '', 0, 1);
                        if ($mail->sendfile()) {
                            $nbemailsenvoyes++;
                        } else {
                            $nbemailsechoues++;
                            dol_syslog('gestionformation sendReminders: échec envoi à ' . $insc->email . ' — ' . $mail->error, LOG_WARNING);
                        }
                    }

                    if ($plafondatteint) {
                        break;
                    }

                    $seance->rappel_envoye = 1;
                    $seance->update($user);
                    $nbseancesrappelees++;
                }
            }

            $log = new FormationSyncLog($db);
            $log->type_action = 'send_reminders';
            $log->resultat = $nbseancesrappelees . ' séance(s) traitée(s), ' . $nbemailsenvoyes . ' email(s) envoyé(s), ' . $nbemailsechoues . ' échec(s).';
            if ($plafondatteint) {
                $log->resultat .= ' Arrêt anticipé : plafond d\'emails par minute (' . $throttle->limit . ') saturé, reprise au prochain passage.';
            }
            $log->create($user);

            dol_syslog('gestionformation sendReminders: ' . $log->resultat);

            return 0;
        } catch (\Throwable $e) {
            dol_syslog('gestionformation sendReminders: exception ' . $e->getMessage(), LOG_ERR);
            return 0;
        }
    }

    /**
     * Envoie automatiquement l'attestation d'entrée dès que la date de
     * début de session est atteinte, et l'attestation de fin dès que
     * la date de fin est atteinte — une seule fois par inscription et
     * par type (jamais renvoyée), sans jamais empêcher la génération
     * manuelle à la demande (boutons sur la fiche session, toujours
     * disponibles indépendamment de cette automatisation).
     * @return int 0 en cas de succès (convention Dolibarr)
     */
    public function sendAttestations()
    {
        global $db, $user, $conf, $langs, $mysoc;

        try {
            dol_include_once('/gestionformation/class/formationsession.class.php');
            dol_include_once('/gestionformation/class/formation.class.php');
            dol_include_once('/gestionformation/class/formationinscription.class.php');
            dol_include_once('/gestionformation/class/formationsynclog.class.php');
            dol_include_once('/gestionformation/class/attestationbuilder.class.php');

            if (empty($user->id)) {
                $user->id = 0;
            }
            $langs->loadLangs(['gestionformation@gestionformation']);

            $now = dol_now();
            $nbentreeenvoyees = 0;
            $nbechecs = 0;
            $plafondatteint = false;

            dol_include_once('/gestionformation/class/mailthrottle.class.php');
            $throttle = new FormationMailThrottle($db);

            // Seule l'attestation d'entrée est automatisable : purement
            // factuelle, rien à évaluer. L'attestation de fin nécessite
            // un résultat d'évaluation des acquis choisi par un humain
            // (cf. AttestationBuilder) — jamais générée ni envoyée
            // automatiquement, uniquement via le bouton manuel sur la
            // fiche session.
            foreach (['entree' => 'date_debut_globale'] as $type => $datefield) {
                $flagcolumn = 'attestation_entree_envoyee';

                $sql = 'SELECT i.rowid FROM ' . MAIN_DB_PREFIX . 'formation_inscription i';
                $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'formation_session s ON s.rowid = i.fk_session';
                $sql .= " WHERE i.statut != 'abandon'";
                $sql .= ' AND (i.' . $flagcolumn . ' IS NULL OR i.' . $flagcolumn . ' = 0)';
                $sql .= ' AND s.' . $datefield . ' IS NOT NULL AND s.' . $datefield . ' <= ' . (int) $now;
                $sql .= ' AND i.entity IN (' . getEntity('formation_inscription') . ')';

                $resql = $db->query($sql);
                if (!$resql) {
                    continue;
                }

                while (!$plafondatteint && $obj = $db->fetch_object($resql)) {
                    $inscription = new FormationInscription($db);
                    if ($inscription->fetch($obj->rowid) <= 0 || empty($inscription->email)) {
                        continue;
                    }

                    $session = new FormationSession($db);
                    $session->fetch($inscription->fk_session);

                    $formation = new Formation($db);
                    $formation->fetch($session->fk_formation);

                    $tmpfile = tempnam(sys_get_temp_dir(), 'attestation_') . '.pdf';

                    try {
                        $pdf = AttestationBuilder::build($db, $langs, $mysoc, $conf, $inscription, $session, $formation, $type);
                        $pdf->Output($tmpfile, 'F');

                        $subject = $langs->trans('AttestationEntreeEmailSubject', $formation->label);
                        $body = $langs->trans('AttestationEmailBody', dol_escape_htmltag($inscription->firstname), dol_escape_htmltag($formation->label));

                        // Plafond d'emails par minute (flag par inscription :
                        // un arrêt ici ne fait jamais renvoyer une attestation).
                        if (!$throttle->acquire(self::MAIL_MAX_WAIT_SECONDS, 'attestation')) {
                            $plafondatteint = true;
                            break;
                        }

                        $mail = new CMailFile(
                            $subject,
                            $inscription->email,
                            getDolGlobalString('MAIN_MAIL_EMAIL_FROM'),
                            $body,
                            [$tmpfile],
                            ['application/pdf'],
                            ['attestation_entree.pdf'],
                            '', '', 0, 1
                        );

                        if ($mail->sendfile()) {
                            $inscription->$flagcolumn = 1;
                            $inscription->update($user);
                            $nbentreeenvoyees++;
                        } else {
                            $nbechecs++;
                            dol_syslog('gestionformation sendAttestations: échec envoi (' . $type . ') à ' . $inscription->email . ' — ' . $mail->error, LOG_WARNING);
                        }
                    } finally {
                        if (file_exists($tmpfile)) {
                            unlink($tmpfile);
                        }
                    }
                }
            }

            // Attestation de fin : automatisable UNIQUEMENT si Moodle
            // fournit un résultat de compétences complet et réel pour
            // ce cours (donnée déjà évaluée par un humain dans Moodle,
            // pas une supposition de notre part). Sans cette donnée,
            // aucun envoi automatique — reste manuel via la fiche
            // session, avec confirmation humaine obligatoire.
            $nbfinenvoyees = 0;
            dol_include_once('/gestionformation/class/moodleapi.class.php');

            $sql = 'SELECT i.rowid FROM ' . MAIN_DB_PREFIX . 'formation_inscription i';
            $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'formation_session s ON s.rowid = i.fk_session';
            $sql .= " WHERE i.statut != 'abandon'";
            $sql .= ' AND (i.attestation_fin_envoyee IS NULL OR i.attestation_fin_envoyee = 0)';
            $sql .= ' AND s.date_fin_globale IS NOT NULL AND s.date_fin_globale <= ' . (int) $now;
            $sql .= ' AND i.fk_moodle_userid IS NOT NULL'; // formation e-learning uniquement
            $sql .= ' AND i.entity IN (' . getEntity('formation_inscription') . ')';

            $resql = $db->query($sql);
            if ($resql) {
                $moodleapi = new MoodleApi($db);

                while (!$plafondatteint && $obj = $db->fetch_object($resql)) {
                    $inscription = new FormationInscription($db);
                    if ($inscription->fetch($obj->rowid) <= 0 || empty($inscription->email)) {
                        continue;
                    }

                    $session = new FormationSession($db);
                    $session->fetch($inscription->fk_session);

                    $formation = new Formation($db);
                    $formation->fetch($session->fk_formation);

                    if (empty($formation->fk_moodle_course)) {
                        continue;
                    }

                    $competencyresult = $moodleapi->getCourseCompetencyResult($formation->fk_moodle_course, $inscription->email);
                    if ($competencyresult === false || empty($competencyresult['found'])) {
                        continue; // pas de donnée fiable : on laisse au manuel
                    }
                    $resultatevaluation = $competencyresult['resultat'];

                    $tmpfile = tempnam(sys_get_temp_dir(), 'attestation_') . '.pdf';

                    try {
                        $pdf = AttestationBuilder::build($db, $langs, $mysoc, $conf, $inscription, $session, $formation, 'fin', $resultatevaluation);
                        $pdf->Output($tmpfile, 'F');

                        $subject = $langs->trans('AttestationFinEmailSubject', $formation->label);
                        $body = $langs->trans('AttestationEmailBody', dol_escape_htmltag($inscription->firstname), dol_escape_htmltag($formation->label));

                        // Plafond d'emails par minute (flag par inscription :
                        // un arrêt ici ne fait jamais renvoyer une attestation).
                        if (!$throttle->acquire(self::MAIL_MAX_WAIT_SECONDS, 'attestation')) {
                            $plafondatteint = true;
                            break;
                        }

                        $mail = new CMailFile(
                            $subject,
                            $inscription->email,
                            getDolGlobalString('MAIN_MAIL_EMAIL_FROM'),
                            $body,
                            [$tmpfile],
                            ['application/pdf'],
                            ['attestation_fin.pdf'],
                            '', '', 0, 1
                        );

                        if ($mail->sendfile()) {
                            $inscription->attestation_fin_envoyee = 1;
                            $inscription->update($user);
                            $nbfinenvoyees++;
                        } else {
                            $nbechecs++;
                            dol_syslog('gestionformation sendAttestations: échec envoi (fin) à ' . $inscription->email . ' — ' . $mail->error, LOG_WARNING);
                        }
                    } finally {
                        if (file_exists($tmpfile)) {
                            unlink($tmpfile);
                        }
                    }
                }
            }

            $log = new FormationSyncLog($db);
            $log->type_action = 'send_attestations';
            $log->resultat = $nbentreeenvoyees . ' attestation(s) d\'entrée envoyée(s), ' . $nbfinenvoyees . ' attestation(s) de fin envoyée(s) (via compétences Moodle complètes), ' . $nbechecs . ' échec(s).';
            if ($plafondatteint) {
                $log->resultat .= ' Arrêt anticipé : plafond d\'emails par minute (' . $throttle->limit . ') saturé, reprise au prochain passage.';
            }
            $log->create($user);

            dol_syslog('gestionformation sendAttestations: ' . $log->resultat);

            return 0;
        } catch (\Throwable $e) {
            dol_syslog('gestionformation sendAttestations: exception ' . $e->getMessage(), LOG_ERR);
            return 0;
        }
    }
}
