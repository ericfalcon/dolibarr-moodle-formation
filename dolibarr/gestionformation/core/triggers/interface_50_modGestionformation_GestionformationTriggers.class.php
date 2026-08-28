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
 * Identité du stagiaire à inscrire (choix validé le 27/08) :
 *  1. Contact lié à la facture avec le type "Stagiaire" (source=external,
 *     code=STAGIAIRE — cf. sql/llx_c_type_contact_stagiaire.sql)
 *  2. À défaut, le tiers facturé lui-même (cas d'un particulier facturé
 *     directement) — limite connue : la fiche tiers Dolibarr n'a pas de
 *     champ prénom séparé, seul le nom complet est disponible.
 *
 * Session ciblée : la session de la formation ayant la date de début la
 * plus proche dans le futur et non complète (effectif_max), à défaut la
 * session la plus récemment créée avec de la place. Aucune session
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

        // Identité par défaut : contact "Stagiaire" lié à la facture,
        // sinon le tiers facturé lui-même. Résolu une fois pour toute
        // la facture (toutes les lignes formation de cette facture
        // partagent la même personne, hypothèse raisonnable pour une
        // facture individuelle ; à affiner si un jour une facture
        // regroupe plusieurs stagiaires sur des lignes différentes).
        $email = null;
        $firstname = null;
        $lastname = null;
        $fk_contact = null;

        $sql = 'SELECT fk_socpeople FROM ' . MAIN_DB_PREFIX . 'element_contact ec';
        $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'c_type_contact tc ON tc.rowid = ec.fk_c_type_contact';
        $sql .= " WHERE ec.element_id = " . (int) $invoice->id;
        $sql .= " AND tc.element = 'facture' AND tc.code = 'STAGIAIRE'";
        $sql .= ' LIMIT 1';
        $resql = $db->query($sql);
        if ($resql && $db->num_rows($resql) > 0) {
            $obj = $db->fetch_object($resql);
            $contact = new Contact($db);
            if ($contact->fetch($obj->fk_socpeople) > 0) {
                $email = $contact->email;
                $firstname = $contact->firstname;
                $lastname = $contact->lastname;
                $fk_contact = $contact->id;
            }
        }

        if (empty($email)) {
            // Repli sur le tiers facturé : crée (ou réutilise s'il existe
            // déjà, identifié par email) un vrai contact Dolibarr rattaché
            // à ce tiers, puis le tague "Stagiaire" sur CETTE facture via
            // add_contact() — l'API native Dolibarr pour lier un contact à
            // un objet, ce qui le rend visible dans l'onglet Contacts/
            // Adresses de la facture, pas juste une valeur recopiée en
            // texte libre. Limite connue : la fiche tiers Dolibarr n'a pas
            // de champ prénom séparé, seul le nom complet est disponible
            // (mis en 'lastname', 'firstname' laissé vide).
            if (!empty($invoice->thirdparty) && !empty($invoice->thirdparty->email)) {
                $sql = 'SELECT rowid, firstname, lastname, email FROM ' . MAIN_DB_PREFIX . 'socpeople';
                $sql .= ' WHERE fk_soc = ' . (int) $invoice->thirdparty->id;
                $sql .= " AND email = '" . $db->escape($invoice->thirdparty->email) . "'";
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
                    $newcontact->lastname = $invoice->thirdparty->name;
                    $newcontact->firstname = '';
                    $newcontact->email = $invoice->thirdparty->email;
                    if ($newcontact->create($user) > 0) {
                        $fk_contact = $newcontact->id;
                        $email = $newcontact->email;
                        $firstname = $newcontact->firstname;
                        $lastname = $newcontact->lastname;
                    } else {
                        dol_syslog('gestionformation trigger BILL_PAYED: échec création contact repli pour facture ' . $invoice->ref, LOG_WARNING);
                    }
                }

                // Rattache (ou confirme le rattachement) ce contact à la
                // facture avec le type "Stagiaire" — jamais bloquant si ça
                // échoue (ex. déjà lié).
                if (!empty($fk_contact)) {
                    try {
                        $invoice->add_contact($fk_contact, 'STAGIAIRE', 'external');
                    } catch (\Throwable $e) {
                        dol_syslog('gestionformation trigger BILL_PAYED: add_contact a échoué (probablement déjà lié) : ' . $e->getMessage(), LOG_INFO);
                    }
                }
            }
        }

        if (empty($email)) {
            dol_syslog('gestionformation trigger BILL_PAYED: aucune identité de stagiaire trouvée pour la facture ' . $invoice->ref, LOG_WARNING);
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

            $session = $this->findTargetSession($db, $formationobj->id);
            if (!$session) {
                setEventMessages('Gestion de formations : aucune session disponible pour "' . $formationobj->label . '" (facture ' . $invoice->ref . ') — inscription non créée automatiquement.', null, 'warnings');
                dol_syslog('gestionformation trigger BILL_PAYED: aucune session cible trouvée pour formation ' . $formationobj->id, LOG_WARNING);
                continue;
            }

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
     * Session cible : la plus proche dans le futur avec de la place,
     * à défaut la plus récente avec de la place. Ne crée jamais de
     * session (dates arbitraires à éviter pour un déclenchement
     * automatique).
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
                    continue; // complète
                }
            }
            $candidates[] = $s;
        }

        if (empty($candidates)) {
            return null;
        }

        // Priorité à la session future la plus proche.
        $futuresessions = array_filter($candidates, function ($s) use ($now) {
            return !empty($s->date_debut_globale) && $s->date_debut_globale >= $now;
        });
        if (!empty($futuresessions)) {
            usort($futuresessions, function ($a, $b) {
                return $a->date_debut_globale <=> $b->date_debut_globale;
            });
            return reset($futuresessions);
        }

        // Sinon, la plus récemment créée avec de la place.
        usort($candidates, function ($a, $b) {
            return $b->date_creation <=> $a->date_creation;
        });
        return reset($candidates);
    }
}
