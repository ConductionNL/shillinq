<?php

/**
 * Coverage tail tests for SbrFilingStatusListener.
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

use OCA\Shillinq\Listener\SbrFilingStatusListener;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * When the source VAT return is not found nothing is mirrored or saved.
 */
#[CoversClass(\OCA\Shillinq\Listener\SbrFilingStatusListener::class)]
final class SbrFilingStatusListenerCoverageTailTest extends TestCase {

	/**
	 * When the source VAT return is not found nothing is mirrored or saved.
	 *
	 * @return void
	 */
	public function testMissingVatReturnMirrorsNothing(): void {
		$subject = (new ReflectionClass(SbrFilingStatusListener::class))->newInstanceWithoutConstructor();
		$method  = new ReflectionMethod($subject, 'mirrorOnReturn');
		$records = $this->createMock(\OCA\Shillinq\Service\Sbr\SbrRecords::class);
		$records->expects($this->once())->method('find')->with('BtwAangifte', 'ret-1')->willReturn(null);
		$records->expects($this->never())->method('save');
		\Closure::bind(function ($r): void {
			$this->records = $r;
		}, $subject, SbrFilingStatusListener::class)($records);
		$this->assertNull($method->invoke($subject, ['sourceReturnId' => 'ret-1', 'status' => 'accepted'], []));
	}
}
