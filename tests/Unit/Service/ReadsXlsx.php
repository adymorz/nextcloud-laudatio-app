<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Adrian Dymorz <dev@adrian.dymorz.ch>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Laudatio\Tests\Unit\Service;

use PHPUnit\Framework\Assert;

/**
 * Reads files of XlsxWriter back with ZipArchive and SimpleXML, independent
 * of the code that wrote them.
 */
trait ReadsXlsx {
	/**
	 * @return array<string, string> content by path, in the order of the archive
	 */
	private static function unzip(string $bytes): array {
		$path = tempnam(sys_get_temp_dir(), 'laudatio-xlsx');
		Assert::assertIsString($path);
		file_put_contents($path, $bytes);
		try {
			$zip = new \ZipArchive();
			Assert::assertTrue($zip->open($path, \ZipArchive::CHECKCONS), 'not a consistent ZIP archive');
			$files = [];
			for ($i = 0; $i < $zip->numFiles; $i++) {
				$name = $zip->getNameIndex($i);
				$content = $zip->getFromIndex($i);
				Assert::assertIsString($name);
				Assert::assertIsString($content, "cannot read $name, e.g. a wrong checksum");
				$files[$name] = $content;
			}
			$zip->close();
			return $files;
		} finally {
			unlink($path);
		}
	}

	/**
	 * @return list<list<string>> the cells of the first sheet, empty ones as '', all rows as wide as the widest
	 */
	private static function cells(string $bytes): array {
		$sheet = new \SimpleXMLElement(self::unzip($bytes)['xl/worksheets/sheet1.xml']);
		$rows = [];
		foreach ($sheet->sheetData->row as $row) {
			$values = [];
			foreach ($row->c as $cell) {
				$column = 0;
				foreach (str_split(preg_replace('/\d+$/', '', (string)$cell['r']) ?? '') as $letter) {
					$column = $column * 26 + ord($letter) - 64;
				}
				$values = array_pad($values, $column - 1, '');
				$values[] = (string)$cell->is->t;
			}
			$rows[] = $values;
		}
		$width = max(array_map('count', $rows) ?: [0]);
		return array_map(static fn (array $row): array => array_pad($row, $width, ''), $rows);
	}
}
