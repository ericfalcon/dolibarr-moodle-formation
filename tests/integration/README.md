# Tests d'intégration

Installent pour de vrai Dolibarr et Moodle, puis pilotent le module dans un
navigateur. La CI les lance pour chaque couple de versions pris en charge
(job `integration` de [ci.yml](../../.github/workflows/ci.yml)).

| Fichier | Rôle |
|---|---|
| `install_dolibarr.sh` | installe Dolibarr sur PostgreSQL, déploie le zip du module par l'écran « Déployer un module externe », l'active et charge `fixtures.sql` |
| `fixtures.sql` | données fictives : formation, trois sessions (sous-traitance reçue, donnée, en propre), séances, inscriptions, émargements |
| `install_moodle.sh` | installe Moodle avec le plugin et lance `moodle_ws_setup.php` |
| `moodle_ws_setup.php` | configure le service web comme l'indique l'écran de configuration du module (compte dédié, rôle, utilisateur autorisé, jeton) et crée un cours |
| `dolibarr_ui.js` | parcours de l'interface : pages du module, BPF, export CSV, inscription, reconduction, PDF, éditeur LHEO |
| `e2e.js` | scénario Dolibarr ↔ Moodle : configuration, catalogue, inscriptions sur deux sessions, progression, désinscriptions, suspension puis réactivation du compte |

Chaque script s'arrête en erreur au premier problème : page en erreur HTTP,
message PHP ou SQL affiché, erreur JavaScript, ou état Moodle inattendu.

## En local

Il faut PHP, PostgreSQL (17 pour Moodle 5.3), Node.js et Playwright
(`npm install --no-save playwright && npx playwright install chromium` dans ce
dossier), ainsi que les sources de Dolibarr et de Moodle (`composer install
--no-dev` pour Moodle 5.1 et suivants).

```bash
export PGHOST=127.0.0.1 PGPORT=5432 PGUSER=postgres PGPASSWORD=postgres
scripts/build_dolibarr_module.sh
tests/integration/install_dolibarr.sh ~/src/dolibarr 8080 dolibarr dist/module_gestionformation-*.zip
node tests/integration/dolibarr_ui.js http://127.0.0.1:8080
tests/integration/install_moodle.sh ~/src/moodle 8081 moodle moodle/local_dolibarrsync /tmp/moodle.env
. /tmp/moodle.env
psql -d dolibarr -c "UPDATE llx_formation SET modalite = 'mixte', fk_moodle_course = $MOODLE_COURSE WHERE rowid = 1"
node tests/integration/e2e.js http://127.0.0.1:8080 http://127.0.0.1:8081 "$MOODLE_TOKEN" moodle "$MOODLE_COURSE"
```

Les scripts écrivent `config.php` (Moodle) et `conf.php` (Dolibarr) dans les
dossiers donnés : utiliser des copies dédiées aux tests.
