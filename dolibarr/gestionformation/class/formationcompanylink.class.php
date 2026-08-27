<?php
/**
 * Classe métier de l'objet CompanyLink (llx_formation_company_link).
 * Mapping strict : un tiers Dolibarr correspond à au plus une Company
 * IOMAD (contrainte unique sur fk_soc).
 */

require_once DOL_DOCUMENT_ROOT . '/core/class/commonobject.class.php';

class FormationCompanyLink extends CommonObject
{
    public $table_element = 'formation_company_link';
    public $element = 'formation_company_link';
    public $picto = 'company';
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
        'fk_soc' => [
            'type' => 'integer:Societe:societe/class/societe.class.php', 'label' => 'ThirdParty', 'enabled' => 1,
            'visible' => 1, 'notnull' => 1, 'index' => 1, 'position' => 10,
        ],
        'fk_iomad_companyid' => [
            'type' => 'integer', 'label' => 'IomadCompanyId', 'enabled' => 1,
            'visible' => 1, 'notnull' => 1, 'position' => 20,
        ],
        'company_shortname' => [
            'type' => 'varchar(255)', 'label' => 'CompanyShortname', 'enabled' => 1,
            'visible' => 1, 'notnull' => 0, 'position' => 30,
        ],
        'statut' => [
            'type' => 'varchar(16)', 'label' => 'Status', 'enabled' => 1,
            'visible' => 1, 'notnull' => 1, 'default' => 'actif', 'position' => 40,
            'arrayofkeyval' => [
                'actif' => 'StatutActif',
                'a_suspendre' => 'StatutASuspendre',
                'suspendu' => 'StatutSuspendu',
                'a_supprimer' => 'StatutASupprimer',
            ],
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
    public $fk_soc;
    public $fk_iomad_companyid;
    public $company_shortname;
    public $statut;
    public $date_creation;
    public $fk_user_creat;

    public function __construct(DoliDB $db)
    {
        $this->db = $db;
    }

    public function create(User $user, $notrigger = 0)
    {
        $this->date_creation = dol_now();
        if (empty($this->statut)) {
            $this->statut = 'actif';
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
     * Recherche le lien existant pour un tiers donné (0 ou 1 résultat,
     * cf. contrainte unique sur fk_soc).
     */
    public function fetchBySoc(int $fksoc): ?self
    {
        $sql = 'SELECT rowid FROM ' . MAIN_DB_PREFIX . $this->table_element;
        $sql .= ' WHERE fk_soc = ' . (int) $fksoc;
        $sql .= ' AND entity IN (' . getEntity($this->element) . ')';

        $resql = $this->db->query($sql);
        if ($resql && $this->db->num_rows($resql) > 0) {
            $obj = $this->db->fetch_object($resql);
            $link = new self($this->db);
            if ($link->fetch($obj->rowid) > 0) {
                return $link;
            }
        }
        return null;
    }
}
