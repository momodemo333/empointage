<?php
/* Copyright (C) 2026 E-dem SRL <support@e-dem.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    punch.php
 * \ingroup empointage
 * \brief   "My time clock": punch in, break, punch out (server time).
 */

// Show the time clock menu even when the page is opened directly.
if (empty($_GET['mainmenu']) && empty($_POST['mainmenu'])) {
	$_GET['mainmenu'] = 'empointage';
}

$res = 0;
if (!$res && file_exists("../main.inc.php")) {
	$res = @include "../main.inc.php";
}
if (!$res && file_exists("../../main.inc.php")) {
	$res = @include "../../main.inc.php";
}
if (!$res) {
	die("Include of main fails");
}

dol_include_once('/empointage/lib/empointage.lib.php');

$langs->loadLangs(array('empointage@empointage'));

if (!isModEnabled('empointage') || !$user->hasRight('empointage', 'punch') || empointage_is_external($user)) {
	accessforbidden();
}

$action = GETPOST('action', 'aZ09');
$journal = new EmpointageJournal($db);
$tz = EmpointageJournal::timezone();

if ($action === 'punch' && $_SERVER['REQUEST_METHOD'] === 'POST') {
	// CSRF: main.inc.php checks the token of every POST; checked again here.
	empointage_check_token();
	$type = GETPOST('type', 'aZ09');
	$source = GETPOST('source', 'aZ09') === 'widget' ? 'widget' : 'web';
	$note = GETPOST('note', 'alphanohtml');
	$ip = getDolGlobalInt('EMPOINTAGE_STORE_IP') ? (string) getUserRemoteIP() : '';
	$ip = filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : '';
	$id = $journal->punch((int) $user->id, $type, $note, $source, $ip, dol_now());
	if ($id > 0) {
		setEventMessages($langs->trans('EmpointagePunchRecorded', empointage_type_label($langs, $type), EmpointageRules::localFormat(dol_now(), 'H:i', $tz)), null, 'mesgs');
	} else {
		setEventMessages($langs->trans($journal->error ?: 'Error'), null, 'errors');
	}
	// Only a page of this Dolibarr (the widget sends the home page).
	$back = GETPOST('backtopage', 'alpha');
	if (!is_string($back) || strpos($back, DOL_URL_ROOT . '/') !== 0 || strpos($back, '//') === 0 || strpbrk($back, "\\\r\n") !== false) {
		$back = dol_buildpath('/empointage/punch.php', 1);
	}
	header('Location: ' . $back);
	exit;
}

$now = dol_now();
$last = $journal->lastEffectivePunch((int) $user->id);
$state = EmpointageRules::currentState($last ? $last['type'] : null);
$allowed = $journal->allowedTypes((int) $user->id, $now);
$today = EmpointageRules::localFormat($now, 'Y-m-d', $tz);
$month = substr($today, 0, 7);

// The working day shown: the one of the last punch when recent (a night
// that runs past midnight stays with its arrival), otherwise today.
$fromTs = EmpointageRules::localToTimestamp($today, '00:00', $tz) - 2 * 86400;
$punches = $journal->fetchPunches((int) $user->id, $fromTs, $now + 60);
$sheet = EmpointageTimesheet::compute($punches, $now, $tz);
$current = $today;
if ($last && ($now - $last['ts']) <= EmpointageRules::STALE_HOURS * 3600 && isset($sheet['punchDay'][$last['id']])) {
	$current = $sheet['punchDay'][$last['id']];
}
$info = $sheet['days'][$current] ?? array('worked' => 0, 'break' => 0, 'periods' => array());
$worked = $info['worked'];
$break = $info['break'];
foreach ($info['periods'] as $period) {
	if ($period['status'] === 'ongoing') {
		// Live counter on this page only; records count up to the last punch.
		if (!empty($period['onBreak'])) {
			$break += max(0, $now - $period['last']);
		} else {
			$worked += max(0, $now - $period['last']);
		}
	}
}

llxHeader('', $langs->trans('EmpointageMyPunch'), '', '', 0, 0, '', '', '', 'mod-empointage page-punch');

print load_fiche_titre($langs->trans('EmpointageMyPunch'), '', 'fa-user-clock');

print '<div class="empointage-card">';
print '<div class="empointage-clock">' . dol_escape_htmltag(empointage_day_label($langs, $today)) . ' — <span class="empointage-now">' . EmpointageRules::localFormat($now, 'H:i', $tz) . '</span></div>';
print '<div class="empointage-state">' . $langs->trans('EmpointageCurrentState') . ' : ' . empointage_state_badge($langs, $state) . '</div>';
print empointage_punch_form($langs, $allowed, 'web', dol_buildpath('/empointage/punch.php', 1));
print '<div class="opacitymedium small">' . $langs->trans('EmpointageServerTimeInfo') . '</div>';
print '</div>';

print '<br>';
print load_fiche_titre($langs->trans('EmpointageDayOf', empointage_day_label($langs, $current)), '', '');
print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
print '<tr class="liste_titre"><th>' . $langs->trans('Hour') . '</th><th>' . $langs->trans('EmpointageEvent') . '</th><th>' . $langs->trans('Note') . '</th><th>' . $langs->trans('Status') . '</th></tr>';
$nb = 0;
foreach ($punches as $p) {
	$day = $p['active'] && isset($sheet['punchDay'][$p['id']]) ? $sheet['punchDay'][$p['id']] : EmpointageRules::localFormat($p['ts'], 'Y-m-d', $tz);
	if ($day !== $current) {
		continue;
	}
	$nb++;
	print '<tr class="oddeven' . ($p['active'] ? '' : ' empointage-inactive') . '">';
	print '<td>' . EmpointageRules::localFormat($p['ts'], $day === EmpointageRules::localFormat($p['ts'], 'Y-m-d', $tz) ? 'H:i' : 'd/m H:i', $tz) . '</td>';
	print '<td>' . dol_escape_htmltag(empointage_type_label($langs, $p['type'])) . '</td>';
	print '<td>' . dol_escape_htmltag($p['note']) . '</td>';
	print '<td>' . dol_escape_htmltag($langs->transnoentitiesnoconv('EmpointageStatus_' . $p['status'])) . '</td>';
	print '</tr>';
}
if (!$nb) {
	print '<tr class="oddeven"><td colspan="4"><span class="opacitymedium">' . $langs->trans('EmpointageNoPunchToday') . '</span></td></tr>';
}
print '</table></div>';

print '<p>' . $langs->trans('EmpointageWorked') . ' : <strong>' . EmpointageRules::formatDuration($worked) . '</strong>';
print ' &nbsp; · &nbsp; ' . $langs->trans('EmpointageBreaks') . ' : ' . EmpointageRules::formatDuration($break) . '</p>';
print '<p><a href="' . dol_escape_htmltag(dol_buildpath('/empointage/month.php', 1) . '?month=' . $month) . '">' . img_picto('', 'fa-list', 'class="pictofixedwidth"') . $langs->trans('EmpointageSeeMyMonth') . '</a></p>';

llxFooter();
$db->close();
