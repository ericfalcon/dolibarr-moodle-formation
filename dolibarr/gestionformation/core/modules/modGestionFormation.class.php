<?php
/**
 * Déclaration du module Dolibarr "gestionformation".
 * Pilotage du catalogue de formations (présentiel / distanciel / mixte),
 * sessions, séances, inscriptions, émargement et synchronisation Moodle/IOMAD.
 */

include_once DOL_DOCUMENT_ROOT . '/core/modules/DolibarrModules.class.php';

class modGestionFormation extends DolibarrModules
{
    public function __construct($db)
    {
        global $langs, $conf;

        $this->db = $db;

        // Identifiant unique du module — plage officielle réservée sur
        // Dolistore (193063-193082, 20 numéros). Déjà utilisés :
        // 193063 (attestationsap), 193064 (attestationsap_cesu),
        // 193065 (attestationsapmulti). Celui-ci est le suivant disponible.
        $this->numero = 193066;

        $this->rights_class = 'gestionformation';
        $this->family = 'hr'; // formation / ressources humaines
        $this->module_position = '90';

        $this->name = preg_replace('/^mod/i', '', get_class($this));
        $this->description = "Gestion de formations (présentiel, distanciel, mixte) avec synchronisation optionnelle Moodle/IOMAD";
        $this->descriptionlong = "Catalogue de formations, sessions, séances, inscriptions, émargement présentiel et synchronisation avec Moodle ou IOMAD pour la partie e-learning.";

        $this->editor_name = 'Eric Falcon';
        $this->editor_url = 'https://ericfalcon.fr';

        $this->version = '0.16.1';
        $this->const_name = 'MAIN_MODULE_' . strtoupper($this->name);

        $this->picto = 'gestionformation@gestionformation';

        // Tables SQL créées par le module.
        $this->module_parts = [];

        // Répertoires de données.
        $this->dirs = ['/gestionformation/temp', '/gestionformation/lheo'];

        // Config page.
        // Convention Dolibarr : le nom de fichier SANS préfixe "admin/",
        // Dolibarr le résout automatiquement vers /gestionformation/admin/setup.php
        $this->config_page_url = ['setup.php@gestionformation'];

        // Version minimale testée : Dolibarr 18 (et jusqu'à 21) ; PHP 7.4 à 8.4.
        $this->need_dolibarr_version = [18, 0];
        $this->phpmin = [7, 4];

        $this->depends = [];
        $this->requiredby = [];
        $this->conflictwith = [];
        $this->langfiles = ['gestionformation@gestionformation'];

        // Permissions.
        $this->rights = [];
        $r = 0;

        $this->rights[$r][0] = $this->numero . '01';
        $this->rights[$r][1] = 'Consulter les formations et sessions';
        $this->rights[$r][3] = 0;
        $this->rights[$r][4] = 'lire';
        $r++;

        $this->rights[$r][0] = $this->numero . '02';
        $this->rights[$r][1] = 'Créer/modifier les formations, sessions et inscriptions';
        $this->rights[$r][3] = 0;
        $this->rights[$r][4] = 'creer';
        $r++;

        $this->rights[$r][0] = $this->numero . '03';
        $this->rights[$r][1] = 'Administrer la synchronisation Moodle/IOMAD (config, tokens, suppression)';
        $this->rights[$r][3] = 0;
        $this->rights[$r][4] = 'admin_sync';

        // Tâches Cron : calcul dynamique du chemin réel du module (portable,
        // que l'installation soit directe ou sous custom/) — jamais de
        // chemin en dur, cohérent avec le mécanisme utilisé partout
        // ailleurs dans le module pour ne pas dépendre de l'emplacement
        // d'installation (cf. inc/bootstrap.php).
        $modulerootdir = dirname(dirname(__FILE__)); // .../gestionformation, depuis core/modules/
        $modulerelativepath = str_replace(DOL_DOCUMENT_ROOT, '', $modulerootdir);

        $this->cronjobs = [
            [
                'label'         => 'Gestion formation : synchronisation (tiers fermés, sessions expirées, inscriptions expirées)',
                'jobtype'       => 'method',
                'class'         => $modulerelativepath . '/class/cronjobs.class.php',
                'objectname'    => 'FormationCronJobs',
                'method'        => 'syncCheck',
                'parameters'    => '',
                'comment'       => 'Détecte les tiers fermés (Company IOMAD à suspendre), archive les sessions expirées, suspend les inscriptions Moodle expirées.',
                'frequency'     => 1,
                'unitfrequency' => 86400, // quotidien
                'status'        => 1,
                'test'          => '$conf->gestionformation->enabled',
                'priority'      => 50,
            ],
            [
                'label'         => 'Gestion formation : envoi des rappels de séance',
                'jobtype'       => 'method',
                'class'         => $modulerelativepath . '/class/cronjobs.class.php',
                'objectname'    => 'FormationCronJobs',
                'method'        => 'sendReminders',
                'parameters'    => '',
                'comment'       => 'Envoie un email de rappel aux inscrits la veille d\'une séance, une seule fois par séance.',
                'frequency'     => 1,
                'unitfrequency' => 86400, // quotidien
                'status'        => 1,
                'test'          => '$conf->gestionformation->enabled',
                'priority'      => 51,
            ],
            [
                'label'         => 'Gestion formation : envoi automatique des attestations',
                'jobtype'       => 'method',
                'class'         => $modulerelativepath . '/class/cronjobs.class.php',
                'objectname'    => 'FormationCronJobs',
                'method'        => 'sendAttestations',
                'parameters'    => '',
                'comment'       => 'Envoie l\'attestation d\'entrée à la date de début de session, une seule fois par inscription. L\'attestation de fin reste uniquement manuelle (nécessite un résultat d\'évaluation des acquis choisi par un humain) — jamais générée ni envoyée automatiquement.',
                'frequency'     => 1,
                'unitfrequency' => 86400, // quotidien
                'status'        => 1,
                'test'          => '$conf->gestionformation->enabled',
                'priority'      => 52,
            ],
        ];

        // Menus : entrée principale "Formations" (top menu) + sous-menu "Liste" et "Nouvelle formation".
        $this->menu = [];
        $r = 0;

        $this->menu[$r] = [
            'fk_menu'  => '',
            'type'     => 'top',
            'titre'    => 'GestionFormation',
            'prefix'   => img_picto('', 'gestionformation@gestionformation', 'class="paddingright pictofixedwidth"'),
            'mainmenu' => 'gestionformation',
            'url'      => '/gestionformation/list.php',
            'langs'    => 'gestionformation@gestionformation',
            'position' => 100,
            'enabled'  => '$conf->gestionformation->enabled',
            'perms'    => '$user->hasRight("gestionformation", "lire")',
            'target'   => '',
            'user'     => 2,
        ];
        $r++;

        $this->menu[$r] = [
            'fk_menu'  => 'fk_mainmenu=gestionformation',
            'type'     => 'left',
            'titre'    => 'Formations',
            'mainmenu' => 'gestionformation',
            'leftmenu' => 'gestionformation_list',
            'url'      => '/gestionformation/list.php',
            'langs'    => 'gestionformation@gestionformation',
            'position' => 101,
            'enabled'  => '$conf->gestionformation->enabled',
            'perms'    => '$user->hasRight("gestionformation", "lire")',
            'target'   => '',
            'user'     => 2,
        ];
        $r++;

        $this->menu[$r] = [
            'fk_menu'  => 'fk_mainmenu=gestionformation,fk_leftmenu=gestionformation_list',
            'type'     => 'left',
            'titre'    => 'NewFormation',
            'mainmenu' => 'gestionformation',
            'url'      => '/gestionformation/card.php?action=create',
            'langs'    => 'gestionformation@gestionformation',
            'position' => 102,
            'enabled'  => '$conf->gestionformation->enabled',
            'perms'    => '$user->hasRight("gestionformation", "creer")',
            'target'   => '',
            'user'     => 2,
        ];
        $r++;

        $this->menu[$r] = [
            'fk_menu'  => 'fk_mainmenu=gestionformation,fk_leftmenu=gestionformation_list',
            'type'     => 'left',
            'titre'    => 'ImportMoodleCatalog',
            'mainmenu' => 'gestionformation',
            'url'      => '/gestionformation/moodle_import.php',
            'langs'    => 'gestionformation@gestionformation',
            'position' => 103,
            'enabled'  => '$conf->gestionformation->enabled',
            'perms'    => '$user->hasRight("gestionformation", "creer")',
            'target'   => '',
            'user'     => 2,
        ];
        $r++;

        $this->menu[$r] = [
            'fk_menu'  => 'fk_mainmenu=gestionformation',
            'type'     => 'left',
            'titre'    => 'Bpf',
            'mainmenu' => 'gestionformation',
            'leftmenu' => 'gestionformation_bpf',
            'url'      => '/gestionformation/bpf.php',
            'langs'    => 'gestionformation@gestionformation',
            'position' => 105,
            'enabled'  => '$conf->gestionformation->enabled',
            'perms'    => '$user->hasRight("gestionformation", "lire")',
            'target'   => '',
            'user'     => 2,
        ];
        $r++;

        $this->menu[$r] = [
            'fk_menu'  => 'fk_mainmenu=gestionformation',
            'type'     => 'left',
            'titre'    => 'LheoEditor',
            'mainmenu' => 'gestionformation',
            'leftmenu' => 'gestionformation_lheo',
            'url'      => '/gestionformation/lheo.php',
            'langs'    => 'gestionformation@gestionformation',
            'position' => 106,
            'enabled'  => '$conf->gestionformation->enabled',
            'perms'    => '$user->hasRight("gestionformation", "lire")',
            'target'   => '',
            'user'     => 2,
        ];
        $r++;

        $this->menu[$r] = [
            'fk_menu'  => 'fk_mainmenu=gestionformation',
            'type'     => 'left',
            'titre'    => 'CompanyLinks',
            'mainmenu' => 'gestionformation',
            'leftmenu' => 'gestionformation_iomad',
            'url'      => '/gestionformation/company_link.php',
            'langs'    => 'gestionformation@gestionformation',
            'position' => 110,
            'enabled'  => '$conf->gestionformation->enabled && getDolGlobalInt("MOODLESYNC_HAS_IOMAD")',
            'perms'    => '$user->hasRight("gestionformation", "admin_sync")',
            'target'   => '',
            'user'     => 2,
        ];
        $r++;

        $this->menu[$r] = [
            'fk_menu'  => 'fk_mainmenu=gestionformation',
            'type'     => 'left',
            'titre'    => 'CompanyReport',
            'mainmenu' => 'gestionformation',
            'url'      => '/gestionformation/company_report.php',
            'langs'    => 'gestionformation@gestionformation',
            'position' => 111,
            'enabled'  => '$conf->gestionformation->enabled && getDolGlobalInt("MOODLESYNC_HAS_IOMAD")',
            'perms'    => '$user->hasRight("gestionformation", "lire")',
            'target'   => '',
            'user'     => 2,
        ];
        $r++;

        $this->menu[$r] = [
            'fk_menu'  => 'fk_mainmenu=gestionformation',
            'type'     => 'left',
            'titre'    => 'SyncPending',
            'mainmenu' => 'gestionformation',
            'url'      => '/gestionformation/sync_pending.php',
            'langs'    => 'gestionformation@gestionformation',
            'position' => 112,
            'enabled'  => '$conf->gestionformation->enabled && getDolGlobalInt("MOODLESYNC_HAS_IOMAD")',
            'perms'    => '$user->hasRight("gestionformation", "admin_sync")',
            'target'   => '',
            'user'     => 2,
        ];
        $r++;

        $this->menu[$r] = [
            'fk_menu'  => 'fk_mainmenu=gestionformation',
            'type'     => 'left',
            'titre'    => 'Setup',
            'mainmenu' => 'gestionformation',
            'url'      => '/gestionformation/admin/setup.php',
            'langs'    => 'gestionformation@gestionformation',
            'position' => 120,
            'enabled'  => '$conf->gestionformation->enabled',
            'perms'    => '$user->hasRight("gestionformation", "admin_sync")',
            'target'   => '',
            'user'     => 2,
        ];
    }

    public function init($options = '')
    {
        // Charge et exécute les fichiers llx_*.sql / llx_*.key.sql du dossier sql/
        // (création de la table llx_formation notamment). Sans cet appel,
        // le module s'active mais les tables ne sont jamais créées.
        $this->_load_tables('/gestionformation/sql/');

        $sql = [];
        return $this->_init($sql, $options);
    }

    public function remove($options = '')
    {
        $sql = [];
        return $this->_remove($sql, $options);
    }
}
