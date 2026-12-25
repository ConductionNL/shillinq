<?php

/**
 * Test helper: an ObjectServiceInterface mock that forwards to a hand-written store stub.
 *
 * @category  Test
 * @package   OCA\Shillinq\Tests\Support
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/shillinq
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Support;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;

/**
 * Wraps a store stub in an ObjectServiceInterface mock, so a class that takes the interface
 * can be built over a stub that only implements the few methods the class calls.
 */
trait DelegatesObjectService {

	/**
	 * Build an ObjectServiceInterface mock that forwards each call to the stub method of the same name.
	 *
	 * @param object $stub The store stub; fluent methods that return it return the mock instead.
	 *
	 * @return ObjectServiceInterface
	 */
	protected function objectServiceOver(object $stub): ObjectServiceInterface {
		$mock = $this->createMock(ObjectServiceInterface::class);
		$this->delegateObjectService($mock, $stub);

		return $mock;
	}//end objectServiceOver()

	/**
	 * Forward every call the stub implements from an existing ObjectServiceInterface mock to the stub.
	 *
	 * @param ObjectServiceInterface $mock The mock the class under test already holds.
	 * @param object                 $stub The store stub; fluent methods that return it return the mock instead.
	 *
	 * @return void
	 */
	protected function delegateObjectService(ObjectServiceInterface $mock, object $stub): void {
		foreach (get_class_methods(ObjectServiceInterface::class) as $name) {
			if (method_exists($stub, $name) === false) {
				continue;
			}

			$mock->method($name)->willReturnCallback(
				function (mixed ...$arguments) use ($stub, $name, $mock): mixed {
					$result = $stub->$name(...$arguments);
					$returnType = (new \ReflectionMethod(ObjectServiceInterface::class, $name))->getReturnType();
					$wantsEntity = (str_contains((string) $returnType, 'ObjectEntityInterface') === true);
					$isRecord = (is_array($result) === true || (is_object($result) === true && ($result instanceof ObjectEntityInterface) === false && ($result instanceof \JsonSerializable) === true));
					if ($wantsEntity === true && $isRecord === true) {
						$payload = ($result instanceof \JsonSerializable) ? $result->jsonSerialize() : $result;
						$entity  = $this->createMock(ObjectEntityInterface::class);
						$entity->method('jsonSerialize')->willReturn($payload);
						$entity->method('getObject')->willReturn($payload);

						return $entity;
					}

					return ($result === $stub) ? $mock : $result;
				}
			);
		}
	}//end delegateObjectService()

	/**
	 * Assert that the class under test never reaches the store through this mock.
	 *
	 * @param ObjectServiceInterface $mock The mock the class under test holds.
	 *
	 * @return void
	 */
	protected function forbidObjectServiceCalls(ObjectServiceInterface $mock): void {
		foreach (['setRegister', 'setSchema', 'find', 'findAll', 'searchObjects', 'saveObject', 'deleteObject'] as $name) {
			$mock->expects($this->never())->method($name);
		}
	}//end forbidObjectServiceCalls()
}//end trait
