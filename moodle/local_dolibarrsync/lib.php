<?php
// Fichier de callbacks standard requis par certains points d'ancrage Moodle.
// Le plugin local_dolibarrsync n'a pas de callback de navigation ou de
// paramètre de settings.php complexe pour l'instant : ce fichier reste
// volontairement minimal et sera enrichi si des hooks (ex. affichage
// d'un statut de sync dans le profil utilisateur) sont ajoutés plus tard.

defined('MOODLE_INTERNAL') || die();

/**
 * Regroupe une liste d'horodatages de logs en "sessions d'activité" :
 * deux événements séparés de moins de $inactivitythreshold secondes
 * appartiennent à la même session ; un silence plus long marque une
 * coupure. Additionne ensuite la durée de chaque session détectée.
 *
 * Remplace l'ancienne méthode par amplitude globale (premier événement
 * au dernier de la journée), qui surestimait grossièrement le temps
 * réel dès qu'il y avait un long silence entre deux clics dans la même
 * journée (constaté et signalé par l'utilisateur le 25/08).
 *
 * Une session ne contenant qu'un seul événement compte pour 0 seconde
 * (choix conservateur assumé : impossible de savoir combien de temps a
 * été passé sur un clic isolé sans action suivante) — reflété dans
 * $eventcount et $sessioncount pour rester transparent sur ce que la
 * mesure capture réellement.
 *
 * @param array $timestamps Timestamps Unix, non nécessairement triés
 * @param int $inactivitythreshold Secondes d'inactivité avant coupure (défaut 20 min)
 * @return array{totalseconds:int,sessioncount:int,eventcount:int,activedays:int,firstaccess:int,lastaccess:int}
 */
function local_dolibarrsync_compute_session_stats(array $timestamps, int $inactivitythreshold = 1200): array {
    $timestamps = array_map('intval', $timestamps);
    sort($timestamps);

    $eventcount = count($timestamps);
    if ($eventcount === 0) {
        return ['totalseconds' => 0, 'sessioncount' => 0, 'eventcount' => 0, 'activedays' => 0, 'firstaccess' => 0, 'lastaccess' => 0];
    }

    $totalseconds = 0;
    $sessioncount = 1;
    $sessionstart = $timestamps[0];
    $prev = $timestamps[0];
    $days = [];

    foreach ($timestamps as $ts) {
        $days[(int) floor($ts / 86400)] = true;

        $gap = $ts - $prev;
        if ($gap > $inactivitythreshold) {
            $totalseconds += ($prev - $sessionstart);
            $sessionstart = $ts;
            $sessioncount++;
        }
        $prev = $ts;
    }
    $totalseconds += ($prev - $sessionstart); // clôture de la dernière session

    return [
        'totalseconds' => $totalseconds,
        'sessioncount' => $sessioncount,
        'eventcount'   => $eventcount,
        'activedays'   => count($days),
        'firstaccess'  => $timestamps[0],
        'lastaccess'   => $timestamps[$eventcount - 1],
    ];
}
