<?php

/**
 * Unit tests for TokenConfirmationRunner.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Service\Booking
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

namespace OCA\Shillinq\Tests\Unit\Service\Booking;

use OCA\Shillinq\BackgroundJob\ConfirmAppointmentByTokenJob;
use OCA\Shillinq\Kernel\Contracts\ObjectTransitionRunnerInterface;
use OCA\Shillinq\Service\Booking\TokenConfirmationRunner;
use OCP\BackgroundJob\IJobList;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

/**
 * A token confirmation runs on behalf of the token's issuer, or is queued;
 * it never runs as the system here.
 *
 * @spec openspec/changes/archive/2026-06-14-bookings-confirm-flow/tasks.md#task-10
 */
class TokenConfirmationRunnerTest extends TestCase {

	/**
	 * Confirm one token and record what reached the engine and the job list.
	 *
	 * @param array<string,mixed> $token  The validated token.
	 * @param IUser|null          $issuer What the user manager answers.
	 *
	 * @return array{outcome: array<string,mixed>, transitions: list<array<int,mixed>>, jobs: list<array<int,mixed>>, lookups: list<string>}
	 */
	private function confirmed(array $token, ?IUser $issuer): array {
		$seen = ['transitions' => [], 'jobs' => [], 'lookups' => []];
		$transitions = $this->createMock(originalClassName: ObjectTransitionRunnerInterface::class);
		$transitions->expects($this->never())->method('runAsSystem');
		$transitions->method('runOnBehalfOf')->willReturnCallback(
			function (IUser $actor, string $objectId, string $action, array $data) use (&$seen): array {
				$seen['transitions'][] = [$actor, $objectId, $action, $data];
				return ['status' => 'confirmed'];
			}
		);
		$users = $this->createMock(originalClassName: IUserManager::class);
		$users->method('get')->willReturnCallback(
			function (string $uid) use (&$seen, $issuer): ?IUser {
				$seen['lookups'][] = $uid;
				return $issuer;
			}
		);
		$jobs = $this->createMock(originalClassName: IJobList::class);
		$jobs->method('add')->willReturnCallback(
			function (string $job, mixed $argument) use (&$seen): void {
				$seen['jobs'][] = [$job, $argument];
			}
		);

		$outcome = (new TokenConfirmationRunner(transitions: $transitions, users: $users, jobs: $jobs))
			->confirm(token: $token, appointmentId: 'APT-1', appointmentUuid: 'uuid-apt-1', confirmedAt: '2026-05-22T12:30:00Z');

		return ['outcome' => $outcome] + $seen;
	}//end confirmed()

	/**
	 * A token issued for a user confirms on that user's behalf.
	 *
	 * @return void
	 */
	public function testTheIssuerConfirms(): void {
		$issuer = $this->createMock(originalClassName: IUser::class);

		$seen = $this->confirmed(token: ['tokenId' => 'tok-1', 'createdBy' => 'scheduler'], issuer: $issuer);

		self::assertSame(expected: ['queued' => false, 'saved' => ['status' => 'confirmed']], actual: $seen['outcome']);
		self::assertSame(
			expected: [[$issuer, 'uuid-apt-1', 'confirmViaToken', ['confirmedAt' => '2026-05-22T12:30:00Z', 'confirmationTokenId' => 'tok-1']]],
			actual: $seen['transitions']
		);
		self::assertSame(expected: [], actual: $seen['jobs']);
	}//end testTheIssuerConfirms()

	/**
	 * A token without issuer, or with one that is gone, is queued.
	 *
	 * @return void
	 */
	public function testWithoutAnIssuerTheConfirmationIsQueued(): void {
		$job = [
			ConfirmAppointmentByTokenJob::class,
			['appointmentUuid' => 'uuid-apt-1', 'appointmentId' => 'APT-1', 'tokenId' => 'tok-1', 'confirmedAt' => '2026-05-22T12:30:00Z'],
		];

		foreach ([['tokenId' => 'tok-1', 'createdBy' => 'system'], ['tokenId' => 'tok-1', 'createdBy' => ' '], ['tokenId' => 'tok-1']] as $token) {
			$seen = $this->confirmed(token: $token, issuer: $this->createMock(originalClassName: IUser::class));
			self::assertSame(expected: ['queued' => true, 'saved' => null], actual: $seen['outcome']);
			self::assertSame(expected: [$job], actual: $seen['jobs']);
			self::assertSame(expected: [], actual: $seen['lookups'], message: 'no user is looked up for a token without issuer');
		}

		$gone = $this->confirmed(token: ['tokenId' => 'tok-1', 'createdBy' => 'left'], issuer: null);
		self::assertSame(expected: ['left'], actual: $gone['lookups']);
		self::assertSame(expected: [], actual: $gone['transitions']);
		self::assertSame(expected: [$job], actual: $gone['jobs']);
	}//end testWithoutAnIssuerTheConfirmationIsQueued()
}//end class
