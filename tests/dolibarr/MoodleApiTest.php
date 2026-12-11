<?php
use PHPUnit\Framework\TestCase;

require_once GF_MODULE_DIR . '/class/moodleapi.class.php';

/** Expose call() pour tester les cas d'erreur avec des fonctions fictives. */
class TestableMoodleApi extends MoodleApi
{
    public function callPublic(string $function, array $params = [])
    {
        return $this->call($function, $params);
    }
}

/**
 * Client REST vers Moodle, contre un faux serveur local (php -S).
 *
 * @covers MoodleApi
 */
class MoodleApiTest extends TestCase
{
    /** @var resource|null */
    private static $server;

    /** @var string */
    private static $url;

    public static function setUpBeforeClass(): void
    {
        // Le serveur local ne doit jamais passer par un proxy HTTP.
        putenv('no_proxy=127.0.0.1,localhost');
        putenv('NO_PROXY=127.0.0.1,localhost');

        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);

        $router = __DIR__ . '/fixtures/fake_moodle_router.php';
        self::$server = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . $port, $router],
            [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes
        );
        self::$url = 'http://127.0.0.1:' . $port;

        for ($i = 0; $i < 50; $i++) {
            $fp = @fsockopen('127.0.0.1', $port);
            if ($fp) {
                fclose($fp);
                return;
            }
            usleep(100000);
        }
        self::fail('Le faux serveur Moodle ne démarre pas.');
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$server) {
            proc_terminate(self::$server);
            proc_close(self::$server);
        }
    }

    protected function setUp(): void
    {
        $GLOBALS['gf_test_conf'] = [
            'MOODLESYNC_URL'   => self::$url . '/',
            'MOODLESYNC_TOKEN' => 'jeton-secret',
        ];
    }

    public function testNotConfigured(): void
    {
        $GLOBALS['gf_test_conf'] = [];
        $api = new TestableMoodleApi(null);

        $this->assertFalse($api->isConfigured());
        $this->assertFalse($api->getPlatformCapabilities());
        $this->assertStringContainsString('non configuré', $api->error);
    }

    public function testSendsTokenFunctionAndJsonFormatByPost(): void
    {
        $api = new TestableMoodleApi(null);

        $result = $api->enrolUser(12, 'jeanne@example.com', 'Jeanne', 'Martin', 'Session_A', 1000, 2000);

        $this->assertSame('POST', $result['method']);
        $received = $result['received'];
        $this->assertSame('jeton-secret', $received['wstoken']);
        $this->assertSame('local_dolibarrsync_enrol_user', $received['wsfunction']);
        $this->assertSame('json', $received['moodlewsrestformat']);
        $this->assertSame('12', $received['courseid']);
        $this->assertSame('jeanne@example.com', $received['useremail']);
        $this->assertSame('Session_A', $received['groupname']);
        $this->assertSame('2000', $received['timeend']);
        $this->assertSame('', $api->error);
    }

    public function testUnenrolUserSendsSuspendFlagAndMoodleUserId(): void
    {
        $api = new TestableMoodleApi(null);

        $received = $api->unenrolUser(12, 'jeanne@example.com', 'Session_A', false, 7)['received'];

        $this->assertSame('local_dolibarrsync_unenrol_user', $received['wsfunction']);
        $this->assertSame('12', $received['courseid']);
        $this->assertSame('jeanne@example.com', $received['useremail']);
        $this->assertSame('Session_A', $received['groupname']);
        $this->assertSame('0', $received['suspend']);
        $this->assertSame('7', $received['userid']);
    }

    public function testHttpError(): void
    {
        $api = new TestableMoodleApi(null);

        $this->assertFalse($api->callPublic('test_http_error'));
        $this->assertSame('MoodleApi: HTTP 500 sur test_http_error', $api->error);
    }

    public function testNonJsonResponse(): void
    {
        $api = new TestableMoodleApi(null);

        $this->assertFalse($api->callPublic('test_not_json'));
        $this->assertSame('MoodleApi: réponse non-JSON reçue de Moodle', $api->error);
    }

    public function testMoodleExceptionIsTranslatedToError(): void
    {
        $api = new TestableMoodleApi(null);

        $this->assertFalse($api->callPublic('test_moodle_exception'));
        $this->assertSame('MoodleApi: accessexception — Access control exception', $api->error);
        $this->assertSame([$api->error], $api->errors);
    }

    public function testNetworkError(): void
    {
        $GLOBALS['gf_test_conf']['MOODLESYNC_URL'] = 'http://127.0.0.1:1';
        $api = new TestableMoodleApi(null);

        $this->assertFalse($api->getPlatformCapabilities());
        $this->assertStringStartsWith('MoodleApi: erreur réseau', $api->error);
    }

    public function testErrorIsResetBetweenCalls(): void
    {
        $api = new TestableMoodleApi(null);
        $api->callPublic('test_http_error');

        $this->assertIsArray($api->getPlatformCapabilities());
        $this->assertSame('', $api->error);
        $this->assertSame([], $api->errors);
    }
}
