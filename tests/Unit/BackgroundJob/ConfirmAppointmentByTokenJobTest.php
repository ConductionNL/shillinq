<?php

/**
 * Unit tests for ConfirmAppointmentByTokenJob.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-14-bookings-confirm-flow/tasks.md#task-10
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\BackgroundJob;

use OCA\Shillinq\BackgroundJob\ConfirmAppointmentByTokenJob;
use OCA\Shillinq\Kernel\Contracts\ConfirmationTokenServiceInterface;
use OCA\Shillinq\Kernel\Contracts\ObjectTransitionRunnerInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * A queued token confirmation runs off the request path, once, and only for
 * the appointment's active token.
 *
 * @spec openspec/changes/archive/2026-06-14-bookings-confirm-flow/tasks.md#task-10
 */
class ConfirmAppointmentByTokenJobTest extends TestCase {

	/**
	 * The queued arguments.
	 *
	 * @var array<string,string>
	 */
	private const ARGUMENT = [
		'appointmentUuid' => 'uuid-apt-1',
		'appointmentId' => 'APT-1',
		'tokenId' => 'tok-1',
		'confirmedAt' => '2026-05-22T12:30:00Z',
	];

	/**
	 * Run the job over the given active token and transition outcome.
	 *
	 * @param array<string,mixed>|null $activeToken The appointment's active token.
	 * @param \Throwable|null          $refusal     What the transition throws, if anything.
	 *
	 * @return array{transitions: list<array<int,mixed>>, redeemed: list<array<string,mixed>>}
	 */
	private function runJob(?array $activeToken, ?\Throwable $refusal = null): array {
		$calls = ['transitions' => [], 'redeemed' => []];
		$tokens = $this->createMock(originalClassName: ConfirmationTokenServiceInterface::class);
		$tokens->method('findActiveTokenForAppointment')->with('APT-1')->willReturn($activeToken);
		$tokens->method('markRedeemed')->willReturnCallback(
			function (array $token) use (&$calls): array {
				$calls['redeemed'][] = $token;
				return $token;
			}
		);
		$transitions = $this->createMock(originalClassName: ObjectTransitionRunnerInterface::class);
		$transitions->expects($this->never())->method('runOnBehalfOf');
		$transitions->method('runAsSystem')->willReturnCallback(
			function (string $objectId, string $action, array $data) use (&$calls, $refusal): mixed {
				$calls['transitions'][] = [$objectId, $action, $data];
				if ($refusal !== null) {
					throw $refusal;
				}

				return [];
			}
		);

		$job = new ConfirmAppointmentByTokenJob(
			time: $this->createMock(originalClassName: ITimeFactory::class),
			tokens: $tokens,
			transitions: $transitions,
			logger: new NullLogger(),
		);
		$run = new \ReflectionMethod(objectOrMethod: $job, method: 'run');
		$run->invokeArgs(object: $job, args: [self::ARGUMENT]);

		return $calls;
	}//end runJob()

	/**
	 * The active token confirms the appointment as the system and is redeemed.
	 *
	 * @return void
	 */
	public function testTheActiveTokenConfirmsAndIsRedeemed(): void {
		$token = ['tokenId' => 'tok-1', 'status' => 'active'];

		$calls = $this->runJob(activeToken: $token);

		$this->assertSame(
			expected: [['uuid-apt-1', 'confirmViaToken', ['confirmedAt' => '2026-05-22T12:30:00Z', 'confirmationTokenId' => 'tok-1']]],
			actual: $calls['transitions']
		);
		$this->assertSame(expected: [$token], actual: $calls['redeemed']);
	}//end testTheActiveTokenConfirmsAndIsRedeemed()

	/**
	 * A token that is no longer the active one (redeemed by an earlier run,
	 * replaced by a resend) confirms nothing.
	 *
	 * @return void
	 */
	public function testATokenNoLongerActiveConfirmsNothing(): void {
		$nothing = ['transitions' => [], 'redeemed' => []];
		$this->assertSame(expected: $nothing, actual: $this->runJob(activeToken: null));
		$this->assertSame(expected: $nothing, actual: $this->runJob(activeToken: ['tokenId' => 'tok-2', 'status' => 'active']));
	}//end testATokenNoLongerActiveConfirmsNothing()

	/**
	 * A refused transition leaves the token unredeemed.
	 *
	 * @return void
	 */
	public function testARefusedTransitionKeepsTheTokenActive(): void {
		$calls = $this->runJob(activeToken: ['tokenId' => 'tok-1'], refusal: new \RuntimeException(message: 'not allowed from cancelled'));

		$this->assertCount(expectedCount: 1, haystack: $calls['transitions']);
		$this->assertSame(expected: [], actual: $calls['redeemed']);
	}//end testARefusedTransitionKeepsTheTokenActive()
}//end class
