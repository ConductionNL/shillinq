<?php

/**
 * Coverage tail tests for LegislationPackSeeder.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Jurisdiction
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

namespace OCA\Shillinq\Tests\Unit\Service\Jurisdiction;

use OCA\Shillinq\Service\Jurisdiction\LegislationPackSeeder;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * A read error from the seed importer is returned as the rows error.
 *
 * @covers \OCA\Shillinq\Service\Jurisdiction\LegislationPackSeeder
 */
final class LegislationPackSeederCoverageTailTest extends TestCase {

	/**
	 * A read error from the seed importer is returned as the rows error.
	 *
	 * @return void
	 */
	public function testImporterReadErrorIsPassedThrough(): void {
		$subject = (new ReflectionClass(LegislationPackSeeder::class))->newInstanceWithoutConstructor();
		$method  = new ReflectionMethod($subject, 'rows');
		$error    = ['success' => false, 'message' => 'missing'];
		$importer = $this->createMock(\OCA\Shillinq\Service\Seed\SeedImporter::class);
		$importer->expects($this->once())->method('read')
			->with($this->stringEndsWith('/de/vat-rates.json'))
			->willReturn(['error' => $error]);
		\Closure::bind(function ($i): void {
			$this->importer = $i;
		}, $subject, LegislationPackSeeder::class)($importer);
		$this->assertSame(['error' => $error], $method->invoke($subject, 'DE', 'vat-rates.json', 'tariffs'));
	}
}
