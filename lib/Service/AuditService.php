<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Adrian Dymorz <dev@adrian.dymorz.ch>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Laudatio\Service;

use OCA\Laudatio\Db\AuditEntry;
use OCA\Laudatio\Db\AuditMapper;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Log\Audit\CriticalActionPerformedEvent;

/**
 * Records who created, changed, deleted or exported master data. Entries hold
 * IDs and field names only. Each entry is also dispatched as a critical action,
 * so the admin_audit app writes it to the Nextcloud audit log when it is enabled.
 */
class AuditService {
	public const ENTITY_PERSON = 'person';
	public const ENTITY_SLICE = 'slice';
	public const ENTITY_GROUP = 'group';
	public const ENTITY_FUNCTION = 'function';
	/** All master data at once, with entity ID 0 */
	public const ENTITY_DATA = 'data';
	/** One address export, with the number of exported persons as entity ID */
	public const ENTITY_ADDRESSES = 'addresses';

	public function __construct(
		private AuditMapper $mapper,
		private IEventDispatcher $dispatcher,
		private Clock $clock,
	) {
	}

	/**
	 * @param AuditEntry::ACTION_* $action
	 * @param self::ENTITY_* $entityType
	 * @param list<string> $changedFields
	 * @param string|null $reason reason given for an address export
	 */
	public function log(?string $actorUid, string $action, string $entityType, int $entityId, array $changedFields = [], ?string $reason = null): void {
		$this->insert($actorUid, $action, $entityType, $entityId, $changedFields, $reason);
		// Without the reason: it is free text and may hold names, which the
		// Nextcloud log is not to contain
		$this->dispatcher->dispatchTyped(new CriticalActionPerformedEvent(
			'Laudatio: "%s" performed %s on %s #%s (fields: %s)',
			[
				'actor' => $actorUid ?? 'system',
				'action' => $action,
				'entityType' => $entityType,
				'entityId' => (string)$entityId,
				'fields' => $this->fieldList($changedFields),
			],
		));
	}

	/**
	 * One entry for a whole address export, shown even while the entries of
	 * the exported persons are hidden.
	 *
	 * @param int $count number of exported persons
	 * @param list<string> $fields database names of the exported fields
	 * @param string $reason reason the manager gave for the export
	 */
	public function logAddressExport(string $actorUid, int $count, array $fields, string $reason): void {
		$this->insert($actorUid, AuditEntry::ACTION_EXPORT, self::ENTITY_ADDRESSES, $count, $fields, $reason);
		// Without the reason, as in log()
		$this->dispatcher->dispatchTyped(new CriticalActionPerformedEvent(
			'Laudatio: "%s" exported the addresses of %s persons (fields: %s)',
			[
				'actor' => $actorUid,
				'count' => (string)$count,
				'fields' => $this->fieldList($fields),
			],
		));
	}

	/**
	 * @param list<string> $changedFields
	 */
	private function insert(?string $actorUid, string $action, string $entityType, int $entityId, array $changedFields, ?string $reason): void {
		$entry = new AuditEntry();
		$entry->setActorUid($actorUid);
		$entry->setAction($action);
		$entry->setEntityType($entityType);
		$entry->setEntityId($entityId);
		$entry->setChangedFields($changedFields === [] ? null : json_encode($changedFields, JSON_THROW_ON_ERROR));
		$entry->setReason($reason);
		$entry->setCreatedAt($this->clock->time());
		$this->mapper->insert($entry);
	}

	/**
	 * @param list<string> $fields
	 */
	private function fieldList(array $fields): string {
		return $fields === [] ? '-' : implode(', ', $fields);
	}

	/**
	 * @param bool $withAddressExports false to leave out the entries for each person of an address export
	 * @return list<AuditEntry>
	 */
	public function findPage(int $limit, int $offset, bool $withAddressExports): array {
		return $this->mapper->findPage($limit, $offset, $withAddressExports);
	}

	public function count(bool $withAddressExports): int {
		return $this->mapper->countAll($withAddressExports);
	}
}
