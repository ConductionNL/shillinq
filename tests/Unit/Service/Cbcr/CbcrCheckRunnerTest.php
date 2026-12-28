<?php

/**
 * Unit tests for CbcrCheckRunner and the CbcrPillar2Guard submit and
 * approve guards built on it.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Cbcr
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-5.2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\Shillinq\Tests\Unit\Service\Cbcr;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Lifecycle\CbcrPillar2Guard;
use OCA\Shillinq\Lifecycle\GuardObjectLookup;
use OCA\Shillinq\Lifecycle\GuardSubject;
use OCA\Shillinq\Service\Cbcr\CbcrCheckRunner;
use OCA\Shillinq\Standards\Checks\CbcrChecks;
use OCA\Shillinq\Standards\Checks\GirChecks;
use OCA\Shillinq\Standards\RuleCatalogue;
use OCA\Shillinq\Standards\RuleEngine;
use OCA\Shillinq\Standards\Violation;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\Shillinq\Support\RegisterSlug;

/**
 * The runner and the guards over an in-memory register.
 */
#[CoversClass(CbcrCheckRunner::class)]
#[CoversClass(CbcrPillar2Guard::class)]
#[UsesClass(CbcrChecks::class)]
#[UsesClass(GirChecks::class)]
#[UsesClass(RuleEngine::class)]
#[UsesClass(RuleCatalogue::class)]
#[UsesClass(Violation::class)]
#[UsesClass(ObjectIdentifier::class)]
#[UsesClass(GuardObjectLookup::class)]
#[UsesClass(GuardSubject::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\AmlBankingChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\ChartOfAccountsChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\ComplianceTailChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\FinalTailChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\FinancialStatementsChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\IfrsUsGaapChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\InvoiceMentionsTailChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\InvoicingExtraChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\InvoicingTailChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\LedgerIntegrityChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\NationalExtraTailChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\NationalReportingTailChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\OssIossChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\PublicSectorIpsasGasbChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\RemainingVatChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\SustainabilityChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\VatBbvLedgerTailChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\VatChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\VatChargeAndRateChecks::class)]
#[UsesClass(\OCA\Shillinq\Standards\Checks\VatReturnChecks::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Shillinq\Standards\Checks\RemainingVatReturnFilingChecks::class)]
#[UsesClass(RegisterSlug::class)]
final class CbcrCheckRunnerTest extends TestCase {
	/**
	 * The in-memory register.
	 *
	 * @var InMemoryObjectServiceStub
	 */
	private InMemoryObjectServiceStub $store;

	/**
	 * The app config.
	 *
	 * @var IAppConfig
	 */
	private IAppConfig $appConfig;

	/**
	 * Set up the Voorbeeld group for 2026.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store = new InMemoryObjectServiceStub(
			[
				'GroupEntityRegistry' => [
					['id' => 'ge-holding', 'entityName' => 'Voorbeeld Groep Holding B.V.', 'tin' => '001234567'],
					['id' => 'ge-productie', 'entityName' => 'Voorbeeld Productie B.V.', 'tin' => '009876543', 'ultimateParentEntity' => 'ge-holding'],
					['id' => 'ge-dormant', 'entityName' => 'Slapend B.V.', 'ultimateParentEntity' => 'ge-holding', 'cbcrIncluded' => false],
					['id' => 'ge-other', 'entityName' => 'Andere Groep', 'tin' => '1'],
				],
				'CbcrEntityFigures' => [
					['id' => 'f-h', 'entity' => 'ge-holding', 'fiscalYear' => 2026, 'source' => 'books', 'unmappedAccounts' => []],
					['id' => 'f-p', 'entity' => 'ge-productie', 'fiscalYear' => 2026, 'source' => 'books', 'unmappedAccounts' => ['4500']],
				],
				'CbcrJurisdictionSummary' => [
					[
						'id' => 's-nl', 'ultimateParentEntity' => 'ge-holding', 'period' => 'FY2026',
						'jurisdiction' => 'NL', 'mainBusinessActivities' => ['CBC504'], 'unrelatedPartyRevenue' => 300.0,
					],
					['id' => 's-other', 'ultimateParentEntity' => 'ge-other', 'period' => 'FY2026', 'jurisdiction' => 'NL', 'mainBusinessActivities' => []],
				],
				'CbcrReturn' => [],
				'GlobeInformationReturn' => [],
				'Pillar2SafeHarbour' => [
					[
						'id' => 'sh-nl', 'ultimateParentEntity' => 'ge-holding', 'period' => 'FY2026',
						'jurisdiction' => 'NL', 'testApplied' => 'simplified-etr', 'testResult' => 'pass',
					],
				],
				'Pillar2JurisdictionComputation' => [],
			]
		);
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->appConfig->method('getValueString')->willReturnCallback(static fn (string $app, string $key, string $default = ''): string => $default);
	}//end setUp()

	/**
	 * The runner over the store.
	 *
	 * @return CbcrCheckRunner
	 */
	private function runner(): CbcrCheckRunner {
		return new CbcrCheckRunner($this->store, $this->appConfig);
	}//end runner()

	/**
	 * The guard over the store.
	 *
	 * @param ObjectServiceInterface|null $objects The object surface; the store when null.
	 * @param LoggerInterface|null        $logger  The logger.
	 *
	 * @return CbcrPillar2Guard
	 */
	private function guard(?ObjectServiceInterface $objects = null, ?LoggerInterface $logger = null): CbcrPillar2Guard {
		return new CbcrPillar2Guard($this->appConfig, ($logger ?? $this->createMock(LoggerInterface::class)), ($objects ?? $this->store));
	}//end guard()

	/**
	 * "An unmapped account is named": the check fails for the group's figures,
	 * the dormant entity and another group's summary are not judged.
	 *
	 * @return void
	 */
	public function testTheCbcChecksJudgeTheGroupsRecords(): void {
		$results = $this->runner()->runCbc(['id' => 'r-2026', 'reportingEntity' => 'ge-productie', 'period' => 'FY2026']);

		$byId = array_column($results, 'passed', 'id');
		$this->assertSame(
			[
				'cbc-figures-every-entity' => true, 'cbc-accounts-mapped' => false, 'cbc-entity-tin' => true, 'cbc-jurisdiction-activity' => true,
				'cbc-revenue-total' => true, 'cbc-residual-explained' => true, 'cbc-figures-from-books' => true,
				'cbc-tangible-assets-register' => true,
			],
			$byId
		);
		$this->assertSame(['cbc-accounts-mapped'], CbcrCheckRunner::blockingFailures($results));
		$this->assertSame('mandatory', $results[1]['severity']);
		$this->assertStringContainsString('country-by-country category', $results[1]['statement']);
	}//end testTheCbcChecksJudgeTheGroupsRecords()

	/**
	 * The records of a CbC file: the reporting entity, the ultimate parent, the
	 * included entities with their figures and the group's summaries.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.1
	 */
	public function testTheRecordsOfACbcFile(): void {
		$records = $this->runner()->cbcRecords(['id' => 'r-2026', 'reportingEntity' => 'ge-productie', 'period' => 'FY2026']);

		$this->assertSame('ge-productie', $records['reportingEntity']['id']);
		$this->assertSame('ge-holding', $records['upeId']);
		$this->assertSame(['ge-holding', 'ge-productie'], array_column($records['entities'], 'id'), 'an excluded entity and another group stay out');
		$this->assertSame('f-p', $records['entities'][1]['figures']['id']);
		$this->assertSame(['s-nl'], array_column($records['summaries'], 'id'));

		$upe = $this->runner()->cbcRecords(['id' => 'r-h', 'reportingEntity' => 'ge-holding', 'period' => 'FY2026']);
		$this->assertSame('ge-holding', $upe['upeId'], 'the ultimate parent reports for itself');

		$none = $this->runner()->cbcRecords(['id' => 'r-x', 'period' => 'FY2026']);
		$this->assertNull($none['reportingEntity']);
	}//end testTheRecordsOfACbcFile()

	/**
	 * Any records fingerprint by the files' rule: volatile keys and key order do not count.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.2
	 */
	public function testAnyRecordsFingerprintByTheSameRule(): void {
		$runner = $this->runner();
		$one    = $runner->fingerprintOf([['id' => 's-nl', 'totalRevenue' => 1.0, 'state' => 'draft']]);

		$this->assertSame($one, $runner->fingerprintOf([['state' => 'locked', 'totalRevenue' => 1.0, 'id' => 's-nl', 'updated' => 'now']]));
		$this->assertNotSame($one, $runner->fingerprintOf([['id' => 's-nl', 'totalRevenue' => 2.0]]));
	}//end testAnyRecordsFingerprintByTheSameRule()

	/**
	 * Tangible assets are compared with the register of the entity's own
	 * administration, counting only assets in use with a book value; a gap
	 * over 1% warns and does not block.
	 *
	 * @return void
	 */
	public function testTangibleAssetsAreComparedWithTheEntitysFixedAssetRegister(): void {
		$this->store->setSchema('GroupEntityRegistry');
		$this->store->saveObject(
			[
				'id' => 'ge-productie', 'entityName' => 'Voorbeeld Productie B.V.', 'tin' => '009876543',
				'ultimateParentEntity' => 'ge-holding', 'administrationId' => 'adm-p',
			]
		);
		$this->store->setSchema('CbcrEntityFigures');
		$figures = ['id' => 'f-p', 'entity' => 'ge-productie', 'fiscalYear' => 2026, 'source' => 'books', 'unmappedAccounts' => []];
		$this->store->saveObject($figures + ['tangibleAssetsOtherThanCash' => 151000.0]);
		$this->store->setSchema('FixedAsset');
		foreach ([
			['id' => 'fa-1', 'administrationId' => 'adm-p', 'lifecycleState' => 'active', 'currentBookValue' => 100000.0],
			['id' => 'fa-2', 'administrationId' => 'adm-p', 'lifecycleState' => 'proposed', 'currentBookValue' => 50000.0],
			['id' => 'fa-3', 'administrationId' => 'adm-p', 'lifecycleState' => 'disposed', 'currentBookValue' => 900000.0],
			['id' => 'fa-4', 'administrationId' => 'adm-p', 'lifecycleState' => 'archived', 'currentBookValue' => 900000.0],
			['id' => 'fa-5', 'administrationId' => 'adm-p', 'lifecycleState' => 'active'],
			['id' => 'fa-6', 'administrationId' => 'adm-other', 'lifecycleState' => 'active', 'currentBookValue' => 900000.0],
		] as $asset) {
			$this->store->saveObject($asset);
		}

		$return  = ['id' => 'r-2026', 'reportingEntity' => 'ge-productie', 'period' => 'FY2026'];
		$results = array_column($this->runner()->runCbc($return), null, 'id');
		$this->assertTrue($results['cbc-tangible-assets-register']['passed']);
		$this->assertSame('recommended', $results['cbc-tangible-assets-register']['severity']);

		$this->store->setSchema('CbcrEntityFigures');
		$this->store->saveObject($figures + ['tangibleAssetsOtherThanCash' => 152000.0]);
		$results = $this->runner()->runCbc($return);
		$this->assertFalse(array_column($results, 'passed', 'id')['cbc-tangible-assets-register']);
		$this->assertSame([], CbcrCheckRunner::blockingFailures($results));
	}//end testTangibleAssetsAreComparedWithTheEntitysFixedAssetRegister()

	/**
	 * The GIR checks see a jurisdiction with no safe harbour and no approved computation.
	 *
	 * @return void
	 */
	public function testTheGirChecksSeeAnUncoveredJurisdiction(): void {
		$this->store->setSchema('CbcrJurisdictionSummary');
		$this->store->saveObject([
			'id' => 's-ie', 'ultimateParentEntity' => 'ge-holding', 'period' => 'FY2026',
			'jurisdiction' => 'IE', 'mainBusinessActivities' => ['CBC508'],
		]);
		$return = ['id' => 'g-2026', 'ultimateParent' => 'ge-holding', 'period' => 'FY2026', 'missingElements' => []];

		$this->assertSame(['gir-jurisdiction-covered'], CbcrCheckRunner::blockingFailures($this->runner()->runGir($return)));

		$this->store->setSchema('Pillar2JurisdictionComputation');
		$this->store->saveObject([
			'id' => 'c-ie', 'ultimateParentEntity' => 'ge-holding', 'period' => 'FY2026',
			'jurisdiction' => 'IE', 'state' => 'approved',
		]);
		$this->assertSame([], CbcrCheckRunner::blockingFailures($this->runner()->runGir($return)));
	}//end testTheGirChecksSeeAnUncoveredJurisdiction()

	/**
	 * The records of a GIR file: the parent, the group's entities in the minimum tax and every jurisdiction named.
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.3
	 *
	 * @return void
	 */
	public function testTheRecordsOfAGirFile(): void {
		$this->store->setSchema('GroupEntityRegistry');
		$this->store->saveObject(['id' => 'ge-out', 'entityName' => 'Buiten B.V.', 'ultimateParentEntity' => 'ge-holding', 'pillar2Included' => false]);
		$this->store->setSchema('Pillar2JurisdictionComputation');
		$this->store->saveObject(
			['id' => 'c-ie', 'ultimateParentEntity' => 'ge-holding', 'period' => 'FY2026', 'jurisdiction' => 'ie', 'state' => 'draft']
		);

		$records = $this->runner()->girRecords(['id' => 'g-2026', 'ultimateParent' => 'ge-holding', 'period' => 'FY2026']);

		$this->assertSame('ge-holding', $records['upe']['id']);
		$this->assertSame(['ge-holding', 'ge-productie', 'ge-dormant'], array_column($records['entities'], 'id'));
		$this->assertSame(['sh-nl'], array_column($records['safeHarbours'], 'id'));
		$this->assertSame(['c-ie'], array_column($records['computations'], 'id'));
		$this->assertSame(['IE', 'NL'], $records['jurisdictions']);

		$none = $this->runner()->girRecords(['id' => 'g-x', 'ultimateParent' => '', 'period' => 'FY2026']);
		$this->assertNull($none['upe']);
		$this->assertSame([], $none['entities']);
	}//end testTheRecordsOfAGirFile()

	/**
	 * The fingerprint moves with the figures, not with the state or the filing bookkeeping.
	 *
	 * @return void
	 */
	public function testTheFingerprintFollowsTheFiguresOnly(): void {
		$return = ['id' => 'r-2026', 'reportingEntity' => 'ge-holding', 'period' => 'FY2026', 'state' => 'reconciled'];
		$before = $this->runner()->cbcFingerprint($return);

		$this->assertSame($before, $this->runner()->cbcFingerprint($return + ['taxAuthorityReference' => 'CBC-2027-0001', 'cbcrXmlSubmission' => 'gr-1']));
		$this->assertSame($before, $this->runner()->cbcFingerprint(['state' => 'submitted'] + $return));
		$this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $before);

		$this->store->setSchema('CbcrJurisdictionSummary');
		$this->store->saveObject([
			'id' => 's-nl', 'ultimateParentEntity' => 'ge-holding', 'period' => 'FY2026',
			'jurisdiction' => 'NL', 'mainBusinessActivities' => ['CBC504'], 'unrelatedPartyRevenue' => 301.0,
		]);
		$this->assertNotSame($before, $this->runner()->cbcFingerprint($return));
	}//end testTheFingerprintFollowsTheFiguresOnly()

	/**
	 * Submit needs a stored valid file of the current records and no failing mandatory check.
	 *
	 * @return void
	 */
	public function testSubmittingNeedsAValidCurrentFileAndPassingChecks(): void {
		$this->store->setSchema('CbcrEntityFigures');
		$this->store->saveObject(['id' => 'f-p', 'entity' => 'ge-productie', 'fiscalYear' => 2026, 'source' => 'books', 'unmappedAccounts' => []]);
		$return      = ['id' => 'r-2026', 'reportingEntity' => 'ge-holding', 'period' => 'FY2026', 'state' => 'reconciled'];
		$fingerprint = $this->runner()->cbcFingerprint($return);
		$guard       = $this->guard();

		$this->assertFalse($guard->canSubmitCbcrReturn('r-2026', $return), 'no file');
		$this->assertFalse(
			$guard->canSubmitCbcrReturn(
				'r-2026',
				$return + ['cbcrXmlSubmission' => 'gr-1', 'lastValidation' => ['valid' => false, 'fingerprint' => $fingerprint]]
			),
			'invalid file'
		);
		$this->assertFalse(
			$guard->canSubmitCbcrReturn(
				'r-2026',
				$return + ['cbcrXmlSubmission' => 'gr-1', 'lastValidation' => ['valid' => true, 'fingerprint' => str_repeat('0', 64)]]
			),
			'stale file'
		);
		$this->assertTrue($guard->canSubmitCbcrReturn(
			'r-2026',
			$return + ['cbcrXmlSubmission' => 'gr-1', 'lastValidation' => ['valid' => true, 'fingerprint' => $fingerprint]]
		));

		$this->store->setSchema('CbcrEntityFigures');
		$this->store->saveObject(['id' => 'f-p', 'entity' => 'ge-productie', 'fiscalYear' => 2026, 'source' => 'books', 'unmappedAccounts' => ['4500']]);
		$stale = $return + [
			'cbcrXmlSubmission' => 'gr-1',
			'lastValidation' => ['valid' => true, 'fingerprint' => $this->runner()->cbcFingerprint($return)],
		];
		$this->assertFalse($guard->canSubmitCbcrReturn('r-2026', $stale), 'failing mandatory check');
	}//end testSubmittingNeedsAValidCurrentFileAndPassingChecks()

	/**
	 * Approving a GIR needs a valid current file, and a broken register denies (fail-closed).
	 *
	 * @return void
	 */
	public function testApprovingAGirNeedsAValidFileAndFailsClosed(): void {
		$return      = ['id' => 'g-2026', 'ultimateParent' => 'ge-holding', 'period' => 'FY2026', 'missingElements' => []];
		$fingerprint = $this->runner()->girFingerprint($return);
		$valid       = $return + ['globeXmlSubmission' => 'gr-2', 'lastValidation' => ['valid' => true, 'fingerprint' => $fingerprint]];

		$this->assertTrue($this->guard()->canApproveGir('g-2026', $valid));
		$this->assertFalse($this->guard()->canApproveGir('g-2026', $return), 'no file');
		$this->assertFalse(
			$this->guard()->canApproveGir('g-2026', array_replace($valid, ['missingElements' => [['jurisdiction' => 'NL', 'element' => 'X']]])),
			'missing element'
		);

		$broken = $this->createMock(ObjectServiceInterface::class);
		$broken->method('setRegister')->willReturnSelf();
		$broken->method('setSchema')->willReturnSelf();
		$broken->method('findAll')->willThrowException(new RuntimeException('register down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'CbcrPillar2Guard: GIR approve check failed — denying transition (fail-closed)',
			['returnId' => 'g-2026', 'exception' => 'register down']
		);
		$this->assertFalse($this->guard($broken, $logger)->canApproveGir('g-2026', $valid));
	}//end testApprovingAGirNeedsAValidFileAndFailsClosed()
	/**
	 * A statement's translation key doubles a literal percent sign, which
	 * Nextcloud's vsprintf() would otherwise read as a placeholder; every
	 * CbC and GIR statement with one has its doubled key in both catalogues.
	 *
	 * @return void
	 */
	public function testAStatementWithAPercentSignIsKeyedDoubled(): void {
		$this->assertSame('no more than 1%% from', CbcrCheckRunner::statementKey('no more than 1% from'));
		$this->assertSame('No percent here.', CbcrCheckRunner::statementKey('No percent here.'));

		$root  = dirname(__DIR__, 4);
		$rules = json_decode((string)file_get_contents($root . '/lib/Standards/rules/cbcr-pillar2.json'), true);
		foreach (['en', 'nl'] as $lang) {
			$catalogue = json_decode((string)file_get_contents($root . '/l10n/source/' . $lang . '.json'), true)['translations'];
			array_walk_recursive(
				$rules,
				function (mixed $value, string|int $key) use ($catalogue, $lang): void {
					if ($key === 'statement' && is_string($value) === true && str_contains($value, '%') === true) {
						$this->assertArrayHasKey(CbcrCheckRunner::statementKey($value), $catalogue, $lang . ': ' . $value);
						vsprintf($catalogue[CbcrCheckRunner::statementKey($value)], []);
					}
				}
			);
		}
	}//end testAStatementWithAPercentSignIsKeyedDoubled()
}//end class
