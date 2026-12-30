<?php

/**
 * Coverage tail tests for AnnualAccountsXbrlBuilder.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Sbr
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

namespace OCA\Shillinq\Tests\Unit\Service\Sbr;

use OCA\Shillinq\Service\Sbr\AnnualAccountsXbrlBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * A non-array concept-map override for the entry point is ignored.
 */
#[CoversClass(\OCA\Shillinq\Service\Sbr\AnnualAccountsXbrlBuilder::class)]
final class AnnualAccountsXbrlBuilderCoverageTailTest extends TestCase {

	/**
	 * A non-array concept-map override for the entry point is ignored.
	 *
	 * @return void
	 */
	public function testNonArrayConceptMapOverridesAreIgnored(): void {
		$subject = (new ReflectionClass(AnnualAccountsXbrlBuilder::class))->newInstanceWithoutConstructor();
		$method  = new ReflectionMethod($subject, 'concepts');
		$defaults = $method->invoke($subject, null, []);
		$this->assertNotSame([], $defaults);
		$taxonomy = ['conceptMap' => [AnnualAccountsXbrlBuilder::ENTRY_POINT => 'not-a-map']];
		$this->assertSame($defaults, $method->invoke($subject, $taxonomy, []));
	}
}
