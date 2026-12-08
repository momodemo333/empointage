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

require_once __DIR__ . '/empointagerules.class.php';

/**
 * \file    class/empointagetimesheet.class.php
 * \ingroup empointage
 * \brief   Pure computation of worked time from punches: working periods
 *          (arrival to departure), breaks, day / ISO week totals and alerts.
 *
 * A working period belongs to the local day of its arrival, even when the
 * departure is after midnight; so do its punches (see 'punchDay'). An open
 * period is counted up to its last punch only, so that the figures of a day
 * do not change with the time they are looked at. Durations are differences of timestamps, so
 * they stay right across DST changes. The alerts are simple signals for the
 * manager, not a legal computation.
 */
class EmpointageTimesheet
{
	const ALERT_MISSING_OUT = 'missing_out';
	const ALERT_BREAK_OPEN = 'break_open';
	const ALERT_OVER_11H = 'over_11h';
	const ALERT_SHORT_REST = 'short_rest';
	const ALERT_SEQUENCE = 'sequence';

	const ALERTS = array(self::ALERT_MISSING_OUT, self::ALERT_BREAK_OPEN, self::ALERT_OVER_11H, self::ALERT_SHORT_REST, self::ALERT_SEQUENCE);

	/** Above this work in one day: alert */
	const MAX_DAY_SECONDS = 39600;

	/** Below this rest between two days: alert */
	const MIN_REST_SECONDS = 39600;

	/**
	 * Compute the time sheet.
	 *
	 * @param array<int,array{id?:int,type:string,ts:int,active?:bool}> $punches Punches (any order); inactive ones are ignored
	 * @param int    $now Current timestamp (open period of today)
	 * @param string $tz  Time zone of the days
	 * @return array{days: array<string,array{worked:int,break:int,periods:array<int,array<string,mixed>>,alerts:string[]}>, weeks: array<string,int>, total:int, punchDay: array<int,string>}
	 */
	public static function compute(array $punches, $now, $tz = EmpointageRules::DEFAULT_TIMEZONE)
	{
		$list = array();
		foreach ($punches as $p) {
			if (isset($p['active']) && !$p['active']) {
				continue;
			}
			if (!EmpointageRules::isType($p['type'] ?? null)) {
				continue;
			}
			$list[] = array('id' => (int) ($p['id'] ?? 0), 'type' => $p['type'], 'ts' => (int) $p['ts']);
		}
		usort($list, function ($a, $b) {
			return $a['ts'] === $b['ts'] ? $a['id'] <=> $b['id'] : $a['ts'] <=> $b['ts'];
		});

		$days = array();
		$periods = array();
		$open = null;
		$punchDay = array();

		foreach ($list as $p) {
			$day = EmpointageRules::localFormat($p['ts'], 'Y-m-d', $tz);
			// A punch inside an open period belongs to the day of its arrival.
			$punchDay[$p['id']] = ($open !== null && $p['type'] !== EmpointageRules::IN) ? $open['day'] : $day;
			switch ($p['type']) {
				case EmpointageRules::IN:
					if ($open !== null) {
						$periods[] = self::closeForgotten($open);
					}
					$open = array('day' => $day, 'start' => $p['ts'], 'end' => null, 'last' => $p['ts'], 'break' => 0, 'breakStart' => null, 'status' => 'closed', 'alerts' => array());
					break;
				case EmpointageRules::BREAK_START:
					if ($open === null || $open['breakStart'] !== null) {
						self::addAlert($days, $day, self::ALERT_SEQUENCE);
						break;
					}
					$open['breakStart'] = $p['ts'];
					$open['last'] = $p['ts'];
					break;
				case EmpointageRules::BREAK_END:
					if ($open === null || $open['breakStart'] === null) {
						self::addAlert($days, $day, self::ALERT_SEQUENCE);
						break;
					}
					$open['break'] += $p['ts'] - $open['breakStart'];
					$open['breakStart'] = null;
					$open['last'] = $p['ts'];
					break;
				case EmpointageRules::OUT:
					if ($open === null) {
						self::addAlert($days, $day, self::ALERT_SEQUENCE);
						break;
					}
					if ($open['breakStart'] !== null) {
						// Leaving during a break ends the break.
						$open['break'] += $p['ts'] - $open['breakStart'];
						$open['breakStart'] = null;
					}
					$open['end'] = $p['ts'];
					$open['last'] = $p['ts'];
					$open['worked'] = max(0, $open['end'] - $open['start'] - $open['break']);
					$periods[] = $open;
					$open = null;
					break;
			}
		}

		if ($open !== null) {
			if (($now - $open['last']) <= EmpointageRules::STALE_HOURS * 3600 && $now >= $open['last']) {
				// Day in progress: counted up to its last punch, like any record.
				$open['status'] = 'ongoing';
				$open['onBreak'] = $open['breakStart'] !== null;
				$open['worked'] = max(0, $open['last'] - $open['start'] - $open['break']);
				$periods[] = $open;
			} else {
				$periods[] = self::closeForgotten($open);
			}
		}

		$previousEnd = null;
		$previousDay = null;
		foreach ($periods as $period) {
			$day = $period['day'];
			if (!isset($days[$day])) {
				$days[$day] = self::emptyDay();
			}
			if ($previousEnd !== null && $previousDay !== $day && ($period['start'] - $previousEnd) < self::MIN_REST_SECONDS) {
				$period['alerts'][] = self::ALERT_SHORT_REST;
			}
			foreach ($period['alerts'] as $a) {
				self::addAlert($days, $day, $a);
			}
			unset($period['breakStart']);
			$days[$day]['periods'][] = $period;
			$days[$day]['worked'] += $period['worked'];
			$days[$day]['break'] += $period['break'];
			// Rest is measured from a real departure only.
			if ($period['end'] !== null) {
				$previousEnd = $period['end'];
				$previousDay = $day;
			} else {
				$previousEnd = null;
			}
		}

		ksort($days);
		$weeks = array();
		$total = 0;
		foreach ($days as $day => $info) {
			if ($info['worked'] > self::MAX_DAY_SECONDS) {
				self::addAlert($days, $day, self::ALERT_OVER_11H);
			}
			$week = self::weekKey($day);
			$weeks[$week] = ($weeks[$week] ?? 0) + $info['worked'];
			$total += $info['worked'];
		}

		return array('days' => $days, 'weeks' => $weeks, 'total' => $total, 'punchDay' => $punchDay);
	}

	/**
	 * Restrict a computed sheet to the days of a month (totals recomputed,
	 * week totals kept whole: they cover the full ISO week).
	 *
	 * @param array<string,mixed> $sheet Result of compute()
	 * @param string              $month YYYY-MM
	 * @return array<string,mixed>
	 */
	public static function forMonth(array $sheet, $month)
	{
		$days = array();
		$total = 0;
		$weeks = array();
		foreach ($sheet['days'] as $day => $info) {
			if (strpos($day, $month . '-') === 0) {
				$days[$day] = $info;
				$total += $info['worked'];
				$weeks[self::weekKey($day)] = $sheet['weeks'][self::weekKey($day)] ?? 0;
			}
		}
		return array('days' => $days, 'weeks' => $weeks, 'total' => $total, 'punchDay' => $sheet['punchDay'] ?? array());
	}

	/**
	 * Number of alerts in a sheet.
	 *
	 * @param array<string,mixed> $sheet Sheet
	 * @return int
	 */
	public static function countAlerts(array $sheet)
	{
		$n = 0;
		foreach ($sheet['days'] as $info) {
			$n += count($info['alerts']);
		}
		return $n;
	}

	/**
	 * ISO week key of a local day: 2026-W53.
	 *
	 * @param string $day Y-m-d
	 * @return string
	 */
	public static function weekKey($day)
	{
		$d = new DateTime($day, new DateTimeZone('UTC'));
		return $d->format('o-\WW');
	}

	/**
	 * @param array<string,mixed> $open Open period
	 * @return array<string,mixed>
	 */
	private static function closeForgotten(array $open)
	{
		// Without departure only the time up to the last punch is known.
		$open['status'] = 'missing_out';
		$open['alerts'][] = self::ALERT_MISSING_OUT;
		if ($open['breakStart'] !== null) {
			$open['alerts'][] = self::ALERT_BREAK_OPEN;
			$open['break'] += $open['last'] - $open['breakStart'];
		}
		$open['worked'] = max(0, $open['last'] - $open['start'] - $open['break']);
		return $open;
	}

	/**
	 * @return array{worked:int,break:int,periods:array<int,mixed>,alerts:string[]}
	 */
	private static function emptyDay()
	{
		return array('worked' => 0, 'break' => 0, 'periods' => array(), 'alerts' => array());
	}

	/**
	 * @param array<string,mixed> $days  Days (by reference)
	 * @param string              $day   Y-m-d
	 * @param string              $alert Alert code
	 * @return void
	 */
	private static function addAlert(array &$days, $day, $alert)
	{
		if (!isset($days[$day])) {
			$days[$day] = self::emptyDay();
		}
		if (!in_array($alert, $days[$day]['alerts'], true)) {
			$days[$day]['alerts'][] = $alert;
		}
	}
}
