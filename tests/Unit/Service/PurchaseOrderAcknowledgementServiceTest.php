<?php

/**
 * Purchase Order Acknowledgement Service Test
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
 * @spec openspec/changes/portal-supplier-po-acknowledgement/specs/portal-supplier-po-acknowledgement/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Shillinq\Kernel\Contracts\PurchaseOrderAcknowledgementServiceInterface as Outcome;
use OCA\Shillinq\Service\PurchaseOrderAcknowledgementService;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * An object service double that answers purchase orders by id.
 */
final class PurchaseOrderObjectServiceFake {

	/**
	 * The orders by id.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	public array $orders = [];

	public function setRegister(string $register): static {
		return $this;
	}//end setRegister()

	public function setSchema(string $schema): static {
		return $this;
	}//end setSchema()

	public function find(int|string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): array {
		return ($this->orders[(string)$id] ?? throw new DoesNotExistException('not found'));
	}//end find()
}//end class

/**
 * A transition engine double that records each system transition.
 */
final class PurchaseOrderTransitionEngineFake {

	/**
	 * The transitions made: [objectId, action, app, data].
	 *
	 * @var array<int, array{0: string, 1: string, 2: string, 3: array<string, mixed>}>
	 */
	public array $made = [];

	/**
	 * Whether the engine refuses.
	 *
	 * @var bool
	 */
	public bool $refuses = false;

	public function transitionAsSystem(string $objectId, string $action, string $app, array $data = []): object {
		if ($this->refuses === true) {
			throw new RuntimeException('Transition refused');
		}

		$this->made[] = [$objectId, $action, $app, $data];
		return new \stdClass();
	}//end transitionAsSystem()
}//end class

/**
 * The three scenarios of portal-supplier-po-acknowledgement at the service.
 *
 * @spec openspec/changes/portal-supplier-po-acknowledgement/specs/portal-supplier-po-acknowledgement/spec.md
 */
final class PurchaseOrderAcknowledgementServiceTest extends TestCase {
	private const SUPPLIER = '20000000-0000-4000-8000-000000000002';
	private const OTHER = '20000000-0000-4000-8000-00000000dead';
	private const ORDER = '40000000-0000-4000-8000-000000000004';
	private const FOREIGN = '40000000-0000-4000-8000-00000000beef';
	private const DONE = '40000000-0000-4000-8000-0000000000aa';
	private const DRAFT = '40000000-0000-4000-8000-0000000000bb';

	private PurchaseOrderObjectServiceFake $os;

	private PurchaseOrderTransitionEngineFake $engine;

	protected function setUp(): void {
		parent::setUp();

		$this->os     = new PurchaseOrderObjectServiceFake();
		$this->engine = new PurchaseOrderTransitionEngineFake();
		$this->os->orders = [
			self::ORDER => ['supplierId' => self::SUPPLIER, 'statusCode' => 'sent'],
			self::FOREIGN => ['supplierId' => self::OTHER, 'statusCode' => 'sent'],
			self::DONE => ['supplierId' => self::SUPPLIER, 'statusCode' => 'sent', 'acknowledgedAt' => '2026-12-01T10:00:00+00:00'],
			self::DRAFT => ['supplierId' => self::SUPPLIER, 'statusCode' => 'approved'],
		];
	}//end setUp()

	private function service(): PurchaseOrderAcknowledgementService {
		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id): object => str_contains($id, 'TransitionEngine') === true ? $this->engine : $this->os
		);

		return new PurchaseOrderAcknowledgementService(container: $container, logger: new NullLogger());
	}//end service()

	/**
	 * The claims of a signed-in supplier.
	 *
	 * @param string $supplierId The supplier claim.
	 *
	 * @return array<string, mixed> The claims.
	 */
	private static function claims(string $supplierId = self::SUPPLIER): array {
		return ['audience' => 'supplier', 'sub' => 's-1', 'shillinq' => ['supplierId' => $supplierId]];
	}//end claims()

	public function testTheSupplierAcknowledgesItsIssuedOrder(): void {
		$this->assertSame(Outcome::ACKNOWLEDGED, $this->service()->acknowledge(claims: self::claims(), orderId: self::ORDER));
		$this->assertSame(
			[[self::ORDER, 'acknowledge', 'shillinq', ['acknowledgedBySupplierId' => self::SUPPLIER]]],
			$this->engine->made
		);
	}//end testTheSupplierAcknowledgesItsIssuedOrder()

	public function testAnOrderOfAnotherSupplierIsForbiddenAndNothingChanges(): void {
		$this->assertSame(Outcome::FORBIDDEN, $this->service()->acknowledge(claims: self::claims(), orderId: self::FOREIGN));
		$this->assertSame(Outcome::FORBIDDEN, $this->service()->acknowledge(claims: self::claims(supplierId: self::OTHER), orderId: self::ORDER));
		$this->assertSame(Outcome::FORBIDDEN, $this->service()->acknowledge(claims: self::claims(), orderId: '40000000-0000-4000-8000-0000000000ff'));
		$this->assertSame([], $this->engine->made);
	}//end testAnOrderOfAnotherSupplierIsForbiddenAndNothingChanges()

	public function testASubjectThatIsNotASupplierOrCarriesNoSupplierIsForbidden(): void {
		$customer = ['audience' => 'customer', 'shillinq' => ['supplierId' => self::SUPPLIER]];
		$noClaim  = ['audience' => 'supplier', 'shillinq' => []];

		$this->assertSame(Outcome::FORBIDDEN, $this->service()->acknowledge(claims: $customer, orderId: self::ORDER));
		$this->assertSame(Outcome::FORBIDDEN, $this->service()->acknowledge(claims: $noClaim, orderId: self::ORDER));
		$this->assertSame(Outcome::FORBIDDEN, $this->service()->acknowledge(claims: self::claims(), orderId: 'not-an-id'));
		$this->assertSame([], $this->engine->made);
	}//end testASubjectThatIsNotASupplierOrCarriesNoSupplierIsForbidden()

	public function testAnOrderThatIsNotIssuedOrAlreadyAcknowledgedIsRefused(): void {
		$this->assertSame(Outcome::NOT_ACKNOWLEDGEABLE, $this->service()->acknowledge(claims: self::claims(), orderId: self::DONE));
		$this->assertSame(Outcome::NOT_ACKNOWLEDGEABLE, $this->service()->acknowledge(claims: self::claims(), orderId: self::DRAFT));
		$this->assertSame([], $this->engine->made);
	}//end testAnOrderThatIsNotIssuedOrAlreadyAcknowledgedIsRefused()

	public function testARefusedTransitionIsADownstreamError(): void {
		$this->engine->refuses = true;

		$this->assertSame(Outcome::DOWNSTREAM_ERROR, $this->service()->acknowledge(claims: self::claims(), orderId: self::ORDER));
	}//end testARefusedTransitionIsADownstreamError()

	public function testTheSupplierComesFromTheNamespacedClaimElseTheFlatOne(): void {
		$this->assertSame(self::SUPPLIER, PurchaseOrderAcknowledgementService::supplierId(claims: self::claims()));
		$this->assertSame(self::SUPPLIER, PurchaseOrderAcknowledgementService::supplierId(claims: ['supplierId' => ' '.self::SUPPLIER.' ']));
		$this->assertSame('', PurchaseOrderAcknowledgementService::supplierId(claims: ['shillinq' => ['supplierId' => 7]]));
	}//end testTheSupplierComesFromTheNamespacedClaimElseTheFlatOne()
}//end class
