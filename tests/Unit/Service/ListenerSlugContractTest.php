<?php

/**
 * Unit tests for ListenerSlugContract.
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

use OCA\Shillinq\Service\ListenerSlugContract;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The slug contract flag is read from the app config, off by default.
 *
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\Service\ListenerSlugContract::class)]
final class ListenerSlugContractTest extends TestCase {

	/**
	 * The flag answers what the app config holds under its key, default false.
	 *
	 * @return void
	 */
	public function testTheFlagIsReadFromTheAppConfig(): void {
		foreach ([true, false] as $stored) {
			$config = $this->createMock(IAppConfig::class);
			$config->expects(self::once())
				->method('getValueBool')
				->with('shillinq', 'listener_slug_contract', false)
				->willReturn($stored);

			self::assertSame($stored, (new ListenerSlugContract($config))->isEnabled());
		}

	}//end testTheFlagIsReadFromTheAppConfig()
}//end class
