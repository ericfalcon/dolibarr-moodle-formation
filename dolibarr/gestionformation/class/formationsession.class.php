<?php
/**
 * Classe métier de l'objet Session (llx_formation_session).
 * Porte les dates globales et, le cas échéant, le groupe Moodle rattaché.
 */

require_once DOL_DOCUMENT_ROOT . '/core/class/commonobject.class.php';

class FormationSession extends CommonObject
{
    public $table_element = 'formation_session';
    public $element = 'formation_session';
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
        'fk_formation' => [
            'type' => 'integer:Formation:gestionformation/class/formation.class.php', 'label' => 'Formation', 'enabled' => 1,
            'visible' => 1, 'notnull' => 1, 'index' => 1, 'position' => 10,
        ],
        'ref' => [
            'type' => 'varchar(64)', 'label' => 'Ref', 'enabled' => 1,
            'visible' => 1, 'notnull' => 1, 'showoncombobox' => 1, 'position' => 20,
        ],
        'date_debut_globale' => [
            'type' => 'date', 'label' => 'DateStart', 'enabled' => 1,
            'visible' => 1, 'notnull' => 0, 'position' => 30,
        ],
        'date_fin_globale' => [
            'type' => 'date', 'label' => 'DateEnd', 'enabled' => 1,
            'visible' => 1, 'notnull' => 0, 'position' => 40,
        ],
        'fk_moodle_group' => [
            'type' => 'integer', 'label' => 'MoodleGroupId', 'enabled' => 1,
            'visible' => 1, 'notnull' => 0, 'position' => 50,
            'help' => 'Optionnel : uniquement si la formation rattachée a une composante distancielle ou mixte',
        ],
        'moodle_group_name' => [
            'type' => 'varchar(255)', 'label' => 'GroupName', 'enabled' => 1,
            'visible' => 1, 'notnull' => 0, 'position' => 60,
        ],
        'effectif_max' => [
            'type' => 'integer', 'label' => 'MaxAttendees', 'enabled' => 1,
            'visible' => 1, 'notnull' => 0, 'position' => 70,
        ],
        'bpf_activite' => [
            'type' => 'varchar(24)', 'label' => 'BpfActivite', 'enabled' => 1,
            'visible' => 0, 'notnull' => 1, 'default' => 'propre', 'position' => 80,
        ],
        'fk_soc_donneur_ordre' => [
            'type' => 'integer:Societe:societe/class/societe.class.php', 'label' => 'BpfDonneurOrdre', 'enabled' => 1,
            'visible' => 0, 'notnull' => 0, 'position' => 81,
        ],
        'fk_soc_soustraitant' => [
            'type' => 'integer:Societe:societe/class/societe.class.php', 'label' => 'BpfSousTraitant', 'enabled' => 1,
            'visible' => 0, 'notnull' => 0, 'position' => 82,
        ],
        'montant_soustraitance_ht' => [
            'type' => 'price', 'label' => 'BpfMontantSousTraitance', 'enabled' => 1,
            'visible' => 0, 'notnull' => 0, 'position' => 83,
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
        'fk_user_modif' => [
            'type' => 'integer:User:user/class/user.class.php', 'label' => 'UserModif', 'enabled' => 1,
            'visible' => -2, 'notnull' => 0, 'position' => 511,
        ],
        'statut' => [
            'type' => 'integer', 'label' => 'Status', 'enabled' => 1,
            'visible' => 2, 'notnull' => 1, 'default' => 1, 'index' => 1, 'position' => 1000,
            'arrayofkeyval' => [0 => 'Draft', 1 => 'Active', 9 => 'Archived'],
        ],
    ];

    public $rowid;
    public $entity;
    public $fk_formation;
    public $ref;
    public $date_debut_globale;
    public $date_fin_globale;
    public $fk_moodle_group;
    public $moodle_group_name;
    public $effectif_max;
    public $bpf_activite;
    public $fk_soc_donneur_ordre;
    public $fk_soc_soustraitant;
    public $montant_soustraitance_ht;
    public $date_creation;
    public $tms;
    public $fk_user_creat;
    public $fk_user_modif;
    public $statut;

    public function __construct(DoliDB $db)
    {
        $this->db = $db;
    }

    public function create(User $user, $notrigger = 0)
    {
        $this->date_creation = dol_now();
        if (empty($this->bpf_activite)) {
            $this->bpf_activite = 'propre';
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
     * Liste des sessions d'une formation donnée, plus récentes en premier.
     * @return FormationSession[]
     */
    public function fetchAllForFormation(int $fkformation): array
    {
        $result = [];
        $sql = 'SELECT rowid FROM ' . MAIN_DB_PREFIX . $this->table_element;
        $sql .= ' WHERE fk_formation = ' . (int) $fkformation;
        $sql .= ' AND entity IN (' . getEntity($this->element) . ')';
        $sql .= ' ORDER BY date_debut_globale DESC';

        $resql = $this->db->query($sql);
        if ($resql) {
            while ($obj = $this->db->fetch_object($resql)) {
                $session = new self($this->db);
                $session->fetch($obj->rowid);
                $result[] = $session;
            }
        }
        return $result;
    }
}
