<?php
/**
 * Créneau pendant lequel l'émargement self-service (QR code / lien
 * personnel) est accepté pour une séance : date de la séance, heures de
 * début et de fin si renseignées (toute la journée sinon), élargies
 * d'une tolérance avant et après.
 *
 * Logique pure, sans dépendance à Dolibarr, extraite de
 * emargement_public.php pour être testée unitairement (un décalage de
 * 2 h en heure d'été a déjà été constaté le 25/08 sur ce calcul).
 *
 * Les heures saisies sont des heures françaises : elles sont
 * interprétées explicitement dans le fuseau Europe/Paris, quel que soit
 * le fuseau du serveur. Le jour calendaire de la séance est lu avec
 * date(), dans le fuseau PHP par défaut, celui que Dolibarr utilise
 * pour convertir les champs DATE en timestamp (minuit local du jour).
 */

class FormationSelfCheckinWindow
{
    /** Tolérance par défaut, en minutes, avant et après le créneau. */
    public const DEFAULT_TOLERANCE_MINUTES = 30;

    /** Fuseau des heures saisies sur les séances. */
    public const TIMEZONE = 'Europe/Paris';

    /**
     * Calcule le créneau d'émargement.
     *
     * @param int         $dateseance       Timestamp du jour de la séance (champ DATE Dolibarr)
     * @param string|null $heuredebut       Heure de début 'HH:MM[:SS]' ou vide
     * @param string|null $heurefin         Heure de fin 'HH:MM[:SS]' ou vide
     * @param int         $toleranceminutes Tolérance avant le début et après la fin
     * @return array{0:int,1:int} [début, fin] en timestamps Unix
     */
    public static function compute(int $dateseance, ?string $heuredebut, ?string $heurefin, int $toleranceminutes = self::DEFAULT_TOLERANCE_MINUTES): array
    {
        $tz = new DateTimeZone(self::TIMEZONE);
        $day = date('Y-m-d', $dateseance);

        $start = new DateTime($day . ' ' . (!empty($heuredebut) ? $heuredebut : '00:00:00'), $tz);
        $end = new DateTime($day . ' ' . (!empty($heurefin) ? $heurefin : '23:59:59'), $tz);

        return [
            $start->getTimestamp() - ($toleranceminutes * 60),
            $end->getTimestamp() + ($toleranceminutes * 60),
        ];
    }

    /**
     * Indique si l'émargement est ouvert à l'instant $now.
     *
     * @param int $now   Timestamp Unix
     * @param int[] $window Créneau renvoyé par compute()
     * @return bool
     */
    public static function isOpen(int $now, array $window): bool
    {
        return $now >= $window[0] && $now <= $window[1];
    }
}
