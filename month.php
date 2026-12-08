<?php
/* Copyright (C) 2026 E-dem SRL <support@e-dem.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    month.php
 * \ingroup empointage
 * \brief   Monthly record of one worker: every punch (cancelled and replaced
 *          ones included), day and week totals, alerts, corrections; the
 *          manager corrects here, with a mandatory reason.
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
require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';

$langs->loadLangs(array('empointage@empointage'));

if (!isModEnabled('empointage') || empointage_is_external($user)) {
	accessforbidden();
}

$tz = EmpointageJournal::timezone();
$now = dol_now();
$userid = GETPOSTINT('userid') ?: (int) $user->id;
$month = GETPOST('month', 'alphanohtml');
if (!EmpointageRules::isValidMonth($month)) {
	$month = EmpointageRules::localFormat($now, 'Y-m', $tz);
}
$action = GETPOST('action', 'aZ09');
$punchid = GETPOSTINT('punchid');

if (!empointage_can_view($user, $userid)) {
	accessforbidden();
}
$canCorrect = empointage_can_correct($user, $userid);
$journal = new EmpointageJournal($db);
$self = dol_buildpath('/empointage/month.php', 1);
$selfUrl = $self . '?userid=' . $userid . '&month=' . $month;

// Corrections (POST only, token, right checked again on the worker).
if (in_array($action, array('add', 'cancel', 'replace'), true) && $_SERVER['REQUEST_METHOD'] === 'POST') {
	empointage_check_token();
	if (!$canCorrect) {
		accessforbidden();
	}
	$ts = null;
	$type = null;
	if ($action !== 'cancel') {
		$type = GETPOST('type', 'aZ09');
		$ts = EmpointageRules::localToTimestamp(GETPOST('date', 'alphanohtml'), GETPOST('time', 'alphanohtml'), $tz);
	}
	$id = $journal->correct((int) $user->id, $userid, $action, $punchid, $type, $ts, GETPOST('reason', 'alphanohtml'), $now);
	if ($id > 0) {
		setEventMessages($langs->trans('EmpointageCorrectionRecorded'), null, 'mesgs');
		header('Location: ' . $selfUrl);
		exit;
	}
	setEventMessages($langs->trans($journal->error ?: 'Error'), null, 'errors');
	$action = $action === 'add' ? 'addform' : $action . 'form';
}

$data = $journal->month($userid, $month, $now);
$sheet = $data['sheet'];
$byDay = array();
foreach ($data['punches'] as $p) {
	$byDay[$p['day']][] = $p;
}
$punchById = array();
foreach ($data['punches'] as $p) {
	$punchById[$p['id']] = $p;
}

$form = new Form($db);
$workerName = empointage_user_name($db, $userid);
llxHeader('', $langs->trans('EmpointageRecordsOf', $workerName), '', '', 0, 0, '', '', '', 'mod-empointage page-month');

// Title, worker and month navigation.
$nav = '<a href="' . dol_escape_htmltag($self . '?userid=' . $userid . '&month=' . EmpointageRules::shiftMonth($month, -1)) . '">' . img_previous($langs->trans('Previous')) . '</a> ';
$nav .= '<strong>' . dol_escape_htmltag(empointage_month_label($langs, $month)) . '</strong>';
$nav .= ' <a href="' . dol_escape_htmltag($self . '?userid=' . $userid . '&month=' . EmpointageRules::shiftMonth($month, 1)) . '">' . img_next($langs->trans('Next')) . '</a>';
print load_fiche_titre($langs->trans('EmpointageRecordsOf', $workerName), $nav, 'fa-user-clock');

$visible = empointage_visible_workers($db, $user, $month);
if (count($visible) > 1 || !in_array($userid, $visible, true)) {
	if (!in_array($userid, $visible, true)) {
		$visible[] = $userid;
	}
	$options = array();
	foreach ($visible as $id) {
		$options[$id] = empointage_user_name($db, $id);
	}
	asort($options);
	print '<form method="GET" action="' . dol_escape_htmltag($self) . '" class="inline-block">';
	print '<input type="hidden" name="month" value="' . dol_escape_htmltag($month) . '">';
	print $langs->trans('EmpointageWorker') . ' : ' . $form->selectarray('userid', $options, $userid, 0, 0, 0, '', 0, 0, 0, '', 'minwidth200');
	print ' <input type="submit" class="button small" value="' . dol_escape_htmltag($langs->trans('Show')) . '">';
	print '</form><br><br>';
}

// Summary and buttons.
$nbAlerts = EmpointageTimesheet::countAlerts($sheet);
print '<div class="fichecenter"><table class="border centpercent tableforfield">';
print '<tr><td class="titlefield">' . $langs->trans('EmpointageMonthTotal') . '</td><td><strong>' . EmpointageRules::formatDuration($sheet['total']) . '</strong></td></tr>';
print '<tr><td>' . $langs->trans('EmpointageDaysWorked') . '</td><td>' . count(array_filter($sheet['days'], function ($d) {
	return $d['worked'] > 0;
})) . '</td></tr>';
print '<tr><td>' . $langs->trans('EmpointageAlerts') . '</td><td>' . ($nbAlerts ? '<span class="badge badge-warning">' . $nbAlerts . '</span>' : '0') . '</td></tr>';
print '</table></div>';

print '<div class="tabsAction">';
if ($user->hasRight('empointage', 'export')) {
	$exp = dol_buildpath('/empointage/export.php', 1) . '?userid=' . $userid . '&month=' . $month . '&token=' . newToken();
	print '<a class="butAction" href="' . dol_escape_htmltag($exp . '&format=pdf') . '">' . img_picto('', 'fa-file-pdf', 'class="pictofixedwidth"') . $langs->trans('EmpointageExportPdf') . '</a>';
	print '<a class="butAction" href="' . dol_escape_htmltag($exp . '&format=csv') . '">' . img_picto('', 'fa-file-csv', 'class="pictofixedwidth"') . $langs->trans('EmpointageExportCsv') . '</a>';
	print '<a class="butAction" href="' . dol_escape_htmltag($exp . '&format=csvdays') . '">' . img_picto('', 'fa-file-csv', 'class="pictofixedwidth"') . $langs->trans('EmpointageExportCsvDays') . '</a>';
}
if ($canCorrect) {
	print '<a class="butAction" href="' . dol_escape_htmltag($selfUrl . '&action=addform&token=' . newToken() . '#correction') . '">' . img_picto('', 'fa-plus', 'class="pictofixedwidth"') . $langs->trans('EmpointageAddForgotten') . '</a>';
}
print '</div>';

// Correction form.
if ($canCorrect && in_array($action, array('addform', 'cancelform', 'replaceform'), true)) {
	$mode = substr($action, 0, -4);
	$target = $punchById[$punchid] ?? null;
	if ($mode === 'add' || ($target && $target['active'])) {
		print '<a id="correction"></a>';
		print '<form method="POST" action="' . dol_escape_htmltag($self) . '" class="empointage-correction">';
		print '<input type="hidden" name="token" value="' . newToken() . '">';
		print '<input type="hidden" name="action" value="' . $mode . '">';
		print '<input type="hidden" name="userid" value="' . $userid . '">';
		print '<input type="hidden" name="month" value="' . dol_escape_htmltag($month) . '">';
		print '<input type="hidden" name="punchid" value="' . ($target ? (int) $target['id'] : 0) . '">';
		print load_fiche_titre($langs->trans('EmpointageCorrection_' . $mode), '', '');
		print '<table class="border centpercent">';
		if ($target) {
			print '<tr><td class="titlefield">' . $langs->trans('EmpointageOriginalPunch') . '</td><td>';
			print dol_escape_htmltag(empointage_day_label($langs, EmpointageRules::localFormat($target['ts'], 'Y-m-d', $tz)) . ' ' . EmpointageRules::localFormat($target['ts'], 'H:i', $tz) . ' — ' . empointage_type_label($langs, $target['type']));
			print '</td></tr>';
		}
		if ($mode !== 'cancel') {
			$defDate = GETPOST('date', 'alphanohtml') ?: ($target ? EmpointageRules::localFormat($target['ts'], 'Y-m-d', $tz) : (EmpointageRules::localFormat($now, 'Y-m', $tz) === $month ? EmpointageRules::localFormat($now, 'Y-m-d', $tz) : $month . '-01'));
			$defTime = GETPOST('time', 'alphanohtml') ?: ($target ? EmpointageRules::localFormat($target['ts'], 'H:i', $tz) : '');
			$defType = GETPOST('type', 'aZ09') ?: ($target ? $target['type'] : 'in');
			$types = array();
			foreach (EmpointageRules::TYPES as $t) {
				$types[$t] = empointage_type_label($langs, $t);
			}
			print '<tr><td class="titlefield fieldrequired">' . $langs->trans('EmpointageEvent') . '</td><td>' . $form->selectarray('type', $types, $defType) . '</td></tr>';
			print '<tr><td class="fieldrequired">' . $langs->trans('Date') . ' / ' . $langs->trans('Hour') . '</td><td>';
			print '<input type="date" name="date" required value="' . dol_escape_htmltag($defDate) . '"> ';
			print '<input type="time" name="time" required value="' . dol_escape_htmltag($defTime) . '"> <span class="opacitymedium">(' . dol_escape_htmltag($tz) . ')</span></td></tr>';
		}
		print '<tr><td class="titlefield fieldrequired">' . $langs->trans('EmpointageReason') . '</td><td><textarea name="reason" rows="2" class="quatrevingtpercent" required minlength="' . EmpointageRules::MIN_REASON_LENGTH . '">' . dol_escape_htmltag(GETPOST('reason', 'alphanohtml')) . '</textarea></td></tr>';
		print '</table>';
		print '<div class="center"><input type="submit" class="button button-save" value="' . dol_escape_htmltag($langs->trans('Save')) . '"> ';
		print '<a class="button button-cancel" href="' . dol_escape_htmltag($selfUrl) . '">' . $langs->trans('Cancel') . '</a></div>';
		print '</form><br>';
	}
}

// The month, day by day.
print '<div class="div-table-responsive"><table class="noborder centpercent empointage-month">';
print '<tr class="liste_titre"><th>' . $langs->trans('Day') . '</th><th>' . $langs->trans('EmpointagePunches') . '</th>';
print '<th class="right">' . $langs->trans('EmpointageBreaks') . '</th><th class="right">' . $langs->trans('EmpointageWorked') . '</th><th>' . $langs->trans('EmpointageAlerts') . '</th></tr>';

list($mStart, $mEnd) = EmpointageRules::monthBounds($month, $tz);
$day = EmpointageRules::localFormat($mStart, 'Y-m-d', $tz);
$lastDay = EmpointageRules::localFormat($mEnd - 1, 'Y-m-d', $tz);
$cursor = new DateTime($day, new DateTimeZone('UTC'));
while (true) {
	$d = $cursor->format('Y-m-d');
	$info = $sheet['days'][$d] ?? null;
	$list = $byDay[$d] ?? array();
	$weekend = (int) $cursor->format('N') >= 6;
	if ($info || $list || !$weekend) {
		print '<tr class="oddeven' . ($weekend ? ' empointage-weekend' : '') . '">';
		print '<td class="nowraponall">' . dol_escape_htmltag(empointage_day_label($langs, $d)) . '</td><td>';
		foreach ($list as $p) {
			$title = '';
			if ($p['corrected']) {
				$title = $langs->transnoentitiesnoconv('EmpointageStatus_' . $p['status']) . ' — ' . $p['corrected']['reason'] . ' (' . empointage_user_name($db, $p['corrected']['author']) . ', ' . EmpointageRules::localFormat($p['corrected']['date'], 'd/m/Y H:i', $tz) . ')';
			} elseif ($p['origin']) {
				$title = $langs->transnoentitiesnoconv('EmpointageCorrection_' . $p['origin']['action']) . ' — ' . $p['origin']['reason'] . ' (' . empointage_user_name($db, $p['origin']['author']) . ', ' . EmpointageRules::localFormat($p['origin']['date'], 'd/m/Y H:i', $tz) . ')';
			} elseif ($p['note'] !== '') {
				$title = $p['note'];
			}
			print '<span class="empointage-punch empointage-' . $p['status'] . ($p['origin'] ? ' empointage-corrected' : '') . ($title !== '' ? ' classfortooltip" title="' . dol_escape_htmltag(dol_escape_htmltag($title)) : '') . '">';
			print empointage_punch_time($p, $tz) . ' ' . dol_escape_htmltag(empointage_type_label($langs, $p['type']));
			if ($p['origin']) {
				print ' ' . img_picto('', 'fa-pen', 'class="opacitymedium"');
			}
			if ($p['note'] !== '') {
				print ' ' . img_picto('', 'fa-comment', 'class="opacitymedium"');
			}
			print '</span>';
			if ($canCorrect && $p['active']) {
				print ' <a href="' . dol_escape_htmltag($selfUrl . '&action=replaceform&token=' . newToken() . '&punchid=' . $p['id'] . '#correction') . '" title="' . dol_escape_htmltag($langs->trans('EmpointageCorrection_replace')) . '">' . img_picto($langs->trans('EmpointageCorrection_replace'), 'edit') . '</a>';
				print '<a href="' . dol_escape_htmltag($selfUrl . '&action=cancelform&token=' . newToken() . '&punchid=' . $p['id'] . '#correction') . '" title="' . dol_escape_htmltag($langs->trans('EmpointageCorrection_cancel')) . '">' . img_picto($langs->trans('EmpointageCorrection_cancel'), 'delete') . '</a>';
			}
			print ' &nbsp; ';
		}
		print '</td>';
		print '<td class="right">' . ($info && $info['break'] ? EmpointageRules::formatDuration($info['break']) : '') . '</td>';
		print '<td class="right"><strong>' . ($info && $info['worked'] ? EmpointageRules::formatDuration($info['worked']) : '') . '</strong></td><td>';
		foreach ($info ? $info['alerts'] : array() as $a) {
			print '<span class="badge badge-warning">' . dol_escape_htmltag($langs->transnoentitiesnoconv('EmpointageAlert_' . $a)) . '</span> ';
		}
		print '</td></tr>';
	}
	if ($cursor->format('N') === '7' || $d === $lastDay) {
		$wk = EmpointageTimesheet::weekKey($d);
		print '<tr class="liste_total"><td colspan="3">' . $langs->trans('EmpointageWeekTotal', substr($wk, 6)) . '</td>';
		print '<td class="right">' . EmpointageRules::formatDuration($sheet['weeks'][$wk] ?? 0) . '</td><td></td></tr>';
	}
	if ($d === $lastDay) {
		break;
	}
	$cursor->modify('+1 day');
}
print '<tr class="liste_total"><td colspan="3">' . $langs->trans('EmpointageMonthTotal') . '</td><td class="right">' . EmpointageRules::formatDuration($sheet['total']) . '</td><td></td></tr>';
print '</table></div>';
print '<div class="opacitymedium small">' . $langs->trans('EmpointageWeekNote') . ' ' . $langs->trans('EmpointageAlertsNote') . '</div>';

// Corrections of the month.
$corrections = EmpointageJournal::corrections($data['punches']);
print '<br>';
print load_fiche_titre($langs->trans('EmpointageCorrections'), '', '');
print '<div class="div-table-responsive"><table class="noborder centpercent">';
print '<tr class="liste_titre"><th>' . $langs->trans('EmpointageCorrectedOn') . '</th><th>' . $langs->trans('EmpointageCorrectedBy') . '</th><th>' . $langs->trans('Action') . '</th>';
print '<th>' . $langs->trans('EmpointageBefore') . '</th><th>' . $langs->trans('EmpointageAfter') . '</th><th>' . $langs->trans('EmpointageReason') . '</th></tr>';
$fmt = function ($p) use ($langs, $tz) {
	return $p ? EmpointageRules::localFormat($p['ts'], 'd/m/Y H:i', $tz) . ' ' . empointage_type_label($langs, $p['type']) : '';
};
foreach ($corrections as $c) {
	print '<tr class="oddeven"><td class="nowraponall">' . EmpointageRules::localFormat($c['c']['date'], 'd/m/Y H:i', $tz) . '</td>';
	print '<td>' . dol_escape_htmltag(empointage_user_name($db, $c['c']['author'])) . '</td>';
	print '<td>' . dol_escape_htmltag($langs->transnoentitiesnoconv('EmpointageCorrection_' . $c['c']['action'])) . '</td>';
	print '<td>' . dol_escape_htmltag($fmt($c['old'])) . '</td><td>' . dol_escape_htmltag($fmt($c['new'])) . '</td>';
	print '<td>' . dol_escape_htmltag($c['c']['reason']) . '</td></tr>';
}
if (!$corrections) {
	print '<tr class="oddeven"><td colspan="6"><span class="opacitymedium">' . $langs->trans('EmpointageNoCorrection') . '</span></td></tr>';
}
print '</table></div>';

llxFooter();
$db->close();
