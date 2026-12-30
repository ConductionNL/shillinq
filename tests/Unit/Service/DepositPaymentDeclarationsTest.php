<?php

/**
 * Unit tests asserting the DepositPayment due date, payment link, refund and widget declarations.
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
 * @spec openspec/specs/bookings-deposits/spec.md (REQ-DP-002, REQ-DP-005, REQ-DP-008, REQ-DP-010)
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use PHPUnit\Framework\TestCase;

/**
 * Verifies the declared behaviour of the DepositPayment schema for the due date, the
 * payment link, the refund on cancellation and the booking-detail widget.
 */
final class DepositPaymentDeclarationsTest extends TestCase {
	/**
	 * Decoded DepositPayment schema.
	 *
	 * @var array<string, mixed>
	 */
	private array $schema;

	/**
	 * Load the DepositPayment schema from the register fragment.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$path = __DIR__ . '/../../../lib/Settings/register.d/50-bookings-deposits.json';
		$content = file_get_contents($path);
		self::assertNotFalse($content, 'fragment file must be readable');
		$fragment = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
		$this->schema = $fragment['components']['schemas']['DepositPayment'];
	}//end setUp()

	/**
	 * The due date is the event date minus dueOffsetDays, and empty without an event date.
	 *
	 * @return void
	 */
	public function testDueDateIsTheEventDateMinusTheOffset(): void {
		$calculation = $this->schema['x-openregister-calculations']['dueDate'];
		self::assertSame(['eventDate', 'dueOffsetDays'], $calculation['dependsOn']);

		$expression = $calculation['expression'];
		self::assertSame([['prop' => 'eventDate'], ['lit' => null]], $expression['if'][0]['eq']);
		self::assertSame(['lit' => null], $expression['if'][1]);

		$dateAdd = $expression['if'][2]['dateAdd'];
		self::assertSame(['prop' => 'eventDate'], $dateAdd['date']);
		self::assertSame('days', $dateAdd['unit']);
		self::assertSame(
			['*' => [['lit' => -1], ['coalesce' => [['prop' => 'dueOffsetDays'], ['lit' => 0]]]]],
			$dateAdd['amount']
		);
	}//end testDueDateIsTheEventDateMinusTheOffset()

	/**
	 * Moving a deposit to pending is refused for a zero amount or an offset outside 0..365.
	 *
	 * @return void
	 */
	public function testRequestPaymentGuardRefusesAnInvalidDepositRule(): void {
		$transition = $this->schema['x-openregister-lifecycle']['transitions']['requestPayment'];
		self::assertSame('draft', $transition['from']);
		self::assertSame('pending', $transition['to']);

		$expressions = array_column($transition['guard']['conditions'], 'expression');
		self::assertSame(['amount > 0', 'dueOffsetDays >= 0 && dueOffsetDays <= 365'], $expressions);
	}//end testRequestPaymentGuardRefusesAnInvalidDepositRule()

	/**
	 * The payment link carries the deposit id, the invoice id and a one hour signed token.
	 *
	 * @return void
	 */
	public function testPaymentLinkEmbedsDepositInvoiceAndSignedToken(): void {
		$calculation = $this->schema['x-openregister-calculations']['paymentLink'];
		$expression = $calculation['expression'];

		self::assertStringContainsString("appUrl('/apps/booking/pay')", $expression);
		self::assertStringContainsString('?deposit=\' + @self.id', $expression);
		self::assertStringContainsString("'&invoice=' + arInvoiceId", $expression);
		self::assertStringContainsString("signedToken(@self.id, 'deposit-pay', 3600)", $expression);
		self::assertSame(['arInvoiceId', 'state'], $calculation['dependsOn']);
	}//end testPaymentLinkEmbedsDepositInvoiceAndSignedToken()

	/**
	 * An authorized or captured deposit is voided with a refund and a credit note.
	 *
	 * @return void
	 */
	public function testCancellationVoidsTheDepositWithARefundAndCreditNote(): void {
		$transitions = $this->schema['x-openregister-lifecycle']['transitions'];

		foreach (['voidFromAuthorized' => 'authorized', 'voidFromCaptured' => 'captured'] as $name => $from) {
			self::assertSame($from, $transitions[$name]['from'], $name);
			self::assertSame('voided', $transitions[$name]['to'], $name);
			self::assertSame('voidedAt', $transitions[$name]['setsTimestamp'], $name);
			self::assertSame('initiateRefund', $transitions[$name]['action']['operation'], $name);
			self::assertSame('CreditNote', $transitions[$name]['action']['targetSchema'], $name);
			self::assertSame('creditNoteId', $transitions[$name]['action']['writesBack'], $name);
		}

		$guard = $transitions['voidFromAuthorized']['action']['guard'];
		self::assertSame("refundPolicy == 'automatic_on_cancellation'", $guard['expression']);
		self::assertSame('queue-operator-refund-request', $guard['elseAction']);

		$policy = $this->schema['properties']['refundPolicy'];
		self::assertSame(['automatic_on_cancellation', 'operator_approval'], $policy['enum']);
		self::assertSame('automatic_on_cancellation', $policy['default']);
	}//end testCancellationVoidsTheDepositWithARefundAndCreditNote()

	/**
	 * The booking-detail widget shows state, amount, due date, the link while pending and the invoice.
	 *
	 * @return void
	 */
	public function testBookingDetailWidgetShowsTheDepositFields(): void {
		$widget = $this->schema['x-openregister-widgets']['depositStatus'];
		$fields = $widget['fields'];

		self::assertSame('DepositPayment', $widget['dataSource']['schema']);
		self::assertSame(['state', 'amount', 'dueDate', 'paymentLink', 'arInvoiceId'], array_keys($fields));
		self::assertSame("state == 'pending'", $fields['paymentLink']['visibleWhen']);
		self::assertSame('action-link', $fields['paymentLink']['type']);
		self::assertSame('relation-link', $fields['arInvoiceId']['type']);
	}//end testBookingDetailWidgetShowsTheDepositFields()
}//end class
