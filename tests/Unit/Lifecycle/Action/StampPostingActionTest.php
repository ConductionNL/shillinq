<?php

/**
 * The handler that stamps a ledger transaction as it posts.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle\Action
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-general-ledger/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle\Action;

use OCA\OpenRegister\Lifecycle\LifecycleActionContext;
use OCA\Shillinq\Lifecycle\Action\StampPostingAction;
use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * GLTransaction.post persists the stamps the guard judged it by, so the
 * posted entry still meets the ledger rules when an auditor reads it.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class StampPostingActionTest extends TestCase {

	/**
	 * Build the action with or without a session user.
	 *
	 * @param string|null $uid The acting user id, or null for no session.
	 *
	 * @return StampPostingAction
	 */
	private function action(?string $uid): StampPostingAction {
		$session = $this->createMock(IUserSession::class);
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);
		return new StampPostingAction($session);
	}//end action()

	/**
	 * The posting user is on the audit trail and the entry is locked.
	 *
	 * @return void
	 */
	public function testThePostIsStampedWithThePostingUser(): void {
		$result = $this->action('alice')->execute(
			new LifecycleActionContext(
				objectData: ['id' => 'gl-1', 'postingDate' => '2026-09-20', 'state' => 'posted'],
				previousData: ['id' => 'gl-1', 'postingDate' => '2026-09-20', 'state' => 'draft'],
				parameters: [],
				actionName: StampPostingAction::class
			)
		);

		self::assertTrue($result['postingLocked']);
		self::assertTrue($result['integrityVerified']);
		self::assertSame('2036-12-31', $result['retentionUntil']);
		self::assertSame('alice', $result['auditTrail'][0]['user']);
		self::assertSame('post', $result['auditTrail'][0]['action']);
		$postedAt = (new \DateTimeImmutable($result['auditTrail'][0]['timestamp']))->getTimestamp();
		self::assertEqualsWithDelta(time(), $postedAt, 5, 'the trail names the moment of posting');
	}//end testThePostIsStampedWithThePostingUser()

	/**
	 * Scenario: A posted entry is locked, kept and on the audit trail.
	 *
	 * The register runs this action on the post transition, so a posted entry
	 * leaves the lifecycle locked, kept and on the audit trail.
	 *
	 * @return void
	 */
	public function testThePostTransitionRunsTheStampAction(): void {
		$transition = RegisterSchema::schema(slug: 'GLTransaction')['x-openregister-lifecycle']['transitions']['post'];
		$actions    = array_column($transition['actions'], 'action');

		self::assertSame('posted', $transition['to']);
		self::assertContains(StampPostingAction::class, $actions);
	}//end testThePostTransitionRunsTheStampAction()

	/**
	 * A post outside a session (a job, occ) is recorded as the system.
	 *
	 * @return void
	 */
	public function testAPostWithoutASessionIsRecordedAsTheSystem(): void {
		$result = $this->action(null)->execute(
			new LifecycleActionContext(
				objectData: ['id' => 'gl-1', 'postingDate' => '2026-09-20'],
				previousData: [],
				parameters: [],
				actionName: StampPostingAction::class
			)
		);

		self::assertSame('system', $result['auditTrail'][0]['user']);
	}//end testAPostWithoutASessionIsRecordedAsTheSystem()
}//end class
