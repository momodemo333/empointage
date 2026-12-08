<?php
/* Copyright (C) 2026 E-dem SRL <support@e-dem.com>
 * GPL v3 or later.
 *
 * Integration tests of empointage against a real Dolibarr database.
 *
 * Usage (inside the web container, module enabled):
 *   php custom/empointage/tests/Integration/run_integration.php
 *
 * Everything (test users, punches, corrections, purge) runs in one
 * transaction rolled back at the end: the database is left unchanged.
 * Exit code 0 when every check passes.
 */

if (php_sapi_name() !== 'cli') {
	exit(1);
}
$_SERVER['SERVER_NAME'] = 'localhost';
$_SERVER['DOCUMENT_ROOT'] = '/var/www/html';
$_SERVER['REQUEST_URI'] = '';
define('NOSESSION', 1);
define('NOREQUIREMENU', 1);
define('NOLOGIN', 1);
$htdocs = getenv('DOL_HTDOCS') ?: '/var/www/html';
require $htdocs . '/master.inc.php';
require_once DOL_DOCUMENT_ROOT . '/user/class/user.class.php';
dol_include_once('/empointage/lib/empointage.lib.php');
dol_include_once('/empointage/class/empointagemigrations.class.php');
dol_include_once('/empointage/class/empointagecsv.class.php');
dol_include_once('/empointage/class/empointagepdf.class.php');

$langs->setDefaultLang('fr_BE');
$langs->loadLangs(array('main', 'empointage@empointage'));
$mysoc->setMysoc($conf);

if (!isModEnabled('empointage')) {
	echo "Module empointage is not enabled\n";
	exit(2);
}

$GLOBALS['nbok'] = 0;
$GLOBALS['fails'] = array();
$GLOBALS['section'] = '';
function section($t)
{
	$GLOBALS['section'] = $t;
	echo "\n== " . $t . "\n";
}
function check($name, $cond, $detail = '')
{
	if ($cond) {
		$GLOBALS['nbok']++;
		echo "  ok   " . $name . "\n";
	} else {
		$GLOBALS['fails'][] = $GLOBALS['section'] . ' / ' . $name . ($detail !== '' ? ' — ' . $detail : '');
		echo "  FAIL " . $name . ($detail !== '' ? ' — ' . $detail : '') . "\n";
	}
}
function at($date, $time)
{
	return EmpointageRules::localToTimestamp($date, $time, EmpointageJournal::timezone());
}
function count_rows($table)
{
	global $db;
	$res = $db->query("SELECT COUNT(*) AS nb FROM " . MAIN_DB_PREFIX . $table);
	return (int) $db->fetch_object($res)->nb;
}

// DDL commits implicitly: migrations are checked before the transaction.
section('Migrations (idempotent)');
$r1 = EmpointageMigrations::createHelper($db)->forceRunAll();
$r2 = EmpointageMigrations::createHelper($db)->forceRunAll();
check('forceRunAll twice without error', empty($r1['errors']) && empty($r2['errors']), implode(' | ', array_merge($r1['errors'], $r2['errors'])));
check('DB version stored', getDolGlobalString('EMPOINTAGE_DB_VERSION') === EmpointageMigrations::MODULE_VERSION);

$db->begin();
try {
	$before = array(count_rows('empointage_punch'), count_rows('empointage_correction'));

	section('Test users and hierarchy');
	$admin = new User($db);
	$res = $db->query("SELECT rowid FROM " . MAIN_DB_PREFIX . "user WHERE admin = 1 AND statut = 1 ORDER BY rowid LIMIT 1");
	$admin->fetch((int) $db->fetch_object($res)->rowid);
	$suffix = substr(md5((string) microtime(true)), 0, 6);
	$mk = function ($login, $fkUser, array $rights) use ($db, $admin) {
		$u = new User($db);
		$u->login = $login;
		$u->lastname = $login;
		$u->firstname = 'TEST-PTG';
		$u->fk_user = $fkUser;
		$u->entity = 1;
		$u->email = $login . '@example.com';
		$id = $u->create($admin);
		if ($id <= 0) {
			throw new Exception('user create: ' . $u->error);
		}
		if ($fkUser) {
			$u->fk_user = $fkUser;
			$u->update($admin);
		}
		foreach ($rights as $r) {
			$u->addrights((int) ('491419' . $r));
		}
		$u->fetch($id);
		$u->loadRights('', 1);
		return $u;
	};
	$boss = $mk('test-ptg-boss-' . $suffix, 0, array('01', '02', '03', '05'));
	$worker = $mk('test-ptg-worker-' . $suffix, $boss->id, array('01'));
	$other = $mk('test-ptg-other-' . $suffix, 0, array('01'));
	$hr = $mk('test-ptg-hr-' . $suffix, 0, array('03', '04', '05'));
	check('worker is under boss', in_array((int) $worker->id, empointage_subordinates($boss), true));
	check('boss sees worker', empointage_can_view($boss, $worker->id));
	check('boss does not see other', !empointage_can_view($boss, $other->id));
	check('worker does not see boss', !empointage_can_view($worker, $boss->id));
	check('boss corrects worker', empointage_can_correct($boss, $worker->id));
	check('boss cannot correct himself', !empointage_can_correct($boss, $boss->id));
	check('boss cannot correct other', !empointage_can_correct($boss, $other->id));
	check('worker cannot correct', !empointage_can_correct($worker, $worker->id) && !empointage_can_correct($worker, $boss->id));
	check('right "all" sees and corrects other', empointage_can_view($hr, $other->id) && empointage_can_correct($hr, $other->id));

	$j = new EmpointageJournal($db);

	section('Punching (state machine, server time)');
	// A past day in another year, so as not to mix with real data.
	$day = '2021-03-01';
	check('departure without arrival refused', $j->punch($worker->id, 'out', '', 'web', '', at($day, '07:55')) === 0 && $j->error === 'EmpointageErrorNotAllowedNow');
	$idIn = $j->punch($worker->id, 'in', 'Bureau', 'web', '', at($day, '08:00'));
	check('arrival recorded', $idIn > 0);
	check('second arrival refused', $j->punch($worker->id, 'in', '', 'web', '', at($day, '08:01')) === 0);
	check('state is working', $j->currentState($worker->id, at($day, '09:00')) === 'working');
	$idB1 = $j->punch($worker->id, 'break_start', '', 'widget', '10.0.0.1', at($day, '12:00'));
	check('break start', $idB1 > 0 && $j->currentState($worker->id, at($day, '12:10')) === 'break');
	check('break end', $j->punch($worker->id, 'break_end', '', 'web', '', at($day, '12:30')) > 0);
	$idOut = $j->punch($worker->id, 'out', '', 'web', '', at($day, '16:00'));
	check('departure', $idOut > 0 && $j->currentState($worker->id, at($day, '16:01')) === 'off');
	check('unknown type refused', $j->punch($worker->id, 'lunch', '', 'web', '', at($day, '17:00')) < 0);
	check('bad source refused', $j->punch($worker->id, 'in', '', 'correction', '', at($day, '17:00')) < 0);
	$rows = $j->fetchPunches($worker->id, at($day, '00:00'), at('2021-03-02', '00:00'));
	check('4 punches stored', count($rows) === 4);
	check('note, source and IP kept', $rows[0]['note'] === 'Bureau' && $rows[1]['source'] === 'widget' && $rows[1]['ip'] === '10.0.0.1');
	$raw = $db->fetch_object($db->query("SELECT datep FROM " . MAIN_DB_PREFIX . "empointage_punch WHERE rowid = " . $idIn));
	check('stored in UTC', $raw->datep === '2021-03-01 07:00:00', $raw->datep);

	$m = $j->month($worker->id, '2021-03', at('2021-04-15', '12:00'));
	check('day total 7:30', $m['sheet']['days'][$day]['worked'] === 7 * 3600 + 1800);

	section('Forgotten departure: new day possible after 16 h');
	$day2 = '2021-03-02';
	$j->punch($worker->id, 'in', '', 'web', '', at($day2, '08:00'));
	check('still working 10 h later', $j->currentState($worker->id, at($day2, '18:00')) === 'working');
	check('arrival next morning accepted', $j->punch($worker->id, 'in', '', 'web', '', at('2021-03-03', '08:00')) > 0);
	$j->punch($worker->id, 'out', '', 'web', '', at('2021-03-03', '16:00'));
	$m = $j->month($worker->id, '2021-03', at('2021-04-15', '12:00'));
	check('alert "no departure" on 02/03', in_array('missing_out', $m['sheet']['days'][$day2]['alerts'], true));

	section('Corrections by the manager');
	$now = at('2021-03-04', '09:00');
	check('reason mandatory', $j->correct($boss->id, $worker->id, 'add', 0, 'out', at($day2, '17:00'), '  ', $now) < 0 && $j->error === 'EmpointageErrorReasonRequired');
	check('own records refused', $j->correct($worker->id, $worker->id, 'add', 0, 'out', at($day2, '17:00'), 'Oubli', $now) < 0 && $j->error === 'EmpointageErrorOwnRecords');
	check('future refused', $j->correct($boss->id, $worker->id, 'add', 0, 'out', at('2021-03-05', '17:00'), 'Oubli', $now) < 0 && $j->error === 'EmpointageErrorFuture');
	check('bad type refused', $j->correct($boss->id, $worker->id, 'add', 0, 'nope', at($day2, '17:00'), 'Oubli', $now) < 0);
	$cAdd = $j->correct($boss->id, $worker->id, 'add', 0, 'out', at($day2, '17:00'), 'Oubli de pointer le départ', $now);
	check('forgotten departure added', $cAdd > 0);
	$cRep = $j->correct($boss->id, $worker->id, 'replace', $idIn, 'in', at($day, '07:45'), 'Arrivée réelle 7h45 (badge porte)', $now);
	check('arrival replaced', $cRep > 0);
	check('second correction of the same punch refused', $j->correct($boss->id, $worker->id, 'cancel', $idIn, null, null, 'Encore', $now) === 0 && $j->error === 'EmpointageErrorAlreadyCorrected');
	$cCan = $j->correct($boss->id, $worker->id, 'cancel', $idB1, null, null, 'Pause encodée par erreur', $now);
	check('break start cancelled', $cCan > 0);
	check('punch of another worker refused', $j->correct($boss->id, $worker->id, 'cancel', $j->punch($other->id, 'in', '', 'web', '', at($day, '09:00')), null, null, 'Test', $now) < 0 && $j->error === 'EmpointageErrorPunchNotFound');

	$rows = $j->fetchPunches($worker->id, at($day, '00:00'), at('2021-03-04', '00:00'));
	$byId = array();
	foreach ($rows as $r) {
		$byId[$r['id']] = $r;
	}
	check('original arrival kept, status replaced', isset($byId[$idIn]) && $byId[$idIn]['status'] === 'replaced' && !$byId[$idIn]['active']);
	check('replacement row from correction, author = manager', $byId[$idIn]['corrected']['author'] === (int) $boss->id && $byId[$byId[$idIn]['corrected']['new']]['source'] === 'correction' && $byId[$byId[$idIn]['corrected']['new']]['author'] === (int) $boss->id);
	check('cancelled break start kept', $byId[$idB1]['status'] === 'cancelled' && $byId[$idB1]['corrected']['reason'] === 'Pause encodée par erreur');
	$m = $j->month($worker->id, '2021-03', at('2021-04-15', '12:00'));
	// 07:45-16:00 minus break 12:00-12:30 cancelled start -> break_end alone = sequence alert, no break counted.
	check('day 1 recomputed from effective punches', $m['sheet']['days'][$day]['worked'] === 8 * 3600 + 900, (string) $m['sheet']['days'][$day]['worked']);
	check('day 1 flags the lone break end', in_array('sequence', $m['sheet']['days'][$day]['alerts'], true));
	check('day 2 now closed, 9 h', $m['sheet']['days'][$day2]['worked'] === 9 * 3600 && !in_array('missing_out', $m['sheet']['days'][$day2]['alerts'], true));
	$corr = EmpointageJournal::corrections($m['punches']);
	check('3 corrections listed once each', count($corr) === 3, (string) count($corr));
	$res = $db->query("SELECT COUNT(*) AS nb FROM " . MAIN_DB_PREFIX . "empointage_punch WHERE fk_user = " . (int) $worker->id);
	check('nothing deleted: 9 punch rows for the worker (7 + 2 from corrections)', (int) $db->fetch_object($res)->nb === 9);

	section('Exports');
	$csv = EmpointageCsv::build(array(array('a', 'b'), array('=1+1', 'x')));
	check('CSV built with BOM and neutralised formula', strpos($csv, "\xEF\xBB\xBF") === 0 && strpos($csv, "'=1+1") !== false);
	$pdf = EmpointagePdf::build($db, $langs, $worker->id, '2021-03', $m, $boss->getFullName($langs), $now);
	check('PDF generated', strncmp($pdf, '%PDF', 4) === 0 && strlen($pdf) > 3000, (string) strlen($pdf));

	section('Deleted user keeps his records');
	$name = empointage_user_name($db, 999999999);
	check('unknown user named by id', strpos($name, '999999999') !== false);

	section('Retention and purge');
	// A user with no punch yet (the state machine looks at the last punch).
	$old = $j->punch($hr->id, 'in', '', 'web', '', at('2014-01-06', '08:00'));
	$j->punch($hr->id, 'out', '', 'web', '', at('2014-01-06', '16:00'));
	$oldCancelled = $j->punch($hr->id, 'in', '', 'web', '', at('2014-01-07', '08:00'));
	check('old punches created', $old > 0 && $oldCancelled > 0);
	// Correction made long ago on an old punch: purged with it.
	check('old correction', $j->correct($boss->id, $hr->id, 'cancel', $oldCancelled, null, null, 'Ancien', at('2014-01-08', '08:00')) > 0);
	// Recent correction on an old punch: both kept.
	check('recent correction', $j->correct($boss->id, $hr->id, 'cancel', $old, null, null, 'Récent', at('2021-03-04', '08:00')) > 0);
	$cut = EmpointageRules::retentionCutoff(2, at('2021-03-04', '12:00'));
	check('retention forced to 5 years', EmpointageRules::localFormat($cut, 'Y-m-d') === '2016-03-04');
	check('preview counts what the purge deletes', $j->countOlderThan($cut) === 2, (string) $j->countOlderThan($cut));
	$nb = $j->purge(2, at('2021-03-04', '12:00'));
	check('purge deleted the 2 deletable punches', $nb === 2, (string) $nb);
	$res = $db->query("SELECT COUNT(*) AS nb FROM " . MAIN_DB_PREFIX . "empointage_punch WHERE rowid = " . (int) $old);
	check('old punch with recent correction kept', (int) $db->fetch_object($res)->nb === 1);
	check('recent punches untouched', count($j->fetchPunches($worker->id, at($day, '00:00'), at('2021-03-04', '00:00'))) === 9);

	section('Forgotten departure and night shift');
	$night = $j->punch($hr->id, 'in', '', 'web', '', at('2021-02-26', '22:00'));
	check('night arrival', $night > 0);
	// Next local day, 7 h 30 later: departure and a new arrival are both offered.
	$offer = $j->allowedTypes($hr->id, at('2021-02-27', '05:30'));
	check('next day offers in and out', in_array('in', $offer, true) && in_array('out', $offer, true), implode(',', $offer));
	check('night departure', $j->punch($hr->id, 'out', '', 'web', '', at('2021-02-27', '06:00')) > 0);
	$m = $j->month($hr->id, '2021-02', at('2021-03-04', '12:00'));
	$types = array_map(function ($p) { return $p['type'] . '@' . $p['day']; }, $m['punches']);
	check('departure after midnight listed with its arrival', in_array('out@2021-02-26', $types, true), implode(',', $types));
	check('night worked 8 h', ($m['sheet']['days']['2021-02-26']['worked'] ?? 0) === 8 * 3600);
	check('add refused for an unknown user', $j->correct($boss->id, 987654321, 'add', null, 'in', at('2021-02-26', '08:00'), 'Inconnu', at('2021-03-04', '12:00')) < 0);

	section('Append-only code');
	$code = '';
	foreach (array('class/empointagejournal.class.php', 'punch.php', 'month.php', 'export.php', 'team.php') as $f) {
		$code .= file_get_contents(dirname(__DIR__, 2) . '/' . $f);
	}
	check('no UPDATE of punches anywhere', !preg_match('/UPDATE\s+["\'.\s]*(MAIN_DB_PREFIX|llx_)[^;]*empointage_punch/i', $code) && stripos($code, 'UPDATE " . MAIN_DB_PREFIX . "empointage') === false);
	check('only the purge deletes', substr_count($code, 'DELETE FROM') === 2);
} catch (Throwable $e) {
	check('no exception', false, $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
}
$db->rollback();

section('Rollback');
check('database unchanged', array(count_rows('empointage_punch'), count_rows('empointage_correction')) === $before);

echo "\n" . $GLOBALS['nbok'] . " ok, " . count($GLOBALS['fails']) . " failed\n";
foreach ($GLOBALS['fails'] as $f) {
	echo "  - " . $f . "\n";
}
exit($GLOBALS['fails'] ? 1 : 0);
