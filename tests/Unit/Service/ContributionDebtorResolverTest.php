<?php

/**
 * Unit tests for ContributionDebtorResolver.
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
 * @spec openspec/changes/extracurricular-fee-to-shillinq/specs/school-contributions/spec.md (REQ-SCON-005)
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\Shillinq\Service\ContributionDebtorResolver;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Contract\ObjectFindOptions as PublishedObjectFindOptions;
use OCA\OpenRegister\Contract\ObjectSaveOptions as PublishedObjectSaveOptions;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCA\Shillinq\Tests\Unit\Service\Support\ObjectEntityStub;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A stand-in for portaliq's claim event: same constructor, same result slot.
 */
final class FakePortalAccountClaimRequestedEvent extends Event {
	/**
	 * The answer portaliq's listener writes.
	 *
	 * @var string
	 */
	private string $result = '';

	/**
	 * Constructor, in portaliq's argument order.
	 *
	 * @param string $appId The dispatching app.
	 * @param string $subjectRef The account.
	 * @param string $claimName The claim.
	 * @param string $value The value.
	 */
	public function __construct(
		public readonly string $appId,
		public readonly string $subjectRef,
		public readonly string $claimName,
		public readonly string $value,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Write the answer.
	 *
	 * @param string $result 'ok' or 'refused'.
	 *
	 * @return void
	 */
	public function answer(string $result): void {
		$this->result = $result;
	}//end answer()

	/**
	 * Read the answer.
	 *
	 * @return string The answer.
	 */
	public function getResult(): string {
		return $this->result;
	}//end getResult()
}//end class

/**
 * A claim-event stand-in that is not an Event, as a mis-wired class name would be.
 */
final class NotAnEventClaimRequest {
	/**
	 * Constructor, in portaliq's argument order.
	 *
	 * @param string $appId The dispatching app.
	 * @param string $subjectRef The account.
	 * @param string $claimName The claim.
	 * @param string $value The value.
	 */
	public function __construct(
		public readonly string $appId,
		public readonly string $subjectRef,
		public readonly string $claimName,
		public readonly string $value,
	) {
	}//end __construct()
}//end class

/**
 * An in-memory store that can fail reads per schema, fail find(), and record the register.
 */
final class FailingDebtorObjectServiceStub extends InMemoryObjectServiceStub {
	/**
	 * Schemas whose findAll() throws.
	 *
	 * @var array<int, string>
	 */
	public array $failFindAllOn = [];

	/**
	 * Whether find() throws.
	 *
	 * @var bool
	 */
	public bool $failFind = false;

	/**
	 * Whether saveObject() answers an entity without an id.
	 *
	 * @var bool
	 */
	public bool $saveWithoutId = false;

	/**
	 * Registers set, in order.
	 *
	 * @var array<int, string>
	 */
	public array $registers = [];

	/**
	 * The schema last set.
	 *
	 * @var string
	 */
	private string $currentSchema = '';

	/**
	 * Record the register.
	 *
	 * @param string|int $register Register slug.
	 *
	 * @return static
	 */
	public function setRegister(string|int $register): static {
		$this->registers[] = (string)$register;
		return parent::setRegister($register);
	}//end setRegister()

	/**
	 * Record the schema.
	 *
	 * @param string|int $schema Schema slug.
	 *
	 * @return static
	 */
	public function setSchema(string|int $schema): static {
		$this->currentSchema = (string)$schema;
		return parent::setSchema($schema);
	}//end setSchema()

	/**
	 * Fail for the configured schemas.
	 *
	 * @param array $config        Filters.
	 * @param bool  $_rbac         RBAC.
	 * @param bool  $_multitenancy Multitenancy.
	 *
	 * @return array<int, mixed>
	 */
	public function findAll(array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
		if (in_array($this->currentSchema, $this->failFindAllOn, true) === true) {
			throw new \RuntimeException('register ' . $this->currentSchema . ' unavailable');
		}

		return parent::findAll($config, $_rbac, $_multitenancy);
	}//end findAll()

	/**
	 * Fail when asked to.
	 *
	 * @param int|string $id            The id.
	 * @param mixed      $options       Find options.
	 * @param bool       $_rbac         RBAC.
	 * @param bool       $_multitenancy Multitenancy.
	 *
	 * @return ObjectEntityInterface|null
	 */
	public function find(
		int|string $id,
		ObjectFindOptions|PublishedObjectFindOptions|null $options = null,
		bool $_rbac = true,
		bool $_multitenancy = true
	): ?ObjectEntityInterface {
		if ($this->failFind === true) {
			throw new \RuntimeException('not a uuid');
		}

		return parent::find($id, $options, $_rbac, $_multitenancy);
	}//end find()

	/**
	 * Optionally answer without an id.
	 *
	 * @param array $object        The object.
	 * @param mixed $options       Save options.
	 * @param bool  $_rbac         RBAC.
	 * @param bool  $_multitenancy Multitenancy.
	 *
	 * @return ObjectEntityInterface
	 */
	public function saveObject(
		array $object,
		ObjectSaveOptions|PublishedObjectSaveOptions $options = new ObjectSaveOptions(),
		bool $_rbac = true,
		bool $_multitenancy = true
	): ObjectEntityInterface {
		if ($this->saveWithoutId === true) {
			return new ObjectEntityStub(payload: []);
		}

		return parent::saveObject($object, $options, $_rbac, $_multitenancy);
	}//end saveObject()
}//end class

/**
 * Covers the lookup order, the create and the portal claim (REQ-SCON-005).
 */
#[CoversClass(ContributionDebtorResolver::class)]
#[UsesClass(ObjectIdentifier::class)]
#[UsesClass(\OCA\Shillinq\Kernel\Exception\ContributionRefusedException::class)]
final class ContributionDebtorResolverTest extends TestCase {
	/**
	 * Claim events the dispatcher received.
	 *
	 * @var array<int, FakePortalAccountClaimRequestedEvent>
	 */
	private array $dispatched = [];

	/**
	 * Build the resolver over an in-memory store.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $data Schema => rows.
	 * @param string $claimEventClass The claim event class to dispatch.
	 * @param InMemoryObjectServiceStub|null $store The store, returned for assertions.
	 *
	 * @return ContributionDebtorResolver The resolver.
	 */
	private function resolver(
		array $data,
		string $claimEventClass = FakePortalAccountClaimRequestedEvent::class,
		?InMemoryObjectServiceStub &$store = null,
	): ContributionDebtorResolver {
		$store = new InMemoryObjectServiceStub(data: $data, findAllRendersEntities: true);

		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			function (Event $event): void {
				if ($event instanceof FakePortalAccountClaimRequestedEvent) {
					$this->dispatched[] = $event;
					$event->answer('ok');
				}
			}
		);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');

		return new ContributionDebtorResolver(
			objectService: $store,
			dispatcher: $dispatcher,
			appConfig: $appConfig,
			logger: $this->createMock(LoggerInterface::class),
			claimEventClass: $claimEventClass,
		);
	}//end resolver()

	/**
	 * A guardian nobody has billed: one customer is created from the name and
	 * the email, and the portal account is asked to point at it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/extracurricular-fee-to-shillinq/specs/school-contributions/spec.md (REQ-SCON-005)
	 */
	public function testCreatesACustomerAndLinksThePortalAccount(): void {
		$store = null;
		$resolver = $this->resolver(
			['portalAccount' => [['id' => 'acc-1', 'subjectRef' => 'subj-1', 'audience' => 'parent', 'claims' => []]]],
			FakePortalAccountClaimRequestedEvent::class,
			$store
		);

		$result = $resolver->resolve(
			['portalSubjectRef' => 'subj-1', 'name' => 'J. de Vries', 'email' => 'J.deVries@Example.nl'],
			'adm-school-1'
		);

		self::assertTrue($result['created']);
		self::assertTrue($result['portalLinked']);
		self::assertCount(1, $store->saved);
		self::assertSame('CustomerMaster', $store->saved[0]['schema']);
		self::assertSame('j.devries@example.nl', $store->saved[0]['object']['email']);
		self::assertSame('J. de Vries', $store->saved[0]['object']['legalName']);
		self::assertSame('active', $store->saved[0]['object']['lifecycleState']);
		self::assertSame($store->saved[0]['object']['id'], $result['customerMasterId']);

		self::assertCount(1, $this->dispatched);
		self::assertSame('shillinq', $this->dispatched[0]->appId);
		self::assertSame('subj-1', $this->dispatched[0]->subjectRef);
		self::assertSame('customerMasterId', $this->dispatched[0]->claimName);
		self::assertSame($result['customerMasterId'], $this->dispatched[0]->value);
	}//end testCreatesACustomerAndLinksThePortalAccount()

	/**
	 * A guardian billed before is found by email; no second customer appears.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/extracurricular-fee-to-shillinq/specs/school-contributions/spec.md (REQ-SCON-005)
	 */
	public function testFindsTheCustomerByEmailBeforeCreatingOne(): void {
		$store = null;
		$resolver = $this->resolver(
			['CustomerMaster' => [['id' => 'cm-7', 'email' => 'ouder@example.nl', 'administrationId' => 'adm-school-1']]],
			FakePortalAccountClaimRequestedEvent::class,
			$store
		);

		$result = $resolver->resolve(['name' => 'Ouder', 'email' => 'Ouder@example.nl'], 'adm-school-1');

		self::assertSame('cm-7', $result['customerMasterId']);
		self::assertFalse($result['created']);
		self::assertFalse($result['portalLinked']);
		self::assertSame([], $store->saved);
		self::assertSame([], $this->dispatched);
	}//end testFindsTheCustomerByEmailBeforeCreatingOne()

	/**
	 * The customer a guardian's account already points at wins, and no claim is
	 * written again.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/extracurricular-fee-to-shillinq/specs/school-contributions/spec.md (REQ-SCON-005)
	 */
	public function testTheClaimedCustomerWinsAndIsNotClaimedAgain(): void {
		$resolver = $this->resolver(
			[
				'portalAccount' => [['id' => 'acc-1', 'subjectRef' => 'subj-1', 'claims' => ['shillinq' => ['customerMasterId' => 'cm-9']]]],
				'CustomerMaster' => [
					['id' => 'cm-9', 'email' => 'old@example.nl', 'administrationId' => 'adm-school-1'],
					['id' => 'cm-10', 'email' => 'new@example.nl', 'administrationId' => 'adm-school-1'],
				],
			]
		);

		$result = $resolver->resolve(['portalSubjectRef' => 'subj-1', 'email' => 'new@example.nl', 'name' => 'X'], 'adm-school-1');

		self::assertSame('cm-9', $result['customerMasterId']);
		self::assertTrue($result['portalLinked']);
		self::assertSame([], $this->dispatched);
	}//end testTheClaimedCustomerWinsAndIsNotClaimedAgain()

	/**
	 * A named customer that does not exist fails that recipient, by name.
	 *
	 * @return void
	 */
	public function testAMissingNamedCustomerIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('cm-404');

		$this->resolver([])->resolve(['customerMasterId' => 'cm-404'], 'adm-school-1');
	}//end testAMissingNamedCustomerIsRefused()

	/**
	 * A customer named by its code resolves to its uuid, which is what the
	 * portal scopes invoices by.
	 *
	 * @return void
	 */
	public function testACustomerCodeResolvesToItsUuid(): void {
		$result = $this->resolver(
			['CustomerMaster' => [['id' => 'cm-uuid-1', 'customerId' => 'DEB-0001']]]
		)->resolve(['customerMasterId' => 'DEB-0001'], 'adm-school-1');

		self::assertSame('cm-uuid-1', $result['customerMasterId']);
	}//end testACustomerCodeResolvesToItsUuid()

	/**
	 * Without portaliq the guardian is still billed, and portalLinked says the
	 * account was not linked.
	 *
	 * @return void
	 */
	public function testWithoutPortaliqTheGuardianIsStillBilled(): void {
		$result = $this->resolver([], 'OCA\\Portaliq\\Event\\ThisClassDoesNotExist')
			->resolve(['portalSubjectRef' => 'subj-1', 'name' => 'Ouder', 'email' => 'ouder@example.nl'], 'adm-school-1');

		self::assertTrue($result['created']);
		self::assertFalse($result['portalLinked']);
		self::assertSame([], $this->dispatched);
	}//end testWithoutPortaliqTheGuardianIsStillBilled()

	/**
	 * A new debtor needs a valid email and a name.
	 *
	 * @return void
	 */
	public function testANewDebtorNeedsAnEmailAndAName(): void {
		try {
			$this->resolver([])->resolve(['name' => 'Ouder'], 'adm-school-1');
			self::fail('a debtor without an email was accepted');
		} catch (InvalidArgumentException $e) {
			self::assertStringContainsString('email', $e->getMessage());
		}

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('name');
		$this->resolver([])->resolve(['email' => 'ouder@example.nl'], 'adm-school-1');
	}//end testANewDebtorNeedsAnEmailAndAName()

	/**
	 * A company debtor is found by its KvK number before its email, so a
	 * second booking of the same company lands on the same customer even
	 * when another contact person booked it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-portal-employer-invoices/specs/portal-contribution/spec.md#requirement-an-employer-sees-and-pays-the-invoices-billed-to-their-organisation-req-spc-023
	 */
	public function testACompanyIsFoundByItsKvkNumberBeforeItsEmail(): void {
		$store = null;
		$resolver = $this->resolver(
			data: [
				'CustomerMaster' => [
					['id' => 'cm-mail', 'email' => 'linda@jansen.nl', 'administrationId' => 'adm-academy'],
					['id' => 'cm-kvk', 'email' => 'facturen@jansen.nl', 'kvkNumber' => '12345678', 'administrationId' => 'adm-academy'],
				],
			],
			claimEventClass: FakePortalAccountClaimRequestedEvent::class,
			store: $store
		);

		$result = $resolver->resolve(
			debtor: ['name' => 'Jansen Installatietechniek', 'email' => 'linda@jansen.nl', 'kvkNumber' => '1234 5678'],
			administrationId: 'adm-academy'
		);

		self::assertSame(expected: 'cm-kvk', actual: $result['customerMasterId']);
		self::assertFalse(condition: $result['created']);
		self::assertSame(expected: [], actual: $store->saved);
	}//end testACompanyIsFoundByItsKvkNumberBeforeItsEmail()

	/**
	 * A company nobody has billed is created with its KvK number, which the
	 * employer portal scopes the invoices by; a malformed number is left off.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-portal-employer-invoices/specs/portal-contribution/spec.md#requirement-an-employer-sees-and-pays-the-invoices-billed-to-their-organisation-req-spc-023
	 */
	public function testANewCompanyCarriesItsKvkNumber(): void {
		$store = null;
		$resolver = $this->resolver(data: [], claimEventClass: FakePortalAccountClaimRequestedEvent::class, store: $store);

		$resolver->resolve(
			debtor: ['name' => 'Jansen Installatietechniek', 'email' => 'linda@jansen.nl', 'kvkNumber' => '12345678'],
			administrationId: 'adm-academy'
		);
		$resolver->resolve(debtor: ['name' => 'Bakker', 'email' => 'piet@bakker.nl', 'kvkNumber' => '1234'], administrationId: 'adm-academy');

		self::assertCount(expectedCount: 2, haystack: $store->saved);
		self::assertSame(expected: '12345678', actual: $store->saved[0]['object']['kvkNumber']);
		self::assertSame(expected: 'Jansen Installatietechniek', actual: $store->saved[0]['object']['legalName']);
		self::assertArrayNotHasKey(key: 'kvkNumber', array: $store->saved[1]['object']);
	}//end testANewCompanyCarriesItsKvkNumber()

	/**
	 * Build the resolver over a failing store with explicit collaborators.
	 *
	 * @param FailingDebtorObjectServiceStub $store           The store.
	 * @param IEventDispatcher|null          $dispatcher      The dispatcher; a no-op mock when null.
	 * @param LoggerInterface|null           $logger          The logger; a mock when null.
	 * @param string                         $claimEventClass The claim event class.
	 * @param string                         $register        The configured register slug.
	 *
	 * @return ContributionDebtorResolver The resolver.
	 */
	private function failingResolver(
		FailingDebtorObjectServiceStub $store,
		?IEventDispatcher $dispatcher = null,
		?LoggerInterface $logger = null,
		string $claimEventClass = FakePortalAccountClaimRequestedEvent::class,
		string $register = 'shillinq',
	): ContributionDebtorResolver {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->with('shillinq', 'register', 'shillinq')->willReturn($register);

		return new ContributionDebtorResolver(
			objectService: $store,
			dispatcher: $dispatcher ?? $this->createMock(IEventDispatcher::class),
			appConfig: $appConfig,
			logger: $logger ?? $this->createMock(LoggerInterface::class),
			claimEventClass: $claimEventClass,
		);
	}//end failingResolver()

	/**
	 * Without portaliq's register the account carries no claim: the customer is
	 * still created and a claim is requested for it.
	 *
	 * @return void
	 */
	public function testAnUnreadablePortalRegisterReadsAsNoClaim(): void {
		$store = new FailingDebtorObjectServiceStub(
			data: ['CustomerMaster' => [['id' => 'cm-claimed', 'email' => 'other@example.nl']]],
			findAllRendersEntities: true
		);
		$store->failFindAllOn = ['portalAccount'];
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->expects($this->once())->method('dispatchTyped')->willReturnCallback(
			static function (Event $event): void {
				$event->answer('ok');
			}
		);

		$result = $this->failingResolver(store: $store, dispatcher: $dispatcher)->resolve(
			['portalSubjectRef' => 'subj-1', 'name' => 'Ouder', 'email' => 'ouder@example.nl'],
			'adm-school-1'
		);

		self::assertTrue($result['created']);
		self::assertTrue($result['portalLinked']);
		self::assertCount(1, $store->saved);
		self::assertSame($store->saved[0]['object']['id'], $result['customerMasterId']);
	}//end testAnUnreadablePortalRegisterReadsAsNoClaim()

	/**
	 * When find() rejects the reference (not a uuid) the customer code lookup still finds it.
	 *
	 * @return void
	 */
	public function testAFailingUuidLookupFallsThroughToTheCode(): void {
		$store = new FailingDebtorObjectServiceStub(
			data: ['CustomerMaster' => [['id' => 'cm-uuid-1', 'customerId' => 'DEB-0001']]],
			findAllRendersEntities: true
		);
		$store->failFind = true;

		$result = $this->failingResolver(store: $store)->resolve(['customerMasterId' => 'DEB-0001'], 'adm-school-1');

		self::assertSame('cm-uuid-1', $result['customerMasterId']);
		self::assertFalse($result['created']);
	}//end testAFailingUuidLookupFallsThroughToTheCode()

	/**
	 * When the code lookup itself fails too, the named customer is refused as missing.
	 *
	 * @return void
	 */
	public function testAFailingCodeLookupRefusesTheNamedCustomer(): void {
		$store = new FailingDebtorObjectServiceStub(
			data: ['CustomerMaster' => [['id' => 'cm-uuid-1', 'customerId' => 'DEB-0001']]],
			findAllRendersEntities: true
		);
		$store->failFind = true;
		$store->failFindAllOn = ['CustomerMaster'];

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('No customer DEB-0001 exists.');

		$this->failingResolver(store: $store)->resolve(['customerMasterId' => 'DEB-0001'], 'adm-school-1');
	}//end testAFailingCodeLookupRefusesTheNamedCustomer()

	/**
	 * A save OpenRegister answers without an id is refused rather than billed to ''.
	 *
	 * @return void
	 */
	public function testASaveWithoutAnIdIsRefused(): void {
		$store = new FailingDebtorObjectServiceStub(data: [], findAllRendersEntities: true);
		$store->saveWithoutId = true;

		// An internal failure, not a refusal: the caller gets the generic answer.
		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('The customer was saved but OpenRegister answered without an id.');

		$this->failingResolver(store: $store)->resolve(['name' => 'Ouder', 'email' => 'ouder@example.nl'], 'adm-school-1');
	}//end testASaveWithoutAnIdIsRefused()

	/**
	 * A claim class that is not an Event is never dispatched; the account stays unlinked.
	 *
	 * @return void
	 */
	public function testAClaimClassThatIsNotAnEventIsNotDispatched(): void {
		$store = new FailingDebtorObjectServiceStub(data: [], findAllRendersEntities: true);
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->expects($this->never())->method('dispatchTyped');

		$result = $this->failingResolver(store: $store, dispatcher: $dispatcher, claimEventClass: NotAnEventClaimRequest::class)->resolve(
			['portalSubjectRef' => 'subj-1', 'name' => 'Ouder', 'email' => 'ouder@example.nl'],
			'adm-school-1'
		);

		self::assertTrue($result['created']);
		self::assertFalse($result['portalLinked']);
	}//end testAClaimClassThatIsNotAnEventIsNotDispatched()

	/**
	 * A failing claim dispatch is logged without the email and leaves the account unlinked.
	 *
	 * @return void
	 */
	public function testAFailingClaimDispatchIsLoggedAndUnlinked(): void {
		$store = new FailingDebtorObjectServiceStub(data: [], findAllRendersEntities: true);
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willThrowException(new \RuntimeException('listener crashed'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Shillinq: the portal account claim for a contribution debtor could not be written',
			['exception' => 'listener crashed']
		);

		$result = $this->failingResolver(store: $store, dispatcher: $dispatcher, logger: $logger)->resolve(
			['portalSubjectRef' => 'subj-1', 'name' => 'Ouder', 'email' => 'ouder@example.nl'],
			'adm-school-1'
		);

		self::assertTrue($result['created']);
		self::assertFalse($result['portalLinked']);
	}//end testAFailingClaimDispatchIsLoggedAndUnlinked()

	/**
	 * An empty register setting falls back to the shillinq register.
	 *
	 * @return void
	 */
	public function testAnEmptyRegisterSettingFallsBackToShillinq(): void {
		$store = new FailingDebtorObjectServiceStub(
			data: ['CustomerMaster' => [['id' => 'cm-7', 'email' => 'ouder@example.nl', 'administrationId' => 'adm-school-1']]],
			findAllRendersEntities: true
		);

		$result = $this->failingResolver(store: $store, register: '')->resolve(['name' => 'Ouder', 'email' => 'ouder@example.nl'], 'adm-school-1');

		self::assertSame('cm-7', $result['customerMasterId']);
		self::assertSame(['shillinq'], $store->registers);
	}//end testAnEmptyRegisterSettingFallsBackToShillinq()
}//end class
