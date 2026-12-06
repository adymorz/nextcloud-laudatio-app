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
 * Exports names and postal addresses of selected persons as an Excel file for
 * letters and mail merge, with every value as text. The audit log gets one
 * entry for the export and one for each exported person, all with the reason
 * the manager gave.
 */
class AddressExportService {
	use TTransactional;

	/** Database names of the exported fields, recorded in the audit log */
	private const FIELDS = ['first_name', 'last_name', 'street', 'street_number', 'postal_code', 'city', 'country'];
	public const MAX_REASON_LENGTH = 500;

	public function __construct(
		private PersonService $persons,
		private AuditService $audit,
		private XlsxWriter $xlsx,
		private IDBConnection $db,
		private IL10N $l10n,
	) {
	}

	/**
	 * @param array<array-key, mixed> $personIds person IDs as sent by the client, validated here;
	 *                                           the rows follow their order, unknown IDs are left out
	 * @param string $reason why the addresses are exported, recorded in the audit log
	 * @return string the Excel file (XLSX)
	 * @throws ValidationException
	 */
	public function export(string $actor, array $personIds, string $reason): string {
		$ids = $this->validateIds($personIds);
		$reason = $this->validateReason($reason);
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

		$file = $this->file($persons);
		$this->atomic(function () use ($actor, $persons, $reason): void {
			foreach ($persons as $person) {
				$this->audit->log($actor, AuditEntry::ACTION_EXPORT, AuditService::ENTITY_PERSON, $person->getId(), self::FIELDS, $reason);
			}
			// Last, so the newest entry sums up the export
			$this->audit->logAddressExport($actor, count($persons), self::FIELDS, $reason);
		}, $this->db);
		return $file;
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
	 * @return string the reason without surrounding spaces
	 * @throws ValidationException when it is empty or too long
	 */
	private function validateReason(string $reason): string {
		$reason = trim($reason);
		if ($reason === '') {
			throw new ValidationException($this->l10n->t('Enter a reason for the export.'));
		}
		if (mb_strlen($reason) > self::MAX_REASON_LENGTH) {
			throw new ValidationException($this->l10n->t('The reason must not be longer than %d characters.', [self::MAX_REASON_LENGTH]));
		}
		return $reason;
	}

	/**
	 * An Excel file with a header row and one row per person.
	 *
	 * @param list<Person> $persons
	 */
	private function file(array $persons): string {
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
				$person->getStreet() ?? '',
				$person->getStreetNumber() ?? '',
				$person->getPostalCode() ?? '',
				$person->getCity() ?? '',
				$person->getCountry() ?? '',
			];
		}
		return $this->xlsx->write($this->l10n->t('Addresses'), $rows);
	}
}
