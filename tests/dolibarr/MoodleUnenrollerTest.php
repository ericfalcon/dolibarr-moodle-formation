<?php

use PHPUnit\Framework\TestCase;

require_once GF_MODULE_DIR . '/class/moodleunenroller.class.php';

/** Doublure de MoodleApi : enregistre l'appel, renvoie une réponse prédéfinie. */
class FakeUnenrolApi
{
    /** @var string */
    public $error = '';

    /** @var array|null */
    public $lastcall;

    /** @var array|false */
    public $response;

    public function __construct($response, string $error = '')
    {
        $this->response = $response;
        $this->error = $error;
    }

    public function unenrolUser(int $courseid, string $email, string $groupname, bool $suspend, int $moodleuserid = 0)
    {
        $this->lastcall = compact('courseid', 'email', 'groupname', 'suspend', 'moodleuserid');
        return $this->response;
    }
}

/**
 * Désinscription Moodle d'une inscription supprimée.
 *
 * @covers MoodleUnenroller
 */
class MoodleUnenrollerTest extends TestCase
{
    /** @var FakeDoliDB */
    private $db;

    protected function setUp(): void
    {
        $this->db = new FakeDoliDB();
        $this->db->loadModuleSql('llx_formation.sql');
        $this->db->loadModuleSql('llx_formation_session.sql');
    }

    private function insert(string $table, array $row): int
    {
        $row += ['entity' => 1, 'fk_user_creat' => 1, 'date_creation' => '2026-01-01 00:00:00'];
        $cols = implode(',', array_keys($row));
        $vals = implode(',', array_map(function ($v) {
            return $v === null ? 'NULL' : $this->db->pdo->quote((string) $v);
        }, $row));
        $ok = $this->db->pdo->exec('INSERT INTO llx_' . $table . ' (' . $cols . ') VALUES (' . $vals . ')');
        $this->assertNotFalse($ok, implode(' ', $this->db->pdo->errorInfo()));
        return (int) $this->db->pdo->lastInsertId();
    }

    /** Formation liée au cours Moodle 12 avec deux sessions, et une autre formation sur le cours 99. */
    private function fixture(): array
    {
        $f = $this->insert('formation', ['ref' => 'F1', 'label' => 'Excel', 'fk_moodle_course' => 12]);
        $f2 = $this->insert('formation', ['ref' => 'F2', 'label' => 'Word', 'fk_moodle_course' => 99]);
        $s1 = $this->insert('formation_session', ['fk_formation' => $f, 'ref' => 'S1']);
        $s2 = $this->insert('formation_session', ['fk_formation' => $f, 'ref' => 'S2']);
        $s3 = $this->insert('formation_session', ['fk_formation' => $f2, 'ref' => 'S3']);
        return [$s1, $s2, $s3];
    }

    private function inscription(int $session, string $email, string $statut = 'inscrit', ?int $moodleuserid = 7): int
    {
        return $this->insert('formation_inscription', ['fk_session' => $session, 'email' => $email,
            'firstname' => 'Jeanne', 'lastname' => 'Martin', 'statut' => $statut, 'fk_moodle_userid' => $moodleuserid]);
    }

    public function testGroupNameDefaultsToSessionRef(): void
    {
        $this->assertSame('Groupe A', MoodleUnenroller::groupName((object) ['id' => 3, 'ref' => 'S1', 'moodle_group_name' => 'Groupe A']));
        $this->assertSame('S1', MoodleUnenroller::groupName((object) ['id' => 3, 'ref' => 'S1', 'moodle_group_name' => '']));
        $this->assertSame('Session_3', MoodleUnenroller::groupName((object) ['id' => 3, 'ref' => '', 'moodle_group_name' => null]));
    }

    public function testCountsOnlyActiveInscriptionsOnTheSameCourse(): void
    {
        [$s1, $s2, $s3] = $this->fixture();
        $deleted = $this->inscription($s1, 'jeanne@example.com');

        $this->assertSame(0, MoodleUnenroller::countOtherActiveInscriptions($this->db, $deleted, 'jeanne@example.com', 7, 12));

        // Autre cours Moodle, inscription abandonnée ou terminée : ne comptent pas.
        $this->inscription($s3, 'jeanne@example.com');
        $this->inscription($s2, 'jeanne@example.com', 'abandon');
        $this->inscription($s2, 'jeanne@example.com', 'termine');
        $this->assertSame(0, MoodleUnenroller::countOtherActiveInscriptions($this->db, $deleted, 'jeanne@example.com', 7, 12));

        // Autre session du même cours, email en casse différente.
        $this->inscription($s2, 'Jeanne@Example.com', 'present', null);
        $this->assertSame(1, MoodleUnenroller::countOtherActiveInscriptions($this->db, $deleted, 'jeanne@example.com', 7, 12));
    }

    public function testCountsSameMoodleAccountWithAnotherEmail(): void
    {
        [$s1, $s2] = $this->fixture();
        $deleted = $this->inscription($s1, 'jeanne@example.com');
        $this->inscription($s2, 'j.martin@example.org', 'inscrit', 7);

        $this->assertSame(1, MoodleUnenroller::countOtherActiveInscriptions($this->db, $deleted, 'jeanne@example.com', 7, 12));
        $this->assertSame(0, MoodleUnenroller::countOtherActiveInscriptions($this->db, $deleted, 'jeanne@example.com', 0, 12));
    }

    public function testUnenrolSuspendsWhenNoOtherSession(): void
    {
        [$s1] = $this->fixture();
        $id = $this->inscription($s1, 'jeanne@example.com');
        $api = new FakeUnenrolApi(['success' => true, 'userid' => 7, 'groupremoved' => true, 'suspended' => true, 'accountsuspended' => true, 'message' => 'ok']);

        $out = MoodleUnenroller::unenrol($this->db, $api, (object) ['id' => $id, 'email' => 'jeanne@example.com', 'fk_moodle_userid' => 7],
            (object) ['id' => $s1, 'ref' => 'S1', 'moodle_group_name' => ''], 12);

        $this->assertSame(['courseid' => 12, 'email' => 'jeanne@example.com', 'groupname' => 'S1', 'suspend' => true, 'moodleuserid' => 7], $api->lastcall);
        $this->assertTrue($out['success']);
        $this->assertTrue($out['groupremoved']);
        $this->assertTrue($out['suspended']);
        $this->assertTrue($out['accountsuspended']);
    }

    public function testUnenrolKeepsCourseAccessWhenAnotherSessionIsActive(): void
    {
        [$s1, $s2] = $this->fixture();
        $id = $this->inscription($s1, 'jeanne@example.com');
        $this->inscription($s2, 'jeanne@example.com');
        $api = new FakeUnenrolApi(['success' => true, 'userid' => 7, 'groupremoved' => true, 'suspended' => false, 'message' => 'ok']);

        $out = MoodleUnenroller::unenrol($this->db, $api, (object) ['id' => $id, 'email' => 'jeanne@example.com', 'fk_moodle_userid' => 7],
            (object) ['id' => $s1, 'ref' => 'S1', 'moodle_group_name' => 'Groupe S1'], 12);

        $this->assertFalse($api->lastcall['suspend']);
        $this->assertSame('Groupe S1', $api->lastcall['groupname']);
        $this->assertTrue($out['success']);
        $this->assertFalse($out['suspend']);
        $this->assertFalse($out['accountsuspended']);
    }

    public function testUnenrolReportsErrors(): void
    {
        [$s1] = $this->fixture();
        $id = $this->inscription($s1, 'jeanne@example.com');
        $insc = (object) ['id' => $id, 'email' => 'jeanne@example.com', 'fk_moodle_userid' => 7];
        $session = (object) ['id' => $s1, 'ref' => 'S1', 'moodle_group_name' => ''];

        $outdated = MoodleUnenroller::unenrol($this->db, new FakeUnenrolApi(false, 'MoodleApi: invalidrecord — Can\'t find data record in database table external_functions.'), $insc, $session, 12);
        $this->assertFalse($outdated['success']);
        $this->assertTrue($outdated['outdated']);

        $network = MoodleUnenroller::unenrol($this->db, new FakeUnenrolApi(false, 'MoodleApi: erreur réseau (timeout)'), $insc, $session, 12);
        $this->assertFalse($network['success']);
        $this->assertFalse($network['outdated']);
        $this->assertSame('MoodleApi: erreur réseau (timeout)', $network['error']);

        $refused = MoodleUnenroller::unenrol($this->db, new FakeUnenrolApi(['success' => false, 'message' => 'Plusieurs comptes']), $insc, $session, 12);
        $this->assertFalse($refused['success']);
        $this->assertSame('Plusieurs comptes', $refused['error']);
    }

    public function testOutdatedPluginErrorCodes(): void
    {
        $this->assertTrue(MoodleUnenroller::isOutdatedPluginError('MoodleApi: accessexception — Access control exception'));
        $this->assertFalse(MoodleUnenroller::isOutdatedPluginError('MoodleApi: HTTP 500 sur local_dolibarrsync_unenrol_user'));
        $this->assertFalse(MoodleUnenroller::isOutdatedPluginError('MoodleApi: invalidrecordunknown — x'));
    }
}
