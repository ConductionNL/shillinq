<?php

/**
 * Unit tests for the register and administration VatLineBackfill reads and writes in.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Vat
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-20-tax-vat-return-from-books/tasks.md#task-1.3
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Vat;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectPatch as PublishedObjectPatch;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Service\Vat\VatLineBackfill;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Every read and every patch of the backfill goes to the app's own register,
 * and an untagged line takes the VAT settings of its own administration's account.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class VatLineBackfillScopeTest extends TestCase {

	/**
	 * An untagged line in adm-1 is stamped from adm-1's account 8000 (21%), not
	 * from the account with the same number in adm-2 (9%), and every register the
	 * backfill named, for reads and for the patch, is the app's register.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-20-tax-vat-return-from-books/tasks.md#task-1.3
	 */
	public function testAnUntaggedLineUsesItsOwnAdministrationsAccountInTheAppsRegister(): void {
		$seed = [
			'GLTransaction' => [
				['id' => 'tx-1', 'state' => 'posted', 'administrationId' => 'adm-1', 'postingDate' => '2026-08-01', 'sourceReference' => 'JournalEntry:je-1'],
			],
			'GLLine' => [
				['id' => 'l1', 'transactionId' => 'tx-1', 'accountNumber' => '8000', 'side' => 'credit', 'amount' => 100.0, 'administrationId' => 'adm-1'],
			],
			'Account' => [
				['id' => 'acc-2-8000', 'accountNumber' => '8000', 'accountType' => 'revenue', 'vatApplicable' => true, 'vatRate' => 9,
					'administrationId' => 'adm-2'],
				['id' => 'acc-1-8000', 'accountNumber' => '8000', 'accountType' => 'revenue', 'vatApplicable' => true, 'vatRate' => 21,
					'administrationId' => 'adm-1'],
			],
			'VatTariff' => json_decode((string)file_get_contents(__DIR__ . '/../../../../lib/Settings/seeds/btw-tariffs-2026.json'), true)['tariffs'],
		];
		$saved = [];
		$store = new class ($seed, $saved) extends InMemoryObjectServiceStub {

			/**
			 * Every register named, by setRegister or by a patch target.
			 *
			 * @var list<string>
			 */
			public array $registers = [];

			/**
			 * Record the register.
			 *
			 * @param string|int $register Register slug.
			 *
			 * @return static
			 */
			public function setRegister(string|int $register): static {
				$this->registers[] = (string)$register;
				return parent::setRegister($register);
			}

			/**
			 * Record the patch target's register.
			 *
			 * @param ObjectPatch|PublishedObjectPatch $patch         The patch.
			 * @param bool                             $_rbac         Apply RBAC.
			 * @param bool                             $_multitenancy Apply organisation scoping.
			 *
			 * @return ObjectEntityInterface
			 */
			public function patchObject(ObjectPatch|PublishedObjectPatch $patch, bool $_rbac = true, bool $_multitenancy = true): ObjectEntityInterface {
				$this->registers[] = 'patch:' . (string)$patch->target->register;
				return parent::patchObject($patch, $_rbac, $_multitenancy);
			}
		};
		$location = $this->createStub(RegisterLocation::class);
		$location->method('getRegisterSlug')->willReturn('shillinq');
		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $default
		);

		$result = (new VatLineBackfill($store, $location, $appConfig, $this->createStub(LoggerInterface::class)))->run();

		self::assertSame(['stamped' => 1, 'unresolved' => 0], $result);
		$line = $store->setSchema('GLLine')->findAll()[0];
		if (is_array($line) === false) {
			$line = $line->jsonSerialize();
		}

		self::assertSame('high', $line['vatTariffCode']);
		self::assertContains('patch:shillinq', $store->registers);
		$reads = array_filter($store->registers, static fn (string $r): bool => str_starts_with($r, 'patch:') === false);
		self::assertSame(['shillinq'], array_values(array_unique($reads)));
	}//end testAnUntaggedLineUsesItsOwnAdministrationsAccountInTheAppsRegister()
}//end class
