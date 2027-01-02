<?php

/**
 * SmallValueHelpersTest — four small helpers: payment term days, VAT code aliases, money-in lines and notification audit records.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-accounts-receivable-core/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\Ledger\Booking\BankPosting;
use OCA\Shillinq\Service\NotificationDispatch;
use OCA\Shillinq\Service\PaymentTerm;
use OCA\Shillinq\Service\Tax\VatTariffResolver;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\PaymentTerm::validDays, Tax\VatTariffResolver::canonicalCode, Ledger\Booking\BankPosting::isMoneyIn and NotificationDispatch::auditRecord.
 */
final class SmallValueHelpersTest extends TestCase {

	/**
	 * @return array<string, array{mixed, int|null}>
	 */
	public static function termDays(): array {
		return [
			'zero days'          => [0, 0],
			'thirty days'        => [30, 30],
			'numeric text'       => ['14', 14],
			'the maximum'        => [PaymentTerm::MAX_DAYS, PaymentTerm::MAX_DAYS],
			'over the maximum'   => [PaymentTerm::MAX_DAYS + 1, null],
			'negative'           => [-1, null],
			'blank text'         => ['   ', null],
			'text'               => ['soon', null],
			'a fraction'         => [7.5, null],
			'null'               => [null, null],
		];
	}

	#[DataProvider('termDays')]
	public function testOnlyWholeDaysWithinTheRangeAreAValidTerm(mixed $value, ?int $expected): void {
		$term = new PaymentTerm($this->createMock(IAppConfig::class));

		$this->assertSame($expected, $term->validDays($value));
	}

	public function testALegacyVatCodeBecomesItsCurrentCodeWhateverItsCase(): void {
		$this->assertSame('high', VatTariffResolver::canonicalCode('BTW21'));
		$this->assertSame('low', VatTariffResolver::canonicalCode(' btw9 '));
		$this->assertSame('zero', VatTariffResolver::canonicalCode('Btw0'));
		$this->assertSame('reverse-charge', VatTariffResolver::canonicalCode('VERLEGD'));
	}

	public function testACurrentOrUnknownVatCodeIsKeptTrimmed(): void {
		$this->assertSame('high', VatTariffResolver::canonicalCode('high'));
		$this->assertSame('special-9', VatTariffResolver::canonicalCode(' special-9 '));
	}

	public function testOnlyAPositiveAmountIsMoneyIn(): void {
		$this->assertTrue((new BankPosting(['amount' => 12.5], '1100'))->isMoneyIn());
		$this->assertTrue((new BankPosting(['amount' => '0.01'], '1100'))->isMoneyIn());
		$this->assertFalse((new BankPosting(['amount' => -12.5], '1100'))->isMoneyIn());
		$this->assertFalse((new BankPosting(['amount' => 0], '1100'))->isMoneyIn());
		$this->assertFalse((new BankPosting(['amount' => 0.004], '1100'))->isMoneyIn(), 'less than half a cent rounds to nothing');
		$this->assertFalse((new BankPosting([], '1100'))->isMoneyIn());
	}

	public function testTheAuditRecordNamesTheTriggerBookingRecipientChannelAndRetries(): void {
		$dispatch = new NotificationDispatch(
			['name' => 'confirmation', 'eventType' => 'booking.created'],
			['address' => 'klant@example.nl', 'channels' => ['email']],
			['name' => 'confirmation-nl'],
			['id' => 'bk-1']
		);

		$this->assertSame(
			[
				'triggerName'  => 'confirmation',
				'triggerType'  => 'booking.created',
				'bookingId'    => 'bk-1',
				'recipient'    => 'klant@example.nl',
				'channel'      => 'email',
				'templateName' => 'confirmation-nl',
				'retryCount'   => 2,
			],
			$dispatch->auditRecord('email', 2)
		);
	}

	public function testTheAuditRecordOfAnEmptyDispatchIsBlankNotAnError(): void {
		$record = (new NotificationDispatch([], [], [], []))->auditRecord('sms', 0);

		$this->assertSame(['triggerName' => '', 'triggerType' => '', 'bookingId' => '', 'recipient' => '', 'channel' => 'sms', 'templateName' => '', 'retryCount' => 0], $record);
	}
}
