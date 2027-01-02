<?php

/**
 * Coverage tail tests for ArInvoiceIcpPdfRenderer.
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

use OCA\Shillinq\Service\ArInvoiceIcpPdfRenderer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * A non-array icpContext is treated as empty.
 */
#[CoversClass(\OCA\Shillinq\Service\ArInvoiceIcpPdfRenderer::class)]
final class ArInvoiceIcpPdfRendererCoverageTailTest extends TestCase {

	/**
	 * A non-array icpContext is treated as empty.
	 *
	 * @return void
	 */
	public function testNonArrayIcpContextIsEmpty(): void {
		$subject = (new ReflectionClass(ArInvoiceIcpPdfRenderer::class))->newInstanceWithoutConstructor();
		$method  = new ReflectionMethod($subject, 'extractIcpContext');
		$this->assertSame([], $method->invoke($subject, ['icpContext' => 'NL123']));
		$this->assertSame(['a' => 1], $method->invoke($subject, ['icpContext' => ['a' => 1]]));
	}
}
