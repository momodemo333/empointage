<?php
/* Copyright (C) 2026 E-dem SRL <support@e-dem.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

// Not a page: nothing to run when the file is requested directly.
if (!defined('DOL_VERSION') && PHP_SAPI !== 'cli') {
	http_response_code(403);
	exit;
}

/**
 * \file    class/empointagemigrations.class.php
 * \ingroup empointage
 * \brief   Versioned, idempotent setup of the database of empointage.
 *
 * Dolibarr does not replay init() when module files are updated, so this also
 * runs from the printCommonFooter hook when EMPOINTAGE_DB_VERSION differs from
 * MODULE_VERSION. MODULE_VERSION must be bumped with the descriptor version.
 */

dol_include_once('/empointage/class/empointagemigrationhelper.class.php');

class EmpointageMigrations
{
	/** Keep in sync with modEmpointage::$version and the VERSION file */
	const MODULE_VERSION = '1.0.0';

	/**
	 * @param DoliDB $db Database handler
	 * @return EmpointageMigrationHelper
	 */
	public static function createHelper($db)
	{
		$helper = new EmpointageMigrationHelper($db, 'empointage', self::MODULE_VERSION);
		// 1.0.0: tables and keys come from sql/*.sql, loaded by init().
		// Future schema changes are registered here, for file-only updates.
		return $helper;
	}

	/**
	 * Run pending migrations (called by the footer hook).
	 *
	 * @param DoliDB $db Database handler
	 * @return array<string,mixed>
	 */
	public static function runIfNeeded($db)
	{
		return self::createHelper($db)->migrateIfNeeded();
	}
}
