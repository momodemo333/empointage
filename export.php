<?php
/* Copyright (C) 2026 E-dem SRL <support@e-dem.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    export.php
 * \ingroup empointage
 * \brief   Monthly export of a worker: PDF, CSV journal, CSV of the days.
 *          Generated on the fly, nothing is stored on the server.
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
dol_include_once('/empointage/class/empointagecsv.class.php');

$langs->loadLangs(array('companies', 'empointage@empointage'));

$userid = GETPOSTINT('userid');
$month = GETPOST('month', 'alphanohtml');
$format = GETPOST('format', 'aZ09');

if (!isModEnabled('empointage') || empointage_is_external($user) || !$user->hasRight('empointage', 'export') || !empointage_can_view($user, $userid)) {
	accessforbidden();
}
// Exports carry personal data: link with the token of the page only.
empointage_check_token();
if (!EmpointageRules::isValidMonth($month) || !in_array($format, array('pdf', 'csv', 'csvdays'), true)) {
	accessforbidden('Bad parameters');
}

$tz = EmpointageJournal::timezone();
$now = dol_now();
$journal = new EmpointageJournal($db);
$data = $journal->month($userid, $month, $now);
$worker = empointage_user_name($db, $userid);
$base = 'pointage-' . dol_sanitizeFileName(dol_string_unaccent(str_replace(' ', '-', $worker))) . '-' . $month;
dol_syslog('empointage: export ' . $format . ' of user ' . $userid . ' for ' . $month . ' by user ' . $user->id, LOG_NOTICE);

if ($format === 'pdf') {
	dol_include_once('/empointage/class/empointagepdf.class.php');
	$content = EmpointagePdf::build($db, $langs, $userid, $month, $data, $user->getFullName($langs), $now);
	$mime = 'application/pdf';
	$file = $base . '.pdf';
} elseif ($format === 'csv') {
	$rows = array(array(
		$langs->transnoentitiesnoconv('EmpointageWorker'), $langs->transnoentitiesnoconv('Date'), $langs->transnoentitiesnoconv('Hour'),
		$langs->transnoentitiesnoconv('EmpointageEvent'), $langs->transnoentitiesnoconv('Status'), $langs->transnoentitiesnoconv('EmpointageSource'),
		$langs->transnoentitiesnoconv('Note'), $langs->transnoentitiesnoconv('EmpointageRecordedAt'), $langs->transnoentitiesnoconv('EmpointageRecordedBy'),
		$langs->transnoentitiesnoconv('EmpointageCorrection'), $langs->transnoentitiesnoconv('EmpointageReason'),
		$langs->transnoentitiesnoconv('EmpointageCorrectedBy'), $langs->transnoentitiesnoconv('EmpointageCorrectedOn'),
		$langs->transnoentitiesnoconv('EmpointageIpAddress'),
	));
	foreach ($data['punches'] as $p) {
		$c = $p['corrected'] ?: $p['origin'];
		$rows[] = array(
			$worker,
			EmpointageRules::localFormat($p['ts'], 'Y-m-d', $tz),
			EmpointageRules::localFormat($p['ts'], 'H:i', $tz),
			empointage_type_label($langs, $p['type']),
			$langs->transnoentitiesnoconv('EmpointageStatus_' . $p['status']),
			$langs->transnoentitiesnoconv('EmpointageSource_' . $p['source']),
			$p['note'],
			EmpointageRules::localFormat($p['created'], 'Y-m-d H:i', $tz),
			empointage_user_name($db, $p['author']),
			$c ? $langs->transnoentitiesnoconv('EmpointageCorrection_' . $c['action']) : '',
			$c ? $c['reason'] : '',
			$c ? empointage_user_name($db, $c['author']) : '',
			$c ? EmpointageRules::localFormat($c['date'], 'Y-m-d H:i', $tz) : '',
			$p['ip'],
		);
	}
	$content = EmpointageCsv::build($rows);
	$mime = 'text/csv; charset=UTF-8';
	$file = $base . '.csv';
} else {
	$rows = array(array(
		$langs->transnoentitiesnoconv('EmpointageWorker'), $langs->transnoentitiesnoconv('Date'), $langs->transnoentitiesnoconv('EmpointageWeek'),
		$langs->transnoentitiesnoconv('EmpointageWorked'), $langs->transnoentitiesnoconv('EmpointageBreaks'), $langs->transnoentitiesnoconv('EmpointageWorkedMinutes'),
		$langs->transnoentitiesnoconv('EmpointageAlerts'),
	));
	foreach ($data['sheet']['days'] as $day => $info) {
		$alerts = array();
		foreach ($info['alerts'] as $a) {
			$alerts[] = $langs->transnoentitiesnoconv('EmpointageAlert_' . $a);
		}
		$rows[] = array($worker, $day, EmpointageTimesheet::weekKey($day), EmpointageRules::formatDuration($info['worked']), EmpointageRules::formatDuration($info['break']), intdiv($info['worked'], 60), implode(', ', $alerts));
	}
	$rows[] = array($worker, $month, '', EmpointageRules::formatDuration($data['sheet']['total']), '', intdiv($data['sheet']['total'], 60), '');
	$content = EmpointageCsv::build($rows);
	$mime = 'text/csv; charset=UTF-8';
	$file = $base . '-days.csv';
}

$db->close();
header('Content-Type: ' . $mime);
header('Content-Disposition: attachment; filename="' . $file . '"');
header('Content-Length: ' . strlen($content));
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
print $content;
