<?php

/**
 * Coverage-tail tests for IcsService: the VTIMEZONE fallback block.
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

use OCA\Shillinq\Service\Booking\TimezoneResolver;
use OCA\Shillinq\Service\IcsService;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * When the appointment year cannot be bracketed (year 10000 makes the
 * year-boundary timestamp unparseable), the VTIMEZONE falls back to a single
 * zero-offset STANDARD block and a warning is logged.
 */
#[CoversClass(\OCA\Shillinq\Service\IcsService::class)]
#[UsesClass(\OCA\Shillinq\Service\Booking\TimezoneResolver::class)]
final class IcsServiceCoverageTailTest extends TestCase {

	/**
	 * A year-10000 appointment emits the fallback STANDARD block and warns.
	 */
	public function testVTimezoneFallsBackWhenTransitionsCannotBeRead(): void {
		$config = $this->createStub(IConfig::class);
		$config->method('getUserValue')->willReturn('Europe/Amsterdam');
		$resolver = new TimezoneResolver(config: $config, logger: new NullLogger());

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('warning')
			->with($this->stringStartsWith('IcsService: VTIMEZONE build failed for Europe/Amsterdam: '));

		$service = new IcsService(timezoneResolver: $resolver, logger: $logger);

		// 253402300800 = 10000-01-01T00:00:00Z.
		$ics = $service->generateIcs(
			appointment: ['appointmentId' => 'apt-y10k', 'startTime' => '@253402387200', 'endTime' => '@253402389000'],
			customer: ['id' => 'cust-1', 'userId' => 'jan', 'email' => 'jan@example.nl', 'name' => 'Jan'],
			confirmUrl: 'https://example.nl/confirm',
		);

		$fallback = implode(
			"\r\n",
			[
				'BEGIN:VTIMEZONE',
				'TZID:Europe/Amsterdam',
				'BEGIN:STANDARD',
				'TZNAME:Europe/Amsterdam',
				'DTSTART:19700101T000000',
				'TZOFFSETFROM:+0000',
				'TZOFFSETTO:+0000',
				'END:STANDARD',
				'END:VTIMEZONE',
			]
		);
		self::assertStringContainsString($fallback, $ics);
		self::assertStringContainsString('BEGIN:VEVENT', $ics);

	}//end testVTimezoneFallsBackWhenTransitionsCannotBeRead()
}//end class
