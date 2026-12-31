<?php

/**
 * Unit tests for OssReturnGuard.
 *
 * The `OssReturn.submit` tag `OCA\Shillinq\Service\OssReturnFormatter::canFinalize`
 * was never registered, so submitting a return answered HTTP 500. These tests
 * prove the adapter resolves the return's registration and is fail-closed.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Guard
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-btw-oss-eu/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Guard;

use OCA\Shillinq\Guard\OssReturnGuard;
use OCA\Shillinq\Service\OssRecordResolver;
use OCA\Shillinq\Service\OssReturnFormatter;
use OCA\Shillinq\Tests\Unit\Service\InMemoryObjectService;
use OCA\Shillinq\Tests\Unit\Service\Support\DuckObjectServiceAdapter;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

require_once __DIR__ . '/../Service/InMemoryObjectService.php';

/**
 * Tests the `OssReturn.submit` precondition.
 *
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\Guard\OssReturnGuard::class)]
#[CoversMethod(\OCA\Shillinq\Service\OssRecordResolver::class, 'findRegistrationForReturn')]
#[UsesClass(\OCA\Shillinq\Service\OssRecordResolver::class)]
#[UsesClass(\OCA\Shillinq\Service\OssReturnFormatter::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectRows::class)]
class OssReturnGuardTest extends TestCase {

	/**
	 * The in-memory ObjectService backing the resolver.
	 *
	 * @var InMemoryObjectService
	 */
	private InMemoryObjectService $objects;

	/**
	 * The guard under test.
	 *
	 * @var OssReturnGuard
	 */
	private OssReturnGuard $guard;

	/**
	 * Set up the guard over the real formatter.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->objects = new InMemoryObjectService();

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');

		$this->guard = new OssReturnGuard(
			resolver: new OssRecordResolver(
				appConfig: $appConfig,
				logger: $this->createMock(LoggerInterface::class),
				objectService: new DuckObjectServiceAdapter($this->objects),
			),
			formatter: new OssReturnFormatter(),
		);

	}//end setUp()

	/**
	 * Seed a registration and return a draft that belongs to it.
	 *
	 * @param string $status The registration status.
	 *
	 * @return array<string,mixed> The OssReturn payload.
	 */
	private function seed(string $status): array {
		$this->objects->seed('OssRegistration', [
			['id' => 'reg-1', 'registrationStatus' => $status, 'ossIdentifier' => 'NL-OSS-1'],
		]);

		return ['id' => 'ret-1', 'registrationId' => 'reg-1', 'periodYear' => 2026, 'periodQuarter' => 'Q1'];

	}//end seed()

	/**
	 * An active registration permits finalisation.
	 *
	 * @return void
	 */
	public function testActiveRegistrationAllowsFinalisation(): void {
		self::assertTrue($this->guard->canFinalize(ossReturn: $this->seed(status: 'active')));

	}//end testActiveRegistrationAllowsFinalisation()

	/**
	 * A deregistered registration refuses finalisation.
	 *
	 * @return void
	 */
	public function testDeregisteredRegistrationRefusesFinalisation(): void {
		self::assertFalse($this->guard->canFinalize(ossReturn: $this->seed(status: 'deregistered')));

	}//end testDeregisteredRegistrationRefusesFinalisation()

	/**
	 * A registration that cannot be read refuses finalisation (fail-closed).
	 *
	 * @return void
	 */
	public function testUnreadableRegistrationRefusesFinalisation(): void {
		$ossReturn = ['id' => 'ret-2', 'registrationId' => 'missing', 'periodYear' => 2026, 'periodQuarter' => 'Q1'];

		self::assertFalse($this->guard->canFinalize(ossReturn: $ossReturn));
		self::assertFalse($this->guard->canFinalize(ossReturn: ['id' => 'ret-3']));

	}//end testUnreadableRegistrationRefusesFinalisation()
}//end class
