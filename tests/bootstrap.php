<?php
/* Copyright (C) 2026 E-dem SRL <support@e-dem.com>
 * GPL v3 or later.
 *
 * Unit tests run on the pure classes only: no Dolibarr needed.
 */

define('EMPOINTAGE_MODULE_DIR', dirname(__DIR__));

foreach (array('empointagerules', 'empointagetimesheet', 'empointagecsv') as $c) {
	require_once EMPOINTAGE_MODULE_DIR . '/class/' . $c . '.class.php';
}
