<?php

/**
 * Unit tests for EuExpenditureGuard's excluded-activity check (REQ-EUF-011).
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/bookkeeping-single-audit-eu-fondsen/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use OCA\Shillinq\Lifecycle\EuExpenditureGuard;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

require_once __DIR__ . '/GuardObjectServiceStub.php';

/**
 * A cost for an activity the fund excludes is refused at declare, unless a
 * shillinq_controller member declares it with an override note.
 */
class EuExpenditureExcludedActivityTest extends TestCase {

	/**
	 * The ESF+ world: one active rule that lists external services and
	 * excludes political campaigns.
	 *
	 * @var array<string,array<mixed>>
	 */
	private const WORLD = [
		'EuProject' => [['id' => 'eu-1', 'fonds' => 'ESF+']],
		'EligibilityRule' => [
			[
				'fonds' => 'ESF+',
				'state' => 'active',
				'applicableCostCategories' => ['personeel', 'externe_dienstverlening'],
				'excludedActivities' => ['politieke campagne', 42],
			],
		],
	];

	/**
	 * A confirmed external-services expenditure on the ESF+ project.
	 *
	 * @var array<string,mixed>
	 */
	private const EXPENDITURE = [
		'id' => 'exp-1',
		'euProjectId' => 'eu-1',
		'costCategory' => 'externe_dienstverlening',
		'eligibilityConfirmed' => true,
	];

	/**
	 * Build the guard; $uid null means no user is signed in.
	 *
	 * @param string|null $uid The signed-in user.
	 * @param array<string> $groups The groups that user is in.
	 * @param bool $withGroupManager Whether a group manager is injected.
	 *
	 * @return EuExpenditureGuard
	 */
	private function guard(?string $uid, array $groups = [], bool $withGroupManager = true): EuExpenditureGuard {
		// phpcs:disable CustomSniffs.Functions.NamedParameters
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');

		$session = $this->createMock(IUserSession::class);
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);

		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('isInGroup')->willReturnCallback(
			static fn (string $who, string $group): bool => $who === $uid && in_array($group, $groups, true)
		);
		// phpcs:enable CustomSniffs.Functions.NamedParameters

		$groupManagerOrNull = null;
		if ($withGroupManager === true) {
			$groupManagerOrNull = $groupManager;
		}

		// phpcs:disable CustomSniffs.Functions.NamedParameters
		$objectService = new DuckObjectServiceAdapter(GuardObjectServiceStub::make(self::WORLD));
		$logger = new NullLogger();
		// phpcs:enable CustomSniffs.Functions.NamedParameters

		return new EuExpenditureGuard(
			appConfig: $appConfig,
			logger: $logger,
			objectService: $objectService,
			userSession: $session,
			groupManager: $groupManagerOrNull,
		);
	}//end guard()

	/**
	 * Declare the base expenditure with extra fields as the given guard.
	 *
	 * @param EuExpenditureGuard $guard The guard.
	 * @param array<string,mixed> $fields Fields that replace or extend the base expenditure.
	 *
	 * @return bool The declare verdict.
	 */
	private function declare(EuExpenditureGuard $guard, array $fields): bool {
		return $guard->canDeclare(euExpenditureId: 'exp-1', object: $fields + self::EXPENDITURE);
	}//end declare()

	/**
	 * A political-campaign cost under ESF+ is refused; an eligible one is declared.
	 *
	 * @return void
	 */
	public function testExcludedActivityIsRefused(): void {
		$guard = $this->guard(uid: 'projectleider');

		// phpcs:disable CustomSniffs.Functions.NamedParameters
		self::assertFalse($this->declare(guard: $guard, fields: ['activity' => 'politieke campagne']));
		$mixedCase = ['activity' => '  Politieke Campagne '];
		self::assertFalse($this->declare(guard: $guard, fields: $mixedCase), 'matched case-insensitively and trimmed');
		self::assertTrue($this->declare(guard: $guard, fields: ['activity' => 'gender-mainstreaming consultancy']));
		self::assertTrue($this->declare(guard: $guard, fields: []), 'no activity named');
		self::assertTrue($this->declare(guard: $guard, fields: ['activity' => '42']), 'a non-string exclusion is ignored');
		// phpcs:enable CustomSniffs.Functions.NamedParameters
	}//end testExcludedActivityIsRefused()

	/**
	 * A shillinq_controller member with an override note may declare the excluded cost.
	 *
	 * @return void
	 */
	public function testControllerOverrideWithNoteIsDeclared(): void {
		$object = [
			'activity' => 'politieke campagne',
			'eligibilityOverrideNote' => 'Voorlichting, geen campagne: akkoord MA 12-12',
		];

		// phpcs:disable CustomSniffs.Functions.NamedParameters
		$controller = [EuExpenditureGuard::OVERRIDE_GROUP];
		self::assertTrue($this->declare(guard: $this->guard(uid: 'controller', groups: $controller), fields: $object));
		$approver = $this->guard(uid: 'projectleider', groups: ['shillinq_approver']);
		self::assertFalse($this->declare(guard: $approver, fields: $object), 'not a controller');
		self::assertFalse($this->declare(guard: $this->guard(uid: null), fields: $object), 'nobody signed in');
		$noGroups = $this->guard(uid: 'controller', groups: $controller, withGroupManager: false);
		self::assertFalse($this->declare(guard: $noGroups, fields: $object), 'no group manager');
		// phpcs:enable CustomSniffs.Functions.NamedParameters
	}//end testControllerOverrideWithNoteIsDeclared()

	/**
	 * A controller without an override note is refused.
	 *
	 * @return void
	 */
	public function testControllerWithoutNoteIsRefused(): void {
		$guard = $this->guard(uid: 'controller', groups: [EuExpenditureGuard::OVERRIDE_GROUP]);

		// phpcs:disable CustomSniffs.Functions.NamedParameters
		self::assertFalse($this->declare(guard: $guard, fields: ['activity' => 'politieke campagne']));
		self::assertFalse($this->declare(guard: $guard, fields: ['activity' => 'politieke campagne', 'eligibilityOverrideNote' => '   ']));
		self::assertFalse($this->declare(guard: $guard, fields: ['activity' => 'politieke campagne', 'eligibilityOverrideNote' => ['x']]));
		// phpcs:enable CustomSniffs.Functions.NamedParameters
	}//end testControllerWithoutNoteIsRefused()

	/**
	 * The override never lifts the cost-category check.
	 *
	 * @return void
	 */
	public function testOverrideDoesNotLiftCostCategory(): void {
		$object = ['costCategory' => 'reis_verblijf', 'activity' => 'politieke campagne', 'eligibilityOverrideNote' => 'akkoord'];
		$guard = $this->guard(uid: 'controller', groups: [EuExpenditureGuard::OVERRIDE_GROUP]);

		// phpcs:ignore CustomSniffs.Functions.NamedParameters
		self::assertFalse($this->declare(guard: $guard, fields: $object));
	}//end testOverrideDoesNotLiftCostCategory()
}//end class
