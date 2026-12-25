<?php

/**
 * SigningConclusionTest — a concluded signing request written onto a finance object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Signing
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Signing;

use OCA\Shillinq\Service\Signing\SigningConclusion;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\Signing\SigningConclusion.
 */
#[CoversClass(SigningConclusion::class)]
final class SigningConclusionTest extends TestCase {

	/**
	 * A new conclusion keeps outcome and request and leaves optional fields unset.
	 *
	 * @return void
	 */
	public function testDefaults(): void {
		$conclusion = new SigningConclusion(outcome: 'signed', signingRequestRef: 'sr-1');

		self::assertSame(expected: 'signed', actual: $conclusion->outcome);
		self::assertSame(expected: 'sr-1', actual: $conclusion->signingRequestRef);
		self::assertNull(actual: $conclusion->signingProvider);
		self::assertNull(actual: $conclusion->signingLevel);
		self::assertNull(actual: $conclusion->signedDocumentRef);
		self::assertNull(actual: $conclusion->consequence);
		self::assertSame(expected: '', actual: $conclusion->subjectSchema);
	}//end testDefaults()

	/**
	 * Only the request and status are written when optional fields are null.
	 *
	 * @return void
	 */
	public function testWriteOntoLeavesUnsetFieldsUnwritten(): void {
		$conclusion = new SigningConclusion(outcome: 'declined', signingRequestRef: 'sr-1');
		$object = $conclusion->writeOnto(financeObject: ['id' => 'o-1', 'signingLevel' => 'kept']);

		self::assertSame(
			expected: ['id' => 'o-1', 'signingLevel' => 'kept', 'signingRequestRef' => 'sr-1', 'signingStatus' => 'declined'],
			actual: $object
		);
		self::assertArrayNotHasKey(key: 'signingProvider', array: $object);
		self::assertArrayNotHasKey(key: 'signedDocumentRef', array: $object);
	}//end testWriteOntoLeavesUnsetFieldsUnwritten()

	/**
	 * Set optional fields are written.
	 *
	 * @return void
	 */
	public function testWriteOntoWritesSetFields(): void {
		$conclusion = new SigningConclusion(outcome: 'signed', signingRequestRef: 'sr-1');
		$conclusion->signingProvider = 'prov';
		$conclusion->signingLevel = 'QES';
		$conclusion->signedDocumentRef = '/f/doc.pdf';
		$object = $conclusion->writeOnto(financeObject: []);

		self::assertSame(expected: 'prov', actual: $object['signingProvider']);
		self::assertSame(expected: 'QES', actual: $object['signingLevel']);
		self::assertSame(expected: '/f/doc.pdf', actual: $object['signedDocumentRef']);
		self::assertSame(expected: 'signed', actual: $object['signingStatus']);
	}//end testWriteOntoWritesSetFields()
}//end class
