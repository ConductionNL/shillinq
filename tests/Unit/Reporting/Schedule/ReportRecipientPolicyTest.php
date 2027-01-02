<?php

/**
 * ReportRecipientPolicyTest — who a scheduled report may be sent to.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Reporting\Schedule
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Reporting\Schedule;

use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Reporting\Schedule\ReportRecipientPolicy;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Reporting\Schedule\ReportRecipientPolicy.
 */
#[CoversClass(ReportRecipientPolicy::class)]
final class ReportRecipientPolicyTest extends TestCase {

	private const ADMIN = 'adm-1';

	/**
	 * An administration context that lets exactly the named users in.
	 *
	 * @param list<string> $allowed The user ids that may open the administration.
	 *
	 * @return AdministrationContextServiceInterface
	 */
	private function context(array $allowed): AdministrationContextServiceInterface {
		$context = $this->createMock(AdministrationContextServiceInterface::class);
		$context->method('canUserAccess')->willReturnCallback(
			static fn (string $userId, string $administrationId): bool => $administrationId === self::ADMIN && in_array($userId, $allowed, true)
		);

		return $context;
	}//end context()

	/**
	 * A group manager with one group of the named members, of which the named users are members.
	 *
	 * @param list<string> $members The group's member ids.
	 * @param list<string> $inGroup The users isInGroup answers true for.
	 *
	 * @return IGroupManager
	 */
	private function groupManager(array $members, array $inGroup): IGroupManager {
		$users = array_map(
			function (string $uid): IUser {
				$user = $this->createMock(IUser::class);
				$user->method('getUID')->willReturn($uid);

				return $user;
			},
			$members
		);
		$group = $this->createMock(IGroup::class);
		$group->method('getGID')->willReturn('finance');
		$group->method('getUsers')->willReturn($users);

		$manager = $this->createMock(IGroupManager::class);
		$manager->method('get')->willReturnCallback(static fn (string $id): ?IGroup => $id === 'finance' ? $group : null);
		$manager->method('isInGroup')->willReturnCallback(static fn (string $uid, string $gid): bool => $gid === 'finance' && in_array($uid, $inGroup, true));

		return $manager;
	}//end groupManager()

	public function testAUserWhoMayOpenTheAdministrationIsAccepted(): void {
		$policy = new ReportRecipientPolicy($this->context(['anna']));

		$this->assertSame(['user:bram'], $policy->refused('owner', self::ADMIN, ['user:anna', 'user:bram']));
	}//end testAUserWhoMayOpenTheAdministrationIsAccepted()

	public function testAUserIsCheckedAgainstTheAdministrationOfTheSchedule(): void {
		$policy = new ReportRecipientPolicy($this->context(['anna']));

		$this->assertSame(['user:anna'], $policy->refused('owner', 'adm-2', ['user:anna']));
	}//end testAUserIsCheckedAgainstTheAdministrationOfTheSchedule()

	public function testARecipientThatIsNotAUserOrAGroupIsRefused(): void {
		$policy = new ReportRecipientPolicy($this->context(['anna']), $this->groupManager(['anna'], ['owner']));

		$this->assertSame(['anna', 'mail:a@b.nl', ''], $policy->refused('owner', self::ADMIN, ['anna', 'mail:a@b.nl', '']));
	}//end testARecipientThatIsNotAUserOrAGroupIsRefused()

	public function testAGroupIsRefusedWhenThereIsNoGroupManager(): void {
		$policy = new ReportRecipientPolicy($this->context(['anna']));

		$this->assertSame(['group:finance'], $policy->refused('owner', self::ADMIN, ['group:finance']));
	}//end testAGroupIsRefusedWhenThereIsNoGroupManager()

	public function testAGroupIsAcceptedWhenTheOwnerIsInItAndEveryMemberMayOpenTheAdministration(): void {
		$policy = new ReportRecipientPolicy($this->context(['anna', 'bram']), $this->groupManager(['anna', 'bram'], ['owner']));

		$this->assertSame([], $policy->refused('owner', self::ADMIN, ['group:finance']));
	}//end testAGroupIsAcceptedWhenTheOwnerIsInItAndEveryMemberMayOpenTheAdministration()

	public function testAGroupWithOneMemberWhoMayNotOpenTheAdministrationIsRefused(): void {
		$policy = new ReportRecipientPolicy($this->context(['anna']), $this->groupManager(['anna', 'bram'], ['owner']));

		$this->assertSame(['group:finance'], $policy->refused('owner', self::ADMIN, ['group:finance']));
	}//end testAGroupWithOneMemberWhoMayNotOpenTheAdministrationIsRefused()

	public function testAGroupTheOwnerIsNotInIsRefused(): void {
		$policy = new ReportRecipientPolicy($this->context(['anna']), $this->groupManager(['anna'], []));

		$this->assertSame(['group:finance'], $policy->refused('owner', self::ADMIN, ['group:finance']));
	}//end testAGroupTheOwnerIsNotInIsRefused()

	public function testAGroupThatDoesNotExistIsRefused(): void {
		$policy = new ReportRecipientPolicy($this->context(['anna']), $this->groupManager(['anna'], ['owner']));

		$this->assertSame(['group:ghosts'], $policy->refused('owner', self::ADMIN, ['group:ghosts']));
	}//end testAGroupThatDoesNotExistIsRefused()

}//end class
