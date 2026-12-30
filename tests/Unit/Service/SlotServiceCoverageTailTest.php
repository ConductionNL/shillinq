<?php

/**
 * Coverage tail tests for SlotService.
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

use OCA\Shillinq\Service\SlotService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Data json_encode refuses (invalid UTF-8) hashes like an empty list.
 */
#[CoversClass(\OCA\Shillinq\Service\SlotService::class)]
final class SlotServiceCoverageTailTest extends TestCase {

	/**
	 * Data json_encode refuses (invalid UTF-8) hashes like an empty list.
	 *
	 * @return void
	 */
	public function testUnencodableDataHashesAsEmptyList(): void {
		$subject = (new ReflectionClass(SlotService::class))->newInstanceWithoutConstructor();
		$method  = new ReflectionMethod($subject, 'makeEtag');
		$expected = '"' . substr(hash('sha256', '[]'), 0, 32) . '"';
		$this->assertSame($expected, $method->invoke($subject, ["\xB1\x31"]));
		$this->assertNotSame($expected, $method->invoke($subject, ['ok']));
	}
}
