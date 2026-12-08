<?php
/* Copyright (C) 2026 E-dem SRL <support@e-dem.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 */

// Not a page: nothing to run when the file is requested directly.
if (!defined('DOL_VERSION') && PHP_SAPI !== 'cli') {
	http_response_code(403);
	exit;
}

/**
 * \defgroup empointage Module empointage
 * \brief    Working time recording (time clock): arrival, breaks, departure,
 *           traced corrections by the manager, monthly exports.
 *
 * \file     core/modules/modEmpointage.class.php
 * \ingroup  empointage
 * \brief    Descriptor of module empointage.
 */

include_once DOL_DOCUMENT_ROOT . '/core/modules/DolibarrModules.class.php';

class modEmpointage extends DolibarrModules
{
	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		global $conf;

		$this->db = $db;

		$this->numero = 491419;
		$this->rights_class = 'empointage';
		$this->family = 'hr';
		$this->module_position = '90';
		$this->name = preg_replace('/^mod/i', '', get_class($this));
		$this->description = 'Working time recording (time clock): arrival, breaks, departure, traced corrections';
		$this->descriptionlong = 'Each worker punches in and out (time set by the server), sees his records and totals; the manager corrects with a mandatory reason, the original stays visible; monthly CSV and PDF exports; records kept at least 5 years. Belgium-ready.';
		$this->editor_name = 'E-dem SRL';
		$this->editor_url = 'https://www.e-dem.com';

		// Keep in sync with EmpointageMigrations::MODULE_VERSION and VERSION.
		$this->version = '1.0.0';
		$this->const_name = 'MAIN_MODULE_' . strtoupper($this->name);
		$this->picto = 'fa-user-clock';
		// Version file on e-dem.com, read by Dolibarr on demand (Setup > Modules > Check for updates).
		$this->url_last_version = $this->edemVersionCheckUrl('https://www.e-dem.com/dolibarr/empointage/last_version.php');

		$this->module_parts = array(
			'triggers' => 0,
			// printCommonFooter: automatic migration after a file-only update.
			'hooks' => array('main'),
			'models' => 0,
			'css' => array('/empointage/css/empointage.css'),
			'js' => array(),
			'menus' => 0,
			'tpl' => 0,
			'moduleforexternal' => 0,
		);

		$this->dirs = array();
		$this->config_page_url = array('setup.php@empointage');

		$this->hidden = false;
		$this->depends = array();
		$this->requiredby = array();
		$this->conflictwith = array();
		$this->langfiles = array('empointage@empointage');

		$this->phpmin = array(8, 1);
		$this->need_dolibarr_version = array(21, 0);

		// [name, type, value, note, visible, entity, deleteonunactive]
		$this->const = array(
			array('EMPOINTAGE_STORE_IP', 'chaine', '0', 'Keep the IP address of each punch', 0, 'current', 0),
			array('EMPOINTAGE_RETENTION_YEARS', 'chaine', '5', 'Retention of the records in years (minimum 5)', 0, 'current', 0),
		);

		if (!isset($conf->empointage) || !isset($conf->empointage->enabled)) {
			$conf->empointage = new stdClass();
			$conf->empointage->enabled = 0;
		}

		$this->tabs = array();
		$this->dictionaries = array();

		$this->boxes = array(
			0 => array('file' => 'box_empointage.php@empointage', 'note' => 'Time clock', 'enabledbydefaulton' => 'Home'),
		);
		$this->cronjobs = array();

		// Permissions: (int)($this->numero . 'NN')
		$this->rights = array();
		$r = 0;
		$this->rights[$r] = array((int) ($this->numero . '01'), 'Punch in and out, see my own records', 'w', 1, 'punch', '');
		$r++;
		$this->rights[$r] = array((int) ($this->numero . '02'), 'See the records of my team (users under me)', 'r', 0, 'team', '');
		$r++;
		$this->rights[$r] = array((int) ($this->numero . '03'), 'Correct the records of my team (with a reason)', 'w', 0, 'correct', '');
		$r++;
		$this->rights[$r] = array((int) ($this->numero . '04'), 'Extend seeing and correcting to every worker', 'r', 0, 'all', '');
		$r++;
		$this->rights[$r] = array((int) ($this->numero . '05'), 'Export the records I can see (CSV, PDF)', 'r', 0, 'export', '');
		$r++;
		$this->rights[$r] = array((int) ($this->numero . '06'), 'Set up the time clock', 'w', 0, 'admin', '');

		$this->menu = array();
		$r = 0;
		$this->menu[$r++] = array(
			'fk_menu' => '',
			'type' => 'top',
			'titre' => 'EmpointageMenu',
			'prefix' => img_picto('', 'fa-user-clock', 'class="pictofixedwidth valignmiddle"'),
			'mainmenu' => 'empointage',
			'leftmenu' => '',
			'url' => '/empointage/index.php',
			'langs' => 'empointage@empointage',
			'position' => 1000 + $r,
			'enabled' => 'isModEnabled("empointage")',
			'perms' => '$user->hasRight("empointage", "punch") || $user->hasRight("empointage", "team") || $user->hasRight("empointage", "all")',
			'target' => '',
			'user' => 0,
		);
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=empointage',
			'type' => 'left',
			'titre' => 'EmpointageMyPunch',
			'prefix' => img_picto('', 'fa-user-clock', 'class="pictofixedwidth"'),
			'mainmenu' => 'empointage',
			'leftmenu' => 'empointage_punch',
			'url' => '/empointage/punch.php',
			'langs' => 'empointage@empointage',
			'position' => 1000 + $r,
			'enabled' => 'isModEnabled("empointage")',
			'perms' => '$user->hasRight("empointage", "punch")',
			'target' => '',
			'user' => 0,
		);
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=empointage',
			'type' => 'left',
			'titre' => 'EmpointageMyRecords',
			'prefix' => img_picto('', 'fa-list', 'class="pictofixedwidth"'),
			'mainmenu' => 'empointage',
			'leftmenu' => 'empointage_month',
			'url' => '/empointage/month.php',
			'langs' => 'empointage@empointage',
			'position' => 1000 + $r,
			'enabled' => 'isModEnabled("empointage")',
			'perms' => '$user->hasRight("empointage", "punch")',
			'target' => '',
			'user' => 0,
		);
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=empointage',
			'type' => 'left',
			'titre' => 'EmpointageTeam',
			'prefix' => img_picto('', 'fa-users', 'class="pictofixedwidth"'),
			'mainmenu' => 'empointage',
			'leftmenu' => 'empointage_team',
			'url' => '/empointage/team.php',
			'langs' => 'empointage@empointage',
			'position' => 1000 + $r,
			'enabled' => 'isModEnabled("empointage")',
			'perms' => '$user->hasRight("empointage", "team") || $user->hasRight("empointage", "all")',
			'target' => '',
			'user' => 0,
		);
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=empointage',
			'type' => 'left',
			'titre' => 'Setup',
			'prefix' => img_picto('', 'fa-cog', 'class="pictofixedwidth"'),
			'mainmenu' => 'empointage',
			'leftmenu' => 'empointage_setup',
			'url' => '/empointage/admin/setup.php',
			'langs' => 'admin',
			'position' => 1000 + $r,
			'enabled' => 'isModEnabled("empointage")',
			'perms' => '$user->admin || $user->hasRight("empointage", "admin")',
			'target' => '',
			'user' => 0,
		);
	}

	/**
	 * Called when the module is enabled: tables, constants, rights, menus, then
	 * every migration (idempotent).
	 *
	 * @param string $options Options when enabling module ('', 'noboxes')
	 * @return int 1 if OK, 0 if KO
	 */
	public function init($options = '')
	{
		// MySQL / MariaDB only (locks and index checks are written for them).
		if (isset($this->db->type) && $this->db->type === 'pgsql') {
			$this->error = 'empointage supports MySQL and MariaDB only';
			return 0;
		}
		$result = $this->_load_tables('/empointage/sql/');
		if ($result < 0) {
			return -1;
		}

		dol_include_once('/empointage/class/empointagemigrations.class.php');
		$res = EmpointageMigrations::createHelper($this->db)->forceRunAll();
		if (!empty($res['errors'])) {
			dol_syslog('empointage: init migrations: ' . implode(' | ', $res['errors']), LOG_ERR);
		}

		return $this->_init(array(), $options);
	}

	/**
	 * Called when the module is disabled. Records, tables and settings are
	 * kept: disabling the module never deletes working time records.
	 *
	 * @param string $options Options
	 * @return int 1 if OK, 0 if KO
	 */
	public function remove($options = '')
	{
		return $this->_remove(array(), $options);
	}

	/**
	 * Build the version-check URL called by Dolibarr (Setup > Modules > "Check for updates").
	 * Adds anonymous usage statistics (E-dem telemetry protocol v1): module, Dolibarr and PHP versions,
	 * plus one-way hashes identifying the installation. No personal data, no network call, no SQL.
	 *
	 * @param string $baseUrl Version file URL
	 * @return string
	 */
	private function edemVersionCheckUrl($baseUrl)
	{
		try {
			global $conf, $dolibarr_main_prod;
			$secret = '';
			$src = 'u';
			if (is_object($conf) && isset($conf->file) && !empty($conf->file->instance_unique_id)) {
				$secret = (string) $conf->file->instance_unique_id;
			}
			if ($secret === '') {
				// Old installation without instance_unique_id: fall back on its paths
				$secret = (defined('DOL_DOCUMENT_ROOT') ? DOL_DOCUMENT_ROOT : '').'|'.(defined('DOL_DATA_ROOT') ? DOL_DATA_ROOT : '');
				$src = 'p';
			}
			$host = defined('DOL_MAIN_URL_ROOT') ? strtolower((string) parse_url(DOL_MAIN_URL_ROOT, PHP_URL_HOST)) : '';
			$params = array(
				't' => 1,
				'v' => (string) $this->version,
				'dv' => defined('DOL_VERSION') ? DOL_VERSION : '',
				'php' => PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION,
				'iid' => substr(hash('sha256', 'edem-telemetry-v1|'.$secret), 0, 32),
				'hid' => substr(hash('sha256', 'edem-telemetry-v1|'.$secret.'|'.$host), 0, 32),
				'src' => $src,
				'env' => empty($dolibarr_main_prod) ? 'dev' : 'prod',
			);
			return $baseUrl.'?'.http_build_query($params, '', '&');
		} catch (\Throwable $e) {
			return $baseUrl;
		}
	}
}
