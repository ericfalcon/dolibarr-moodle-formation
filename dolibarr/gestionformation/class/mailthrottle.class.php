<?php
/**
 * Plafond d'envoi d'emails par minute (25 par défaut, réglable dans la
 * configuration du module : GESTIONFORMATION_MAIL_MAX_PER_MINUTE).
 *
 * Fenêtre glissante de 60 secondes, comptée dans llx_formation_mail_log
 * pour que tous les processus du module partagent le même compteur
 * (tâches cron, envoi des liens d'émargement...). Chaque envoi réserve
 * sa place AVANT l'appel SMTP : un envoi échoué compte quand même, ce
 * qui reste du bon côté de la limite de l'hébergeur.
 *
 * Limite connue : deux processus qui réservent exactement au même
 * instant peuvent dépasser le plafond d'une unité ou deux. Régler une
 * valeur légèrement inférieure à la limite réelle si elle est stricte.
 * Les emails envoyés par Dolibarr hors de ce module (factures, etc.)
 * et par Moodle ne sont pas comptés ici.
 */

class FormationMailThrottle
{
    public const DEFAULT_MAX_PER_MINUTE = 25;
    public const WINDOW_SECONDS = 60;

    /** @var DoliDB */
    protected $db;

    /** @var int */
    public $limit;

    public function __construct($db)
    {
        $this->db = $db;
        $this->limit = getDolGlobalInt('GESTIONFORMATION_MAIL_MAX_PER_MINUTE', self::DEFAULT_MAX_PER_MINUTE);
        if ($this->limit <= 0) {
            $this->limit = self::DEFAULT_MAX_PER_MINUTE;
        }
    }

    /**
     * Réserve une place d'envoi, en attendant au besoin qu'une place se
     * libère dans la fenêtre glissante.
     *
     * @param int    $maxwaitseconds Attente maximale cumulée avant d'abandonner
     * @param string $contexte       Origine de l'envoi (journal)
     * @return bool true si une place est réservée (l'email peut partir),
     *              false si l'attente maximale serait dépassée
     */
    public function acquire(int $maxwaitseconds, string $contexte = ''): bool
    {
        $deadline = $this->now() + max(0, $maxwaitseconds);

        while (true) {
            $wait = $this->secondsUntilSlot();
            if ($wait === 0) {
                $this->record($contexte);
                return true;
            }
            if ($this->now() + $wait > $deadline) {
                return false;
            }
            if (function_exists('set_time_limit')) {
                @set_time_limit(0);
            }
            $this->pause($wait);
        }
    }

    /**
     * Secondes à attendre avant qu'une place se libère (0 = place libre).
     */
    public function secondsUntilSlot(): int
    {
        $now = $this->now();
        $since = $now - self::WINDOW_SECONDS;

        // Le plus ancien des $limit envois les plus récents de la fenêtre :
        // sa sortie de fenêtre libère la place suivante.
        $sql = 'SELECT date_envoi FROM ' . MAIN_DB_PREFIX . 'formation_mail_log';
        $sql .= ' WHERE date_envoi > ' . (int) $since;
        $sql .= ' ORDER BY date_envoi DESC';
        $sql .= $this->db->plimit(1, $this->limit - 1);

        $resql = $this->db->query($sql);
        if (!$resql) {
            // Table absente ou erreur SQL : on n'empêche pas l'envoi, mais
            // on le signale (le plafond n'est alors plus garanti).
            dol_syslog('FormationMailThrottle: lecture du journal impossible — ' . $this->db->lasterror(), LOG_ERR);
            return 0;
        }
        $obj = $this->db->fetch_object($resql);
        if (!$obj) {
            return 0; // moins de $limit envois dans la dernière minute
        }
        return max(1, ((int) $obj->date_envoi + self::WINDOW_SECONDS) - $now + 1);
    }

    /**
     * Heure courante (surchargée dans les tests).
     *
     * @return int Timestamp Unix
     */
    protected function now(): int
    {
        return time();
    }

    /**
     * Attente (surchargée dans les tests).
     *
     * @param int $seconds
     */
    protected function pause(int $seconds): void
    {
        sleep($seconds);
    }

    /**
     * Enregistre un envoi et purge les entrées de plus d'une heure.
     */
    protected function record(string $contexte): void
    {
        $now = $this->now();
        $sql = 'INSERT INTO ' . MAIN_DB_PREFIX . 'formation_mail_log (date_envoi, contexte)';
        $sql .= ' VALUES (' . (int) $now . ", '" . $this->db->escape(dol_trunc($contexte, 32, 'right', 'UTF-8', 1)) . "')";
        if (!$this->db->query($sql)) {
            dol_syslog('FormationMailThrottle: écriture du journal impossible — ' . $this->db->lasterror(), LOG_ERR);
        }

        if (mt_rand(1, 20) === 1) {
            $this->db->query('DELETE FROM ' . MAIN_DB_PREFIX . 'formation_mail_log WHERE date_envoi < ' . (int) ($now - 3600));
        }
    }
}
