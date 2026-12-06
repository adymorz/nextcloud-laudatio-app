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
use OCP\IDBConnection;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class AddressExportServiceTest extends TestCase {
	private const HEADER = "\u{FEFF}\"First name\";\"Last name\";Street;\"House number\";\"Postal code\";City;Country\r\n";

	private PersonService&MockObject $persons;
	private AuditService&MockObject $audit;
	private AddressExportService $service;

	#[\Override]
	protected function setUp(): void {
		$this->persons = $this->createMock(PersonService::class);
		$this->audit = $this->createMock(AuditService::class);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));
		$this->service = new AddressExportService($this->persons, $this->audit, $this->createMock(IDBConnection::class), $l10n);
	}

	public function testExportsNamesAndAddressesInTheOrderOfTheIds(): void {
		$anna = $this->person(12, 'Anna', 'Muster');
		$anna->setStreet('Bahnhofstrasse');
		$anna->setStreetNumber('12a');
		$anna->setPostalCode('8001');
		$anna->setCity('Zürich');
		$beat = $this->person(13, 'Beat', 'Beispiel; "Junior"');
		$beat->setStreet("c/o Muster\nPostfach");
		$beat->setCountry('Schweiz');
		$this->persons->expects($this->once())->method('findAll')->with([13, 12, 99])->willReturn([$anna, $beat]);

		$this->assertSame(
			self::HEADER
			. "Beat;\"Beispiel; \"\"Junior\"\"\";\"c/o Muster\nPostfach\";;;;Schweiz\r\n"
			. "Anna;Muster;Bahnhofstrasse;12a;8001;Zürich;\r\n",
			$this->service->export('manager', [13, 12, 99, 12]),
		);
	}

	public function testValuesThatLookLikeFormulasAreEscaped(): void {
		$person = $this->person(12, '=1+1', '-Muster');
		$person->setStreet('@home');
		$person->setCity('+41');
		$person->setCountry('=HYPERLINK("https://example.com")');
		$this->persons->method('findAll')->willReturn([$person]);

		$this->assertSame(
			self::HEADER . "'=1+1;'-Muster;'@home;;;'+41;\"'=HYPERLINK(\"\"https://example.com\"\")\"\r\n",
			$this->service->export('manager', [12]),
		);
	}

	public function testEveryExportedPersonIsAudited(): void {
		$this->persons->method('findAll')->willReturn([$this->person(12, 'Anna', 'Muster'), $this->person(13, 'Beat', 'Beispiel')]);
		$calls = [];
		$this->audit->expects($this->exactly(2))->method('log')->willReturnCallback(
			static function (?string $actor, string $action, string $entityType, int $entityId, array $fields) use (&$calls): void {
				$calls[] = [$actor, $action, $entityType, $entityId, $fields];
			},
		);

		$this->service->export('manager', [13, 12, 99]);

		$fields = ['first_name', 'last_name', 'street', 'street_number', 'postal_code', 'city', 'country'];
		$this->assertSame([
			['manager', 'export', 'person', 13, $fields],
			['manager', 'export', 'person', 12, $fields],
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
		$this->expectException(ValidationException::class);
		$this->expectExceptionMessage($message);
		$this->service->export('manager', $ids);
	}

	private function person(int $id, string $firstName, string $lastName): Person {
		$person = new Person();
		$person->setId($id);
		$person->setFirstName($firstName);
		$person->setLastName($lastName);
		return $person;
	}
}
