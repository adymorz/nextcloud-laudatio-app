<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Adrian Dymorz <dev@adrian.dymorz.ch>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Laudatio\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends QBMapper<AuditEntry>
 */
class AuditMapper extends QBMapper {
	/** Entity type of the entries an address export writes for each person, besides the one for the whole export */
	private const ADDRESS_EXPORT_ENTITY = 'person';

	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'laudatio_audit', AuditEntry::class);
	}

	/**
	 * @param bool $withAddressExports false to leave out the entries for each person of an address export
	 * @return list<AuditEntry> newest first
	 */
	public function findPage(int $limit, int $offset, bool $withAddressExports = true): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->orderBy('created_at', 'DESC')
			->addOrderBy('id', 'DESC')
			->setMaxResults($limit)
			->setFirstResult($offset);
		$this->filter($qb, $withAddressExports);
		return $this->findEntities($qb);
	}

	/**
	 * @param bool $withAddressExports false to leave out the entries for each person of an address export
	 */
	public function countAll(bool $withAddressExports = true): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'cnt'))->from($this->getTableName());
		$this->filter($qb, $withAddressExports);
		$cursor = $qb->executeQuery();
		$count = (int)$cursor->fetchOne();
		$cursor->closeCursor();
		return $count;
	}

	private function filter(IQueryBuilder $qb, bool $withAddressExports): void {
		if (!$withAddressExports) {
			$qb->where($qb->expr()->orX(
				$qb->expr()->neq('action', $qb->createNamedParameter(AuditEntry::ACTION_EXPORT)),
				$qb->expr()->neq('entity_type', $qb->createNamedParameter(self::ADDRESS_EXPORT_ENTITY)),
			));
		}
	}
}
