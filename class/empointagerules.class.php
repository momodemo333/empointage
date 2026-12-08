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
 * \file    class/empointagerules.class.php
 * \ingroup empointage
 * \brief   Pure rules of the time clock: punch types, state machine, who may
 *          see or correct whom, retention, local time <-> UTC. No Dolibarr,
 *          no database: unit tested.
 */
class EmpointageRules
{
	const IN = 'in';
	const BREAK_START = 'break_start';
	const BREAK_END = 'break_end';
	const OUT = 'out';

	/** Punch types, in the order of a normal day */
	const TYPES = array(self::IN, self::BREAK_START, self::BREAK_END, self::OUT);

	const STATE_OFF = 'off';
	const STATE_WORKING = 'working';
	const STATE_BREAK = 'break';

	/** Where a punch comes from */
	const SOURCES = array('web', 'widget', 'api', 'correction');

	/** Correction actions */
	const CORRECTION_ADD = 'add';
	const CORRECTION_CANCEL = 'cancel';
	const CORRECTION_REPLACE = 'replace';
	const CORRECTIONS = array(self::CORRECTION_ADD, self::CORRECTION_CANCEL, self::CORRECTION_REPLACE);

	/**
	 * An open day whose last punch is older than this shows a "no departure"
	 * alert for the manager (it stays open: a 24-hour shift can still end).
	 */
	const STALE_HOURS = 16;

	/** Minimum retention of the records, in years */
	const MIN_RETENTION_YEARS = 5;

	/** Shortest reason accepted for a correction */
	const MIN_REASON_LENGTH = 3;

	const DEFAULT_TIMEZONE = 'Europe/Brussels';

	/**
	 * State after a punch of the given type (null = no punch yet).
	 *
	 * @param string|null $type Last effective punch type
	 * @return string
	 */
	public static function stateAfter($type)
	{
		switch ($type) {
			case self::IN:
			case self::BREAK_END:
				return self::STATE_WORKING;
			case self::BREAK_START:
				return self::STATE_BREAK;
			default:
				return self::STATE_OFF;
		}
	}

	/**
	 * Current state of a worker from his last effective punch.
	 *
	 * @param string|null $lastType Type of the last effective punch
	 * @return string
	 */
	public static function currentState($lastType)
	{
		return self::stateAfter($lastType);
	}

	/**
	 * Punch types offered now. When the open day started on an earlier local
	 * day (forgotten departure, or night shift), a new arrival is offered as
	 * well: the worker never has to record a false departure to start his
	 * day, and the forgotten day shows a "no departure" alert.
	 *
	 * @param string|null $lastType Type of the last effective punch
	 * @param int|null    $lastTs   Its timestamp
	 * @param int         $now      Current timestamp
	 * @param string      $tz       Time zone of the days
	 * @return string[]
	 */
	public static function allowedNow($lastType, $lastTs, $now, $tz = self::DEFAULT_TIMEZONE)
	{
		$state = self::stateAfter($lastType);
		$types = self::allowedTypes($state);
		if ($state !== self::STATE_OFF && $lastTs !== null && self::localFormat((int) $lastTs, 'Y-m-d', $tz) < self::localFormat((int) $now, 'Y-m-d', $tz)) {
			array_unshift($types, self::IN);
		}
		return $types;
	}

	/**
	 * Punch types allowed in a state. Leaving while on break ends the break.
	 *
	 * @param string $state State
	 * @return string[]
	 */
	public static function allowedTypes($state)
	{
		switch ($state) {
			case self::STATE_WORKING:
				return array(self::BREAK_START, self::OUT);
			case self::STATE_BREAK:
				return array(self::BREAK_END, self::OUT);
			default:
				return array(self::IN);
		}
	}

	/**
	 * @param string $state State
	 * @param string $type  Punch type
	 * @return bool
	 */
	public static function isAllowed($state, $type)
	{
		return in_array($type, self::allowedTypes($state), true);
	}

	/**
	 * @param mixed $type Value to check
	 * @return bool
	 */
	public static function isType($type)
	{
		return is_string($type) && in_array($type, self::TYPES, true);
	}

	/**
	 * May the actor see the time records of the target?
	 *
	 * @param int   $actorId        User looking
	 * @param int   $targetId       Worker
	 * @param bool  $hasTeam        Right "see my team"
	 * @param bool  $hasAll         Right "all workers"
	 * @param int[] $subordinateIds Users under the actor in the hierarchy
	 * @return bool
	 */
	public static function canView($actorId, $targetId, $hasTeam, $hasAll, array $subordinateIds)
	{
		if ((int) $targetId <= 0) {
			return false;
		}
		if ((int) $actorId === (int) $targetId || $hasAll) {
			return true;
		}
		return $hasTeam && in_array((int) $targetId, array_map('intval', $subordinateIds), true);
	}

	/**
	 * May the actor correct the time records of the target? Never his own.
	 *
	 * @param int   $actorId        User correcting
	 * @param int   $targetId       Worker
	 * @param bool  $hasCorrect     Right "correct"
	 * @param bool  $hasAll         Right "all workers"
	 * @param int[] $subordinateIds Users under the actor in the hierarchy
	 * @return bool
	 */
	public static function canCorrect($actorId, $targetId, $hasCorrect, $hasAll, array $subordinateIds)
	{
		if (!$hasCorrect || (int) $targetId <= 0 || (int) $actorId === (int) $targetId) {
			return false;
		}
		return $hasAll || in_array((int) $targetId, array_map('intval', $subordinateIds), true);
	}

	/**
	 * Is a correction reason acceptable?
	 *
	 * @param mixed $reason Reason
	 * @return bool
	 */
	public static function isValidReason($reason)
	{
		return is_string($reason) && mb_strlen(trim($reason)) >= self::MIN_REASON_LENGTH;
	}

	/**
	 * Retention in years from a setting value (never below the minimum).
	 *
	 * @param mixed $value Setting value
	 * @return int
	 */
	public static function retentionYears($value)
	{
		$years = (int) $value;
		return $years < self::MIN_RETENTION_YEARS ? self::MIN_RETENTION_YEARS : $years;
	}

	/**
	 * Records strictly older than this timestamp may be deleted: start of the
	 * local day, $years years before now.
	 *
	 * @param int    $years Retention (forced to the minimum)
	 * @param int    $now   Current timestamp
	 * @param string $tz    Time zone
	 * @return int
	 */
	public static function retentionCutoff($years, $now, $tz = self::DEFAULT_TIMEZONE)
	{
		$d = new DateTime('@' . (int) $now);
		$d->setTimezone(new DateTimeZone($tz));
		$d->setTime(0, 0, 0);
		$d->modify('-' . self::retentionYears($years) . ' years');
		return $d->getTimestamp();
	}

	/**
	 * Local date and time (wall clock in $tz) to a timestamp. Strict format;
	 * a time that does not exist (spring DST gap) is refused.
	 *
	 * @param string $date Y-m-d
	 * @param string $time H:i
	 * @param string $tz   Time zone
	 * @return int|null
	 */
	public static function localToTimestamp($date, $time, $tz = self::DEFAULT_TIMEZONE)
	{
		if (!is_string($date) || !is_string($time) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
			return null;
		}
		$d = DateTime::createFromFormat('!Y-m-d H:i', $date . ' ' . $time, new DateTimeZone($tz));
		if ($d === false) {
			return null;
		}
		$errors = DateTime::getLastErrors();
		if (is_array($errors) && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
			return null;
		}
		// Gap of the spring DST change: PHP moves the time, we refuse it.
		if ($d->format('Y-m-d H:i') !== $date . ' ' . $time) {
			return null;
		}
		return $d->getTimestamp();
	}

	/**
	 * @param int    $ts     Timestamp
	 * @param string $format date() format
	 * @param string $tz     Time zone
	 * @return string
	 */
	public static function localFormat($ts, $format, $tz = self::DEFAULT_TIMEZONE)
	{
		$d = new DateTime('@' . (int) $ts);
		$d->setTimezone(new DateTimeZone($tz));
		return $d->format($format);
	}

	/**
	 * @param int $ts Timestamp
	 * @return string Y-m-d H:i:s in UTC (database format)
	 */
	public static function toDbUtc($ts)
	{
		return gmdate('Y-m-d H:i:s', (int) $ts);
	}

	/**
	 * @param string $value Y-m-d H:i:s in UTC
	 * @return int|null
	 */
	public static function fromDbUtc($value)
	{
		if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value)) {
			return null;
		}
		$d = DateTime::createFromFormat('!Y-m-d H:i:s', $value, new DateTimeZone('UTC'));
		return $d === false ? null : $d->getTimestamp();
	}

	/**
	 * @param mixed $month Value to check (YYYY-MM)
	 * @return bool
	 */
	public static function isValidMonth($month)
	{
		return is_string($month) && preg_match('/^(19|20|21)\d{2}-(0[1-9]|1[0-2])$/', $month) === 1;
	}

	/**
	 * Timestamps of the first and last+1 local day of a month.
	 *
	 * @param string $month YYYY-MM
	 * @param string $tz    Time zone
	 * @return int[] array(start, end) with end exclusive
	 */
	public static function monthBounds($month, $tz = self::DEFAULT_TIMEZONE)
	{
		$zone = new DateTimeZone($tz);
		$start = new DateTime($month . '-01 00:00:00', $zone);
		$end = clone $start;
		$end->modify('+1 month');
		return array($start->getTimestamp(), $end->getTimestamp());
	}

	/**
	 * Range to load to compute a month: whole ISO weeks around it (weekly
	 * totals), plus one day before (rest between two days) and one after
	 * (a day of the month that ends after midnight).
	 *
	 * @param string $month YYYY-MM
	 * @param string $tz    Time zone
	 * @return int[] array(from, to) with to exclusive
	 */
	public static function loadRange($month, $tz = self::DEFAULT_TIMEZONE)
	{
		$zone = new DateTimeZone($tz);
		$from = new DateTime($month . '-01 00:00:00', $zone);
		$from->modify('-' . ((int) $from->format('N') - 1) . ' days');
		$from->modify('-1 day');
		$to = new DateTime($month . '-01 00:00:00', $zone);
		$to->modify('+1 month');
		$dow = (int) $to->format('N');
		if ($dow !== 1) {
			$to->modify('+' . (8 - $dow) . ' days');
		}
		$to->modify('+1 day');
		return array($from->getTimestamp(), $to->getTimestamp());
	}

	/**
	 * @param string $month YYYY-MM
	 * @param int    $delta Months to add
	 * @return string
	 */
	public static function shiftMonth($month, $delta)
	{
		$d = new DateTime($month . '-01', new DateTimeZone('UTC'));
		$d->modify(($delta >= 0 ? '+' : '') . (int) $delta . ' month');
		return $d->format('Y-m');
	}

	/**
	 * Duration as H:MM (hours may exceed 24).
	 *
	 * @param int $seconds Seconds
	 * @return string
	 */
	public static function formatDuration($seconds)
	{
		$seconds = (int) $seconds;
		$sign = $seconds < 0 ? '-' : '';
		$minutes = intdiv(abs($seconds), 60);
		return $sign . intdiv($minutes, 60) . ':' . str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT);
	}
}
