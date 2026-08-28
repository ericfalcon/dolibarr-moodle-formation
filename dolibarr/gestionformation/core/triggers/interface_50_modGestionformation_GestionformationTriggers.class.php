<?php
/**
 * Trigger : inscription automatique déclenchée quand une facture passe
 * au statut "payée" (BILL_PAYED), pour chaque ligne dont le produit est
 * lié à une Formation (Formation::fk_product).
 *
 * ATTENTION — territoire à haut risque : ce trigger s'exécute sur
 * TOUTES les factures de l'instance Dolibarr, pas seulement celles
 * liées à une formation. Toute erreur non interceptée ici pourrait
 * perturber le traitement des paiements dans tout Dolibarr. Principes
 * appliqués :
 *  - jamais d'exception qui remonte (try/catch systématique)
 *  - ne retourne jamais un code qui bloquerait l'action de paiement
 *    elle-même (toujours 0, même en cas d'échec de notre logique)
 *  - échec de l'inscription = message d'événement + log serveur,
 *    jamais un blocage du paiement
 *
 * Identité du stagiaire à inscrire (design revu le 27/08, deuxième
 * itération — un stagiaire n'est un "contact de facture" que dans le
 * cas d'un particulier ; pour une entreprise, deviner depuis la
 * facture n'a pas de sens) :
 *  1. Client PARTICULIER : le tiers facturé fait directement foi
 *     (un vrai contact Dolibarr est créé/réutilisé, rattaché au tiers).
 *  2. Client ENTREPRISE : recherche un stagiaire PRÉ-DÉCLARÉ — contact
 *     natif Dolibarr de type "Stagiaire" (élément 'formation_session',
 *     cf. sql/llx_c_type_contact_formation_session_stagiaire.sql),
 *     ajouté à l'avance sur une session ouverte via session_card.php.
 *     Sans pré-déclaration, AUCUNE inscription n'est devinée — juste
 *     un message d'avertissement clair.
 *
 * Session ciblée : parmi les sessions ouvertes et non complètes de la
 * formation, celle qui porte le stagiaire pré-déclaré (cas entreprise),
 * ou la plus proche dans le futur (cas particulier). Aucune session
 * n'est jamais créée automatiquement (dates arbitraires à éviter).
 */

require_once DOL_DOCUMENT_ROOT . '/core/triggers/dolibarrtriggers.class.php';

class InterfaceGestionformationTriggers extends DolibarrTriggers
{
    public $name = 'GestionformationTriggers';
    public $family = 'gestionformation';
    public $description = 'Déclenche une inscription automatique quand une facture liée à une formation est payée.';
    public $version = self::VERSION_DOLIBARR;
    public $picto = 'generic@gestionformation';

    public function runTrigger($action, $object, User $user, Translate $langs, Conf $conf)
    {
        if (empty($conf->gestionformation) || empty($conf->gestionformation->enabled)) {
            return 0;
        }

        if ($action != 'BILL_PAYED') {
            return 0;
        }

        // Tout ce bloc est volontairement isolé : une erreur ici ne doit
        // jamais empêcher ni perturber le paiement de la facture lui-même.
        try {
            $this->processInvoicePaid($object, $user, $langs);
        } catch (\Throwable $e) {
            dol_syslog('gestionformation trigger BILL_PAYED: exception ' . $e->getMessage(), LOG_ERR);
            setEventMessages('Gestion de formations : erreur lors de la tentative d\'inscription automatique (' . $e->getMessage() . ')', null, 'warnings');
        }

        return 0; // toujours 0 : ne jamais bloquer le paiement
    }

    private function processInvoicePaid($invoice, User $user, Translate $langs): void
    {
        global $db;

        dol_include_once('/gestionformation/class/formation.class.php');
        dol_include_once('/gestionformation/class/formationsession.class.php');
        dol_include_once('/gestionformation/class/formationinscription.class.php');
        dol_include_once('/gestionformation/class/moodleapi.class.php');
        require_once DOL_DOCUMENT_ROOT . '/contact/class/contact.class.php';

        if (empty($invoice->lines)) {
            return;
        }

        $moodleapi = new MoodleApi($db);
        $formationobj = new Formation($db);
        $enrolledcount = 0;

        foreach ($invoice->lines as $line) {
            if (empty($line->fk_product)) {
                continue;
            }

            $sql = 'SELECT rowid FROM ' . MAIN_DB_PREFIX . 'formation WHERE fk_product = ' . (int) $line->fk_product;
            $sql .= ' AND entity IN (' . getEntity('formation') . ')';
            $resql = $db->query($sql);
            if (!$resql || $db->num_rows($resql) == 0) {
                continue; // ce produit n'est pas lié à une formation
            }
            $formationid = $db->fetch_object($resql)->rowid;
            if ($formationobj->fetch($formationid) <= 0) {
                continue;
            }

            $identity = $this->resolveIdentity($db, $user, $invoice, $formationobj->id);
            if (!$identity) {
                setEventMessages('Gestion de formations : paiement reçu pour "' . $formationobj->label . '" (facture ' . $invoice->ref . ') mais aucun stagiaire identifié — pour un client entreprise, pré-déclarez un stagiaire sur une session ouverte (fiche session > "Stagiaires prédéclarés") avant paiement.', null, 'warnings');
                dol_syslog('gestionformation trigger BILL_PAYED: aucune identité résolue pour formation ' . $formationobj->id . ', facture ' . $invoice->ref, LOG_WARNING);
                continue;
            }

            [$session, $email, $firstname, $lastname, $fk_contact] = $identity;

            $inscription = new FormationInscription($db);
            $inscription->fk_session = $session->id;
            $inscription->fk_contact = $fk_contact;
            $inscription->email = $email;
            $inscription->firstname = $firstname;
            $inscription->lastname = $lastname;
            $inscription->statut = 'inscrit';

            if ($formationobj->hasElearningComponent() && !empty($formationobj->fk_moodle_course)) {
                if (empty($session->moodle_group_name)) {
                    $session->moodle_group_name = !empty($session->ref) ? $session->ref : ('Session_' . $session->id);
                }
                $enrolresult = $moodleapi->enrolUser(
                    $formationobj->fk_moodle_course,
                    $email,
                    $firstname,
                    $lastname,
                    $session->moodle_group_name,
                    $session->date_debut_globale ?: 0,
                    $session->date_fin_globale ?: 0
                );
                if ($enrolresult !== false && !empty($enrolresult['success'])) {
                    $inscription->fk_moodle_userid = $enrolresult['userid'];
                    if (empty($session->fk_moodle_group) && !empty($enrolresult['groupid'])) {
                        $session->fk_moodle_group = $enrolresult['groupid'];
                    }
                    $session->update($user);
                } else {
                    dol_syslog('gestionformation trigger BILL_PAYED: échec enrolUser pour ' . $email . ' — ' . $moodleapi->error, LOG_WARNING);
                }
            }

            if ($inscription->create($user) > 0) {
                $enrolledcount++;
            }
        }

        if ($enrolledcount > 0) {
            setEventMessages('Gestion de formations : ' . $enrolledcount . ' inscription(s) créée(s) automatiquement suite au paiement de la facture ' . $invoice->ref . '.', null);
        }
    }

    /**
     * Résout l'identité et la session cible pour une formation donnée.
     * @return array{0:FormationSession,1:string,2:string,3:string,4:?int}|null [session, email, firstname, lastname, fk_contact]
     */
    private function resolveIdentity($db, User $user, $invoice, int $formationid): ?array
    {
        // Cas particulier : le tiers facturé fait directement foi.
        if (!empty($invoice->thirdparty) && !empty($invoice->thirdparty->particulier)) {
            if (empty($invoice->thirdparty->email)) {
                return null;
            }

            $email = $invoice->thirdparty->email;
            $firstname = '';
            $lastname = $invoice->thirdparty->name;
            $fk_contact = null;

            $sql = 'SELECT rowid, firstname, lastname, email FROM ' . MAIN_DB_PREFIX . 'socpeople';
            $sql .= ' WHERE fk_soc = ' . (int) $invoice->thirdparty->id;
            $sql .= " AND email = '" . $db->escape($email) . "'";
            $sql .= ' LIMIT 1';
            $resql = $db->query($sql);
            if ($resql && $db->num_rows($resql) > 0) {
                $obj = $db->fetch_object($resql);
                $fk_contact = (int) $obj->rowid;
                $email = $obj->email;
                $firstname = $obj->firstname;
                $lastname = $obj->lastname;
            } else {
                $newcontact = new Contact($db);
                $newcontact->socid = $invoice->thirdparty->id;
                $newcontact->lastname = $lastname;
                $newcontact->firstname = '';
                $newcontact->email = $email;
                if ($newcontact->create($user) > 0) {
                    $fk_contact = $newcontact->id;
                }
            }

            $session = $this->findTargetSession($db, $formationid);
            if (!$session) {
                return null;
            }
            return [$session, $email, $firstname, $lastname, $fk_contact];
        }

        // Cas entreprise : cherche un stagiaire pré-déclaré (contact natif
        // type Stagiaire) sur une session ouverte de cette formation.
        dol_include_once('/gestionformation/class/formationsession.class.php');
        dol_include_once('/gestionformation/class/formationinscription.class.php');

        $sessionobj = new FormationSession($db);
        $sessions = $sessionobj->fetchAllForFormation($formationid);

        foreach ($sessions as $s) {
            if ($s->statut != 1) {
                continue;
            }
            $stagiaires = $s->liste_contact(-1, 'external', 0, 'STAGIAIRE');
            if (!is_array($stagiaires) || empty($stagiaires)) {
                continue;
            }

            // Déjà converti en inscription pour cette session ? (fk_contact
            // déjà présent) — évite de re-déclencher indéfiniment sur les
            // paiements suivants d'une même formation une fois honoré.
            $inscriptionobj = new FormationInscription($db);
            $existinginscriptions = $inscriptionobj->fetchAllForSession($s->id);
            $existingcontactids = array_map(function ($i) {
                return $i->fk_contact;
            }, $existinginscriptions);

            foreach ($stagiaires as $stag) {
                $stagcontactid = (int) $stag['rowid'];
                if (in_array($stagcontactid, $existingcontactids, true)) {
                    continue; // déjà inscrit, rien à faire
                }
                if (empty($stag['email'])) {
                    continue;
                }
                if (!empty($s->effectif_max) && count($existinginscriptions) >= $s->effectif_max) {
                    continue; // session complète
                }

                return [
                    $s,
                    $stag['email'],
                    $stag['firstname'] ?? '',
                    $stag['lastname'] ?? '',
                    $stagcontactid,
                ];
            }
        }

        return null;
    }

    /**
     * Session cible pour un client particulier : la plus proche dans le
     * futur avec de la place, à défaut la plus récente avec de la place.
     */
    private function findTargetSession($db, int $formationid)
    {
        dol_include_once('/gestionformation/class/formationsession.class.php');
        dol_include_once('/gestionformation/class/formationinscription.class.php');

        $sessionobj = new FormationSession($db);
        $sessions = $sessionobj->fetchAllForFormation($formationid);
        if (empty($sessions)) {
            return null;
        }

        $now = dol_now();
        $candidates = [];
        foreach ($sessions as $s) {
            if ($s->statut != 1) {
                continue;
            }
            if (!empty($s->effectif_max)) {
                $inscriptionobj = new FormationInscription($db);
                $count = count($inscriptionobj->fetchAllForSession($s->id));
                if ($count >= $s->effectif_max) {
                    continue;
                }
            }
            $candidates[] = $s;
        }

        if (empty($candidates)) {
            return null;
        }

        $futuresessions = array_filter($candidates, function ($s) use ($now) {
            return !empty($s->date_debut_globale) && $s->date_debut_globale >= $now;
        });
        if (!empty($futuresessions)) {
            usort($futuresessions, function ($a, $b) {
                return $a->date_debut_globale <=> $b->date_debut_globale;
            });
            return reset($futuresessions);
        }

        usort($candidates, function ($a, $b) {
            return $b->date_creation <=> $a->date_creation;
        });
        return reset($candidates);
    }
}
