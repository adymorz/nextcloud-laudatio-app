<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Adrian Dymorz <dev@adrian.dymorz.ch>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Laudatio\Tests\Unit\Service;

use OCA\Laudatio\Service\XlsxWriter;
use PHPUnit\Framework\TestCase;

final class XlsxWriterTest extends TestCase {
	use ReadsXlsx;

	private XlsxWriter $writer;

	#[\Override]
	protected function setUp(): void {
		$this->writer = new XlsxWriter();
	}

	public function testWritesAWorkbookWithOneSheet(): void {
		$files = self::unzip($this->writer->write('Addresses', [['Name'], ['Anna']]));

		$this->assertSame([
			'[Content_Types].xml',
			'_rels/.rels',
			'xl/workbook.xml',
			'xl/_rels/workbook.xml.rels',
			'xl/styles.xml',
			'xl/worksheets/sheet1.xml',
		], array_keys($files));
		foreach ($files as $name => $content) {
			$this->assertNotFalse(simplexml_load_string($content), "$name is not well-formed");
		}
		$this->assertStringContainsString('<sheet name="Addresses" sheetId="1" r:id="rId1"/>', $files['xl/workbook.xml']);
		$this->assertStringContainsString('state="frozen"', $files['xl/worksheets/sheet1.xml']);
	}

	public function testKeepsEveryValueAsText(): void {
		$values = ['01067', '12-14', '1/2', '=1+1', '+41', '@home', 'Tom & "Jerry" <Ltd>', "c/o Muster\nPostfach", ' spaced '];
		$bytes = $this->writer->write('Sheet', [['Header'], ...array_map(static fn (string $value): array => [$value], $values)]);

		$this->assertSame([['Header'], ...array_map(static fn (string $value): array => [$value], $values)], self::cells($bytes));
		$sheet = self::unzip($bytes)['xl/worksheets/sheet1.xml'];
		$this->assertStringNotContainsString('<f>', $sheet);
		// The header is bold text (format 2), the other cells text (format 1)
		$this->assertSame(1, substr_count($sheet, 's="2" t="inlineStr"'));
		$this->assertSame(count($values), substr_count($sheet, 's="1" t="inlineStr"'));
		$this->assertStringContainsString('<xf numFmtId="49" fontId="1" ', self::unzip($bytes)['xl/styles.xml']);
		$this->assertStringContainsString('<font><b/>', self::unzip($bytes)['xl/styles.xml']);
	}

	public function testLeavesEmptyCellsOutAndKeepsTheColumns(): void {
		$bytes = $this->writer->write('Sheet', [['A', 'B', 'C'], ['', 'b', ''], ['a', '', 'c']]);
		$this->assertSame([['A', 'B', 'C'], ['', 'b', ''], ['a', '', 'c']], self::cells($bytes));
		$this->assertStringContainsString('<row r="2"><c r="B2" ', self::unzip($bytes)['xl/worksheets/sheet1.xml']);
	}

	public function testColumnsAfterZ(): void {
		$header = array_map(static fn (int $i): string => "H$i", range(1, 28));
		$bytes = $this->writer->write('Sheet', [$header]);
		$this->assertSame([$header], self::cells($bytes));
		$this->assertStringContainsString('<c r="AB1"', self::unzip($bytes)['xl/worksheets/sheet1.xml']);
	}

	public function testExcelDoesNotFlagNumbersStoredAsText(): void {
		$xml = self::unzip($this->writer->write('Sheet', [['A', 'B', 'C', 'D', 'E', 'F', 'G'], ['01067', '', '', '', '', '', '7']]))['xl/worksheets/sheet1.xml'];
		$sheet = new \SimpleXMLElement($xml);
		// The whole columns, also for values typed later
		$this->assertSame('A1:G1048576', (string)$sheet->ignoredErrors->ignoredError['sqref']);
		$this->assertSame('1', (string)$sheet->ignoredErrors->ignoredError['numberStoredAsText']);
		// The schema of the worksheet wants it after the cell data
		$this->assertStringContainsString('</sheetData><ignoredErrors>', $xml);

		$this->assertStringNotContainsString('ignoredErrors', self::unzip($this->writer->write('Sheet', []))['xl/worksheets/sheet1.xml']);
	}

	public function testRemovesWhatXmlDoesNotAllow(): void {
		$bytes = $this->writer->write('Sheet', [['A' . "\x01" . 'B' . "\x1F" . 'C', "broken \xFF utf-8"]]);
		$this->assertSame([['ABC', "broken \u{FFFD} utf-8"]], self::cells($bytes));
	}

	public function testSheetNameFollowsTheRulesOfExcel(): void {
		$workbook = self::unzip($this->writer->write("Addresses [2024/25]: the 'long' & final list", [['A']]))['xl/workbook.xml'];
		// 31 characters end with an apostrophe, which is not allowed at the end
		$this->assertStringContainsString('<sheet name="Addresses  2024 25   the &apos;long" ', $workbook);

		$workbook = self::unzip($this->writer->write('[]', [['A']]))['xl/workbook.xml'];
		$this->assertStringContainsString('<sheet name="Sheet1" ', $workbook);
	}

	public function testOutputIsDeterministic(): void {
		$rows = [['Name'], ['Anna']];
		$this->assertSame($this->writer->write('Sheet', $rows), $this->writer->write('Sheet', $rows));
	}
}
