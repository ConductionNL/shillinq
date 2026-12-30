<?php

/**
 * Coverage tail tests for BBVComplianceWidget.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Dashboard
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

namespace OCA\Shillinq\Tests\Unit\Dashboard;

use OCA\Shillinq\Dashboard\BBVComplianceWidget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * An object exposing neither getObject() nor an array jsonSerialize() yields an empty payload.
 */
#[CoversClass(\OCA\Shillinq\Dashboard\BBVComplianceWidget::class)]
final class BBVComplianceWidgetCoverageTailTest extends TestCase {

	/**
	 * An object exposing neither getObject() nor an array jsonSerialize() yields an empty payload.
	 *
	 * @return void
	 */
	public function testObjectWithoutArrayPayloadIsEmpty(): void {
		$subject = (new ReflectionClass(BBVComplianceWidget::class))->newInstanceWithoutConstructor();
		$method  = new ReflectionMethod($subject, 'objectPayload');
		$this->assertSame([], $method->invoke($subject, new \stdClass()));
		$scalar = new class implements \JsonSerializable {
			public function jsonSerialize(): mixed {
				return 'scalar';
			}
		};
		$this->assertSame([], $method->invoke($subject, $scalar));
	}
}
