<?php

/**
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-reporting-financial-statements
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\FinancialStatementController;
use OCA\Shillinq\Reporting\CashFlowCalculator;
use OCA\Shillinq\Reporting\CashFlowEngineStatement;
use OCA\Shillinq\Reporting\CashFlowLines;
use OCA\Shillinq\Reporting\ProfitLossComparison;
use OCA\Shillinq\Reporting\StatementCalculator;
use OCA\Shillinq\Service\AdministrationContextService;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCA\Shillinq\Tests\Unit\Reporting\Statement\VanDijkLedger;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The statement endpoints check the caller and the administration first (REQ-RFS-001, REQ-RFS-002).
 */
#[CoversClass(\OCA\Shillinq\Controller\FinancialStatementController::class)]
#[UsesClass(\OCA\Shillinq\Reporting\CashFlowCalculator::class)]
#[UsesClass(\OCA\Shillinq\Reporting\ProfitLossComparison::class)]
#[UsesClass(\OCA\Shillinq\Reporting\StatementCalculator::class)]
#[UsesClass(\OCA\Shillinq\Reporting\StatementPeriods::class)]
#[UsesClass(\OCA\Shillinq\Service\FiscalYearContextService::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
#[UsesClass(\OCA\Shillinq\Kernel\Exception\StatementRefusedException::class)]
class FinancialStatementControllerTest extends TestCase {

	/**
	 * A controller for a caller who belongs to the Van Dijk administration only.
	 *
	 * @param array<string, string>    $params     The request parameters.
	 * @param string|null              $userId     The caller.
	 * @param StatementCalculator|null $calculator The calculator; the seed's when null.
	 * @param LoggerInterface|null     $logger     The logger.
	 * @param CashFlowLines|null       $cashFlow   The cash flow lines; one over the seed when null.
	 * @param CashFlowEngineStatement|null $statement The engine statement; the seed's calculator answers when null.
	 *
	 * @return FinancialStatementController
	 */
	private function controller(array $params, ?string $userId = 'director', ?StatementCalculator $calculator = null, ?LoggerInterface $logger = null, ?CashFlowLines $cashFlow = null, ?CashFlowEngineStatement $statement = null): FinancialStatementController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);
		$context = $this->createMock(AdministrationContextService::class);
		$context->method('currentUserId')->willReturn($userId);
		$context->method('buildContext')->willReturn(['activeAdministrationId' => VanDijkLedger::ADM]);
		$context->method('canAccess')->willReturnCallback(static fn (string $id): bool => $id === VanDijkLedger::ADM);
		$calculator ??= VanDijkLedger::calculator($this, VanDijkLedger::rows());

		return new FinancialStatementController(
			$request,
			$context,
			$calculator,
			new ProfitLossComparison($calculator),
			($cashFlow ?? $this->cashFlowLines($calculator)),
			($statement ?? $this->engineStatement($this->cashFlow($calculator))),
			($logger ?? $this->createMock(LoggerInterface::class))
		);
	}

	/**
	 * An engine statement that answers what the calculator answers: the engine template is proved equal to it by the parity tests.
	 *
	 * @param CashFlowCalculator $cashFlow The calculator over the seed.
	 *
	 * @return CashFlowEngineStatement
	 */
	private function engineStatement(CashFlowCalculator $cashFlow): CashFlowEngineStatement {
		$statement = $this->getMockBuilder(CashFlowEngineStatement::class)->disableOriginalConstructor()->getMock();
		$statement->method('between')->willReturnCallback(
			static fn (string $administrationId, string $from, string $to): array => $cashFlow->between(administrationId: $administrationId, from: $from, to: $to)
		);

		return $statement;
	}

	/**
	 * The cash flow lines over a statement calculator and the seed's register.
	 *
	 * @param StatementCalculator $calculator The statement calculator.
	 *
	 * @return CashFlowLines
	 */
	private function cashFlowLines(StatementCalculator $calculator): CashFlowLines {
		$location = $this->getMockBuilder(RegisterLocation::class)->disableOriginalConstructor()->getMock();
		$location->method('getRegisterSlug')->willReturn('shillinq');

		return new CashFlowLines($calculator, new InMemoryObjectServiceStub(VanDijkLedger::rows()), $location);
	}

	/**
	 * A cash flow calculator over a statement calculator and the seed's register.
	 *
	 * @param StatementCalculator $calculator The statement calculator.
	 *
	 * @return CashFlowCalculator
	 */
	private function cashFlow(StatementCalculator $calculator): CashFlowCalculator {
		$location = $this->getMockBuilder(RegisterLocation::class)->disableOriginalConstructor()->getMock();
		$location->method('getRegisterSlug')->willReturn('shillinq');

		return new CashFlowCalculator($calculator, new InMemoryObjectServiceStub(VanDijkLedger::rows()), $location);
	}

	/**
	 * The cash flow statement of the active administration: the seed's
	 * accounts carry no category, so every balance movement is unclassified
	 * and the statement still adds up.
	 *
	 * @return void
	 */
	public function testTheCashFlowOfTheActiveAdministration(): void {
		$response = $this->controller(['from' => '2026-01-01', 'to' => '2026-09-30'])->cashFlow();

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		$data = $response->getData();
		self::assertSame([VanDijkLedger::ADM, 'indirect'], [$data['administrationId'], $data['method']]);
		self::assertSame(48000.0, $data['totals']['operating']);
		self::assertSame(-48000.0, $data['totals']['unclassified']);
		self::assertSame(0.0, $data['totals']['cashChange']);
		self::assertSame(0.0, $data['totals']['difference']);
	}

	/**
	 * The cash flow refuses like the other statements, before anything is read.
	 *
	 * @return void
	 */
	public function testCashFlowRefusals(): void {
		$untouched = $this->getMockBuilder(CashFlowEngineStatement::class)->disableOriginalConstructor()->getMock();
		$untouched->expects(self::never())->method('between');
		$calculator = $this->createMock(StatementCalculator::class);

		$anonymous = $this->controller(['from' => '2026-01-01', 'to' => '2026-09-30'], null, $calculator, null, null, $untouched)->cashFlow();
		self::assertSame([Http::STATUS_UNAUTHORIZED, ['error' => 'Not authenticated']], [$anonymous->getStatus(), $anonymous->getData()]);

		$foreign = $this->controller(['from' => '2026-01-01', 'to' => '2026-09-30', 'administrationId' => 'adm-other'], 'director', $calculator, null, null, $untouched)->cashFlow();
		self::assertSame([Http::STATUS_NOT_FOUND, ['error' => 'Not found']], [$foreign->getStatus(), $foreign->getData()]);

		$reversed = $this->controller(['from' => '2026-09-30', 'to' => '2026-01-01'], 'director', $calculator, null, null, $untouched)->cashFlow();
		self::assertSame([Http::STATUS_BAD_REQUEST, ['message' => 'to must not be before from.', 'error' => 'statement-range-reversed']], [$reversed->getStatus(), $reversed->getData()]);

		$noDate = $this->controller(['to' => '2026-09-30'], 'director', $calculator, null, null, $untouched)->cashFlow();
		self::assertSame(Http::STATUS_BAD_REQUEST, $noDate->getStatus());
	}

	/**
	 * The lines behind one cash flow figure of the active administration add
	 * up to it; the seed's result row is the profit and loss of the period.
	 *
	 * @return void
	 */
	public function testTheLinesBehindACashFlowFigure(): void {
		$statement = $this->controller(['from' => '2026-01-01', 'to' => '2026-09-30'])->cashFlow()->getData();
		$result = $statement['operating']['rows'][0];

		$response = $this->controller(['key' => $result['linesKey']])->cashFlowLines();

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		$data = $response->getData();
		self::assertSame([VanDijkLedger::ADM, 'result', '2026-01-01', '2026-09-30'], [$data['administrationId'], $data['scope'], $data['from'], $data['to']]);
		self::assertSame($result['amount'], $data['total']);
		self::assertNotSame([], $data['lines']);
	}

	/**
	 * A profit and loss figure opens the posted lines of its account in its
	 * range, adding up to it (REQ-RFS-003).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-reporting-financial-statements/tasks.md#task-2.3
	 */
	public function testTheLinesBehindAnAccountFigure(): void {
		$statement = $this->controller(params: ['from' => '2026-01-01', 'to' => '2026-09-30', 'compare' => 'previous-year'])->profitAndLoss()->getData();
		$housing = $statement['expense'][1];

		$response = $this->controller(params: ['key' => $housing['linesKey']])->accountLines();

		self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$data = $response->getData();
		self::assertSame(expected: [VanDijkLedger::ADM, '4100', 36000.0], actual: [$data['administrationId'], $data['accountNumber'], $data['total']]);
		self::assertSame(expected: $housing['amounts']['current'], actual: $data['total']);
	}

	/**
	 * The account lines refuse like the statements, before anything is read.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-reporting-financial-statements/tasks.md#task-2.3
	 */
	public function testAccountLinesRefusals(): void {
		$untouched = $this->createMock(type: StatementCalculator::class);
		$untouched->expects(self::never())->method(constraint: 'accountLines');
		$key = '4100~2026-01-01~2026-09-30';

		$anonymous = $this->controller(params: ['key' => $key], userId: null, calculator: $untouched)->accountLines();
		self::assertSame(expected: [Http::STATUS_UNAUTHORIZED, ['error' => 'Not authenticated']], actual: [$anonymous->getStatus(), $anonymous->getData()]);

		$foreign = $this->controller(params: ['key' => $key, 'administrationId' => 'adm-other'], calculator: $untouched)->accountLines();
		self::assertSame(expected: [Http::STATUS_NOT_FOUND, ['error' => 'Not found']], actual: [$foreign->getStatus(), $foreign->getData()]);

		$malformed = $this->controller(params: ['key' => '4100~2026'])->accountLines();
		self::assertSame(
			expected: [Http::STATUS_BAD_REQUEST, ['message' => 'key must be account~from~to or a trial balance line id.', 'error' => 'statement-key-malformed']],
			actual: [$malformed->getStatus(), $malformed->getData()]
		);
	}

	/**
	 * The lines refuse like the statements, before anything is read, and a
	 * malformed key is a bad request.
	 *
	 * @return void
	 */
	public function testCashFlowLinesRefusals(): void {
		$untouched = $this->getMockBuilder(CashFlowLines::class)->disableOriginalConstructor()->getMock();
		$untouched->expects(self::never())->method('lines');
		$calculator = $this->createMock(StatementCalculator::class);
		$key = 'result~2026-01-01~2026-09-30';

		$anonymous = $this->controller(['key' => $key], null, $calculator, null, $untouched)->cashFlowLines();
		self::assertSame([Http::STATUS_UNAUTHORIZED, ['error' => 'Not authenticated']], [$anonymous->getStatus(), $anonymous->getData()]);

		$foreign = $this->controller(['key' => $key, 'administrationId' => 'adm-other'], 'director', $calculator, null, $untouched)->cashFlowLines();
		self::assertSame([Http::STATUS_NOT_FOUND, ['error' => 'Not found']], [$foreign->getStatus(), $foreign->getData()]);

		$malformed = $this->controller(['key' => 'result'])->cashFlowLines();
		self::assertSame([Http::STATUS_BAD_REQUEST, ['message' => 'key must be scope~from~to.', 'error' => 'statement-key-malformed']], [$malformed->getStatus(), $malformed->getData()]);

		$reversed = $this->controller(['key' => 'result~2026-09-30~2026-01-01'])->cashFlowLines();
		self::assertSame([Http::STATUS_BAD_REQUEST, ['message' => 'to must not be before from.', 'error' => 'statement-range-reversed']], [$reversed->getStatus(), $reversed->getData()]);
	}

	/**
	 * The compared profit and loss of the active administration.
	 *
	 * @return void
	 */
	public function testTheProfitAndLossOfTheActiveAdministration(): void {
		$response = $this->controller(['from' => '2026-01-01', 'to' => '2026-09-30', 'compare' => 'previous-year'])->profitAndLoss();

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(['current' => 48000.0, 'previous-year' => 30000.0], $response->getData()['totals']['result']['amounts']);
	}

	/**
	 * The balance sheet as of a date.
	 *
	 * @return void
	 */
	public function testTheBalanceSheetAsOfADate(): void {
		$response = $this->controller(['asOf' => '2026-09-30', 'administrationId' => VanDijkLedger::ADM])->balanceSheet();

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(174000.0, $response->getData()['totals']['assets']);
		self::assertSame(0.0, $response->getData()['totals']['difference']);
	}

	/**
	 * The pages send the dashboard range as ISO-8601 timestamps (whole UTC
	 * days); each statement answers for those days, the same as for plain dates.
	 *
	 * @return void
	 */
	public function testRangeTimestampsAreReadAsTheirDays(): void {
		$range = ['from' => '2026-01-01T00:00:00.000Z', 'to' => '2026-09-30T23:59:59.999Z'];

		$pnl = $this->controller(params: [...$range, 'compare' => 'previous-year'])->profitAndLoss();
		self::assertSame(expected: Http::STATUS_OK, actual: $pnl->getStatus());
		self::assertSame(expected: ['current' => 48000.0, 'previous-year' => 30000.0], actual: $pnl->getData()['totals']['result']['amounts']);

		$balance = $this->controller(params: ['asOf' => '2026-09-30T23:59:59.999Z'])->balanceSheet();
		self::assertSame(expected: Http::STATUS_OK, actual: $balance->getStatus());
		self::assertSame(expected: 174000.0, actual: $balance->getData()['totals']['assets']);

		$cashFlow = $this->controller(params: $range)->cashFlow();
		self::assertSame(expected: Http::STATUS_OK, actual: $cashFlow->getStatus());
		self::assertSame(expected: 48000.0, actual: $cashFlow->getData()['totals']['operating']);
	}

	/**
	 * Refusals, before anything is read.
	 *
	 * @return void
	 */
	public function testRefusals(): void {
		$untouched = $this->createMock(StatementCalculator::class);
		$untouched->expects(self::never())->method('balancesAsOf');
		$untouched->expects(self::never())->method('resultsBetween');

		$anonymous = $this->controller(['asOf' => '2026-09-30'], null, $untouched)->balanceSheet();
		self::assertSame([Http::STATUS_UNAUTHORIZED, ['error' => 'Not authenticated']], [$anonymous->getStatus(), $anonymous->getData()]);

		$foreign = $this->controller(['asOf' => '2026-09-30', 'administrationId' => 'adm-other'], 'director', $untouched)->balanceSheet();
		self::assertSame([Http::STATUS_NOT_FOUND, ['error' => 'Not found']], [$foreign->getStatus(), $foreign->getData()]);

		$foreignPnl = $this->controller(['from' => '2026-01-01', 'to' => '2026-09-30', 'administrationId' => 'adm-other'], 'director', $untouched)->profitAndLoss();
		self::assertSame(Http::STATUS_NOT_FOUND, $foreignPnl->getStatus());

		$badDate = $this->controller(['asOf' => '30-09-2026'], 'director', $untouched)->balanceSheet();
		self::assertSame([Http::STATUS_BAD_REQUEST, ['message' => 'asOf must be a date as YYYY-MM-DD.', 'error' => 'statement-invalid-date']], [$badDate->getStatus(), $badDate->getData()]);

		$badCompare = $this->controller(['from' => '2026-01-01', 'to' => '2026-09-30', 'compare' => 'budget'], 'director', $untouched)->profitAndLoss();
		self::assertSame(Http::STATUS_BAD_REQUEST, $badCompare->getStatus());

		$reversed = $this->controller(['from' => '2026-09-30', 'to' => '2026-01-01'], 'director', $untouched)->profitAndLoss();
		self::assertSame([Http::STATUS_BAD_REQUEST, ['message' => 'to must not be before from.', 'error' => 'statement-range-reversed']], [$reversed->getStatus(), $reversed->getData()]);
	}

	/**
	 * No administration named and none active is a bad request.
	 *
	 * @return void
	 */
	public function testNoAdministration(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => $default);
		$context = $this->createMock(AdministrationContextService::class);
		$context->method('currentUserId')->willReturn('director');
		$context->method('buildContext')->willReturn([]);
		$context->expects(self::never())->method('canAccess');
		$calculator = $this->createMock(StatementCalculator::class);

		$response = (new FinancialStatementController($request, $context, $calculator, new ProfitLossComparison($calculator), $this->cashFlowLines($calculator), $this->createMock(CashFlowEngineStatement::class), $this->createMock(LoggerInterface::class)))->balanceSheet();

		self::assertSame([Http::STATUS_BAD_REQUEST, ['error' => 'No administration selected']], [$response->getStatus(), $response->getData()]);
	}

	/**
	 * A failure while computing is logged and answered without its message.
	 *
	 * @return void
	 */
	public function testAFailureIsLoggedAndMasked(): void {
		$calculator = $this->createMock(StatementCalculator::class);
		$calculator->method('balancesAsOf')->willThrowException(new RuntimeException('register down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('error')->with('FinancialStatementController: statement failed', ['exception' => 'register down']);

		$response = $this->controller(['asOf' => '2026-09-30'], 'director', $calculator, $logger)->balanceSheet();

		self::assertSame([Http::STATUS_INTERNAL_SERVER_ERROR, ['error' => 'Statement unavailable']], [$response->getStatus(), $response->getData()]);
	}

	/**
	 * An InvalidArgumentException that is not a statement refusal is logged and masked too.
	 *
	 * @return void
	 */
	public function testAForeignInvalidArgumentIsLoggedAndMasked(): void {
		$calculator = $this->createMock(StatementCalculator::class);
		$calculator->method('balancesAsOf')->willThrowException(new \InvalidArgumentException('bad filter on oc_openregister_objects'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('error');

		$response = $this->controller(['asOf' => '2026-09-30'], 'director', $calculator, $logger)->balanceSheet();

		self::assertSame([Http::STATUS_INTERNAL_SERVER_ERROR, ['error' => 'Statement unavailable']], [$response->getStatus(), $response->getData()]);
	}
}
