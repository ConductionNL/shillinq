<?php

/**
 * Coverage tail tests for WithdrawalService.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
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

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\Booking\WithdrawalMailer;
use OCA\Shillinq\Service\WithdrawalService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Without a mailer the withdrawal is returned unacknowledged and nothing is saved.
 */
#[CoversClass(\OCA\Shillinq\Service\WithdrawalService::class)]
final class WithdrawalServiceCoverageTailTest extends TestCase {

	/**
	 * Without a mailer the withdrawal is returned unacknowledged and nothing is saved.
	 *
	 * @return void
	 */
	public function testWithoutMailerWithdrawalIsReturnedUnchanged(): void {
		$subject = $this->subject(null);
		$withdrawal = ['id' => 'w-1'];
		$this->assertSame($withdrawal, $this->invoke($subject, $withdrawal));
	}

	/**
	 * An acknowledged withdrawal without an id is stamped but not saved.
	 *
	 * @return void
	 */
	public function testAcknowledgedWithdrawalWithoutIdIsStampedNotSaved(): void {
		$mailer = $this->createMock(WithdrawalMailer::class);
		$mailer->expects($this->once())->method('acknowledge')->willReturn(true);
		$result = $this->invoke($this->subject($mailer), ['status' => 'withdrawn']);
		$this->assertSame(['status' => 'withdrawn', 'acknowledgedAt' => '2026-12-01T00:00:00+00:00'], $result);
	}

	/**
	 * Build the service with only its mailer set.
	 *
	 * @param WithdrawalMailer|null $mailer The mailer.
	 *
	 * @return WithdrawalService
	 */
	private function subject(?WithdrawalMailer $mailer): WithdrawalService {
		$subject = (new ReflectionClass(WithdrawalService::class))->newInstanceWithoutConstructor();
		\Closure::bind(function ($m): void {
			$this->mailer = $m;
		}, $subject, WithdrawalService::class)($mailer);
		return $subject;
	}

	/**
	 * Call acknowledge() with an objects double that must never be used.
	 *
	 * @param WithdrawalService    $subject    The service.
	 * @param array<string, mixed> $withdrawal The withdrawal.
	 *
	 * @return array<string, mixed>
	 */
	private function invoke(WithdrawalService $subject, array $withdrawal): array {
		$objects = new class {
			public function __call(string $name, array $args): mixed {
				throw new \LogicException('objects must not be used: ' . $name);
			}
		};
		$method = new ReflectionMethod($subject, 'acknowledge');
		$booking = [
			'appointment' => ['id' => 'a-1'],
			'withdrawal' => $withdrawal,
			'now' => new \DateTimeImmutable('2026-12-01T00:00:00+00:00'),
		];
		return $method->invoke($subject, $objects, $booking);
	}
}
