<?php

/**
 * Unit tests for ObjectRequestBankMatcher on its own.
 *
 * ObjectRequestBankMatchTest drives the matcher through the bank-line
 * listener. These tests call match() directly for the cases that test does
 * not reach: a reference quoted only in the end-to-end id or the bank's own
 * reference field, a reference in other letter case, and a request that is
 * already partly settled, whose open rest is what a line must pay to confirm.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Bank
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/object-payment-requests/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Bank;

use OCA\Shillinq\Service\Bank\ObjectRequestBankMatcher;
use OCA\Shillinq\Service\ObjectPaymentRequestValidator;
use OCA\Shillinq\Service\PaymentRequestFinder;
use OCA\Shillinq\Service\PaymentSettlementService;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * match() on a store of pending payment requests.
 *
 * @spec openspec/specs/object-payment-requests/spec.md
 */
#[CoversClass(ObjectRequestBankMatcher::class)]
#[UsesClass(\OCA\Shillinq\Service\PaymentRequestFinder::class)]
#[UsesClass(\OCA\Shillinq\Service\PaymentSettlementService::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
final class ObjectRequestBankMatcherTest extends TestCase {

	/**
	 * A reference quoted only in the end-to-end id, or only in the bank's own
	 * reference field, confirms the request just as the remittance text does.
	 *
	 * @return void
	 */
	public function testAReferenceInTheEndToEndIdOrTheReferenceFieldMatches(): void {
		$matcher = $this->matcher([self::request('pr-1', 'WC26-0042')]);

		$byEndToEnd = $matcher->match(['amount' => 85.0, 'remittanceInfo' => 'Anna', 'endToEndRef' => 'WC26-0042']);
		$byRef      = $matcher->match(['amount' => 85.0, 'reference' => 'WC26-0042']);

		self::assertSame(ObjectRequestBankMatcher::DECISION_CONFIRM, $byEndToEnd['decision']);
		self::assertSame('pr-1', $byEndToEnd['requests'][0]['id']);
		self::assertSame(ObjectRequestBankMatcher::DECISION_CONFIRM, $byRef['decision']);
	}//end testAReferenceInTheEndToEndIdOrTheReferenceFieldMatches()

	/**
	 * The bank may change the letter case of the remittance text; the match
	 * does not depend on it, in either direction.
	 *
	 * @return void
	 */
	public function testTheReferenceMatchesInAnyLetterCase(): void {
		$matcher = $this->matcher([self::request('pr-1', 'wc26-0042')]);

		$result = $matcher->match(['amount' => 85.0, 'remittanceInfo' => 'WINTER COURT WC26-0042']);

		self::assertSame(ObjectRequestBankMatcher::DECISION_CONFIRM, $result['decision']);
	}//end testTheReferenceMatchesInAnyLetterCase()

	/**
	 * A request that already has 50.00 of its 85.00 settled is confirmed by a
	 * line of the open 35.00, and only offered as a candidate for the full
	 * 85.00 again.
	 *
	 * @return void
	 */
	public function testAPartlySettledRequestConfirmsOnItsOpenRest(): void {
		$matcher = $this->matcher([self::request('pr-1', 'WC26-0042', ['settlements' => [['amount' => 50.0]]])]);

		$rest = $matcher->match(['amount' => 35.0, 'remittanceInfo' => 'WC26-0042']);
		$full = $matcher->match(['amount' => 85.0, 'remittanceInfo' => 'WC26-0042']);

		self::assertSame(ObjectRequestBankMatcher::DECISION_CONFIRM, $rest['decision']);
		self::assertSame(ObjectRequestBankMatcher::DECISION_CANDIDATE, $full['decision']);
		self::assertCount(1, $full['requests']);
	}//end testAPartlySettledRequestConfirmsOnItsOpenRest()

	/**
	 * An amount within half a cent of the open amount confirms; a cent off
	 * does not.
	 *
	 * @return void
	 */
	public function testTheAmountMustMatchToTheCent(): void {
		$matcher = $this->matcher([self::request('pr-1', 'WC26-0042')]);

		self::assertSame(ObjectRequestBankMatcher::DECISION_CONFIRM, $matcher->match(['amount' => 85.004, 'remittanceInfo' => 'WC26-0042'])['decision']);
		self::assertSame(ObjectRequestBankMatcher::DECISION_CANDIDATE, $matcher->match(['amount' => 84.99, 'remittanceInfo' => 'WC26-0042'])['decision']);
	}//end testTheAmountMustMatchToTheCent()

	/**
	 * A request that is no longer pending is not matched, even when its
	 * reference and amount are on the line.
	 *
	 * @return void
	 */
	public function testARequestThatIsNoLongerPendingIsNotMatched(): void {
		$matcher = $this->matcher([self::request('pr-1', 'WC26-0042', ['state' => 'paid'])]);

		$result = $matcher->match(['amount' => 85.0, 'remittanceInfo' => 'WC26-0042']);

		self::assertSame(['decision' => ObjectRequestBankMatcher::DECISION_NONE, 'requests' => []], $result);
	}//end testARequestThatIsNoLongerPendingIsNotMatched()

	/**
	 * The matcher over an in-memory register holding these requests.
	 *
	 * @param list<array<string,mixed>> $requests The payment requests.
	 *
	 * @return ObjectRequestBankMatcher
	 */
	private function matcher(array $requests): ObjectRequestBankMatcher {
		$store     = new InMemoryObjectServiceStub(['PaymentRequest' => $requests]);
		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');
		$finder = new PaymentRequestFinder(objectService: $store, validator: new ObjectPaymentRequestValidator(), appConfig: $appConfig);

		return new ObjectRequestBankMatcher(finder: $finder, settlements: new PaymentSettlementService());
	}//end matcher()

	/**
	 * A pending event-fee request of 85.00 on an object.
	 *
	 * @param string              $id        The request id.
	 * @param string              $reference Its payment reference.
	 * @param array<string,mixed> $overrides Fields to change.
	 *
	 * @return array<string,mixed>
	 */
	private static function request(string $id, string $reference, array $overrides = []): array {
		return array_merge(
			[
				'id' => $id,
				'subjectKind' => 'object',
				'subject' => ['type' => 'registration', 'register' => 'larpinq', 'schema' => 'Registration', 'id' => 'reg-' . $id],
				'requestType' => 'event-fee',
				'amount' => 85.0,
				'currency' => 'EUR',
				'paymentGateway' => 'mollie',
				'state' => 'pending',
				'description' => 'Winter Court 2026',
				'paymentReference' => $reference,
				'administrationId' => 'adm-1',
			],
			$overrides
		);
	}//end request()
}//end class
