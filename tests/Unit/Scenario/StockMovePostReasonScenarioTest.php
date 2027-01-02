<?php

/**
 * Scenario test for the mandatory reason code when a StockMove is posted.
 *
 * The rule is a lifecycle precondition, so the scenario is proven in two steps:
 * the register's `post` transition names the guard, and the guard refuses a draft
 * move that carries no `movementReason`.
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
 * @spec openspec/specs/inventory-stock-movement-ledger/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Lifecycle\StockMoveReasonGuard;
use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Proves a draft StockMove without a movementReason cannot be posted.
 */
class StockMovePostReasonScenarioTest extends TestCase {

	/**
	 * The guard over an app config that holds no per-administration reason codes.
	 *
	 * @return StockMoveReasonGuard
	 */
	private function guard(): StockMoveReasonGuard {
		$appConfig = $this->createStub(type: IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('');

		return new StockMoveReasonGuard(appConfig: $appConfig, logger: new NullLogger());
	}//end guard()

	/**
	 * Scenario: reason code is mandatory on post.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/inventory-stock-movement-ledger/spec.md#scenario-reason-code-is-mandatory-on-post
	 */
	public function testAMoveWithoutAReasonCodeIsRefusedOnPost(): void {
		$lifecycle = RegisterSchema::schema(slug: 'StockMove')['x-openregister-lifecycle'];
		$post      = $lifecycle['transitions']['post'];

		$this->assertSame(expected: 'draft', actual: $post['from']);
		$this->assertSame(expected: 'posted', actual: $post['to']);
		$this->assertSame(expected: StockMoveReasonGuard::class.'::requireReasonOnPost', actual: $post['requires']);

		$guard = $this->guard();
		$this->assertFalse(condition: $guard->requireReasonOnPost(move: ['movementReason' => null]), message: 'a null reason is refused');
		$this->assertFalse(condition: $guard->requireReasonOnPost(move: ['movementNumber' => 'SM-1']), message: 'a missing reason is refused');
		$this->assertFalse(condition: $guard->requireReasonOnPost(move: ['movementReason' => '  ']), message: 'a blank reason is refused');
		$this->assertTrue(condition: $guard->requireReasonOnPost(move: ['movementReason' => 'damaged']), message: 'a standard reason posts');
	}//end testAMoveWithoutAReasonCodeIsRefusedOnPost()
}//end class
