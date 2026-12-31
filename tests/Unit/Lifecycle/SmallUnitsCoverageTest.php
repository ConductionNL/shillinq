<?php

/**
 * Tests for FirstDenyingGuard, NotificationDispatch::via and VatIdShape.
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use OCA\OpenRegister\Lifecycle\GuardResult;
use OCA\OpenRegister\Lifecycle\LifecycleGuardInterface;
use OCA\Shillinq\Lifecycle\FirstDenyingGuard;
use OCA\Shillinq\Service\NotificationDispatch;
use OCA\Shillinq\Standards\Support\VatIdShape;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Three small units: the guard chain, a dispatch's notification and the VAT id shape.
 */
#[CoversClass(\OCA\Shillinq\Lifecycle\FirstDenyingGuard::class)]
#[CoversClass(\OCA\Shillinq\Service\NotificationDispatch::class)]
#[CoversClass(\OCA\Shillinq\Standards\Support\VatIdShape::class)]
#[UsesClass(\OCA\Shillinq\Service\OpenconnectorNotification::class)]
final class SmallUnitsCoverageTest extends TestCase {

	/**
	 * A guard that answers with the given result and counts its calls.
	 *
	 * @param GuardResult $result The answer.
	 * @param int         $calls  The call counter.
	 *
	 * @return LifecycleGuardInterface
	 */
	private function guard(GuardResult $result, int &$calls): LifecycleGuardInterface {
		$guard = $this->createStub(LifecycleGuardInterface::class);
		$guard->method('check')->willReturnCallback(
			static function () use ($result, &$calls): GuardResult {
				$calls++;
				return $result;
			}
		);

		return $guard;
	}//end guard()

	/**
	 * The first refusal wins and the guards after it do not run; no refusal is an allow.
	 *
	 * @return void
	 */
	public function testFirstDenyingGuardReturnsTheFirstRefusal(): void {
		$first  = 0;
		$second = 0;
		$third  = 0;
		$chain  = new FirstDenyingGuard(
			[
				$this->guard(result: GuardResult::allow(), calls: $first),
				$this->guard(result: GuardResult::deny('Receipt missing.'), calls: $second),
				$this->guard(result: GuardResult::deny('Too late.'), calls: $third),
			]
		);

		$result = $chain->check(object: ['id' => 'claim-1'], action: 'submit', userId: 'anna');

		self::assertFalse($result->isAllowed());
		self::assertSame('Receipt missing.', $result->getMessage());
		self::assertSame([1, 1, 0], [$first, $second, $third]);
		self::assertTrue((new FirstDenyingGuard([]))->check(object: [], action: 'submit', userId: 'anna')->isAllowed());
	}//end testFirstDenyingGuardReturnsTheFirstRefusal()

	/**
	 * A dispatch renders one notification per channel for its recipient and template.
	 *
	 * @return void
	 */
	public function testNotificationDispatchViaAChannel(): void {
		$dispatch = new NotificationDispatch(
			trigger: ['event' => 'booking.confirmed'],
			recipient: ['role' => 'guest', 'address' => 'guest@example.org'],
			template: ['id' => 'tpl-1'],
			booking: ['id' => 'b-1']
		);

		$note = $dispatch->via(channel: 'email', rendered: ['subject' => 'Bevestigd', 'body' => 'Tot dan.']);

		self::assertSame(['email', 'guest@example.org', 'Bevestigd', 'Tot dan.', 'tpl-1'], [$note->channel, $note->recipient, $note->subject, $note->body, $note->templateId]);
		self::assertSame(['email'], $dispatch->channels());

		$bare = (new NotificationDispatch(trigger: [], recipient: [], template: [], booking: []))->via(channel: 'sms', rendered: []);
		self::assertSame(['', '', '', ''], [$bare->recipient, $bare->subject, $bare->body, $bare->templateId]);
	}//end testNotificationDispatchViaAChannel()

	/**
	 * A VAT id is an EU prefix and an alphanumeric body of two or more, separators ignored.
	 *
	 * @return void
	 */
	public function testVatIdShape(): void {
		self::assertTrue(VatIdShape::isWellFormed('NL 8000.12.345.B01'));
		self::assertTrue(VatIdShape::isWellFormed('el123'));
		self::assertFalse(VatIdShape::isWellFormed('US123456'));
		self::assertFalse(VatIdShape::isWellFormed('NL1'));
		self::assertFalse(VatIdShape::isWellFormed(''));
	}//end testVatIdShape()
}//end class
