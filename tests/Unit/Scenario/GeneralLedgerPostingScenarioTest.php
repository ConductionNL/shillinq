<?php

/**
 * The general ledger scenario "Posting a draft with all guards green succeeds".
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Scenario
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-general-ledger/spec.md#scenario-posting-a-draft-with-all-guards-green-succeeds
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\OpenRegister\Lifecycle\LifecycleActionContext;
use OCA\Shillinq\Lifecycle\Action\StampPostingAction;
use OCA\Shillinq\Lifecycle\RuleComplianceGuard;
use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * Posting moves a draft to posted behind its compliance guard and its
 * preconditions, and the post leaves the entry locked and on the audit trail.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class GeneralLedgerPostingScenarioTest extends TestCase {

	/**
	 * A draft that passes every guard becomes posted, locked and audited.
	 *
	 * @return void
	 */
	public function testADraftWithAllGuardsGreenPostsLockedAndOnTheAuditTrail(): void {
		$transition = RegisterSchema::schema(slug: 'GLTransaction')['x-openregister-lifecycle']['transitions']['post'];

		// The state moves from draft to posted, behind guards that all exist.
		self::assertSame('draft', $transition['from']);
		self::assertSame('posted', $transition['to']);
		self::assertSame(RuleComplianceGuard::class . '::validateTransaction', $transition['requires']);
		$guards = array_merge([$transition['requires']], $transition['preconditions']);
		self::assertGreaterThanOrEqual(4, count($guards));
		foreach ($guards as $guard) {
			[$class, $method] = explode('::', $guard);
			self::assertTrue(method_exists($class, $method), $guard . ' must exist');
		}

		self::assertContains(StampPostingAction::class, array_column($transition['actions'], 'action'));

		// The stamp the transition runs locks the entry and appends the audit event.
		$user = $this->createStub(IUser::class);
		$user->method('getUID')->willReturn('bookkeeper');
		$session = $this->createStub(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$posted = (new StampPostingAction($session))->execute(
			new LifecycleActionContext(
				objectData: ['id' => 'gl-1', 'postingDate' => '2026-09-20', 'state' => 'posted'],
				previousData: ['id' => 'gl-1', 'postingDate' => '2026-09-20', 'state' => 'draft'],
				parameters: [],
				actionName: StampPostingAction::class
			)
		);

		self::assertTrue($posted['postingLocked'], 'the lines are immutable once posted');
		self::assertCount(1, $posted['auditTrail']);
		self::assertSame('post', $posted['auditTrail'][0]['action']);
		self::assertSame('bookkeeper', $posted['auditTrail'][0]['user']);
	}//end testADraftWithAllGuardsGreenPostsLockedAndOnTheAuditTrail()
}//end class
