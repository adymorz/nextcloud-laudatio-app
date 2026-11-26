<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Adrian Dymorz <dev@adrian.dymorz.ch>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Laudatio\Tests\Integration\Service;

use OCA\Laudatio\Db\AuditEntry;
use OCA\Laudatio\Db\AuditMapper;
use OCA\Laudatio\Db\Event;
use OCA\Laudatio\Db\EventMapper;
use OCA\Laudatio\Db\Slice;
use OCA\Laudatio\Db\SliceMapper;
use OCA\Laudatio\Exception\ConflictException;
use OCA\Laudatio\Exception\NotFoundException;
use OCA\Laudatio\Exception\ValidationException;
use OCA\Laudatio\Model\PersonInput;
use OCA\Laudatio\Model\SliceInput;
use OCA\Laudatio\Service\Clock;
use OCA\Laudatio\Service\Dates;
use OCA\Laudatio\Service\EventService;
use OCA\Laudatio\Service\GroupService;
use OCA\Laudatio\Service\PersonService;
use OCA\Laudatio\Service\UpcomingService;
use OCA\Laudatio\Tests\Integration\IntegrationTestCase;

/**
 * Persons, slices, groups and functions through the services, including the
 * generated events and the audit log. Uses the "admin" user that exists in
 * every test instance.
 */
final class LifecycleTest extends IntegrationTestCase {
	private GroupService $groups;
	private PersonService $persons;
	private EventMapper $events;

	#[\Override]
	protected function setUp(): void {
		parent::setUp();
		$this->groups = $this->service(GroupService::class);
		$this->persons = $this->service(PersonService::class);
		$this->events = $this->service(EventMapper::class);
	}

	public function testEventsFollowTheMasterData(): void {
		$today = $this->service(Clock::class)->today();
		$in = static fn (int $days, int $yearsBack = 0): string => Dates::format(Dates::anniversary(Dates::addDays($today, $days), -$yearsBack));

		$group = $this->groups->create('admin', $this->uniqueName('Group'), 'admin', [], '1, 2');
		$this->onTearDown(fn () => $this->groups->delete('admin', $group->getId()));
		$function = $this->groups->createFunction('admin', $group->getId(), 'Tester');
		$this->onTearDown(fn () => $this->groups->deleteFunction('admin', $function->getId()));

		$person = $this->persons->create('admin', new PersonInput('Test', $this->uniqueName('Person'), $in(10, 30), ' notes ', street: ' Main street ', mobilePhone: ''));
		$this->onTearDown(fn () => $this->persons->delete('admin', $person->getId()));
		$this->assertSame('notes', $person->getNotes());
		$this->assertSame('Main street', $person->getStreet());
		$this->assertNull($person->getMobilePhone());

		// No slice yet: not a member, so no birthday
		$this->assertSame([], $this->events->findByPerson($person->getId()));

		$nextBirthday = static fn (string $birth): string => Dates::format(Dates::anniversary(Dates::parse($birth) ?? throw new \LogicException(), 31));

		$this->persons->addSlice('admin', $person->getId(), new SliceInput($function->getId(), $in(20, 2)));
		$this->assertSame([
			['birthday', $in(10), 30],
			['jubilee', $in(20), 2],
			['birthday', $nextBirthday($in(10, 30)), 31],
		], $this->describe($this->events->findByPerson($person->getId())));

		try {
			$this->persons->addSlice('admin', $person->getId(), new SliceInput($function->getId(), $in(0)));
			$this->fail('Overlapping slice was accepted');
		} catch (ConflictException) {
		}

		// Moving the birthday updates the existing events
		$this->persons->update('admin', $person->getId(), new PersonInput('Test', $person->getLastName(), $in(12, 30), street: 'Main street', city: 'Bern'));
		$this->assertSame([
			['birthday', $in(12), 30],
			['jubilee', $in(20), 2],
			['birthday', $nextBirthday($in(12, 30)), 31],
		], $this->describe($this->events->findByPerson($person->getId())));

		// Last year's birthday as history: the sync keeps past events
		$pastBirthday = new Event();
		$pastBirthday->setUid(sprintf('laudatio-birthday-%d-past', $person->getId()));
		$pastBirthday->setType(Event::TYPE_BIRTHDAY);
		$pastBirthday->setPersonId($person->getId());
		$pastBirthday->setEventDate(Dates::anniversary(Dates::addDays($today, 12), -1));
		$pastBirthday->setOrdinal(29);
		$pastBirthday->setCreatedAt(time());
		$this->events->insert($pastBirthday);

		// Removing the date of birth deletes all birthdays, also past ones, the jubilee stays
		$this->persons->update('admin', $person->getId(), new PersonInput('Test', $person->getLastName(), null, street: 'Main street', city: 'Bern'));
		$this->assertSame([
			['jubilee', $in(20), 2],
		], $this->describe($this->events->findByPerson($person->getId())));

		try {
			$this->groups->deleteFunction('admin', $function->getId());
			$this->fail('Function with slices was deleted');
		} catch (ConflictException) {
		}

		$this->persons->delete('admin', $person->getId());
		$this->assertSame([], $this->events->findByPerson($person->getId()));

		$audit = array_filter(
			$this->service(AuditMapper::class)->findPage(50, 0),
			static fn (AuditEntry $entry): bool => $entry->getEntityType() === 'person' && $entry->getEntityId() === $person->getId(),
		);
		$this->assertSame(['delete', 'update', 'update', 'create'], array_values(array_map(static fn (AuditEntry $e): string => $e->getAction(), $audit)));
		$this->assertSame(['date_of_birth'], array_values($audit)[1]->getChangedFieldList());
		$this->assertSame(['date_of_birth', 'notes', 'city'], array_values($audit)[2]->getChangedFieldList());
	}

	public function testYearlyGifts(): void {
		$today = $this->service(Clock::class)->today();
		$thisYear = (int)$today->format('Y');
		$lastYear = (int)Dates::addDays($today, EventService::WINDOW_DAYS)->format('Y');
		$start = sprintf('%d-01-01', $thisYear - 1);

		$group = $this->groups->create('admin', $this->uniqueName('Group'), 'admin', [], null);
		$this->onTearDown(fn () => $this->groups->delete('admin', $group->getId()));
		$function = $this->groups->createFunction('admin', $group->getId(), 'Gift tester', true);
		$this->onTearDown(fn () => $this->groups->deleteFunction('admin', $function->getId()));
		$person = $this->persons->create('admin', new PersonInput('Test', $this->uniqueName('Person'), '1980-01-01'));
		$this->onTearDown(fn () => $this->persons->delete('admin', $person->getId()));
		$slice = $this->persons->addSlice('admin', $person->getId(), new SliceInput($function->getId(), $start));

		$gifts = fn (): array => array_values(array_filter(
			$this->events->findByPerson($person->getId()),
			static fn (Event $e): bool => $e->getType() === Event::TYPE_GIFT,
		));
		$this->assertSame(
			array_map(static fn (int $year): array => ['gift', $year . '-12-31', $year], range($thisYear, $lastYear)),
			$this->describe($gifts()),
		);

		// Leaving today: this year's gift is due today, no later ones
		$this->persons->updateSlice('admin', $slice->getId(), new SliceInput($function->getId(), $start, Dates::format($today)));
		$this->assertSame([['gift', Dates::format($today), $thisYear]], $this->describe($gifts()));

		// Presented stays presented when the events are synchronized again
		$gift = $gifts()[0];
		$this->service(UpcomingService::class)->setGreeted('admin', $gift->getId(), true);
		$this->service(EventService::class)->syncPerson($person->getId());
		$this->assertNotNull($this->events->find($gift->getId())->getGreetedAt());

		// Switching the yearly gift off removes this year's gift
		$this->groups->updateFunction('admin', $function->getId(), 'Gift tester', false);
		$this->assertSame([], $gifts());
	}

	public function testMovingAFunctionKeepsItsTerms(): void {
		$today = $this->service(Clock::class)->today();
		$in = static fn (int $days, int $yearsBack = 0): string => Dates::format(Dates::anniversary(Dates::addDays($today, $days), -$yearsBack));

		$from = $this->groups->create('admin', $this->uniqueName('Group'), 'admin', [], '2');
		$this->onTearDown(fn () => $this->groups->delete('admin', $from->getId()));
		$to = $this->groups->create('admin', $this->uniqueName('Group'), 'admin', [], '3');
		$this->onTearDown(fn () => $this->groups->delete('admin', $to->getId()));
		$function = $this->groups->createFunction('admin', $from->getId(), 'Mover');
		$this->onTearDown(fn () => $this->groups->deleteFunction('admin', $function->getId()));
		$person = $this->persons->create('admin', new PersonInput('Test', $this->uniqueName('Person'), '1980-01-01'));
		$this->onTearDown(fn () => $this->persons->delete('admin', $person->getId()));
		$slice = $this->persons->addSlice('admin', $person->getId(), new SliceInput($function->getId(), $in(20, 3)));

		$jubilees = fn (): array => $this->describe(array_values(array_filter(
			$this->events->findByPerson($person->getId()),
			static fn (Event $e): bool => $e->getType() === Event::TYPE_JUBILEE,
		)));
		// The 2nd anniversary is over, the 3rd does not count in the old group
		$this->assertSame([], $jubilees());

		$this->groups->moveFunction('admin', $function->getId(), $to->getId());
		$this->assertSame($to->getId(), $this->groups->getFunction($function->getId())->getGroupId());
		$this->assertSame([$slice->getId()], array_map(
			static fn (Slice $s): int => $s->getId(),
			$this->service(SliceMapper::class)->findByPerson($person->getId()),
		));
		// The jubilee years of the new group apply to the same term
		$this->assertSame([['jubilee', $in(20), 3]], $jubilees());

		// Moving to the same group changes nothing
		$this->groups->moveFunction('admin', $function->getId(), $to->getId());

		try {
			$this->groups->moveFunction('admin', $function->getId(), PHP_INT_MAX);
			$this->fail('Function was moved to a group that does not exist');
		} catch (NotFoundException) {
		}
		$this->assertSame($to->getId(), $this->groups->getFunction($function->getId())->getGroupId());

		$audit = array_values(array_filter(
			$this->service(AuditMapper::class)->findPage(50, 0),
			static fn (AuditEntry $entry): bool => $entry->getEntityType() === 'function' && $entry->getEntityId() === $function->getId(),
		));
		$this->assertSame(['update', 'create'], array_map(static fn (AuditEntry $e): string => $e->getAction(), $audit));
		$this->assertSame(['group_id'], $audit[0]->getChangedFieldList());
	}

	public function testValidation(): void {
		$this->expectException(ValidationException::class);
		$this->groups->create('admin', 'Group', $this->uniqueName('no-such-user'), [], null);
	}

	/**
	 * @param list<Event> $events
	 * @return list<array{string, string, int}>
	 */
	private function describe(array $events): array {
		return array_map(static fn (Event $e): array => [$e->getType(), Dates::format($e->getEventDate()), $e->getOrdinal()], $events);
	}
}
