<?php
/**
 * Doublure minimale de DoliDB sur SQLite en mémoire : uniquement les
 * méthodes utilisées par les classes testées.
 */
class FakeDoliDB
{
    /** @var PDO */
    public $pdo;

    public function __construct()
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT);
    }

    /**
     * Exécute un fichier SQL du module (CREATE TABLE MySQL simplifié pour SQLite).
     */
    public function loadModuleSql(string $file): void
    {
        $sql = file_get_contents(GF_MODULE_DIR . '/sql/' . $file);
        $sql = preg_replace('/^\s*--.*$/m', '', $sql);
        $sql = str_replace(['INTEGER AUTO_INCREMENT PRIMARY KEY', ') ENGINE=innodb'], ['INTEGER PRIMARY KEY AUTOINCREMENT', ')'], $sql);
        $sql = str_replace('llx_', MAIN_DB_PREFIX, $sql);
        $sql = preg_replace('/ENUM\([^)]*\)/i', 'VARCHAR(32)', $sql);
        $sql = str_ireplace(' ON UPDATE CURRENT_TIMESTAMP', '', $sql);
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
            if (preg_match('/^ALTER TABLE (\w+) ADD (UNIQUE )?INDEX (\w+) \(([\w, ]+)\)$/i', $statement, $m)) {
                $statement = 'CREATE ' . $m[2] . "INDEX {$m[3]} ON {$m[1]} ({$m[4]})";
            }
            if ($this->pdo->exec($statement) === false) {
                throw new RuntimeException('SQL invalide dans ' . $file . ' : ' . implode(' ', $this->pdo->errorInfo()));
            }
        }
    }

    public function query($sql)
    {
        $st = $this->pdo->query($sql);
        return $st === false ? false : $st;
    }

    public function fetch_object($resql)
    {
        $obj = $resql->fetchObject();
        return $obj === false ? null : $obj;
    }

    public function plimit($limit = 0, $offset = 0)
    {
        return ' LIMIT ' . (int) $limit . ($offset ? ' OFFSET ' . (int) $offset : '');
    }

    public function escape($string)
    {
        return str_replace("'", "''", (string) $string);
    }

    public function begin()
    {
        return $this->pdo->beginTransaction() ? 1 : 0;
    }

    public function commit()
    {
        return $this->pdo->commit() ? 1 : 0;
    }

    public function rollback()
    {
        return $this->pdo->rollBack() ? 1 : 0;
    }

    public function lasterror()
    {
        return implode(' ', $this->pdo->errorInfo());
    }
}
