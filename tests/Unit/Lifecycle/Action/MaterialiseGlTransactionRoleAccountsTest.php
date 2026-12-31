<?php

/**
 * MaterialiseGlTransactionAction posts to the role accounts of the
 * administration's own chart (ledger-booking-types task 8.6c3).
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle\Action
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle\Action;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Lifecycle\LifecycleActionContext;
use OCA\Shillinq\Lifecycle\Action\MaterialiseGlTransactionAction;
use OCA\Shillinq\Service\Ledger\ChartRoleAccounts;
use OCA\Shillinq\Service\Ledger\ChartRoleMissingException;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Role accounts per administration when posting invoices.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class MaterialiseGlTransactionRoleAccountsTest extends TestCase {

	/**
	 * The store behind the posting's ObjectService mock.
	 *
	 * @var InMemoryObjectStore
	 */
	private InMemoryObjectStore $store;

	/**
	 * The action, with role accounts read from the given Account rows per administration.
	 *
	 * @param array<string, list<array<string,mixed>>|\Throwable> $charts Account rows per administration, or the failure reading them.
	 * @param array<string, string>                    $overrides  App-config values.
	 *
	 * @return MaterialiseGlTransactionAction
	 */
	private function action(array $charts, array $overrides = []): MaterialiseGlTransactionAction {
		$this->store = new InMemoryObjectStore();
		$appConfig   = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($overrides[$key] ?? $default)
		);

		$accounts = $this->createMock(ObjectServiceInterface::class);
		$accounts->method('setRegister')->willReturnSelf();
		$accounts->method('setSchema')->willReturnSelf();
		$accounts->method('findAll')->willReturnCallback(
			static function (array $config) use ($charts): array {
				$chart = ($charts[(string) ($config['filters']['administrationId'] ?? '')] ?? []);
				if ($chart instanceof \Throwable) {
					throw $chart;
				}

				return $chart;
			}
		);

		return new MaterialiseGlTransactionAction(
			$this->store->mock($this),
			$appConfig,
			$this->createMock(LoggerInterface::class),
			roleAccounts: new ChartRoleAccounts(objectService: $accounts, appConfig: $appConfig)
		);
	}//end action()

	/**
	 * The accounts of a shipped chart seed.
	 *
	 * @param string $seed The seed file name without extension.
	 *
	 * @return list<array<string,mixed>>
	 */
	private static function seeded(string $seed): array {
		$data = json_decode((string) file_get_contents(__DIR__ . '/../../../../lib/Settings/seeds/' . $seed . '.json'), true);

		return $data['accounts'];
	}//end seeded()

	/**
	 * Post one purchase invoice of an administration and return its lines as [account, side, amount].
	 *
	 * @param MaterialiseGlTransactionAction $action         The action.
	 * @param string                         $administration The administration.
	 * @param array<string,mixed>            $parameters     Extra action parameters, such as the declared booking path.
	 *
	 * @return list<array{0:string,1:string,2:float}>
	 */
	private function postPurchase(MaterialiseGlTransactionAction $action, string $administration, array $parameters = []): array {
		$action->execute(
			new LifecycleActionContext(
				objectData: [
					'id' => 'ap-' . $administration, 'invoiceNumber' => 'INK-7', 'invoiceDate' => '2026-05-02',
					'administrationId' => $administration, 'totalAmount' => 121.0, 'taxAmount' => 21.0,
					'lines' => [['accountNumber' => '4310', 'amount' => 100.0, 'description' => 'Papier']],
					'state' => 'posted',
				],
				previousData: [],
				parameters: ['sourceSchema' => 'APInvoice'] + $parameters,
				actionName: MaterialiseGlTransactionAction::class
			)
		);

		return array_map(static fn (array $l): array => [$l['accountNumber'], $l['side'], $l['amount']], $this->store->savedOf('GLLine'));
	}//end postPurchase()

	/**
	 * A ZZP administration's purchase invoice posts input VAT on 1210, not the MKB 1230.
	 *
	 * @return void
	 */
	public function testAZzpPurchaseBooksInputVatOnItsOwnAccount(): void {
		$lines = $this->postPurchase(action: $this->action(charts: ['zzp-1' => self::seeded(seed: 'rgs-3.5-zzp')]), administration: 'zzp-1');

		self::assertSame([['4310', 'debit', 100.0], ['1210', 'debit', 21.0], ['2000', 'credit', 121.0]], $lines);
	}//end testAZzpPurchaseBooksInputVatOnItsOwnAccount()

	/**
	 * An MKB administration in the same installation keeps 1230.
	 *
	 * @return void
	 */
	public function testAnMkbPurchaseInTheSameInstallationBooksOnItsOwnChart(): void {
		$charts = ['zzp-1' => self::seeded(seed: 'rgs-3.5-zzp'), 'mkb-1' => self::seeded(seed: 'rgs-3.5-mkb')];

		$lines = $this->postPurchase(action: $this->action(charts: $charts), administration: 'mkb-1');

		self::assertSame([['4310', 'debit', 100.0], ['1230', 'debit', 21.0], ['2000', 'credit', 121.0]], $lines);
	}//end testAnMkbPurchaseInTheSameInstallationBooksOnItsOwnChart()

	/**
	 * The app configuration overrides the chart for every administration.
	 *
	 * @return void
	 */
	public function testTheAppConfigurationOverridesTheChart(): void {
		$action = $this->action(
			charts: ['zzp-1' => self::seeded(seed: 'rgs-3.5-zzp')],
			overrides: [MaterialiseGlTransactionAction::CFG_INPUT_VAT_ACCOUNT => '1290']
		);

		self::assertSame('1290', $this->postPurchase(action: $action, administration: 'zzp-1')[1][0]);
	}//end testTheAppConfigurationOverridesTheChart()

	/**
	 * A BBV administration books its input VAT on the BCF claim (1150), which its chart marks.
	 *
	 * @return void
	 */
	public function testABbvPurchaseBooksInputVatOnTheBcfClaim(): void {
		$lines = $this->postPurchase(action: $this->action(charts: ['gem-1' => self::seeded(seed: 'rgs-bbv')]), administration: 'gem-1');

		self::assertSame(['1150', 'debit', 21.0], $lines[1]);
	}//end testABbvPurchaseBooksInputVatOnTheBcfClaim()

	/**
	 * A chart that marks roles but none for input VAT refuses the purchase by role and administration.
	 *
	 * @return void
	 */
	public function testAChartWithoutTheRoleRefusesThePosting(): void {
		$chart  = array_values(
			array_filter(
				self::seeded(seed: 'rgs-bbv'),
				static fn (array $account): bool => ($account['postingRole'] ?? '') !== 'input-vat'
			)
		);
		$action = $this->action(charts: ['gem-1' => $chart]);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessageMatches('/gem-1.*"input-vat"/');
		$this->postPurchase(action: $action, administration: 'gem-1');
	}//end testAChartWithoutTheRoleRefusesThePosting()

	/**
	 * A chart that cannot be read is refused with the read error through the booking journal, not as a missing role.
	 *
	 * @return void
	 */
	public function testAChartReadFailureIsNotReportedAsAMissingRole(): void {
		$action = $this->action(charts: ['gem-1' => new RuntimeException('OpenRegister is unavailable')]);

		try {
			$this->postPurchase(action: $action, administration: 'gem-1', parameters: ['booking' => 'journal']);
			self::fail('The posting should have been refused.');
		} catch (RuntimeException $e) {
			self::assertSame('OpenRegister is unavailable', $e->getMessage());
			self::assertNotInstanceOf(ChartRoleMissingException::class, $e);
		}
	}//end testAChartReadFailureIsNotReportedAsAMissingRole()
}//end class
