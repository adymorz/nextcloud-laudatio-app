<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Adrian Dymorz <dev@adrian.dymorz.ch>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Laudatio\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\Attributes\AddColumn;
use OCP\Migration\Attributes\ColumnType;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Reason a manager gives for an address export, stored on its audit entries.
 */
#[AddColumn(table: 'laudatio_audit', name: 'reason', type: ColumnType::TEXT, description: 'Reason given for an address export')]
class Version000700Date20261206120000 extends SimpleMigrationStep {
	/**
	 * @param Closure(): ISchemaWrapper $schemaClosure
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$table = $schema->getTable('laudatio_audit');
		if ($table->hasColumn('reason')) {
			return null;
		}
		$table->addColumn('reason', Types::TEXT, ['notnull' => false]);
		return $schema;
	}
}
