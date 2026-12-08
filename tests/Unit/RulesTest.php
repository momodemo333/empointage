<?php
/* Copyright (C) 2026 E-dem SRL <support@e-dem.com>
 * GPL v3 or later.
 */

use PHPUnit\Framework\TestCase;

class RulesTest extends TestCase
{
	public function testStateMachine()
	{
		$this->assertSame('off', EmpointageRules::stateAfter(null));
		$this->assertSame('working', EmpointageRules::stateAfter('in'));
		$this->assertSame('break', EmpointageRules::stateAfter('break_start'));
		$this->assertSame('working', EmpointageRules::stateAfter('break_end'));
		$this->assertSame('off', EmpointageRules::stateAfter('out'));

		$this->assertSame(array('in'), EmpointageRules::allowedTypes('off'));
		$this->assertSame(array('break_start', 'out'), EmpointageRules::allowedTypes('working'));
		$this->assertSame(array('break_end', 'out'), EmpointageRules::allowedTypes('break'));
	}

	public function testInvalidSequencesAreRefused()
	{
		// No departure without arrival, no break outside work, no double arrival.
		$this->assertFalse(EmpointageRules::isAllowed('off', 'out'));
		$this->assertFalse(EmpointageRules::isAllowed('off', 'break_start'));
		$this->assertFalse(EmpointageRules::isAllowed('off', 'break_end'));
		$this->assertFalse(EmpointageRules::isAllowed('working', 'in'));
		$this->assertFalse(EmpointageRules::isAllowed('working', 'break_end'));
		$this->assertFalse(EmpointageRules::isAllowed('break', 'break_start'));
		$this->assertFalse(EmpointageRules::isAllowed('break', 'in'));
		$this->assertFalse(EmpointageRules::isAllowed('off', 'bogus'));
		$this->assertTrue(EmpointageRules::isAllowed('break', 'out'));
	}

	public function testCurrentStateIsTheStateAfterTheLastPunch()
	{
		$this->assertSame('working', EmpointageRules::currentState('in'));
		$this->assertSame('break', EmpointageRules::currentState('break_start'));
		$this->assertSame('off', EmpointageRules::currentState(null));
	}

	public function testForgottenDepartureNeverForcesAFalseDeparture()
	{
		// Arrival 08/12 14:00, departure forgotten, back 09/12 05:30 (15 h 30 later).
		$in = EmpointageRules::localToTimestamp('2026-12-08', '14:00');
		$back = EmpointageRules::localToTimestamp('2026-12-09', '05:30');
		$this->assertSame(array('in', 'break_start', 'out'), EmpointageRules::allowedNow('in', $in, $back));
		// Same day: no new arrival offered.
		$this->assertSame(array('break_start', 'out'), EmpointageRules::allowedNow('in', $in, $in + 3600));
		// A 24-hour shift can still end with a departure.
		$this->assertContains('out', EmpointageRules::allowedNow('in', $in, $in + 24 * 3600));
		// Forgotten break end the day before.
		$this->assertSame(array('in', 'break_end', 'out'), EmpointageRules::allowedNow('break_start', $in, $back));
		$this->assertSame(array('in'), EmpointageRules::allowedNow(null, null, $back));
		$this->assertSame(array('in'), EmpointageRules::allowedNow('out', $in, $back));
	}

	public function testViewAndCorrectRights()
	{
		$subs = array(5, 6);
		$this->assertTrue(EmpointageRules::canView(3, 3, false, false, array()));
		$this->assertFalse(EmpointageRules::canView(3, 5, false, false, $subs));
		$this->assertTrue(EmpointageRules::canView(3, 5, true, false, $subs));
		$this->assertFalse(EmpointageRules::canView(3, 9, true, false, $subs));
		$this->assertTrue(EmpointageRules::canView(3, 9, false, true, array()));
		$this->assertFalse(EmpointageRules::canView(3, 0, false, true, array()));

		$this->assertTrue(EmpointageRules::canCorrect(3, 5, true, false, $subs));
		$this->assertFalse(EmpointageRules::canCorrect(3, 5, false, false, $subs));
		$this->assertFalse(EmpointageRules::canCorrect(3, 9, true, false, $subs));
		$this->assertTrue(EmpointageRules::canCorrect(3, 9, true, true, array()));
		// Nobody corrects his own records, not even with every right.
		$this->assertFalse(EmpointageRules::canCorrect(3, 3, true, true, array(3)));
		$this->assertTrue(EmpointageRules::canCorrect(3, 5, true, false, array('5')));
	}

	public function testReason()
	{
		$this->assertFalse(EmpointageRules::isValidReason(''));
		$this->assertFalse(EmpointageRules::isValidReason('  a '));
		$this->assertFalse(EmpointageRules::isValidReason(null));
		$this->assertTrue(EmpointageRules::isValidReason('Oubli'));
		$this->assertTrue(EmpointageRules::isValidReason('été'));
	}

	public function testRetentionNeverBelowFiveYears()
	{
		$this->assertSame(5, EmpointageRules::retentionYears(''));
		$this->assertSame(5, EmpointageRules::retentionYears('2'));
		$this->assertSame(5, EmpointageRules::retentionYears(-3));
		$this->assertSame(7, EmpointageRules::retentionYears('7'));

		$now = EmpointageRules::localToTimestamp('2032-03-15', '10:00');
		$cut = EmpointageRules::retentionCutoff(2, $now);
		$this->assertSame('2027-03-15 00:00', EmpointageRules::localFormat($cut, 'Y-m-d H:i'));
	}

	public function testLocalTimeAndDst()
	{
		// Winter: UTC+1, summer: UTC+2.
		$this->assertSame('2026-01-15 07:00:00', EmpointageRules::toDbUtc(EmpointageRules::localToTimestamp('2026-01-15', '08:00')));
		$this->assertSame('2026-07-15 06:00:00', EmpointageRules::toDbUtc(EmpointageRules::localToTimestamp('2026-07-15', '08:00')));
		// 29/03/2026 02:30 does not exist in Brussels.
		$this->assertNull(EmpointageRules::localToTimestamp('2026-03-29', '02:30'));
		$this->assertNotNull(EmpointageRules::localToTimestamp('2026-03-29', '03:30'));
		// Bad input.
		$this->assertNull(EmpointageRules::localToTimestamp('2026-02-30', '08:00'));
		$this->assertNull(EmpointageRules::localToTimestamp('2026-01-15', '24:00'));
		$this->assertNull(EmpointageRules::localToTimestamp('15/01/2026', '08:00'));
		$this->assertNull(EmpointageRules::localToTimestamp('2026-01-15', "08:00' OR 1=1"));

		$ts = EmpointageRules::fromDbUtc('2026-07-15 06:00:00');
		$this->assertSame('2026-07-15 08:00', EmpointageRules::localFormat($ts, 'Y-m-d H:i'));
		$this->assertNull(EmpointageRules::fromDbUtc('garbage'));
	}

	public function testMonths()
	{
		$this->assertTrue(EmpointageRules::isValidMonth('2026-12'));
		$this->assertFalse(EmpointageRules::isValidMonth('2026-13'));
		$this->assertFalse(EmpointageRules::isValidMonth('2026-1'));
		$this->assertFalse(EmpointageRules::isValidMonth(array()));
		$this->assertSame('2027-01', EmpointageRules::shiftMonth('2026-12', 1));
		$this->assertSame('2026-02', EmpointageRules::shiftMonth('2026-03', -1));

		list($a, $b) = EmpointageRules::monthBounds('2026-03');
		$this->assertSame('2026-03-01 00:00', EmpointageRules::localFormat($a, 'Y-m-d H:i'));
		$this->assertSame('2026-04-01 00:00', EmpointageRules::localFormat($b, 'Y-m-d H:i'));
		// March 2026 has a 23-hour day.
		$this->assertSame(31 * 86400 - 3600, $b - $a);

		// December 2026: 1st is a Tuesday, 31st a Thursday.
		list($from, $to) = EmpointageRules::loadRange('2026-12');
		$this->assertSame('2026-11-29', EmpointageRules::localFormat($from, 'Y-m-d'));
		$this->assertSame('2027-01-05', EmpointageRules::localFormat($to, 'Y-m-d'));
	}

	public function testDuration()
	{
		$this->assertSame('0:00', EmpointageRules::formatDuration(0));
		$this->assertSame('7:36', EmpointageRules::formatDuration(7 * 3600 + 36 * 60 + 59));
		$this->assertSame('38:00', EmpointageRules::formatDuration(38 * 3600));
		$this->assertSame('-1:30', EmpointageRules::formatDuration(-5400));
	}
}
