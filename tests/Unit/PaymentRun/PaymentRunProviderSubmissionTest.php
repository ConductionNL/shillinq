<?php

/**
 * Unit tests for PaymentRunProviderSubmission.
 *
 * An approved payment run goes to a provider through integriq's payment batch
 * command (the verbatim stub under tests/stubs/Integriq), played here by a
 * dispatcher stand-in: each line under its pain.001 EndToEndId, the results
 * recorded on the run and the run moved to exported; a refused line named
 * beside the accepted ones; a second submission refused naming the first;
 * and every run money may not leave for refused before anything is sent.
 * The readiness checks and the duplicate guard are the real classes.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\PaymentRun
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/fees-payments-and-the-contract-register/spec.md#requirement-req-fpcr-004-a-payment-run-is-submitted-to-a-provider
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\PaymentRun;

use OCA\Integriq\Event\PaymentBatchRequestedEvent;
use OCA\Shillinq\Lifecycle\PaymentRunDuplicateGuard;
use OCA\Shillinq\PaymentRun\PaymentBlockChecker;
use OCA\Shillinq\PaymentRun\PaymentRunApprovalLock;
use OCA\Shillinq\PaymentRun\PaymentRunProviderSubmission;
use OCA\Shillinq\PaymentRun\PaymentRunReadiness;
use OCA\Shillinq\PaymentRun\PaymentRunStore;
use OCA\Shillinq\Service\External\Integriq\IntegriqPaymentBatchAdapter;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * Tests for the provider submission of a payment run.
 */
final class PaymentRunProviderSubmissionTest extends TestCase {

	/**
	 * The dispatcher integriq would listen on.
	 *
	 * @var IEventDispatcher&MockObject
	 */
	private IEventDispatcher&MockObject $dispatcher;

	/**
	 * The run store.
	 *
	 * @var PaymentRunStore&MockObject
	 */
	private PaymentRunStore&MockObject $runs;

	/**
	 * The batches integriq received.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $sent = [];

	/**
	 * What the duplicate guard's lookups find, per schema.
	 *
	 * @var array<string, list<array<string, mixed>>>
	 */
	private array $records = [];

	/**
	 * {@inheritDoc}
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->dispatcher = $this->createMock(originalClassName: IEventDispatcher::class);
		$this->runs       = $this->createMock(originalClassName: PaymentRunStore::class);
	}//end setUp()

	/**
	 * The subject, with the real readiness checks and duplicate guard.
	 *
	 * @param bool $sandbox Whether Sandbox payments is on.
	 *
	 * @return PaymentRunProviderSubmission
	 */
	private function subject(bool $sandbox=false): PaymentRunProviderSubmission {
		$location = $this->createMock(originalClassName: RegisterLocation::class);
		$location->method('getRegisterSlug')->willReturn('shillinq');
		$blocks = new PaymentBlockChecker(
			objectService: new InMemoryObjectServiceStub(
				data: 				[
					'Payee' => [
						PaymentRunFixture::payee(id: 'p-1', number: 'V-1', name: 'Stichting Buurthuis', iban: 'NL91ABNA0417164300'),
						PaymentRunFixture::payee(id: 'p-2', number: 'V-2', name: 'Sportclub Oost', iban: 'DE89370400440532013000'),
					],
					'APTransaction' => [
						PaymentRunFixture::invoice(id: 'ap-1', number: 'S-1', vendor: 'p-1', due: '2026-12-01', total: 1250.0, state: 'issued'),
						PaymentRunFixture::invoice(id: 'ap-2', number: 'S-2', vendor: 'p-2', due: '2026-12-01', total: 99.5, state: 'issued'),
					],
				]
			),
			registerLocation: $location
		);

		$test  = $this;
		$store = new class($test) {

			/**
			 * The schema in scope.
			 *
			 * @var string
			 */
			private string $schema = '';

			/**
			 * Constructor.
			 *
			 * @param PaymentRunProviderSubmissionTest $test The test holding the records.
			 */
			public function __construct(private readonly PaymentRunProviderSubmissionTest $test) {
			}

			/**
			 * Scope to a register.
			 *
			 * @param string|int $register The register.
			 *
			 * @return static
			 */
			public function setRegister(string|int $register): static {
				return $this;
			}

			/**
			 * Scope to a schema.
			 *
			 * @param string|int $schema The schema.
			 *
			 * @return static
			 */
			public function setSchema(string|int $schema): static {
				$this->schema = (string)$schema;
				return $this;
			}

			/**
			 * The records of the schema in scope.
			 *
			 * @param array<string, mixed> $args Unused.
			 *
			 * @return list<array<string, mixed>>
			 */
			public function findAll(array $args=[]): array {
				return $this->test->recordsOf(schema: $this->schema);
			}
		};
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturn($store);
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$sandboxValue = 'false';
		if ($sandbox === true) {
			$sandboxValue = 'true';
		}

		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default='') use ($sandboxValue): string {
				if ($key === 'sandbox_payments') {
					return $sandboxValue;
				}

				return $default;
			}
		);

		return new PaymentRunProviderSubmission(
			readiness: new PaymentRunReadiness(blockChecker: $blocks, logger: new NullLogger()),
			duplicateGuard: new PaymentRunDuplicateGuard(container: $container, appConfig: $appConfig, logger: new NullLogger(), blockChecker: $blocks),
			batches: new IntegriqPaymentBatchAdapter(eventDispatcher: $this->dispatcher, logger: new NullLogger(), appConfig: $appConfig),
			runs: $this->runs
		);
	}//end subject()

	/**
	 * The duplicate guard's records of a schema (read by the store stand-in).
	 *
	 * @param string $schema The schema.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function recordsOf(string $schema): array {
		return ($this->records[$schema] ?? []);
	}//end recordsOf()

	/**
	 * Integriq answers the batch: each line accepted unless its IBAN is in `$refuse`.
	 *
	 * @param list<string> $refuse  Creditor IBANs the provider refuses.
	 * @param bool         $dormant Whether the log provider took it.
	 *
	 * @return void
	 */
	private function integriqAnswers(array $refuse=[], bool $dormant=false): void {
		$this->dispatcher->expects($this->once())->method('dispatchTyped')->willReturnCallback(
			function (PaymentBatchRequestedEvent $event) use ($refuse, $dormant): void {
				$batch        = $event->getBatch();
				$this->sent[] = $batch + ['sourceApp' => $event->getRequester()];
				$lines        = [];
				foreach ($batch['lines'] as $line) {
					$answer = ['lineRef' => $line['lineRef'], 'providerPaymentId' => 'CT-' . $line['lineRef'], 'status' => 'accepted', 'reason' => ''];
					if (in_array($line['creditorIban'], $refuse, true) === true) {
						$answer = ['lineRef' => $line['lineRef'], 'providerPaymentId' => '', 'status' => 'refused', 'reason' => 'Account closed'];
					}

					$lines[] = $answer;
				}

				$event->setResult(result: ['providerBatchId' => 'B-77', 'provider' => 'bank', 'dormant' => $dormant, 'lines' => $lines]);
			}
		);
	}//end integriqAnswers()

	/**
	 * An approved run of two subsidy payments, its digest stamped as approval does.
	 *
	 * @param array<string, mixed> $overrides Fields to replace.
	 *
	 * @return array<string, mixed>
	 */
	private function approvedRun(array $overrides=[]): array {
		$run = array_merge(
			[
				'id' => 'run-uuid-1',
				'runNumber' => 'PR-2026-040',
				'administrationId' => 'adm-1',
				'executionDate' => '2026-12-01',
				'debtorAccountIban' => 'NL02ABNA0123456789',
				'currency' => 'EUR',
				'totalAmount' => 1349.5,
				'lifecycleState' => 'approved',
				'status' => 'approved',
				'approvedBy' => 'carol',
				'approvedAt' => '2026-11-29T10:00:00Z',
				'paymentLines' => [
					[
						'payeeId' => 'p-1',
						'payeeName' => 'Stichting Buurthuis',
						'creditorIban' => 'NL91ABNA0417164300',
						'amount' => 1250,
						'remittanceInfo' => 'Subsidie 2026',
						'apTransactionRef' => 'ap-1',
					],
					[
						'payeeId' => 'p-2',
						'payeeName' => 'Sportclub Oost',
						'creditorIban' => 'DE89370400440532013000',
						'amount' => 99.5,
						'apTransactionRef' => 'ap-2',
					],
				],
			],
			$overrides
		);
		$run['approvedLinesDigest'] = (new PaymentRunApprovalLock())->digest(run: $run);

		return $run;
	}//end approvedRun()

	/**
	 * An approved run of two lines goes to the provider: each line under its
	 * EndToEndId, each result recorded, the run moved to exported.
	 *
	 * @return void
	 */
	public function testABatchOfPaymentsGoesToTheProvider(): void {
		$this->integriqAnswers();
		$this->runs->expects($this->once())->method('save')->willReturnCallback(static fn (array $run): array => ['run' => $run]);

		$result = $this->subject()->submit(paymentRun: $this->approvedRun(), actor: 'dave', sourceSlug: 'bank-live');

		$sent = $this->sent[0];
		$this->assertSame(expected: 'shillinq', actual: $sent['sourceApp']);
		$this->assertSame(expected: 'run-uuid-1', actual: $sent['batchRef']);
		$this->assertSame(expected: 'bank-live', actual: $sent['sourceSlug']);
		$this->assertSame(expected: '2026-12-01', actual: $sent['executionDate']);
		$this->assertSame(expected: ['PR-2026-040-1', 'PR-2026-040-2'], actual: array_column($sent['lines'], 'endToEndId'));
		$this->assertSame(
			expected: [['value' => '1250.00', 'currency' => 'EUR'], ['value' => '99.50', 'currency' => 'EUR']],
			actual: array_column($sent['lines'], 'amount')
		);
		$this->assertSame(expected: 'Stichting Buurthuis', actual: $sent['lines'][0]['creditorName']);

		$submission = $result['providerSubmission'];
		$this->assertSame(expected: 'exported', actual: $result['lifecycleState']);
		$this->assertSame(expected: 'B-77', actual: $submission['providerBatchId']);
		$this->assertSame(expected: 'dave', actual: $submission['submittedBy']);
		$this->assertSame(expected: 2, actual: $submission['acceptedCount']);
		$this->assertSame(expected: ['CT-PR-2026-040-1', 'CT-PR-2026-040-2'], actual: array_column($submission['lines'], 'providerPaymentId'));
		$this->assertSame(expected: $submission['submittedAt'], actual: $result['paymentRun']['exportedAt']);
	}//end testABatchOfPaymentsGoesToTheProvider()

	/**
	 * One line the provider refuses is named with its reason; the other stays accepted.
	 *
	 * @return void
	 */
	public function testARefusedLineIsNamed(): void {
		$this->integriqAnswers(refuse: ['DE89370400440532013000']);
		$this->runs->method('save')->willReturnCallback(static fn (array $run): array => ['run' => $run]);

		$submission = $this->subject()->submit(paymentRun: $this->approvedRun(), actor: 'dave')['providerSubmission'];

		$this->assertSame(expected: 1, actual: $submission['acceptedCount']);
		$this->assertSame(expected: 1, actual: $submission['refusedCount']);
		$this->assertSame(
			expected: ['lineRef' => 'PR-2026-040-2', 'providerPaymentId' => '', 'status' => 'refused', 'reason' => 'Account closed'],
			actual: $submission['lines'][1]
		);
		$this->assertSame(expected: 'accepted', actual: $submission['lines'][0]['status']);
	}//end testARefusedLineIsNamed()

	/**
	 * A run submitted before is refused, naming the first submission; nothing is sent.
	 *
	 * @return void
	 */
	public function testARunCannotBeSubmittedTwice(): void {
		$this->dispatcher->expects($this->never())->method('dispatchTyped');
		$this->runs->expects($this->never())->method('save');
		$first = ['providerBatchId' => 'B-1', 'submittedAt' => '2026-11-29T12:00:00Z', 'submittedBy' => 'dave'];
		$run   = $this->approvedRun(overrides: ['lifecycleState' => 'exported', 'providerSubmission' => $first]);

		$result = $this->subject()->submit(paymentRun: $run, actor: 'erin');

		$this->assertSame(
			expected: ['error' => 'already-submitted', 'providerBatchId' => 'B-1', 'submittedAt' => '2026-11-29T12:00:00Z', 'submittedBy' => 'dave'],
			actual: $result
		);
	}//end testARunCannotBeSubmittedTwice()

	/**
	 * Every run money may not leave for is refused before anything is sent.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function runsThatMayNotLeave(): array {
		return [
			'a draft' => [['lifecycleState' => 'draft', 'status' => 'draft'], 'not-approved'],
			'two execution dates' => [
				[
					'paymentLines' => [
						['payeeId' => 'p-1', 'creditorIban' => 'NL91ABNA0417164300', 'amount' => 10, 'apTransactionRef' => 'ap-1'],
						[
							'payeeId' => 'p-2',
							'creditorIban' => 'NL91ABNA0417164300',
							'amount' => 10,
							'apTransactionRef' => 'ap-2',
							'requestedExecutionDate' => '2026-12-15',
						],
					],
				],
				'mixed-execution-dates',
			],
			'a line without an IBAN' => [
				['paymentLines' => [['payeeId' => 'p-1', 'creditorIban' => '', 'amount' => 10, 'apTransactionRef' => 'ap-1']]],
				'missing-creditor-iban',
			],
		];
	}//end runsThatMayNotLeave()

	/**
	 * A run money may not leave for is refused, and nothing is sent or saved.
	 *
	 * @param array<string, mixed> $overrides The run's fields.
	 * @param string               $error     The refusal.
	 *
	 * @return void
	 */
	#[DataProvider('runsThatMayNotLeave')]
	public function testARunMoneyMayNotLeaveForIsRefusedBeforeSending(array $overrides, string $error): void {
		$this->dispatcher->expects($this->never())->method('dispatchTyped');
		$this->runs->expects($this->never())->method('save');

		$result = $this->subject()->submit(paymentRun: $this->approvedRun(overrides: $overrides), actor: 'dave');

		$this->assertSame(expected: $error, actual: $result['error']);
	}//end testARunMoneyMayNotLeaveForIsRefusedBeforeSending()

	/**
	 * A run changed after approval is refused like the export refuses it.
	 *
	 * @return void
	 */
	public function testARunChangedAfterApprovalIsRefused(): void {
		$this->dispatcher->expects($this->never())->method('dispatchTyped');
		$run = $this->approvedRun();
		$run['totalAmount'] = 99999;

		$this->assertSame(expected: 'changed-after-approval', actual: $this->subject()->submit(paymentRun: $run, actor: 'dave')['error']);
	}//end testARunChangedAfterApprovalIsRefused()

	/**
	 * The export transition's duplicate guard refuses a run paying an invoice already paid, before sending.
	 *
	 * @return void
	 */
	public function testTheDuplicateGuardRefusesBeforeSending(): void {
		$this->records = ['APTransaction' => [['id' => 'ap-1', 'administrationId' => 'adm-1', 'state' => 'paid']]];
		$this->dispatcher->expects($this->never())->method('dispatchTyped');

		$result = $this->subject()->submit(paymentRun: $this->approvedRun(), actor: 'dave');

		$this->assertSame(expected: 'export-refused', actual: $result['error']);
		$this->assertSame(expected: PaymentRunDuplicateGuard::MESSAGE_ALREADY_PAID, actual: $result['reason']);
	}//end testTheDuplicateGuardRefusesBeforeSending()

	/**
	 * Integriq refuses the batch (Mollie has no outgoing transfers): the run stays approved.
	 *
	 * @return void
	 */
	public function testAProviderRefusalLeavesTheRunApproved(): void {
		$this->dispatcher->expects($this->once())->method('dispatchTyped')->willReturnCallback(
			static function (PaymentBatchRequestedEvent $event): void {
				$event->refuse(code: 'unsupported', reason: 'The payment provider "mollie" cannot submit a batch of credit transfers.');
			}
		);
		$this->runs->expects($this->never())->method('save');

		$result = $this->subject()->submit(paymentRun: $this->approvedRun(), actor: 'dave');

		$this->assertSame(expected: 'provider-refused', actual: $result['error']);
		$this->assertSame(expected: 'unsupported', actual: $result['code']);
	}//end testAProviderRefusalLeavesTheRunApproved()

	/**
	 * Every line refused: nothing left, so the run stays approved for its bank file.
	 *
	 * @return void
	 */
	public function testEveryLineRefusedLeavesTheRunApproved(): void {
		$this->integriqAnswers(refuse: ['NL91ABNA0417164300', 'DE89370400440532013000']);
		$this->runs->expects($this->never())->method('save');

		$result = $this->subject()->submit(paymentRun: $this->approvedRun(), actor: 'dave');

		$this->assertSame(expected: 'all-lines-refused', actual: $result['error']);
		$this->assertCount(expectedCount: 2, haystack: $result['lines']);
	}//end testEveryLineRefusedLeavesTheRunApproved()

	/**
	 * The log sandbox moves no money: refused while Sandbox payments is off, recorded as dormant when on.
	 *
	 * @return void
	 */
	public function testTheLogSandboxIsRecordedOnlyWithSandboxPaymentsOn(): void {
		$this->integriqAnswers(dormant: true);
		$this->runs->expects($this->never())->method('save');

		$this->assertSame(expected: 'log-provider', actual: $this->subject()->submit(paymentRun: $this->approvedRun(), actor: 'dave')['code']);

		$this->setUp();
		$this->integriqAnswers(dormant: true);
		$this->runs->method('save')->willReturnCallback(static fn (array $run): array => ['run' => $run]);

		$result = $this->subject(sandbox: true)->submit(paymentRun: $this->approvedRun(), actor: 'dave');
		$this->assertTrue(condition: $result['providerSubmission']['dormant']);
	}//end testTheLogSandboxIsRecordedOnlyWithSandboxPaymentsOn()

	/**
	 * A store failure after the provider took the batch still answers with the submission.
	 *
	 * @return void
	 */
	public function testASubmissionThatCannotBeStoredIsStillReported(): void {
		$this->integriqAnswers();
		$this->runs->method('save')->willReturn(['error' => 'save-failed', 'reason' => 'database gone']);

		$result = $this->subject()->submit(paymentRun: $this->approvedRun(), actor: 'dave');

		$this->assertSame(expected: 'submitted-not-recorded', actual: $result['error']);
		$this->assertSame(expected: 'B-77', actual: $result['providerSubmission']['providerBatchId']);
	}//end testASubmissionThatCannotBeStoredIsStillReported()
	/**
	 * A run is looked up through the run store.
	 *
	 * @return void
	 */
	public function testFindReadsTheRunStore(): void {
		$this->runs->expects($this->once())->method('find')->with('run-uuid-1')->willReturn(['id' => 'run-uuid-1']);

		$this->assertSame(expected: ['id' => 'run-uuid-1'], actual: $this->subject()->find(id: 'run-uuid-1'));
	}//end testFindReadsTheRunStore()

	/**
	 * A run without a run number sends its lines under the PR stem.
	 *
	 * @return void
	 */
	public function testARunWithoutARunNumberUsesThePrStem(): void {
		$this->integriqAnswers();
		$this->runs->method('save')->willReturnCallback(static fn (array $run): array => ['run' => $run]);

		$this->subject()->submit(paymentRun: $this->approvedRun(overrides: ['runNumber' => '']), actor: 'dave');

		$this->assertSame(expected: ['PR-1', 'PR-2'], actual: array_column($this->sent[0]['lines'], 'endToEndId'));
	}//end testARunWithoutARunNumberUsesThePrStem()
}//end class
