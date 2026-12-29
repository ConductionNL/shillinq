<?php

/**
 * Unit tests for DebtorCreditService: who can hold credit, what keeping
 * credit refuses, and how open credit is used for a new request.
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
 * @spec openspec/changes/archive/2026-11-24-receivables-object-request-refund-and-credit/specs/object-payment-requests/spec.md (REQ-ORC-003)
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\Shillinq\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\DebtorCreditService;
use OCA\Shillinq\Service\Lifecycle\ObjectTransitionRunner;
use OCA\Shillinq\Service\PaymentRevenueAccountResolver;
use OCA\Shillinq\Service\PaymentSettlementService;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The service over an in-memory register and a recorded transition runner.
 */
#[CoversClass(DebtorCreditService::class)]
#[UsesClass(ObjectIdentifier::class)]
#[UsesClass(PaymentRevenueAccountResolver::class)]
#[UsesClass(PaymentSettlementService::class)]
final class DebtorCreditServiceTest extends TestCase {
	/**
	 * The transitions run, as [objectId, action].
	 *
	 * @var list<array{0:string,1:string}>
	 */
	private array $runs = [];

	/**
	 * The service with the given settings.
	 *
	 * @param ObjectServiceInterface $objects       The object service.
	 * @param string                 $creditAccount The paymentCreditAccount setting.
	 * @param string                 $register      The register setting.
	 *
	 * @return DebtorCreditService
	 */
	private function service(ObjectServiceInterface $objects, string $creditAccount = '1450', string $register = 'shillinq'): DebtorCreditService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => match ($key) {
				'register' => $register,
				DebtorCreditService::CONFIG_KEY => $creditAccount,
				default => $default,
			}
		);
		$transitions = $this->createMock(ObjectTransitionRunner::class);
		$transitions->method('run')->willReturnCallback(
			function (string $objectId, string $action): void {
				$this->runs[] = [$objectId, $action];
			}
		);

		return new DebtorCreditService(
			objectService: $objects,
			appConfig: $appConfig,
			transitions: $transitions,
			revenueAccounts: new PaymentRevenueAccountResolver(appConfig: $appConfig)
		);
	}//end service()

	/**
	 * A request from a recognisable debtor.
	 *
	 * @param array<string,mixed> $overrides Fields to change.
	 *
	 * @return array<string,mixed>
	 */
	private static function request(array $overrides = []): array {
		return array_merge(
			[
				'id' => 'pr-1',
				'requestType' => 'event-fee',
				'amount' => 40.0,
				'revenueAccount' => '8050',
				'administrationId' => 'adm-1',
				'debtor' => ['email' => 'Mila@Example.nl'],
			],
			$overrides
		);
	}//end request()

	/**
	 * A debtor that is not a map, or has neither customer nor valid email, has no key.
	 *
	 * @return void
	 */
	public function testDebtorKeyNeedsACustomerOrAValidEmail(): void {
		$this->assertSame('', DebtorCreditService::debtorKey(['debtor' => 'Mila']));
		$this->assertSame('', DebtorCreditService::debtorKey(['debtor' => ['email' => 'not-an-email']]));
		$this->assertSame('mila@example.nl', DebtorCreditService::debtorKey(['debtor' => ['email' => ' Mila@Example.nl ']]));
		$this->assertSame('cm-7', DebtorCreditService::debtorKey(['customerId' => 'cm-7', 'debtor' => []]));
	}//end testDebtorKeyNeedsACustomerOrAValidEmail()

	/**
	 * Keeping credit refuses no amount, no credit account and no revenue account, and saves nothing.
	 *
	 * @return void
	 */
	public function testKeepingCreditRefusesWhatCannotBeBooked(): void {
		$store = new InMemoryObjectServiceStub();
		$cases = [
			[self::request(['amount' => 0]), '1450', 'nothing to keep as credit'],
			[self::request(), '', 'No customer credit account is set'],
			[self::request(['revenueAccount' => '', 'requestType' => 'unknown-fee']), '1450', 'No revenue account is mapped for request type "unknown-fee"'],
		];
		foreach ($cases as [$request, $creditAccount, $message]) {
			try {
				$this->service($store, $creditAccount)->credit($request);
				$this->fail('Expected a refusal: ' . $message);
			} catch (InvalidArgumentException $e) {
				$this->assertStringContainsString($message, $e->getMessage());
			}
		}

		$this->assertSame([], $store->saved);
		$this->assertSame([], $this->runs);
	}//end testKeepingCreditRefusesWhatCannotBeBooked()

	/**
	 * Applying credit to an unrecognisable debtor answers the request as given, without reading credit.
	 *
	 * @return void
	 */
	public function testApplyOpenCreditLeavesAnUnknownDebtorAlone(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->never())->method('findAll');
		$request = self::request(['debtor' => ['email' => 'nope']]);

		$this->assertSame($request, $this->service($objects)->applyOpenCredit($request, 'clerk'));
	}//end testApplyOpenCreditLeavesAnUnknownDebtorAlone()

	/**
	 * Used-up and id-less credits are skipped; the open one pays the request.
	 *
	 * @return void
	 */
	public function testApplyOpenCreditSkipsEmptyAndIdlessCredits(): void {
		$open  = ['debtorKey' => 'mila@example.nl', 'administrationId' => 'adm-1', 'state' => 'open'];
		$store = new InMemoryObjectServiceStub(
			[
				'DebtorCredit' => [
					['id' => 'dc-empty', 'remaining' => 0.0] + $open,
					['remaining' => 25.0] + $open,
					['id' => 'dc-open', 'remaining' => 15.0] + $open,
				],
			]
		);

		$result = $this->service($store, '1450', '')->applyOpenCredit(self::request(), 'clerk');

		$this->assertSame('credit', $result['settlements'][0]['method'] ?? null);
		$this->assertSame(15.0, $result['settlements'][0]['amount']);
		$this->assertSame('dc-open', $result['settlements'][0]['reference']);
		$this->assertSame('clerk', $result['settlements'][0]['actor']);
		$credits = array_values(array_filter($store->saved, static fn (array $save): bool => $save['schema'] === 'DebtorCredit'));
		$this->assertCount(1, $credits);
		$this->assertSame('dc-open', $credits[0]['object']['id']);
		$this->assertSame('used', $credits[0]['object']['state']);
	}//end testApplyOpenCreditSkipsEmptyAndIdlessCredits()

	/**
	 * Joris's open credit of 85.00 pays a new request of 60.00 at once: the request is
	 * settled by credit, the credit keeps 25.00 and stays open (REQ-ORC-004).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-payment-refunds-and-credit/spec.md#scenario-joriss-credit-pays-the-next-event
	 */
	public function testOpenCreditPaysTheNextRequestAndKeepsTheRest(): void {
		$store = new InMemoryObjectServiceStub(
			[
				'DebtorCredit' => [
					['id' => 'dc-joris', 'debtorKey' => 'joris@example.nl', 'administrationId' => 'adm-1', 'state' => 'open', 'amount' => 85.0, 'remaining' => 85.0],
				],
			]
		);
		$request = self::request(['amount' => 60.0, 'debtor' => ['email' => 'Joris@Example.nl']]);

		$result = $this->service($store)->applyOpenCredit($request, 'app:larpinq');

		$this->assertSame('credit', $result['settlements'][0]['method']);
		$this->assertSame(60.0, $result['settlements'][0]['amount']);
		$this->assertSame('dc-joris', $result['settlements'][0]['reference']);
		$this->assertSame('credit', $result['settledVia'] ?? null);
		$this->assertNotSame('', (string)($result['settledAt'] ?? ''));
		$credits = array_values(array_filter($store->saved, static fn (array $save): bool => $save['schema'] === 'DebtorCredit'));
		$this->assertCount(1, $credits);
		$this->assertSame(25.0, $credits[0]['object']['remaining']);
		$this->assertSame('open', $credits[0]['object']['state']);
	}//end testOpenCreditPaysTheNextRequestAndKeepsTheRest()

	/**
	 * Keeping credit records an open DebtorCredit row that points at the posted JournalEntry.
	 *
	 * @return void
	 */
	public function testKeptCreditPointsAtItsPostedJournal(): void {
		$store = new InMemoryObjectServiceStub([]);

		$result = $this->service($store)->credit(self::request());

		$this->assertSame('credited', $result['state']);
		$journals = array_values(array_filter($store->saved, static fn (array $save): bool => $save['schema'] === 'JournalEntry'));
		$credits  = array_values(array_filter($store->saved, static fn (array $save): bool => $save['schema'] === 'DebtorCredit'));
		$this->assertCount(1, $journals);
		$this->assertCount(1, $credits);
		$journalId = $journals[0]['object']['id'];
		$this->assertNotSame('', $journalId);
		$this->assertSame([[$journalId, 'postDirect']], $this->runs);
		$this->assertSame($journalId, $credits[0]['object']['journalEntryId']);
		$this->assertSame('mila@example.nl', $credits[0]['object']['debtorKey']);
		$this->assertSame(40.0, $credits[0]['object']['remaining']);
		$this->assertSame('open', $credits[0]['object']['state']);
	}//end testKeptCreditPointsAtItsPostedJournal()

	/**
	 * A save that OpenRegister answers without an id is an error, and nothing is posted.
	 *
	 * @return void
	 */
	public function testASaveWithoutAnIdIsAnError(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->once())->method('saveObject')->willReturn($this->createMock(ObjectEntityInterface::class));

		try {
			$this->service($objects)->credit(self::request());
			$this->fail('Expected a RuntimeException.');
		} catch (RuntimeException $e) {
			$this->assertSame('The JournalEntry was saved but OpenRegister answered without an id.', $e->getMessage());
		}

		$this->assertSame([], $this->runs);
	}//end testASaveWithoutAnIdIsAnError()

	/**
	 * An empty register setting saves into the shillinq register.
	 *
	 * @return void
	 */
	public function testAnEmptyRegisterSettingMeansShillinq(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->once())->method('saveObject')
			->with($this->anything(), $this->callback(static fn (object $options): bool => $options->target->register === 'shillinq'))
			->willThrowException(new RuntimeException('stop'));

		$this->expectExceptionMessage('stop');
		$this->service($objects, '1450', '')->credit(self::request());
	}//end testAnEmptyRegisterSettingMeansShillinq()
}//end class
