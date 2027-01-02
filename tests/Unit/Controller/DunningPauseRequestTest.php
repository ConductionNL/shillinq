<?php

/**
 * Unit tests for DunningPauseRequest.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Controller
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

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- the helper and mock calls use positional args.

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\DunningPauseRequest;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The request reads its fields from the parameters and says whether it can be acted on.
 */
#[CoversClass(DunningPauseRequest::class)]
final class DunningPauseRequestTest extends TestCase {
	/**
	 * A request built from the given parameters.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return DunningPauseRequest
	 */
	private function requestWith(array $params): DunningPauseRequest {
		$request = $this->createStub(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);

		return new DunningPauseRequest($request, 'alice');
	}//end requestWith()

	/**
	 * Every field is read from the parameters and the pausing user is kept.
	 *
	 * @return void
	 */
	public function testItReadsItsFieldsFromTheParameters(): void {
		$pause = $this->requestWith(
			['invoiceId' => 'inv-1', 'reason' => 'DISPUTED', 'details' => 'Client disputes the amount', 'evidenceRefs' => ['file-1', 'file-2']]
		);

		$this->assertSame(expected: 'inv-1', actual: $pause->invoiceId);
		$this->assertSame(expected: 'DISPUTED', actual: $pause->reason);
		$this->assertSame(expected: 'Client disputes the amount', actual: $pause->details);
		$this->assertSame(expected: 'alice', actual: $pause->pausedBy);
		$this->assertSame(expected: ['file-1', 'file-2'], actual: $pause->evidenceRefs);
	}//end testItReadsItsFieldsFromTheParameters()

	/**
	 * Missing parameters become empty strings and no evidence list.
	 *
	 * @return void
	 */
	public function testMissingParametersAreEmptyAndIncomplete(): void {
		$pause = $this->requestWith([]);

		$this->assertSame(expected: '', actual: $pause->invoiceId);
		$this->assertSame(expected: '', actual: $pause->reason);
		$this->assertSame(expected: '', actual: $pause->details);
		$this->assertNull(actual: $pause->evidenceRefs);
		$this->assertFalse(condition: $pause->isComplete());
	}//end testMissingParametersAreEmptyAndIncomplete()

	/**
	 * Evidence that is not a list is ignored.
	 *
	 * @return void
	 */
	public function testEvidenceThatIsNotAListIsIgnored(): void {
		$pause = $this->requestWith(['invoiceId' => 'inv-1', 'reason' => 'OTHER', 'evidenceRefs' => 'file-1']);

		$this->assertNull(actual: $pause->evidenceRefs);
		$this->assertTrue(condition: $pause->isComplete());
	}//end testEvidenceThatIsNotAListIsIgnored()

	/**
	 * A request is complete only with an invoice and one of the three reasons.
	 *
	 * @param string $invoiceId The invoice id.
	 * @param string $reason    The reason.
	 * @param bool   $expected  Whether the request is complete.
	 *
	 * @return void
	 */
	#[DataProvider('completenessProvider')]
	public function testCompletenessNeedsAnInvoiceAndAKnownReason(string $invoiceId, string $reason, bool $expected): void {
		$this->assertSame(expected: $expected, actual: $this->requestWith(['invoiceId' => $invoiceId, 'reason' => $reason])->isComplete());
	}//end testCompletenessNeedsAnInvoiceAndAKnownReason()

	/**
	 * Invoice and reason combinations with the expected completeness.
	 *
	 * @return array<string, array{string, string, bool}>
	 */
	public static function completenessProvider(): array {
		return [
			'disputed'          => ['inv-1', 'DISPUTED', true],
			'payment plan'      => ['inv-1', 'PAYMENT_PLAN', true],
			'other'             => ['inv-1', 'OTHER', true],
			'no invoice'        => ['', 'DISPUTED', false],
			'unknown reason'    => ['inv-1', 'FORGOT', false],
			'lowercase reason'  => ['inv-1', 'disputed', false],
			'nothing'           => ['', '', false],
		];
	}//end completenessProvider()
}//end class
