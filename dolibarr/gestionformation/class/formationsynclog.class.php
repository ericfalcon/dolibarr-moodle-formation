<?php
/**
 * Journal de synchronisation (llx_formation_sync_log) : trace des
 * détections (tiers fermé, session expirée) et des actions validées
 * par un humain (suspension de company).
 */

require_once DOL_DOCUMENT_ROOT . '/core/class/commonobject.class.php';

class FormationSyncLog extends CommonObject
{
    public $table_element = 'formation_sync_log';
    public $element = 'formation_sync_log';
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
        'type_action' => [
            'type' => 'varchar(64)', 'label' => 'TypeAction', 'enabled' => 1,
            'visible' => 1, 'notnull' => 1, 'index' => 1, 'position' => 10,
        ],
        'fk_objet_source' => [
            'type' => 'integer', 'label' => 'ObjetSource', 'enabled' => 1,
            'visible' => 1, 'notnull' => 0, 'position' => 20,
        ],
        'fk_objet_cible' => [
            'type' => 'integer', 'label' => 'ObjetCible', 'enabled' => 1,
            'visible' => 1, 'notnull' => 0, 'position' => 30,
        ],
        'fk_user' => [
            'type' => 'integer:User:user/class/user.class.php', 'label' => 'User', 'enabled' => 1,
            'visible' => 1, 'notnull' => 0, 'position' => 40,
        ],
        'date_action' => [
            'type' => 'datetime', 'label' => 'DateAction', 'enabled' => 1,
            'visible' => 1, 'notnull' => 1, 'position' => 50,
        ],
        'resultat' => [
            'type' => 'text', 'label' => 'Resultat', 'enabled' => 1,
            'visible' => 1, 'notnull' => 0, 'position' => 60,
        ],
    ];

    public $rowid;
    public $entity;
    public $type_action;
    public $fk_objet_source;
    public $fk_objet_cible;
    public $fk_user;
    public $date_action;
    public $resultat;

    public function __construct(DoliDB $db)
    {
        $this->db = $db;
    }

    public function create(User $user, $notrigger = 0)
    {
        if (empty($this->date_action)) {
            $this->date_action = dol_now();
        }
        if (empty($this->fk_user)) {
            $this->fk_user = $user->id;
        }
        return $this->createCommon($user, $notrigger);
    }

    public function fetch($id, $ref = null)
    {
        return $this->fetchCommon($id, $ref);
    }
}
