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

dol_include_once('/empointage/class/empointagerules.class.php');
dol_include_once('/empointage/class/empointagetimesheet.class.php');

/**
 * \file    class/empointagejournal.class.php
 * \ingroup empointage
 * \brief   The append-only journal of punches and corrections in the
 *          database. Rights are checked by the pages; this class checks the
 *          business rules (state machine, reason, punch still effective).
 *
 * A punch row is never updated. Its status (effective, cancelled, replaced)
 * is read from the correction that targets it, if any.
 */
class EmpointageJournal
{
	/** @var DoliDB */
	public $db;

	/** @var string Error code of the last refused operation (translation key) */
	public $error = '';

	/** @var int Entity */
	private $entity;

	/**
	 * @param DoliDB $db     Database handler
	 * @param int    $entity Entity (current one by default)
	 */
	public function __construct($db, $entity = 0)
	{
		global $conf;
		$this->db = $db;
		$this->entity = $entity > 0 ? (int) $entity : (int) $conf->entity;
	}

	/**
	 * Time zone of the days.
	 *
	 * @return string
	 */
	public static function timezone()
	{
		$tz = getDolGlobalString('EMPOINTAGE_TIMEZONE', EmpointageRules::DEFAULT_TIMEZONE);
		return in_array($tz, timezone_identifiers_list(), true) ? $tz : EmpointageRules::DEFAULT_TIMEZONE;
	}

	/**
	 * Last effective punch of a worker.
	 *
	 * @param int $userId Worker
	 * @return array{id:int,type:string,ts:int}|null
	 */
	public function lastEffectivePunch($userId)
	{
		$sql = "SELECT p.rowid, p.type, p.datep FROM " . MAIN_DB_PREFIX . "empointage_punch AS p";
		$sql .= " LEFT JOIN " . MAIN_DB_PREFIX . "empointage_correction AS c ON c.fk_punch_old = p.rowid";
		$sql .= " WHERE p.entity = " . $this->entity . " AND p.fk_user = " . ((int) $userId) . " AND c.rowid IS NULL";
		$sql .= " ORDER BY p.datep DESC, p.rowid DESC LIMIT 1";
		$res = $this->db->query($sql);
		if (!$res || !($obj = $this->db->fetch_object($res))) {
			return null;
		}
		return array('id' => (int) $obj->rowid, 'type' => $obj->type, 'ts' => (int) EmpointageRules::fromDbUtc($obj->datep));
	}

	/**
	 * @param int $userId Worker
	 * @return string State (EmpointageRules::STATE_*)
	 */
	public function currentState($userId)
	{
		$last = $this->lastEffectivePunch($userId);
		return EmpointageRules::currentState($last ? $last['type'] : null);
	}

	/**
	 * Punch types the worker may record now.
	 *
	 * @param int $userId Worker
	 * @param int $now    Current timestamp
	 * @return string[]
	 */
	public function allowedTypes($userId, $now)
	{
		$last = $this->lastEffectivePunch($userId);
		return EmpointageRules::allowedNow($last ? $last['type'] : null, $last ? $last['ts'] : null, $now, self::timezone());
	}

	/**
	 * Record a punch of a worker, at the server time.
	 *
	 * @param int    $userId Worker (the user logged in)
	 * @param string $type   Punch type
	 * @param string $note   Optional note
	 * @param string $source web, widget or api
	 * @param string $ip     IP address to keep ('' = none)
	 * @param int    $now    Server time
	 * @return int Id of the punch, <= 0 if refused (see $this->error)
	 */
	public function punch($userId, $type, $note, $source, $ip, $now)
	{
		$this->error = '';
		if (!EmpointageRules::isType($type) || !in_array($source, array('web', 'widget', 'api'), true) || (int) $userId <= 0) {
			$this->error = 'EmpointageErrorBadRequest';
			return -1;
		}
		$this->db->begin();
		// Serialise the punches of one worker (double click, two tabs).
		$this->db->query("SELECT rowid FROM " . MAIN_DB_PREFIX . "user WHERE rowid = " . ((int) $userId) . " FOR UPDATE");
		if (!in_array($type, $this->allowedTypes($userId, $now), true)) {
			$this->db->rollback();
			$this->error = 'EmpointageErrorNotAllowedNow';
			return 0;
		}
		$id = $this->insertPunch($userId, $type, $now, $note, $source, $ip, $userId, $now);
		if ($id <= 0) {
			$this->db->rollback();
			$this->error = 'EmpointageErrorDatabase';
			return -1;
		}
		$this->db->commit();
		return $id;
	}

	/**
	 * Correction by a manager: add a forgotten punch, cancel or replace one.
	 * The original row is kept; the correction row tells who, when and why.
	 *
	 * @param int         $actorId  Manager (rights checked by the caller)
	 * @param int         $workerId Worker
	 * @param string      $action   add, cancel or replace
	 * @param int         $oldId    Punch cancelled or replaced (0 for add)
	 * @param string|null $type     Type of the new punch (add, replace)
	 * @param int|null    $ts       Time of the new punch (add, replace)
	 * @param string      $reason   Mandatory reason
	 * @param int         $now      Server time
	 * @return int Id of the correction, <= 0 if refused (see $this->error)
	 */
	public function correct($actorId, $workerId, $action, $oldId, $type, $ts, $reason, $now)
	{
		$this->error = '';
		$reason = is_string($reason) ? trim($reason) : '';
		if (!in_array($action, EmpointageRules::CORRECTIONS, true) || (int) $workerId <= 0 || (int) $actorId <= 0) {
			$this->error = 'EmpointageErrorBadRequest';
			return -1;
		}
		if ((int) $actorId === (int) $workerId) {
			$this->error = 'EmpointageErrorOwnRecords';
			return -1;
		}
		if (!EmpointageRules::isValidReason($reason)) {
			$this->error = 'EmpointageErrorReasonRequired';
			return -1;
		}
		$needsNew = $action !== EmpointageRules::CORRECTION_CANCEL;
		if ($needsNew && (!EmpointageRules::isType($type) || $ts === null || (int) $ts <= 0)) {
			$this->error = 'EmpointageErrorBadDateTime';
			return -1;
		}
		if ($needsNew && (int) $ts > $now) {
			$this->error = 'EmpointageErrorFuture';
			return -1;
		}

		if ($action === EmpointageRules::CORRECTION_ADD && !$this->isKnownWorker($workerId)) {
			$this->error = 'EmpointageErrorBadRequest';
			return -1;
		}
		$this->db->begin();
		// Same lock as punch(): a correction and a punch of one worker never interleave.
		$this->db->query("SELECT rowid FROM " . MAIN_DB_PREFIX . "user WHERE rowid = " . ((int) $workerId) . " FOR UPDATE");
		if ($action !== EmpointageRules::CORRECTION_ADD) {
			// Two simple locked reads (no FOR UPDATE on an outer join).
			$sql = "SELECT rowid FROM " . MAIN_DB_PREFIX . "empointage_punch";
			$sql .= " WHERE rowid = " . ((int) $oldId) . " AND entity = " . $this->entity . " AND fk_user = " . ((int) $workerId) . " FOR UPDATE";
			$res = $this->db->query($sql);
			if (!$res || !$this->db->fetch_object($res)) {
				$this->db->rollback();
				$this->error = 'EmpointageErrorPunchNotFound';
				return -1;
			}
			$res = $this->db->query("SELECT rowid FROM " . MAIN_DB_PREFIX . "empointage_correction WHERE fk_punch_old = " . ((int) $oldId) . " FOR UPDATE");
			if (!$res || $this->db->fetch_object($res)) {
				$this->db->rollback();
				$this->error = 'EmpointageErrorAlreadyCorrected';
				return 0;
			}
		}
		$newId = null;
		if ($needsNew) {
			$newId = $this->insertPunch($workerId, $type, (int) $ts, '', 'correction', '', $actorId, $now);
			if ($newId <= 0) {
				$this->db->rollback();
				$this->error = 'EmpointageErrorDatabase';
				return -1;
			}
		}
		$sql = "INSERT INTO " . MAIN_DB_PREFIX . "empointage_correction (entity, fk_user, action, fk_punch_old, fk_punch_new, reason, fk_user_author, datec) VALUES (";
		$sql .= $this->entity . ", " . ((int) $workerId) . ", '" . $this->db->escape($action) . "', ";
		$sql .= ($action === EmpointageRules::CORRECTION_ADD ? "NULL" : (int) $oldId) . ", " . ($newId ? (int) $newId : "NULL") . ", ";
		$sql .= "'" . $this->db->escape(dol_trunc($reason, 1000, 'right', 'UTF-8', 1)) . "', " . ((int) $actorId) . ", '" . EmpointageRules::toDbUtc($now) . "')";
		if (!$this->db->query($sql)) {
			$this->db->rollback();
			// The unique key refuses a second correction of the same punch.
			$this->error = 'EmpointageErrorAlreadyCorrected';
			return 0;
		}
		$id = (int) $this->db->last_insert_id(MAIN_DB_PREFIX . "empointage_correction");
		$this->db->commit();
		return $id;
	}

	/**
	 * Every punch of a worker in a time range, effective or not, with the
	 * correction that created it and the one that cancelled or replaced it.
	 *
	 * @param int $userId Worker
	 * @param int $from   Start timestamp (inclusive)
	 * @param int $to     End timestamp (exclusive)
	 * @return array<int,array<string,mixed>> Ordered by time
	 */
	public function fetchPunches($userId, $from, $to)
	{
		$sql = "SELECT p.rowid, p.type, p.datep, p.note, p.source, p.ip, p.fk_user_author, p.datec,";
		$sql .= " co.action AS co_action, co.reason AS co_reason, co.fk_user_author AS co_author, co.datec AS co_datec, co.fk_punch_new AS co_new,";
		$sql .= " cn.action AS cn_action, cn.reason AS cn_reason, cn.fk_user_author AS cn_author, cn.datec AS cn_datec, cn.fk_punch_old AS cn_old";
		$sql .= " FROM " . MAIN_DB_PREFIX . "empointage_punch AS p";
		$sql .= " LEFT JOIN " . MAIN_DB_PREFIX . "empointage_correction AS co ON co.fk_punch_old = p.rowid";
		$sql .= " LEFT JOIN " . MAIN_DB_PREFIX . "empointage_correction AS cn ON cn.fk_punch_new = p.rowid";
		$sql .= " WHERE p.entity = " . $this->entity . " AND p.fk_user = " . ((int) $userId);
		$sql .= " AND p.datep >= '" . EmpointageRules::toDbUtc($from) . "' AND p.datep < '" . EmpointageRules::toDbUtc($to) . "'";
		$sql .= " ORDER BY p.datep, p.rowid";
		$res = $this->db->query($sql);
		$rows = array();
		if (!$res) {
			return $rows;
		}
		while ($obj = $this->db->fetch_object($res)) {
			$status = 'active';
			if ($obj->co_action === EmpointageRules::CORRECTION_CANCEL) {
				$status = 'cancelled';
			} elseif ($obj->co_action === EmpointageRules::CORRECTION_REPLACE) {
				$status = 'replaced';
			}
			$rows[] = array(
				'id' => (int) $obj->rowid,
				'type' => $obj->type,
				'ts' => (int) EmpointageRules::fromDbUtc($obj->datep),
				'note' => (string) $obj->note,
				'source' => $obj->source,
				'ip' => (string) $obj->ip,
				'author' => (int) $obj->fk_user_author,
				'created' => (int) EmpointageRules::fromDbUtc($obj->datec),
				'active' => $status === 'active',
				'status' => $status,
				// Correction that cancelled or replaced this punch.
				'corrected' => $obj->co_action ? array('action' => $obj->co_action, 'reason' => $obj->co_reason, 'author' => (int) $obj->co_author, 'date' => (int) EmpointageRules::fromDbUtc($obj->co_datec), 'new' => (int) $obj->co_new) : null,
				// Correction that created this punch.
				'origin' => $obj->cn_action ? array('action' => $obj->cn_action, 'reason' => $obj->cn_reason, 'author' => (int) $obj->cn_author, 'date' => (int) EmpointageRules::fromDbUtc($obj->cn_datec), 'old' => (int) $obj->cn_old) : null,
			);
		}
		return $rows;
	}

	/**
	 * Punches and time sheet of a worker for a month.
	 *
	 * @param int    $userId Worker
	 * @param string $month  YYYY-MM
	 * @param int    $now    Current timestamp
	 * @return array{punches: array<int,array<string,mixed>>, sheet: array<string,mixed>}
	 */
	public function month($userId, $month, $now)
	{
		$tz = self::timezone();
		list($from, $to) = EmpointageRules::loadRange($month, $tz);
		$all = $this->fetchPunches($userId, $from, $to);
		$sheet = EmpointageTimesheet::forMonth(EmpointageTimesheet::compute($all, $now, $tz), $month);
		// A punch is listed in the month of its working day (a night that runs
		// past midnight stays with its arrival); cancelled ones keep their date.
		$punches = array();
		foreach ($all as $p) {
			$p['day'] = $sheet['punchDay'][$p['id']] ?? EmpointageRules::localFormat($p['ts'], 'Y-m-d', $tz);
			if (substr($p['day'], 0, 7) === $month) {
				$punches[] = $p;
			}
		}
		return array('punches' => $punches, 'sheet' => $sheet);
	}

	/**
	 * Corrections found in a list of punches, oldest first, each once.
	 *
	 * @param array<int,array<string,mixed>> $punches Punches
	 * @return array<int,array{c:array<string,mixed>,old:array<string,mixed>|null,new:array<string,mixed>|null}>
	 */
	public static function corrections(array $punches)
	{
		$byId = array();
		foreach ($punches as $p) {
			$byId[$p['id']] = $p;
		}
		$list = array();
		foreach ($punches as $p) {
			if ($p['origin']) {
				$list['p' . $p['id']] = array('c' => $p['origin'], 'new' => $p, 'old' => $p['origin']['old'] ? ($byId[$p['origin']['old']] ?? null) : null);
			}
			if ($p['corrected']) {
				$key = $p['corrected']['action'] === 'replace' ? 'p' . $p['corrected']['new'] : 'x' . $p['id'];
				if (!isset($list[$key])) {
					$list[$key] = array('c' => $p['corrected'], 'new' => $p['corrected']['new'] ? ($byId[$p['corrected']['new']] ?? null) : null, 'old' => $p);
				}
			}
		}
		usort($list, function ($a, $b) {
			return $a['c']['date'] <=> $b['c']['date'];
		});
		return $list;
	}

	/**
	 * Workers who have punches in a month.
	 *
	 * @param string $month YYYY-MM
	 * @return int[]
	 */
	public function workersWithPunches($month)
	{
		list($from, $to) = EmpointageRules::monthBounds($month, self::timezone());
		$sql = "SELECT DISTINCT fk_user FROM " . MAIN_DB_PREFIX . "empointage_punch WHERE entity = " . $this->entity;
		$sql .= " AND datep >= '" . EmpointageRules::toDbUtc($from) . "' AND datep < '" . EmpointageRules::toDbUtc($to) . "'";
		$res = $this->db->query($sql);
		$ids = array();
		while ($res && ($obj = $this->db->fetch_object($res))) {
			$ids[] = (int) $obj->fk_user;
		}
		return $ids;
	}

	/**
	 * Number of records strictly older than a timestamp (purge preview).
	 *
	 * @param int $cutoff Timestamp
	 * @return int
	 */
	public function countOlderThan($cutoff)
	{
		// Same rule as purge(): punches a correction refers to are kept, unless
		// that correction is itself old enough to go.
		$limit = "'" . EmpointageRules::toDbUtc($cutoff) . "'";
		$sql = "SELECT COUNT(*) AS nb FROM " . MAIN_DB_PREFIX . "empointage_punch AS p WHERE p.entity = " . $this->entity . " AND p.datep < " . $limit;
		$sql .= " AND NOT EXISTS (SELECT 1 FROM " . MAIN_DB_PREFIX . "empointage_correction AS c WHERE (c.fk_punch_old = p.rowid OR c.fk_punch_new = p.rowid) AND c.datec >= " . $limit . ")";
		$res = $this->db->query($sql);
		$obj = $res ? $this->db->fetch_object($res) : null;
		return $obj ? (int) $obj->nb : 0;
	}

	/**
	 * Delete the records of this entity older than the retention period.
	 * The cutoff is recomputed here: never less than the legal minimum.
	 *
	 * @param int $years Retention in years (forced to at least 5)
	 * @param int $now   Current timestamp
	 * @return int Number of punches deleted, -1 on error
	 */
	public function purge($years, $now)
	{
		$cutoff = EmpointageRules::retentionCutoff($years, $now, self::timezone());
		$limit = "'" . EmpointageRules::toDbUtc($cutoff) . "'";
		$this->db->begin();
		$old = "SELECT rowid FROM " . MAIN_DB_PREFIX . "empointage_punch WHERE entity = " . $this->entity . " AND datep < " . $limit;
		// Corrections are removed with the punches they concern, and only
		// when they are themselves older than the retention period.
		$sql = "DELETE FROM " . MAIN_DB_PREFIX . "empointage_correction WHERE entity = " . $this->entity . " AND datec < " . $limit;
		$sql .= " AND (fk_punch_old IS NULL OR fk_punch_old IN (SELECT rowid FROM (" . $old . ") AS o1))";
		$sql .= " AND (fk_punch_new IS NULL OR fk_punch_new IN (SELECT rowid FROM (" . $old . ") AS o2))";
		if (!$this->db->query($sql)) {
			$this->db->rollback();
			return -1;
		}
		// A punch that a recent correction still refers to is kept.
		$sql = "DELETE FROM " . MAIN_DB_PREFIX . "empointage_punch WHERE entity = " . $this->entity . " AND datep < " . $limit;
		$sql .= " AND rowid NOT IN (SELECT fk_punch_old FROM (SELECT fk_punch_old FROM " . MAIN_DB_PREFIX . "empointage_correction WHERE fk_punch_old IS NOT NULL) AS k1)";
		$sql .= " AND rowid NOT IN (SELECT fk_punch_new FROM (SELECT fk_punch_new FROM " . MAIN_DB_PREFIX . "empointage_correction WHERE fk_punch_new IS NOT NULL) AS k2)";
		if (!$this->db->query($sql)) {
			$this->db->rollback();
			return -1;
		}
		$nb = (int) $this->db->affected_rows(true);
		$this->db->commit();
		dol_syslog('empointage: purge of records before ' . EmpointageRules::toDbUtc($cutoff) . ': ' . $nb . ' punches', LOG_NOTICE);
		return $nb;
	}

	/**
	 * An internal user of this entity, or someone (even deleted) who already
	 * has punches in it.
	 *
	 * @param int $userId User id
	 * @return bool
	 */
	private function isKnownWorker($userId)
	{
		$sql = "SELECT rowid FROM " . MAIN_DB_PREFIX . "user WHERE rowid = " . ((int) $userId) . " AND (fk_soc IS NULL OR fk_soc = 0) AND entity IN (0, " . $this->entity . ")";
		$sql .= " UNION SELECT fk_user FROM " . MAIN_DB_PREFIX . "empointage_punch WHERE fk_user = " . ((int) $userId) . " AND entity = " . $this->entity;
		$res = $this->db->query($sql);
		return $res && $this->db->num_rows($res) > 0;
	}

	/**
	 * @param int    $userId   Worker
	 * @param string $type     Type
	 * @param int    $ts       Time of the punch
	 * @param string $note     Note
	 * @param string $source   Source
	 * @param string $ip       IP ('' = none)
	 * @param int    $authorId User who recorded the row
	 * @param int    $now      Recording time
	 * @return int
	 */
	private function insertPunch($userId, $type, $ts, $note, $source, $ip, $authorId, $now)
	{
		$note = trim((string) $note);
		$sql = "INSERT INTO " . MAIN_DB_PREFIX . "empointage_punch (entity, fk_user, type, datep, note, source, ip, fk_user_author, datec) VALUES (";
		$sql .= $this->entity . ", " . ((int) $userId) . ", '" . $this->db->escape($type) . "', '" . EmpointageRules::toDbUtc($ts) . "', ";
		$sql .= ($note === '' ? "NULL" : "'" . $this->db->escape(dol_trunc($note, 255, 'right', 'UTF-8', 1)) . "'") . ", ";
		$sql .= "'" . $this->db->escape($source) . "', " . ($ip === '' ? "NULL" : "'" . $this->db->escape(dol_trunc($ip, 64, 'right', 'UTF-8', 1)) . "'") . ", ";
		$sql .= ((int) $authorId) . ", '" . EmpointageRules::toDbUtc($now) . "')";
		if (!$this->db->query($sql)) {
			dol_syslog('empointage: insert punch: ' . $this->db->lasterror(), LOG_ERR);
			return -1;
		}
		return (int) $this->db->last_insert_id(MAIN_DB_PREFIX . "empointage_punch");
	}
}
