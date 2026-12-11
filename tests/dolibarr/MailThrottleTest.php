<?php
use PHPUnit\Framework\TestCase;

require_once GF_MODULE_DIR . '/class/mailthrottle.class.php';

/**
 * Limiteur à horloge simulée : sleep() avance l'heure au lieu d'attendre.
 */
class TestableMailThrottle extends FormationMailThrottle
{
    public $clock = 1700000000;
    public $slept = 0;

    protected function now(): int
    {
        return $this->clock;
    }

    protected function pause(int $seconds): void
    {
        $this->clock += $seconds;
        $this->slept += $seconds;
    }
}

/**
 * @covers FormationMailThrottle
 */
class MailThrottleTest extends TestCase
{
    /** @var FakeDoliDB */
    private $db;

    protected function setUp(): void
    {
        $GLOBALS['gf_test_conf'] = [];
        $GLOBALS['gf_test_syslog'] = [];
        $this->db = new FakeDoliDB();
        $this->db->loadModuleSql('llx_formation_mail_log.sql');
        $this->db->loadModuleSql('llx_formation_mail_log.key.sql');
    }

    /**
     * Plus grand nombre d'envois dans une fenêtre de 60 s glissante.
     */
    private static function maxPerWindow(array $timestamps): int
    {
        $max = 0;
        foreach ($timestamps as $start) {
            $count = count(array_filter($timestamps, function ($t) use ($start) {
                return $t >= $start && $t < $start + 60;
            }));
            $max = max($max, $count);
        }
        return $max;
    }

    public function testDefaultLimitIs25(): void
    {
        $this->assertSame(25, (new TestableMailThrottle($this->db))->limit);
    }

    public function testInvalidLimitFallsBackTo25(): void
    {
        $GLOBALS['gf_test_conf']['GESTIONFORMATION_MAIL_MAX_PER_MINUTE'] = 0;
        $this->assertSame(25, (new TestableMailThrottle($this->db))->limit);
    }

    public function testBurstNeverExceedsLimitPerSlidingMinute(): void
    {
        $throttle = new TestableMailThrottle($this->db);
        $sent = [];
        for ($i = 0; $i < 100; $i++) {
            $this->assertTrue($throttle->acquire(1000, 'test'));
            $sent[] = $throttle->clock;
        }

        $this->assertSame(25, self::maxPerWindow($sent));
        // 100 envois à 25/min : au moins 3 minutes d'attente cumulée.
        $this->assertGreaterThanOrEqual(180, $throttle->slept);
    }

    public function testFirst25AreImmediate(): void
    {
        $throttle = new TestableMailThrottle($this->db);
        for ($i = 0; $i < 25; $i++) {
            $throttle->acquire(0);
        }
        $this->assertSame(0, $throttle->slept);
        $this->assertGreaterThan(0, $throttle->secondsUntilSlot());
    }

    public function testRefusesWithoutSleepingWhenWaitExceedsBudget(): void
    {
        $throttle = new TestableMailThrottle($this->db);
        for ($i = 0; $i < 25; $i++) {
            $throttle->acquire(0);
        }

        $this->assertFalse($throttle->acquire(10));
        $this->assertSame(0, $throttle->slept);
    }

    public function testSlotFreesAfterSixtySeconds(): void
    {
        $throttle = new TestableMailThrottle($this->db);
        for ($i = 0; $i < 25; $i++) {
            $throttle->acquire(0);
        }
        $throttle->clock += 61;

        $this->assertSame(0, $throttle->secondsUntilSlot());
        $this->assertTrue($throttle->acquire(0));
    }

    public function testCustomLimit(): void
    {
        $GLOBALS['gf_test_conf']['GESTIONFORMATION_MAIL_MAX_PER_MINUTE'] = 3;
        $throttle = new TestableMailThrottle($this->db);

        $results = [];
        for ($i = 0; $i < 4; $i++) {
            $results[] = $throttle->acquire(0);
        }
        $this->assertSame([true, true, true, false], $results);
    }

    public function testCounterIsSharedBetweenInstances(): void
    {
        $GLOBALS['gf_test_conf']['GESTIONFORMATION_MAIL_MAX_PER_MINUTE'] = 2;
        $first = new TestableMailThrottle($this->db);
        $second = new TestableMailThrottle($this->db);

        $this->assertTrue($first->acquire(0));
        $this->assertTrue($second->acquire(0));
        $this->assertFalse($first->acquire(0));
    }

    public function testMissingTableDoesNotBlockSending(): void
    {
        $db = new FakeDoliDB(); // pas de table
        $throttle = new TestableMailThrottle($db);

        $this->assertTrue($throttle->acquire(0));
        $this->assertNotEmpty($GLOBALS['gf_test_syslog']);
    }
}
