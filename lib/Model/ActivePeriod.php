<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Adrian Dymorz <dev@adrian.dymorz.ch>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Laudatio\Model;

use DateTimeImmutable;
use OCA\Laudatio\Db\Slice;
use OCA\Laudatio\Service\SliceValidator;

/**
 * The days a filter of the person list asks for: a single day if from and to
 * are the same, otherwise the period from one day to the other, both included.
 */
final class ActivePeriod {
	public function __construct(
		public readonly DateTimeImmutable $from,
		public readonly DateTimeImmutable $to,
	) {
	}

	/**
	 * Whether the slice covers at least one day of the period.
	 */
	public function covers(Slice $slice): bool {
		return SliceValidator::overlaps($slice->getStartDate(), $slice->getEndDate(), $this->from, $this->to);
	}
}
