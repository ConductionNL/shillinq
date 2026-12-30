<?php

/**
 * Unit tests for AccountingSourceReconciliationController.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/administration-import-migration/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\AccountingSourceReconciliationController;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Kernel\Contracts\TrialBalanceServiceInterface;
use OCA\Shillinq\Service\Import\AccountingSourceReader;
use OCA\Shillinq\Service\Import\ReconciliationService;
use OCP\AppFramework\Http;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * A stand-in for integriq's pull command, with the same constructor and answer slots.
 */
class FakeReconciliationPullEvent extends Event {

	/**
	 * The answer.
	 *
	 * @var array<string,mixed>|null
	 */
	public ?array $result = null;

	/**
	 * The refusal.
	 *
	 * @var array<string,string>|null
	 */
	public ?array $refusal = null;

	/**
	 * Whether it was answered.
	 *
	 * @var bool
	 */
	public bool $handled = false;

	/**
	 * Constructor.
	 *
	 * @param string $sourceApp     The app.
	 * @param string $connectionKey The connection.
	 * @param int    $cursor        The cursor.
	 * @param string $periodFrom    First day.
	 * @param string $periodTo      Last day.
	 * @param string $correlationId The batch id.
	 */
	public function __construct(
		public readonly string $sourceApp,
		public readonly string $connectionKey,
		public readonly int $cursor=0,
		public readonly string $periodFrom='',
		public readonly string $periodTo='',
		public readonly string $correlationId='',
	) {
		parent::__construct();
	}

	/**
	 * Whether it was answered.
	 *
	 * @return bool
	 */
	public function isHandled(): bool {
		return $this->handled;
	}

	/**
	 * The refusal.
	 *
	 * @return array<string,string>|null
	 */
	public function getRefusal(): ?array {
		return $this->refusal;
	}

	/**
	 * The answer.
	 *
	 * @return array<string,mixed>|null
	 */
	public function getResult(): ?array {
		return $this->result;
	}
}

/**
 * The reconciliation endpoint: membership, period validation, a refused source and a comparison.
 */
#[CoversClass(\OCA\Shillinq\Controller\AccountingSourceReconciliationController::class)]
#[CoversClass(\OCA\Shillinq\Service\Import\AccountingSourceReader::class)]
#[UsesClass(\OCA\Shillinq\Service\Import\ReconciliationService::class)]
final class AccountingSourceReconciliationControllerTest extends TestCase {

	/**
	 * The pulls the fake integriq received.
	 *
	 * @var list<FakeReconciliationPullEvent>
	 */
	private array $sent = [];

	/**
	 * The controller over a fake integriq answer and a fixed trial balance.
	 *
	 * @param array<string,mixed>       $query   The query parameters.
	 * @param array<string,mixed>|null  $answer  Integriq's answer.
	 * @param array<string,string>|null $refusal     A refusal instead.
	 * @param bool                      $ledgerFails Whether the trial balance throws.
	 *
	 * @return AccountingSourceReconciliationController
	 */
	private function controller(array $query, ?array $answer, ?array $refusal=null, bool $ledgerFails=false): AccountingSourceReconciliationController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default=null): mixed => ($query[$key] ?? $default));

		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			function (Event $event) use ($answer, $refusal): void {
				$this->sent[]    = $event;
				$event->handled = true;
				$event->refusal = $refusal;
				$event->result  = $answer;
			}
		);

		$trialBalance = $this->createMock(TrialBalanceServiceInterface::class);
		$trialBalance->method('compute')->willReturnCallback(
			static function () use ($ledgerFails): array {
				if ($ledgerFails === true) {
					throw new \RuntimeException('ledger down');
				}

				return [
					'data'  => [
						['accountNumber' => '1300', 'debitMovement' => 100.0, 'creditMovement' => 0.0],
						['accountNumber' => '8000', 'debitMovement' => 0.0, 'creditMovement' => 100.0],
					],
					'total' => 2,
				];
			}
		);

		$context = $this->createMock(AdministrationContextServiceInterface::class);
		$context->method('canAccess')->willReturnCallback(static fn (string $id): bool => $id === 'adm-1');
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => $text);

		return new AccountingSourceReconciliationController(
			request: $request,
			reader: new AccountingSourceReader(eventDispatcher: $dispatcher, logger: new NullLogger(), commandEvent: FakeReconciliationPullEvent::class),
			reconciliation: new ReconciliationService(trialBalance: $trialBalance),
			administrationContext: $context,
			l10n: $l10n,
			logger: new NullLogger(),
		);
	}//end controller()

	/**
	 * A November 2026 query.
	 *
	 * @return array<string,string>
	 */
	private static function november(): array {
		return ['periodId' => '2026-11', 'periodFrom' => '2026-11-01', 'periodTo' => '2026-11-30'];
	}//end november()

	/**
	 * A member gets the rows; the pull asks only for balances, in the period.
	 *
	 * @return void
	 */
	public function testAMemberGetsTheComparison(): void {
		$answer   = ['balances' => ['1300' => 112.5, '8000' => -100.0], 'findings' => [], 'mutations' => []];
		$response = $this->controller(query: self::november(), answer: $answer)->show(administrationId: 'adm-1');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		$data = $response->getData();
		self::assertFalse($data['reconciled']);
		self::assertSame('eboekhouden', $data['connection']);
		self::assertSame([], $data['findings']);
		self::assertCount(1, $this->sent);
		self::assertSame(PHP_INT_MAX, $this->sent[0]->cursor);
		self::assertSame('2026-11-01', $this->sent[0]->periodFrom);
		self::assertSame('2026-11-30', $this->sent[0]->periodTo);
		self::assertSame('eboekhouden', $this->sent[0]->connectionKey);

	}//end testAMemberGetsTheComparison()

	/**
	 * Equal balances read as reconciled.
	 *
	 * @return void
	 */
	public function testEqualBalancesAreReconciled(): void {
		$answer   = ['balances' => ['1300' => 100.0, '8000' => -100.0]];
		$response = $this->controller(query: self::november(), answer: $answer)->show(administrationId: 'adm-1');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertTrue($response->getData()['reconciled']);

	}//end testEqualBalancesAreReconciled()

	/**
	 * Another administration reads as not found and nothing is pulled.
	 *
	 * @return void
	 */
	public function testANonMemberGetsTheMaskedNotFound(): void {
		$response = $this->controller(query: self::november(), answer: ['balances' => []])->show(administrationId: 'adm-2');

		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		self::assertSame([], $this->sent);

	}//end testANonMemberGetsTheMaskedNotFound()

	/**
	 * A period without valid days is a 400 and nothing is pulled.
	 *
	 * @return void
	 */
	public function testAnInvalidPeriodIsRefused(): void {
		$query = ['periodId' => '2026-11', 'periodFrom' => '2026-11-30', 'periodTo' => '2026-11-01'];
		$response = $this->controller(query: $query, answer: ['balances' => []])->show(administrationId: 'adm-1');
		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame('invalid-period', $response->getData()['error']);

		$response = $this->controller(query: ['periodFrom' => 'nov', 'periodTo' => '2026-11-30', 'periodId' => '2026-11'], answer: null)->show(administrationId: 'adm-1');
		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame([], $this->sent);

	}//end testAnInvalidPeriodIsRefused()

	/**
	 * A refused source is a 502 with the refusal as a finding.
	 *
	 * @return void
	 */
	public function testARefusedSourceIsABadGateway(): void {
		$refusal  = ['reason' => 'The source is disabled.', 'code' => 'source-disabled'];
		$response = $this->controller(query: self::november(), answer: null, refusal: $refusal)->show(administrationId: 'adm-1');

		self::assertSame(Http::STATUS_BAD_GATEWAY, $response->getStatus());
		self::assertSame('source-unavailable', $response->getData()['error']);
		self::assertSame('accounting-source-refused', $response->getData()['findings'][0]['code']);

	}//end testARefusedSourceIsABadGateway()

	/**
	 * A source with no balances and only a warning is still compared.
	 *
	 * @return void
	 */
	public function testEmptyBalancesWithAWarningAreCompared(): void {
		$answer   = ['balances' => [], 'findings' => [['severity' => 'warning', 'code' => 'source-empty-period', 'message' => 'No mutations.']]];
		$response = $this->controller(query: self::november(), answer: $answer)->show(administrationId: 'adm-1');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame('source-empty-period', $response->getData()['findings'][0]['code']);

	}//end testEmptyBalancesWithAWarningAreCompared()

	/**
	 * A comparison that throws is a 500 without the exception's text.
	 *
	 * @return void
	 */
	public function testAFailingComparisonIsAServerError(): void {
		$answer   = ['balances' => ['1300' => 100.0]];
		$response = $this->controller(query: self::november(), answer: $answer, ledgerFails: true)->show(administrationId: 'adm-1');

		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		self::assertSame(['error' => 'reconcile-failed'], $response->getData());

	}//end testAFailingComparisonIsAServerError()
}//end class
