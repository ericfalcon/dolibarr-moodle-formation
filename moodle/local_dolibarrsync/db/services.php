<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Déclaration des fonctions externes exposées par local_dolibarrsync
 * et du service web dédié à Dolibarr.
 *
 * @package    local_dolibarrsync
 * @copyright  2026 Eric Falcon
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'local_dolibarrsync_get_platform_capabilities' => [
        'classname'   => 'local_dolibarrsync\external\get_platform_capabilities',
        'methodname'  => 'execute',
        'description' => 'Détecte la présence d\'IOMAD et retourne la version du plugin et les fonctionnalités disponibles.',
        'type'        => 'read',
        'ajax'        => false,
    ],
    'local_dolibarrsync_get_course_catalog' => [
        'classname'   => 'local_dolibarrsync\external\get_course_catalog',
        'methodname'  => 'execute',
        'description' => 'Liste les cours disponibles (catégorie, résumé, image ; companies et licences si IOMAD).',
        'type'        => 'read',
        'ajax'        => false,
    ],
    'local_dolibarrsync_enrol_user' => [
        'classname'   => 'local_dolibarrsync\external\enrol_user',
        'methodname'  => 'execute',
        'description' => 'Crée l\'utilisateur et le groupe si besoin, inscrit avec dates et ajoute au groupe (une transaction).',
        'type'        => 'write',
        'ajax'        => false,
    ],
    'local_dolibarrsync_get_enrolment_status' => [
        'classname'   => 'local_dolibarrsync\external\get_enrolment_status',
        'methodname'  => 'execute',
        'description' => 'Retourne le statut d\'inscription et de complétion d\'un utilisateur sur un cours.',
        'type'        => 'read',
        'ajax'        => false,
    ],
    'local_dolibarrsync_get_daily_connection_time' => [
        'classname'   => 'local_dolibarrsync\external\get_daily_connection_time',
        'methodname'  => 'execute',
        'description' => 'Calcule un temps de connexion approximatif pour une journée donnée, à partir des logs Moodle réels.',
        'type'        => 'read',
        'ajax'        => false,
    ],
    'local_dolibarrsync_get_total_connection_time' => [
        'classname'   => 'local_dolibarrsync\external\get_total_connection_time',
        'methodname'  => 'execute',
        'description' => 'Cumule un temps de connexion estimé sur une période (justification financeur).',
        'type'        => 'read',
        'ajax'        => false,
    ],
    'local_dolibarrsync_get_iomad_companies' => [
        'classname'   => 'local_dolibarrsync\external\get_iomad_companies',
        'methodname'  => 'execute',
        'description' => 'Liste les Companies IOMAD (vide si IOMAD non installé).',
        'type'        => 'read',
        'ajax'        => false,
    ],
    'local_dolibarrsync_get_company_completion_report' => [
        'classname'   => 'local_dolibarrsync\external\get_company_completion_report',
        'methodname'  => 'execute',
        'description' => 'Rapport de complétion consolidé pour tous les utilisateurs d\'une Company IOMAD sur un cours donné.',
        'type'        => 'read',
        'ajax'        => false,
    ],
    'local_dolibarrsync_get_course_info' => [
        'classname'   => 'local_dolibarrsync\external\get_course_info',
        'methodname'  => 'execute',
        'description' => 'Retourne le nom court et les Companies IOMAD propriétaires/partagées d\'un cours donné.',
        'type'        => 'read',
        'ajax'        => false,
    ],
    'local_dolibarrsync_update_company_status' => [
        'classname'   => 'local_dolibarrsync\external\update_company_status',
        'methodname'  => 'execute',
        'description' => 'Suspend ou réactive une Company IOMAD (jamais de suppression réelle via cette fonction).',
        'type'        => 'write',
        'ajax'        => false,
    ],
    'local_dolibarrsync_unenrol_user' => [
        'classname'   => 'local_dolibarrsync\external\unenrol_user',
        'methodname'  => 'execute',
        'description' => 'Retire un participant du groupe de sa session et suspend son inscription (jamais de suppression).',
        'type'        => 'write',
        'ajax'        => false,
    ],
    'local_dolibarrsync_suspend_expired_enrolments' => [
        'classname'   => 'local_dolibarrsync\external\suspend_expired_enrolments',
        'methodname'  => 'execute',
        'description' => 'Suspend les inscriptions manuelles dont la date de fin est dépassée (jamais de suppression).',
        'type'        => 'write',
        'ajax'        => false,
    ],
    'local_dolibarrsync_get_course_competency_result' => [
        'classname'   => 'local_dolibarrsync\external\get_course_competency_result',
        'methodname'  => 'execute',
        'description' => 'Résultat agrégé des compétences d\'un utilisateur sur un cours, si utilisées et complètes.',
        'type'        => 'read',
        'ajax'        => false,
    ],
    'local_dolibarrsync_get_company_info' => [
        'classname'   => 'local_dolibarrsync\external\get_company_info',
        'methodname'  => 'execute',
        'description' => 'Recherche une Company IOMAD existante par ID ou shortname (lecture seule).',
        'type'        => 'read',
        'ajax'        => false,
    ],
    'local_dolibarrsync_create_company' => [
        'classname'   => 'local_dolibarrsync\external\create_company',
        'methodname'  => 'execute',
        'description' => 'Crée une Company IOMAD minimale (jamais testé en conditions réelles au 25/08, à valider).',
        'type'        => 'write',
        'ajax'        => false,
    ],
];

$services = [
    'Dolibarr Sync Service' => [
        'functions'       => array_keys($functions),
        'restrictedusers' => 1,
        'enabled'         => 1,
        'shortname'       => 'dolibarrsync',
    ],
];
