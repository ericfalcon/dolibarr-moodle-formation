<?php
use PHPUnit\Framework\TestCase;

require_once GF_MODULE_DIR . '/class/selfcheckinwindow.class.php';

/**
 * @covers FormationSelfCheckinWindow
 */
class SelfCheckinWindowTest extends TestCase
{
    /**
     * Timestamp d'une date française à une heure donnée.
     */
    private static function paris(string $datetime): int
    {
        return (new DateTime($datetime, new DateTimeZone('Europe/Paris')))->getTimestamp();
    }

    /**
     * Champ DATE Dolibarr : minuit local du jour.
     */
    private static function day(string $date): int
    {
        return (int) strtotime($date . ' 00:00:00');
    }

    public function testSummerTimeHoursAreFrenchHours(): void
    {
        // Bug du 25/08 : décalage de 2 h en heure d'été.
        [$start, $end] = FormationSelfCheckinWindow::compute(self::day('2026-08-25'), '09:00:00', '12:30:00', 30);

        $this->assertSame(self::paris('2026-08-25 08:30'), $start);
        $this->assertSame(self::paris('2026-08-25 13:00'), $end);
        $this->assertSame(gmmktime(6, 30, 0, 8, 25, 2026), $start, '08:30 à Paris = 06:30 UTC en été');
    }

    public function testWinterTimeHoursAreFrenchHours(): void
    {
        [$start] = FormationSelfCheckinWindow::compute(self::day('2026-01-15'), '09:00', '17:00', 30);

        $this->assertSame(gmmktime(7, 30, 0, 1, 15, 2026), $start, '08:30 à Paris = 07:30 UTC en hiver');
    }

    public function testDstChangeDay(): void
    {
        // Passage à l'heure d'été le 29/03/2026 à 2 h.
        [$start, $end] = FormationSelfCheckinWindow::compute(self::day('2026-03-29'), '10:00', '11:00', 0);

        $this->assertSame(gmmktime(8, 0, 0, 3, 29, 2026), $start);
        $this->assertSame(3600, $end - $start);
    }

    public function testWholeDayWhenNoHours(): void
    {
        [$start, $end] = FormationSelfCheckinWindow::compute(self::day('2026-08-25'), null, '', 30);

        $this->assertSame(self::paris('2026-08-24 23:30'), $start);
        $this->assertSame(self::paris('2026-08-25 23:59:59') + 1800, $end);
    }

    public function testOnlyStartHour(): void
    {
        [$start, $end] = FormationSelfCheckinWindow::compute(self::day('2026-08-25'), '14:00', null, 15);

        $this->assertSame(self::paris('2026-08-25 13:45'), $start);
        $this->assertSame(self::paris('2026-08-25 23:59:59') + 900, $end);
    }

    public function testDefaultToleranceIs30Minutes(): void
    {
        [$start] = FormationSelfCheckinWindow::compute(self::day('2026-08-25'), '09:00', '10:00');

        $this->assertSame(self::paris('2026-08-25 08:30'), $start);
    }

    public function testIsOpenBoundsAreInclusive(): void
    {
        $window = FormationSelfCheckinWindow::compute(self::day('2026-08-25'), '09:00', '10:00', 30);

        $this->assertFalse(FormationSelfCheckinWindow::isOpen($window[0] - 1, $window));
        $this->assertTrue(FormationSelfCheckinWindow::isOpen($window[0], $window));
        $this->assertTrue(FormationSelfCheckinWindow::isOpen(self::paris('2026-08-25 09:45'), $window));
        $this->assertTrue(FormationSelfCheckinWindow::isOpen($window[1], $window));
        $this->assertFalse(FormationSelfCheckinWindow::isOpen($window[1] + 1, $window));
    }

    public function testServerTimezoneDoesNotShiftFrenchHours(): void
    {
        // Serveur réglé en UTC : la date du jour vient du fuseau PHP, les
        // heures restent interprétées comme des heures françaises.
        $previous = date_default_timezone_get();
        date_default_timezone_set('UTC');
        try {
            [$start] = FormationSelfCheckinWindow::compute((int) strtotime('2026-08-25 00:00:00'), '09:00', '10:00', 0);
            $this->assertSame(gmmktime(7, 0, 0, 8, 25, 2026), $start);
        } finally {
            date_default_timezone_set($previous);
        }
    }
}
