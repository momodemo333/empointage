<?php
/* Copyright (C) 2026 E-dem SRL <support@e-dem.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    core/boxes/box_empointage.php
 * \ingroup empointage
 * \brief   Home page widget: current state and punch buttons.
 */

// Not a page: nothing to run when the file is requested directly.
if (!defined('DOL_VERSION') && PHP_SAPI !== 'cli') {
	http_response_code(403);
	exit;
}

include_once DOL_DOCUMENT_ROOT . '/core/boxes/modules_boxes.php';

class box_empointage extends ModeleBoxes
{
	public $boxcode = 'empointage';
	public $boximg = 'fa-user-clock';
	public $boxlabel = 'EmpointageWidget';
	public $depends = array('empointage');
	public $enabled = 1;

	/**
	 * @param DoliDB $db    Database handler
	 * @param string $param More parameters
	 */
	public function __construct($db, $param = '')
	{
		global $user, $langs;
		$langs->loadLangs(array('empointage@empointage'));
		$this->db = $db;
		$this->hidden = !$user->hasRight('empointage', 'punch') || !empty($user->socid);
	}

	/**
	 * @param int $max Not used
	 * @return void
	 */
	public function loadBox($max = 5)
	{
		global $user, $langs;

		dol_include_once('/empointage/lib/empointage.lib.php');
		$this->info_box_head = array('text' => $langs->trans('EmpointageWidget'), 'limit' => 0);
		if (!$user->hasRight('empointage', 'punch') || !empty($user->socid)) {
			$this->info_box_contents[0][0] = array('td' => 'class="nohover left"', 'text' => $langs->trans('ReadPermissionNotAllowed'));
			return;
		}
		$tz = EmpointageJournal::timezone();
		$now = dol_now();
		$journal = new EmpointageJournal($this->db);
		$last = $journal->lastEffectivePunch((int) $user->id);
		$state = EmpointageRules::currentState($last ? $last['type'] : null);

		$html = '<div class="empointage-widget">';
		$html .= '<div>' . $langs->trans('EmpointageCurrentState') . ' : ' . empointage_state_badge($langs, $state);
		if ($last) {
			$html .= ' <span class="opacitymedium">(' . dol_escape_htmltag(empointage_type_label($langs, $last['type'])) . ' ' . EmpointageRules::localFormat($last['ts'], 'd/m H:i', $tz) . ')</span>';
		}
		$html .= '</div>';
		$html .= empointage_punch_form($langs, $journal->allowedTypes((int) $user->id, $now), 'widget', DOL_URL_ROOT . '/index.php?mainmenu=home', false);
		$html .= '<div><a href="' . dol_escape_htmltag(dol_buildpath('/empointage/punch.php', 1)) . '">' . $langs->trans('EmpointageMyPunch') . '</a> · ';
		$html .= '<a href="' . dol_escape_htmltag(dol_buildpath('/empointage/month.php', 1)) . '">' . $langs->trans('EmpointageMyRecords') . '</a></div>';
		$html .= '</div>';

		$this->info_box_contents[0][0] = array('td' => 'class="nohover"', 'textnoformat' => $html);
	}

	/**
	 * @param array<string,mixed>|null $head     Head
	 * @param array<int,mixed>|null    $contents Contents
	 * @param int                      $nooutput No output
	 * @return string
	 */
	public function showBox($head = null, $contents = null, $nooutput = 0)
	{
		return parent::showBox($this->info_box_head, $this->info_box_contents, $nooutput);
	}
}
