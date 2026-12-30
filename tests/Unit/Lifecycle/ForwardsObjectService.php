<?php

/**
 * A test double of OpenRegister's object service that forwards the lookup calls to a recording stub.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle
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

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use OCA\OpenRegister\Contract\ObjectServiceInterface;

/**
 * Builds an ObjectServiceInterface mock whose setRegister, setSchema and findAll go to a stub.
 */
trait ForwardsObjectService {

	/**
	 * The object service the guard is injected with.
	 *
	 * @param object $stub Answers setRegister(), setSchema() and findAll().
	 *
	 * @return ObjectServiceInterface
	 */
	private function forwardTo(object $stub): ObjectServiceInterface {
		$service = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$service->method('setRegister')->willReturnCallback(
			function (string|int $register) use ($stub, $service) {
				$stub->setRegister((string)$register);
				return $service;
			}
		);
		$service->method('setSchema')->willReturnCallback(
			function (string|int $schema) use ($stub, $service) {
				$stub->setSchema((string)$schema);
				return $service;
			}
		);
		$service->method('findAll')->willReturnCallback(
			function (array $config = []) use ($stub) {
				return $stub->findAll($config);
			}
		);

		return $service;
	}//end forwardTo()
}//end trait
