<?php
// This file is part of Moodle - http://moodle.org/
//
// Plugin local_dolibarrsync
// Expose une API métier consolidée pour la synchronisation avec Dolibarr
// (catalogue de cours, inscription avec dates et groupe, détection IOMAD).

defined('MOODLE_INTERNAL') || die();

$plugin->component = 'local_dolibarrsync';
$plugin->version   = 2026121101; // YYYYMMDDXX
$plugin->release   = '0.10.0';
$plugin->requires  = 2022041900; // Moodle 4.0+
$plugin->maturity  = MATURITY_ALPHA;
