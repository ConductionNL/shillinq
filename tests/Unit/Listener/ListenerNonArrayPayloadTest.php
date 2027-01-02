<?php

/**
 * The listeners skip an entity whose payload is not an array, and their
 * remaining early returns.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Listener;

require_once __DIR__ . '/../Shadow/AppFunctionShadows.php';

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Service\Lifecycle\TransitionActor;
use OCA\OpenRegister\Service\Lifecycle\TransitionMove;
use OCA\Shillinq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Shillinq\Listener\ACMReportSignTransitionListener;
use OCA\Shillinq\Listener\AnnualReportSignoffRequestListener;
use OCA\Shillinq\Listener\BookingCreatedTimelinePublishListener;
use OCA\Shillinq\Listener\CommitmentMaterialisationListener;
use OCA\Shillinq\Listener\CommitmentTransitionListener;
use OCA\Shillinq\Listener\DeliveryDispatchListener;
use OCA\Shillinq\Listener\FixedAssetDisposalListener;
use OCA\Shillinq\Listener\IntercompanyLinkListener;
use OCA\Shillinq\Listener\InvoiceCommitmentListener;
use OCA\Shillinq\Listener\LeaseActivationListener;
use OCA\Shillinq\Listener\OrderFulfilmentTransitionListener;
use OCA\Shillinq\Listener\OssPaymentReconciliationListener;
use OCA\Shillinq\Listener\PaymentBlockLockListener;
use OCA\Shillinq\Listener\PeppolInboundUblInvoiceListener;
use OCA\Shillinq\Listener\ReconciliationMatchSettlementListener;
use OCA\Shillinq\Listener\SigningConcludedListener;
use OCA\Shillinq\Listener\SignoffDecisionConcludedListener;
use OCA\Shillinq\Listener\StockMoveTransitionedListener;
use OCA\Shillinq\Listener\TenderNedAwardDetectedListener;
use OCA\Shillinq\Listener\WebshopOrderListener;
use OCA\Shillinq\PaymentRun\PaymentRunLockListener;
use OCA\Shillinq\Tests\Unit\Repair\Support\FunctionShadow;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionMethod;

/**
 * An entity payload that is not an array (OpenRegister types it `array`, so
 * this is injected through the is_array() shadow) is skipped before any
 * service is touched: the listener's other dependencies are left
 * uninitialised, so reaching one would throw.
 *
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\Listener\ACMReportSignTransitionListener::class)]
#[CoversClass(\OCA\Shillinq\Listener\AnnualReportSignoffRequestListener::class)]
#[CoversClass(\OCA\Shillinq\Listener\BookingCreatedTimelinePublishListener::class)]
#[CoversClass(\OCA\Shillinq\Listener\CommitmentMaterialisationListener::class)]
#[CoversClass(\OCA\Shillinq\Listener\CommitmentTransitionListener::class)]
#[CoversClass(\OCA\Shillinq\Listener\DeliveryDispatchListener::class)]
#[CoversClass(\OCA\Shillinq\Listener\FixedAssetDisposalListener::class)]
#[CoversClass(\OCA\Shillinq\Listener\IntercompanyLinkListener::class)]
#[CoversClass(\OCA\Shillinq\Listener\InvoiceCommitmentListener::class)]
#[CoversClass(\OCA\Shillinq\Listener\LeaseActivationListener::class)]
#[CoversClass(\OCA\Shillinq\Listener\OrderFulfilmentTransitionListener::class)]
#[CoversClass(\OCA\Shillinq\Listener\OssPaymentReconciliationListener::class)]
#[CoversClass(\OCA\Shillinq\Listener\PaymentBlockLockListener::class)]
#[CoversClass(\OCA\Shillinq\Listener\PeppolInboundUblInvoiceListener::class)]
#[CoversClass(\OCA\Shillinq\Listener\ReconciliationMatchSettlementListener::class)]
#[CoversClass(\OCA\Shillinq\Listener\SigningConcludedListener::class)]
#[CoversClass(\OCA\Shillinq\Listener\SignoffDecisionConcludedListener::class)]
#[CoversClass(\OCA\Shillinq\Listener\StockMoveTransitionedListener::class)]
#[CoversClass(\OCA\Shillinq\Listener\TenderNedAwardDetectedListener::class)]
#[CoversClass(\OCA\Shillinq\Listener\WebshopOrderListener::class)]
#[CoversClass(\OCA\Shillinq\PaymentRun\PaymentRunLockListener::class)]
#[UsesClass(\OCA\Shillinq\Listener\BookingTimelineFields::class)]
#[UsesClass(\OCA\Shillinq\Listener\ConcludedOutcomeConsequence::class)]
#[UsesClass(\OCA\Shillinq\Support\FleetAppId::class)]
final class ListenerNonArrayPayloadTest extends TestCase {

	/**
	 * The payload the is_array() shadow reports as not an array.
	 */
	private const SENTINEL = ['__not_an_array' => true];

	/**
	 * Report the sentinel payload as not an array.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		FunctionShadow::set('is_array', static fn (mixed $value): bool => $value === self::SENTINEL ? false : \is_array($value));

	}//end setUp()

	/**
	 * Drop the overrides.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();

	}//end tearDown()

	/**
	 * A listener built without its constructor, with the given properties set.
	 *
	 * @param class-string        $class      The listener.
	 * @param array<string,mixed> $properties Property values by name.
	 *
	 * @return object The listener.
	 */
	private static function listener(string $class, array $properties = []): object {
		$listener = (new ReflectionClass($class))->newInstanceWithoutConstructor();
		$set = function (array $properties): void {
			foreach ($properties as $name => $value) {
				$this->$name = $value;
			}
		};
		\Closure::bind($set, $listener, $class)($properties);

		return $listener;
	}//end listener()

	/**
	 * Call a private method.
	 *
	 * @param object $listener The listener.
	 * @param string $method   The method.
	 * @param mixed  ...$args  The arguments.
	 *
	 * @return mixed What it returns.
	 */
	private static function invoke(object $listener, string $method, mixed ...$args): mixed {
		return (new ReflectionMethod($listener, $method))->invoke($listener, ...$args);
	}//end invoke()

	/**
	 * A schema resolver that answers the slug (and matches) exactly once.
	 *
	 * @param string $slug The slug.
	 *
	 * @return ListenerSchemaResolverInterface The resolver.
	 */
	private function resolver(string $slug): ListenerSchemaResolverInterface {
		$resolver = $this->createMock(ListenerSchemaResolverInterface::class);
		$resolver->expects(self::once())->method('schemaSlug')->willReturn($slug);

		return $resolver;
	}//end resolver()

	/**
	 * The sentinel-payload entity.
	 *
	 * @return ObjectEntity The entity.
	 */
	private static function entity(): ObjectEntity {
		return (new ObjectEntity())->setObject(self::SENTINEL)->setSchema('schema-id');
	}//end entity()

	/**
	 * A transition of the sentinel entity.
	 *
	 * @param string $action The transition action.
	 * @param string $to     The target state.
	 * @param string $schema The schema slug.
	 *
	 * @return ObjectTransitionedEvent The event.
	 */
	private static function transitioned(string $action, string $to, string $schema): ObjectTransitionedEvent {
		return new ObjectTransitionedEvent(
			object: self::entity(),
			move: new TransitionMove(action: $action, from: 'draft', to: $to),
			scope: new RegisterSchemaRef(register: 'shillinq', schema: $schema),
			actor: new TransitionActor(userId: 'u'),
		);
	}//end transitioned()

	/**
	 * The private readers that answer null for a non-array payload.
	 *
	 * @return void
	 */
	public function testReadersAnswerNullForANonArrayPayload(): void {
		$created = new ObjectCreatedEvent(self::entity());

		self::assertNull(self::invoke(self::listener(TenderNedAwardDetectedListener::class, ['schemaResolver' => $this->resolver('TenderNedProcurement')]), 'tenderPayload', self::entity()));
		self::assertNull(self::invoke(self::listener(ACMReportSignTransitionListener::class, ['schemaResolver' => $this->resolver('AcmReport')]), 'signedReport', self::transitioned('requestSignature', 'signed', 'AcmReport')));
		self::assertNull(self::invoke(self::listener(AnnualReportSignoffRequestListener::class), 'opgemaaktReport', self::transitioned('opmaken', 'opgemaakt', 'AnnualReport')));
		self::assertNull(self::invoke(self::listener(BookingCreatedTimelinePublishListener::class, ['schemaResolver' => $this->resolver('appointment')]), 'createdAppointment', $created));
		self::assertNull(self::invoke(self::listener(CommitmentTransitionListener::class, ['schemaResolver' => $this->resolver('commitment')]), 'extractActivatedCommitment', $created));
		self::assertNull(self::invoke(self::listener(FixedAssetDisposalListener::class), 'retiredAsset', self::transitioned('retire', 'retired', 'fixedasset')));
		self::assertNull(self::invoke(self::listener(LeaseActivationListener::class), 'previousStatus', new ObjectUpdatedEvent(new ObjectEntity(), self::entity())));
		self::assertNull(self::invoke(self::listener(OrderFulfilmentTransitionListener::class, ['schemaResolver' => $this->resolver('orderfulfilment')]), 'completedFulfilment', self::transitioned('complete', 'completed', 'orderfulfilment')));
		self::assertNull(self::invoke(self::listener(OssPaymentReconciliationListener::class, ['schemaResolver' => $this->resolver('OssPayment')]), 'createdPayment', $created));
		self::assertNull(self::invoke(self::listener(PeppolInboundUblInvoiceListener::class, ['schemaResolver' => $this->resolver(PeppolInboundUblInvoiceListener::PEPPOL_INBOUND_SCHEMA)]), 'inboundInvoice', $created));
		self::assertNull(self::invoke(self::listener(StockMoveTransitionedListener::class), 'postedStockMove', self::transitioned('post', 'posted', 'stockmove')));

	}//end testReadersAnswerNullForANonArrayPayload()

	/**
	 * The lock listeners read a non-array payload as no data, without a shadow:
	 * they accept any object with getObject().
	 *
	 * @return void
	 */
	public function testLockListenersReadANonArrayPayloadAsNoData(): void {
		FunctionShadow::reset();
		$entity = new class {
			/**
			 * A payload that is not an array.
			 *
			 * @return string
			 */
			public function getObject(): string {
				return 'not a record';
			}
		};

		self::assertSame([], self::invoke(self::listener(PaymentBlockLockListener::class), 'data', $entity));
		self::assertSame([], self::invoke(self::listener(PaymentRunLockListener::class), 'data', $entity));

	}//end testLockListenersReadANonArrayPayloadAsNoData()

	/**
	 * The handlers return before touching a service, and log nothing.
	 *
	 * @return void
	 */
	public function testHandlersSkipANonArrayPayload(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::never())->method(self::anything());

		self::listener(CommitmentMaterialisationListener::class, ['schemaResolver' => $this->resolver('purchaseorder')])
			->handle(new ObjectCreatedEvent(self::entity()));
		self::listener(IntercompanyLinkListener::class, ['logger' => $logger])
			->handle(self::transitioned('link', 'gekoppeld', 'intercompanyjournalentry'));

		$resolver = $this->createMock(ListenerSchemaResolverInterface::class);
		$resolver->expects(self::once())->method('matchesSchema')->willReturn(true);
		self::listener(WebshopOrderListener::class, ['schemaResolver' => $resolver, 'logger' => $logger])
			->handle(new ObjectCreatedEvent(self::entity()));

		self::invoke(
			self::listener(ReconciliationMatchSettlementListener::class, ['logger' => $logger]),
			'settle',
			self::transitioned('confirm', 'confirmed', 'reconciliationmatch')
		);

	}//end testHandlersSkipANonArrayPayload()

	/**
	 * A delivery transition and an approved supplier invoice whose payload is
	 * not an array are skipped before the service is reached (the service is
	 * left uninitialised, and the delivery listener's fail-soft catch would
	 * log the resulting error).
	 *
	 * @return void
	 */
	public function testTransitionHandlersSkipANonArrayPayload(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::never())->method(self::anything());

		self::listener(DeliveryDispatchListener::class, ['logger' => $logger])
			->handle(self::transitioned('ship', 'shipped', 'Delivery'));
		self::listener(InvoiceCommitmentListener::class, ['schemaResolver' => $this->resolver('SupplierInvoice'), 'logger' => $logger])
			->handle(self::transitioned('approve', 'approved', 'SupplierInvoice'));

	}//end testTransitionHandlersSkipANonArrayPayload()

	/**
	 * A created object whose payload is not an array has no status.
	 *
	 * @return void
	 */
	public function testACreatedNonArrayPayloadHasNoStatus(): void {
		self::assertSame('', self::invoke(self::listener(CommitmentMaterialisationListener::class), 'createdStatus', new ObjectCreatedEvent(self::entity())));

	}//end testACreatedNonArrayPayloadHasNoStatus()

	/**
	 * Only a transition or a creation can reach a state, and only those carry
	 * an identity.
	 *
	 * @return void
	 */
	public function testOtherEventsReachNoStateAndCarryNoIdentity(): void {
		FunctionShadow::reset();
		$plain = new Event();

		self::assertFalse(self::invoke(self::listener(CommitmentMaterialisationListener::class), 'reachedState', $plain, 'approved'));
		$tender = self::listener(TenderNedAwardDetectedListener::class);
		self::assertSame(['uuid' => '', 'schema' => ''], self::invoke($tender, 'extractIdentity', $plain));
		self::assertSame(['uuid' => '', 'schema' => ''], self::invoke($tender, 'extractIdentity', new ObjectCreatedEvent(null)));

	}//end testOtherEventsReachNoStateAndCarryNoIdentity()

	/**
	 * An event that is not decidiq's DecisionConcludedEvent is ignored without logging.
	 *
	 * @return void
	 */
	public function testAForeignEventIsIgnoredBySignoff(): void {
		FunctionShadow::reset();
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::never())->method(self::anything());

		self::listener(SignoffDecisionConcludedListener::class, ['logger' => $logger])->handle(new Event());

	}//end testAForeignEventIsIgnoredBySignoff()

	/**
	 * An outcome that does not complete the request leaves the object unchanged.
	 *
	 * @return void
	 */
	public function testANonCompletingOutcomeLeavesTheObjectUnchanged(): void {
		FunctionShadow::reset();
		$object = ['status' => 'pending', 'amount' => 10];

		self::assertSame($object, self::invoke(self::listener(SignoffDecisionConcludedListener::class), 'applyAccountingConsequence', 'AnnualReport', $object, 'rejected'));
		self::assertSame($object, self::invoke(self::listener(SigningConcludedListener::class), 'applyAccountingConsequence', 'Invoice', $object, 'declined'));

	}//end testANonCompletingOutcomeLeavesTheObjectUnchanged()
}//end class
