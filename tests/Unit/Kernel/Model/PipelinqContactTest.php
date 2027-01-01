<?php

/**
 * Unit tests for the PipelinqContact DTO.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Kernel\Model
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

namespace OCA\Shillinq\Tests\Unit\Kernel\Model;

use OCA\Shillinq\Kernel\Model\PipelinqContact;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Field coercion and round-trips of PipelinqContact.
 */
#[CoversClass(\OCA\Shillinq\Kernel\Model\PipelinqContact::class)]
final class PipelinqContactTest extends TestCase {

	/**
	 * API payload fields are trimmed; non-string fields become empty.
	 *
	 * @return void
	 */
	public function testApiPayloadFieldsAreTrimmedAndNonStringsDropped(): void {
		$contact = PipelinqContact::fromApiPayload(
			externalId: 'c-1',
			payload: ['legalName' => ' Acme BV ', 'email' => 42, 'phone' => ['x'], 'kvkNumber' => null]
		);

		self::assertSame('Acme BV', $contact->legalName);
		self::assertSame('', $contact->email);
		self::assertSame('', $contact->phone);
		self::assertSame('', $contact->kvkNumber);
		self::assertTrue($contact->isFound());
	}//end testApiPayloadFieldsAreTrimmedAndNonStringsDropped()

	/**
	 * toArray() and fromArray() round-trip, including the not-found flag.
	 *
	 * @return void
	 */
	public function testArrayRoundTripKeepsTheFoundFlag(): void {
		$missing = PipelinqContact::fromArray(data: PipelinqContact::notFound(externalId: 'c-2')->toArray());
		self::assertSame('c-2', $missing->externalId);
		self::assertFalse($missing->isFound());

		$cached = PipelinqContact::fromArray(data: ['externalId' => 7, 'address' => ' Dam 1 ']);
		self::assertSame('', $cached->externalId);
		self::assertSame('Dam 1', $cached->address);
		self::assertTrue($cached->isFound());
	}//end testArrayRoundTripKeepsTheFoundFlag()
}//end class
