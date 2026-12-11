<?php
/**
 * Classe métier de l'objet Émargement (llx_formation_emargement).
 * date_heure_signature est toujours un horodatage serveur (dol_now()),
 * jamais une valeur saisie par l'utilisateur — c'est ce qui en fait une
 * preuve exploitable (cf. cahier des charges section 5.4 et 5.8).
 */

require_once DOL_DOCUMENT_ROOT . '/core/class/commonobject.class.php';

class FormationEmargement extends CommonObject
{
    public $table_element = 'formation_emargement';
    public $element = 'formation_emargement';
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
        'fk_seance' => [
            'type' => 'integer:FormationSeance:gestionformation/class/formationseance.class.php', 'label' => 'Seance', 'enabled' => 1,
            'visible' => 1, 'notnull' => 1, 'index' => 1, 'position' => 10,
        ],
        'fk_inscription' => [
            'type' => 'integer:FormationInscription:gestionformation/class/formationinscription.class.php', 'label' => 'Inscription', 'enabled' => 1,
            'visible' => 1, 'notnull' => 1, 'position' => 20,
        ],
        'date_heure_signature' => [
            'type' => 'datetime', 'label' => 'DateHeureSignature', 'enabled' => 1,
            'visible' => 1, 'notnull' => 1, 'position' => 30,
        ],
        'methode' => [
            'type' => 'varchar(24)', 'label' => 'Methode', 'enabled' => 1,
            'visible' => 1, 'notnull' => 1, 'default' => 'manuel_formateur', 'position' => 40,
            'arrayofkeyval' => [
                'manuel_formateur' => 'MethodeManuelFormateur',
                'qrcode' => 'MethodeQrcode',
                'distanciel_log' => 'MethodeDistancielLog',
            ],
        ],
        'ip_signature' => [
            'type' => 'varchar(64)', 'label' => 'IpSignature', 'enabled' => 1,
            'visible' => 0, 'notnull' => 0, 'position' => 50,
        ],
        'duree_secondes' => [
            'type' => 'integer', 'label' => 'DureeSecondes', 'enabled' => 1,
            'visible' => 1, 'notnull' => 0, 'position' => 55,
            'help' => 'Durée de connexion estimée (secondes) — uniquement pour methode=distanciel_log',
        ],
        'fk_user_creat' => [
            'type' => 'integer:User:user/class/user.class.php', 'label' => 'UserAuthor', 'enabled' => 1,
            'visible' => -2, 'notnull' => 1, 'position' => 510,
        ],
    ];

    public $rowid;
    public $entity;
    public $fk_seance;
    public $fk_inscription;
    public $date_heure_signature;
    public $methode;
    public $ip_signature;
    public $duree_secondes;
    public $fk_user_creat;

    public function __construct(DoliDB $db)
    {
        $this->db = $db;
    }

    public function create(User $user, $notrigger = 0)
    {
        if (empty($this->date_heure_signature)) {
            $this->date_heure_signature = dol_now();
        }
        if (empty($this->methode)) {
            $this->methode = 'manuel_formateur';
        }
        return $this->createCommon($user, $notrigger);
    }

    public function fetch($id, $ref = null)
    {
        return $this->fetchCommon($id, $ref);
    }

    public function delete(User $user, $notrigger = 0)
    {
        return $this->deleteCommon($user, $notrigger);
    }

    /**
     * Émargements existants pour une séance, indexés par fk_inscription
     * (pratique pour cocher rapidement les présents déjà enregistrés).
     * @return array<int,FormationEmargement>
     */
    public function fetchAllForSeance(int $fkseance): array
    {
        $result = [];
        $sql = 'SELECT rowid FROM ' . MAIN_DB_PREFIX . $this->table_element;
        $sql .= ' WHERE fk_seance = ' . (int) $fkseance;
        $sql .= ' AND entity IN (' . getEntity($this->element) . ')';

        $resql = $this->db->query($sql);
        if ($resql) {
            while ($obj = $this->db->fetch_object($resql)) {
                $emargement = new self($this->db);
                $emargement->fetch($obj->rowid);
                $result[$emargement->fk_inscription] = $emargement;
            }
        }
        return $result;
    }

    /**
     * Ajoute la signature manuscrite à cet émargement. Colonnes hors de
     * $fields : l'image n'est chargée que lorsqu'on en a besoin.
     *
     * @param FormationSignature $sig       Signature déjà validée
     * @param string|null        $useragent Navigateur utilisé
     * @return bool
     */
    public function setSignature(FormationSignature $sig, ?string $useragent = null): bool
    {
        $sql = 'UPDATE ' . MAIN_DB_PREFIX . $this->table_element . ' SET';
        $sql .= " signature_png = '" . $this->db->escape($sig->base64) . "',";
        $sql .= " signature_sha256 = '" . $this->db->escape($sig->sha256) . "',";
        $sql .= ' user_agent = ' . ($useragent ? "'" . $this->db->escape(dol_trunc($useragent, 255, 'right', 'UTF-8', 1)) . "'" : 'NULL');
        $sql .= ' WHERE rowid = ' . (int) $this->id;

        if (!$this->db->query($sql)) {
            $this->error = $this->db->lasterror();
            return false;
        }
        return true;
    }

    /**
     * Signatures des participants d'une séance, indexées par fk_inscription.
     *
     * @param int $fkseance
     * @return array<int,array{png:string,sha256:string}>
     */
    public function fetchSignaturesForSeance(int $fkseance): array
    {
        $result = [];
        $sql = 'SELECT fk_inscription, signature_png, signature_sha256 FROM ' . MAIN_DB_PREFIX . $this->table_element;
        $sql .= ' WHERE fk_seance = ' . (int) $fkseance . ' AND signature_png IS NOT NULL';
        $sql .= ' AND entity IN (' . getEntity($this->element) . ')';

        $resql = $this->db->query($sql);
        if ($resql) {
            while ($obj = $this->db->fetch_object($resql)) {
                $result[(int) $obj->fk_inscription] = ['png' => $obj->signature_png, 'sha256' => $obj->signature_sha256];
            }
        }
        return $result;
    }
}
