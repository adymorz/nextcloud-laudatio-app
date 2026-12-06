<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Adrian Dymorz <dev@adrian.dymorz.ch>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Laudatio\Tests\Integration\Db;

use OCA\Laudatio\Db\AuditEntry;
use OCA\Laudatio\Db\AuditMapper;
use OCA\Laudatio\Db\Event;
use OCA\Laudatio\Db\EventMapper;
use OCA\Laudatio\Db\Group;
use OCA\Laudatio\Db\GroupMapper;
use OCA\Laudatio\Db\InterestedMapper;
use OCA\Laudatio\Db\OrgFunction;
use OCA\Laudatio\Db\OrgFunctionMapper;
use OCA\Laudatio\Db\Person;
use OCA\Laudatio\Db\PersonMapper;
use OCA\Laudatio\Db\Slice;
use OCA\Laudatio\Db\SliceMapper;
use OCA\Laudatio\Service\AuditService;
use OCA\Laudatio\Service\Dates;
use OCA\Laudatio\Tests\Integration\IntegrationTestCase;

final class MapperTest extends IntegrationTestCase {
	private PersonMapper $persons;
	private GroupMapper $groups;
	private InterestedMapper $interested;
	private OrgFunctionMapper $functions;
	private SliceMapper $slices;
	private EventMapper $events;

	#[\Override]
	protected function setUp(): void {
		parent::setUp();
		$this->persons = $this->service(PersonMapper::class);
		$this->groups = $this->service(GroupMapper::class);
		$this->interested = $this->service(InterestedMapper::class);
		$this->functions = $this->service(OrgFunctionMapper::class);
		$this->slices = $this->service(SliceMapper::class);
		$this->events = $this->service(EventMapper::class);
	}

	public function testDatesRoundTrip(): void {
		$person = $this->createPerson('2000-02-29');
		$loaded = $this->persons->find($person->getId());
		$this->assertSame('2000-02-29', Dates::format($loaded->getDateOfBirth() ?? throw new \LogicException()));
		$this->assertNull($loaded->getNotes());

		$withoutDateOfBirth = $this->createPerson(null);
		$this->assertNull($this->persons->find($withoutDateOfBirth->getId())->getDateOfBirth());

		$group = $this->createGroup('responsible');
		$function = $this->createFunction($group);
		$slice = $this->createSlice($person, $function, '2020-01-01', null);
		$loadedSlice = $this->slices->find($slice->getId());
		$this->assertSame('2020-01-01', Dates::format($loadedSlice->getStartDate()));
		$this->assertNull($loadedSlice->getEndDate());
	}

	public function testContactDataRoundTrip(): void {
		$person = $this->createPerson('1980-01-01');
		$this->assertNull($this->persons->find($person->getId())->getStreet());

		$person->setStreet('Bahnhofstrasse');
		$person->setPostalCode('8001');
		$person->setMobilePhone('+41 79 123 45 67');
		$person->setEmail('anna.muster@example.com');
		$this->persons->update($person);
		$loaded = $this->persons->find($person->getId());
		$this->assertSame('Bahnhofstrasse', $loaded->getStreet());
		$this->assertSame('8001', $loaded->getPostalCode());
		$this->assertSame('+41 79 123 45 67', $loaded->getMobilePhone());
		$this->assertNull($loaded->getOtherPhone());
		$this->assertSame('anna.muster@example.com', $loaded->getEmail());
	}

	public function testCurrentMembersOfGroups(): void {
		$responsible = $this->uniqueName('resp');
		$group = $this->createGroup($responsible);
		$otherGroup = $this->createGroup($this->uniqueName('resp'));
		$function = $this->createFunction($group);
		$otherFunction = $this->createFunction($otherGroup);

		$active = $this->createPerson('1980-01-01');
		$endingToday = $this->createPerson('1981-01-01');
		$former = $this->createPerson('1982-01-01');
		$future = $this->createPerson('1983-01-01');
		$elsewhere = $this->createPerson('1984-01-01');
		$this->createSlice($active, $function, '2010-01-01', null);
		$this->createSlice($endingToday, $function, '2010-01-01', '2026-10-27');
		$this->createSlice($former, $function, '2010-01-01', '2026-10-26');
		$this->createSlice($future, $function, '2027-01-01', null);
		$this->createSlice($elsewhere, $otherFunction, '2010-01-01', null);

		$today = Dates::parse('2026-10-27');
		$this->assertNotNull($today);
		$ids = $this->slices->findCurrentPersonIdsByGroups([$group->getId()], $today);
		$this->assertEqualsCanonicalizing([$active->getId(), $endingToday->getId(), $future->getId()], $ids);

		$this->assertSame([$group->getId()], $this->groups->findIdsByResponsible($responsible));
		$this->assertSame(1, $this->functions->countByGroup($group->getId()));
		$this->assertSame(1, $this->slices->countByFunction($otherFunction->getId()));
	}

	public function testPersonsActiveBetween(): void {
		$group = $this->createGroup($this->uniqueName('resp'));
		$otherGroup = $this->createGroup($this->uniqueName('resp'));
		$function = $this->createFunction($group);
		$otherFunction = $this->createFunction($otherGroup);

		$endedBefore = $this->createPerson(null);
		$endsOnFirstDay = $this->createPerson(null);
		$inside = $this->createPerson(null);
		$startsOnLastDay = $this->createPerson(null);
		$startsAfter = $this->createPerson(null);
		$open = $this->createPerson(null);
		$elsewhere = $this->createPerson(null);
		$this->createSlice($endedBefore, $function, '2010-01-01', '2019-12-31');
		$this->createSlice($endsOnFirstDay, $function, '2010-01-01', '2020-01-01');
		$this->createSlice($inside, $function, '2020-03-01', '2020-03-31');
		$this->createSlice($startsOnLastDay, $function, '2020-12-31', null);
		$this->createSlice($startsAfter, $function, '2021-01-01', null);
		$this->createSlice($open, $function, '2000-01-01', null);
		$this->createSlice($elsewhere, $otherFunction, '2000-01-01', null);

		$date = static fn (string $value): \DateTimeImmutable => Dates::parse($value) ?? throw new \LogicException();
		$ours = static fn (array $ids, Person ...$persons): array => array_values(array_intersect(
			$ids,
			array_map(static fn (Person $person): int => $person->getId(), $persons),
		));
		$all = [$endedBefore, $endsOnFirstDay, $inside, $startsOnLastDay, $startsAfter, $open, $elsewhere];

		$period = $this->slices->findPersonIdsActiveBetween($date('2020-01-01'), $date('2020-12-31'), [$group->getId()]);
		$this->assertEqualsCanonicalizing(
			[$endsOnFirstDay->getId(), $inside->getId(), $startsOnLastDay->getId(), $open->getId()],
			$ours($period, ...$all),
		);

		$day = $this->slices->findPersonIdsActiveBetween($date('2020-03-31'), $date('2020-03-31'), [$group->getId()]);
		$this->assertEqualsCanonicalizing([$inside->getId(), $open->getId()], $ours($day, ...$all));

		$dayAfter = $this->slices->findPersonIdsActiveBetween($date('2020-04-01'), $date('2020-04-01'), [$group->getId()]);
		$this->assertEqualsCanonicalizing([$open->getId()], $ours($dayAfter, ...$all));

		$allGroups = $this->slices->findPersonIdsActiveBetween($date('2020-03-31'), $date('2020-03-31'), null);
		$this->assertEqualsCanonicalizing([$inside->getId(), $open->getId(), $elsewhere->getId()], $ours($allGroups, ...$all));

		$this->assertSame([], $this->slices->findPersonIdsActiveBetween($date('2020-03-31'), $date('2020-03-31'), []));
	}

	public function testAuditLogWithoutAddressExports(): void {
		$audit = $this->service(AuditService::class);
		$mapper = $this->service(AuditMapper::class);
		$actor = $this->uniqueName('manager');
		// The database of the developer holds other entries
		$countsBefore = [$mapper->countAll(), $mapper->countAll(false)];
		$audit->log($actor, AuditEntry::ACTION_UPDATE, AuditService::ENTITY_PERSON, 1, ['street']);
		$audit->log($actor, AuditEntry::ACTION_EXPORT, AuditService::ENTITY_PERSON, 1, ['street'], 'Letters');
		$audit->log($actor, AuditEntry::ACTION_EXPORT, AuditService::ENTITY_PERSON, 2, ['street'], 'Letters');
		$audit->logAddressExport($actor, 2, ['street'], 'Letters');
		$audit->log($actor, AuditEntry::ACTION_EXPORT, AuditService::ENTITY_DATA, 0);

		$ours = static fn (array $entries): array => array_values(array_map(
			static fn (AuditEntry $entry): string => $entry->getAction() . ' ' . $entry->getEntityType() . ' ' . $entry->getEntityId() . ($entry->getReason() === null ? '' : ': ' . $entry->getReason()),
			array_filter($entries, static fn (AuditEntry $entry): bool => $entry->getActorUid() === $actor),
		));
		$this->assertSame(['export data 0', 'export addresses 2: Letters', 'export person 2: Letters', 'export person 1: Letters', 'update person 1'], $ours($mapper->findPage(5, 0)));
		// The entry for the whole address export stays
		$this->assertSame(['export data 0', 'export addresses 2: Letters', 'update person 1'], $ours($mapper->findPage(3, 0, false)));
		$this->assertSame([$countsBefore[0] + 5, $countsBefore[1] + 3], [$mapper->countAll(), $mapper->countAll(false)]);
	}

	public function testInterestedUsers(): void {
		$group = $this->createGroup($this->uniqueName('resp'));
		$userA = $this->uniqueName('a');
		$userB = $this->uniqueName('b');
		$this->interested->setForGroup($group->getId(), [$userA, $userB, $userA]);
		$this->onTearDown(fn () => $this->interested->deleteByGroup($group->getId()));

		$this->assertEqualsCanonicalizing([$userA, $userB], $this->interested->findUserIdsByGroups([$group->getId()])[$group->getId()]);
		$this->assertSame([$group->getId()], $this->interested->findGroupIdsByUser($userB));

		$this->interested->setForGroup($group->getId(), [$userB]);
		$this->assertSame([], $this->interested->findGroupIdsByUser($userA));
	}

	public function testEventsBetween(): void {
		$person = $this->createPerson('1990-11-05');
		$event = new Event();
		$event->setUid($this->uniqueName('test-event'));
		$event->setType(Event::TYPE_BIRTHDAY);
		$event->setPersonId($person->getId());
		$event->setEventDate(Dates::parse('2026-11-05') ?? throw new \LogicException());
		$event->setOrdinal(36);
		$event->setCreatedAt(time());
		$this->events->insert($event);
		$this->onTearDown(fn () => $this->events->delete($event));

		$ids = static fn (array $events): array => array_map(static fn (Event $e): int => $e->getId(), $events);
		$from = Dates::parse('2026-11-01') ?? throw new \LogicException();
		$this->assertContains($event->getId(), $ids($this->events->findBetween($from, Dates::parse('2026-11-05'))));
		$this->assertNotContains($event->getId(), $ids($this->events->findBetween($from, Dates::parse('2026-11-04'))));
		$this->assertSame([$event->getId()], $ids($this->events->findByPerson($person->getId())));

		$this->assertContains($event->getId(), $ids($this->events->findBetween($from, null, [Event::TYPE_BIRTHDAY, Event::TYPE_JUBILEE])));
		$this->assertNotContains($event->getId(), $ids($this->events->findBetween($from, null, [Event::TYPE_GIFT])));
		$this->assertNotContains($event->getId(), $ids($this->events->findAll([Event::TYPE_GIFT])));
	}

	public function testYearlyGiftFlagRoundTrip(): void {
		$function = $this->createFunction($this->createGroup('responsible'));
		$this->assertFalse($this->functions->find($function->getId())->isYearlyGift());

		$function->setYearlyGift(true);
		$this->functions->update($function);
		$this->assertTrue($this->functions->find($function->getId())->isYearlyGift());
	}

	private function createPerson(?string $dateOfBirth): Person {
		$person = new Person();
		$person->setFirstName('Test');
		$person->setLastName($this->uniqueName('Person'));
		if ($dateOfBirth !== null) {
			$person->setDateOfBirth(Dates::parse($dateOfBirth) ?? throw new \LogicException());
		}
		$person->setCreatedAt(time());
		$person->setUpdatedAt(time());
		$this->persons->insert($person);
		$this->onTearDown(fn () => $this->persons->delete($person));
		return $person;
	}

	private function createGroup(string $responsible): Group {
		$group = new Group();
		$group->setName($this->uniqueName('Group'));
		$group->setResponsibleUid($responsible);
		$group->setCreatedAt(time());
		$group->setUpdatedAt(time());
		$this->groups->insert($group);
		$this->onTearDown(fn () => $this->groups->delete($group));
		return $group;
	}

	private function createFunction(Group $group): OrgFunction {
		$function = new OrgFunction();
		$function->setGroupId($group->getId());
		$function->setName($this->uniqueName('Function'));
		$function->setCreatedAt(time());
		$function->setUpdatedAt(time());
		$this->functions->insert($function);
		$this->onTearDown(fn () => $this->functions->delete($function));
		return $function;
	}

	private function createSlice(Person $person, OrgFunction $function, string $start, ?string $end): Slice {
		$slice = new Slice();
		$slice->setPersonId($person->getId());
		$slice->setFunctionId($function->getId());
		$slice->setStartDate(Dates::parse($start) ?? throw new \LogicException());
		$slice->setEndDate($end === null ? null : Dates::parse($end));
		$slice->setCreatedAt(time());
		$slice->setUpdatedAt(time());
		$this->slices->insert($slice);
		$this->onTearDown(fn () => $this->slices->delete($slice));
		return $slice;
	}
}
