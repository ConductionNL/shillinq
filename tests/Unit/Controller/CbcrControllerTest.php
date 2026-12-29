<?php

/**
 * Unit tests for CbcrController: who may run the CbC and minimum tax
 * actions, the fiscal year, and what each answers.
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
 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-6.1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\CbcrController;
use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Kernel\Exception\CbcrFiguresRefusedException;
use OCA\Shillinq\Service\Cbcr\CbcrCheckRunner;
use OCA\Shillinq\Service\Cbcr\CbcrCorrectionService;
use OCA\Shillinq\Service\Cbcr\CbcrFiguresService;
use OCA\Shillinq\Service\Cbcr\GroupEntityRecords;
use OCA\Shillinq\Service\Cbcr\GroupScopeService;
use OCA\Shillinq\Service\Cbcr\Pillar2SafeHarbourService;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\AppFramework\Http;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\Shillinq\Support\RegisterSlug;

/**
 * The controller over mocked services and an in-memory register.
 */
#[CoversClass(CbcrController::class)]
#[UsesClass(ObjectIdentifier::class)]
#[UsesClass(CbcrCheckRunner::class)]
#[UsesClass(GroupEntityRecords::class)]
#[UsesClass(RegisterSlug::class)]
#[UsesClass(\OCA\Shillinq\Kernel\Exception\CbcrFiguresRefusedException::class)]
final class CbcrControllerTest extends TestCase {
	/**
	 * The scope service.
	 *
	 * @var GroupScopeService&MockObject
	 */
	private GroupScopeService $scope;

	/**
	 * The figures service.
	 *
	 * @var CbcrFiguresService&MockObject
	 */
	private CbcrFiguresService $figures;

	/**
	 * The safe harbour service.
	 *
	 * @var Pillar2SafeHarbourService&MockObject
	 */
	private Pillar2SafeHarbourService $safeHarbour;

	/**
	 * The check runner.
	 *
	 * @var CbcrCheckRunner&MockObject
	 */
	private CbcrCheckRunner $checks;

	/**
	 * The correction service.
	 *
	 * @var CbcrCorrectionService&MockObject
	 */
	private CbcrCorrectionService $corrections;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The controller with the given request parameters, for a member of adm-holding and adm-productie only.
	 *
	 * @param array<string,mixed> $parameters The request parameters.
	 * @param IL10N|null          $l10n       The translator, or one that answers the text as given.
	 * @param object|null         $objects    The object service, or the in-memory register.
	 * @param string|null         $register   The configured register slug, or the default.
	 *
	 * @return CbcrController
	 */
	private function controller(array $parameters = [], ?IL10N $l10n = null, ?object $objects = null, ?string $register = null): CbcrController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => ($parameters[$key] ?? $default));

		$store = new InMemoryObjectServiceStub(
			[
				'GroupEntityRegistry' => [
					['id' => 'ge-holding', 'entityName' => 'Voorbeeld Groep Holding B.V.', 'administrationId' => 'adm-holding'],
					[
						'id' => 'ge-productie',
						'entityName' => 'Voorbeeld Productie B.V.',
						'administrationId' => 'adm-productie',
						'ultimateParentEntity' => 'ge-holding',
					],
					['id' => 'ge-gmbh', 'entityName' => 'Voorbeeld GmbH', 'ultimateParentEntity' => 'ge-holding'],
					['id' => 'ge-ie', 'entityName' => 'Voorbeeld Ireland Ltd', 'administrationId' => 'adm-ie', 'ultimateParentEntity' => 'ge-holding'],
					['id' => 'ge-other', 'entityName' => 'Andere Groep B.V.', 'administrationId' => 'adm-other'],
				],
				'Pillar2JurisdictionComputation' => [['id' => 'comp-nl', 'ultimateParentEntity' => 'ge-holding', 'jurisdiction' => 'NL']],
				'CbcrReturn' => [
					['id' => 'cbc-2026', 'reportingEntity' => 'ge-productie', 'period' => 'FY2026'],
					['id' => 'cbc-other', 'reportingEntity' => 'ge-other', 'period' => 'FY2026', 'state' => 'submitted'],
				],
				'GlobeInformationReturn' => [
					['id' => 'gir-2026', 'ultimateParent' => 'ge-other', 'period' => 'FY2026'],
					['id' => 'gir-holding', 'ultimateParent' => 'ge-holding', 'period' => 'FY2027'],
				],
			]
		);
		$context = $this->createMock(AdministrationContextServiceInterface::class);
		$context->method('canAccess')->willReturnCallback(static fn (string $administrationId): bool => in_array(
			$administrationId,
			['adm-holding', 'adm-productie'],
			true
		));
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('tax.director');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(static fn (string $app, string $key, string $default = ''): string => ($register ?? $default));
		if ($l10n === null) {
			$l10n = $this->createMock(IL10N::class);
			$l10n->method('t')->willReturnCallback(static fn (string $text): string => $text);
		}

		return new CbcrController(
			$request,
			$this->scope,
			$this->figures,
			$this->safeHarbour,
			$this->checks,
			$this->corrections,
			new GroupEntityRecords(($objects ?? $store), $context, $appConfig),
			$session,
			$l10n,
			$this->logger
		);
	}//end controller()

	/**
	 * Fresh service mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->scope       = $this->createMock(GroupScopeService::class);
		$this->figures     = $this->createMock(CbcrFiguresService::class);
		$this->safeHarbour = $this->createMock(Pillar2SafeHarbourService::class);
		$this->checks      = $this->createMock(CbcrCheckRunner::class);
		$this->corrections = $this->createMock(CbcrCorrectionService::class);
		$this->logger      = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * "Assess scope" assesses the year as the signed-in user, with the entered revenue.
	 *
	 * @return void
	 */
	public function testAssessScopeRunsAsTheCaller(): void {
		$this->scope->expects($this->once())->method('assess')
			->with('ge-holding', 2026, ['entered' => [2025 => 805000000.0], 'actor' => 'tax.director'])
			->willReturn(['id' => 'gsa-2026', 'cbcrInScope' => true]);

		$response = $this->controller(['fiscalYear' => '2026', 'enteredRevenue' => ['2025' => '805000000', 'x' => '1']])->assessScope('ge-holding');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['id' => 'gsa-2026', 'cbcrInScope' => true], $response->getData());
	}//end testAssessScopeRunsAsTheCaller()

	/**
	 * Another group's entity, an unknown id and a malformed id all answer 404, and nothing runs.
	 *
	 * @return void
	 */
	public function testAnotherGroupOrAnUnknownEntityIsNotFound(): void {
		$this->scope->expects($this->never())->method('assess');
		$this->figures->expects($this->never())->method('readFromBooks');
		$controller = $this->controller(['fiscalYear' => 2026]);

		$this->assertSame(Http::STATUS_NOT_FOUND, $controller->assessScope('ge-other')->getStatus());
		$this->assertSame(Http::STATUS_NOT_FOUND, $controller->assessScope('ge-missing')->getStatus());
		$this->assertSame(Http::STATUS_NOT_FOUND, $controller->readFigures('../etc')->getStatus());
		$this->assertSame(Http::STATUS_NOT_FOUND, $controller->readFigures('ge-gmbh')->getStatus());
		$this->assertSame(Http::STATUS_NOT_FOUND, $controller->girChecks('gir-2026')->getStatus());
	}//end testAnotherGroupOrAnUnknownEntityIsNotFound()

	/**
	 * A missing or absurd fiscal year is a 400; a refusal from the service is a 422 with its reason.
	 *
	 * @return void
	 */
	public function testTheYearIsRequiredAndARefusalSaysWhy(): void {
		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller()->readFigures('ge-productie')->getStatus());
		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller(['fiscalYear' => 99])->readFigures('ge-productie')->getStatus());

		$refusal = 'Enter the average and closing USD to EUR rate for the year on the scope assessment first.';
		$this->figures->method('readFromBooks')->willThrowException(new CbcrFiguresRefusedException(slug: 'cbcr-exchange-rate-missing', message: $refusal));
		$response = $this->controller(['fiscalYear' => 2026])->readFigures('ge-productie');

		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
		$this->assertSame(['message' => $refusal, 'error' => 'cbcr-exchange-rate-missing'], $response->getData());
	}//end testTheYearIsRequiredAndARefusalSaysWhy()

	/**
	 * "Prepare from the books" reads every entity with books the caller may
	 * read, names the ones it could not, and summarises.
	 *
	 * @return void
	 */
	public function testPrepareReadsEachBookkeepingEntityAndSummarises(): void {
		$read = [];
		$this->figures->method('readFromBooks')->willReturnCallback(
			static function (string $entityId, int $fiscalYear) use (&$read): array {
				$read[] = [$entityId, $fiscalYear];
				if ($entityId === 'ge-holding') {
					throw new CbcrFiguresRefusedException(slug: 'cbcr-exchange-rate-missing', message: 'No rate.');
				}

				return [];
			}
		);
		$this->figures->expects($this->once())->method('summarise')->with('ge-holding', 2026)
			->willReturn(['summaries' => [['jurisdiction' => 'NL']], 'skipped' => ['DE'], 'withoutFigures' => ['ge-gmbh']]);

		$data = $this->controller(['fiscalYear' => 2026])->prepare('ge-holding')->getData();

		$this->assertSame([['ge-holding', 2026], ['ge-productie', 2026]], $read);
		$this->assertSame(['DE'], $data['skipped']);
		$this->assertSame(['ge-holding' => 'No rate.', 'ge-ie' => "You have no access to this entity's administration."], $data['notRead']);
	}//end testPrepareReadsEachBookkeepingEntityAndSummarises()

	/**
	 * The safe harbour, QDMTT and checks actions answer with the services' results.
	 *
	 * @return void
	 */
	public function testSafeHarbourQdmttAndChecksAnswerWithTheResults(): void {
		$this->safeHarbour->method('test')->with('ge-holding', 2026)->willReturn(['NL' => ['passed' => ['simplified-etr'], 'computation' => null]]);
		$this->safeHarbour->method('applyQdmtt')->with('comp-nl')->willReturn(['qdmttPayable' => 165000.0]);
		$this->checks->method('runCbc')->willReturn(
			[
				['id' => 'cbc-accounts-mapped', 'severity' => 'mandatory', 'passed' => false, 'source' => 's', 'statement' => 'x'],
				['id' => 'cbc-figures-from-books', 'severity' => 'recommended', 'passed' => false, 'source' => 's', 'statement' => 'y'],
			]
		);
		$controller = $this->controller(['fiscalYear' => 2026]);

		$this->assertSame(
			['jurisdictions' => ['NL' => ['passed' => ['simplified-etr'], 'computation' => null]]],
			$controller->safeHarbour('ge-holding')->getData()
		);
		$this->assertSame(['qdmttReturn' => ['qdmttPayable' => 165000.0]], $controller->qdmtt('comp-nl')->getData());
		$checks = $controller->cbcChecks('cbc-2026')->getData();
		$this->assertSame(['cbc-accounts-mapped'], $checks['blocking']);
		$this->assertCount(2, $checks['checks']);
	}//end testSafeHarbourQdmttAndChecksAnswerWithTheResults()

	/**
	 * The Checks tabs show each check's statement in the caller's language, the blocking list unchanged.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-7.1
	 */
	public function testTheChecksStatementsAreTranslated(): void {
		$statement = 'Every jurisdiction reports at least one main business activity.';
		$this->checks->method('runCbc')->willReturn(
			[
				['id' => 'cbc-business-activity', 'severity' => 'mandatory', 'passed' => false, 'source' => 's', 'statement' => $statement],
				['id' => 'cbc-later', 'severity' => 'recommended', 'passed' => true, 'source' => 's', 'statement' => 'Not in the table.'],
			]
		);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text): string => ($text === $statement) ? 'Elk land meldt ten minste één hoofdactiviteit.' : $text
		);

		$checks = $this->controller(['fiscalYear' => 2026], $l10n)->cbcChecks('cbc-2026')->getData();

		$this->assertSame('Elk land meldt ten minste één hoofdactiviteit.', $checks['checks'][0]['statement']);
		$this->assertSame('Not in the table.', $checks['checks'][1]['statement']);
		$this->assertSame(['cbc-business-activity'], $checks['blocking']);
	}//end testTheChecksStatementsAreTranslated()
	/**
	 * The report-keyed actions take the group and year from the report, and refuse another group's report.
	 *
	 * @return void
	 */
	public function testTheReportActionsTakeTheGroupAndYearFromTheReport(): void {
		$this->figures->expects($this->once())->method('summarise')->with('ge-holding', 2026)->willReturn(['summaries' => []]);
		$this->safeHarbour->expects($this->never())->method('test');
		$controller = $this->controller();

		$this->assertSame(
			['summaries' => [], 'notRead' => ['ge-ie' => "You have no access to this entity's administration."]],
			$controller->prepareReturn('cbc-2026')->getData()
		);
		$this->assertSame(Http::STATUS_NOT_FOUND, $controller->safeHarbourReturn('gir-2026')->getStatus());
		$this->assertSame(Http::STATUS_NOT_FOUND, $controller->prepareReturn('cbc-missing')->getStatus());
	}//end testTheReportActionsTakeTheGroupAndYearFromTheReport()

	/**
	 * "Create correction" answers 201 with a new correction and 200 with the
	 * one already open, for the report as stored.
	 *
	 * @return void
	 */
	public function testCreateCorrectionAnswersCreatedOrTheOpenCorrection(): void {
		$this->corrections->expects($this->exactly(2))->method('createCorrection')
			->with($this->callback(static fn (array $return): bool => $return['id'] === 'cbc-2026' && $return['reportingEntity'] === 'ge-productie'))
			->willReturnOnConsecutiveCalls(
				['correction' => ['id' => 'cbc-2026-c1', 'correctsReturn' => 'cbc-2026'], 'created' => true],
				['correction' => ['id' => 'cbc-2026-c1', 'correctsReturn' => 'cbc-2026'], 'created' => false]
			);
		$controller = $this->controller();

		$created = $controller->createCorrection('cbc-2026');
		$this->assertSame(Http::STATUS_CREATED, $created->getStatus());
		$this->assertSame(['id' => 'cbc-2026-c1', 'correctsReturn' => 'cbc-2026'], $created->getData());

		$open = $controller->createCorrection('cbc-2026');
		$this->assertSame(Http::STATUS_OK, $open->getStatus());
		$this->assertSame('cbc-2026-c1', $open->getData()['id']);
	}//end testCreateCorrectionAnswersCreatedOrTheOpenCorrection()

	/**
	 * Another group's report and an unknown report answer 404 and nothing is
	 * created; a report that was not submitted is a 422 with the reason.
	 *
	 * @return void
	 */
	public function testCreateCorrectionIsRefusedOutsideTheGroupOrBeforeSubmission(): void {
		$refusal = 'Only a submitted country-by-country report can be corrected.';
		$this->corrections->expects($this->once())->method('createCorrection')->willThrowException(new CbcrFiguresRefusedException(slug: 'cbcr-correction-not-submitted', message: $refusal));
		$controller = $this->controller();

		$this->assertSame(Http::STATUS_NOT_FOUND, $controller->createCorrection('cbc-other')->getStatus());
		$this->assertSame(Http::STATUS_NOT_FOUND, $controller->createCorrection('cbc-missing')->getStatus());

		$response = $controller->createCorrection('cbc-2026');
		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
		$this->assertSame(['message' => $refusal, 'error' => 'cbcr-correction-not-submitted'], $response->getData());
	}//end testCreateCorrectionIsRefusedOutsideTheGroupOrBeforeSubmission()
	/**
	 * Every entity- and report-keyed action answers 404 for another group, and runs nothing.
	 *
	 * @return void
	 */
	public function testEveryActionRefusesAnotherGroup(): void {
		$this->figures->expects($this->never())->method('summarise');
		$this->safeHarbour->expects($this->never())->method('test');
		$this->safeHarbour->expects($this->never())->method('applyQdmtt');
		$this->checks->expects($this->never())->method('runCbc');
		$controller = $this->controller(['fiscalYear' => 2026]);

		$this->assertSame(Http::STATUS_NOT_FOUND, $controller->prepare('ge-other')->getStatus());
		$this->assertSame(Http::STATUS_NOT_FOUND, $controller->safeHarbour('ge-other')->getStatus());
		$this->assertSame(Http::STATUS_NOT_FOUND, $controller->qdmtt('comp-missing')->getStatus());
		$this->assertSame(Http::STATUS_NOT_FOUND, $controller->cbcChecks('cbc-other')->getStatus());
		$this->assertSame(['error' => 'Not found'], $controller->cbcChecks('cbc-other')->getData());
	}//end testEveryActionRefusesAnotherGroup()

	/**
	 * The GloBE report actions run for the group and the year the report names.
	 *
	 * @return void
	 */
	public function testTheGlobeReportActionsRunForTheReportsGroupAndYear(): void {
		$this->safeHarbour->expects($this->once())->method('test')->with('ge-holding', 2027)->willReturn(['NL' => ['passed' => []]]);
		$this->checks->expects($this->once())->method('runGir')
			->with($this->callback(static fn (array $return): bool => $return['id'] === 'gir-holding'))
			->willReturn([['id' => 'gir-x', 'severity' => 'mandatory', 'passed' => false, 'source' => 's', 'statement' => 'z']]);
		$controller = $this->controller();

		$this->assertSame(['jurisdictions' => ['NL' => ['passed' => []]]], $controller->safeHarbourReturn('gir-holding')->getData());
		$checks = $controller->girChecks('gir-holding')->getData();
		$this->assertSame(['gir-x'], $checks['blocking']);
	}//end testTheGlobeReportActionsRunForTheReportsGroupAndYear()

	/**
	 * A refusal from QDMTT is a 422; an unexpected error is logged and a generic 500.
	 *
	 * @return void
	 */
	public function testQdmttRefusalIs422AndAnUnexpectedErrorIsALogged500(): void {
		$this->safeHarbour->method('applyQdmtt')->willReturnOnConsecutiveCalls(
			$this->throwException(new CbcrFiguresRefusedException(slug: 'cbcr-unknown-computation', message: 'No ETR.')),
			$this->throwException(new \LogicException('boom'))
		);
		$this->logger->expects($this->once())->method('error')->with('CbcrController: action failed', ['exception' => 'boom']);
		$controller = $this->controller();

		$refused = $controller->qdmtt('comp-nl');
		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $refused->getStatus());
		$this->assertSame(['message' => 'No ETR.', 'error' => 'cbcr-unknown-computation'], $refused->getData());

		$failed = $controller->qdmtt('comp-nl');
		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $failed->getStatus());
		$this->assertSame(['error' => 'The action could not be completed.'], $failed->getData());
	}//end testQdmttRefusalIs422AndAnUnexpectedErrorIsALogged500()

	/**
	 * An unreadable register reads as an absent record (404); an empty register setting falls back to shillinq.
	 *
	 * @return void
	 */
	public function testAnUnreadableRegisterIsNotFoundAndAnEmptySettingMeansShillinq(): void {
		$broken = $this->createMock(\OCA\OpenRegister\Contract\ObjectServiceInterface::class);
		$broken->method('setRegister')->willThrowException(new RuntimeException('down'));
		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller(['fiscalYear' => 2026], null, $broken)->safeHarbour('ge-holding')->getStatus());

		$seen = $this->createMock(\OCA\OpenRegister\Contract\ObjectServiceInterface::class);
		$seen->expects($this->atLeastOnce())->method('setRegister')->with('shillinq')->willThrowException(new RuntimeException('stop'));
		$this->controller(['fiscalYear' => 2026], null, $seen, '')->safeHarbour('ge-holding');
	}//end testAnUnreadableRegisterIsNotFoundAndAnEmptySettingMeansShillinq()
}//end class
