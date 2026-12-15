<?php

/**
 * Unit tests for PortalJourneyPaymentStepController (leges-at-intake 2.2).
 *
 * Portaliq forwards a portal journey's payment step with a signed assertion
 * and no Nextcloud user. Pins: 401 without a valid assertion, 403 for another
 * audience, 404 for a subject the step does not price or that is not the
 * resident's own, and that a priced case raises its leges request with RBAC
 * and multitenancy off (the assertion is the credential).
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-07-leges-at-intake/tasks.md#task-2.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Controller\PortalJourneyPaymentStepController;
use OCA\Shillinq\Portal\PortalAssertionVerifier;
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
 * Tests for PortalJourneyPaymentStepController.
 *
 * @spec openspec/changes/archive/2026-12-07-leges-at-intake/tasks.md#task-2.2
 */
final class PortalJourneyPaymentStepControllerTest extends TestCase {
	/**
	 * Signing secret shared by mint and verifier.
	 */
	private const SECRET = 'shillinq-test-secret-01234567890';

	/**
	 * The resident's portal subject.
	 */
	private const SUBJECT = '00000000-0000-0000-0000-0000000000aa';

	/**
	 * Saved objects.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $saved = [];

	/**
	 * Every OpenRegister call as [method, _rbac, _multitenancy].
	 *
	 * @var array<int, array{0: string, 1: bool, 2: bool}>
	 */
	private array $calls = [];

	/**
	 * The controller over stored rows, with the request's header and row id.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $stored The rows per schema.
	 * @param string $header The X-Portal-Subject header.
	 * @param mixed  $objectId The forwarded row id.
	 *
	 * @return PortalJourneyPaymentStepController
	 */
	private function controller(array $stored, string $header, mixed $objectId): PortalJourneyPaymentStepController {
		$saved = &$this->saved;
		$calls = &$this->calls;
		$double = new class($stored, $saved, $calls) {
			private string $schema = '';

			public function __construct(
				private array $stored,
				private array &$saved,
				private array &$calls,
			) {
			}

			public function setRegister(string $register): static {
				return $this;
			}

			public function setSchema(string $schema): static {
				$this->schema = $schema;
				return $this;
			}

			public function findAll(array $params = [], bool $_rbac = true, bool $_multitenancy = true): array {
				$this->calls[] = ['findAll', $_rbac, $_multitenancy];
				return ($this->stored[$this->schema] ?? []);
			}

			public function find(int|string $id, mixed $options = null, bool $_rbac = true, bool $_multitenancy = true): ?array {
				$this->calls[] = ['find', $_rbac, $_multitenancy];
				if (isset($this->stored['__findThrows']) === true) {
					throw new \RuntimeException('store down');
				}

				foreach (($this->stored[$this->schema] ?? []) as $row) {
					if ((string)($row['id'] ?? '') === (string)$id) {
						return $row;
					}
				}

				return null;
			}

			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
				$this->calls[] = ['saveObject', $_rbac, $_multitenancy];
				if (isset($this->stored['__saveThrows']) === true) {
					throw new \RuntimeException('save refused');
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

		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->willReturn($header);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($key === 'objectId' ? $objectId : $default)
		);

		return new PortalJourneyPaymentStepController(
			request: $request,
			verifier: new PortalAssertionVerifier(secretOverride: self::SECRET),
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
	 * An assertion minted the way portaliq mints one.
	 *
	 * @param array<string, mixed> $overrides Claim overrides.
	 *
	 * @return string
	 */
	private function assertion(array $overrides = []): string {
		$iat    = time();
		$claims = array_merge(
			[
				'sub' => self::SUBJECT,
				'audience' => 'citizen',
				'organisation' => '22222222-2222-2222-2222-222222222222',
				'trust' => 'low',
				'jti' => 'sessionjti0000000000000000000000',
				'use' => 'assertion',
				'iat' => $iat,
				'exp' => ($iat + 60),
				'iss' => 'portaliq',
			],
			$overrides
		);

		$b64   = static fn (string $bytes): string => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
		$hPart = $b64((string)json_encode(['alg' => 'HS256', 'typ' => 'JWT'], JSON_UNESCAPED_SLASHES));
		$cPart = $b64((string)json_encode($claims, JSON_UNESCAPED_SLASHES));

		return $hPart . '.' . $cPart . '.' . $b64(hash_hmac('sha256', $hPart . '.' . $cPart, self::SECRET, true));
	}//end assertion()

	/**
	 * The stored rows: the resident's case, another resident's case and the schedule.
	 *
	 * @param array<string, mixed> $schedule Schedule overrides.
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	private function rows(array $schedule = []): array {
		return [
			'case' => [
				['id' => 'case-own', 'caseType' => 'bouwvergunning', 'portalSubject' => self::SUBJECT],
				['id' => 'case-other', 'caseType' => 'bouwvergunning', 'portalSubject' => 'someone-else'],
				['id' => 'case-free', 'caseType' => 'melding', 'portalSubject' => self::SUBJECT],
			],
			'FeeSchedule' => [
				array_merge(
					[
						'id' => 'fs-1',
						'targetApp' => 'dossiq',
						'register' => 'dossiq',
						'schema' => 'case',
						'typeProperty' => 'caseType',
						'typeValue' => 'bouwvergunning',
						'amount' => 245.0,
						'currency' => 'EUR',
						'payAtIntake' => 'required',
						'legalBasis' => ['regulation' => 'Legesverordening 2026', 'article' => '2.3.1', 'effectiveDate' => '2026-01-01'],
						'validFrom' => '2026-01-01',
						'intakeChannel' => '',
					],
					$schedule
				),
			],
		];
	}//end rows()

	/**
	 * The resident's own priced case raises its request without a user: blocked with the request.
	 *
	 * @return void
	 */
	public function testTheResidentsOwnCaseRaisesTheLegesRequestWithoutAUser(): void {
		$response = $this->controller($this->rows(), $this->assertion(), 'case-own')->evaluate('dossiq', 'case');
		$data     = $response->getData();

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame('blocked', $data['outcome']);
		self::assertSame('pr-new', $data['requestId']);
		self::assertSame(245.0, $data['request']['amount']);
		self::assertSame('required', $data['payAtIntake']);
		self::assertCount(1, $this->saved);
		self::assertSame('portal', $this->saved[0]['intakeChannel'] ?? 'portal');
		// Every OpenRegister call ran with RBAC and multitenancy off.
		self::assertNotSame([], $this->calls);
		foreach ($this->calls as [$method, $rbac, $multitenancy]) {
			self::assertFalse($rbac, $method);
			self::assertFalse($multitenancy, $method);
		}
	}//end testTheResidentsOwnCaseRaisesTheLegesRequestWithoutAUser()

	/**
	 * A business may ask too; a type without a fee answers noFee and writes nothing.
	 *
	 * @return void
	 */
	public function testABusinessCaseWithoutAFeeAnswersNoFee(): void {
		$response = $this->controller($this->rows(), $this->assertion(['audience' => 'business']), 'case-free')->evaluate('dossiq', 'case');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame('noFee', $response->getData()['outcome']);
		self::assertSame([], $this->saved);
	}//end testABusinessCaseWithoutAFeeAnswersNoFee()

	/**
	 * Without a valid assertion: 401 before any read.
	 *
	 * @return void
	 */
	public function testWithoutAValidAssertionIs401BeforeAnyRead(): void {
		foreach (['', 'not.a.jwt', $this->assertion(['exp' => (time() - 10)])] as $header) {
			$this->calls = [];
			$response    = $this->controller($this->rows(), $header, 'case-own')->evaluate('dossiq', 'case');
			self::assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
			self::assertSame([], $this->calls);
		}

		self::assertSame([], $this->saved);
	}//end testWithoutAValidAssertionIs401BeforeAnyRead()

	/**
	 * Another audience (a customer, a supplier): 403 before any read.
	 *
	 * @return void
	 */
	public function testAnotherAudienceIs403BeforeAnyRead(): void {
		foreach (['customer', 'supplier', 'client'] as $audience) {
			$response = $this->controller($this->rows(), $this->assertion(['audience' => $audience]), 'case-own')->evaluate('dossiq', 'case');
			self::assertSame(Http::STATUS_FORBIDDEN, $response->getStatus(), $audience);
		}

		self::assertSame([], $this->calls);
		self::assertSame([], $this->saved);
	}//end testAnotherAudienceIs403BeforeAnyRead()

	/**
	 * Another resident's case, a missing case, a missing row id or a subject
	 * the step does not price: 404, nothing raised.
	 *
	 * @return void
	 */
	public function testASubjectThatIsNotTheResidentsOwnIs404(): void {
		$cases = [
			['dossiq', 'case', 'case-other'],
			['dossiq', 'case', 'case-missing'],
			['dossiq', 'case', ''],
			['shillinq', 'ARInvoice', 'case-own'],
			['dossiq', 'caseType', 'case-own'],
		];
		foreach ($cases as [$register, $schema, $objectId]) {
			$response = $this->controller($this->rows(), $this->assertion(), $objectId)->evaluate($register, $schema);
			self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus(), $register . '/' . $schema . '/' . $objectId);
		}

		self::assertSame([], $this->saved);
	}//end testASubjectThatIsNotTheResidentsOwnIs404()

	/**
	 * Read across organisations, a schedule of another organisation does not
	 * price the case.
	 *
	 * @return void
	 */
	public function testAScheduleOfAnotherOrganisationDoesNotPriceTheCase(): void {
		$rows = $this->rows(['@self' => ['organisation' => 'org-b']]);
		$rows['case'][0]['@self'] = ['organisation' => 'org-a'];

		$data = $this->controller($rows, $this->assertion(), 'case-own')->evaluate('dossiq', 'case')->getData();

		self::assertSame('noFee', $data['outcome']);
		self::assertSame([], $this->saved);
	}//end testAScheduleOfAnotherOrganisationDoesNotPriceTheCase()

	/**
	 * A failing store read is a 404, a non-string row id is a 404 without a
	 * read, and a failing save while raising the fee is a 409.
	 *
	 * @return void
	 */
	public function testStoreFailuresAndANonStringRowIdAreRefused(): void {
		$rows = $this->rows();
		$rows['__findThrows'] = true;
		$response = $this->controller($rows, $this->assertion(), 'case-own')->evaluate('dossiq', 'case');
		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());

		$this->calls = [];
		$response = $this->controller($this->rows(), $this->assertion(), ['case-own'])->evaluate('dossiq', 'case');
		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		self::assertSame([], $this->calls);

		$rows = $this->rows();
		$rows['__saveThrows'] = true;
		$response = $this->controller($rows, $this->assertion(), 'case-own')->evaluate('dossiq', 'case');
		self::assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		self::assertSame(['error' => 'The fee could not be raised. Try again later.'], $response->getData());
		self::assertSame([], $this->saved);
	}//end testStoreFailuresAndANonStringRowIdAreRefused()
}//end class
