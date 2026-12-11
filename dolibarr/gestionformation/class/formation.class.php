<?php
/**
 * Classe métier de l'objet Formation.
 * Repose sur CommonObject pour bénéficier du CRUD générique standard
 * de Dolibarr (create/fetch/update/delete/fetchAll).
 *
 * Rappel de conception : fk_moodle_course est TOUJOURS optionnel.
 * Une formation modalite='presentiel' n'a jamais besoin d'un cours Moodle.
 */

require_once DOL_DOCUMENT_ROOT . '/core/class/commonobject.class.php';

class Formation extends CommonObject
{
    /** @var string Nom de table sans le préfixe llx_ */
    public $table_element = 'formation';

    /** @var string Nom de l'élément (utilisé par les triggers, hooks...) */
    public $element = 'formation';

    /** @var string Clé primaire */
    public $picto = 'generic';

    /** @var int Utilise-t-on des tags catégorie (non) */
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
        'ref' => [
            'type' => 'varchar(64)', 'label' => 'Ref', 'enabled' => 1,
            'visible' => 4, 'notnull' => 1, 'showoncombobox' => 1, 'position' => 10,
        ],
        'label' => [
            'type' => 'varchar(255)', 'label' => 'Label', 'enabled' => 1,
            'visible' => 1, 'notnull' => 1, 'showoncombobox' => 2, 'position' => 20,
        ],
        'modalite' => [
            'type' => 'varchar(16)', 'label' => 'Modalite', 'enabled' => 1,
            'visible' => 1, 'notnull' => 1, 'default' => 'presentiel', 'position' => 30,
            'arrayofkeyval' => [
                'presentiel' => 'ModalitePresentiel',
                'distanciel' => 'ModaliteDistanciel',
                'mixte'      => 'ModaliteMixte',
            ],
        ],
        'fk_product' => [
            'type' => 'integer:Product:product/class/product.class.php', 'label' => 'Product', 'enabled' => 1,
            'visible' => 1, 'notnull' => 0, 'position' => 40,
        ],
        'fk_moodle_course' => [
            'type' => 'integer', 'label' => 'MoodleCourseId', 'enabled' => 1,
            'visible' => 1, 'notnull' => 0, 'position' => 50,
            'help' => 'Optionnel : uniquement renseigné si la formation a une composante distancielle ou mixte',
        ],
        'description' => [
            'type' => 'text', 'label' => 'Description', 'enabled' => 1,
            'visible' => 3, 'notnull' => 0, 'position' => 60,
        ],
        'duree' => [
            'type' => 'varchar(64)', 'label' => 'Duree', 'enabled' => 1,
            'visible' => 1, 'notnull' => 0, 'position' => 70,
        ],
        'duree_heures' => [
            'type' => 'double(8,2)', 'label' => 'DureeHeures', 'enabled' => 1,
            'visible' => 0, 'notnull' => 0, 'position' => 95,
        ],
        'bpf_objectif' => [
            'type' => 'varchar(32)', 'label' => 'BpfObjectif', 'enabled' => 1,
            'visible' => 0, 'notnull' => 0, 'position' => 96,
        ],
        'nsf_code' => [
            'type' => 'varchar(8)', 'label' => 'NsfCode', 'enabled' => 1,
            'visible' => 0, 'notnull' => 0, 'position' => 97,
        ],
        'nsf_libelle' => [
            'type' => 'varchar(128)', 'label' => 'NsfLibelle', 'enabled' => 1,
            'visible' => 0, 'notnull' => 0, 'position' => 98,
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
    public $ref;
    public $label;
    public $modalite;
    public $fk_product;
    public $fk_moodle_course;
    public $description;
    public $duree;
    public $duree_heures;
    public $bpf_objectif;
    public $nsf_code;
    public $nsf_libelle;
    public $date_creation;
    public $tms;
    public $fk_user_creat;
    public $fk_user_modif;
    public $statut;

    public function __construct(DoliDB $db)
    {
        $this->db = $db;
    }

    /**
     * Indique si cette formation a une composante e-learning
     * (donc potentiellement un cours Moodle rattaché).
     */
    public function hasElearningComponent(): bool
    {
        return in_array($this->modalite, ['distanciel', 'mixte'], true);
    }

    /**
     * Création — délègue au CRUD générique de CommonObject.
     */
    public function create(User $user, $notrigger = 0)
    {
        $this->date_creation = dol_now();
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
}
