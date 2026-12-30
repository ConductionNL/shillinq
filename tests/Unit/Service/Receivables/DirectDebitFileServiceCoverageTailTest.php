<?php

/**
 * Tail coverage for DirectDebitFileService::generate().
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Receivables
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

namespace OCA\Shillinq\Tests\Unit\Service\Receivables;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Kernel\Contracts\SepaPain008GeneratorInterface;
use OCA\Shillinq\Kernel\Contracts\SepaPain008ValidatorInterface;
use OCA\Shillinq\PaymentRun\RenderedFile;
use OCA\Shillinq\Service\Receivables\DirectDebitFileService;
use OCA\Shillinq\Service\RegisterLocation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A store that ignores the submittedInBatchId filter still only yields the
 * batch's own collections to the file: the service re-checks the batch id.
 */
#[CoversClass(\OCA\Shillinq\Service\Receivables\DirectDebitFileService::class)]
#[UsesClass(\OCA\Shillinq\PaymentRun\RenderedFile::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
final class DirectDebitFileServiceCoverageTailTest extends TestCase {

	/**
	 * A collection of another batch, returned by an unfiltered store, is left out.
	 *
	 * @return void
	 */
	public function testACollectionOfAnotherBatchIsLeftOut(): void {
		$rows = [
			'SepaMandate' => [['id' => 'm-1', 'creditorIdentifier' => 'NL98ZZZ111111111111']],
			'ARInvoice' => [['id' => 'inv-1', 'invoiceNumber' => 'F-1']],
			'DirectDebitCollection' => [
				['id' => 'dc-other', 'mandateId' => 'm-1', 'invoiceId' => 'inv-1', 'endToEndId' => 'E-2', 'submittedInBatchId' => 'b-2'],
				['id' => 'dc-1', 'mandateId' => 'm-1', 'invoiceId' => 'inv-1', 'endToEndId' => 'E-1', 'submittedInBatchId' => 'b-1'],
				['id' => 'dc-none', 'mandateId' => 'm-1', 'invoiceId' => 'inv-1', 'endToEndId' => 'E-0'],
			],
			'Administration' => [],
		];
		$schema = '';
		$store = $this->createMock(ObjectServiceInterface::class);
		$store->method('setRegister')->willReturnSelf();
		$store->method('setSchema')->willReturnCallback(static function (string $slug) use (&$schema, &$store) {
			$schema = $slug;
			return $store;
		});
		$store->method('findAll')->willReturnCallback(static function () use (&$schema, $rows): array {
			return ($rows[$schema] ?? []);
		});
		$location = $this->createConfiguredMock(RegisterLocation::class, ['getRegisterSlug' => 'shillinq']);

		$seen = null;
		$generator = $this->createMock(SepaPain008GeneratorInterface::class);
		$generator->expects(self::once())->method('render')->willReturnCallback(
			static function (array $batch, array $collections, array $creditor) use (&$seen): RenderedFile {
				$seen = [$collections, $creditor];
				return new RenderedFile(fileName: 'x.xml', mimeType: 'text/xml', format: 'pain.008.001.02', content: '<x/>');
			}
		);
		$generator->method('controlSum')->willReturn(12.5);
		$validator = $this->createMock(SepaPain008ValidatorInterface::class);
		$validator->method('errors')->willReturn([]);

		$service = new DirectDebitFileService(objectService: $store, registerLocation: $location, generator: $generator, validator: $validator);
		$batch = $service->generate(['id' => 'b-1', 'administrationId' => 'adm-1']);

		self::assertSame(1, $batch['collectionCount']);
		self::assertSame(12.5, $batch['controlSum']);
		self::assertSame('<x/>', $batch['pain008Xml']);
		self::assertSame(['dc-1'], array_column($seen[0], 'id'));
		self::assertSame('F-1', $seen[0][0]['remittanceInfo']);
		self::assertSame('m-1', $seen[0][0]['mandate']['id']);
		self::assertSame('NL98ZZZ111111111111', $seen[1]['creditorIdentifier']);
	}//end testACollectionOfAnotherBatchIsLeftOut()
}//end class
