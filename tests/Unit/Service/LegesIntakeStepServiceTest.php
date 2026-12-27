<?php

/**
 * Unit tests for LegesIntakeStepService.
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
 * @spec openspec/specs/object-payment-requests/spec.md (REQ-SOPR-007)
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\FeeScheduleService;
use OCA\Shillinq\Service\LegesIntakeStepService;
use OCA\Shillinq\Service\ObjectPaymentRequestValidator;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Covers the three outcomes of the journey's payment step, the gate per
 * `payAtIntake`, and the resumed run (REQ-SOPR-007).
 */
final class LegesIntakeStepServiceTest extends TestCase {
	/**
	 * Requests written during the test.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $saved = [];

	/**
	 * Build the service over rows per schema.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $rows Rows per schema slug.
	 *
	 * @return LegesIntakeStepService The service.
	 */
	/**
	 * What the register app setting answers.
	 *
	 * @var string
	 */
	private string $registerSetting = 'shillinq';

	private function service(array $rows): LegesIntakeStepService {
		$saved = &$this->saved;
		$double = new class($rows, $saved) {
			/**
			 * The schema the fluent chain last selected.
			 *
			 * @var string
			 */
			private string $schema = '';

			/**
			 * @param array<string, array<int, array<string, mixed>>> $rows Rows per schema.
			 * @param array<int, array<string, mixed>> $saved Sink.
			 */
			public function __construct(
				private array $rows,
				private array &$saved,
			) {
			}

			public function setRegister(string $register): static {
				return $this;
			}

			public function setSchema(string $schema): static {
				$this->schema = $schema;
				return $this;
			}

			/**
			 * @param array<string, mixed> $params Query params.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function findAll(array $params = []): array {
				return ($this->rows[$this->schema] ?? []);
			}

			/**
			 * @param array<string, mixed> $object Object to persist.
			 * @param string $register Register slug.
			 * @param string $schema Schema slug.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
				$register = $options->target->register ?? '';
				$schema = $options->target->schema ?? '';
				$this->saved[] = $object;
				return $object;
			}
		};

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn($this->registerSetting);
		$objectService = new DuckObjectServiceAdapter(inner: $double);

		return new LegesIntakeStepService(
			feeSchedules: new FeeScheduleService(
				objectService: $objectService,
				appConfig: $appConfig,
				logger: $this->createMock(LoggerInterface::class),
			),
			validator: new ObjectPaymentRequestValidator(),
			objectService: $objectService,
			appConfig: $appConfig,
		);
	}//end service()

	/**
	 * The context the journey hands the step.
	 *
	 * @param array<string, mixed> $overrides Fields to change.
	 *
	 * @return array<string, mixed> The context.
	 */
	private function context(array $overrides = []): array {
		return array_merge(
			[
				'targetApp' => 'dossiq',
				'register' => 'dossiq',
				'schema' => 'Zaak',
				'typeProperty' => 'caseType',
				'typeValue' => 'bouwvergunning',
				'objectId' => 'zaak-7',
				'subjectType' => 'case',
				'intakeChannel' => 'portal',
				'onDate' => '2026-06-01',
			],
			$overrides
		);
	}//end context()

	/**
	 * One schedule row.
	 *
	 * @param array<string, mixed> $overrides Fields to change.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function schedule(array $overrides = []): array {
		return array_merge(
			[
				'id' => 'fs-1',
				'targetApp' => 'dossiq',
				'register' => 'dossiq',
				'schema' => 'Zaak',
				'typeProperty' => 'caseType',
				'typeValue' => 'bouwvergunning',
				'amount' => 245.0,
				'currency' => 'EUR',
				'payAtIntake' => 'required',
				'legalBasis' => [
					'regulation' => 'Legesverordening 2026',
					'article' => '2.3.1',
					'effectiveDate' => '2026-01-01',
				],
				'validFrom' => '2026-01-01',
				'validTo' => '2026-12-31',
				'intakeChannel' => '',
			],
			$overrides
		);
	}//end schedule()

	/**
	 * A pending leges request already standing on the case.
	 *
	 * @param string $state The request state.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function standingRequest(string $state): array {
		return [
			'id' => 'pr-1',
			'subjectKind' => 'object',
			'subject' => ['type' => 'case', 'register' => 'dossiq', 'schema' => 'Zaak', 'id' => 'zaak-7'],
			'requestType' => 'leges',
			'amount' => 245.0,
			'currency' => 'EUR',
			'state' => $state,
		];
	}//end standingRequest()

	/**
	 * A required fee raises one pending request and BLOCKS the step until the
	 * payment is authorized (REQ-SOPR-007).
	 *
	 * @return void
	 */
	public function testARequiredFeeRaisesARequestAndBlocksTheStep(): void {
		$service = $this->service(['FeeSchedule' => [$this->schedule()]]);

		$decision = $service->evaluate($this->context());

		self::assertSame(LegesIntakeStepService::OUTCOME_BLOCKED, $decision['outcome']);
		self::assertSame(245.0, $decision['request']['amount']);
		self::assertSame('leges', $decision['request']['requestType']);
		self::assertSame('pending', $decision['request']['state']);
		self::assertCount(1, $this->saved);
		self::assertStringContainsString('Legesverordening 2026', (string)$decision['request']['description']);
	}//end testARequiredFeeRaisesARequestAndBlocksTheStep()

	/**
	 * A leges request raised for a known customer carries that customer as its
	 * portal scope, so the citizen finds and pays it in the portal
	 * (REQ-SPPI-008).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/arinvoice-lines-and-portal-amounts/specs/portal-payment-initiation/spec.md (REQ-SPPI-008)
	 */
	public function testALegesRequestForACustomerCarriesItsPortalScope(): void {
		$service = $this->service(['FeeSchedule' => [$this->schedule()]]);

		$service->evaluate($this->context(['debtor' => ['customerMasterId' => '20000000-0000-4000-8000-000000000002']]));

		self::assertCount(1, $this->saved);
		self::assertSame('20000000-0000-4000-8000-000000000002', $this->saved[0]['customerId']);
	}//end testALegesRequestForACustomerCarriesItsPortalScope()

	/**
	 * A type with no published fee completes with `noFee` and raises nothing. A
	 * step that invented a zero-amount request would put an unpayable line on
	 * every application that is free.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-payment-requests/spec.md#scenario-a-type-without-a-fee-skips-the-step
	 */
	public function testATypeWithoutAFeeCompletesWithNoFee(): void {
		$service = $this->service(['FeeSchedule' => [$this->schedule(['typeValue' => 'bouwvergunning-oud'])]]);

		$decision = $service->evaluate($this->context(['typeValue' => 'melding']));

		self::assertSame(LegesIntakeStepService::OUTCOME_NO_FEE, $decision['outcome']);
		self::assertNull($decision['request']);
		self::assertSame([], $this->saved);
	}//end testATypeWithoutAFeeCompletesWithNoFee()

	/**
	 * An optional fee completes the step with the request still pending, so the
	 * citizen is not held on a checkout for a fee the council said may follow.
	 *
	 * @return void
	 */
	public function testAnOptionalFeeCompletesWithAPendingRequest(): void {
		$service = $this->service(['FeeSchedule' => [$this->schedule(['payAtIntake' => 'optional'])]]);

		$decision = $service->evaluate($this->context());

		self::assertSame(LegesIntakeStepService::OUTCOME_COMPLETE, $decision['outcome']);
		self::assertSame('pending', $decision['request']['state']);
		self::assertSame(
			'The application is complete; the payment link travels with the receipt.',
			$decision['reason']
		);
	}//end testAnOptionalFeeCompletesWithAPendingRequest()

	/**
	 * A fee due later completes the same way; the link travels with the receipt.
	 *
	 * @return void
	 */
	public function testAFeeDueLaterCompletesToo(): void {
		$service = $this->service(['FeeSchedule' => [$this->schedule(['payAtIntake' => 'later'])]]);

		$decision = $service->evaluate($this->context());

		self::assertSame(LegesIntakeStepService::OUTCOME_COMPLETE, $decision['outcome']);
	}//end testAFeeDueLaterCompletesToo()

	/**
	 * Once the provider reports the payment authorized, the required step
	 * completes. Waiting for `captured` would hold a citizen on a page for a
	 * settlement that has nothing to do with them.
	 *
	 * @return void
	 */
	public function testAnAuthorizedPaymentCompletesARequiredStep(): void {
		$service = $this->service(
			[
				'FeeSchedule' => [$this->schedule()],
				'PaymentRequest' => [$this->standingRequest('authorized')],
			]
		);

		$decision = $service->evaluate($this->context());

		self::assertSame(LegesIntakeStepService::OUTCOME_COMPLETE, $decision['outcome']);
		self::assertSame([], $this->saved);
		self::assertSame('The fee has been paid.', $decision['reason']);
	}//end testAnAuthorizedPaymentCompletesARequiredStep()

	/**
	 * A resumed run REUSES the request that already stands. Raising a second one
	 * would both double the charge and be refused by the uniqueness invariant,
	 * turning a resumption into an error (REQ-SOPR-007).
	 *
	 * @return void
	 */
	public function testAResumedRunReusesItsRequest(): void {
		$service = $this->service(
			[
				'FeeSchedule' => [$this->schedule()],
				'PaymentRequest' => [$this->standingRequest('pending')],
			]
		);

		$decision = $service->evaluate($this->context());

		self::assertSame(LegesIntakeStepService::OUTCOME_BLOCKED, $decision['outcome']);
		self::assertSame('pr-1', $decision['request']['id']);
		self::assertSame([], $this->saved);
	}//end testAResumedRunReusesItsRequest()

	/**
	 * OpenRegister answers ObjectEntity rows, not arrays: the standing request
	 * is still found, by its @self id, and no second request is raised.
	 *
	 * @return void
	 */
	public function testAResumedRunFindsItsRequestAmongEntityRows(): void {
		$row = $this->standingRequest('pending');
		unset($row['id']);
		$row['@self'] = ['id' => 'pr-1'];
		$entity = new class($row) implements \JsonSerializable {
			/**
			 * @param array<string, mixed> $row The stored object.
			 */
			public function __construct(private readonly array $row) {
			}

			/**
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return $this->row;
			}
		};

		$service = $this->service(
			[
				'FeeSchedule' => [$this->schedule()],
				'PaymentRequest' => [$entity],
			]
		);

		$decision = $service->evaluate($this->context());

		self::assertSame(LegesIntakeStepService::OUTCOME_BLOCKED, $decision['outcome']);
		self::assertSame('pr-1', $decision['request']['id']);
		self::assertSame([], $this->saved);
	}//end testAResumedRunFindsItsRequestAmongEntityRows()

	/**
	 * A request on ANOTHER case is not this run's request, and a step that reused
	 * it would let one applicant's payment complete somebody else's application.
	 *
	 * @return void
	 */
	public function testARequestOnAnotherCaseIsNotReused(): void {
		$other = $this->standingRequest('authorized');
		$other['subject']['id'] = 'zaak-99';

		$service = $this->service(
			['FeeSchedule' => [$this->schedule()], 'PaymentRequest' => [$other]]
		);

		$decision = $service->evaluate($this->context());

		self::assertSame(LegesIntakeStepService::OUTCOME_BLOCKED, $decision['outcome']);
		self::assertCount(1, $this->saved);
	}//end testARequestOnAnotherCaseIsNotReused()

	/**
	 * Unusable and non-leges rows are not reused, the schedule's revenue
	 * account travels onto the fresh request, and a blank register setting
	 * still writes.
	 *
	 * @return void
	 */
	public function testMalformedRowsAreNotReusedAndTheRevenueAccountTravels(): void {
		$this->registerSetting = '';
		$noSubject = $this->standingRequest('authorized');
		unset($noSubject['subject']);
		$otherType = $this->standingRequest('authorized');
		$otherType['requestType'] = 'subscription';

		$service = $this->service(
			['FeeSchedule' => [$this->schedule(['revenueAccount' => '8400'])], 'PaymentRequest' => ['junk', $noSubject, $otherType]]
		);

		$decision = $service->evaluate($this->context());

		self::assertSame(LegesIntakeStepService::OUTCOME_BLOCKED, $decision['outcome']);
		self::assertCount(1, $this->saved);
		self::assertSame('8400', $this->saved[0]['revenueAccount']);
	}//end testMalformedRowsAreNotReusedAndTheRevenueAccountTravels()

	/**
	 * A failed earlier attempt does not block a fresh one: the citizen gets a new
	 * request rather than a dead end.
	 *
	 * @return void
	 */
	public function testAFailedRequestDoesNotBlockAFreshOne(): void {
		$service = $this->service(
			['FeeSchedule' => [$this->schedule()], 'PaymentRequest' => [$this->standingRequest('failed')]]
		);

		$decision = $service->evaluate($this->context());

		self::assertCount(1, $this->saved);
		self::assertSame(LegesIntakeStepService::OUTCOME_BLOCKED, $decision['outcome']);
	}//end testAFailedRequestDoesNotBlockAFreshOne()

	/**
	 * A schedule whose product cannot be priced reports `unpriced` and charges
	 * nothing, rather than raising a request for an amount nobody stands behind.
	 *
	 * @return void
	 */
	public function testAnUnpricedScheduleChargesNothing(): void {
		$service = $this->service(['FeeSchedule' => [$this->schedule(['productRef' => 'prod-gone'])]]);

		$decision = $service->evaluate($this->context());

		self::assertSame(LegesIntakeStepService::OUTCOME_UNPRICED, $decision['outcome']);
		self::assertNull($decision['request']);
		self::assertSame([], $this->saved);
	}//end testAnUnpricedScheduleChargesNothing()
	/**
	 * The journey names its subject by register, schema and id; the fee is
	 * resolved from the object as the desk resolves it, and a required fee
	 * raises one request on that subject and blocks the step.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-07-leges-at-intake/tasks.md#task-2.2
	 */
	public function testAnObjectFromTheJourneyResolvesItsFeeAndBlocks(): void {
		$service = $this->service(['FeeSchedule' => [$this->schedule(['validTo' => ''])]]);

		$decision = $service->evaluateForObject(
			subject: ['register' => 'dossiq', 'schema' => 'Zaak', 'id' => 'zaak-9'],
			object: ['id' => 'zaak-9', 'caseType' => 'bouwvergunning'],
		);

		self::assertSame(LegesIntakeStepService::OUTCOME_BLOCKED, $decision['outcome']);
		self::assertCount(1, $this->saved);
		self::assertSame('zaak-9', $this->saved[0]['subject']['id']);
		self::assertSame('dossiq', $this->saved[0]['subject']['register']);
		self::assertSame('Zaak', $this->saved[0]['subject']['schema']);
		self::assertSame(245.0, $this->saved[0]['amount']);
	}//end testAnObjectFromTheJourneyResolvesItsFeeAndBlocks()

	/**
	 * An object whose type has no fee completes with `noFee` and raises nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-07-leges-at-intake/tasks.md#task-2.2
	 */
	public function testAnObjectOfAFreeTypeCompletesWithNoFee(): void {
		$service = $this->service(['FeeSchedule' => [$this->schedule(['validTo' => ''])]]);

		$decision = $service->evaluateForObject(
			subject: ['register' => 'dossiq', 'schema' => 'Zaak', 'id' => 'zaak-9'],
			object: ['id' => 'zaak-9', 'caseType' => 'melding'],
		);

		self::assertSame(LegesIntakeStepService::OUTCOME_NO_FEE, $decision['outcome']);
		self::assertSame([], $this->saved);
	}//end testAnObjectOfAFreeTypeCompletesWithNoFee()

	/**
	 * A resumed journey on the same object reuses the request that stands, and
	 * an authorized one lets the step complete.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-07-leges-at-intake/tasks.md#task-2.2
	 */
	public function testAResumedJourneyReusesTheAuthorizedRequest(): void {
		$service = $this->service(
			[
				'FeeSchedule' => [$this->schedule(['validTo' => ''])],
				'PaymentRequest' => [$this->standingRequest('authorized')],
			]
		);

		$decision = $service->evaluateForObject(
			subject: ['register' => 'dossiq', 'schema' => 'Zaak', 'id' => 'zaak-7'],
			object: ['id' => 'zaak-7', 'caseType' => 'bouwvergunning'],
		);

		self::assertSame(LegesIntakeStepService::OUTCOME_COMPLETE, $decision['outcome']);
		self::assertSame('pr-1', $decision['request']['id']);
		self::assertSame([], $this->saved);
	}//end testAResumedJourneyReusesTheAuthorizedRequest()

	/**
	 * The applicant's customer on the object scopes the request to their portal.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-07-leges-at-intake/tasks.md#task-2.2
	 */
	public function testTheObjectsDebtorTravelsOntoTheRequest(): void {
		$service = $this->service(['FeeSchedule' => [$this->schedule(['validTo' => ''])]]);

		$service->evaluateForObject(
			subject: ['register' => 'dossiq', 'schema' => 'Zaak', 'id' => 'zaak-9'],
			object: ['id' => 'zaak-9', 'caseType' => 'bouwvergunning', 'debtor' => ['customerMasterId' => '20000000-0000-4000-8000-000000000002']],
		);

		self::assertSame('20000000-0000-4000-8000-000000000002', $this->saved[0]['customerId']);
	}//end testTheObjectsDebtorTravelsOntoTheRequest()

	/**
	 * The resident's portal subject on the object travels onto the request, so
	 * the citizen and business portals list and pay it; an object without one
	 * raises a request without one (leges-at-intake 2.2).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-07-leges-at-intake/tasks.md#task-2.2
	 */
	public function testTheObjectsPortalSubjectTravelsOntoTheRequest(): void {
		$service = $this->service(['FeeSchedule' => [$this->schedule(['validTo' => ''])]]);

		$service->evaluateForObject(
			subject: ['register' => 'dossiq', 'schema' => 'Zaak', 'id' => 'zaak-9'],
			object: ['id' => 'zaak-9', 'caseType' => 'bouwvergunning', 'portalSubject' => ' 10000000-0000-4000-8000-000000000001 '],
		);
		$service->evaluateForObject(
			subject: ['register' => 'dossiq', 'schema' => 'Zaak', 'id' => 'zaak-10'],
			object: ['id' => 'zaak-10', 'caseType' => 'bouwvergunning', 'portalSubject' => ''],
		);

		self::assertCount(2, $this->saved);
		self::assertSame('10000000-0000-4000-8000-000000000001', $this->saved[0]['portalSubject']);
		self::assertArrayNotHasKey('portalSubject', $this->saved[1]);
	}//end testTheObjectsPortalSubjectTravelsOntoTheRequest()
}//end class
