<?php
/**
 * Pré-remplissage d'une fiche de l'éditeur LHEO à partir d'une formation
 * Dolibarr, de ses sessions et de la société (organisme). Classe pure :
 * les données arrivent en tableaux, pour être testable sans Dolibarr.
 *
 * Les valeurs par défaut reprennent emptyFiche(), emptyAction() et
 * emptySess() de l'éditeur (lheo/editeur-lheo-edof.html) : un test
 * vérifie que les clés restent les mêmes après une mise à jour de
 * l'éditeur (scripts/sync_editeur_lheo.sh).
 */
class LheoPrefill
{
    public const FICHE_DEFAULTS = [
        'id' => '', 'intitule' => '', 'numIntOf' => '', 'siret' => '', 'raisonSociale' => '',
        'numActivite' => '', 'codeUAI' => '', 'typeOffre' => 'certification',
        'objGen' => '6', 'certif' => 'N', 'parcours' => '2',
        'rncp' => '', 'rs' => '', 'cpf' => '', 'certifinfo' => '',
        'resumeContenu' => '', 'categorisationOffre' => '', 'vaeRncpList' => [],
        'blocsCompetences' => [], 'blocsModifiables' => '0',
        'formacode' => [], 'nsf' => [], 'rome' => [],
        'nivE' => '0', 'nivS' => '0',
        'objectif' => '', 'contenu' => '', 'resultats' => '', 'rythme' => '', 'url' => '', 'actions' => [],
    ];

    public const ACTION_DEFAULTS = [
        'num' => '', 'modEns' => '0', 'niveauEntreeObl' => '0', 'aPrereq' => '0',
        'dureeTotal' => '', 'duree' => '', 'dureeEntreprise' => '',
        'prix' => '', 'prixHoraire' => '', 'lang' => 'FR',
        'tva' => '0.0', 'certifInclus' => '0', 'gfe' => '', 'tel' => '', 'email' => '',
        'codesAdm' => ['99999'], 'codesRythme' => ['5'], 'fraisJury' => '', 'fraisAnpec' => '', 'detailFraisAnpec' => '',
        'entSor' => '0', 'prereq' => '', 'modPed' => '', 'handicap' => '', 'modHandicap' => '', 'priseCharge' => '',
        'perim' => '', 'infoPerim' => '', 'infoRecrutement' => '', 'infoAdmission' => '', 'urlAct' => '',
        'restauration' => '', 'hebergement' => '', 'transport' => '', 'autresServices' => '',
        'adr' => '', 'cp' => '', 'ville' => '', 'dep' => '', 'reg' => '84', 'pays' => 'FR', 'lat' => '', 'lon' => '',
        'sessions' => [],
    ];

    public const SESSION_DEFAULTS = [
        'num' => '', 'debut' => '', 'fin' => '', 'etatRecrutement' => '1', 'garantie' => '0',
        'indColl' => '0', 'placesTotal' => '', 'placesFinancees' => '',
        'contactNom' => '', 'contactPrenom' => '', 'email' => '', 'tel' => '',
        'urlSess' => '', 'modParticulieres' => '',
    ];

    /** Région INSEE par département (même table que l'éditeur). */
    private const REGIONS = [
        '84' => '01 03 07 15 26 38 42 43 63 69 73 74', '27' => '21 25 39 58 70 71 89 90', '53' => '22 29 35 56',
        '24' => '18 28 36 37 41 45', '94' => '2A 2B', '44' => '08 10 51 52 54 55 57 67 68 88', '32' => '02 59 60 62 80',
        '11' => '75 77 78 91 92 93 94 95', '28' => '14 27 50 61 76', '75' => '16 17 19 23 24 33 40 47 64 79 86 87',
        '76' => '09 11 12 30 31 32 34 46 48 65 66 81 82', '52' => '44 49 53 72 85', '93' => '04 05 06 13 83 84',
        '01' => '971', '02' => '972', '03' => '973', '04' => '974', '06' => '976',
    ];

    /** Modalité Dolibarr => modEns LHEO (0 présentiel, 1 mixte, 2 distance). */
    private const MOD_ENS = ['presentiel' => '0', 'mixte' => '1', 'distanciel' => '2'];

    public static function depFromCp(string $cp): string
    {
        if (!preg_match('/^\d{5}$/', $cp)) {
            return '';
        }
        if (preg_match('/^9[78]/', $cp)) {
            return substr($cp, 0, 3);
        }
        if (substr($cp, 0, 2) === '20') {
            return ((int) substr($cp, 0, 3) < 202) ? '2A' : '2B';
        }
        return substr($cp, 0, 2);
    }

    public static function regFromDep(string $dep): string
    {
        if ($dep === '') {
            return '';
        }
        foreach (self::REGIONS as $reg => $deps) {
            if (in_array($dep, explode(' ', $deps), true)) {
                return (string) $reg;
            }
        }
        return '';
    }

    /** Nombre au format attendu par l'éditeur ("12" ou "12.5"). */
    private static function num($value): string
    {
        if ($value === null || $value === '' || !is_numeric($value) || (float) $value <= 0) {
            return '';
        }
        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    }

    /**
     * @param array  $formation ref, label, description, modalite, duree_heures, nsf_code, bpf_objectif, prix_ttc
     * @param array  $org       siret, name, nda, address, zip, town, phone, email, uai
     * @param array  $sessions  liste de [date_debut, date_fin, places] (dates AAAA-MM-JJ)
     * @param string $ficheId   identifiant de la nouvelle fiche
     */
    public static function build(array $formation, array $org, array $sessions, string $ficheId): array
    {
        $fiche = self::FICHE_DEFAULTS;
        $fiche['id'] = $ficheId;
        $fiche['intitule'] = trim((string) ($formation['label'] ?? ''));
        $fiche['numIntOf'] = trim((string) ($formation['ref'] ?? ''));
        $fiche['siret'] = preg_replace('/\D/', '', (string) ($org['siret'] ?? ''));
        $fiche['raisonSociale'] = trim((string) ($org['name'] ?? ''));
        $fiche['numActivite'] = preg_replace('/\s/', '', (string) ($org['nda'] ?? ''));
        $fiche['codeUAI'] = trim((string) ($org['uai'] ?? ''));
        $objectif = (string) ($formation['bpf_objectif'] ?? '');
        if ($objectif === 'bilan_competences') {
            $fiche['typeOffre'] = 'bilan';
        } elseif ($objectif === 'vae') {
            $fiche['typeOffre'] = 'vae';
        }
        $nsf = trim((string) ($formation['nsf_code'] ?? ''));
        if (preg_match('/^\d{3}$/', $nsf)) {
            $fiche['nsf'] = [$nsf];
        }
        $description = trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>'], "\n", (string) ($formation['description'] ?? ''))), ENT_QUOTES, 'UTF-8'));
        $fiche['contenu'] = $description;

        $action = self::ACTION_DEFAULTS;
        $base = ($fiche['numIntOf'] !== '' && strlen($fiche['numIntOf']) <= 20) ? $fiche['numIntOf'] : 'ACT';
        $action['num'] = $base . '-A1';
        $action['modEns'] = self::MOD_ENS[$formation['modalite'] ?? ''] ?? '0';
        $duree = self::num($formation['duree_heures'] ?? null);
        $action['dureeTotal'] = $duree;
        $action['duree'] = $duree;
        $action['prix'] = self::num($formation['prix_ttc'] ?? null);
        $action['tel'] = trim((string) ($org['phone'] ?? ''));
        $action['email'] = trim((string) ($org['email'] ?? ''));
        $action['adr'] = trim(str_replace(["\r\n", "\n"], ' ', (string) ($org['address'] ?? '')));
        $action['cp'] = trim((string) ($org['zip'] ?? ''));
        $action['ville'] = mb_strtoupper(trim((string) ($org['town'] ?? '')), 'UTF-8');
        $action['dep'] = self::depFromCp($action['cp']);
        $action['reg'] = self::regFromDep($action['dep']) ?: $action['reg'];
        if ($fiche['typeOffre'] === 'vae') {
            $action['codesAdm'] = ['92005'];
            $action['codesRythme'] = ['1', '3', '6'];
            $action['entSor'] = '1';
        }

        $n = 0;
        foreach ($sessions as $s) {
            $debut = substr((string) ($s['date_debut'] ?? ''), 0, 10);
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $debut)) {
                continue;
            }
            $fin = substr((string) ($s['date_fin'] ?? ''), 0, 10);
            $sess = self::SESSION_DEFAULTS;
            $sess['num'] = (strlen($action['num']) <= 24 ? $action['num'] : 'S') . '-S' . (++$n);
            $sess['debut'] = $debut;
            $sess['fin'] = preg_match('/^\d{4}-\d{2}-\d{2}$/', $fin) ? $fin : $debut;
            $sess['email'] = $action['email'];
            $sess['tel'] = $action['tel'];
            $places = (int) ($s['places'] ?? 0);
            $sess['placesTotal'] = $places > 0 ? (string) $places : '';
            $action['sessions'][] = $sess;
        }
        if (!$action['sessions']) {
            // L'éditeur attend au moins une session par action.
            $sess = self::SESSION_DEFAULTS;
            $sess['num'] = $action['num'] . '-S1';
            $sess['email'] = $action['email'];
            $sess['tel'] = $action['tel'];
            $action['sessions'][] = $sess;
        }
        $fiche['actions'] = [$action];
        return $fiche;
    }
}
