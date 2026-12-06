<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Adrian Dymorz <dev@adrian.dymorz.ch>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Laudatio\Service;

use OCA\Laudatio\Db\AuditEntry;
use OCA\Laudatio\Db\Person;
use OCA\Laudatio\Exception\ValidationException;
use OCP\AppFramework\Db\TTransactional;
use OCP\IDBConnection;
use OCP\IL10N;

/**
 * Exports names and postal addresses of selected persons as a CSV file for
 * spreadsheets and mail merge: separated by semicolons and starting with a
 * byte order mark, so Excel with German or Swiss settings opens it directly.
 * Each exported person is written to the audit log.
 */
class AddressExportService {
	use TTransactional;

	/** Database names of the exported fields, recorded in the audit log */
	private const FIELDS = ['first_name', 'last_name', 'street', 'street_number', 'postal_code', 'city', 'country'];

	public function __construct(
		private PersonService $persons,
		private AuditService $audit,
		private IDBConnection $db,
		private IL10N $l10n,
	) {
	}

	/**
	 * @param array<array-key, mixed> $personIds person IDs as sent by the client, validated here;
	 *                                           the rows follow their order, unknown IDs are left out
	 * @return string the CSV file
	 * @throws ValidationException
	 */
	public function export(string $actor, array $personIds): string {
		$ids = $this->validateIds($personIds);
		$byId = [];
		foreach ($this->persons->findAll($ids) as $person) {
			$byId[$person->getId()] = $person;
		}
		$persons = [];
		foreach ($ids as $id) {
			if (isset($byId[$id])) {
				$persons[] = $byId[$id];
			}
		}

		$csv = $this->csv($persons);
		$this->atomic(function () use ($actor, $persons): void {
			foreach ($persons as $person) {
				$this->audit->log($actor, AuditEntry::ACTION_EXPORT, AuditService::ENTITY_PERSON, $person->getId(), self::FIELDS);
			}
		}, $this->db);
		return $csv;
	}

	/**
	 * @param array<array-key, mixed> $personIds
	 * @return list<int> without duplicates
	 * @throws ValidationException
	 */
	private function validateIds(array $personIds): array {
		if ($personIds === []) {
			throw new ValidationException($this->l10n->t('Select at least one person to export.'));
		}
		$ids = [];
		foreach ($personIds as $id) {
			if (!is_int($id) || $id <= 0) {
				throw new ValidationException($this->l10n->t('The persons to export must be a list of person IDs.'));
			}
			$ids[] = $id;
		}
		return array_values(array_unique($ids));
	}

	/**
	 * A header line and one line per person as in RFC 4180, with CRLF line
	 * ends, after a byte order mark.
	 *
	 * @param list<Person> $persons
	 */
	private function csv(array $persons): string {
		$rows = [[
			$this->l10n->t('First name'),
			$this->l10n->t('Last name'),
			$this->l10n->t('Street'),
			$this->l10n->t('House number'),
			$this->l10n->t('Postal code'),
			$this->l10n->t('City'),
			$this->l10n->t('Country'),
		]];
		foreach ($persons as $person) {
			$rows[] = [
				$person->getFirstName(),
				$person->getLastName(),
				$person->getStreet(),
				$person->getStreetNumber(),
				$person->getPostalCode(),
				$person->getCity(),
				$person->getCountry(),
			];
		}

		$handle = fopen('php://temp', 'r+');
		if ($handle === false) {
			throw new \RuntimeException('Cannot open a temporary stream');
		}
		try {
			foreach ($rows as $row) {
				fputcsv($handle, array_map(fn (?string $value): string => $this->cell($value), $row), ';', '"', '', "\r\n");
			}
			rewind($handle);
			$csv = stream_get_contents($handle);
		} finally {
			fclose($handle);
		}
		if ($csv === false) {
			throw new \RuntimeException('Cannot read a temporary stream');
		}
		return "\u{FEFF}" . $csv;
	}

	/**
	 * Spreadsheets run a cell that starts with = + - @ (or a tab or carriage
	 * return before them) as a formula, so such a value gets a leading apostrophe.
	 */
	private function cell(?string $value): string {
		$value ??= '';
		if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
			return "'" . $value;
		}
		return $value;
	}
}
