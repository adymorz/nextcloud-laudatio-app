<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Adrian Dymorz <dev@adrian.dymorz.ch>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Laudatio\Tests\Unit\Service;

use OCA\Laudatio\Db\AuditEntry;
use OCA\Laudatio\Db\AuditMapper;
use OCA\Laudatio\Service\AuditService;
use OCA\Laudatio\Service\Clock;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Log\Audit\CriticalActionPerformedEvent;
use PHPUnit\Framework\TestCase;

final class AuditServiceTest extends TestCase {
	private const REASON = 'Letters to Anna Muster';

	/** @var list<AuditEntry> */
	private array $inserted = [];
	/** @var list<CriticalActionPerformedEvent> */
	private array $dispatched = [];
	private AuditService $service;

	#[\Override]
	protected function setUp(): void {
		$mapper = $this->createMock(AuditMapper::class);
		$mapper->method('insert')->willReturnCallback(function (AuditEntry $entry): AuditEntry {
			$this->inserted[] = $entry;
			return $entry;
		});
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(function (Event $event): void {
			$this->assertInstanceOf(CriticalActionPerformedEvent::class, $event);
			$this->dispatched[] = $event;
		});
		$clock = $this->createMock(Clock::class);
		$clock->method('time')->willReturn(1_700_000_000);
		$this->service = new AuditService($mapper, $dispatcher, $clock);
	}

	public function testStoresTheReasonOfAnAddressExport(): void {
		$this->service->log('manager', AuditEntry::ACTION_EXPORT, AuditService::ENTITY_PERSON, 12, ['city'], self::REASON);
		$this->service->logAddressExport('manager', 2, ['city'], self::REASON);

		$this->assertSame([self::REASON, self::REASON], array_map(static fn (AuditEntry $entry): ?string => $entry->getReason(), $this->inserted));
		$this->assertSame(['person', 'addresses'], array_map(static fn (AuditEntry $entry): string => $entry->getEntityType(), $this->inserted));
		$this->assertSame(2, $this->inserted[1]->getEntityId());
	}

	public function testTheNextcloudAuditLogGetsNoReason(): void {
		$this->service->log('manager', AuditEntry::ACTION_EXPORT, AuditService::ENTITY_PERSON, 12, ['city'], self::REASON);
		$this->service->logAddressExport('manager', 2, ['city'], self::REASON);

		$this->assertCount(2, $this->dispatched);
		foreach ($this->dispatched as $event) {
			$text = $event->getLogMessage() . ' ' . implode(' ', array_map('strval', $event->getParameters()));
			$this->assertStringNotContainsString('Anna', $text);
		}
		$this->assertSame('2', $this->dispatched[1]->getParameters()['count']);
	}

	public function testOtherEntriesHaveNoReason(): void {
		$this->service->log('manager', AuditEntry::ACTION_UPDATE, AuditService::ENTITY_PERSON, 12, ['city']);
		$this->assertNull($this->inserted[0]->getReason());
	}
}
