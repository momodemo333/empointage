<?php
/* Copyright (C) 2026 E-dem SRL <support@e-dem.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    admin/setup.php
 * \ingroup empointage
 * \brief   Settings: IP address, retention, purge of records older than the
 *          retention period.
 */

$res = 0;
if (!$res && file_exists("../../main.inc.php")) {
	$res = @include "../../main.inc.php";
}
if (!$res && file_exists("../../../main.inc.php")) {
	$res = @include "../../../main.inc.php";
}
if (!$res) {
	die("Include of main fails");
}

require_once DOL_DOCUMENT_ROOT . '/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';
dol_include_once('/empointage/lib/empointage.lib.php');

$langs->loadLangs(array('admin', 'empointage@empointage'));

if (!$user->admin && !$user->hasRight('empointage', 'admin')) {
	accessforbidden();
}

$action = GETPOST('action', 'aZ09');
$now = dol_now();
$tz = EmpointageJournal::timezone();
$journal = new EmpointageJournal($db);
$years = EmpointageRules::retentionYears(getDolGlobalString('EMPOINTAGE_RETENTION_YEARS', '5'));

if ($action === 'save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
	empointage_check_token();
	$wanted = GETPOSTINT('retention');
	$years = EmpointageRules::retentionYears($wanted);
	dolibarr_set_const($db, 'EMPOINTAGE_STORE_IP', GETPOSTINT('store_ip') ? '1' : '0', 'chaine', 0, '', $conf->entity);
	dolibarr_set_const($db, 'EMPOINTAGE_RETENTION_YEARS', (string) $years, 'chaine', 0, '', $conf->entity);
	if ($wanted < EmpointageRules::MIN_RETENTION_YEARS) {
		setEventMessages($langs->trans('EmpointageRetentionMinimum', EmpointageRules::MIN_RETENTION_YEARS), null, 'warnings');
	}
	setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
	header('Location: ' . $_SERVER['PHP_SELF']);
	exit;
}
if ($action === 'confirm_purge' && GETPOST('confirm', 'alpha') === 'yes') {
	// The confirmation dialog sends a GET with the token of the page.
	empointage_check_token();
	$nb = $journal->purge($years, $now);
	if ($nb >= 0) {
		// Lasting trace of who purged what (the system log may be off).
		dolibarr_set_const($db, 'EMPOINTAGE_LAST_PURGE', dol_print_date($now, 'dayhourlog', 'gmt') . ' UTC|' . $user->id . '|' . $user->login . '|' . $nb . '|' . $years, 'chaine', 0, '', $conf->entity);
		dol_syslog('empointage: purge by user ' . $user->id . ' (' . $user->login . '): ' . $nb . ' punches, retention ' . $years . ' years', LOG_WARNING);
		setEventMessages($langs->trans('EmpointagePurgeDone', $nb), null, 'mesgs');
	} else {
		setEventMessages($langs->trans('EmpointageErrorDatabase'), null, 'errors');
	}
	header('Location: ' . $_SERVER['PHP_SELF']);
	exit;
}

$form = new Form($db);
llxHeader('', $langs->trans('EmpointageSetup'), '', '', 0, 0, '', '', '', 'mod-empointage page-admin');
$linkback = '<a href="' . DOL_URL_ROOT . '/admin/modules.php?restore_lastsearch_values=1">' . $langs->trans('BackToModuleList') . '</a>';
print load_fiche_titre($langs->trans('EmpointageSetup'), $linkback, 'title_setup');
print dol_get_fiche_head(empointage_admin_prepare_head(), 'settings', '', -1, '');

print '<div class="info">' . $langs->trans('EmpointageDisclaimer') . '</div>';

print '<form method="POST" action="' . dol_escape_htmltag($_SERVER['PHP_SELF']) . '">';
print '<input type="hidden" name="token" value="' . newToken() . '">';
print '<input type="hidden" name="action" value="save">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td>' . $langs->trans('Parameter') . '</td><td>' . $langs->trans('Value') . '</td></tr>';
print '<tr class="oddeven"><td>' . $langs->trans('EmpointageStoreIp') . '<br><span class="opacitymedium small">' . $langs->trans('EmpointageStoreIpHelp') . '</span></td>';
print '<td>' . $form->selectyesno('store_ip', getDolGlobalInt('EMPOINTAGE_STORE_IP'), 1) . '</td></tr>';
print '<tr class="oddeven"><td>' . $langs->trans('EmpointageRetention') . '<br><span class="opacitymedium small">' . $langs->trans('EmpointageRetentionHelp', EmpointageRules::MIN_RETENTION_YEARS) . '</span></td>';
print '<td><input type="number" name="retention" min="' . EmpointageRules::MIN_RETENTION_YEARS . '" max="50" class="width50" value="' . $years . '"> ' . $langs->trans('Years') . '</td></tr>';
print '<tr class="oddeven"><td>' . $langs->trans('EmpointageTimezone') . '</td><td>' . dol_escape_htmltag($tz) . '</td></tr>';
print '</table>';
print '<div class="center"><input type="submit" class="button button-save" value="' . dol_escape_htmltag($langs->trans('Save')) . '"></div>';
print '</form>';

// Purge.
$cutoff = EmpointageRules::retentionCutoff($years, $now, $tz);
$nbOld = $journal->countOlderThan($cutoff);
print '<br>';
print load_fiche_titre($langs->trans('EmpointagePurge'), '', '');
print '<p>' . $langs->trans('EmpointagePurgeHelp', $years, EmpointageRules::localFormat($cutoff, 'd/m/Y', $tz), $nbOld) . '</p>';
if ($action === 'purge') {
	print $form->formconfirm($_SERVER['PHP_SELF'], $langs->trans('EmpointagePurge'), $langs->trans('EmpointagePurgeConfirm', $nbOld, EmpointageRules::localFormat($cutoff, 'd/m/Y', $tz)), 'confirm_purge', '', 0, 1);
}
$last = explode('|', getDolGlobalString('EMPOINTAGE_LAST_PURGE'));
if (count($last) >= 4) {
	print '<p class="opacitymedium">' . $langs->trans('EmpointageLastPurge', dol_escape_htmltag($last[0]), dol_escape_htmltag($last[2]), (int) $last[3]) . '</p>';
}
print '<div class="tabsAction">';
if ($nbOld > 0) {
	print '<a class="butActionDelete" href="' . dol_escape_htmltag($_SERVER['PHP_SELF'] . '?action=purge&token=' . newToken()) . '">' . $langs->trans('EmpointagePurgeButton') . '</a>';
} else {
	print '<span class="butActionRefused classfortooltip" title="' . dol_escape_htmltag($langs->trans('EmpointageNothingToPurge')) . '">' . $langs->trans('EmpointagePurgeButton') . '</span>';
}
print '</div>';

print dol_get_fiche_end();
llxFooter();
$db->close();
