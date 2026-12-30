<?php

/**
 * Test helper: a stand-in for Nextcloud's HTTP client service.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Support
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

namespace OCA\Shillinq\Tests\Support;

use Closure;

/**
 * Answers newClient() with what the test hands it. PHPUnit 13 can no longer add
 * a method to a mock of stdClass, and the OCP interface is not loaded in unit tests.
 */
final class NewClientService {

	/**
	 * Constructor.
	 *
	 * @param Closure $make Builds the answer to newClient(); may throw.
	 */
	public function __construct(private readonly Closure $make) {
	}//end __construct()

	/**
	 * The HTTP client the test configured.
	 *
	 * @return object
	 */
	public function newClient(): object {
		return ($this->make)();
	}//end newClient()
}//end NewClientService
