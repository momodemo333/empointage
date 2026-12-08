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
 * \file    class/actions_empointage.class.php
 * \ingroup empointage
 * \brief   Hooks: automatic database migrations after a file-only update.
 */
class ActionsEmpointage
{
	/** @var DoliDB */
	public $db;

	/** @var string */
	public $error = '';

	/** @var string[] */
	public $errors = array();

	/** @var array<string,mixed> */
	public $results = array();

	/** @var string */
	public $resprints = '';

	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Run pending database migrations after a file-only upgrade.
	 *
	 * @param array<string,mixed> $parameters  Parameters
	 * @param object|null         $object      Object
	 * @param string              $action      Action
	 * @param HookManager         $hookmanager Hook manager
	 * @return int
	 */
	public function printCommonFooter($parameters, &$object, &$action, $hookmanager)
	{
		if (!isModEnabled('empointage')) {
			return 0;
		}
		dol_include_once('/empointage/class/empointagemigrations.class.php');
		if (class_exists('EmpointageMigrations') && getDolGlobalString('EMPOINTAGE_DB_VERSION') !== EmpointageMigrations::MODULE_VERSION) {
			EmpointageMigrations::runIfNeeded($this->db);
		}
		return 0;
	}
}
