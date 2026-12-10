<?php

/**
 * Unit tests for JourneyPaymentStepController.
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
 * @spec openspec/changes/archive/2026-12-07-leges-at-intake/tasks.md#task-2.2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Controller\JourneyPaymentStepController;
use OCA\Shillinq\Service\FeeScheduleService;
use OCA\Shillinq\Service\LegesIntakeStepService;
use OCA\Shillinq\Service\ObjectPaymentRequestValidator;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCP\AppFramework\Http;
use OCP\IAppConfig;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The route behind shillinq's `payment` journey step renderer: it reads the
 * subject as the caller, decides the step and answers the journey's outcome.
 */
final class JourneyPaymentStepControllerTest extends TestCase {
	/**
	 * Requests written during the test.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $saved = [];

	/**
	 * Whether a save throws.
	 *
	 * @var bool
	 */
	private bool $saveFails = false;

	/**
	 * A controller over rows per schema slug.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $stored Rows per schema slug.
	 *
	 * @return JourneyPaymentStepController
	 */
	private function controller(array $stored): JourneyPaymentStepController {
		$saved = &$this->saved;
		$fails = &$this->saveFails;
		$double = new class($stored, $saved, $fails) {
			/**
			 * The schema the fluent chain last selected.
			 *
			 * @var string
			 */
			private string $schema = '';

			/**
			 * @param array<string, array<int, array<string, mixed>>> $stored Rows per schema slug.
			 * @param array<int, array<string, mixed>> $saved Sink.
			 * @param bool $fails Whether a save throws.
			 */
			public function __construct(
				private array $stored,
				private array &$saved,
				private bool &$fails,
			) {
			}

			public function setRegister(string $register): static {
				if ($register === 'no-such-register') {
					throw new \OCP\AppFramework\Db\DoesNotExistException('Did expect one result but found none');
				}

				if ($register === 'broken-register') {
					throw new \RuntimeException('register mapper exploded');
				}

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
				return ($this->stored[$this->schema] ?? []);
			}

			/**
			 * @param int|string $id The id.
			 *
			 * @return array<string, mixed>|null
			 */
			public function find(int|string $id): ?array {
				if ((string)$id === 'zaak-forbidden') {
					throw new \RuntimeException('not allowed to read');
				}

				foreach (($this->stored[$this->schema] ?? []) as $row) {
					if ((string)($row['id'] ?? '') === (string)$id) {
						return $row;
					}
				}

				return null;
			}

			/**
			 * @param array<string, mixed> $object Object to persist.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
				if ($this->fails === true) {
					throw new \RuntimeException('database said no');
				}

				$object['id'] = 'pr-new';
				$this->saved[] = $object;
				return $object;
			}
		};

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($key === 'register' ? 'shillinq' : $default)
		);
		$logger        = $this->createMock(LoggerInterface::class);
		$objectService = new DuckObjectServiceAdapter(inner: $double);

		return new JourneyPaymentStepController(
			appName: 'shillinq',
			request: $this->createMock(IRequest::class),
			step: new LegesIntakeStepService(
				feeSchedules: new FeeScheduleService(objectService: $objectService, appConfig: $appConfig, logger: $logger),
				validator: new ObjectPaymentRequestValidator(),
				objectService: $objectService,
				appConfig: $appConfig,
			),
			objectService: $objectService,
			logger: $logger,
		);
	}//end controller()

	/**
	 * A register lookup that fails with anything but a miss is still no such object to the caller.
	 *
	 * @return void
	 */
	public function testAFailingRegisterLookupIsNotFound(): void {
		$controller = $this->controller(['Zaak' => [['id' => 'zaak-7', 'caseType' => 'bouwvergunning']], 'FeeSchedule' => [$this->schedule()]]);

		$response = $controller->evaluate('broken-register', 'Zaak', 'zaak-7');

		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		self::assertSame(['error' => 'No such object.'], $response->getData());
		self::assertSame([], $this->saved);
	}//end testAFailingRegisterLookupIsNotFound()

	/**
	 * A published schedule for building permits.
	 *
	 * @param array<string, mixed> $overrides Fields to change.
	 *
	 * @return array<string, mixed>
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
				'legalBasis' => ['regulation' => 'Legesverordening 2026', 'article' => '2.3.1', 'effectiveDate' => '2026-01-01'],
				'validFrom' => '2026-01-01',
				'intakeChannel' => '',
			],
			$overrides
		);
	}//end schedule()

	/**
	 * A required fee raises one request and answers `blocked` with its id and amount.
	 *
	 * @return void
	 */
	public function testARequiredFeeAnswersBlockedWithTheRequest(): void {
		$controller = $this->controller(
			[
				'Zaak' => [['id' => 'zaak-7', 'caseType' => 'bouwvergunning']],
				'FeeSchedule' => [$this->schedule()],
			]
		);

		$response = $controller->evaluate('dossiq', 'Zaak', 'zaak-7');
		$data     = $response->getData();

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame('blocked', $data['outcome']);
		self::assertSame('pr-new', $data['requestId']);
		self::assertSame(245.0, $data['request']['amount']);
		self::assertSame('pending', $data['request']['state']);
		self::assertSame('required', $data['payAtIntake']);
		self::assertStringContainsString('Legesverordening 2026', $data['request']['description']);
		self::assertCount(1, $this->saved);
		self::assertArrayNotHasKey('fee', $data);
	}//end testARequiredFeeAnswersBlockedWithTheRequest()

	/**
	 * A type without a fee answers `noFee` and raises nothing.
	 *
	 * @return void
	 */
	public function testAFreeTypeAnswersNoFee(): void {
		$controller = $this->controller(
			[
				'Zaak' => [['id' => 'zaak-8', 'caseType' => 'melding']],
				'FeeSchedule' => [$this->schedule()],
			]
		);

		$data = $controller->evaluate('dossiq', 'Zaak', 'zaak-8')->getData();

		self::assertSame('noFee', $data['outcome']);
		self::assertNull($data['requestId']);
		self::assertNull($data['payAtIntake']);
		self::assertSame([], $this->saved);
	}//end testAFreeTypeAnswersNoFee()

	/**
	 * An object the caller cannot read, or that does not exist, is a 404 and
	 * nothing is raised: no read, no fee.
	 *
	 * @return void
	 */
	public function testAnUnreadableObjectIsNoSuchObject(): void {
		$controller = $this->controller(['FeeSchedule' => [$this->schedule()]]);

		$response = $controller->evaluate('dossiq', 'Zaak', 'zaak-7');

		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		self::assertSame([], $this->saved);
	}//end testAnUnreadableObjectIsNoSuchObject()

	/**
	 * A register the instance does not have is no such object either, not a 500.
	 *
	 * @return void
	 */
	public function testAnUnknownRegisterIsNoSuchObject(): void {
		$controller = $this->controller(['FeeSchedule' => [$this->schedule()]]);

		$response = $controller->evaluate('no-such-register', 'Zaak', 'zaak-7');

		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}//end testAnUnknownRegisterIsNoSuchObject()

	/**
	 * A read the caller may not make is no such object, and nothing is raised.
	 *
	 * @return void
	 */
	public function testAReadTheCallerMayNotMakeIsNoSuchObject(): void {
		$controller = $this->controller(['FeeSchedule' => [$this->schedule()], 'Zaak' => [['id' => 'zaak-forbidden']]]);

		$response = $controller->evaluate('dossiq', 'Zaak', 'zaak-forbidden');

		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		self::assertSame([], $this->saved);
	}//end testAReadTheCallerMayNotMakeIsNoSuchObject()

	/**
	 * The subject must be named in full.
	 *
	 * @return void
	 */
	public function testTheSubjectMustBeNamed(): void {
		$controller = $this->controller([]);

		self::assertSame(Http::STATUS_BAD_REQUEST, $controller->evaluate('dossiq', 'Zaak', '')->getStatus());
		self::assertSame(Http::STATUS_BAD_REQUEST, $controller->evaluate('', 'Zaak', 'zaak-7')->getStatus());
	}//end testTheSubjectMustBeNamed()

	/**
	 * A failed raise answers 409 with a plain sentence, not the exception text.
	 *
	 * @return void
	 */
	public function testAFailedRaiseIsAConflictWithoutTheInternals(): void {
		$this->saveFails = true;
		$controller      = $this->controller(
			[
				'Zaak' => [['id' => 'zaak-7', 'caseType' => 'bouwvergunning']],
				'FeeSchedule' => [$this->schedule()],
			]
		);

		$response = $controller->evaluate('dossiq', 'Zaak', 'zaak-7');

		self::assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		self::assertStringNotContainsString('database', (string)$response->getData()['error']);
	}//end testAFailedRaiseIsAConflictWithoutTheInternals()
}//end class
