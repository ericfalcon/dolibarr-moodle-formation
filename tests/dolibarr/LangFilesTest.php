<?php

use PHPUnit\Framework\TestCase;

/**
 * Les fichiers de langue fr_FR et en_US doivent définir les mêmes clés,
 * sans doublon, pour qu'aucun texte ne s'affiche sous forme de clé brute.
 */
class LangFilesTest extends TestCase
{
    private function keys(string $lang): array
    {
        $keys = [];
        foreach (file(GF_MODULE_DIR . '/langs/' . $lang . '/gestionformation.lang') as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            $this->assertStringContainsString('=', $line, $lang . ' : ligne sans "=" : ' . $line);
            $keys[] = substr($line, 0, strpos($line, '='));
        }
        return $keys;
    }

    public function testSameKeysWithoutDuplicates(): void
    {
        $fr = $this->keys('fr_FR');
        $en = $this->keys('en_US');
        $this->assertSame([], array_keys(array_filter(array_count_values($fr), function ($n) { return $n > 1; })), 'doublons fr_FR');
        $this->assertSame([], array_keys(array_filter(array_count_values($en), function ($n) { return $n > 1; })), 'doublons en_US');
        $this->assertSame([], array_values(array_diff($fr, $en)), 'clés absentes de en_US');
        $this->assertSame([], array_values(array_diff($en, $fr)), 'clés absentes de fr_FR');
    }

    /** Clés du cœur de Dolibarr utilisées par le module. */
    private const CORE_KEYS = [
        'Active', 'Cancel', 'Create', 'Delete', 'Description', 'Draft', 'ErrorRecordNotFound', 'HT', 'Label', 'Modify',
        'No', 'NoRecordFound', 'None', 'NotEnoughPermissions', 'Parameter', 'Ref', 'Save', 'SetupSaved', 'Status',
        'Statut', 'ThirdParty', 'Value', 'Yes',
    ];

    /**
     * Toute clé littérale utilisée par $langs->trans('…') dans le module
     * doit exister (les clés construites par concaténation sont ignorées).
     */
    public function testUsedKeysExist(): void
    {
        $defined = array_flip(array_merge($this->keys('fr_FR'), self::CORE_KEYS));
        $missing = [];
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(GF_MODULE_DIR));
        foreach ($it as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            preg_match_all('/->trans(?:noentities)?(?:noconv)?\(\s*\'([A-Za-z0-9_]+)\'\s*[,)]/', file_get_contents($file->getPathname()), $m);
            foreach ($m[1] as $key) {
                if (!isset($defined[$key])) {
                    $missing[$key] = basename($file->getPathname());
                }
            }
        }
        $this->assertSame([], $missing);
    }
}
