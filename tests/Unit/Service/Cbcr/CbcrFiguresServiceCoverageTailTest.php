<?php

/**
 * Coverage-tail tests for CbcrFiguresService: an administration that cannot
 * be read presents in EUR, and a humaniq employee row that is no record is
 * not counted.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Cbcr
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

namespace OCA\Shillinq\Tests\Unit\Service\Cbcr;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Kernel\Contracts\HrmqCostRateAdapterInterface;
use OCA\Shillinq\Service\Cbcr\CbcrFiguresService;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use OCA\Shillinq\Support\RegisterSlug;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The figures service over a standalone entity, with a store that can refuse
 * the Administration schema and slip a non-record into the employee list.
 */
#[CoversClass(\OCA\Shillinq\Service\Cbcr\CbcrFiguresService::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
#[UsesClass(RegisterSlug::class)]
final class CbcrFiguresServiceCoverageTailTest extends TestCase {

	/**
	 * The service over a standalone USD entity.
	 *
	 * @param bool $refuseAdministration Whether selecting the Administration schema throws.
	 *
	 * @return CbcrFiguresService
	 */
	private function service(bool $refuseAdministration = false): CbcrFiguresService {
		$rows = [
			'GroupEntityRegistry' => [
				['id' => 'ge-solo', 'entityName' => 'Solo B.V.', 'taxResidency' => 'NL', 'administrationId' => 'adm-solo'],
			],
			'Administration' => [['id' => 'adm-solo']],
			'Account' => [
				['id' => 'acc-8000', 'accountNumber' => '8000', 'accountType' => 'revenue', 'cbcrCategory' => 'revenue'],
				['id' => 'acc-4000', 'accountNumber' => '4000', 'accountType' => 'expense', 'cbcrCategory' => 'none'],
				['id' => 'acc-1000', 'accountNumber' => '1000', 'accountType' => 'asset', 'cbcrCategory' => 'none'],
			],
			'GLTransaction' => [
				['id' => 't-sale', 'postingDate' => '2026-03-01', 'state' => 'posted', 'administrationId' => 'adm-solo', 'journalEntryId' => 'je-sale'],
				['id' => 't-cost', 'postingDate' => '2026-04-01', 'state' => 'posted', 'administrationId' => 'adm-solo'],
				['id' => 't-draft', 'postingDate' => '2026-05-01', 'state' => 'draft', 'administrationId' => 'adm-solo'],
			],
			'GLLine' => [
				['id' => 'l1', 'transactionId' => 't-sale', 'accountNumber' => '8000', 'side' => 'credit', 'amount' => 100.0, 'administrationId' => 'adm-solo'],
				['id' => 'l2', 'transactionId' => 't-sale', 'accountNumber' => '1000', 'side' => 'debit', 'amount' => 100.0, 'administrationId' => 'adm-solo'],
				['id' => 'l3', 'transactionId' => 't-cost', 'accountNumber' => '4000', 'side' => 'debit', 'amount' => 30.0, 'administrationId' => 'adm-solo'],
				['id' => 'l4', 'transactionId' => 't-cost', 'accountNumber' => '1000', 'side' => 'credit', 'amount' => 30.0, 'administrationId' => 'adm-solo'],
				['id' => 'l5', 'transactionId' => 't-draft', 'accountNumber' => '8000', 'side' => 'credit', 'amount' => 999.0, 'administrationId' => 'adm-solo'],
			],
		];
		$rows['Administration'] = [['id' => 'adm-solo', 'functionalCurrency' => 'USD']];

		$store = new class($rows, $refuseAdministration) extends InMemoryObjectServiceStub {
			/**
			 * The schema last selected.
			 *
			 * @var string
			 */
			private string $current = '';

			/**
			 * Build the store.
			 *
			 * @param array<string,mixed> $rows   The rows.
			 * @param bool                $refuse Whether the Administration schema throws.
			 */
			public function __construct(array $rows, private readonly bool $refuse) {
				parent::__construct($rows);

			}//end __construct()

			/**
			 * Select a schema; Administration throws when refused.
			 *
			 * @param string|int $schema The schema.
			 *
			 * @return static
			 */
			public function setSchema(string|int $schema): static {
				if ($this->refuse === true && $schema === 'Administration') {
					throw new RuntimeException('administration unreadable');
				}

				$this->current = (string)$schema;
				return parent::setSchema($schema);

			}//end setSchema()

			/**
			 * The humaniq employees: one in service, one row that is no record.
			 *
			 * @param array $config        The query.
			 * @param bool  $_rbac         Unused.
			 * @param bool  $_multitenancy Unused.
			 *
			 * @return array
			 */
			public function findAll(array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
				if ($this->current === 'Employee') {
					return ['not-a-record', ['id' => 'emp-1', 'startDate' => '2020-01-01']];
				}

				return parent::findAll($config, $_rbac, $_multitenancy);

			}//end findAll()
		};

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($key === 'register' ? 'books' : $default)
		);
		$humaniq = $this->createMock(HrmqCostRateAdapterInterface::class);
		$humaniq->method('registerSlug')->willReturn('humaniq');

		return new CbcrFiguresService($store, $appConfig, $humaniq, new NullLogger());

	}//end service()

	/**
	 * The administration's functional currency is presented when readable.
	 *
	 * @return void
	 */
	public function testAReadableAdministrationSetsTheCurrency(): void {
		$this->assertSame('USD', $this->service()->readFromBooks('ge-solo', 2026)['currency']);

	}//end testAReadableAdministrationSetsTheCurrency()

	/**
	 * An administration that cannot be read presents in EUR.
	 *
	 * @return void
	 */
	public function testAnUnreadableAdministrationPresentsInEur(): void {
		$this->assertSame('EUR', $this->service(true)->readFromBooks('ge-solo', 2026)['currency']);

	}//end testAnUnreadableAdministrationPresentsInEur()

	/**
	 * A humaniq employee row that is no record is not counted; the one
	 * employee in service is.
	 *
	 * @return void
	 */
	public function testAnEmployeeRowThatIsNoRecordIsNotCounted(): void {
		$figures = $this->service()->readFromBooks('ge-solo', 2026);

		$this->assertSame(1, $figures['numberOfEmployees']);

	}//end testAnEmployeeRowThatIsNoRecordIsNotCounted()
}//end class
