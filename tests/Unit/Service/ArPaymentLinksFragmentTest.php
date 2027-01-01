<?php

/**
 * Unit tests for the ar-invoice-payment-links register fragment.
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
 * @spec openspec/specs/ar-invoice-payment-links/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use PHPUnit\Framework\TestCase;

/**
 * Verifies the ar-invoice-payment-links fragment is valid JSON, declares the
 * PaymentRequest schema with audit-trail + lifecycle + paymentLink calculation
 * + canonical-dialect notifications, and stores NO PCI fields (REQ-APL-001..007).
 */
final class ArPaymentLinksFragmentTest extends TestCase {
	/**
	 * Absolute path to the change fragment.
	 *
	 * @var string
	 */
	private string $fragmentPath = __DIR__ . '/../../../lib/Settings/register.d/ar-invoice-payment-links.json';

	/**
	 * Decode the fragment.
	 *
	 * @return array<string, mixed>
	 */
	private function fragment(): array {
		$data = json_decode((string)file_get_contents($this->fragmentPath), true);
		self::assertSame(JSON_ERROR_NONE, json_last_error(), json_last_error_msg());
		self::assertIsArray($data);
		return $data;
	}//end fragment()

	/**
	 * The fragment file is present and valid JSON with the PaymentRequest schema.
	 *
	 * @return void
	 */
	public function testFragmentIsValidJson(): void {
		self::assertFileExists($this->fragmentPath);
		$data = $this->fragment();
		self::assertArrayHasKey('schemas', $data['components']);
		self::assertArrayHasKey('PaymentRequest', $data['components']['schemas']);
	}//end testFragmentIsValidJson()

	/**
	 * PaymentRequest carries an enabled audit-trail (REQ-APL-001).
	 *
	 * @return void
	 */
	public function testPaymentRequestHasAuditTrail(): void {
		$schema = $this->fragment()['components']['schemas']['PaymentRequest'];
		self::assertArrayHasKey('x-openregister-audit-trail', $schema);
		self::assertTrue($schema['x-openregister-audit-trail']['enabled']);
	}//end testPaymentRequestHasAuditTrail()

	/**
	 * The lifecycle declares the REQ-APL states and key transitions.
	 *
	 * @return void
	 */
	public function testLifecycleStatesAndTransitions(): void {
		$lc = $this->fragment()['components']['schemas']['PaymentRequest']['x-openregister-lifecycle'];
		self::assertSame('state', $lc['field']);
		self::assertSame('pending', $lc['initialState']);

		foreach (['pending', 'authorized', 'captured', 'captured_unapplied', 'failed', 'expired', 'voided'] as $state) {
			self::assertArrayHasKey($state, $lc['states'], "Lifecycle must declare state $state");
		}

		foreach (['authorize', 'capture', 'markUnapplied', 'fail', 'expire', 'void'] as $transition) {
			self::assertArrayHasKey($transition, $lc['transitions'], "Lifecycle must declare transition $transition");
		}

		// capture settles the invoice; markUnapplied is the exception path.
		self::assertSame('captured', $lc['transitions']['capture']['to']);
		self::assertSame('captured_unapplied', $lc['transitions']['markUnapplied']['to']);
		self::assertSame('voided', $lc['transitions']['void']['to']);
	}//end testLifecycleStatesAndTransitions()

	/**
	 * The paymentLink declarative calculation is present (REQ-APL-002).
	 *
	 * @return void
	 */
	public function testPaymentLinkCalculationPresent(): void {
		$schema = $this->fragment()['components']['schemas']['PaymentRequest'];
		self::assertArrayHasKey('x-openregister-calculations', $schema);
		self::assertArrayHasKey('paymentLink', $schema['x-openregister-calculations']);
		$calc = $schema['x-openregister-calculations']['paymentLink'];
		// Resolved by OpenConnector — no app-side URL construction.
		self::assertTrue(($calc['x-openconnector-resolved'] ?? false));
		// Visible only while pending (REQ-APL-002).
		self::assertArrayHasKey('visibleWhen', $calc);
	}//end testPaymentLinkCalculationPresent()

	/**
	 * Two notification rules in the canonical ADR-031 dialect (REQ-APL-007):
	 * updated-trigger + condition + recipients array + bilingual subject.
	 *
	 * @return void
	 */
	public function testNotificationsUseCanonicalDialect(): void {
		$schema = $this->fragment()['components']['schemas']['PaymentRequest'];
		self::assertArrayHasKey('x-openregister-notifications', $schema);
		$rules = $schema['x-openregister-notifications'];

		self::assertArrayHasKey('paymentReceived', $rules);
		self::assertArrayHasKey('paymentFailed', $rules);
		self::assertCount(2, $rules);

		foreach (['paymentReceived' => 'captured', 'paymentFailed' => 'failed'] as $name => $expectedValue) {
			$rule = $rules[$name];
			// Canonical updated-trigger dialect.
			self::assertSame('updated', $rule['trigger']['type'], "$name must use trigger.type=updated");
			self::assertSame('state', $rule['trigger']['condition']['field']);
			self::assertSame('equals', $rule['trigger']['condition']['operator']);
			self::assertSame($expectedValue, $rule['trigger']['condition']['value']);

			// Recipients array + bilingual subject.
			self::assertIsArray($rule['recipients']);
			self::assertNotEmpty($rule['recipients']);
			self::assertArrayHasKey('nl', $rule['subject']);
			self::assertArrayHasKey('en', $rule['subject']);

			// No legacy object.create dialect / title / message keys.
			self::assertArrayNotHasKey('title', $rule);
			self::assertArrayNotHasKey('message', $rule);
			self::assertNotSame('object.create', ($rule['trigger']['type'] ?? ''));
		}
	}//end testNotificationsUseCanonicalDialect()

	/**
	 * No legacy object.create notification dialect anywhere in the fragment.
	 *
	 * @return void
	 */
	public function testNoLegacyNotificationDialect(): void {
		$raw = (string)file_get_contents($this->fragmentPath);
		self::assertStringNotContainsString('object.create', $raw, 'Legacy notification dialect must not appear');
	}//end testNoLegacyNotificationDialect()

	/**
	 * No PCI fields are stored on PaymentRequest (REQ-APL-001).
	 *
	 * @return void
	 */
	public function testNoPciFields(): void {
		$props = $this->fragment()['components']['schemas']['PaymentRequest']['properties'];

		foreach (['cardNumber', 'cvv', 'cvc', 'pan', 'cardholderName', 'iban', 'token', 'authorizationToken'] as $pci) {
			self::assertArrayNotHasKey($pci, $props, "PCI field $pci must NOT be stored");
		}

		// Only opaque references are present.
		self::assertArrayHasKey('paymentIntentId', $props);
		self::assertArrayHasKey('settlementReference', $props);
	}//end testNoPciFields()

	/**
	 * Required fields per REQ-APL-001, minus `invoiceReference`, which
	 * `case-payment-requests` made conditional on `subjectKind = invoice`
	 * (REQ-SOPR-001). The condition itself lives in
	 * ObjectPaymentRequestValidator, because a flat `required` array cannot
	 * express it and a register that demanded an invoice would refuse every
	 * request standing on a case.
	 *
	 * @return void
	 */
	public function testRequiredFields(): void {
		$schema = $this->fragment()['components']['schemas']['PaymentRequest'];
		$required = $schema['required'];
		foreach (['amount', 'currency', 'paymentGateway', 'state'] as $field) {
			self::assertContains($field, $required, "$field must be required");
		}

		// paymentGateway enum is exactly mollie / stripe.
		self::assertSame(['mollie', 'stripe'], $schema['properties']['paymentGateway']['enum']);
	}//end testRequiredFields()

	/**
	 * Demo seed objects are present spanning pending / captured / failed.
	 *
	 * @return void
	 */
	public function testSeedObjectsSpanStates(): void {
		$objects = $this->fragment()['components']['objects'];
		self::assertGreaterThanOrEqual(2, count($objects));

		$states = array_map(static fn (array $o): string => (string)($o['state'] ?? ''), $objects);
		self::assertContains('pending', $states);
		self::assertContains('captured', $states);
	}//end testSeedObjectsSpanStates()
	/**
	 * PaymentRequest carries the object-request properties, so a request can
	 * stand on a case rather than an invoice (REQ-SOPR-001).
	 *
	 * @return void
	 */
	public function testPaymentRequestCarriesTheObjectRequestProperties(): void {
		$properties = $this->fragment()['components']['schemas']['PaymentRequest']['properties'];

		foreach (['subjectKind', 'subject', 'requestType', 'description', 'debtor', 'dueAt', 'revenueAccount'] as $property) {
			self::assertArrayHasKey($property, $properties, $property . ' is missing from PaymentRequest');
		}

		self::assertSame(['invoice', 'object'], $properties['subjectKind']['enum']);
		self::assertSame('invoice', $properties['subjectKind']['default']);
		self::assertSame(['leges', 'dwangsom', 'deposit', 'other', 'contribution', 'event-fee'], $properties['requestType']['enum']);
	}//end testPaymentRequestCarriesTheObjectRequestProperties()

	/**
	 * PaymentRequest carries the transfer reference, the invoice flag and the
	 * receipt stamp, all optional (REQ-ORS-002, REQ-ORS-005).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-receivables-object-request-settlement/specs/object-payment-requests/spec.md (REQ-ORS-002)
	 */
	public function testPaymentRequestCarriesTheSettlementProperties(): void {
		$schema = $this->fragment()['components']['schemas']['PaymentRequest'];
		$properties = $schema['properties'];

		self::assertSame('string', ($properties['paymentReference']['type'] ?? null));
		self::assertSame(6, ($properties['paymentReference']['minLength'] ?? null));
		self::assertSame('boolean', ($properties['invoiceRequested']['type'] ?? null));
		self::assertFalse(($properties['invoiceRequested']['default'] ?? null));
		self::assertSame('string', ($properties['receiptSentAt']['type'] ?? null));
		self::assertSame('date-time', ($properties['receiptSentAt']['format'] ?? null));
		self::assertTrue(($properties['receiptSentAt']['nullable'] ?? false));
		foreach (['paymentReference', 'invoiceRequested', 'receiptSentAt'] as $property) {
			self::assertNotContains($property, $schema['required']);
		}
	}//end testPaymentRequestCarriesTheSettlementProperties()

	/**
	 * The subject is a semantic reference (ADR-048): four parts, no app slug.
	 *
	 * @return void
	 */
	public function testTheSubjectIsASemanticReference(): void {
		$subject = $this->fragment()['components']['schemas']['PaymentRequest']['properties']['subject'];

		self::assertSame('object', $subject['type']);
		foreach (['type', 'register', 'schema', 'id'] as $part) {
			self::assertArrayHasKey($part, $subject['properties'], 'the subject does not name ' . $part);
		}
	}//end testTheSubjectIsASemanticReference()

	/**
	 * `invoiceReference` is no longer unconditionally required: an object request
	 * has no invoice behind it, and a flat required list would refuse every one
	 * of them at the register (REQ-SOPR-001).
	 *
	 * @return void
	 */
	public function testInvoiceReferenceIsNoLongerUnconditionallyRequired(): void {
		$schema = $this->fragment()['components']['schemas']['PaymentRequest'];

		self::assertNotContains('invoiceReference', $schema['required']);
		self::assertContains('amount', $schema['required']);
		self::assertContains('state', $schema['required']);
	}//end testInvoiceReferenceIsNoLongerUnconditionallyRequired()

	/**
	 * A request without an invoice carries its debtor's customer as a flat,
	 * globally unique reference, so the portal can scope it: portaliq compares
	 * a flat row field and cannot reach `debtor.customerMasterId`
	 * (REQ-SPPI-008). Seeded requests without an invoice that name a debtor
	 * customer carry it; invoice-backed seeds do not.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-payment-initiation/spec.md (REQ-SPPI-008)
	 */
	public function testARequestWithoutAnInvoiceDeclaresItsCustomer(): void {
		$fragment = $this->fragment();
		$schema = $fragment['components']['schemas']['PaymentRequest'];
		$customerId = ($schema['properties']['customerId'] ?? []);

		self::assertSame('0.9.0', $schema['version']);
		self::assertSame('string', ($customerId['type'] ?? null));
		self::assertSame('uuid', ($customerId['format'] ?? null));
		self::assertSame('CustomerMaster', ($customerId['$ref'] ?? null));
		self::assertTrue(($customerId['nullable'] ?? false));
		self::assertNotContains('customerId', $schema['required']);

		foreach ((array)($fragment['components']['objects'] ?? []) as $object) {
			if (($object['@self']['schema'] ?? '') !== 'PaymentRequest' || (string)($object['invoiceReference'] ?? '') === '') {
				continue;
			}

			self::assertArrayNotHasKey('customerId', $object, $object['@self']['slug'] . ' is invoice-backed and must not carry customerId');
		}
	}//end testARequestWithoutAnInvoiceDeclaresItsCustomer()
	/**
	 * Scenario: A payment attempt is recorded.
	 *
	 * A new request starts in `pending` and its schema stores the invoice reference, the amount, the currency
	 * and the gateway, with no field that could hold card data.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ar-invoice-payment-links/spec.md#scenario-a-payment-attempt-is-recorded
	 */
	public function testAPaymentAttemptIsRecordedAsAPendingRequestWithoutCardData(): void {
		$schema = $this->fragment()['components']['schemas']['PaymentRequest'];

		self::assertSame('pending', $schema['x-openregister-lifecycle']['initialState']);
		foreach (['invoiceReference', 'amount', 'currency', 'paymentGateway'] as $field) {
			self::assertArrayHasKey($field, $schema['properties'], "a payment request stores $field");
		}

		foreach (array_keys($schema['properties']) as $name) {
			self::assertDoesNotMatchRegularExpression('/card|cvv|cvc|^pan$|expiryMonth|expiryYear/i', $name, "$name could hold card data");
		}
	}//end testAPaymentAttemptIsRecordedAsAPendingRequestWithoutCardData()

	/**
	 * Scenario: Finance hears about a payment.
	 *
	 * When a request becomes `captured`, the finance group is told "Payment received for invoice" with the
	 * request's invoice reference.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ar-invoice-payment-links/spec.md#scenario-finance-hears-about-a-payment
	 */
	public function testTheFinanceGroupHearsThatAPaymentWasReceivedForTheInvoice(): void {
		$rule = $this->fragment()['components']['schemas']['PaymentRequest']['x-openregister-notifications']['paymentReceived'];

		self::assertSame('captured', $rule['trigger']['condition']['value']);
		self::assertTrue($rule['enabled']);

		$groups = [];
		foreach ($rule['recipients'] as $recipient) {
			if (($recipient['kind'] ?? '') === 'groups') {
				$groups = array_merge($groups, $recipient['groups']);
			}
		}

		self::assertContains('shillinq-finance', $groups);
		self::assertSame('Payment received for invoice {{invoiceReference}}', $rule['subject']['en']);
	}//end testTheFinanceGroupHearsThatAPaymentWasReceivedForTheInvoice()

}//end class
