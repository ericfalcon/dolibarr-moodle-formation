<?php

use PHPUnit\Framework\TestCase;

/**
 * Dolibarr 24 exige par défaut un jeton CSRF sur toute action passée en
 * GET (MAIN_SECURITY_CSRF_WITH_TOKEN = 3), sauf quelques actions
 * d'affichage. Un lien ou une redirection avec action=… sans token=
 * aboutit alors à une erreur 403.
 *
 * @coversNothing
 */
class CsrfTokenLinksTest extends TestCase
{
    /** Actions que Dolibarr accepte sans jeton (main.inc.php, $legitimate_actions). */
    const LEGITIMATE = ['check', 'create', 'create2', 'createcard', 'edit', 'file_manager', 'history', 'presend', 'preview', 'specimen', 'view'];

    public function testGetLinksWithActionCarryAToken(): void
    {
        $offenders = [];
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(GF_MODULE_DIR, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $path = $file->getPathname();
            if (substr($path, -4) !== '.php' || strpos($path, GF_MODULE_DIR . '/lheo/') === 0) {
                continue;
            }
            foreach (file($path) as $n => $line) {
                if (!preg_match('/href=|Location:/', $line) || !preg_match_all('/[?&]action=([a-z_0-9]+)/i', $line, $m)) {
                    continue;
                }
                foreach ($m[1] as $action) {
                    if (!in_array($action, self::LEGITIMATE, true) && strpos($line, 'token=') === false) {
                        $offenders[] = substr($path, strlen(GF_MODULE_DIR) + 1) . ':' . ($n + 1) . ' action=' . $action;
                    }
                }
            }
        }
        $this->assertSame([], $offenders, 'Lien GET avec action sans jeton CSRF (403 sous Dolibarr 24)');
    }
}
