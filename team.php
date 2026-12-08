<?php
/* Copyright (C) 2026 E-dem SRL <support@e-dem.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    team.php
 * \ingroup empointage
 * \brief   Manager view: one line per worker for a month (total, days,
 *          alerts, current state).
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

if (!isModEnabled('empointage') || empointage_is_external($user) || !($user->hasRight('empointage', 'team') || $user->hasRight('empointage', 'all'))) {
	accessforbidden();
}

$tz = EmpointageJournal::timezone();
$now = dol_now();
$month = GETPOST('month', 'alphanohtml');
if (!EmpointageRules::isValidMonth($month)) {
	$month = EmpointageRules::localFormat($now, 'Y-m', $tz);
}
$journal = new EmpointageJournal($db);
$self = dol_buildpath('/empointage/team.php', 1);
$monthPage = dol_buildpath('/empointage/month.php', 1);

$rows = array();
foreach (empointage_visible_workers($db, $user, $month) as $id) {
	if ($id === (int) $user->id && !$user->hasRight('empointage', 'punch')) {
		continue;
	}
	$data = $journal->month($id, $month, $now);
	$rows[] = array(
		'id' => $id,
		'name' => empointage_user_name($db, $id),
		'total' => $data['sheet']['total'],
		'days' => count(array_filter($data['sheet']['days'], function ($d) {
			return $d['worked'] > 0;
		})),
		'alerts' => EmpointageTimesheet::countAlerts($data['sheet']),
		'state' => $journal->currentState($id),
	);
}
usort($rows, function ($a, $b) {
	return strcasecmp($a['name'], $b['name']);
});

llxHeader('', $langs->trans('EmpointageTeam'), '', '', 0, 0, '', '', '', 'mod-empointage page-team');

$nav = '<a href="' . dol_escape_htmltag($self . '?month=' . EmpointageRules::shiftMonth($month, -1)) . '">' . img_previous($langs->trans('Previous')) . '</a> ';
$nav .= '<strong>' . dol_escape_htmltag(empointage_month_label($langs, $month)) . '</strong>';
$nav .= ' <a href="' . dol_escape_htmltag($self . '?month=' . EmpointageRules::shiftMonth($month, 1)) . '">' . img_next($langs->trans('Next')) . '</a>';
print load_fiche_titre($langs->trans('EmpointageTeam'), $nav, 'fa-users');

print '<div class="div-table-responsive"><table class="noborder centpercent">';
print '<tr class="liste_titre"><th>' . $langs->trans('EmpointageWorker') . '</th><th>' . $langs->trans('EmpointageNow') . '</th>';
print '<th class="right">' . $langs->trans('EmpointageDaysWorked') . '</th><th class="right">' . $langs->trans('EmpointageMonthTotal') . '</th><th class="right">' . $langs->trans('EmpointageAlerts') . '</th><th></th></tr>';
foreach ($rows as $r) {
	$url = $monthPage . '?userid=' . $r['id'] . '&month=' . $month;
	print '<tr class="oddeven"><td><a href="' . dol_escape_htmltag($url) . '">' . dol_escape_htmltag($r['name']) . '</a></td>';
	print '<td>' . empointage_state_badge($langs, $r['state']) . '</td>';
	print '<td class="right">' . $r['days'] . '</td>';
	print '<td class="right"><strong>' . EmpointageRules::formatDuration($r['total']) . '</strong></td>';
	print '<td class="right">' . ($r['alerts'] ? '<span class="badge badge-warning">' . $r['alerts'] . '</span>' : '0') . '</td>';
	print '<td class="right"><a href="' . dol_escape_htmltag($url) . '">' . img_picto($langs->trans('EmpointageOpen'), 'fa-list') . '</a></td></tr>';
}
if (!$rows) {
	print '<tr class="oddeven"><td colspan="6"><span class="opacitymedium">' . $langs->trans('EmpointageNoWorker') . '</span></td></tr>';
}
print '</table></div>';
print '<div class="opacitymedium small">' . $langs->trans($user->hasRight('empointage', 'all') ? 'EmpointageTeamInfoAll' : 'EmpointageTeamInfoHierarchy') . '</div>';

llxFooter();
$db->close();
