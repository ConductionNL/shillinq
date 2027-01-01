<?php

/**
 * Unit tests for VatSuppletieRefusedException.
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

use OCA\Shillinq\Service\VatSuppletieRefusedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A refusal carries its slug and its caller-facing message.
 */
#[CoversClass(\OCA\Shillinq\Service\VatSuppletieRefusedException::class)]
final class VatSuppletieRefusedExceptionTest extends TestCase {
	/**
	 * The slug and message are kept, and a catch of the parent type still matches.
	 *
	 * @return void
	 */
	public function testItKeepsTheSlugAndTheMessage(): void {
		$refusal = new VatSuppletieRefusedException(slug: 'vat-suppletie-not-prepared', message: 'Prepare the supplementary return before downloading or filing it.');

		$this->assertSame(expected: 'vat-suppletie-not-prepared', actual: $refusal->slug);
		$this->assertSame(expected: 'Prepare the supplementary return before downloading or filing it.', actual: $refusal->getMessage());
		$this->assertInstanceOf(expected: RuntimeException::class, actual: $refusal);
	}//end testItKeepsTheSlugAndTheMessage()
}//end class
