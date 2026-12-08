<?php
/* Copyright (C) 2026 E-dem SRL <support@e-dem.com>
 * GPL v3 or later.
 */

use PHPUnit\Framework\TestCase;

class TimesheetTest extends TestCase
{
	/** @var int */
	private $id = 0;

	/**
	 * @param string $date Y-m-d
	 * @param string $time H:i
	 * @param string $type Type
	 * @param bool   $active Active
	 * @return array<string,mixed>
	 */
	private function p($date, $time, $type, $active = true)
	{
		$ts = EmpointageRules::localToTimestamp($date, $time);
		$this->assertNotNull($ts, $date . ' ' . $time);
		return array('id' => ++$this->id, 'type' => $type, 'ts' => $ts, 'active' => $active);
	}

	/** Far in the future: nothing is "in progress" */
	private function later()
	{
		return EmpointageRules::localToTimestamp('2030-01-01', '00:00');
	}

	public function testNormalDayWithBreak()
	{
		$s = EmpointageTimesheet::compute(array(
			$this->p('2026-12-07', '08:00', 'in'),
			$this->p('2026-12-07', '12:00', 'break_start'),
			$this->p('2026-12-07', '12:30', 'break_end'),
			$this->p('2026-12-07', '16:36', 'out'),
		), $this->later());
		$d = $s['days']['2026-12-07'];
		$this->assertSame(8 * 3600 + 6 * 60, $d['worked']);
		$this->assertSame(1800, $d['break']);
		$this->assertSame(array(), $d['alerts']);
		$this->assertSame(8 * 3600 + 6 * 60, $s['total']);
		$this->assertSame(array('2026-W50' => 8 * 3600 + 6 * 60), $s['weeks']);
	}

	public function testOrderOfInputDoesNotMatterAndCancelledPunchesAreIgnored()
	{
		$s = EmpointageTimesheet::compute(array(
			$this->p('2026-12-07', '17:00', 'out'),
			$this->p('2026-12-07', '18:00', 'out', false),
			$this->p('2026-12-07', '09:00', 'in'),
			$this->p('2026-12-07', '07:00', 'in', false),
		), $this->later());
		$this->assertSame(8 * 3600, $s['days']['2026-12-07']['worked']);
		$this->assertSame(array(), $s['days']['2026-12-07']['alerts']);
	}

	public function testNightShiftBelongsToTheDayOfArrival()
	{
		$s = EmpointageTimesheet::compute(array(
			$this->p('2026-12-07', '22:00', 'in'),
			$this->p('2026-12-08', '01:00', 'break_start'),
			$this->p('2026-12-08', '01:20', 'break_end'),
			$this->p('2026-12-08', '06:00', 'out'),
		), $this->later());
		$this->assertArrayHasKey('2026-12-07', $s['days']);
		$this->assertArrayNotHasKey('2026-12-08', $s['days']);
		$this->assertSame(8 * 3600 - 1200, $s['days']['2026-12-07']['worked']);
	}

	public function testAutumnDstNightCountsTheExtraHour()
	{
		// 25/10/2026 at 03:00 CEST the clock goes back to 02:00 CET.
		$s = EmpointageTimesheet::compute(array(
			$this->p('2026-10-24', '22:00', 'in'),
			$this->p('2026-10-25', '06:00', 'out'),
		), $this->later());
		$this->assertSame(9 * 3600, $s['days']['2026-10-24']['worked']);
	}

	public function testSpringDstNightLosesAnHour()
	{
		// 29/03/2026 at 02:00 CET the clock goes to 03:00 CEST.
		$s = EmpointageTimesheet::compute(array(
			$this->p('2026-03-28', '22:00', 'in'),
			$this->p('2026-03-29', '06:00', 'out'),
		), $this->later());
		$this->assertSame(7 * 3600, $s['days']['2026-03-28']['worked']);
	}

	public function testForgottenDepartureAndOpenBreak()
	{
		$s = EmpointageTimesheet::compute(array(
			$this->p('2026-12-07', '08:00', 'in'),
			$this->p('2026-12-07', '12:00', 'break_start'),
			$this->p('2026-12-08', '08:00', 'in'),
			$this->p('2026-12-08', '16:00', 'out'),
		), $this->later());
		$d7 = $s['days']['2026-12-07'];
		$this->assertContains('missing_out', $d7['alerts']);
		$this->assertContains('break_open', $d7['alerts']);
		// Only what is known: 08:00 to the start of the break.
		$this->assertSame(4 * 3600, $d7['worked']);
		$this->assertSame('missing_out', $d7['periods'][0]['status']);
		$this->assertSame(8 * 3600, $s['days']['2026-12-08']['worked']);
		$this->assertSame(array(), $s['days']['2026-12-08']['alerts']);
	}

	public function testDayInProgressIsCountedUpToItsLastPunch()
	{
		$p = array(
			$this->p('2026-12-08', '08:00', 'in'),
			$this->p('2026-12-08', '10:00', 'break_start'),
		);
		$at11 = EmpointageTimesheet::compute($p, EmpointageRules::localToTimestamp('2026-12-08', '11:00'));
		$at23 = EmpointageTimesheet::compute($p, EmpointageRules::localToTimestamp('2026-12-08', '23:00'));
		$d = $at11['days']['2026-12-08'];
		$this->assertSame(2 * 3600, $d['worked']);
		$this->assertSame('ongoing', $d['periods'][0]['status']);
		$this->assertTrue($d['periods'][0]['onBreak']);
		$this->assertSame(array(), $d['alerts']);
		// The figures of a day do not depend on when they are looked at.
		$this->assertSame(2 * 3600, $at23['days']['2026-12-08']['worked']);
		$this->assertSame(array(), $at23['days']['2026-12-08']['alerts']);
	}

	public function testForgottenEveningDoesNotInflateTheDay()
	{
		$p = array(
			$this->p('2026-12-08', '08:00', 'in'),
			$this->p('2026-12-08', '12:00', 'break_start'),
			$this->p('2026-12-08', '12:30', 'break_end'),
		);
		$evening = EmpointageTimesheet::compute($p, EmpointageRules::localToTimestamp('2026-12-08', '23:00'));
		$next = EmpointageTimesheet::compute($p, EmpointageRules::localToTimestamp('2026-12-09', '10:00'));
		$this->assertSame(4 * 3600, $evening['days']['2026-12-08']['worked']);
		$this->assertNotContains('over_11h', $evening['days']['2026-12-08']['alerts']);
		$this->assertSame(4 * 3600, $next['days']['2026-12-08']['worked']);
		$this->assertContains('missing_out', $next['days']['2026-12-08']['alerts']);
	}

	public function testNightAcrossTwoMonthsStaysWithItsArrival()
	{
		$in = $this->p('2026-11-30', '22:00', 'in');
		$out = $this->p('2026-12-01', '06:00', 'out');
		$next = $this->p('2026-12-01', '22:00', 'in');
		$s = EmpointageTimesheet::compute(array($in, $out, $next), $this->later());
		$this->assertSame('2026-11-30', $s['punchDay'][$out['id']]);
		$this->assertSame('2026-12-01', $s['punchDay'][$next['id']]);
		$nov = EmpointageTimesheet::forMonth($s, '2026-11');
		$this->assertSame(8 * 3600, $nov['total']);
	}

	public function testLeavingDuringBreakEndsTheBreak()
	{
		$s = EmpointageTimesheet::compute(array(
			$this->p('2026-12-07', '08:00', 'in'),
			$this->p('2026-12-07', '12:00', 'break_start'),
			$this->p('2026-12-07', '13:00', 'out'),
		), $this->later());
		$this->assertSame(4 * 3600, $s['days']['2026-12-07']['worked']);
		$this->assertSame(array(), $s['days']['2026-12-07']['alerts']);
	}

	public function testInvalidSequencesRaiseAnAlert()
	{
		$s = EmpointageTimesheet::compute(array(
			$this->p('2026-12-07', '08:00', 'out'),
			$this->p('2026-12-07', '09:00', 'break_end'),
			$this->p('2026-12-07', '10:00', 'in'),
			$this->p('2026-12-07', '11:00', 'break_end'),
			$this->p('2026-12-07', '12:00', 'break_start'),
			$this->p('2026-12-07', '12:10', 'break_start'),
			$this->p('2026-12-07', '12:30', 'break_end'),
			$this->p('2026-12-07', '15:00', 'out'),
		), $this->later());
		$d = $s['days']['2026-12-07'];
		$this->assertSame(array('sequence'), $d['alerts']);
		$this->assertSame(5 * 3600 - 1800, $d['worked']);
	}

	public function testOver11HoursAndShortRest()
	{
		$s = EmpointageTimesheet::compute(array(
			$this->p('2026-12-07', '07:00', 'in'),
			$this->p('2026-12-07', '19:00', 'out'),
			$this->p('2026-12-08', '05:00', 'in'),
			$this->p('2026-12-08', '09:00', 'out'),
			$this->p('2026-12-09', '09:00', 'in'),
			$this->p('2026-12-09', '12:00', 'out'),
		), $this->later());
		$this->assertSame(array('over_11h'), $s['days']['2026-12-07']['alerts']);
		$this->assertSame(array('short_rest'), $s['days']['2026-12-08']['alerts']);
		$this->assertSame(array(), $s['days']['2026-12-09']['alerts']);
		$this->assertSame(2, EmpointageTimesheet::countAlerts($s));
	}

	public function testTwoPeriodsSameDayNoRestAlert()
	{
		$s = EmpointageTimesheet::compute(array(
			$this->p('2026-12-07', '08:00', 'in'),
			$this->p('2026-12-07', '12:00', 'out'),
			$this->p('2026-12-07', '13:00', 'in'),
			$this->p('2026-12-07', '17:00', 'out'),
		), $this->later());
		$d = $s['days']['2026-12-07'];
		$this->assertCount(2, $d['periods']);
		$this->assertSame(8 * 3600, $d['worked']);
		$this->assertSame(array(), $d['alerts']);
	}

	public function testWeeksAndMonthFilter()
	{
		// Week 2026-W53 runs from Monday 28/12/2026 to Sunday 03/01/2027.
		$s = EmpointageTimesheet::compute(array(
			$this->p('2026-12-31', '08:00', 'in'),
			$this->p('2026-12-31', '12:00', 'out'),
			$this->p('2027-01-02', '08:00', 'in'),
			$this->p('2027-01-02', '10:00', 'out'),
			$this->p('2026-11-30', '08:00', 'in'),
			$this->p('2026-11-30', '09:00', 'out'),
		), $this->later());
		$this->assertSame(6 * 3600, $s['weeks']['2026-W53']);
		$m = EmpointageTimesheet::forMonth($s, '2026-12');
		$this->assertSame(array('2026-12-31'), array_keys($m['days']));
		$this->assertSame(4 * 3600, $m['total']);
		// The week total stays whole.
		$this->assertSame(6 * 3600, $m['weeks']['2026-W53']);
	}

	public function testEmptyAndUnknownTypes()
	{
		$s = EmpointageTimesheet::compute(array(array('type' => 'bogus', 'ts' => 1)), $this->later());
		$this->assertSame(array(), $s['days']);
		$this->assertSame(0, $s['total']);
	}
}
