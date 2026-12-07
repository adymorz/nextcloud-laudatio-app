<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Adrian Dymorz <dev@adrian.dymorz.ch>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Laudatio\Service;

/**
 * Writes a minimal Excel workbook (XLSX, Office Open XML) with one sheet.
 *
 * Every cell is an inline string formatted as text, so spreadsheets keep
 * values like "01067" or "12-14" as they are instead of turning them into
 * numbers or dates, and never run them as formulas. The first row is the
 * header: bold and frozen. The ZIP container is written here as well, so
 * no PHP extension beyond zlib is needed.
 */
class XlsxWriter {
	private const MIN_WIDTH = 10;
	private const MAX_WIDTH = 50;
	/** Rows of a sheet in Excel */
	private const MAX_ROWS = 1048576;
	/** Index of the cell formats in styles.xml */
	private const STYLE_TEXT = 1;
	private const STYLE_HEADER = 2;
	/** 1980-01-01 00:00 in MS-DOS format, the earliest date a ZIP entry can have */
	private const DOS_DATE = 0x21;
	private const DOS_TIME = 0;

	/**
	 * @param string $sheetName shortened to the 31 characters Excel allows
	 * @param list<list<string>> $rows the first row is the header
	 * @return string the file
	 */
	public function write(string $sheetName, array $rows): string {
		return $this->zip([
			'[Content_Types].xml' => $this->contentTypes(),
			'_rels/.rels' => $this->rootRelationships(),
			'xl/workbook.xml' => $this->workbook($sheetName),
			'xl/_rels/workbook.xml.rels' => $this->workbookRelationships(),
			'xl/styles.xml' => $this->styles(),
			'xl/worksheets/sheet1.xml' => $this->sheet($rows),
		]);
	}

	private function contentTypes(): string {
		return $this->xml('<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
			. '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
			. '<Default Extension="xml" ContentType="application/xml"/>'
			. '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
			. '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
			. '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
			. '</Types>');
	}

	private function rootRelationships(): string {
		return $this->xml('<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			. '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
			. '</Relationships>');
	}

	private function workbook(string $sheetName): string {
		return $this->xml('<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
			. '<sheets><sheet name="' . $this->escape($this->sheetName($sheetName)) . '" sheetId="1" r:id="rId1"/></sheets>'
			. '</workbook>');
	}

	private function workbookRelationships(): string {
		return $this->xml('<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			. '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
			. '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
			. '</Relationships>');
	}

	/**
	 * Cell formats: 0 the default, 1 text (format 49, "@"), 2 bold text.
	 */
	private function styles(): string {
		return $this->xml('<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
			. '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
			. '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
			. '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
			. '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
			. '<cellXfs count="3">'
			. '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
			. '<xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
			. '<xf numFmtId="49" fontId="1" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1"/>'
			. '</cellXfs>'
			. '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
			. '</styleSheet>');
	}

	/**
	 * @param list<list<string>> $rows
	 */
	private function sheet(array $rows): string {
		$widths = [];
		foreach ($rows as $row) {
			foreach ($row as $column => $value) {
				$widths[$column] = max($widths[$column] ?? self::MIN_WIDTH, min(self::MAX_WIDTH, mb_strlen($value) + 2));
			}
		}
		$cols = '';
		foreach ($widths as $column => $width) {
			// Empty cells are formatted as text too, so values typed later stay as they are
			$cols .= sprintf('<col min="%1$d" max="%1$d" width="%2$d" customWidth="1" style="%3$d"/>', $column + 1, $width, self::STYLE_TEXT);
		}

		$data = '';
		foreach ($rows as $index => $row) {
			$number = $index + 1;
			$style = $index === 0 ? self::STYLE_HEADER : self::STYLE_TEXT;
			$data .= '<row r="' . $number . '">';
			foreach ($row as $column => $value) {
				if ($value === '') {
					continue;
				}
				$data .= '<c r="' . $this->columnName($column) . $number . '" s="' . $style . '" t="inlineStr">'
					. '<is><t xml:space="preserve">' . $this->escape($value) . '</t></is></c>';
			}
			$data .= '</row>';
		}

		// Excel would mark every postal code or house number of digits as "Number
		// stored as text" and offer to convert it, which drops leading zeros
		$ignoredErrors = $widths === [] ? '' : sprintf(
			'<ignoredErrors><ignoredError sqref="A1:%s%d" numberStoredAsText="1"/></ignoredErrors>',
			$this->columnName(count($widths) - 1),
			self::MAX_ROWS,
		);

		return $this->xml('<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
			. '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
			. '<sheetFormatPr defaultRowHeight="15"/>'
			. ($cols === '' ? '' : '<cols>' . $cols . '</cols>')
			. '<sheetData>' . $data . '</sheetData>'
			. $ignoredErrors
			. '</worksheet>');
	}

	/**
	 * A, B, …, Z, AA, AB, … for the column with index 0, 1, …
	 */
	private function columnName(int $index): string {
		$name = '';
		for ($n = $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
			$name = chr(65 + ($n - 1) % 26) . $name;
		}
		return $name;
	}

	/**
	 * Excel allows 31 characters and none of []:*?/\ in a sheet name, which
	 * must not start or end with an apostrophe.
	 */
	private function sheetName(string $name): string {
		$name = str_replace(['[', ']', ':', '*', '?', '/', '\\'], ' ', $name);
		$name = trim(mb_substr(trim($name, " '"), 0, 31), " '");
		return $name === '' ? 'Sheet1' : $name;
	}

	/**
	 * Escapes text for XML and removes the control characters XML does not
	 * allow; invalid UTF-8 becomes the replacement character.
	 */
	private function escape(string $value): string {
		$escaped = htmlspecialchars($value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x{FFFE}\x{FFFF}]/u', '', $escaped) ?? '';
	}

	private function xml(string $body): string {
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n" . $body;
	}

	/**
	 * A ZIP archive with deflated entries, see the ZIP file format specification
	 * (APPNOTE.TXT) for the records.
	 *
	 * @param array<string, string> $files content by path, the paths in ASCII
	 */
	private function zip(array $files): string {
		$archive = '';
		$directory = '';
		foreach ($files as $path => $content) {
			$compressed = gzdeflate($content, 6);
			if ($compressed === false) {
				throw new \RuntimeException('Cannot compress ' . $path);
			}
			$crc = crc32($content);
			$offset = strlen($archive);
			// Local file header: version 2.0, no flags, deflate
			$archive .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 8, self::DOS_TIME, self::DOS_DATE, $crc, strlen($compressed), strlen($content), strlen($path), 0)
				. $path . $compressed;
			// Central directory entry pointing to it
			$directory .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 8, self::DOS_TIME, self::DOS_DATE, $crc, strlen($compressed), strlen($content), strlen($path), 0, 0, 0, 0, 0, $offset)
				. $path;
		}
		// End of central directory
		return $archive . $directory
			. pack('VvvvvVVv', 0x06054b50, 0, 0, count($files), count($files), strlen($directory), strlen($archive), 0);
	}
}
