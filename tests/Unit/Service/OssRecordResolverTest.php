<?php

/**
 * Unit tests for OssRecordResolver.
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
 * @spec openspec/specs/revive-gl-tax-capabilities/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\OssRecordResolver;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The OSS return/payment link lookups and the payment save.
 *
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\Service\OssRecordResolver::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectRows::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
final class OssRecordResolverTest extends TestCase {

	/**
	 * Mock ObjectService.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objectService;

	/**
	 * Mock logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The resolver under test.
	 *
	 * @var OssRecordResolver
	 */
	private OssRecordResolver $resolver;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');
		$this->objectService = $this->createMock(ObjectServiceInterface::class);
		$this->objectService->method('setRegister')->willReturnSelf();
		$this->objectService->method('setSchema')->willReturnSelf();
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->resolver = new OssRecordResolver($appConfig, $this->logger, $this->objectService);

	}//end setUp()

	/**
	 * Records without a link id resolve to null without querying the store.
	 *
	 * @return void
	 */
	public function testMissingLinkIdsResolveToNullWithoutAQuery(): void {
		$this->objectService->expects(self::never())->method('findAll');

		self::assertNull($this->resolver->findReturnForPayment(['ossReturnId' => '  ']));
		self::assertNull($this->resolver->findPaymentForReturn(['@self' => []]));

	}//end testMissingLinkIdsResolveToNullWithoutAQuery()

	/**
	 * The payment of a return is looked up by the return's @self id; non-array rows are skipped.
	 *
	 * @return void
	 */
	public function testPaymentIsFoundByTheReturnsSelfId(): void {
		$this->objectService->expects(self::once())->method('findAll')
			->with(['filters' => ['ossReturnId' => 'ret-1']])
			->willReturn([['id' => 'pay-1', 'ossReturnId' => 'ret-1']]);

		self::assertSame(['id' => 'pay-1', 'ossReturnId' => 'ret-1'], $this->resolver->findPaymentForReturn(['@self' => ['id' => 'ret-1']]));

	}//end testPaymentIsFoundByTheReturnsSelfId()

	/**
	 * A failing store query is logged and resolves to null.
	 *
	 * @return void
	 */
	public function testAStoreFailureIsLoggedAndResolvesToNull(): void {
		$this->objectService->method('findAll')->willThrowException(new \RuntimeException('db down'));
		$this->logger->expects(self::once())->method('error')
			->with('OssRecordResolver: failed to query OpenRegister', ['schema' => 'OssReturn', 'exception' => 'db down']);

		self::assertNull($this->resolver->findReturnForPayment(['ossReturnId' => 'ret-1']));

	}//end testAStoreFailureIsLoggedAndResolvesToNull()

	/**
	 * savePayment() falls back to getObject() when jsonSerialize() is not an array.
	 *
	 * @return void
	 */
	public function testSavePaymentFallsBackToGetObject(): void {
		$entity = $this->createStub(ObjectEntityInterface::class);
		$entity->method('jsonSerialize')->willReturn('opaque');
		$entity->method('getObject')->willReturn(['id' => 'pay-9']);
		$this->objectService->expects(self::once())->method('saveObject')
			->with(['amount' => 10])
			->willReturn($entity);

		self::assertSame(['id' => 'pay-9'], $this->resolver->savePayment(['amount' => 10]));

	}//end testSavePaymentFallsBackToGetObject()
}//end class
