<?php
/* Copyright (C) 2026 E-dem SRL <support@e-dem.com>
 * GPL v3 or later.
 */

use PHPUnit\Framework\TestCase;

class LangFilesTest extends TestCase
{
	/**
	 * @param string $lang Language dir
	 * @return array<string,string>
	 */
	private function keys($lang)
	{
		$keys = array();
		foreach (file(EMPOINTAGE_MODULE_DIR . '/langs/' . $lang . '/empointage.lang') as $line) {
			if (preg_match('/^([A-Za-z0-9_]+)\s*=\s*(.*)$/', $line, $m)) {
				$this->assertArrayNotHasKey($m[1], $keys, $lang . ': duplicate ' . $m[1]);
				$keys[$m[1]] = $m[2];
			}
		}
		return $keys;
	}

	public function testSameKeysInEveryLanguage()
	{
		$fr = $this->keys('fr_FR');
		foreach (array('en_US', 'nl_NL') as $lang) {
			$other = $this->keys($lang);
			$this->assertSame(array(), array_diff(array_keys($fr), array_keys($other)), 'missing in ' . $lang);
			$this->assertSame(array(), array_diff(array_keys($other), array_keys($fr)), 'extra in ' . $lang);
			foreach ($fr as $k => $v) {
				$this->assertSame(substr_count($v, '%s'), substr_count($other[$k], '%s'), $lang . ' placeholders of ' . $k);
			}
		}
	}

	public function testEveryKeyUsedInTheCodeExists()
	{
		$fr = $this->keys('fr_FR');
		$used = array();
		$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(EMPOINTAGE_MODULE_DIR));
		foreach ($it as $f) {
			$path = $f->getPathname();
			if (substr($path, -4) !== '.php' || preg_match('#/(vendor|tests|build)/#', $path)) {
				continue;
			}
			preg_match_all("/'(Empointage[A-Za-z]+)'/", file_get_contents($path), $m);
			$used = array_merge($used, $m[1]);
		}
		// Keys built from a prefix and a value.
		$prefixes = array(
			'EmpointageType_' => array_merge(EmpointageRules::TYPES, array('unknown')),
			'EmpointageState_' => array('off', 'working', 'break'),
			'EmpointageStatus_' => array('active', 'cancelled', 'replaced'),
			'EmpointageSource_' => EmpointageRules::SOURCES,
			'EmpointageCorrection_' => EmpointageRules::CORRECTIONS,
			'EmpointageAlert_' => EmpointageTimesheet::ALERTS,
		);
		foreach ($prefixes as $prefix => $values) {
			foreach ($values as $v) {
				$used[] = $prefix . $v;
			}
		}
		$missing = array_diff(array_unique($used), array_keys($fr), array('EmpointageMigrations', 'EmpointageJournal', 'EmpointageRules'));
		$this->assertSame(array(), array_values($missing));
	}
}
