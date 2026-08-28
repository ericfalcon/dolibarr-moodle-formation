<?php
/**
 * Trace de rollover (llx_formation_session_rollover). Simple journal
 * d'audit — aucune logique métier ici, le rollover lui-même vit dans
 * session_card.php (formulaire + traitement).
 */

require_once DOL_DOCUMENT_ROOT . '/core/class/commonobject.class.php';

class FormationSessionRollover extends CommonObject
{
    public $table_element = 'formation_session_rollover';
    public $element = 'formation_session_rollover';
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
        'fk_session_source' => [
            'type' => 'integer:FormationSession:gestionformation/class/formationsession.class.php', 'label' => 'SessionSource', 'enabled' => 1,
            'visible' => 1, 'notnull' => 1, 'index' => 1, 'position' => 10,
        ],
        'fk_session_cible' => [
            'type' => 'integer:FormationSession:gestionformation/class/formationsession.class.php', 'label' => 'SessionCible', 'enabled' => 1,
            'visible' => 1, 'notnull' => 1, 'index' => 1, 'position' => 20,
        ],
        'date_rollover' => [
            'type' => 'datetime', 'label' => 'DateRollover', 'enabled' => 1,
            'visible' => 1, 'notnull' => 1, 'position' => 30,
        ],
        'fk_user_action' => [
            'type' => 'integer:User:user/class/user.class.php', 'label' => 'UserAction', 'enabled' => 1,
            'visible' => 1, 'notnull' => 1, 'position' => 40,
        ],
        'nb_inscriptions_reportees' => [
            'type' => 'integer', 'label' => 'NbInscriptionsReportees', 'enabled' => 1,
            'visible' => 1, 'notnull' => 0, 'default' => 0, 'position' => 50,
        ],
    ];

    public $rowid;
    public $entity;
    public $fk_session_source;
    public $fk_session_cible;
    public $date_rollover;
    public $fk_user_action;
    public $nb_inscriptions_reportees;

    public function __construct(DoliDB $db)
    {
        $this->db = $db;
    }

    public function create(User $user, $notrigger = 0)
    {
        if (empty($this->date_rollover)) {
            $this->date_rollover = dol_now();
        }
        if (empty($this->fk_user_action)) {
            $this->fk_user_action = $user->id;
        }
        return $this->createCommon($user, $notrigger);
    }

    public function fetch($id, $ref = null)
    {
        return $this->fetchCommon($id, $ref);
    }

    /**
     * Historique des rollovers pour une session (source ou cible),
     * plus récent en premier.
     * @return FormationSessionRollover[]
     */
    public function fetchAllForSession(int $sessionid): array
    {
        $result = [];
        $sql = 'SELECT rowid FROM ' . MAIN_DB_PREFIX . $this->table_element;
        $sql .= ' WHERE (fk_session_source = ' . (int) $sessionid . ' OR fk_session_cible = ' . (int) $sessionid . ')';
        $sql .= ' AND entity IN (' . getEntity($this->element) . ')';
        $sql .= ' ORDER BY date_rollover DESC';

        $resql = $this->db->query($sql);
        if ($resql) {
            while ($obj = $this->db->fetch_object($resql)) {
                $rollover = new self($this->db);
                $rollover->fetch($obj->rowid);
                $result[] = $rollover;
            }
        }
        return $result;
    }
}
