<?php

/**
 * OperatorVatTariffTest
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Service\Tax
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://shillinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Tax;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Service\Seed\SeedImport;
use OCA\Shillinq\Service\Seed\SeedImporter;
use OCA\Shillinq\Service\Seed\SeedMessages;
use OCA\Shillinq\Service\Tax\VatTariffResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * An operator-added tariff survives a re-run of the BTW seed and resolves next to the seeded ones.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 *
 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
 */
#[CoversClass(\OCA\Shillinq\Service\Seed\SeedImporter::class)]
#[CoversClass(\OCA\Shillinq\Service\Tax\VatTariffResolver::class)]
#[UsesClass(\OCA\Shillinq\Service\Seed\SeedImport::class)]
#[UsesClass(\OCA\Shillinq\Service\Seed\SeedMessages::class)]
#[UsesClass(\OCA\Shillinq\Service\VATCalculationService::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
final class OperatorVatTariffTest extends TestCase {

	/**
	 * Re-seeding keeps the operator's 12pct tariff, and a Q1 2027 posting can use it.
	 *
	 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
	 *
	 * @return void
	 */
	public function testAnOperatorAddedTariffCoexistsWithTheSeededOnes(): void {
		$seed    = json_decode((string)file_get_contents(dirname(__DIR__, 4).'/lib/Settings/seeds/btw-tariffs-2026.json'), true);
		$records = [];
		foreach ($seed['tariffs'] as $index => $tariff) {
			$records[] = $tariff + ['id' => 'tariff-'.$index];
		}

		$records[] = ['id' => 'operator-12', 'code' => '12pct', 'ratePercentage' => 12, 'effectiveFrom' => '2027-01-01'];

		$store    = new \ArrayObject($records);
		$location = $this->createStub(RegisterLocation::class);
		$location->method('getRegisterSlug')->willReturn('shillinq');

		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturn($this->importStore(store: $store));
		$importer = new SeedImporter(settings: $location, container: $container, logger: $this->createStub(LoggerInterface::class));

		$result = $importer->importAsSystem(
			import: new SeedImport(schema: 'VatTariff', rows: $seed['tariffs'], match: static fn ($item): array => ['code' => $item['code']]),
			messages: new SeedMessages(seededLog: 'seeded', seededMessage: 'seeded', failedLog: 'failed')
		);

		$this->assertTrue($result['success']);
		$this->assertSame(0, $result['seeded']);
		$this->assertSame(count($records), count($store));
		$this->assertContains('12pct', array_column($store->getArrayCopy(), 'code'));

		$objects = $this->createStub(ObjectServiceInterface::class);
		$objects->method('setRegister')->willReturnSelf();
		$objects->method('setSchema')->willReturnSelf();
		$objects->method('findAll')->willReturnCallback(static fn (): array => $store->getArrayCopy());
		$resolver = new VatTariffResolver(objectService: $objects, registerLocation: $location);

		$this->assertSame(12.0, $resolver->rateFor(code: '12pct', date: '2027-02-15'));
		$this->assertSame(21.0, $resolver->rateFor(code: 'high', date: '2027-02-15'));
	}//end testAnOperatorAddedTariffCoexistsWithTheSeededOnes()

	/**
	 * An object service over $store that the seed importer can read and write.
	 *
	 * @param \ArrayObject<int, array<string, mixed>> $store The stored tariffs.
	 *
	 * @return object
	 */
	private function importStore(\ArrayObject $store): object {
		return new class($store) {

			/**
			 * @param \ArrayObject<int, array<string, mixed>> $store The stored tariffs.
			 */
			public function __construct(private \ArrayObject $store) {
			}

			/**
			 * @param mixed $register The register.
			 *
			 * @return static
			 */
			public function setRegister(mixed $register): static {
				return $this;
			}

			/**
			 * @param mixed $schema The schema.
			 *
			 * @return static
			 */
			public function setSchema(mixed $schema): static {
				return $this;
			}

			/**
			 * @param array<string, mixed> $config The query.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function findAll(array $config = []): array {
				$code = ($config['filters']['code'] ?? null);
				return array_values(array_filter($this->store->getArrayCopy(), static fn (array $row): bool => $row['code'] === $code));
			}

			/**
			 * @param array<string, mixed> $object  The object.
			 * @param mixed                $options The save options.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, mixed $options = null): array {
				$this->store->append($object);
				return $object;
			}
		};
	}//end importStore()
}//end class
