<?php

/**
 * PayoutMatchingService tests (receivables-provider-payouts task 2.2)
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Payout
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

namespace OCA\Shillinq\Tests\Unit\Service\Payout;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\Payout\PayoutMatchingService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use OCA\Shillinq\Support\RegisterSlug;
use OCA\Shillinq\Util\ObjectRows;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Each payout line is matched to the request, deposit or web shop invoice it paid.
 *
 *
 * @spec openspec/changes/archive/2026-11-24-receivables-provider-payouts/tasks.md#task-2.2
 */
#[CoversClass(\OCA\Shillinq\Service\Payout\PayoutMatchingService::class)]
#[UsesClass(RegisterSlug::class)]
#[UsesClass(ObjectRows::class)]
final class PayoutMatchingServiceTest extends TestCase {

	/**
	 * Whether findAll() ignores its filters and answers every row of the schema.
	 *
	 * @var bool
	 */
	private bool $filtersIgnored = false;

	/**
	 * The register slug the app config answers; null for the default.
	 *
	 * @var string|null
	 */
	private ?string $registerSlug = null;

	/**
	 * The registers scoped to.
	 *
	 * @var array<int, string>
	 */
	private array $registers = [];

	/**
	 * The register rows by schema.
	 *
	 * @var array<string, list<array<string, mixed>>>
	 */
	private array $rows = [
		'PaymentRequest' => [
			['id' => 'pr-1', 'administrationId' => 'THV', 'paymentIntentId' => 'tr_example0001', 'invoiceReference' => 'inv-0601'],
			['id' => 'pr-2', 'administrationId' => 'THV', 'providerPaymentId' => 'tr_example0002', 'invoiceReference' => 'inv-0602'],
			['id' => 'pr-other', 'administrationId' => 'ELSE', 'paymentIntentId' => 'tr_example0007'],
		],
		'DepositPayment' => [
			['id' => 'dep-1', 'administrationId' => 'THV', 'paymentIntentId' => 'tr_example0003', 'arInvoiceId' => 'inv-0603'],
		],
		'ARInvoice' => [
			['id' => 'inv-0604', 'administrationId' => 'THV', 'webshop' => ['paymentReference' => 'tr_example0004']],
		],
	];

	/**
	 * The matcher over the rows; the object service filters on dotted paths as OpenRegister does.
	 *
	 * @return PayoutMatchingService
	 */
	private function matcher(): PayoutMatchingService {
		$schema = '';
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('setRegister')->willReturnCallback(
			function (string|int $register) use ($objects): ObjectServiceInterface {
				$this->registers[] = (string)$register;
				return $objects;
			}
		);
		$objects->method('setSchema')->willReturnCallback(
			static function (string|int $slug) use (&$schema, $objects): ObjectServiceInterface {
				$schema = (string)$slug;
				return $objects;
			}
		);
		$objects->method('findAll')->willReturnCallback(
			function (array $config) use (&$schema): array {
				if ($this->filtersIgnored === true) {
					return ($this->rows[$schema] ?? []);
				}

				return array_values(
					array_filter(
						($this->rows[$schema] ?? []),
						static function (array $row) use ($config): bool {
							foreach ((array)($config['filters'] ?? []) as $path => $wanted) {
								$value = $row;
								foreach (explode('.', (string)$path) as $key) {
									$value = (((array)$value)[$key] ?? null);
								}

								if ($value !== $wanted) {
									return false;
								}
							}

							return true;
						}
					)
				);
			}
		);
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default=''): string => ($key === 'register' && $this->registerSlug !== null) ? $this->registerSlug : $default
		);

		return new PayoutMatchingService(objectService: $objects, appConfig: $config);
	}//end matcher()

	/**
	 * Payments match a request by either id field, a deposit and a web shop invoice;
	 * a refund matches the invoice of its original payment; the rest stays unmatched.
	 *
	 * @return void
	 */
	public function testEachLineIsMatchedToWhatItPaid(): void {
		$payout = $this->matcher()->match(
			[
				'administrationId' => 'THV',
				'settlementReference' => 'st_example0001',
				'state' => 'received',
				'lines' => [
					['providerPaymentId' => 'tr_example0001', 'type' => 'payment', 'amount' => 145.2],
					['providerPaymentId' => 'tr_example0002', 'type' => 'payment', 'amount' => 60.0],
					['providerPaymentId' => 'tr_example0003', 'type' => 'payment', 'amount' => 50.0],
					['providerPaymentId' => 'tr_example0004', 'type' => 'payment', 'amount' => 12.5],
					['providerPaymentId' => 're_example0005', 'type' => 'refund', 'amount' => 22.85, 'originalPaymentId' => 'tr_example0003'],
					['providerPaymentId' => 'tr_example0099', 'type' => 'payment', 'amount' => 18.0],
					['providerPaymentId' => 'tr_example0007', 'type' => 'payment', 'amount' => 9.0],
					'not-a-line',
				],
			]
		);

		$this->assertSame(
			[
				['matched', 'pr-1', 'payment-request'],
				['matched', 'pr-2', 'payment-request'],
				['matched', 'dep-1', 'deposit'],
				['matched', 'inv-0604', 'invoice'],
				['matched', 'inv-0603', 'invoice'],
				['unmatched', null, null],
				['unmatched', null, null],
			],
			array_map(
				static fn (array $line): array => [$line['status'], ($line['matchedObjectId'] ?? null), ($line['matchedObjectType'] ?? null)],
				$payout['lines']
			)
		);
		$this->assertSame(5, $payout['matchedLineCount']);
		$this->assertSame(2, $payout['unmatchedLineCount']);
		$this->assertSame('matched', $payout['state']);
		$this->assertSame(
			['tr_example0099', 'tr_example0007'],
			array_column(PayoutMatchingService::unmatched($payout), 'providerPaymentId')
		);
	}//end testEachLineIsMatchedToWhatItPaid()

	/**
	 * A bookkeeper's earlier match is kept, a booked payout keeps its state, and a refund
	 * whose original payment names no invoice stays unmatched.
	 *
	 * @return void
	 */
	public function testEarlierMatchesAndStatesAreKept(): void {
		$this->rows['PaymentRequest'][] = ['id' => 'pr-3', 'administrationId' => 'THV', 'paymentIntentId' => 'tr_example0008'];
		$payout = $this->matcher()->match(
			[
				'administrationId' => 'THV',
				'state' => 'booked',
				'lines' => [
					['providerPaymentId' => 'tr_example0099', 'type' => 'payment', 'amount' => 18.0, 'status' => 'matched', 'matchedObjectId' => 'inv-by-hand'],
					['providerPaymentId' => 'cb_example0009', 'type' => 'chargeback', 'amount' => 30.0, 'originalPaymentId' => 'tr_example0008'],
				],
			]
		);

		$this->assertSame('inv-by-hand', $payout['lines'][0]['matchedObjectId']);
		$this->assertSame('unmatched', $payout['lines'][1]['status']);
		$this->assertSame('booked', $payout['state']);
	}//end testEarlierMatchesAndStatesAreKept()
	/**
	 * A payout that names no administration takes the one of its first match; later lines must belong to it.
	 *
	 * @return void
	 */
	public function testAPayoutWithoutAdministrationTakesTheOneOfItsFirstMatch(): void {
		$payout = $this->matcher()->match(
			[
				'settlementReference' => 'st_example0002',
				'state' => 'received',
				'lines' => [
					['providerPaymentId' => 'tr_example0099', 'type' => 'payment', 'amount' => 18.0],
					['providerPaymentId' => 'tr_example0002', 'type' => 'payment', 'amount' => 60.0],
					['providerPaymentId' => 'tr_example0007', 'type' => 'payment', 'amount' => 5.0],
				],
			]
		);

		self::assertSame('THV', $payout['administrationId']);
		self::assertSame(['unmatched', 'matched', 'unmatched'], array_column($payout['lines'], 'status'));
		self::assertSame('pr-2', $payout['lines'][1]['matchedObjectId']);
		self::assertSame(1, $payout['matchedLineCount']);
	}//end testAPayoutWithoutAdministrationTakesTheOneOfItsFirstMatch()

	/**
	 * A query layer that ignores the filter cannot match every row: each row
	 * is re-checked, so a row without the id, with it nested where a scalar is
	 * expected, or of no usable shape is passed over; an entity row is read
	 * through jsonSerialize(). An empty register setting reads as shillinq.
	 *
	 * @return void
	 */
	public function testRowsAreRecheckedWhenTheQueryIgnoresItsFilter(): void {
		$this->filtersIgnored = true;
		$this->registerSlug   = '';
		$entity = $this->createMock(\JsonSerializable::class);
		$entity->method('jsonSerialize')->willReturn(['id' => 'inv-entity', 'administrationId' => 'THV', 'webshop' => ['paymentReference' => 'tr_entity']]);
		$this->rows = [
			'PaymentRequest' => [
				['id' => 'pr-x', 'administrationId' => 'THV', 'paymentIntentId' => 'tr_other'],
				['id' => 'pr-nested', 'administrationId' => 'THV', 'paymentIntentId' => ['tr_entity']],
			],
			'ARInvoice' => [
				['id' => 'inv-flat', 'administrationId' => 'THV', 'webshop' => 'not-a-group'],
				'not-a-row',
				$entity,
			],
		];

		$payout = $this->matcher()->match(
			[
				'administrationId' => 'THV',
				'lines' => [
					['providerPaymentId' => 'tr_entity', 'type' => 'payment', 'amount' => 10.0],
					['providerPaymentId' => '', 'type' => 'payment', 'amount' => 1.0],
					['providerPaymentId' => 're_1', 'type' => 'refund', 'amount' => 2.0, 'originalPaymentId' => 'tr_entity'],
					['providerPaymentId' => 're_2', 'type' => 'refund', 'amount' => 3.0, 'originalPaymentId' => 'tr_nowhere'],
				],
			]
		);

		self::assertSame(
			[['matched', 'inv-entity', 'invoice'], ['unmatched', null, null], ['matched', 'inv-entity', 'invoice'], ['unmatched', null, null]],
			array_map(
				static fn (array $line): array => [$line['status'], ($line['matchedObjectId'] ?? null), ($line['matchedObjectType'] ?? null)],
				$payout['lines']
			)
		);
		self::assertSame(['shillinq'], array_values(array_unique($this->registers)));
	}//end testRowsAreRecheckedWhenTheQueryIgnoresItsFilter()
}//end class
