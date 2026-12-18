<?php

/**
 * Test helper: a typed ObjectServiceInterface in front of a legacy double.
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
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Support;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use Psr\Container\ContainerInterface;

/**
 * Classes take OpenRegister's ObjectServiceInterface as a typed constructor
 * property (ADR-083). Many tests still hand a small untyped double through a
 * mocked container; this trait puts the typed interface in front of that
 * container, so the double (and its recorded calls) stays what the test stubs.
 */
trait BacksObjectService {

	/**
	 * An ObjectServiceInterface whose chain and reads go to what the container
	 * answers for OpenRegister's ObjectService.
	 *
	 * @param ContainerInterface $container The container the test stubs.
	 *
	 * @return ObjectServiceInterface
	 */
	private function objectServiceBackedBy(ContainerInterface $container): ObjectServiceInterface {
		$service = $this->createMock(ObjectServiceInterface::class);
		// One container lookup per chain, as the code did before the injection.
		$chain         = new \stdClass();
		$chain->target = null;
		$target        = static function (bool $fresh) use ($container, $chain): object {
			if ($fresh === true || $chain->target === null) {
				$chain->target = $container->get('OCA\OpenRegister\Service\ObjectService');
			}

			return $chain->target;
		};

		$service->method('setRegister')->willReturnCallback(
			static function (string|int $register) use ($service, $target): ObjectServiceInterface {
				$target(true)->setRegister($register);
				return $service;
			}
		);
		$service->method('setSchema')->willReturnCallback(
			static function (string|int $schema) use ($service, $target): ObjectServiceInterface {
				$target(false)->setSchema($schema);
				return $service;
			}
		);
		// The typed contract answers a list; a double that answers anything else
		// stands for "no rows", which is what every caller's guard did with it.
		$service->method('findAll')->willReturnCallback(
			static function (array $config=[]) use ($target): array {
				$rows = $target(false)->findAll($config);
				if (is_array($rows) === true) {
					return $rows;
				}

				return [];
			}
		);
		$service->method('saveObject')->willReturnCallback(
			function (array $object) use ($target): ObjectEntityInterface {
				$saved  = $target(false)->saveObject($object);
				$entity = $this->createMock(ObjectEntityInterface::class);
				$entity->method('jsonSerialize')->willReturn($saved);
				return $entity;
			}
		);

		return $service;
	}//end objectServiceBackedBy()
}//end trait
