<?php

/**
 * Unit tests for FinancialDocumentFinder.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-financial-documents-on-any-object/specs/financial-documents-on-any-object/spec.md (REQ-FDO-002)
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\FinancialDocumentFinder;
use OCA\Shillinq\Util\ObjectIdentifier;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use OCP\IAppConfig;

/**
 * Finding the financial documents linked to one object: the schemas read, the
 * relation filter, the link check, the read-rights flag and the paging.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(FinancialDocumentFinder::class)]
#[UsesClass(ObjectIdentifier::class)]
final class FinancialDocumentFinderTest extends TestCase {

	private const OBJECT_ID = '0b9f2c3a-1d4e-4f5a-8b6c-7d8e9f0a1b2c';

	/**
	 * Every findAll call made: the schema, the config and whether rights applied.
	 *
	 * @var array<int, array{schema: string, config: array<string, mixed>, rbac: bool}>
	 */
	private array $calls = [];

	/**
	 * Build the finder over a store that answers per schema and rights.
	 *
	 * @param callable $answer Receives the schema, the config and the rbac flag, returns the rows.
	 *
	 * @return FinancialDocumentFinder
	 */
	private function finder(callable $answer): FinancialDocumentFinder {
		$this->calls = [];
		$schema      = '';
		$store       = $this->createStub(type: ObjectServiceInterface::class);
		$store->method('setRegister')->willReturnSelf();
		$store->method('setSchema')->willReturnCallback(
			function (string|int $name) use (&$schema, $store) {
				$schema = (string)$name;
				return $store;
			}
		);
		$store->method('findAll')->willReturnCallback(
			function (array $config = [], bool $_rbac = true) use (&$schema, $answer): array {
				$this->calls[] = ['schema' => $schema, 'config' => $config, 'rbac' => $_rbac];
				return $answer($schema, $config, $_rbac);
			}
		);

		$appConfig = $this->createStub(type: IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');

		return new FinancialDocumentFinder(objectService: $store, appConfig: $appConfig);
	}//end finder()

	/**
	 * A document that lists the object among its linked objects.
	 *
	 * @param string $id The document id.
	 *
	 * @return array<string, mixed>
	 */
	private function linkedDocument(string $id): array {
		return ['id' => $id, 'linkedObjects' => [['register' => 'zaken', 'schema' => 'case', 'id' => self::OBJECT_ID]]];
	}//end linkedDocument()

	/**
	 * Every schema is read twice, the system read decides what is found and the caller's read what is readable.
	 *
	 * @return void
	 */
	public function testEveryDocumentSchemaIsReadAndTheCallersRightsDecideReadable(): void {
		$finder = $this->finder(
			function (string $schema, array $config, bool $rbac): array {
				if ($schema !== 'ARInvoice') {
					return [];
				}

				if ($rbac === true) {
					return [$this->linkedDocument('inv-1')];
				}

				return [$this->linkedDocument('inv-1'), $this->linkedDocument('inv-2')];
			}
		);

		$found = $finder->onObject('zaken', 'case', self::OBJECT_ID);

		self::assertSame(
			[
				['schema' => 'ARInvoice', 'document' => $this->linkedDocument('inv-1'), 'readable' => true],
				['schema' => 'ARInvoice', 'document' => $this->linkedDocument('inv-2'), 'readable' => false],
			],
			$found
		);
		self::assertSame(
			['Quote', 'Quote', 'ARInvoice', 'ARInvoice', 'PaymentRequest', 'PaymentRequest', 'InboundPayable', 'InboundPayable'],
			array_column($this->calls, 'schema')
		);
		self::assertSame([true, false], array_slice(array_column($this->calls, 'rbac'), 2, 2));
	}//end testEveryDocumentSchemaIsReadAndTheCallersRightsDecideReadable()

	/**
	 * A uuid narrows the read to the object's relations, any other id does not.
	 *
	 * @return void
	 */
	public function testOnlyAUuidNarrowsTheReadToTheObjectsRelations(): void {
		$finder = $this->finder(static fn (): array => []);

		$finder->onObject('zaken', 'case', self::OBJECT_ID);
		self::assertSame(['_relations_contains' => self::OBJECT_ID], $this->calls[0]['config']['filters']);

		$this->calls = [];
		$finder->onObject('zaken', 'case', 'case-42');
		self::assertSame([], $this->calls[0]['config']['filters']);
	}//end testOnlyAUuidNarrowsTheReadToTheObjectsRelations()

	/**
	 * A document that does not list the object, or has no id, is not found.
	 *
	 * @return void
	 */
	public function testADocumentThatDoesNotLinkTheObjectOrHasNoIdIsNotFound(): void {
		$other  = ['id' => 'q-2', 'linkedObjects' => [['register' => 'zaken', 'schema' => 'case', 'id' => 'someone-else'], 'not-an-array']];
		$noId   = ['linkedObjects' => [['register' => 'zaken', 'schema' => 'case', 'id' => self::OBJECT_ID]]];
		$none   = ['id' => 'q-3'];
		$rows   = [$other, $noId, $none, $this->linkedDocument('q-1')];
		$finder = $this->finder(
			static function (string $schema) use ($rows): array {
				if ($schema === 'Quote') {
					return $rows;
				}

				return [];
			}
		);

		$found = $finder->onObject('zaken', 'case', self::OBJECT_ID);

		self::assertSame(['q-1'], array_column(array_column($found, 'document'), 'id'));
	}//end testADocumentThatDoesNotLinkTheObjectOrHasNoIdIsNotFound()

	/**
	 * A full page asks for the next one, and a short page stops the read.
	 *
	 * @return void
	 */
	public function testAFullPageAsksForTheNextPageAndAShortPageStops(): void {
		$finder = $this->finder(
			function (string $schema, array $config): array {
				if ($schema !== 'Quote') {
					return [];
				}

				if ($config['offset'] === 0) {
					return array_map(fn (int $index): array => $this->linkedDocument('q-' . $index), range(1, 200));
				}

				return [$this->linkedDocument('q-last')];
			}
		);

		$found = $finder->onObject('zaken', 'case', self::OBJECT_ID);

		self::assertCount(201, $found);
		self::assertSame('q-last', $found[200]['document']['id']);
		$quoteCalls   = array_filter(
			$this->calls,
			static fn (array $call): bool => ($call['schema'] === 'Quote' && $call['rbac'] === true)
		);
		$quoteOffsets = array_column($quoteCalls, 'config');
		self::assertSame([0, 200], array_column($quoteOffsets, 'offset'));
		self::assertSame([200, 200], array_column($quoteOffsets, 'limit'));
	}//end testAFullPageAsksForTheNextPageAndAShortPageStops()

	/**
	 * Without a fee schedule service no fee is reported.
	 *
	 * @return void
	 */
	public function testNoFeeIsPublishedWithoutAFeeScheduleService(): void {
		$finder = $this->finder(static fn (): array => []);

		self::assertNull($finder->publishedFee('zaken', 'case', self::OBJECT_ID));
		self::assertSame([], $this->calls);
	}//end testNoFeeIsPublishedWithoutAFeeScheduleService()
}//end class
