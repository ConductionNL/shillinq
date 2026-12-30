<?php

/**
 * Result normalisation of the ConcludedSubjectStore.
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

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Kernel\Contracts\RegisterLocationInterface;
use OCA\Shillinq\Listener\ConcludedSubjectStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A found entity whose serialisation is not an array counts as not found.
 */
#[CoversClass(\OCA\Shillinq\Listener\ConcludedSubjectStore::class)]
#[UsesClass(\OCA\Shillinq\Listener\SubjectRef::class)]
#[UsesClass(\OCA\Shillinq\Listener\FoundSubject::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
final class ConcludedSubjectStoreCoverageTailTest extends TestCase {

	/**
	 * A store whose find() answers an entity serialising to $serialised.
	 *
	 * @param mixed $serialised What the entity's jsonSerialize() returns.
	 *
	 * @return ConcludedSubjectStore
	 */
	private function store(mixed $serialised): ConcludedSubjectStore {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('jsonSerialize')->willReturn($serialised);

		$service = $this->createMock(ObjectServiceInterface::class);
		$service->method('setRegister')->willReturn($service);
		$service->method('setSchema')->willReturn($service);
		$service->method('find')->willReturn($entity);

		$location = $this->createMock(RegisterLocationInterface::class);
		$location->method('getRegisterSlug')->willReturn('books');

		return new ConcludedSubjectStore(registerLocation: $location, objectService: $service);
	}//end store()

	/**
	 * A normalised payload pointing at one subject.
	 *
	 * @return array{externalReference: string, subjectId: string, subjectSchema: string}
	 */
	private static function payload(): array {
		return ['externalReference' => 'ref-1', 'subjectId' => '', 'subjectSchema' => 'AnnualReport'];
	}//end payload()

	/**
	 * An entity serialising to a scalar is no subject: nothing is located.
	 *
	 * @return void
	 */
	public function testScalarSerialisationIsNotASubject(): void {
		self::assertNull($this->store('not-an-object')->locate(self::payload(), ['AnnualReport']));
	}//end testScalarSerialisationIsNotASubject()

	/**
	 * An entity serialising to an array is located under the hinted schema.
	 *
	 * @return void
	 */
	public function testArraySerialisationIsLocated(): void {
		$found = $this->store(['status' => 'approved'])->locate(self::payload(), ['ACMReport']);

		self::assertNotNull($found);
		self::assertSame('AnnualReport', $found->ref->schema);
		self::assertSame('ref-1', $found->ref->id);
		self::assertSame(['status' => 'approved'], $found->object);
	}//end testArraySerialisationIsLocated()
}//end class
