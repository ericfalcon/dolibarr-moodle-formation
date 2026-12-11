<?php
/**
 * Classe cliente HTTP vers le plugin Moodle local_dolibarrsync.
 * Encapsule tous les appels REST (webservice/rest/server.php) afin que
 * le reste du module Dolibarr n'ait jamais à connaître le protocole
 * Moodle sous-jacent.
 */

class MoodleApi
{
    /** @var DoliDB */
    protected $db;

    /** @var string */
    protected $url;

    /** @var string */
    protected $token;

    /** @var string dernière erreur rencontrée */
    public $error = '';

    /** @var array liste d'erreurs éventuelles */
    public $errors = [];

    public function __construct($db)
    {
        $this->db = $db;
        $this->url = rtrim(getDolGlobalString('MOODLESYNC_URL'), '/');
        $this->token = getDolGlobalString('MOODLESYNC_TOKEN');
    }

    /**
     * Indique si l'URL et le token sont configurés.
     */
    public function isConfigured(): bool
    {
        return !empty($this->url) && !empty($this->token);
    }

    /**
     * Appelle local_dolibarrsync_get_platform_capabilities.
     * @return array|false Tableau associatif (has_iomad, plugin_version, ...) ou false en cas d'échec.
     */
    public function getPlatformCapabilities()
    {
        return $this->call('local_dolibarrsync_get_platform_capabilities', []);
    }

    /**
     * Appelle local_dolibarrsync_get_course_catalog.
     * @param int $categoryid 0 = toutes les catégories
     * @return array|false Liste de cours ou false en cas d'échec.
     */
    public function getCourseCatalog(int $categoryid = 0)
    {
        return $this->call('local_dolibarrsync_get_course_catalog', ['categoryid' => $categoryid]);
    }

    /**
     * Appelle local_dolibarrsync_enrol_user : inscription complète
     * (création utilisateur/groupe si besoin) en un seul appel réseau.
     *
     * @param int    $courseid
     * @param string $email
     * @param string $firstname
     * @param string $lastname
     * @param string $groupname
     * @param int    $timestart Timestamp Unix (0 = pas de date de début)
     * @param int    $timeend   Timestamp Unix (0 = pas de date de fin)
     * @return array|false
     */
    public function enrolUser(int $courseid, string $email, string $firstname, string $lastname, string $groupname, int $timestart = 0, int $timeend = 0)
    {
        return $this->call('local_dolibarrsync_enrol_user', [
            'courseid'      => $courseid,
            'useremail'     => $email,
            'userfirstname' => $firstname,
            'userlastname'  => $lastname,
            'groupname'     => $groupname,
            'timestart'     => $timestart,
            'timeend'       => $timeend,
        ]);
    }

    /**
     * Appelle local_dolibarrsync_unenrol_user (plugin Moodle 0.12.0+) :
     * retrait du groupe de la session et, si $suspend, suspension de
     * l'inscription au cours. Jamais de suppression côté Moodle.
     *
     * @param int    $courseid
     * @param string $email
     * @param string $groupname
     * @param bool   $suspend      Suspendre aussi l'inscription au cours
     * @param int    $moodleuserid ID utilisateur Moodle connu (0 si inconnu)
     * @return array|false
     */
    public function unenrolUser(int $courseid, string $email, string $groupname, bool $suspend, int $moodleuserid = 0)
    {
        return $this->call('local_dolibarrsync_unenrol_user', [
            'courseid'  => $courseid,
            'useremail' => $email,
            'groupname' => $groupname,
            'suspend'   => $suspend ? 1 : 0,
            'userid'    => $moodleuserid,
        ]);
    }

    /**
     * Appelle local_dolibarrsync_get_enrolment_status.
     * @return array|false
     */
    public function getEnrolmentStatus(int $courseid, string $email)
    {
        return $this->call('local_dolibarrsync_get_enrolment_status', [
            'courseid'  => $courseid,
            'useremail' => $email,
        ]);
    }

    /**
     * Appelle local_dolibarrsync_get_daily_connection_time : temps de
     * connexion estimé pour une journée donnée, calculé côté Moodle à
     * partir des logs réels (amplitude premier/dernier événement).
     *
     * @param int    $courseid
     * @param string $email
     * @param int    $date Timestamp Unix de la journée (0 = aujourd'hui)
     * @return array|false
     */
    public function getDailyConnectionTime(int $courseid, string $email, int $date = 0)
    {
        return $this->call('local_dolibarrsync_get_daily_connection_time', [
            'courseid'  => $courseid,
            'useremail' => $email,
            'date'      => $date,
        ]);
    }

    /**
     * Appelle local_dolibarrsync_get_total_connection_time : cumul du
     * temps de connexion sur une période (justification financeur).
     *
     * @param int $courseid
     * @param string $email
     * @param int $datestart Timestamp Unix de début de période
     * @param int $dateend   Timestamp Unix de fin (0 = maintenant)
     * @return array|false
     */
    public function getTotalConnectionTime(int $courseid, string $email, int $datestart, int $dateend = 0)
    {
        return $this->call('local_dolibarrsync_get_total_connection_time', [
            'courseid'  => $courseid,
            'useremail' => $email,
            'datestart' => $datestart,
            'dateend'   => $dateend,
        ]);
    }

    /**
     * Appelle local_dolibarrsync_get_company_info : recherche d'une
     * Company IOMAD existante par ID ou shortname (lecture seule).
     * @return array|false
     */
    public function getCompanyInfo(int $companyid = 0, string $shortname = '')
    {
        return $this->call('local_dolibarrsync_get_company_info', [
            'companyid' => $companyid,
            'shortname' => $shortname,
        ]);
    }

    /**
     * Appelle local_dolibarrsync_create_company : création d'une
     * Company IOMAD minimale. Territoire jamais testé en conditions
     * réelles à l'écriture de ce wrapper (25/08) — surveiller les
     * premiers appels de près.
     * @return array|false
     */
    public function createCompany(string $name, string $shortname, string $city = '', string $country = 'FR')
    {
        return $this->call('local_dolibarrsync_create_company', [
            'name'      => $name,
            'shortname' => $shortname,
            'city'      => $city,
            'country'   => $country,
        ]);
    }

    /**
     * Appelle local_dolibarrsync_get_iomad_companies : liste toutes les
     * Companies IOMAD (vide si IOMAD non installé).
     * @return array|false
     */
    public function getIomadCompanies()
    {
        return $this->call('local_dolibarrsync_get_iomad_companies', []);
    }

    /**
     * Appelle local_dolibarrsync_get_company_completion_report :
     * rapport de complétion consolidé pour tous les utilisateurs d'une
     * Company IOMAD sur un cours donné.
     * @return array|false
     */
    public function getCompanyCompletionReport(int $companyid, int $courseid)
    {
        return $this->call('local_dolibarrsync_get_company_completion_report', [
            'companyid' => $companyid,
            'courseid'  => $courseid,
        ]);
    }

    /**
     * Appelle local_dolibarrsync_get_course_info : nom court du cours
     * et Companies IOMAD propriétaires/partagées (vide si pas IOMAD).
     * @return array|false
     */
    public function getCourseInfo(int $courseid)
    {
        return $this->call('local_dolibarrsync_get_course_info', [
            'courseid' => $courseid,
        ]);
    }

    /**
     * Appelle local_dolibarrsync_update_company_status : suspend ou
     * réactive une Company IOMAD (réversible, jamais de suppression).
     * @return array|false
     */
    public function updateCompanyStatus(int $companyid, bool $suspended)
    {
        return $this->call('local_dolibarrsync_update_company_status', [
            'companyid' => $companyid,
            'suspended' => $suspended,
        ]);
    }

    /**
     * Appelle local_dolibarrsync_suspend_expired_enrolments : suspend
     * (jamais ne supprime) les inscriptions manuelles Moodle dont la
     * date de fin est dépassée.
     * @return array|false
     */
    public function suspendExpiredEnrolments()
    {
        return $this->call('local_dolibarrsync_suspend_expired_enrolments', []);
    }

    /**
     * Appelle local_dolibarrsync_get_course_competency_result : résultat
     * agrégé des compétences Moodle pour un utilisateur sur un cours,
     * si utilisées et complètes (false trouvé sinon — jamais deviné).
     * @return array|false
     */
    public function getCourseCompetencyResult(int $courseid, string $email)
    {
        return $this->call('local_dolibarrsync_get_course_competency_result', [
            'courseid'  => $courseid,
            'useremail' => $email,
        ]);
    }

    /**
     * Effectue l'appel REST brut vers Moodle et décode la réponse JSON.
     *
     * @param string $function Nom de la fonction externe Moodle
     * @param array  $params   Paramètres de la fonction
     * @return array|false
     */
    protected function call(string $function, array $params)
    {
        $this->error = '';
        $this->errors = [];

        if (!$this->isConfigured()) {
            $this->error = 'MoodleApi: URL ou token non configuré (voir Configuration > gestionformation)';
            $this->errors[] = $this->error;
            return false;
        }

        $endpoint = $this->url . '/webservice/rest/server.php';

        $postfields = array_merge($params, [
            'wstoken'             => $this->token,
            'wsfunction'          => $function,
            'moodlewsrestformat'  => 'json',
        ]);

        $ch = curl_init($endpoint);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postfields));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);

        $response = curl_exec($ch);
        $curlerrno = curl_errno($ch);
        $curlerror = curl_error($ch);
        $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($curlerrno) {
            $this->error = 'MoodleApi: erreur réseau (' . $curlerror . ')';
            $this->errors[] = $this->error;
            return false;
        }

        if ($httpcode >= 400) {
            $this->error = 'MoodleApi: HTTP ' . $httpcode . ' sur ' . $function;
            $this->errors[] = $this->error;
            return false;
        }

        $decoded = json_decode($response, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->error = 'MoodleApi: réponse non-JSON reçue de Moodle';
            $this->errors[] = $this->error;
            return false;
        }

        // Moodle renvoie les erreurs de service web sous la forme
        // { "exception": "...", "errorcode": "...", "message": "..." }
        if (is_array($decoded) && isset($decoded['exception'])) {
            $this->error = 'MoodleApi: ' . $decoded['errorcode'] . ' — ' . $decoded['message'];
            $this->errors[] = $this->error;
            return false;
        }

        return $decoded;
    }
}
