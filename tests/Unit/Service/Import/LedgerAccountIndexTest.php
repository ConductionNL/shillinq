<?php

/**
 * Tests for LedgerAccountIndex.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://shillinq.app
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Import;

use OCA\Shillinq\Service\Import\LedgerAccountIndex;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The account number of each staged ledger, by ledger identity.
 */
#[CoversClass(LedgerAccountIndex::class)]
final class LedgerAccountIndexTest extends TestCase {

	/**
	 * A mapped ledger is indexed by its identity, and an unmapped or blank one is left out.
	 *
	 * @return void
	 */
	public function testOnlyMappedLedgersAreIndexed(): void {
		$batch = [
			'mappings'       => [
				['sourceCode' => '1300', 'targetAccount' => ' 1300 '],
				['sourceCode' => '8000', 'targetAccount' => ''],
				['sourceCode' => '1500', 'targetAccount' => '1510'],
			],
			'stagingPayload' => [
				'ledgerAccounts' => [
					['sourceRef' => 'src:ledger:1300', 'code' => '1300'],
					['sourceRef' => 'src:ledger:8000', 'code' => '8000'],
					['sourceRef' => '', 'code' => '1500'],
					['sourceRef' => 'src:ledger:9999', 'code' => '9999'],
				],
			],
		];

		$this->assertSame(['src:ledger:1300' => '1300'], LedgerAccountIndex::fromBatch(batch: $batch));
	}//end testOnlyMappedLedgersAreIndexed()

	/**
	 * A batch without mappings or staged ledgers has an empty index.
	 *
	 * @return void
	 */
	public function testAnEmptyBatchHasAnEmptyIndex(): void {
		$this->assertSame([], LedgerAccountIndex::fromBatch(batch: []));
	}//end testAnEmptyBatchHasAnEmptyIndex()
}//end class
