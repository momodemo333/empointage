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
 * \file    class/empointagecsv.class.php
 * \ingroup empointage
 * \brief   CSV writing (pure): semicolon separated, UTF-8 with BOM so that
 *          spreadsheet programs used in Belgium open it directly, and cells
 *          that a spreadsheet would run as a formula are neutralised.
 */
class EmpointageCsv
{
	/**
	 * @param array<int,array<int,mixed>> $rows Rows, the first one being the header
	 * @return string
	 */
	public static function build(array $rows)
	{
		$out = "\xEF\xBB\xBF";
		foreach ($rows as $row) {
			$cells = array();
			foreach ($row as $cell) {
				$cells[] = self::cell($cell);
			}
			$out .= implode(';', $cells) . "\r\n";
		}
		return $out;
	}

	/**
	 * @param mixed $value Cell value
	 * @return string
	 */
	public static function cell($value)
	{
		$value = str_replace(array("\r\n", "\r", "\n"), ' ', (string) $value);
		// Formula injection: =, +, -, @, tab or CR at the start of a cell,
		// also after leading blanks (no-break space, BOM).
		$start = (string) preg_replace('/^[\s\x{00A0}\x{FEFF}]+/u', '', $value);
		if ($start !== '' && strpbrk($start[0], "=+-@\t") !== false && !preg_match('/^-?\d+([.,:]\d+)?$/', $value)) {
			$value = "'" . $value;
		}
		if (strpbrk($value, ';"') !== false || $value !== trim($value)) {
			$value = '"' . str_replace('"', '""', $value) . '"';
		}
		return $value;
	}
}
