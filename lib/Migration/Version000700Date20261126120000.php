<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Adrian Dymorz <dev@adrian.dymorz.ch>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Laudatio\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\Attributes\ColumnType;
use OCP\Migration\Attributes\ModifyColumn;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Date of birth of persons, optional.
 *
 * Nextcloud 34 returns Doctrine columns, Nextcloud 35 its own IColumn, both
 * with the same methods.
 */
#[ModifyColumn(table: 'laudatio_persons', name: 'date_of_birth', type: ColumnType::DATE, description: 'Nullable, the date of birth is optional')]
class Version000700Date20261126120000 extends SimpleMigrationStep {
	/**
	 * @param Closure(): ISchemaWrapper $schemaClosure
	 * @psalm-suppress MixedAssignment, MixedMethodCall Doctrine is not part of nextcloud/ocp 34
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$column = $schema->getTable('laudatio_persons')->getColumn('date_of_birth');
		if (!$column->getNotnull()) {
			return null;
		}
		$column->setNotnull(false);
		return $schema;
	}
}
