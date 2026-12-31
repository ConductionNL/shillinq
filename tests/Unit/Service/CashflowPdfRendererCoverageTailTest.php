<?php

/**
 * Coverage tail tests for CashflowPdfRenderer.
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

use OCA\Shillinq\Service\CashflowPdfRenderer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * No lines still render one empty page.
 */
#[CoversClass(\OCA\Shillinq\Service\CashflowPdfRenderer::class)]
final class CashflowPdfRendererCoverageTailTest extends TestCase {

	/**
	 * No lines still render one empty page.
	 *
	 * @return void
	 */
	public function testNoLinesStillYieldsOneEmptyPage(): void {
		$subject = (new ReflectionClass(CashflowPdfRenderer::class))->newInstanceWithoutConstructor();
		$method  = new ReflectionMethod($subject, 'paginate');
		$this->assertSame([[]], $method->invoke($subject, []));
		$this->assertSame([['a']], $method->invoke($subject, ['a']));
	}
}
