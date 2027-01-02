<?php

/**
 * Coverage tail tests for QualifyingAssetValidator.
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

use OCA\Shillinq\Service\QualifyingAssetValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * A missing S&O declaration number is only an error when it is required.
 */
#[CoversClass(\OCA\Shillinq\Service\QualifyingAssetValidator::class)]
final class QualifyingAssetValidatorCoverageTailTest extends TestCase {

	/**
	 * A missing S&O declaration number is only an error when it is required.
	 *
	 * @return void
	 */
	public function testMissingOptionalDeclarationIsValid(): void {
		$subject = (new ReflectionClass(QualifyingAssetValidator::class))->newInstanceWithoutConstructor();
		$method  = new ReflectionMethod($subject, 'validateSoDeclaration');
		$this->assertSame([], $method->invoke($subject, [], '2026-01-01', false));
		$this->assertSame(['so_verklaring_nummer_required'], $method->invoke($subject, [], '2026-01-01', true));
	}
}
