<?php

use PHPUnit\Framework\TestCase;

require_once GF_MODULE_DIR . '/class/lheoproxy.class.php';
require_once GF_MODULE_DIR . '/class/lheoprefill.class.php';
require_once GF_MODULE_DIR . '/class/lheostore.class.php';

/**
 * Éditeur LHEO embarqué : relais, pré-remplissage et stockage.
 */
class LheoTest extends TestCase
{
    public function testProxyKoumoulPassesSimpleParams(): void
    {
        $t = LheoProxy::buildUrl('/proxy/koumoul/', 'qs=NUMERO_FICHE%3A%22RNCP1%22&size=1&bad%5B%5D=x', '');
        $this->assertSame(
            'https://opendata.koumoul.com/data-fair/api/v1/datasets/competences-rncp/lines?qs=NUMERO_FICHE%3A%22RNCP1%22&size=1',
            $t['url']
        );
        $this->assertSame(['Accept: application/json'], $t['headers']);
        $rs = LheoProxy::buildUrl('/proxy/koumoul-rs', 'q=excel', '');
        $this->assertStringStartsWith('https://opendata.koumoul.com/data-fair/api/v1/datasets/competences-rs/lines?q=excel', $rs['url']);
    }

    public function testProxyApprentissageNeedsKeyAndKeepsDottedParam(): void
    {
        $this->assertSame(LheoProxy::ERR_NO_KEY, LheoProxy::buildUrl('/proxy/apprentissage/', 'identifiant.rncp=RNCP1', ''));
        $t = LheoProxy::buildUrl('/proxy/apprentissage/', 'identifiant.rncp=RNCP1&other=1', "abc\r\nX: y");
        $this->assertSame('https://api.apprentissage.beta.gouv.fr/api/certification/v1?identifiant.rncp=RNCP1', $t['url']);
        $this->assertContains('Authorization: Bearer abcX: y', $t['headers']);
    }

    public function testProxyRejectsUnknownRoute(): void
    {
        $this->assertSame(LheoProxy::ERR_UNKNOWN_ROUTE, LheoProxy::buildUrl('/proxy/../../etc/', '', 'k'));
        $this->assertSame(LheoProxy::ERR_UNKNOWN_ROUTE, LheoProxy::buildUrl('', '', 'k'));
    }

    /**
     * Les valeurs par défaut doivent avoir les mêmes clés que celles de
     * l'éditeur embarqué, sans quoi une mise à jour de l'éditeur doit
     * s'accompagner d'une mise à jour de LheoPrefill.
     */
    public function testDefaultsMatchEmbeddedEditor(): void
    {
        $html = file_get_contents(GF_MODULE_DIR . '/lheo/editeur-lheo-edof.html');
        foreach ([
            'emptyFiche' => LheoPrefill::FICHE_DEFAULTS,
            'emptyAction' => LheoPrefill::ACTION_DEFAULTS,
            'emptySess' => LheoPrefill::SESSION_DEFAULTS,
        ] as $fn => $defaults) {
            $this->assertSame(1, preg_match('/function ' . $fn . '\(\)\{return \{(.*?)\};\}/s', $html, $m), $fn);
            preg_match_all('/(?:^|[,{\s])([A-Za-z]+):/', $m[1], $keys);
            $jsKeys = array_values(array_unique($keys[1]));
            sort($jsKeys);
            $phpKeys = array_keys($defaults);
            sort($phpKeys);
            $this->assertSame($jsKeys, $phpKeys, $fn);
        }
    }

    public function testPrefillFromFormation(): void
    {
        $fiche = LheoPrefill::build(
            [
                'ref' => 'EXCEL1', 'label' => 'Excel avancé', 'description' => '<p>Tableaux</p><p>Graphiques &amp; macros</p>',
                'modalite' => 'mixte', 'duree_heures' => '14.00', 'nsf_code' => '326', 'bpf_objectif' => 'autre', 'prix_ttc' => '840.00000000',
            ],
            [
                'siret' => '123 456 789 00012', 'name' => 'Mon OF', 'nda' => '84 69 12345 69',
                'address' => "1 rue X\nBât. B", 'zip' => '69003', 'town' => 'Lyon', 'phone' => '0400000000', 'email' => 'of@example.org',
            ],
            [['date_debut' => '2027-02-01', 'date_fin' => '2027-02-02', 'places' => 8], ['date_debut' => null]],
            'fabc'
        );
        $this->assertSame('fabc', $fiche['id']);
        $this->assertSame('Excel avancé', $fiche['intitule']);
        $this->assertSame('12345678900012', $fiche['siret']);
        $this->assertSame('84691234569', $fiche['numActivite']);
        $this->assertSame(['326'], $fiche['nsf']);
        $this->assertSame("Tableaux\nGraphiques & macros", $fiche['contenu']);
        $this->assertSame('certification', $fiche['typeOffre']);
        $a = $fiche['actions'][0];
        $this->assertSame('EXCEL1-A1', $a['num']);
        $this->assertSame('1', $a['modEns']);
        $this->assertSame('14', $a['dureeTotal']);
        $this->assertSame('840', $a['prix']);
        $this->assertSame('1 rue X Bât. B', $a['adr']);
        $this->assertSame('LYON', $a['ville']);
        $this->assertSame('69', $a['dep']);
        $this->assertSame('84', $a['reg']);
        $this->assertCount(1, $a['sessions']);
        $this->assertSame(['EXCEL1-A1-S1', '2027-02-01', '2027-02-02', '8'], [
            $a['sessions'][0]['num'], $a['sessions'][0]['debut'], $a['sessions'][0]['fin'], $a['sessions'][0]['placesTotal'],
        ]);
    }

    public function testPrefillVaeAndEmptySessions(): void
    {
        $fiche = LheoPrefill::build(['ref' => 'V', 'label' => 'VAE', 'bpf_objectif' => 'vae', 'modalite' => 'distanciel'], ['zip' => '20090'], [], 'fv');
        $this->assertSame('vae', $fiche['typeOffre']);
        $a = $fiche['actions'][0];
        $this->assertSame('2', $a['modEns']);
        $this->assertSame(['92005'], $a['codesAdm']);
        $this->assertSame('2A', $a['dep']);
        $this->assertSame('94', $a['reg']);
        $this->assertCount(1, $a['sessions']);
        $this->assertSame('', $a['sessions'][0]['debut']);
    }

    public function testStoreSaveLoadAndDelete(): void
    {
        $db = new FakeDoliDB();
        $db->loadModuleSql('llx_formation_lheo.sql');
        $db->loadModuleSql('llx_formation_lheo.key.sql');
        $store = new LheoStore($db, 1);
        $f1 = ['id' => 'f1', 'intitule' => 'Un', 'actions' => []];
        $f2 = ['id' => 'f2', 'intitule' => 'Deux', 'actions' => [['num' => 'A']]];
        $this->assertSame(['saved' => 2, 'deleted' => 0], $store->save([$f1, $f2], [], ['f2' => 7], 1, '2026-12-11 10:00:00'));
        $this->assertSame('f2', $store->findByFormation(7));

        // Un autre poste a ajouté f3 entre-temps : f3 n'était pas connu, il reste.
        $store->save([$f1, $f2, ['id' => 'f3', 'actions' => []]], ['f1', 'f2'], [], 2, '2026-12-11 10:01:00');
        $f2['intitule'] = 'Deux bis';
        $this->assertSame(['saved' => 1, 'deleted' => 1], $store->save([$f2], ['f1', 'f2'], [], 1, '2026-12-11 10:02:00'));
        $all = $store->loadAll();
        $this->assertSame(['f2', 'f3'], array_column($all, 'fiche_id'));
        $this->assertSame('Deux bis', $all[0]['fiche']['intitule']);
        $this->assertSame(7, $all[0]['fk_formation']);
    }

    public function testStoreRejectsInvalidCatalogue(): void
    {
        $db = new FakeDoliDB();
        $db->loadModuleSql('llx_formation_lheo.sql');
        $store = new LheoStore($db, 1);
        $this->assertFalse($store->save(['x' => ['id' => 'f1', 'actions' => []]], [], [], 1, '2026-12-11'));
        $this->assertFalse($store->save([['id' => '../x', 'actions' => []]], [], [], 1, '2026-12-11'));
        $this->assertFalse($store->save([['id' => 'f1', 'actions' => []], ['id' => 'f1', 'actions' => []]], [], [], 1, '2026-12-11'));
        $this->assertSame('LheoErrorDuplicate', $store->error);
        $this->assertSame([], $store->loadAll());
    }
}
