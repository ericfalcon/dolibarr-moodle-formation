<?php
/**
 * Calcul du bilan pédagogique et financier (BPF, cerfa 10443) à partir
 * de lignes déjà extraites de la base (voir BpfCollector). Aucune
 * requête ici : la classe est testable isolément.
 *
 * Règles de sous-traitance :
 *  - « propre » : stagiaires comptés en F (F-1, F-3, F-4), heures des
 *    formateurs de l'organisme en E ;
 *  - « soustraitance_donnee » (action confiée à un sous-traitant) :
 *    stagiaires comptés en F-1 ET en F-2, heures du sous-traitant en E
 *    (personnes extérieures), coût en D (achats de prestations) ;
 *  - « soustraitance_recue » (réalisée pour le compte d'un autre
 *    organisme de formation) : stagiaires comptés uniquement en G,
 *    produits en C-10 (contrats avec d'autres organismes de formation).
 */
class BpfCalculator
{
    public const ACTIVITE_PROPRE = 'propre';
    public const ACTIVITE_RECUE = 'soustraitance_recue';
    public const ACTIVITE_DONNEE = 'soustraitance_donnee';
    public const ACTIVITES = [self::ACTIVITE_PROPRE, self::ACTIVITE_RECUE, self::ACTIVITE_DONNEE];

    /** Cadre F-1 : type de stagiaires. */
    public const TYPES_STAGIAIRE = ['salarie', 'apprenti', 'demandeur_emploi', 'particulier', 'autre'];

    /** Financement → ligne du cadre C (origine des produits). */
    public const FINANCEMENTS = [
        'entreprise'               => 'c1',
        'opco_apprentissage'       => 'c2a',
        'opco_professionnalisation' => 'c2b',
        'opco_proa'                => 'c2c',
        'transition_pro'           => 'c2d',
        'cpf'                      => 'c2e',
        'fonds_demandeurs_emploi'  => 'c2f',
        'fonds_non_salaries'       => 'c2g',
        'opco_plan'                => 'c2h',
        'pouvoirs_publics_agents'  => 'c3',
        'europe'                   => 'c4',
        'etat'                     => 'c5',
        'region'                   => 'c6',
        'france_travail'           => 'c7',
        'autres_publics'           => 'c8',
        'particulier'              => 'c9',
        'organisme_formation'      => 'c10',
        'autre'                    => 'c11',
    ];

    public const C_LINES = [
        'c1', 'c2a', 'c2b', 'c2c', 'c2d', 'c2e', 'c2f', 'c2g', 'c2h',
        'c3', 'c4', 'c5', 'c6', 'c7', 'c8', 'c9', 'c10', 'c11',
    ];

    /** Cadre F-3 : objectif général des prestations. */
    public const OBJECTIFS = [
        'rncp_6_8', 'rncp_5', 'rncp_4', 'rncp_3', 'rncp_2', 'rncp_cqp_sans_niveau',
        'rs', 'cqp_non_enregistre', 'autre', 'bilan_competences', 'vae',
    ];

    /**
     * Type de stagiaire déduit du financement quand il n'est pas saisi.
     *
     * @param string|null $financement Code de financement
     * @return string
     */
    public static function defaultTypeStagiaire(?string $financement): string
    {
        switch ($financement) {
            case 'particulier':
                return 'particulier';
            case 'opco_apprentissage':
                return 'apprenti';
            case 'france_travail':
            case 'fonds_demandeurs_emploi':
                return 'demandeur_emploi';
            default:
                return 'salarie';
        }
    }

    /**
     * @param array $stagiaires Lignes [
     *     'ref' => string (pour les avertissements), 'activite' => string,
     *     'type_stagiaire' => ?string, 'financement' => ?string,
     *     'heures' => float, 'montant_ht' => ?float (null = hors période financière),
     *     'objectif' => ?string, 'nsf_code' => ?string, 'nsf_libelle' => ?string ]
     * @param array $seances Lignes [
     *     'heures' => float, 'activite' => string (de la session),
     *     'fk_formateur' => ?int, 'fk_soustraitant' => ?int ]
     * @param array $achats Montants HT des prestations sous-traitées (cadre D)
     * @return array
     */
    public static function compute(array $stagiaires, array $seances, array $achats = []): array
    {
        $result = [
            'C' => array_fill_keys(self::C_LINES, 0.0),
            'D' => ['achats' => 0.0],
            'E' => ['internes' => ['nb' => 0, 'heures' => 0.0], 'externes' => ['nb' => 0, 'heures' => 0.0]],
            'F1' => [],
            'F2' => ['nb' => 0, 'heures' => 0.0],
            'F3' => [],
            'F4' => [],
            'G' => ['nb' => 0, 'heures' => 0.0],
            'warnings' => [],
        ];
        foreach (self::TYPES_STAGIAIRE as $t) {
            $result['F1'][$t] = ['nb' => 0, 'heures' => 0.0];
        }
        foreach (self::OBJECTIFS as $o) {
            $result['F3'][$o] = ['nb' => 0, 'heures' => 0.0];
        }

        $nsf = [];
        foreach ($stagiaires as $s) {
            $heures = (float) ($s['heures'] ?? 0);
            $activite = in_array($s['activite'] ?? '', self::ACTIVITES, true) ? $s['activite'] : self::ACTIVITE_PROPRE;
            $financement = $s['financement'] ?? null;
            if ($activite === self::ACTIVITE_RECUE) {
                $financement = 'organisme_formation';
            } elseif (!isset(self::FINANCEMENTS[$financement])) {
                // Signalé seulement si le stagiaire compte dans le bilan.
                if ($heures > 0 || ($s['montant_ht'] !== null && $s['montant_ht'] !== '')) {
                    $result['warnings'][] = ['BpfWarnNoFinancement', $s['ref']];
                }
                $financement = 'entreprise';
            }

            if ($s['montant_ht'] !== null && $s['montant_ht'] !== '') {
                $result['C'][self::FINANCEMENTS[$financement]] += (float) $s['montant_ht'];
            }

            if ($heures <= 0) {
                continue;
            }

            if ($activite === self::ACTIVITE_RECUE) {
                $result['G']['nb']++;
                $result['G']['heures'] += $heures;
                continue;
            }

            $type = $s['type_stagiaire'] ?? null;
            if (!in_array($type, self::TYPES_STAGIAIRE, true)) {
                $type = self::defaultTypeStagiaire($financement);
            }
            $result['F1'][$type]['nb']++;
            $result['F1'][$type]['heures'] += $heures;

            if ($activite === self::ACTIVITE_DONNEE) {
                $result['F2']['nb']++;
                $result['F2']['heures'] += $heures;
            }

            $objectif = $s['objectif'] ?? null;
            if (!in_array($objectif, self::OBJECTIFS, true)) {
                $result['warnings'][] = ['BpfWarnNoObjectif', $s['ref']];
                $objectif = 'autre';
            }
            $result['F3'][$objectif]['nb']++;
            $result['F3'][$objectif]['heures'] += $heures;

            $code = trim((string) ($s['nsf_code'] ?? ''));
            if ($code === '') {
                $result['warnings'][] = ['BpfWarnNoNsf', $s['ref']];
                $code = '?';
            }
            if (!isset($nsf[$code])) {
                $nsf[$code] = ['code' => $code, 'libelle' => (string) ($s['nsf_libelle'] ?? ''), 'nb' => 0, 'heures' => 0.0];
            }
            $nsf[$code]['nb']++;
            $nsf[$code]['heures'] += $heures;
        }

        // F-4 : les cinq spécialités les plus importantes en heures, le
        // reste regroupé.
        usort($nsf, function ($a, $b) {
            return $b['heures'] <=> $a['heures'] ?: strcmp($a['code'], $b['code']);
        });
        $result['F4'] = array_slice($nsf, 0, 5);
        $others = array_slice($nsf, 5);
        if ($others) {
            $result['F4'][] = [
                'code' => '', 'libelle' => 'autres',
                'nb' => array_sum(array_column($others, 'nb')),
                'heures' => array_sum(array_column($others, 'heures')),
            ];
        }

        $formateurs = [];
        $soustraitants = [];
        foreach ($seances as $se) {
            $h = (float) ($se['heures'] ?? 0);
            if (($se['activite'] ?? '') === self::ACTIVITE_DONNEE) {
                $result['E']['externes']['heures'] += $h;
                if (!empty($se['fk_soustraitant'])) {
                    $soustraitants[(int) $se['fk_soustraitant']] = true;
                }
            } else {
                // Séances réalisées par l'organisme, y compris celles faites
                // pour le compte d'un autre organisme de formation.
                $result['E']['internes']['heures'] += $h;
                if (!empty($se['fk_formateur'])) {
                    $formateurs[(int) $se['fk_formateur']] = true;
                }
            }
        }
        $result['E']['internes']['nb'] = count($formateurs);
        $result['E']['externes']['nb'] = count($soustraitants);

        foreach ($achats as $montant) {
            $result['D']['achats'] += (float) $montant;
        }

        $result['totals'] = [
            'C' => array_sum($result['C']),
            'C2' => array_sum(array_intersect_key($result['C'], array_flip(['c2a', 'c2b', 'c2c', 'c2d', 'c2e', 'c2f', 'c2g', 'c2h']))),
            'F1' => [
                'nb' => array_sum(array_column($result['F1'], 'nb')),
                'heures' => array_sum(array_column($result['F1'], 'heures')),
            ],
        ];
        $result['warnings'] = array_values(array_unique($result['warnings'], SORT_REGULAR));

        return $result;
    }
}
