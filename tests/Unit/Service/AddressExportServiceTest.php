<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Adrian Dymorz <dev@adrian.dymorz.ch>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Laudatio\Tests\Unit\Service;

use OCA\Laudatio\Db\Person;
use OCA\Laudatio\Exception\ValidationException;
use OCA\Laudatio\Service\AddressExportService;
use OCA\Laudatio\Service\AuditService;
use OCA\Laudatio\Service\PersonService;
use OCA\Laudatio\Service\XlsxWriter;
use OCP\IDBConnection;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class AddressExportServiceTest extends TestCase {
	use ReadsXlsx;

	private const HEADER = ['Vorname', 'Nachname', 'Straße', 'Hausnummer', 'PLZ', 'Ort', 'Land'];

	private PersonService&MockObject $persons;
	private AuditService&MockObject $audit;
	private AddressExportService $service;

	#[\Override]
	protected function setUp(): void {
		$this->persons = $this->createMock(PersonService::class);
		$this->audit = $this->createMock(AuditService::class);
		$german = [
			'First name' => 'Vorname',
			'Last name' => 'Nachname',
			'Street' => 'Straße',
			'House number' => 'Hausnummer',
			'Postal code' => 'PLZ',
			'City' => 'Ort',
			'Country' => 'Land',
			'Addresses' => 'Adressen',
		];
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($german[$text] ?? $text, $params));
		$this->service = new AddressExportService($this->persons, $this->audit, new XlsxWriter(), $this->createMock(IDBConnection::class), $l10n);
	}

	public function testExportsNamesAndAddressesInTheOrderOfTheIds(): void {
		$anna = $this->person(12, 'Anna', 'Muster');
		$anna->setStreet('Bahnhofstrasse');
		$anna->setStreetNumber('12-14');
		$anna->setPostalCode('01067');
		$anna->setCity('Dresden');
		$anna->setCountry('Deutschland');
		$beat = $this->person(13, 'Beat', '=Beispiel');
		$this->persons->expects($this->once())->method('findAll')->with([13, 12, 99])->willReturn([$anna, $beat]);

		$file = $this->service->export('manager', [13, 12, 99, 12], 'Letters');

		$this->assertSame([
			self::HEADER,
			['Beat', '=Beispiel', '', '', '', '', ''],
			['Anna', 'Muster', 'Bahnhofstrasse', '12-14', '01067', 'Dresden', 'Deutschland'],
		], self::cells($file));
		$this->assertStringContainsString('<sheet name="Adressen" ', self::unzip($file)['xl/workbook.xml']);
	}

	public function testTheExportAndEveryExportedPersonAreAudited(): void {
		$this->persons->method('findAll')->willReturn([$this->person(12, 'Anna', 'Muster'), $this->person(13, 'Beat', 'Beispiel')]);
		$calls = [];
		$this->audit->expects($this->exactly(2))->method('log')->willReturnCallback(
			static function (?string $actor, string $action, string $entityType, int $entityId, array $fields, ?string $reason) use (&$calls): void {
				$calls[] = [$actor, $action, $entityType, $entityId, $fields, $reason];
			},
		);
		$this->audit->expects($this->once())->method('logAddressExport')->willReturnCallback(
			static function (string $actor, int $count, array $fields, string $reason) use (&$calls): void {
				$calls[] = [$actor, 'whole export', $count, $fields, $reason];
			},
		);

		$this->service->export('manager', [13, 12, 99], '  Invitations to the annual meeting 
');

		$fields = ['first_name', 'last_name', 'street', 'street_number', 'postal_code', 'city', 'country'];
		$reason = 'Invitations to the annual meeting';
		// The entry for the whole export comes last, so it is the newest
		$this->assertSame([
			['manager', 'export', 'person', 13, $fields, $reason],
			['manager', 'export', 'person', 12, $fields, $reason],
			['manager', 'whole export', 2, $fields, $reason],
		], $calls);
	}

	/**
	 * @return array<string, array{array<array-key, mixed>, string}>
	 */
	public static function invalidIds(): array {
		return [
			'empty' => [[], 'at least one person'],
			'string' => [['12'], 'list of person IDs'],
			'zero' => [[0], 'list of person IDs'],
			'float' => [[1.5], 'list of person IDs'],
			'nested' => [[[1]], 'list of person IDs'],
		];
	}

	/**
	 * @param array<array-key, mixed> $ids
	 */
	#[DataProvider('invalidIds')]
	public function testRejectsInvalidIds(array $ids, string $message): void {
		$this->persons->expects($this->never())->method('findAll');
		$this->audit->expects($this->never())->method('log');
		$this->audit->expects($this->never())->method('logAddressExport');
		$this->expectException(ValidationException::class);
		$this->expectExceptionMessage($message);
		$this->service->export('manager', $ids, 'Letters');
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function invalidReasons(): array {
		return [
			'empty' => ['', 'Enter a reason'],
			'spaces' => [' 	
 ', 'Enter a reason'],
			'too long' => [str_repeat('ä', AddressExportService::MAX_REASON_LENGTH + 1), 'not be longer than 500 characters'],
		];
	}

	#[DataProvider('invalidReasons')]
	public function testRequiresAReason(string $reason, string $message): void {
		$this->persons->expects($this->never())->method('findAll');
		$this->audit->expects($this->never())->method('log');
		$this->audit->expects($this->never())->method('logAddressExport');
		$this->expectException(ValidationException::class);
		$this->expectExceptionMessage($message);
		$this->service->export('manager', [12], $reason);
	}

	public function testAcceptsAReasonOfTheMaximumLength(): void {
		$this->persons->method('findAll')->willReturn([$this->person(12, 'Anna', 'Muster')]);
		$reason = str_repeat('ä', AddressExportService::MAX_REASON_LENGTH);
		$this->audit->expects($this->once())->method('logAddressExport')->with('manager', 1, $this->anything(), $reason);
		$this->service->export('manager', [12], $reason);
	}

	private function person(int $id, string $firstName, string $lastName): Person {
		$person = new Person();
		$person->setId($id);
		$person->setFirstName($firstName);
		$person->setLastName($lastName);
		return $person;
	}
}
