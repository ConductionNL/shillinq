<?php

/**
 * Coverage tail tests for ContractObligationTaskListener.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Listener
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

namespace OCA\Shillinq\Tests\Unit\Listener;

use OCA\Shillinq\Listener\ContractObligationTaskListener;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * An event without getObject() resolves to no entity.
 */
#[CoversClass(\OCA\Shillinq\Listener\ContractObligationTaskListener::class)]
final class ContractObligationTaskListenerCoverageTailTest extends TestCase {

	/**
	 * An event without getObject() resolves to no entity.
	 *
	 * @return void
	 */
	public function testEventWithoutGetObjectHasNoEntity(): void {
		$subject = (new ReflectionClass(ContractObligationTaskListener::class))->newInstanceWithoutConstructor();
		$method  = new ReflectionMethod($subject, 'resolveEntity');
		$this->assertNull($method->invoke($subject, new \OCP\EventDispatcher\Event()));
	}
}
