<?php
/**
 * Classe métier de l'objet Séance (llx_formation_seance).
 * Occurrence physique d'une session : présentiel ou distanciel synchrone.
 * Une session peut avoir plusieurs séances (ex. plusieurs regroupements
 * présentiels autour d'un même groupe Moodle continu pour une formation mixte).
 */

require_once DOL_DOCUMENT_ROOT . '/core/class/commonobject.class.php';

class FormationSeance extends CommonObject
{
    public $table_element = 'formation_seance';
    public $element = 'formation_seance';
    public $picto = 'generic';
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
        'numero_seance' => [
            'type' => 'integer', 'label' => 'NumeroSeance', 'enabled' => 1,
            'visible' => 1, 'notnull' => 1, 'default' => 1, 'position' => 20,
        ],
        'date_seance' => [
            'type' => 'date', 'label' => 'DateSeance', 'enabled' => 1,
            'visible' => 1, 'notnull' => 1, 'position' => 30,
        ],
        'heure_debut' => [
            'type' => 'varchar(8)', 'label' => 'HeureDebut', 'enabled' => 1,
            'visible' => 1, 'notnull' => 0, 'position' => 40,
        ],
        'heure_fin' => [
            'type' => 'varchar(8)', 'label' => 'HeureFin', 'enabled' => 1,
            'visible' => 1, 'notnull' => 0, 'position' => 50,
        ],
        'lieu' => [
            'type' => 'varchar(255)', 'label' => 'Lieu', 'enabled' => 1,
            'visible' => 1, 'notnull' => 0, 'position' => 60,
        ],
        'fk_formateur' => [
            'type' => 'integer:User:user/class/user.class.php', 'label' => 'Formateur', 'enabled' => 1,
            'visible' => 1, 'notnull' => 0, 'position' => 70,
        ],
        'type_seance' => [
            'type' => 'varchar(24)', 'label' => 'TypeSeance', 'enabled' => 1,
            'visible' => 1, 'notnull' => 1, 'default' => 'presentiel', 'position' => 80,
            'arrayofkeyval' => [
                'presentiel' => 'TypeSeancePresentiel',
                'distanciel_synchrone' => 'TypeSeanceDistancielSynchrone',
            ],
        ],
        'rappel_envoye' => [
            'type' => 'integer', 'label' => 'RappelEnvoye', 'enabled' => 1,
            'visible' => 0, 'notnull' => 0, 'default' => 0, 'position' => 85,
        ],
        'date_creation' => [
            'type' => 'datetime', 'label' => 'DateCreation', 'enabled' => 1,
            'visible' => -2, 'notnull' => 1, 'position' => 500,
        ],
        'fk_user_creat' => [
            'type' => 'integer:User:user/class/user.class.php', 'label' => 'UserAuthor', 'enabled' => 1,
            'visible' => -2, 'notnull' => 1, 'position' => 510,
        ],
    ];

    public $rowid;
    public $entity;
    public $fk_session;
    public $numero_seance;
    public $date_seance;
    public $heure_debut;
    public $heure_fin;
    public $lieu;
    public $fk_formateur;
    public $type_seance;
    public $rappel_envoye;
    public $date_creation;
    public $fk_user_creat;

    public function __construct(DoliDB $db)
    {
        $this->db = $db;
    }

    public function create(User $user, $notrigger = 0)
    {
        $this->date_creation = dol_now();
        if (empty($this->type_seance)) {
            $this->type_seance = 'presentiel';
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
     * Liste des séances d'une session donnée, dans l'ordre chronologique.
     * @return FormationSeance[]
     */
    public function fetchAllForSession(int $fksession): array
    {
        $result = [];
        $sql = 'SELECT rowid FROM ' . MAIN_DB_PREFIX . $this->table_element;
        $sql .= ' WHERE fk_session = ' . (int) $fksession;
        $sql .= ' AND entity IN (' . getEntity($this->element) . ')';
        $sql .= ' ORDER BY numero_seance ASC, date_seance ASC';

        $resql = $this->db->query($sql);
        if ($resql) {
            while ($obj = $this->db->fetch_object($resql)) {
                $seance = new self($this->db);
                $seance->fetch($obj->rowid);
                $result[] = $seance;
            }
        }
        return $result;
    }

    /**
     * Enregistre la signature du formateur pour cette séance (remplace
     * une signature précédente). Les colonnes de signature sont hors de
     * $fields pour ne pas charger l'image à chaque fetch() de séance.
     *
     * @param User               $user Utilisateur Dolibarr qui signe
     * @param FormationSignature $sig  Signature déjà validée
     * @return bool
     */
    public function setFormateurSignature(User $user, FormationSignature $sig): bool
    {
        $sql = 'UPDATE ' . MAIN_DB_PREFIX . $this->table_element . ' SET';
        $sql .= " formateur_signature_png = '" . $this->db->escape($sig->base64) . "',";
        $sql .= " formateur_signature_sha256 = '" . $this->db->escape($sig->sha256) . "',";
        $sql .= " formateur_signature_date = '" . $this->db->idate(dol_now()) . "',";
        $sql .= ' fk_user_signature_formateur = ' . (int) $user->id;
        $sql .= ' WHERE rowid = ' . (int) $this->id;

        if (!$this->db->query($sql)) {
            $this->error = $this->db->lasterror();
            return false;
        }
        return true;
    }

    /**
     * Signature du formateur pour cette séance.
     *
     * @return array{png:string,sha256:string,date:int,fk_user:int}|null null si non signée
     */
    public function fetchFormateurSignature(): ?array
    {
        $sql = 'SELECT formateur_signature_png, formateur_signature_sha256, formateur_signature_date, fk_user_signature_formateur';
        $sql .= ' FROM ' . MAIN_DB_PREFIX . $this->table_element . ' WHERE rowid = ' . (int) $this->id;
        $resql = $this->db->query($sql);
        $obj = $resql ? $this->db->fetch_object($resql) : null;
        if (!$obj || empty($obj->formateur_signature_png)) {
            return null;
        }
        return [
            'png'     => $obj->formateur_signature_png,
            'sha256'  => $obj->formateur_signature_sha256,
            'date'    => $this->db->jdate($obj->formateur_signature_date),
            'fk_user' => (int) $obj->fk_user_signature_formateur,
        ];
    }
}
