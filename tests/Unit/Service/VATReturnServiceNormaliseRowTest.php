<?php

/**
 * VATReturnServiceNormaliseRowTest — an ObjectEntity row converts through
 * jsonSerialize() first and getObject() second.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\VATReturnService;
use OCA\Shillinq\Support\RegisterSlug;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Covers OCA\Shillinq\Service\VATReturnService::normaliseRow() through findReturn().
 */
#[CoversClass(VATReturnService::class)]
#[UsesClass(RegisterSlug::class)]
#[UsesClass(ObjectIdentifier::class)]
final class VATReturnServiceNormaliseRowTest extends TestCase {

	/**
	 * jsonSerialize() wins over getObject() when it yields an array.
	 *
	 * @return void
	 */
	public function testJsonSerializeIsPreferredOverGetObject(): void {
		$entity = $this->createMock(originalClassName: ObjectEntityInterface::class);
		$entity->method('jsonSerialize')->willReturn(['id' => 'r1', 'via' => 'jsonSerialize']);
		$entity->method('getObject')->willReturn(['id' => 'r1', 'via' => 'getObject']);

		$found = $this->serviceFinding(entity: $entity)->findReturn(returnId: 'r1');

		self::assertSame(expected: 'jsonSerialize', actual: ($found['via'] ?? null));
	}//end testJsonSerializeIsPreferredOverGetObject()

	/**
	 * getObject() is the fallback when jsonSerialize() yields no array.
	 *
	 * @return void
	 */
	public function testGetObjectIsTheFallbackWhenJsonSerializeYieldsNoArray(): void {
		$entity = $this->createMock(originalClassName: ObjectEntityInterface::class);
		$entity->method('jsonSerialize')->willReturn('not-an-array');
		$entity->method('getObject')->willReturn(['id' => 'r1', 'via' => 'getObject']);

		$found = $this->serviceFinding(entity: $entity)->findReturn(returnId: 'r1');

		self::assertSame(expected: 'getObject', actual: ($found['via'] ?? null));
	}//end testGetObjectIsTheFallbackWhenJsonSerializeYieldsNoArray()

	/**
	 * A VATReturnService whose object service finds the given entity.
	 *
	 * @param ObjectEntityInterface $entity The entity find() returns.
	 *
	 * @return VATReturnService
	 */
	private function serviceFinding(ObjectEntityInterface $entity): VATReturnService {
		$objectService = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objectService->method('setRegister')->willReturnSelf();
		$objectService->method('setSchema')->willReturnSelf();
		$objectService->method('find')->willReturn($entity);

		return new VATReturnService(
			appConfig: $this->createMock(originalClassName: IAppConfig::class),
			logger: new NullLogger(),
			objectService: $objectService,
		);
	}//end serviceFinding()
}//end class
