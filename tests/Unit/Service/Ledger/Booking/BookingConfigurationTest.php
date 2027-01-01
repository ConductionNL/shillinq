<?php

/**
 * Unit tests for BookingConfiguration.
 *
 * BookingConfiguration reads what a native booking needs from OpenRegister:
 * the VAT codes of an administration (the shared defaults, then its own) and
 * its accounts by identity. These tests pin which rows reach the tables and
 * the query each read asks.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Ledger\Booking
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

namespace OCA\Shillinq\Tests\Unit\Service\Ledger\Booking;

use JsonSerializable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\Ledger\Booking\BookingConfiguration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * vatCodes(), ledgers() and rows() over a scripted object service.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(BookingConfiguration::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\AccountLedgers::class)]
#[UsesClass(\OCA\Shillinq\Service\Ledger\Booking\VatCodeTable::class)]
final class BookingConfigurationTest extends TestCase {

	/**
	 * The shared codes and the administration's own are bookable; another
	 * administration's code is left out.
	 *
	 * @return void
	 */
	public function testAnAdministrationSeesSharedCodesAndItsOwnOnly(): void {
		$config = $this->configuration(rows: [
			self::vat('SHARED', ''),
			self::vat('OWN', 'adm-1'),
			self::vat('OTHER', 'adm-2'),
		]);

		self::assertSame(['SHARED', 'OWN'], array_keys($config->vatCodes(administrationId: 'adm-1')));
	}//end testAnAdministrationSeesSharedCodesAndItsOwnOnly()

	/**
	 * A code of the administration's own replaces a shared code of the same name.
	 *
	 * @return void
	 */
	public function testAnOwnCodeReplacesASharedCodeOfTheSameName(): void {
		$config = $this->configuration(rows: [
			self::vat('BTW0', '', 'SHARED-T'),
			self::vat('BTW0', 'adm-1', 'OWN-T'),
		]);

		$codes = $config->vatCodes(administrationId: 'adm-1');

		self::assertSame(['BTW0'], array_keys($codes));
		self::assertSame('OWN-T', $codes['BTW0']['tariffCode']);
	}//end testAnOwnCodeReplacesASharedCodeOfTheSameName()

	/**
	 * The accounts are asked for by administration and answered by number.
	 *
	 * @return void
	 */
	public function testTheLedgersAreTheAdministrationsAccounts(): void {
		$asked  = [];
		$service = $this->service(rows: [['id' => 'led-1', 'accountNumber' => '1000']], asked: $asked);
		$config  = new BookingConfiguration(objectService: $service, register: 'shillinq');

		$ledgers = $config->ledgers(administrationId: 'adm-1');

		self::assertSame('led-1', $ledgers->ledgerIdOf(accountNumber: '1000'));
		self::assertSame(['shillinq', 'Account', ['filters' => ['administrationId' => 'adm-1']]], $asked);
	}//end testTheLedgersAreTheAdministrationsAccounts()

	/**
	 * Rows come back as plain arrays, whether the service answers arrays or
	 * objects that serialise to them.
	 *
	 * @return void
	 */
	public function testRowsAreReturnedAsPlainArrays(): void {
		$entity = new class() implements JsonSerializable {

			/**
			 * The entity as an array.
			 *
			 * @return array<string,mixed>
			 */
			public function jsonSerialize(): array {
				return ['id' => 'obj-2'];
			}//end jsonSerialize()
		};
		$config = new BookingConfiguration(objectService: $this->service(rows: [['id' => 'obj-1'], $entity]), register: 'shillinq');

		self::assertSame([['id' => 'obj-1'], ['id' => 'obj-2']], $config->rows(schema: 'Account', query: []));
	}//end testRowsAreReturnedAsPlainArrays()

	/**
	 * A zero-rate VatCode row, which books no VAT and so needs no ledger link.
	 *
	 * @param string $code           The code.
	 * @param string $administration The owning administration, empty for a shared default.
	 * @param string $tariff         A tariff code, to tell two rows of one code apart.
	 *
	 * @return array<string,mixed>
	 */
	private static function vat(string $code, string $administration, string $tariff=''): array {
		return ['code' => $code, 'administrationId' => $administration, 'direction' => 'none', 'tariffCode' => $tariff];
	}//end vat()

	/**
	 * A configuration over an object service answering the given rows.
	 *
	 * @param array<int,mixed> $rows The rows every read answers.
	 *
	 * @return BookingConfiguration
	 */
	private function configuration(array $rows): BookingConfiguration {
		return new BookingConfiguration(objectService: $this->service(rows: $rows), register: 'shillinq');
	}//end configuration()

	/**
	 * An object service stub that answers the rows and notes the query of each read in `$asked`.
	 *
	 * @param array<int,mixed> $rows  The rows findAll answers.
	 * @param array<int,mixed> $asked Receives the register, schema and query of the last read.
	 *
	 * @return ObjectServiceInterface
	 */
	private function service(array $rows, array &$asked=[]): ObjectServiceInterface {
		$register = '';
		$schema   = '';
		$service  = $this->createStub(ObjectServiceInterface::class);
		$service->method('setRegister')->willReturnCallback(
			static function (string|int $slug) use (&$register, $service) {
				$register = (string)$slug;
				return $service;
			}
		);
		$service->method('setSchema')->willReturnCallback(
			static function (string|int $slug) use (&$schema, $service) {
				$schema = (string)$slug;
				return $service;
			}
		);
		$service->method('findAll')->willReturnCallback(
			static function (array $query=[]) use (&$asked, &$register, &$schema, $rows): array {
				$asked = [$register, $schema, $query];
				return $rows;
			}
		);

		return $service;
	}//end service()
}//end class
