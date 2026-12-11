<?php
/**
 * Extraction des données du BPF pour une période (exercice comptable),
 * mises en forme pour BpfCalculator.
 *
 * Heures d'un stagiaire sur la période :
 *  1. heures_realisees saisie sur l'inscription, si la session se termine
 *     dans la période ;
 *  2. sinon, si la session a des séances : durée des séances de la
 *     période auxquelles il a émargé ;
 *  3. sinon (session sans séance, e-learning) : durée en heures de la
 *     formation, si le stagiaire est présent ou a terminé et que la
 *     session se termine dans la période.
 * Les montants (produits, achats de sous-traitance) sont comptés sur
 * l'exercice où la session se termine, de même que les heures du
 * sous-traitant d'une session confiée sans séance (durée de la formation).
 */
class BpfCollector
{
    /** @var DoliDB */
    private $db;

    /** @var array Avertissements [code, référence] */
    public $warnings = [];

    /** @var array Détail par stagiaire, pour contrôle à l'écran */
    public $details = [];

    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * Durée d'une séance en heures à partir de heures « HH:MM[:SS] ».
     *
     * @param string|null $debut Heure de début
     * @param string|null $fin   Heure de fin
     * @return float 0 si incomplète ou incohérente
     */
    public static function seanceHours(?string $debut, ?string $fin): float
    {
        $parse = function ($h) {
            if (!preg_match('/^(\d{1,2}):(\d{2})/', (string) $h, $m)) {
                return null;
            }
            return (int) $m[1] * 60 + (int) $m[2];
        };
        $d = $parse($debut);
        $f = $parse($fin);
        if ($d === null || $f === null || $f <= $d) {
            return 0.0;
        }
        return round(($f - $d) / 60, 2);
    }

    /**
     * @param string $from Premier jour de l'exercice (Y-m-d)
     * @param string $to   Dernier jour de l'exercice (Y-m-d)
     * @return array{stagiaires: array, seances: array, achats: array}|false
     */
    public function collect(string $from, string $to)
    {
        $this->warnings = [];
        $this->details = [];
        $p = MAIN_DB_PREFIX;
        $qfrom = "'" . $this->db->escape($from) . "'";
        $qto = "'" . $this->db->escape($to) . "'";
        $entity = getEntity('formation');

        // Séances de la période.
        $seances = [];
        $hoursbyseance = [];
        $sql = 'SELECT se.rowid, se.fk_session, se.heure_debut, se.heure_fin, se.fk_formateur,'
            . ' s.bpf_activite, s.fk_soc_soustraitant, s.ref'
            . ' FROM ' . $p . 'formation_seance as se'
            . ' JOIN ' . $p . 'formation_session as s ON s.rowid = se.fk_session'
            . ' WHERE se.date_seance >= ' . $qfrom . ' AND se.date_seance <= ' . $qto
            . ' AND s.entity IN (' . $entity . ')';
        $resql = $this->db->query($sql);
        if (!$resql) {
            return false;
        }
        while ($obj = $this->db->fetch_object($resql)) {
            $h = self::seanceHours($obj->heure_debut, $obj->heure_fin);
            if ($h <= 0) {
                $this->warnings[] = ['BpfWarnSeanceNoHours', $obj->ref];
            }
            $hoursbyseance[(int) $obj->rowid] = $h;
            $seances[] = [
                'heures' => $h,
                'activite' => $obj->bpf_activite ?: BpfCalculator::ACTIVITE_PROPRE,
                'fk_formateur' => $obj->fk_formateur ? (int) $obj->fk_formateur : null,
                'fk_soustraitant' => $obj->fk_soc_soustraitant ? (int) $obj->fk_soc_soustraitant : null,
                'fk_session' => (int) $obj->fk_session,
            ];
        }

        // Sessions concernées : séance dans la période, ou dates de session
        // qui chevauchent la période. Fin de session = date de fin, sinon
        // dernière séance, sinon date de début.
        $sql = 'SELECT s.rowid, s.ref, s.bpf_activite, s.fk_soc_donneur_ordre, s.fk_soc_soustraitant, s.montant_soustraitance_ht,'
            . ' s.date_debut_globale, s.date_fin_globale,'
            . ' f.duree_heures, f.bpf_objectif, f.nsf_code, f.nsf_libelle,'
            . ' (SELECT MAX(x.date_seance) FROM ' . $p . 'formation_seance as x WHERE x.fk_session = s.rowid) as derniere_seance,'
            . ' (SELECT COUNT(*) FROM ' . $p . 'formation_seance as y WHERE y.fk_session = s.rowid) as nb_seances'
            . ' FROM ' . $p . 'formation_session as s'
            . ' JOIN ' . $p . 'formation as f ON f.rowid = s.fk_formation'
            . ' WHERE s.entity IN (' . $entity . ')'
            . ' AND (EXISTS (SELECT 1 FROM ' . $p . 'formation_seance as z WHERE z.fk_session = s.rowid'
            . ' AND z.date_seance >= ' . $qfrom . ' AND z.date_seance <= ' . $qto . ')'
            . ' OR (s.date_debut_globale <= ' . $qto . ' AND COALESCE(s.date_fin_globale, s.date_debut_globale) >= ' . $qfrom . '))';
        $resql = $this->db->query($sql);
        if (!$resql) {
            return false;
        }
        $sessions = [];
        $achats = [];
        while ($obj = $this->db->fetch_object($resql)) {
            $end = $obj->date_fin_globale ?: ($obj->derniere_seance ?: $obj->date_debut_globale);
            $end = $end ? substr((string) $end, 0, 10) : null;
            $obj->ends_in_period = $end !== null && $end >= $from && $end <= $to;
            $sessions[(int) $obj->rowid] = $obj;

            if ($obj->bpf_activite === BpfCalculator::ACTIVITE_DONNEE && $obj->ends_in_period) {
                // Sans séance, les heures dispensées par le sous-traitant
                // sont la durée de la formation (cadre E).
                if ((int) $obj->nb_seances === 0) {
                    if ($obj->duree_heures === null || $obj->duree_heures === '') {
                        $this->warnings[] = ['BpfWarnNoDureeHeures', $obj->ref];
                    }
                    $seances[] = [
                        'heures' => (float) $obj->duree_heures,
                        'activite' => BpfCalculator::ACTIVITE_DONNEE,
                        'fk_formateur' => null,
                        'fk_soustraitant' => $obj->fk_soc_soustraitant ? (int) $obj->fk_soc_soustraitant : null,
                        'fk_session' => (int) $obj->rowid,
                    ];
                }
                if ($obj->montant_soustraitance_ht === null || $obj->montant_soustraitance_ht === '') {
                    $this->warnings[] = ['BpfWarnNoMontantSousTraitance', $obj->ref];
                } else {
                    $achats[] = (float) $obj->montant_soustraitance_ht;
                }
            }
        }
        if (!$sessions) {
            return ['stagiaires' => [], 'seances' => $seances, 'achats' => $achats];
        }

        // Émargements des séances de la période.
        $presences = [];
        if ($hoursbyseance) {
            $sql = 'SELECT fk_inscription, fk_seance FROM ' . $p . 'formation_emargement'
                . ' WHERE fk_seance IN (' . implode(',', array_keys($hoursbyseance)) . ')';
            $resql = $this->db->query($sql);
            if (!$resql) {
                return false;
            }
            while ($obj = $this->db->fetch_object($resql)) {
                $presences[(int) $obj->fk_inscription][(int) $obj->fk_seance] = true;
            }
        }

        $sql = 'SELECT rowid, fk_session, firstname, lastname, statut, bpf_activite, bpf_type_stagiaire,'
            . ' bpf_financement, montant_ht, heures_realisees'
            . ' FROM ' . $p . 'formation_inscription'
            . ' WHERE fk_session IN (' . implode(',', array_keys($sessions)) . ')'
            . ' ORDER BY fk_session, lastname, firstname';
        $resql = $this->db->query($sql);
        if (!$resql) {
            return false;
        }
        $stagiaires = [];
        while ($obj = $this->db->fetch_object($resql)) {
            $s = $sessions[(int) $obj->fk_session];
            $ref = $s->ref . ' / ' . trim($obj->lastname . ' ' . $obj->firstname);

            if ($obj->heures_realisees !== null && $obj->heures_realisees !== '') {
                $heures = $s->ends_in_period ? (float) $obj->heures_realisees : 0.0;
                $source = 'BpfHoursManual';
            } elseif ((int) $s->nb_seances > 0) {
                $heures = 0.0;
                foreach (array_keys($presences[(int) $obj->rowid] ?? []) as $seanceid) {
                    $heures += $hoursbyseance[$seanceid] ?? 0;
                }
                $source = 'BpfHoursEmargement';
            } else {
                $heures = 0.0;
                if ($s->ends_in_period && in_array($obj->statut, ['present', 'termine'], true)) {
                    if ($s->duree_heures === null || $s->duree_heures === '') {
                        $this->warnings[] = ['BpfWarnNoDureeHeures', $s->ref];
                    } else {
                        $heures = (float) $s->duree_heures;
                    }
                }
                $source = 'BpfHoursFormation';
            }

            $activite = $obj->bpf_activite ?: ($s->bpf_activite ?: BpfCalculator::ACTIVITE_PROPRE);
            $row = [
                'ref' => $ref,
                'activite' => $activite,
                'type_stagiaire' => $obj->bpf_type_stagiaire ?: null,
                'financement' => $obj->bpf_financement ?: null,
                'heures' => round($heures, 2),
                'montant_ht' => $s->ends_in_period && $obj->montant_ht !== null && $obj->montant_ht !== '' ? (float) $obj->montant_ht : null,
                'objectif' => $s->bpf_objectif ?: null,
                'nsf_code' => $s->nsf_code,
                'nsf_libelle' => $s->nsf_libelle,
            ];
            $stagiaires[] = $row;
            $this->details[] = $row + [
                'fk_session' => (int) $obj->fk_session,
                'fk_inscription' => (int) $obj->rowid,
                'source' => $source,
            ];
        }

        return ['stagiaires' => $stagiaires, 'seances' => $seances, 'achats' => $achats];
    }
}
