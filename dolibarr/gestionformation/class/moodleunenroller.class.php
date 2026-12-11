<?php
/**
 * Désinscription Moodle d'une inscription Dolibarr supprimée.
 *
 * Le participant est retiré du groupe Moodle de la session. Son
 * inscription au cours n'est suspendue que s'il ne suit aucune autre
 * session active du même cours Moodle (sinon il perdrait l'accès à
 * l'autre session). Jamais de suppression côté Moodle : notes,
 * achèvement et journaux restent des preuves de réalisation.
 */
class MoodleUnenroller
{
    /**
     * Codes d'erreur Moodle signifiant que la fonction de désinscription
     * n'est pas disponible : plugin antérieur à 0.16.0 (fonction
     * inconnue) ou fonction absente d'un service web créé à la main.
     */
    const OUTDATED_PLUGIN_ERRORS = ['invalidrecord', 'accessexception', 'servicenotavailable'];

    /** Statuts d'inscription qui ne donnent plus droit à l'accès au cours. */
    const INACTIVE_STATUSES = ['abandon', 'termine'];

    /**
     * Nom du groupe Moodle de la session, avec la même valeur par défaut
     * que lors de l'inscription (référence de la session).
     *
     * @param object $session Session (ref, moodle_group_name, id)
     * @return string
     */
    public static function groupName($session): string
    {
        if (!empty($session->moodle_group_name)) {
            return (string) $session->moodle_group_name;
        }
        return !empty($session->ref) ? (string) $session->ref : ('Session_' . (int) $session->id);
    }

    /**
     * Nombre d'autres inscriptions actives du même participant sur une
     * session d'une formation liée au même cours Moodle.
     *
     * @param DoliDB $db
     * @param int    $inscriptionid Inscription supprimée (exclue du compte)
     * @param string $email         Email du participant
     * @param int    $moodleuserid  ID utilisateur Moodle connu (0 si inconnu)
     * @param int    $courseid      ID du cours Moodle
     * @return int
     */
    public static function countOtherActiveInscriptions($db, int $inscriptionid, string $email, int $moodleuserid, int $courseid): int
    {
        $match = "LOWER(i.email) = '" . $db->escape(strtolower(trim($email))) . "'";
        if ($moodleuserid > 0) {
            $match = '(' . $match . ' OR i.fk_moodle_userid = ' . $moodleuserid . ')';
        }

        $sql = 'SELECT COUNT(i.rowid) as nb';
        $sql .= ' FROM ' . MAIN_DB_PREFIX . 'formation_inscription as i';
        $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'formation_session as s ON s.rowid = i.fk_session';
        $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'formation as f ON f.rowid = s.fk_formation';
        $sql .= ' WHERE f.fk_moodle_course = ' . $courseid;
        $sql .= ' AND i.rowid <> ' . $inscriptionid;
        $sql .= " AND i.statut NOT IN ('" . implode("','", self::INACTIVE_STATUSES) . "')";
        $sql .= ' AND ' . $match;
        $sql .= ' AND i.entity IN (' . getEntity('formation') . ')';

        $resql = $db->query($sql);
        if (!$resql) {
            // En cas de doute, ne pas suspendre : couper l'accès d'un
            // participant actif est pire qu'une inscription restée active.
            return 1;
        }
        $obj = $db->fetch_object($resql);
        return $obj ? (int) $obj->nb : 0;
    }

    /**
     * L'erreur renvoyée par MoodleApi indique-t-elle un plugin Moodle
     * trop ancien (ou une fonction non ajoutée au service web) ?
     *
     * @param string $error Message d'erreur de MoodleApi
     * @return bool
     */
    public static function isOutdatedPluginError(string $error): bool
    {
        foreach (self::OUTDATED_PLUGIN_ERRORS as $code) {
            if (strpos($error, 'MoodleApi: ' . $code . ' ') === 0) {
                return true;
            }
        }
        return false;
    }

    /**
     * Désinscrit le participant côté Moodle.
     *
     * @param DoliDB    $db
     * @param MoodleApi $api
     * @param object    $inscription Inscription (id, email, fk_moodle_userid)
     * @param object    $session     Session (id, ref, moodle_group_name)
     * @param int       $courseid    ID du cours Moodle de la formation
     * @return array{success:bool,outdated:bool,error:string,suspend:bool,groupname:string,groupremoved:bool,suspended:bool,accountsuspended:bool}
     */
    public static function unenrol($db, $api, $inscription, $session, int $courseid): array
    {
        $moodleuserid = (int) $inscription->fk_moodle_userid;
        $groupname = self::groupName($session);
        $suspend = self::countOtherActiveInscriptions($db, (int) $inscription->id, (string) $inscription->email, $moodleuserid, $courseid) === 0;

        $out = [
            'success' => false, 'outdated' => false, 'error' => '', 'suspend' => $suspend,
            'groupname' => $groupname, 'groupremoved' => false, 'suspended' => false, 'accountsuspended' => false,
        ];

        $result = $api->unenrolUser($courseid, (string) $inscription->email, $groupname, $suspend, $moodleuserid);
        if ($result === false) {
            $out['error'] = $api->error;
            $out['outdated'] = self::isOutdatedPluginError($api->error);
            return $out;
        }
        if (empty($result['success'])) {
            $out['error'] = isset($result['message']) ? (string) $result['message'] : 'MoodleApi: unenrol_user';
            return $out;
        }

        $out['success'] = true;
        $out['groupremoved'] = !empty($result['groupremoved']);
        $out['suspended'] = !empty($result['suspended']);
        $out['accountsuspended'] = !empty($result['accountsuspended']);
        return $out;
    }
}
