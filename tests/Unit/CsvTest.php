<?php
/* Copyright (C) 2026 E-dem SRL <support@e-dem.com>
 * GPL v3 or later.
 */

use PHPUnit\Framework\TestCase;

class CsvTest extends TestCase
{
	public function testBuild()
	{
		$csv = EmpointageCsv::build(array(array('A', 'B'), array('x;y', 'say "hi"')));
		$this->assertSame("\xEF\xBB\xBFA;B\r\n\"x;y\";\"say \"\"hi\"\"\"\r\n", $csv);
	}

	public function testFormulaInjectionIsNeutralised()
	{
		$this->assertSame("'=HYPERLINK(1)", EmpointageCsv::cell('=HYPERLINK(1)'));
		$this->assertSame("'+1+2", EmpointageCsv::cell('+1+2'));
		$this->assertSame("'@SUM(A1)", EmpointageCsv::cell('@SUM(A1)'));
		$this->assertSame("'-2+3", EmpointageCsv::cell('-2+3'));
		// Plain numbers and durations stay as they are.
		$this->assertSame('-1:30', EmpointageCsv::cell('-1:30'));
		$this->assertSame('8:06', EmpointageCsv::cell('8:06'));
		$this->assertSame('line one line two', EmpointageCsv::cell("line one\nline two"));
		// Leading blanks do not hide a formula.
		$this->assertSame("' =1+1", EmpointageCsv::cell(' =1+1'));
		$this->assertStringStartsWith("'", EmpointageCsv::cell("\u{00A0}=1+1"));
	}
}
