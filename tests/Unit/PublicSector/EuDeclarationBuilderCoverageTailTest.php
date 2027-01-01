<?php

/**
 * Coverage-tail tests for EuDeclarationBuilder: rows the store renders as
 * entities, and a declaration save that returns no id.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\PublicSector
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

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\Shillinq\Tests\Unit\PublicSector;

use DomainException;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectSaveOptions as PublishedObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Kernel\Contracts\ObjectTransitionRunnerInterface;
use OCA\Shillinq\Lifecycle\EuExpenditureGuard;
use OCA\Shillinq\Service\PublicSector\EuDeclarationBuilder;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCA\Shillinq\Tests\Unit\Service\Support\ObjectEntityStub;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Proposing a declaration over an in-memory register.
 */
#[CoversClass(\OCA\Shillinq\Service\PublicSector\EuDeclarationBuilder::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectRows::class)]
final class EuDeclarationBuilderCoverageTailTest extends TestCase {

	private const PROJECT = ['id' => 'eu-1', 'administrationId' => 'gem-1', 'euCoFundingRate' => 0.4];

	/**
	 * The builder over the store.
	 *
	 * @param InMemoryObjectServiceStub $store The store.
	 *
	 * @return EuDeclarationBuilder
	 */
	private function builder(InMemoryObjectServiceStub $store): EuDeclarationBuilder {
		$config = $this->createStub(IAppConfig::class);
		$config->method('getValueString')->willReturn('shillinq');

		return new EuDeclarationBuilder(
			$config,
			$store,
			$this->createStub(EuExpenditureGuard::class),
			$this->createStub(ObjectTransitionRunnerInterface::class)
		);

	}//end builder()

	/**
	 * An open irregularity the store answers as an entity still blocks the proposal.
	 *
	 * @return void
	 */
	public function testAnOpenIrregularityReadAsAnEntityBlocks(): void {
		$store = new InMemoryObjectServiceStub(
			['IrregularityReport' => [['id' => 'irr-1', 'euProjectId' => 'eu-1', 'state' => 'initieel']]],
			$sink,
			true
		);

		$this->expectException(DomainException::class);
		$this->expectExceptionMessage('An open irregularity on this project blocks new declarations');

		$this->builder($store)->propose(self::PROJECT, '2026-07-01', '2026-09-30');

	}//end testAnOpenIrregularityReadAsAnEntityBlocks()

	/**
	 * A declaration save that answers no id is refused.
	 *
	 * @return void
	 */
	public function testADeclarationSaveWithoutAnIdIsRefused(): void {
		$store = new class([]) extends InMemoryObjectServiceStub {
			/**
			 * Every save answers an entity without id or uuid.
			 *
			 * @param array                                        $object        The object.
			 * @param ObjectSaveOptions|PublishedObjectSaveOptions $options       The options.
			 * @param bool                                         $_rbac         Unused.
			 * @param bool                                         $_multitenancy Unused.
			 *
			 * @return ObjectEntityInterface
			 */
			public function saveObject(
				array $object,
				ObjectSaveOptions|PublishedObjectSaveOptions $options = new ObjectSaveOptions(),
				bool $_rbac = true,
				bool $_multitenancy = true
			): ObjectEntityInterface {
				return new ObjectEntityStub(payload: ['state' => 'draft'], register: 'shillinq', schema: 'EuDeclaration');

			}//end saveObject()
		};

		$this->expectException(DomainException::class);
		$this->expectExceptionMessage('The declaration could not be written.');

		$this->builder($store)->propose(self::PROJECT, '2026-07-01', '2026-09-30');

	}//end testADeclarationSaveWithoutAnIdIsRefused()
}//end class
