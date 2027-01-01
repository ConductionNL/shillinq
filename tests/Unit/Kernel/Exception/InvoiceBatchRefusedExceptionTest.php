<?php

/**
 * Unit tests for InvoiceBatchRefusedException.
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

use InvalidArgumentException;
use OCA\Shillinq\Kernel\Exception\InvoiceBatchRefusedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A refusal carries its slug and its caller-facing message.
 */
#[CoversClass(\OCA\Shillinq\Kernel\Exception\InvoiceBatchRefusedException::class)]
final class InvoiceBatchRefusedExceptionTest extends TestCase {
	/**
	 * The slug and message are kept, and a catch of the parent type still matches.
	 *
	 * @return void
	 */
	public function testItKeepsTheSlugAndTheMessage(): void {
		$refusal = new InvoiceBatchRefusedException(slug: 'invoice-batch-no-charge', message: 'A batch needs a charge: an invoice date and at least one line.');

		$this->assertSame(expected: 'invoice-batch-no-charge', actual: $refusal->slug);
		$this->assertSame(expected: 'A batch needs a charge: an invoice date and at least one line.', actual: $refusal->getMessage());
		$this->assertInstanceOf(expected: InvalidArgumentException::class, actual: $refusal);
	}//end testItKeepsTheSlugAndTheMessage()
}//end class
