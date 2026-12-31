<?php

/**
 * SourceRefLedger on its own: which batches get a source reference, that the
 * content hash ignores key order, and how a booked reference is classified.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/administration-import-migration/spec.md#requirement-req-aim-012--re-pulls-shall-be-idempotent-on-the-source-reference
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\Shillinq\Tests\Unit\Service\Import;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\Import\SourceRefLedger;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The references, hashes and classification of SourceRefLedger.
 */
#[CoversClass(\OCA\Shillinq\Service\Import\SourceRefLedger::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
#[UsesClass(\OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub::class)]
final class SourceRefLedgerTest extends TestCase {

	/**
	 * Only an accounting-source batch with a connection and a source id gets a reference.
	 *
	 * @return void
	 */
	public function testOnlyAPullWithAConnectionAndAnIdGetsAReference(): void {
		$ledger = new SourceRefLedger();
		$pull   = ['sourceKind' => 'accounting-source', 'sourceConnection' => 'eboekhouden'];

		$this->assertSame('eboekhouden:relation:7', $ledger->reference($pull, ['kind' => 'relation', 'id' => ' 7 ']));
		$this->assertNull($ledger->reference(['sourceConnection' => 'eboekhouden'], ['kind' => 'relation', 'id' => '7']), 'a file import');
		$this->assertNull($ledger->reference(['sourceKind' => 'accounting-source'], ['kind' => 'relation', 'id' => '7']), 'no connection');
		$this->assertNull($ledger->reference($pull, ['kind' => 'relation', 'id' => '']), 'no source id');
		$stamped = $ledger->reference($pull, ['kind' => 'relation', 'id' => 'C-7', 'given' => 'eboekhouden:adm:relation:7']);
		$this->assertSame('eboekhouden:adm:relation:7', $stamped, 'the source stamped it');
		$this->assertNull($ledger->reference(['sourceConnection' => 'x'], ['kind' => 'relation', 'id' => '7', 'given' => 'x:adm:relation:7']), 'a file import, even with a reference');

	}//end testOnlyAPullWithAConnectionAndAnIdGetsAReference()

	/**
	 * The content hash does not depend on the order of the source record's keys.
	 *
	 * @return void
	 */
	public function testTheHashIgnoresKeyOrder(): void {
		$ledger = new SourceRefLedger();

		$one = $ledger->stamp([], ['reference' => 'x:relation:1', 'content' => ['name' => 'A', 'lines' => [['b' => 2, 'a' => 1]]]]);
		$two = $ledger->stamp([], ['reference' => 'x:relation:1', 'content' => ['lines' => [['a' => 1, 'b' => 2]], 'name' => 'A']]);
		$moved = $ledger->stamp([], ['reference' => 'x:relation:1', 'content' => ['lines' => [['a' => 2, 'b' => 1]], 'name' => 'A']]);

		$this->assertSame($one['sourceHash'], $two['sourceHash']);
		$this->assertNotSame($one['sourceHash'], $moved['sourceHash']);
		$this->assertSame('abc', $ledger->stamp([], ['reference' => 'x:relation:1', 'content' => ['name' => 'A', 'hash' => 'abc']])['sourceHash'], 'the source hashed it');

	}//end testTheHashIgnoresKeyOrder()

	/**
	 * A reference is new, booked or changed, and only within the record's administration.
	 *
	 * @return void
	 */
	public function testAReferenceIsNewBookedOrChanged(): void {
		$ledger = new SourceRefLedger();
		$record = $ledger->stamp(['administrationId' => 'adm-1'], ['reference' => 'x:relation:1', 'content' => ['name' => 'A']]);
		$store  = new InMemoryObjectServiceStub(
			[
				'CustomerMaster' => [
					['id' => 'cm-1', 'administrationId' => 'adm-1', 'sourceRef' => 'x:relation:1', 'sourceHash' => $record['sourceHash']],
					['id' => 'cm-2', 'administrationId' => 'adm-1', 'sourceRef' => 'x:relation:2', 'sourceHash' => 'old'],
				],
			]
		);
		$scoped = $store->setSchema('CustomerMaster');

		$this->assertSame(['status' => 'booked', 'id' => 'cm-1'], $ledger->classify($scoped, $record));
		$this->assertSame(['status' => 'changed', 'id' => 'cm-2'], $ledger->classify($scoped, array_merge($record, ['sourceRef' => 'x:relation:2'])));
		$this->assertSame(['status' => 'new', 'id' => null], $ledger->classify($scoped, array_merge($record, ['administrationId' => 'adm-2'])));
		$this->assertSame(['status' => 'new', 'id' => null], $ledger->classify($scoped, ['administrationId' => 'adm-1']), 'no reference');

	}//end testAReferenceIsNewBookedOrChanged()

	/**
	 * A row the register answers that is not a record is skipped; the next one classifies.
	 *
	 * @return void
	 */
	public function testARowThatIsNotARecordIsSkipped(): void {
		$ledger = new SourceRefLedger();
		$record = $ledger->stamp(['administrationId' => 'adm-1'], ['reference' => 'x:relation:3', 'content' => ['name' => 'C']]);
		$scoped = $this->createMock(ObjectServiceInterface::class);
		$scoped->method('findAll')->willReturn([[], ['id' => 'cm-3', 'sourceRef' => 'x:relation:3', 'sourceHash' => $record['sourceHash']]]);

		$this->assertSame(['status' => 'booked', 'id' => 'cm-3'], $ledger->classify($scoped, $record));

	}//end testARowThatIsNotARecordIsSkipped()
}//end class
