<?php

/**
 * Tail coverage for SeedInvoiceNumberSequences.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Repair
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

namespace OCA\Shillinq\Tests\Unit\Repair;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Repair\SeedInvoiceNumberSequences;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Service\Sales\InvoiceNumberSequenceService;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A store that ignores the administrationId filter does not leak another
 * administration's invoice numbers into this administration's series.
 */
#[CoversClass(\OCA\Shillinq\Repair\SeedInvoiceNumberSequences::class)]
#[UsesClass(\OCA\Shillinq\Service\Sales\InvoiceNumberPattern::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
final class SeedInvoiceNumberSequencesCoverageTailTest extends TestCase {

	/**
	 * Another administration's number is not counted.
	 *
	 * @return void
	 */
	public function testAnotherAdministrationsNumberIsNotCounted(): void {
		$rows = [
			'Administration' => [['id' => 'adm-1']],
			'ARInvoice' => [
				['id' => 'a1', 'administrationId' => 'adm-2', 'invoiceNumber' => '2026-0900', 'lifecycleState' => 'issued'],
				['id' => 'a2', 'administrationId' => 'adm-1', 'invoiceNumber' => '2026-0012', 'lifecycleState' => 'issued'],
			],
			'BillableInvoice' => [
				['id' => 'b1', 'administrationId' => 'adm-2', 'invoiceNumber' => 'BIL-2026-0800'],
			],
		];
		$schema = '';
		$store = $this->createMock(ObjectServiceInterface::class);
		$store->method('runAsSystem')->willReturnCallback(static function (callable $work): mixed {
			return $work();
		});
		$store->method('setRegister')->willReturnSelf();
		$store->method('setSchema')->willReturnCallback(static function (string $slug) use (&$schema, &$store) {
			$schema = $slug;
			return $store;
		});
		$store->method('findAll')->willReturnCallback(static function () use (&$schema, $rows): array {
			return ($rows[$schema] ?? []);
		});
		$location = $this->createConfiguredMock(RegisterLocation::class, ['getRegisterSlug' => 'shillinq']);

		$sequences = $this->createMock(InvoiceNumberSequenceService::class);
		$sequences->method('patternOf')->willReturnCallback(
			static fn (string $administrationId, string $kind): string => ($kind === InvoiceNumberSequenceService::KIND_SALES ? '{year}-{seq:4}' : 'BIL-{year}-{seq:4}')
		);
		$seeded = [];
		$sequences->expects(self::exactly(2))->method('seed')->willReturnCallback(
			static function (string $administrationId, string $kind, int $year, int $lastValue) use (&$seeded): bool {
				$seeded[$administrationId . '/' . $kind] = [$year, $lastValue];
				return true;
			}
		);
		$io = $this->createMock(IOutput::class);
		$io->expects(self::once())->method('info')->with('Shillinq: 2 invoice number series started or raised for 1 administration(s).');
		$io->expects(self::never())->method('warning');

		(new SeedInvoiceNumberSequences(
			sequences: $sequences,
			objectService: $store,
			registerLocation: $location,
			logger: $this->createMock(LoggerInterface::class),
			today: new DateTimeImmutable('2026-06-01'),
		))->run($io);

		self::assertSame(['adm-1/sales' => [2026, 12], 'adm-1/billable' => [2026, 0]], $seeded);
	}//end testAnotherAdministrationsNumberIsNotCounted()
}//end class
