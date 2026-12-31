<?php

/**
 * Edge-case tests for ViesService: malformed VAT-IDs, unparseable bodies and
 * a failing store.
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
 * @spec openspec/specs/bookkeeping-icp-opgaaf/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\ViesService;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Pins the ViesService paths that never reach VIES or never reach the store.
 */
#[CoversClass(\OCA\Shillinq\Service\ViesService::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
// phpcs:disable CustomSniffs.Functions.NamedParameters
final class ViesServiceEdgeTest extends TestCase {

	/**
	 * HTTP client factory mock.
	 *
	 * @var IClientService&MockObject
	 */
	private IClientService&MockObject $clients;

	/**
	 * Logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The stub store.
	 *
	 * @var object
	 */
	private object $store;

	/**
	 * Build the service over a stub store.
	 *
	 * @param bool $failSave Whether saves throw.
	 *
	 * @return ViesService
	 */
	private function service(bool $failSave = false): ViesService {
		$this->store = new class($failSave) {

			/**
			 * Saved rows.
			 *
			 * @var array<int,array<string,mixed>>
			 */
			public array $saved = [];

			/**
			 * Constructor.
			 *
			 * @param bool $failSave Whether saves throw.
			 */
			public function __construct(private bool $failSave) {
			}//end __construct()

			/**
			 * Set register.
			 *
			 * @param string $register Register.
			 *
			 * @return static
			 */
			public function setRegister(string $register): static {
				return $this;
			}//end setRegister()

			/**
			 * Set schema.
			 *
			 * @param string $schema Schema.
			 *
			 * @return static
			 */
			public function setSchema(string $schema): static {
				return $this;
			}//end setSchema()

			/**
			 * Save a row.
			 *
			 * @param array<string,mixed> $object Row.
			 *
			 * @return array<string,mixed>
			 */
			public function saveObject(array $object): array {
				if ($this->failSave === true) {
					throw new \RuntimeException('register offline');
				}

				$this->saved[] = $object;
				return $object;
			}//end saveObject()
		};

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');
		$this->clients = $this->createMock(IClientService::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		return new ViesService(
			appConfig: $appConfig,
			clientService: $this->clients,
			logger: $this->logger,
			objectService: new DuckObjectServiceAdapter($this->store),
		);

	}//end service()

	/**
	 * A malformed VAT-ID is recorded invalid without calling VIES.
	 *
	 * @return void
	 */
	public function testMalformedVatIdIsInvalidWithoutLookup(): void {
		$service = $this->service();
		$this->clients->expects(self::never())->method('newClient');

		$result = $service->validate('adm-1', ' x-1 ', '2026-06-01T10:00:00+00:00');

		self::assertSame(
			[
				'vatId' => 'X1',
				'valid' => false,
				'outage' => false,
				'requestId' => '',
				'validationTimestamp' => '2026-06-01T10:00:00+00:00',
				'validUntil' => '2026-06-01T10:00:00+00:00',
				'name' => '',
				'address' => '',
				'saved' => true,
				'reusedPrior' => false,
			],
			$result
		);
		self::assertCount(1, $this->store->saved);
		self::assertSame('X1', $this->store->saved[0]['vatId']);
		self::assertSame('adm-1', $this->store->saved[0]['administrationId']);

	}//end testMalformedVatIdIsInvalidWithoutLookup()

	/**
	 * A failing save is logged and reported as not saved.
	 *
	 * @return void
	 */
	public function testFailedSaveIsReportedNotSaved(): void {
		$service = $this->service(true);
		$this->logger->expects(self::once())->method('error')->with(
			'ViesService: failed to persist ViesValidation record',
			['administrationId' => 'adm-1', 'exception' => 'register offline']
		);

		$result = $service->validate('adm-1', '1', '2026-06-01T10:00:00+00:00');

		self::assertFalse($result['saved']);
		self::assertFalse($result['valid']);

	}//end testFailedSaveIsReportedNotSaved()

	/**
	 * A body that is not a JSON object is an outage.
	 *
	 * @return void
	 */
	public function testNonJsonBodyIsAnOutage(): void {
		$result = $this->service()->parseViesResponse('<html>busy</html>', 'DE123456789', '2026-06-01T10:00:00+00:00');

		self::assertTrue($result['outage']);
		self::assertFalse($result['valid']);
		self::assertSame('DE123456789', $result['vatId']);

	}//end testNonJsonBodyIsAnOutage()

	/**
	 * An error blob that cannot be re-encoded is ignored, so the body's own
	 * validity answer stands.
	 *
	 * @return void
	 */
	public function testUnencodableErrorBlobIsIgnored(): void {
		$result = $this->service()->parseViesResponse(
			'{"error": 1e999, "valid": true, "requestIdentifier": "R-1", "name": "ACME GmbH"}',
			'DE123456789',
			'2026-06-01T10:00:00+00:00'
		);

		self::assertFalse($result['outage']);
		self::assertTrue($result['valid']);
		self::assertSame('R-1', $result['requestId']);
		self::assertSame('ACME GmbH', $result['name']);

	}//end testUnencodableErrorBlobIsIgnored()
}//end class
