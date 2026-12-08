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

require_once DOL_DOCUMENT_ROOT . '/core/lib/pdf.lib.php';
dol_include_once('/empointage/lib/empointage.lib.php');

/**
 * \file    class/empointagepdf.class.php
 * \ingroup empointage
 * \brief   Monthly PDF of a worker: days with totals, full journal (cancelled
 *          and replaced punches included), corrections. Built in memory and
 *          sent to the browser, never stored on the server.
 */
class EmpointagePdf
{
	/**
	 * @param DoliDB    $db       Database handler
	 * @param Translate $langs    Translations
	 * @param int       $workerId Worker
	 * @param string    $month    YYYY-MM
	 * @param array     $data     Result of EmpointageJournal::month()
	 * @param string    $byName   Name of the user generating the document
	 * @param int       $now      Current timestamp
	 * @return string PDF content
	 */
	public static function build($db, $langs, $workerId, $month, array $data, $byName, $now)
	{
		global $mysoc;

		$tz = EmpointageJournal::timezone();
		$e = function ($s) {
			return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
		};
		$t = function ($key, $param = '') use ($langs) {
			return $langs->transnoentitiesnoconv($key, $param);
		};
		$sheet = $data['sheet'];
		$worker = empointage_user_name($db, $workerId);

		$pdf = pdf_getInstance('A4');
		$font = pdf_getPDFFont($langs);
		$pdf->SetCreator('Dolibarr empointage');
		$pdf->SetAuthor($mysoc->name ?? '');
		$pdf->SetTitle($t('EmpointagePdfTitle') . ' - ' . $worker . ' - ' . $month);
		$pdf->setPrintHeader(false);
		$pdf->setPrintFooter(true);
		$pdf->SetMargins(12, 12, 12);
		$pdf->SetAutoPageBreak(true, 18);
		if (method_exists($pdf, 'setFooterFont')) {
			$pdf->setFooterFont(array($font, '', 7));
		}
		$pdf->AddPage();
		$pdf->SetFont($font, '', 9);

		$html = '<h2>' . $e($t('EmpointagePdfTitle')) . '</h2>';
		$html .= '<table cellpadding="2"><tr><td width="30%">' . $e($t('Company')) . '</td><td width="70%"><b>' . $e($mysoc->name ?? '') . '</b></td></tr>';
		$html .= '<tr><td>' . $e($t('EmpointageWorker')) . '</td><td><b>' . $e($worker) . '</b></td></tr>';
		$html .= '<tr><td>' . $e($t('EmpointageMonth')) . '</td><td><b>' . $e(empointage_month_label($langs, $month)) . '</b></td></tr>';
		$html .= '<tr><td>' . $e($t('EmpointageMonthTotal')) . '</td><td><b>' . EmpointageRules::formatDuration($sheet['total']) . '</b></td></tr>';
		$html .= '<tr><td>' . $e($t('EmpointageGenerated')) . '</td><td>' . $e(EmpointageRules::localFormat($now, 'd/m/Y H:i', $tz) . ' (' . $tz . '), ' . $byName) . '</td></tr></table>';

		// Days.
		$html .= '<h3>' . $e($t('EmpointagePdfDays')) . '</h3>';
		$html .= '<table border="0.3" cellpadding="2"><thead><tr style="background-color:#e8e8e8;"><th width="22%"><b>' . $e($t('Day')) . '</b></th><th width="40%"><b>' . $e($t('EmpointagePunches')) . '</b></th>';
		$html .= '<th width="10%" align="right"><b>' . $e($t('EmpointageBreaks')) . '</b></th><th width="10%" align="right"><b>' . $e($t('EmpointageWorked')) . '</b></th><th width="18%"><b>' . $e($t('EmpointageAlerts')) . '</b></th></tr></thead><tbody>';
		$byDay = array();
		foreach ($data['punches'] as $p) {
			if ($p['active']) {
				$byDay[$p['day']][] = empointage_punch_time($p, $tz) . ' ' . empointage_type_label($langs, $p['type']) . ($p['origin'] ? ' *' : '');
			}
		}
		$lastWeek = null;
		$days = array_unique(array_merge(array_keys($sheet['days']), array_keys($byDay)));
		sort($days);
		foreach ($days as $d) {
			$wk = EmpointageTimesheet::weekKey($d);
			if ($lastWeek !== null && $wk !== $lastWeek) {
				$html .= self::weekRow($e, $t, $lastWeek, $sheet);
			}
			$lastWeek = $wk;
			$info = $sheet['days'][$d] ?? array('worked' => 0, 'break' => 0, 'alerts' => array());
			$alerts = array();
			foreach ($info['alerts'] as $a) {
				$alerts[] = $t('EmpointageAlert_' . $a);
			}
			$html .= '<tr><td width="22%">' . $e(empointage_day_label($langs, $d)) . '</td><td width="40%">' . $e(implode(', ', $byDay[$d] ?? array())) . '</td>';
			$html .= '<td width="10%" align="right">' . ($info['break'] ? EmpointageRules::formatDuration($info['break']) : '') . '</td>';
			$html .= '<td width="10%" align="right">' . EmpointageRules::formatDuration($info['worked']) . '</td><td width="18%">' . $e(implode(', ', $alerts)) . '</td></tr>';
		}
		if ($lastWeek !== null) {
			$html .= self::weekRow($e, $t, $lastWeek, $sheet);
		}
		$html .= '<tr style="background-color:#e8e8e8;"><td width="72%" colspan="3"><b>' . $e($t('EmpointageMonthTotal')) . '</b></td><td width="10%" align="right"><b>' . EmpointageRules::formatDuration($sheet['total']) . '</b></td><td width="18%"></td></tr>';
		$html .= '</tbody></table>';
		$html .= '<p style="font-size:7px;">' . $e($t('EmpointagePdfStarNote')) . ' ' . $e($t('EmpointageWeekNote')) . '</p>';

		// Full journal.
		$html .= '<h3>' . $e($t('EmpointagePdfJournal')) . '</h3>';
		$html .= '<table border="0.3" cellpadding="2"><thead><tr style="background-color:#e8e8e8;"><th width="16%"><b>' . $e($t('Date')) . '</b></th><th width="17%"><b>' . $e($t('EmpointageEvent')) . '</b></th>';
		$html .= '<th width="13%"><b>' . $e($t('Status')) . '</b></th><th width="11%"><b>' . $e($t('EmpointageSource')) . '</b></th><th width="18%"><b>' . $e($t('EmpointageRecordedAt')) . '</b></th><th width="25%"><b>' . $e($t('Note')) . '</b></th></tr></thead><tbody>';
		foreach ($data['punches'] as $p) {
			$html .= '<tr><td width="16%">' . EmpointageRules::localFormat($p['ts'], 'd/m/Y H:i', $tz) . '</td><td width="17%">' . $e(empointage_type_label($langs, $p['type'])) . '</td>';
			$html .= '<td width="13%">' . $e($t('EmpointageStatus_' . $p['status'])) . '</td><td width="11%">' . $e($t('EmpointageSource_' . $p['source'])) . ($p['ip'] !== '' ? '<br>' . $e($p['ip']) : '') . '</td>';
			$html .= '<td width="18%">' . EmpointageRules::localFormat($p['created'], 'd/m/Y H:i', $tz) . '<br>' . $e(empointage_user_name($db, $p['author'])) . '</td><td width="25%">' . $e($p['note']) . '</td></tr>';
		}
		if (!$data['punches']) {
			$html .= '<tr><td width="100%">' . $e($t('EmpointageNoPunch')) . '</td></tr>';
		}
		$html .= '</tbody></table>';

		// Corrections.
		$html .= '<h3>' . $e($t('EmpointageCorrections')) . '</h3>';
		$html .= '<table border="0.3" cellpadding="2"><thead><tr style="background-color:#e8e8e8;"><th width="14%"><b>' . $e($t('EmpointageCorrectedOn')) . '</b></th><th width="15%"><b>' . $e($t('EmpointageCorrectedBy')) . '</b></th>';
		$html .= '<th width="15%"><b>' . $e($t('Action')) . '</b></th><th width="28%"><b>' . $e($t('EmpointageBefore')) . ' / ' . $e($t('EmpointageAfter')) . '</b></th><th width="28%"><b>' . $e($t('EmpointageReason')) . '</b></th></tr></thead><tbody>';
		$fmt = function ($p) use ($langs, $tz) {
			return $p ? EmpointageRules::localFormat($p['ts'], 'd/m/Y H:i', $tz) . ' ' . empointage_type_label($langs, $p['type']) : '-';
		};
		$nb = 0;
		foreach (EmpointageJournal::corrections($data['punches']) as $c) {
			$nb++;
			$html .= '<tr><td width="14%">' . EmpointageRules::localFormat($c['c']['date'], 'd/m/Y H:i', $tz) . '</td><td width="15%">' . $e(empointage_user_name($db, $c['c']['author'])) . '</td>';
			$html .= '<td width="15%">' . $e($t('EmpointageCorrection_' . $c['c']['action'])) . '</td><td width="28%">' . $e($fmt($c['old'])) . ' -&gt; ' . $e($fmt($c['new'])) . '</td><td width="28%">' . $e($c['c']['reason']) . '</td></tr>';
		}
		if (!$nb) {
			$html .= '<tr><td width="100%">' . $e($t('EmpointageNoCorrection')) . '</td></tr>';
		}
		$html .= '</tbody></table>';
		$html .= '<p style="font-size:7px;">' . $e($t('EmpointagePdfFooter', EmpointageRules::retentionYears(getDolGlobalString('EMPOINTAGE_RETENTION_YEARS', '5')))) . '</p>';

		$pdf->writeHTML($html, true, false, true, false, '');
		return $pdf->Output('', 'S');
	}

	/**
	 * @param callable            $e     Escaper
	 * @param callable            $t     Translator
	 * @param string              $week  Week key
	 * @param array<string,mixed> $sheet Sheet
	 * @return string
	 */
	private static function weekRow($e, $t, $week, array $sheet)
	{
		return '<tr style="background-color:#f4f4f4;"><td width="72%" colspan="3"><i>' . $e($t('EmpointageWeekTotal', substr($week, 6))) . '</i></td><td width="10%" align="right"><i>' . EmpointageRules::formatDuration($sheet['weeks'][$week] ?? 0) . '</i></td><td width="18%"></td></tr>';
	}
}
