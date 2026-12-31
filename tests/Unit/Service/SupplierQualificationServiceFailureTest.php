<?php

/**
 * Unit tests for SupplierQualificationService's refusals and OpenRegister failures.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/procurement-governance/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectSaveOptions as PublishedObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Service\AdministrationContextService;
use OCA\Shillinq\Service\SupplierQualificationService;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Refusals of qualify() and the logged OpenRegister failures.
 *
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\Service\SupplierQualificationService::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectRows::class)]
final class SupplierQualificationServiceFailureTest extends TestCase {

	/**
	 * The store of the last service built.
	 *
	 * @var FlakySupplierStore
	 */
	private FlakySupplierStore $store;

	/**
	 * The logger of the last service built.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Build the service.
	 *
	 * @param array<string,array<int,array<string,mixed>>> $data       Schema => rows.
	 * @param bool                                          $accessible Whether the administration is accessible.
	 *
	 * @return SupplierQualificationService
	 */
	private function buildService(array $data = [], bool $accessible = true): SupplierQualificationService {
		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');

		$context = $this->createStub(AdministrationContextService::class);
		$context->method('canAccess')->willReturn($accessible);

		$this->store  = new FlakySupplierStore($data);
		$this->logger = $this->createMock(LoggerInterface::class);

		return new SupplierQualificationService(
			appConfig: $appConfig,
			administrationContext: $context,
			logger: $this->logger,
			objectService: $this->store,
		);
	}//end buildService()

	/**
	 * One qualification row with the given documents.
	 *
	 * @param mixed $documents The requiredDocuments value.
	 *
	 * @return array<string,array<int,array<string,mixed>>>
	 */
	private static function withDocuments(mixed $documents): array {
		return [
			'SupplierQualification' => [
				['administrationId' => 'adm-1', 'supplierId' => 'SUP-1', 'statusCode' => 'draft', 'requiredDocuments' => $documents],
			],
		];
	}//end withDocuments()

	/**
	 * An inaccessible administration is refused before any lookup.
	 *
	 * @return void
	 */
	public function testQualifyRefusesAnInaccessibleAdministration(): void {
		$service = $this->buildService(self::withDocuments([]), false);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Administration not found');
		$service->qualify('adm-1', 'SUP-1', 'approver');
	}//end testQualifyRefusesAnInaccessibleAdministration()

	/**
	 * An unknown supplier is refused.
	 *
	 * @return void
	 */
	public function testQualifyRefusesAnUnknownSupplier(): void {
		$service = $this->buildService(self::withDocuments([]));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Supplier qualification not found');
		$service->qualify('adm-1', 'SUP-404', 'approver');
	}//end testQualifyRefusesAnUnknownSupplier()

	/**
	 * Documents that are not a list, or a document not provided, block qualifying.
	 *
	 * @return void
	 */
	public function testMalformedOrMissingDocumentsBlockQualifying(): void {
		foreach (['not-a-list', [['documentType' => 'kvk', 'provided' => false]], ['scalar']] as $documents) {
			$service = $this->buildService(self::withDocuments($documents));
			try {
				$service->qualify('adm-1', 'SUP-1', 'approver');
				self::fail('qualified with documents ' . json_encode($documents));
			} catch (RuntimeException $e) {
				self::assertSame('Cannot qualify: a required document is missing or expired.', $e->getMessage());
			}

			self::assertSame([], $this->store->saved);
		}
	}//end testMalformedOrMissingDocumentsBlockQualifying()

	/**
	 * A failing save is logged and refused.
	 *
	 * @return void
	 */
	public function testAFailingSaveIsLoggedAndRefused(): void {
		$service = $this->buildService(self::withDocuments([['documentType' => 'kvk', 'provided' => true]]));
		$this->store->failSave = true;
		$this->logger->expects(self::once())->method('error')->with(
			'SupplierQualificationService: failed to persist object',
			['schema' => 'SupplierQualification', 'exception' => 'disk full']
		);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Failed to persist SupplierQualification');
		$service->qualify('adm-1', 'SUP-1', 'approver');
	}//end testAFailingSaveIsLoggedAndRefused()

	/**
	 * A failing lookup is logged and reads as not found.
	 *
	 * @return void
	 */
	public function testAFailingLookupIsLoggedAndReadsAsNotFound(): void {
		$service = $this->buildService(self::withDocuments([]));
		$this->store->failFind = true;
		$this->logger->expects(self::once())->method('error')->with(
			'SupplierQualificationService: failed to query OpenRegister',
			['schema' => 'SupplierQualification', 'exception' => 'register offline']
		);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Supplier qualification not found');
		$service->qualify('adm-1', 'SUP-1', 'approver');
	}//end testAFailingLookupIsLoggedAndReadsAsNotFound()
}//end class

/**
 * In-memory store that can refuse finds and saves.
 */
class FlakySupplierStore extends InMemoryObjectServiceStub {

	/**
	 * Whether findAll() throws.
	 *
	 * @var bool
	 */
	public bool $failFind = false;

	/**
	 * Whether saveObject() throws.
	 *
	 * @var bool
	 */
	public bool $failSave = false;

	/**
	 * Find rows, or refuse.
	 *
	 * @param array<string, mixed> $config        The query.
	 * @param bool                 $_rbac         Unused.
	 * @param bool                 $_multitenancy Unused.
	 *
	 * @return array<int, mixed>
	 *
	 * @throws RuntimeException When configured to fail.
	 */
	public function findAll(array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
		if ($this->failFind === true) {
			throw new RuntimeException('register offline');
		}

		return parent::findAll($config, $_rbac, $_multitenancy);
	}//end findAll()

	/**
	 * Save a row, or refuse.
	 *
	 * @param array<string, mixed>                          $object        The row.
	 * @param ObjectSaveOptions|PublishedObjectSaveOptions $options       The options.
	 * @param bool                                          $_rbac         Unused.
	 * @param bool                                          $_multitenancy Unused.
	 *
	 * @return ObjectEntityInterface
	 *
	 * @throws RuntimeException When configured to fail.
	 */
	public function saveObject(
		array $object,
		ObjectSaveOptions|PublishedObjectSaveOptions $options = new ObjectSaveOptions(),
		bool $_rbac = true,
		bool $_multitenancy = true
	): ObjectEntityInterface {
		if ($this->failSave === true) {
			throw new RuntimeException('disk full');
		}

		return parent::saveObject($object, $options, $_rbac, $_multitenancy);
	}//end saveObject()
}//end class
