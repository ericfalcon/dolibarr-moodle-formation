<?php
/**
 * Classe métier de l'objet Inscription (llx_formation_inscription).
 * Le lien Moodle (fk_moodle_userid, fk_moodle_enrolment_id) reste
 * optionnel : une inscription sur une session 100% présentielle n'a
 * jamais besoin d'appeler l'API Moodle.
 */

require_once DOL_DOCUMENT_ROOT . '/core/class/commonobject.class.php';

class FormationInscription extends CommonObject
{
    public $table_element = 'formation_inscription';
    public $element = 'formation_inscription';
    public $picto = 'user';
    public $ismultientitymanaged = 1;

    public $fields = [
        'rowid' => [
            'type' => 'integer', 'label' => 'ID', 'enabled' => 1,
            'visible' => -2, 'notnull' => 1, 'index' => 1, 'position' => 1,
        ],
        'entity' => [
            'type' => 'integer', 'label' => 'Entity', 'enabled' => 1,
            'visible' => 0, 'notnull' => 1, 'default' => 1, 'index' => 1, 'position' => 5,
        ],
        'fk_session' => [
            'type' => 'integer:FormationSession:gestionformation/class/formationsession.class.php', 'label' => 'Session', 'enabled' => 1,
            'visible' => 1, 'notnull' => 1, 'index' => 1, 'position' => 10,
        ],
        'fk_contact' => [
            'type' => 'integer:Contact:contact/class/contact.class.php', 'label' => 'Contact', 'enabled' => 1,
            'visible' => 1, 'notnull' => 0, 'index' => 1, 'position' => 20,
        ],
        'email' => [
            'type' => 'mail', 'label' => 'Email', 'enabled' => 1,
            'visible' => 1, 'notnull' => 1, 'position' => 30,
        ],
        'firstname' => [
            'type' => 'varchar(128)', 'label' => 'Firstname', 'enabled' => 1,
            'visible' => 1, 'notnull' => 0, 'position' => 40,
        ],
        'lastname' => [
            'type' => 'varchar(128)', 'label' => 'Lastname', 'enabled' => 1,
            'visible' => 1, 'notnull' => 0, 'position' => 50,
        ],
        'statut' => [
            'type' => 'varchar(16)', 'label' => 'Status', 'enabled' => 1,
            'visible' => 1, 'notnull' => 1, 'default' => 'inscrit', 'position' => 60,
            'arrayofkeyval' => [
                'inscrit' => 'StatutInscrit',
                'present' => 'StatutPresent',
                'absent'  => 'StatutAbsent',
                'abandon' => 'StatutAbandon',
                'termine' => 'StatutTermine',
            ],
        ],
        'fk_moodle_userid' => [
            'type' => 'integer', 'label' => 'MoodleUserId', 'enabled' => 1,
            'visible' => 1, 'notnull' => 0, 'position' => 70,
        ],
        'fk_moodle_enrolment_id' => [
            'type' => 'integer', 'label' => 'MoodleEnrolmentId', 'enabled' => 1,
            'visible' => 0, 'notnull' => 0, 'position' => 80,
        ],
        'attestation_entree_envoyee' => [
            'type' => 'integer', 'label' => 'AttestationEntreeEnvoyee', 'enabled' => 1,
            'visible' => 0, 'notnull' => 0, 'default' => 0, 'position' => 85,
        ],
        'attestation_fin_envoyee' => [
            'type' => 'integer', 'label' => 'AttestationFinEnvoyee', 'enabled' => 1,
            'visible' => 0, 'notnull' => 0, 'default' => 0, 'position' => 86,
        ],
        'token' => [
            'type' => 'varchar(64)', 'label' => 'Token', 'enabled' => 1,
            'visible' => 0, 'notnull' => 0, 'index' => 1, 'position' => 90,
            'help' => 'Utilisé pour le lien d\'émargement self-service (QR code)',
        ],
        'bpf_activite' => [
            'type' => 'varchar(24)', 'label' => 'BpfActivite', 'enabled' => 1,
            'visible' => 0, 'notnull' => 0, 'position' => 90,
        ],
        'fk_soc_donneur_ordre' => [
            'type' => 'integer:Societe:societe/class/societe.class.php', 'label' => 'BpfDonneurOrdre', 'enabled' => 1,
            'visible' => 0, 'notnull' => 0, 'position' => 91,
        ],
        'bpf_type_stagiaire' => [
            'type' => 'varchar(24)', 'label' => 'BpfTypeStagiaire', 'enabled' => 1,
            'visible' => 0, 'notnull' => 0, 'position' => 92,
        ],
        'bpf_financement' => [
            'type' => 'varchar(32)', 'label' => 'BpfFinancement', 'enabled' => 1,
            'visible' => 0, 'notnull' => 0, 'position' => 93,
        ],
        'montant_ht' => [
            'type' => 'price', 'label' => 'BpfMontantHt', 'enabled' => 1,
            'visible' => 0, 'notnull' => 0, 'position' => 94,
        ],
        'heures_realisees' => [
            'type' => 'double(8,2)', 'label' => 'HeuresRealisees', 'enabled' => 1,
            'visible' => 0, 'notnull' => 0, 'position' => 95,
        ],
        'date_creation' => [
            'type' => 'datetime', 'label' => 'DateCreation', 'enabled' => 1,
            'visible' => -2, 'notnull' => 1, 'position' => 500,
        ],
        'tms' => [
            'type' => 'timestamp', 'label' => 'DateModification', 'enabled' => 1,
            'visible' => -2, 'notnull' => 0, 'position' => 501,
        ],
        'fk_user_creat' => [
            'type' => 'integer:User:user/class/user.class.php', 'label' => 'UserAuthor', 'enabled' => 1,
            'visible' => -2, 'notnull' => 1, 'position' => 510,
        ],
    ];

    public $rowid;
    public $entity;
    public $fk_session;
    public $fk_contact;
    public $email;
    public $firstname;
    public $lastname;
    public $statut;
    public $fk_moodle_userid;
    public $fk_moodle_enrolment_id;
    public $attestation_entree_envoyee;
    public $attestation_fin_envoyee;
    public $token;
    public $bpf_activite;
    public $fk_soc_donneur_ordre;
    public $bpf_type_stagiaire;
    public $bpf_financement;
    public $montant_ht;
    public $heures_realisees;
    public $date_creation;
    public $tms;
    public $fk_user_creat;

    public function __construct(DoliDB $db)
    {
        $this->db = $db;
    }

    public function create(User $user, $notrigger = 0)
    {
        $this->date_creation = dol_now();
        if (empty($this->statut)) {
            $this->statut = 'inscrit';
        }
        if (empty($this->token)) {
            $this->token = bin2hex(random_bytes(24));
        }
        return $this->createCommon($user, $notrigger);
    }

    public function fetch($id, $ref = null)
    {
        return $this->fetchCommon($id, $ref);
    }

    public function update(User $user, $notrigger = 0)
    {
        return $this->updateCommon($user, $notrigger);
    }

    public function delete(User $user, $notrigger = 0)
    {
        return $this->deleteCommon($user, $notrigger);
    }

    /**
     * Retourne le token, en le générant et le persistant si l'inscription
     * a été créée avant l'introduction du lien self-service (rétro-
     * compatibilité, sans script de migration à faire tourner à part).
     */
    public function getOrCreateToken(User $user): string
    {
        if (empty($this->token)) {
            $this->token = bin2hex(random_bytes(24));
            $this->update($user);
        }
        return $this->token;
    }

    /**
     * Liste des inscriptions d'une session donnée.
     * @return FormationInscription[]
     */
    public function fetchAllForSession(int $fksession): array
    {
        $result = [];
        $sql = 'SELECT rowid FROM ' . MAIN_DB_PREFIX . $this->table_element;
        $sql .= ' WHERE fk_session = ' . (int) $fksession;
        $sql .= ' AND entity IN (' . getEntity($this->element) . ')';
        $sql .= ' ORDER BY lastname ASC';

        $resql = $this->db->query($sql);
        if ($resql) {
            while ($obj = $this->db->fetch_object($resql)) {
                $inscription = new self($this->db);
                $inscription->fetch($obj->rowid);
                $result[] = $inscription;
            }
        }
        return $result;
    }

    /**
     * Recherche une inscription par son token self-service. Retourne
     * null si aucun token ne correspond (jamais d'erreur SQL levée pour
     * ne rien révéler de plus qu'un simple "lien invalide" côté public).
     */
    public function fetchByToken(string $token): ?self
    {
        if (empty($token)) {
            return null;
        }
        $sql = 'SELECT rowid FROM ' . MAIN_DB_PREFIX . $this->table_element;
        $sql .= " WHERE token = '" . $this->db->escape($token) . "'";
        $sql .= ' AND entity IN (' . getEntity($this->element) . ')';

        $resql = $this->db->query($sql);
        if ($resql && $this->db->num_rows($resql) > 0) {
            $obj = $this->db->fetch_object($resql);
            $inscription = new self($this->db);
            if ($inscription->fetch($obj->rowid) > 0) {
                return $inscription;
            }
        }
        return null;
    }
}
