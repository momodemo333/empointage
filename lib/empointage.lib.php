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
 * \file    lib/empointage.lib.php
 * \ingroup empointage
 * \brief   Rights and display helpers shared by the pages and the widget.
 */

dol_include_once('/empointage/class/empointagerules.class.php');
dol_include_once('/empointage/class/empointagejournal.class.php');

/**
 * Refuse a request whose CSRF token is missing or not the one of the page.
 *
 * @return void
 */
function empointage_check_token()
{
	$token = GETPOST('token', 'alpha');
	if ($token === '' || !hash_equals((string) currentToken(), $token)) {
		accessforbidden('Bad token');
	}
}

/**
 * External users (portal accounts of customers or suppliers) are not workers.
 *
 * @param User $user User
 * @return bool
 */
function empointage_is_external($user)
{
	return !empty($user->socid);
}

/**
 * Is $id a worker whose records may be shown or corrected here: an internal
 * user of this entity, or anyone (even deleted) who already has punches in
 * this entity.
 *
 * @param DoliDB $db Database handler
 * @param int    $id User id
 * @return bool
 */
function empointage_is_worker($db, $id)
{
	global $conf;
	static $cache = array();
	$id = (int) $id;
	if ($id <= 0) {
		return false;
	}
	if (!isset($cache[$id])) {
		$sql = "SELECT u.rowid FROM " . MAIN_DB_PREFIX . "user AS u WHERE u.rowid = " . $id;
		$sql .= " AND (u.fk_soc IS NULL OR u.fk_soc = 0) AND u.entity IN (0, " . ((int) $conf->entity) . ")";
		$sql .= " UNION SELECT p.fk_user FROM " . MAIN_DB_PREFIX . "empointage_punch AS p WHERE p.fk_user = " . $id . " AND p.entity = " . ((int) $conf->entity);
		$res = $db->query($sql);
		$cache[$id] = $res && $db->num_rows($res) > 0;
	}
	return $cache[$id];
}

/**
 * Users under $user in the Dolibarr hierarchy (not $user himself).
 *
 * @param User $user User
 * @return int[]
 */
function empointage_subordinates($user)
{
	$ids = array();
	foreach ($user->getAllChildIds(0) as $id) {
		if ((int) $id !== (int) $user->id) {
			$ids[] = (int) $id;
		}
	}
	return $ids;
}

/**
 * @param User $user     User looking
 * @param int  $targetId Worker
 * @return bool
 */
function empointage_can_view($user, $targetId)
{
	global $db;
	if (empointage_is_external($user) || ((int) $targetId !== (int) $user->id && !empointage_is_worker($db, $targetId))) {
		return false;
	}
	$team = $user->hasRight('empointage', 'team');
	$all = $user->hasRight('empointage', 'all');
	return EmpointageRules::canView($user->id, $targetId, $team, $all, $team && !$all ? empointage_subordinates($user) : array());
}

/**
 * @param User $user     User correcting
 * @param int  $targetId Worker
 * @return bool
 */
function empointage_can_correct($user, $targetId)
{
	global $db;
	if (empointage_is_external($user) || !empointage_is_worker($db, $targetId)) {
		return false;
	}
	$correct = $user->hasRight('empointage', 'correct');
	$all = $user->hasRight('empointage', 'all');
	return EmpointageRules::canCorrect($user->id, $targetId, $correct, $all, $correct && !$all ? empointage_subordinates($user) : array());
}

/**
 * Workers the user may look at for a month: himself, his team or everyone
 * who punched (right "all").
 *
 * @param DoliDB $db    Database handler
 * @param User   $user  User
 * @param string $month YYYY-MM
 * @return int[]
 */
function empointage_visible_workers($db, $user, $month)
{
	$ids = array((int) $user->id);
	if ($user->hasRight('empointage', 'all')) {
		$journal = new EmpointageJournal($db);
		$ids = array_merge($ids, $journal->workersWithPunches($month));
	} elseif ($user->hasRight('empointage', 'team')) {
		$ids = array_merge($ids, empointage_subordinates($user));
	}
	return array_values(array_unique(array_map('intval', $ids)));
}

/**
 * Name of a user, even deleted (records outlive the user account).
 *
 * @param DoliDB $db Database handler
 * @param int    $id User id
 * @return string Plain text
 */
function empointage_user_name($db, $id)
{
	static $cache = array();
	$id = (int) $id;
	if ($id <= 0) {
		return '';
	}
	if (!isset($cache[$id])) {
		$u = new User($db);
		if ($u->fetch($id) > 0) {
			$cache[$id] = $u->getFullName($GLOBALS['langs']);
		} else {
			$cache[$id] = $GLOBALS['langs']->transnoentitiesnoconv('EmpointageDeletedUser', $id);
		}
	}
	return $cache[$id];
}

/**
 * @param Translate $langs Translations
 * @param string    $type  Punch type
 * @return string
 */
function empointage_type_label($langs, $type)
{
	return $langs->transnoentitiesnoconv('EmpointageType_' . (EmpointageRules::isType($type) ? $type : 'unknown'));
}

/**
 * Time of a punch in the list of its working day: "06:00 (+1)" when it
 * falls the day after (night that runs past midnight).
 *
 * @param array<string,mixed> $p  Punch (with 'day' set by EmpointageJournal::month())
 * @param string              $tz Time zone
 * @return string
 */
function empointage_punch_time(array $p, $tz)
{
	$time = EmpointageRules::localFormat($p['ts'], 'H:i', $tz);
	$civil = EmpointageRules::localFormat($p['ts'], 'Y-m-d', $tz);
	if (!empty($p['day']) && $civil !== $p['day']) {
		$diff = (int) round((strtotime($civil . ' 12:00 UTC') - strtotime($p['day'] . ' 12:00 UTC')) / 86400);
		$time .= ' (' . ($diff > 0 ? '+' : '') . $diff . ')';
	}
	return $time;
}

/**
 * Local date as dd/mm/yyyy with the day of the week.
 *
 * @param Translate $langs Translations
 * @param string    $day   Y-m-d
 * @return string
 */
function empointage_day_label($langs, $day)
{
	$d = new DateTime($day, new DateTimeZone('UTC'));
	return $langs->transnoentitiesnoconv('Day' . $d->format('w')) . ' ' . $d->format('d/m/Y');
}

/**
 * Month label: "décembre 2026".
 *
 * @param Translate $langs Translations
 * @param string    $month YYYY-MM
 * @return string
 */
function empointage_month_label($langs, $month)
{
	return $langs->transnoentitiesnoconv('Month' . substr($month, 5, 2)) . ' ' . substr($month, 0, 4);
}

/**
 * The punch form: one button per action allowed in the current state.
 *
 * @param Translate $langs      Translations
 * @param string[]  $types      Punch types offered (EmpointageJournal::allowedTypes)
 * @param string    $source     web or widget
 * @param string    $backtopage Page to come back to (local URL)
 * @param bool      $withNote   Show the note field
 * @return string HTML
 */
function empointage_punch_form($langs, array $types, $source, $backtopage, $withNote = true)
{
	$icons = array('in' => 'fa-sign-in-alt', 'break_start' => 'fa-coffee', 'break_end' => 'fa-play', 'out' => 'fa-sign-out-alt');
	$out = '<form method="POST" action="' . dol_escape_htmltag(dol_buildpath('/empointage/punch.php', 1)) . '" class="empointage-punch-form">';
	$out .= '<input type="hidden" name="token" value="' . newToken() . '">';
	$out .= '<input type="hidden" name="action" value="punch">';
	$out .= '<input type="hidden" name="source" value="' . dol_escape_htmltag($source) . '">';
	$out .= '<input type="hidden" name="backtopage" value="' . dol_escape_htmltag($backtopage) . '">';
	$out .= '<div class="empointage-buttons">';
	foreach ($types as $type) {
		$out .= '<button type="submit" name="type" value="' . $type . '" class="button empointage-btn empointage-btn-' . $type . '">';
		$out .= '<span class="fa ' . $icons[$type] . ' paddingright"></span>' . dol_escape_htmltag(empointage_type_label($langs, $type)) . '</button> ';
	}
	$out .= '</div>';
	if ($withNote) {
		$out .= '<div class="empointage-note"><input type="text" name="note" maxlength="255" class="minwidth300" placeholder="' . dol_escape_htmltag($langs->transnoentitiesnoconv('EmpointageNoteOptional')) . '"></div>';
	}
	$out .= '</form>';
	return $out;
}

/**
 * Badge of the current state.
 *
 * @param Translate $langs Translations
 * @param string    $state State
 * @return string HTML
 */
function empointage_state_badge($langs, $state)
{
	$badge = array('off' => 'status0', 'working' => 'status4', 'break' => 'status1');
	return dolGetStatus($langs->transnoentitiesnoconv('EmpointageState_' . $state), '', '', $badge[$state] ?? 'status0', 1);
}

/**
 * Tabs of the setup pages.
 *
 * @return array<int,array<int,string>>
 */
function empointage_admin_prepare_head()
{
	global $langs;
	$h = 0;
	$head = array();
	$head[$h] = array(dol_buildpath('/empointage/admin/setup.php', 1), $langs->trans('Settings'), 'settings');
	$h++;
	$head[$h] = array(dol_buildpath('/empointage/admin/about.php', 1), $langs->trans('About'), 'about');
	return $head;
}
