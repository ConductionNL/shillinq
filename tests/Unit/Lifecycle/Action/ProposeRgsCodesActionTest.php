<?php

/**
 * ProposeRgsCodesAction: the move into BBV mode proposes a code per account
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/bbv-rgs-mapping-wired/specs/bookkeeping-bbv-compliance/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle\Action;

use OCA\OpenRegister\Lifecycle\LifecycleActionContext;
use OCA\Shillinq\Lifecycle\Action\ProposeRgsCodesAction;
use OCA\Shillinq\Service\BbvMigration\RgsAccountMapper;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Every unmapped account gets the proposed code; the administration is marked BBV.
 */
final class ProposeRgsCodesActionTest extends TestCase {

	/** @var array<int, array{schema:string, object:array<string,mixed>}> */
	private array $saved = [];

	/**
	 * The action over an in-memory register holding these accounts and the RGS-decentraal set.
	 *
	 * @param array<int, array<string, mixed>> $accounts The accounts.
	 *
	 * @return ProposeRgsCodesAction
	 */
	private function action(array $accounts): ProposeRgsCodesAction {
		$store = new InMemoryObjectServiceStub(
			data: [
				'Account' => $accounts,
				'RgsDecentraalRekening' => [
					['id' => 'rgs-1', 'rgsDecentraalCode' => 'WLasOlpOlp', 'referentienummer' => '4.2.5.0.0', 'omschrijvingKort' => 'Onderhoud wegen'],
					['id' => 'rgs-2', 'rgsDecentraalCode' => 'BVrzRes', 'rgsCode' => '2310', 'omschrijvingKort' => 'Bestemmingsreserve'],
				],
			],
			saveSink: $this->saved
		);
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default): string => ($key === 'register' ? 'shillinq' : $default)
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($store);

		return new ProposeRgsCodesAction(new RgsAccountMapper($container, $config), $store, $config);
	}

	/**
	 * Run the action on administration adm-1.
	 *
	 * @param ProposeRgsCodesAction $action The action.
	 *
	 * @return array<string, mixed> The administration it returns.
	 */
	private function enterBbv(ProposeRgsCodesAction $action): array {
		return $action->execute(
			new LifecycleActionContext(
				objectData: ['id' => 'adm-1', 'name' => 'Gemeente Lemelerveld', 'status' => 'actief'],
				previousData: [],
				parameters: [],
				actionName: ProposeRgsCodesAction::NAME
			)
		);
	}

	/**
	 * The saved version of an account, or null when it was not written.
	 *
	 * @param string $id The account id.
	 *
	 * @return array<string, mixed>|null
	 */
	private function savedAccount(string $id): ?array {
		foreach ($this->saved as $write) {
			if (($write['object']['id'] ?? null) === $id) {
				return $write['object'];
			}
		}

		return null;
	}

	public function testEveryUnmappedAccountGetsItsProposedCodeAndTheAdministrationIsMarkedBbv(): void {
		$administration = $this->enterBbv($this->action([
			['id' => 'acc-wegen', 'administrationId' => 'adm-1', 'accountNumber' => '4250', 'code' => '4250', 'name' => 'Wegen', 'referentienummer' => '4.2.5.0.0'],
			['id' => 'acc-reserve', 'administrationId' => 'adm-1', 'accountNumber' => '2310', 'code' => '2310', 'name' => 'Reserve'],
		]));

		$this->assertTrue($administration['bbvCompliance']);
		$this->assertSame('actief', $administration['status']);

		$wegen = $this->savedAccount('acc-wegen');
		$this->assertSame('WLasOlpOlp', $wegen['proposedRgsDecentraalCode']);
		$this->assertSame(100, $wegen['rgsProposalConfidence']);
		$this->assertArrayNotHasKey('rgsDecentraalCode', $wegen, 'a proposal waits for the bookkeeper and does not set the code itself');

		$reserve = $this->savedAccount('acc-reserve');
		$this->assertSame('BVrzRes', $reserve['proposedRgsDecentraalCode']);
		$this->assertSame(80, $reserve['rgsProposalConfidence']);
	}

	public function testAnAccountThatAlreadyHasACodeIsLeftAlone(): void {
		$this->enterBbv($this->action([
			['id' => 'acc-mapped', 'administrationId' => 'adm-1', 'accountNumber' => '4250', 'code' => '4250', 'name' => 'Wegen', 'rgsDecentraalCode' => 'WLasOlpOlp'],
		]));

		$this->assertNull($this->savedAccount('acc-mapped'));
	}

	public function testAnAccountWithoutAProposalStopsTheMove(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('9999');

		$this->enterBbv($this->action([
			['id' => 'acc-wegen', 'administrationId' => 'adm-1', 'accountNumber' => '4250', 'code' => '4250', 'name' => 'Wegen', 'referentienummer' => '4.2.5.0.0'],
			['id' => 'acc-unknown', 'administrationId' => 'adm-1', 'accountNumber' => '9999', 'code' => '9999', 'name' => 'Volstrekt onbekend'],
		]));
	}
}
