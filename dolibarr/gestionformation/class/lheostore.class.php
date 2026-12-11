<?php
/**
 * Stockage en base (llx_formation_lheo) du catalogue de l'éditeur LHEO
 * embarqué. L'éditeur garde son catalogue dans le localStorage du
 * navigateur ; lheo.php l'y recopie depuis la base à l'ouverture et
 * renvoie ici le catalogue modifié.
 */
class LheoStore
{
    /** Identifiant de fiche accepté (format de uid() dans l'éditeur, plus marge). */
    public const ID_PATTERN = '/^[A-Za-z0-9_-]{1,64}$/';

    /** @var DoliDB */
    private $db;

    /** @var int */
    private $entity;

    /** @var string */
    public $error = '';

    public function __construct($db, int $entity = 1)
    {
        $this->db = $db;
        $this->entity = $entity;
    }

    private function table(): string
    {
        return MAIN_DB_PREFIX . 'formation_lheo';
    }

    /**
     * Fiches de l'entité, dans l'ordre du catalogue.
     *
     * @return array<int, array{fiche_id:string, fk_formation:int, fiche:array}>|false
     */
    public function loadAll()
    {
        $sql = 'SELECT fiche_id, fk_formation, data FROM ' . $this->table()
            . ' WHERE entity = ' . $this->entity . ' ORDER BY position, rowid';
        $resql = $this->db->query($sql);
        if (!$resql) {
            $this->error = $this->db->lasterror();
            return false;
        }
        $out = [];
        while ($obj = $this->db->fetch_object($resql)) {
            $fiche = json_decode((string) $obj->data, true);
            if (!is_array($fiche)) {
                continue;
            }
            $fiche['id'] = $obj->fiche_id;
            $out[] = ['fiche_id' => $obj->fiche_id, 'fk_formation' => (int) $obj->fk_formation, 'fiche' => $fiche];
        }
        return $out;
    }

    /**
     * @return string|null identifiant de la fiche reliée à la formation
     */
    public function findByFormation(int $fkFormation): ?string
    {
        $sql = 'SELECT fiche_id FROM ' . $this->table() . ' WHERE entity = ' . $this->entity
            . ' AND fk_formation = ' . $fkFormation . ' ORDER BY rowid';
        $resql = $this->db->query($sql);
        $obj = $resql ? $this->db->fetch_object($resql) : null;
        return $obj ? (string) $obj->fiche_id : null;
    }

    /**
     * Vérifie le catalogue renvoyé par le navigateur.
     *
     * @param mixed $catalogue
     * @return array<int, array>|false fiches valides, ou false (voir $error)
     */
    public function validate($catalogue)
    {
        if (!is_array($catalogue) || ($catalogue && array_keys($catalogue) !== range(0, count($catalogue) - 1))) {
            $this->error = 'LheoErrorFormat';
            return false;
        }
        $seen = [];
        foreach ($catalogue as $fiche) {
            if (!is_array($fiche) || !isset($fiche['id']) || !is_string($fiche['id'])
                || !preg_match(self::ID_PATTERN, $fiche['id']) || !isset($fiche['actions']) || !is_array($fiche['actions'])) {
                $this->error = 'LheoErrorFormat';
                return false;
            }
            if (isset($seen[$fiche['id']])) {
                $this->error = 'LheoErrorDuplicate';
                return false;
            }
            $seen[$fiche['id']] = true;
        }
        return $catalogue;
    }

    /**
     * Enregistre le catalogue : ajoute ou met à jour chaque fiche, et
     * supprime celles de $known absentes du catalogue. Une fiche ajoutée
     * entre-temps depuis un autre poste (absente de $known) est conservée.
     *
     * @param array    $catalogue fiches de l'éditeur
     * @param string[] $known     identifiants présents quand la page les a chargés
     * @param array<string,int> $links fiche_id => fk_formation pour les nouvelles liaisons
     * @return array{saved:int, deleted:int}|false
     */
    public function save($catalogue, array $known, array $links, int $userId, string $now)
    {
        $fiches = $this->validate($catalogue);
        if ($fiches === false) {
            return false;
        }
        $existing = [];
        $resql = $this->db->query('SELECT rowid, fiche_id FROM ' . $this->table() . ' WHERE entity = ' . $this->entity);
        if (!$resql) {
            $this->error = $this->db->lasterror();
            return false;
        }
        while ($obj = $this->db->fetch_object($resql)) {
            $existing[$obj->fiche_id] = (int) $obj->rowid;
        }

        $this->db->begin();
        $saved = 0;
        $ids = [];
        foreach ($fiches as $position => $fiche) {
            $id = $fiche['id'];
            $ids[$id] = true;
            $json = json_encode($fiche, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
            $intitule = function_exists('dol_trunc')
                ? dol_trunc((string) ($fiche['intitule'] ?? ''), 255, 'right', 'UTF-8', 1)
                : mb_substr((string) ($fiche['intitule'] ?? ''), 0, 255);
            $fk = isset($links[$id]) ? (int) $links[$id] : 0;
            if (isset($existing[$id])) {
                $sql = 'UPDATE ' . $this->table() . " SET data = '" . $this->db->escape($json) . "'"
                    . ", intitule = '" . $this->db->escape($intitule) . "'"
                    . ', position = ' . (int) $position
                    . ', fk_user_modif = ' . $userId
                    . ($fk > 0 ? ', fk_formation = ' . $fk : '')
                    . ' WHERE rowid = ' . $existing[$id];
            } else {
                $sql = 'INSERT INTO ' . $this->table()
                    . ' (entity, fiche_id, fk_formation, intitule, data, position, date_creation, fk_user_modif) VALUES ('
                    . $this->entity . ", '" . $this->db->escape($id) . "', " . ($fk > 0 ? $fk : 'NULL')
                    . ", '" . $this->db->escape($intitule) . "', '" . $this->db->escape($json) . "', " . (int) $position
                    . ", '" . $this->db->escape($now) . "', " . $userId . ')';
            }
            if (!$this->db->query($sql)) {
                $this->error = $this->db->lasterror();
                $this->db->rollback();
                return false;
            }
            $saved++;
        }

        $deleted = 0;
        foreach ($known as $id) {
            if (is_string($id) && !isset($ids[$id]) && isset($existing[$id])) {
                if (!$this->db->query('DELETE FROM ' . $this->table() . ' WHERE rowid = ' . $existing[$id])) {
                    $this->error = $this->db->lasterror();
                    $this->db->rollback();
                    return false;
                }
                $deleted++;
            }
        }
        $this->db->commit();
        return ['saved' => $saved, 'deleted' => $deleted];
    }
}
