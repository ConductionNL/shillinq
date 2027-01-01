<?php

/**
 * The public catalogue products are read through OpenRegister, and an
 * unreadable catalogue answers nothing.
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/package-catalogue-plans/specs/package-catalogue/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Portal;

use OCA\Shillinq\Portal\CatalogueProducts;
use OCA\Shillinq\Portal\PortalContributionProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\Shillinq\Portal\CatalogueProducts::class)]
#[CoversClass(\OCA\Shillinq\Portal\PortalContributionProvider::class)]
#[CoversClass(\OCA\Shillinq\Portal\PublicPlans::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectRows::class)]
final class CatalogueProductsTest extends TestCase {
	/**
	 * A stand-in for OpenRegister's object service that records the query.
	 *
	 * @param array<int, mixed> $rows The rows findAll answers.
	 *
	 * @return object
	 */
	private function objectService(array $rows): object {
		return new class($rows) {
			/** @var array<int, mixed> */
			public array $calls = [];

			/**
			 * @param array<int, mixed> $rows The rows findAll answers.
			 */
			public function __construct(private array $rows) {
			}

			public function setRegister(string $register): self {
				$this->calls['register'] = $register;
				return $this;
			}

			public function setSchema(string $schema): self {
				$this->calls['schema'] = $schema;
				return $this;
			}

			/**
			 * @param array<string, mixed> $config        The query.
			 * @param bool                 $_rbac         Whether the register's rights apply.
			 * @param bool                 $_multitenancy Whether tenancy applies.
			 *
			 * @return array<int, mixed>
			 */
			public function findAll(array $config, bool $_rbac=true, bool $_multitenancy=true): array {
				$this->calls['config'] = $config;
				$this->calls['rbac'] = $_rbac;
				$this->calls['tenancy'] = $_multitenancy;
				return $this->rows;
			}
		};
	}//end objectService()

	/**
	 * A container that hands out the given services by id.
	 *
	 * @param array<string, mixed> $services The services.
	 *
	 * @return ContainerInterface
	 */
	private function container(array $services): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(static function (string $id) use ($services) {
			if (array_key_exists($id, $services) === false) {
				throw new RuntimeException('no ' . $id);
			}

			return $services[$id];
		});

		return $container;
	}//end container()

	/**
	 * The reader asks the shillinq register for public CatalogueProduct objects.
	 *
	 * @return void
	 */
	public function testReadsPublicProductsFromTheRegister(): void {
		$service = $this->objectService(rows: [['name' => 'Gemeente']]);
		$rows    = (new CatalogueProducts(container: $this->container(services: ['OCA\OpenRegister\Service\ObjectService' => $service])))->publicRows();

		$this->assertSame([['name' => 'Gemeente']], $rows);
		$this->assertSame('shillinq', $service->calls['register']);
		$this->assertSame('CatalogueProduct', $service->calls['schema']);
		$this->assertSame(['publicCatalogue' => true], $service->calls['config']['filters']);
		// A visitor without a session asks, so the read must not depend on the caller's rights.
		$this->assertFalse($service->calls['rbac']);
		$this->assertFalse($service->calls['tenancy']);
	}//end testReadsPublicProductsFromTheRegister()

	/**
	 * Scenario: The catalogue cannot be read.
	 *
	 * @return void
	 */
	public function testUnreadableCatalogueAnswersNothingAndLogsWhy(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Shillinq: catalogue products could not be read',
			['reason' => 'no OCA\OpenRegister\Service\ObjectService']
		);

		$rows = (new CatalogueProducts(container: $this->container(services: [LoggerInterface::class => $logger])))->publicRows();

		$this->assertSame([], $rows);
	}//end testUnreadableCatalogueAnswersNothingAndLogsWhy()

	/**
	 * Without a container there is nothing to read.
	 *
	 * @return void
	 */
	public function testNoContainerAnswersNothing(): void {
		$this->assertSame([], (new CatalogueProducts())->publicRows());
		$this->assertSame([], (new PortalContributionProvider())->getPublicIndex(portal: 'mijn-commonground'));
	}//end testNoContainerAnswersNothing()

	/**
	 * The provider answers the portal with the plans items and the kind.
	 *
	 * @return void
	 */
	public function testProviderAnswersPlansAndDeclaresTheKind(): void {
		$service  = $this->objectService(rows: [
			['@self' => ['id' => 'p1'], 'name' => 'Gemeente', 'kind' => 'plan', 'unit' => 'per-user', 'monthlyCents' => 300, 'yearlyCents' => 3240, 'publicCatalogue' => true],
			['@self' => ['id' => 'p2'], 'name' => 'Oud', 'kind' => 'plan', 'monthlyCents' => 200, 'publicCatalogue' => true, 'validTo' => '2000-01-01'],
		]);
		$provider = new PortalContributionProvider(container: $this->container(services: ['OCA\OpenRegister\Service\ObjectService' => $service]));

		$items = $provider->getPublicIndex(portal: 'mijn-commonground');
		$this->assertSame(['p1'], array_column($items, 'id'));
		$this->assertSame(['plans', 'plan', 300, 3240], [$items[0]['type'], $items[0]['kind'], $items[0]['cents'], $items[0]['yearlyCents']]);

		$this->assertSame(['plans'], array_column($provider->getPublicIndexKinds(portal: 'mijn-commonground'), 'type'));
	}//end testProviderAnswersPlansAndDeclaresTheKind()
}//end class
