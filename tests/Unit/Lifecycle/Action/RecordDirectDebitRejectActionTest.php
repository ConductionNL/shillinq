<?php

/**
 * Unit tests for RecordDirectDebitRejectAction.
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
use OCA\Shillinq\Lifecycle\Action\RecordDirectDebitRejectAction;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A rejected collection needs its four-character reason code, stored upper-cased.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(RecordDirectDebitRejectAction::class)]
final class RecordDirectDebitRejectActionTest extends TestCase {

	/**
	 * Run the action over a collection with the given fields.
	 *
	 * @param array<string,mixed> $collection The collection after the transition.
	 *
	 * @return array<string,mixed>
	 */
	private function rejectWith(array $collection): array {
		$context = new LifecycleActionContext(objectData: $collection, previousData: [], parameters: [], actionName: 'reject');

		return (new RecordDirectDebitRejectAction())->execute($context);
	}//end rejectWith()

	/**
	 * A reason code is upper-cased and trimmed, and the other fields are kept.
	 *
	 * @return void
	 */
	public function testTheReasonCodeIsUpperCasedAndTrimmed(): void {
		$result = $this->rejectWith(['id' => 'dd-1', 'pain002ReasonCode' => ' am04 ']);

		self::assertSame('AM04', $result['pain002ReasonCode']);
		self::assertSame('dd-1', $result['id']);
	}//end testTheReasonCodeIsUpperCasedAndTrimmed()

	/**
	 * A code with digits and letters in any mix is accepted.
	 *
	 * @return void
	 */
	public function testDigitsAndLettersAreAccepted(): void {
		self::assertSame('MS03', $this->rejectWith(['pain002ReasonCode' => 'ms03'])['pain002ReasonCode']);
		self::assertSame('1234', $this->rejectWith(['pain002ReasonCode' => '1234'])['pain002ReasonCode']);
	}//end testDigitsAndLettersAreAccepted()

	/**
	 * A missing, short, long or odd code is refused.
	 *
	 * @param array<string,mixed> $collection The collection.
	 *
	 * @return void
	 */
	#[DataProvider('badCodes')]
	public function testAMissingOrMalformedCodeIsRefused(array $collection): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('four-character reason code');

		$this->rejectWith($collection);
	}//end testAMissingOrMalformedCodeIsRefused()

	/**
	 * Collections with a bad reason code.
	 *
	 * @return array<string,array{0: array<string,mixed>}>
	 */
	public static function badCodes(): array {
		return [
			'missing'  => [['id' => 'dd-1']],
			'empty'    => [['pain002ReasonCode' => '']],
			'blank'    => [['pain002ReasonCode' => '   ']],
			'too short' => [['pain002ReasonCode' => 'AM0']],
			'too long' => [['pain002ReasonCode' => 'AM044']],
			'symbol'   => [['pain002ReasonCode' => 'AM-4']],
		];
	}//end badCodes()
}//end class
