<?php

/**
 * Unit tests for the StockReservationAction template method.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle\Action;

use OCA\OpenRegister\Lifecycle\LifecycleActionContext;
use OCA\Shillinq\Lifecycle\Action\StockReservationAction;
use OCA\Shillinq\Lifecycle\StockReservationGuard;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class StockReservationActionTest extends TestCase {
	/**
	 * Concrete action whose stock update succeeds or fails.
	 *
	 * @param bool $succeeds Whether applyTo reports success.
	 *
	 * @return StockReservationAction
	 */
	private function action(bool $succeeds): StockReservationAction {
		$guard = $this->createMock(StockReservationGuard::class);
		return new class ($guard, $succeeds) extends StockReservationAction {
			public function __construct(StockReservationGuard $guard, private readonly bool $succeeds) {
				parent::__construct($guard);
			}

			protected function applyTo(array $move): bool {
				return $this->succeeds;
			}
		};

	}//end action()

	/**
	 * A successful update returns the move unchanged.
	 *
	 * @return void
	 */
	public function testReturnsMoveWhenStockUpdated(): void {
		$move    = ['movementNumber' => 'MV-1', 'quantity' => 3];
		$context = new LifecycleActionContext($move, [], [], 'reserve');

		self::assertSame($move, $this->action(succeeds: true)->execute($context));

	}//end testReturnsMoveWhenStockUpdated()

	/**
	 * A failed update throws and names the movement.
	 *
	 * @return void
	 */
	public function testThrowsNamingTheMoveWhenStockCannotBeUpdated(): void {
		$context = new LifecycleActionContext(['movementNumber' => 'MV-7'], [], [], 'reserve');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The stock for move MV-7 could not be updated');
		$this->action(succeeds: false)->execute($context);

	}//end testThrowsNamingTheMoveWhenStockCannotBeUpdated()

	/**
	 * A move without a number still throws.
	 *
	 * @return void
	 */
	public function testThrowsWithoutMovementNumber(): void {
		$context = new LifecycleActionContext([], [], [], 'reserve');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The stock for move  could not be updated');
		$this->action(succeeds: false)->execute($context);

	}//end testThrowsWithoutMovementNumber()
}//end class
