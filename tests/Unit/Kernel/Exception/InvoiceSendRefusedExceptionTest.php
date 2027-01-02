<?php

/**
 * Unit tests for InvoiceSendRefusedException.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Kernel\Exception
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

namespace OCA\Shillinq\Tests\Unit\Kernel\Exception;

use DomainException;
use OCA\Shillinq\Kernel\Exception\InvoiceSendRefusedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A refused invoice send carries its slug and its caller-facing message.
 */
#[CoversClass(\OCA\Shillinq\Kernel\Exception\InvoiceSendRefusedException::class)]
final class InvoiceSendRefusedExceptionTest extends TestCase {
	/**
	 * The slug and message are kept, and older DomainException catches still match.
	 *
	 * @return void
	 */
	public function testItKeepsTheSlugAndTheMessage(): void {
		$refusal = new InvoiceSendRefusedException(slug: 'invoice-not-issued', message: 'Only an issued invoice can be sent.');

		$this->assertSame(expected: 'invoice-not-issued', actual: $refusal->slug);
		$this->assertSame(expected: 'Only an issued invoice can be sent.', actual: $refusal->getMessage());
		$this->assertInstanceOf(expected: DomainException::class, actual: $refusal);
	}//end testItKeepsTheSlugAndTheMessage()
}//end class
