<?php

/**
 * Contribution Debtor Resolver
 *
 * Turns the guardian a school names into the CustomerMaster an invoice is
 * billed to. The portal scopes a guardian's invoices by the `customerMasterId`
 * claim on their portal account, so a guardian billed against a customer their
 * account does not point at never sees the invoice. This class therefore finds
 * the customer the account already points at before it looks anywhere else, and
 * when it has to create or pick a customer it asks portaliq to link the account.
 *
 * Portaliq is optional. Its claim event is dispatched behind `class_exists()`,
 * with no import and no `info.xml` dependency (ADR-046): without portaliq the
 * guardian is still billed, and the payment link travels by mail.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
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

namespace OCA\Shillinq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Kernel\Exception\ContributionRefusedException;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Resolves a guardian to a CustomerMaster and links their portal account.
 *
 * @spec openspec/changes/extracurricular-fee-to-shillinq/specs/school-contributions/spec.md (REQ-SCON-005)
 */
final class ContributionDebtorResolver {
	/**
	 * Portaliq's typed request to write an app's claim on a portal account.
	 *
	 * @var string
	 */
	public const CLAIM_EVENT = 'OCA\\Portaliq\\Event\\PortalAccountClaimRequestedEvent';

	/**
	 * The claim the portal scopes shillinq's invoices by.
	 *
	 * @var string
	 */
	public const CLAIM_NAME = 'customerMasterId';

	/**
	 * Portaliq's register, read cross-app and never written.
	 *
	 * @var string
	 */
	private const PORTAL_REGISTER = 'portaliq';

	/**
	 * Portaliq's account schema, which carries the server-managed claims.
	 *
	 * @var string
	 */
	private const PORTAL_ACCOUNT = 'portalAccount';

	/**
	 * The customer schema.
	 *
	 * @var string
	 */
	private const CUSTOMER = 'CustomerMaster';

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service (ADR-083).
	 * @param IEventDispatcher $dispatcher Dispatches portaliq's claim event.
	 * @param IAppConfig $appConfig App config, for the register slug.
	 * @param LoggerInterface $logger Logs a claim that could not be written, never the email.
	 * @param string $claimEventClass The claim event class; tests pass a stand-in.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly IEventDispatcher $dispatcher,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
		private readonly string $claimEventClass = self::CLAIM_EVENT,
	) {
	}//end __construct()

	/**
	 * Resolve one debtor to a customer, creating one when nothing matches.
	 *
	 * Order: the given `customerMasterId`; the claim on the guardian's portal
	 * account; the company with that KvK number in the administration; the
	 * customer with that email there; a new one (carrying the KvK number).
	 *
	 * @param array<string, mixed> $debtor The debtor as the caller named it.
	 * @param string $administrationId The school's administration.
	 *
	 * @return array{customerMasterId: string, portalLinked: bool, created: bool} The customer and whether the account points at it.
	 *
	 * @throws ContributionRefusedException When the debtor cannot be resolved or created.
	 *
	 * @spec openspec/changes/extracurricular-fee-to-shillinq/specs/school-contributions/spec.md (REQ-SCON-005)
	 */
	public function resolve(array $debtor, string $administrationId): array {
		$subjectRef = trim((string)($debtor['portalSubjectRef'] ?? ''));
		$claimed = null;
		if ($subjectRef !== '') {
			$claimed = $this->claimOf(subjectRef: $subjectRef);
		}

		[$customerId, $created] = $this->customerFor(debtor: $debtor, claimed: $claimed, administrationId: $administrationId);

		$linked = false;
		if ($subjectRef !== '') {
			$linked = ($claimed === $customerId || $this->requestClaim(subjectRef: $subjectRef, customerId: $customerId) === true);
		}

		return ['customerMasterId' => $customerId, 'portalLinked' => $linked, 'created' => $created];
	}//end resolve()

	/**
	 * The customer to bill: the named one, else the claimed one, else by email or new.
	 *
	 * @param array<string, mixed> $debtor The debtor.
	 * @param string|null $claimed The customer the portal account points at, or null.
	 * @param string $administrationId The school's administration.
	 *
	 * @return array{0: string, 1: bool} The customer id and whether it was created.
	 *
	 * @throws ContributionRefusedException When a named customer does not exist, or a new one cannot be made.
	 */
	private function customerFor(array $debtor, ?string $claimed, string $administrationId): array {
		$named = trim((string)($debtor['customerMasterId'] ?? ''));
		if ($named !== '') {
			$found = $this->customer(id: $named);
			if ($found === null) {
				throw new ContributionRefusedException(slug: 'contribution-customer-not-found', message: sprintf('No customer %s exists.', $named));
			}

			return [$found, false];
		}

		if ($claimed !== null) {
			$found = $this->customer(id: $claimed);
			if ($found !== null) {
				return [$found, false];
			}
		}

		return $this->byEmailOrNew(debtor: $debtor, administrationId: $administrationId);
	}//end customerFor()

	/**
	 * The customer with the debtor's KvK number, else with its email, else a new one.
	 *
	 * @param array<string, mixed> $debtor The debtor.
	 * @param string $administrationId The school's administration.
	 *
	 * @return array{0: string, 1: bool} The customer id and whether it was created.
	 *
	 * @spec openspec/changes/archive/2026-11-29-portal-employer-invoices/specs/portal-contribution/spec.md#requirement-an-employer-sees-and-pays-the-invoices-billed-to-their-organisation-req-spc-023
	 *
	 * @throws ContributionRefusedException When the email or, for a new customer, the name is missing.
	 */
	private function byEmailOrNew(array $debtor, string $administrationId): array {
		$kvk = self::kvkOf(debtor: $debtor);
		if ($kvk !== null) {
			$company = $this->customerBy(filters: ['kvkNumber' => $kvk, 'administrationId' => $administrationId]);
			if ($company !== null) {
				return [$company, false];
			}
		}

		$email = strtolower(trim((string)($debtor['email'] ?? '')));
		if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
			throw new ContributionRefusedException(slug: 'contribution-debtor-email-invalid', message: 'A debtor without a customer needs a valid email.');
		}

		$existing = $this->customerByEmail(email: $email, administrationId: $administrationId);
		if ($existing !== null) {
			return [$existing, false];
		}

		$name = trim((string)($debtor['name'] ?? ''));
		if ($name === '') {
			throw new ContributionRefusedException(slug: 'contribution-debtor-name-missing', message: 'A new debtor needs a name.');
		}

		return [$this->createCustomer(party: ['name' => $name, 'email' => $email, 'kvk' => $kvk], administrationId: $administrationId), true];
	}//end byEmailOrNew()

	/**
	 * The debtor's KvK number when it names a company: eight digits, else null.
	 *
	 * A company billed through the contribution (an employer booking a course)
	 * is found and registered by its KvK number, which is what the employer
	 * portal scopes its invoices by (session.kvk).
	 *
	 * @param array<string, mixed> $debtor The debtor.
	 *
	 * @return string|null The KvK number, or null when absent or malformed.
	 *
	 * @spec openspec/changes/archive/2026-11-29-portal-employer-invoices/specs/portal-contribution/spec.md#requirement-an-employer-sees-and-pays-the-invoices-billed-to-their-organisation-req-spc-023
	 */
	private static function kvkOf(array $debtor): ?string {
		$kvk = preg_replace('/\s+/', '', (string)($debtor['kvkNumber'] ?? ''));
		if (preg_match('/^\d{8}$/', (string)$kvk) !== 1) {
			return null;
		}

		return (string)$kvk;
	}//end kvkOf()

	/**
	 * The shillinq claim on a guardian's portal account, when it carries one.
	 *
	 * @param string $subjectRef The guardian's portal subject.
	 *
	 * @return string|null The claimed customer id, or null.
	 */
	private function claimOf(string $subjectRef): ?string {
		try {
			$rows = $this->objectService
				->setRegister(self::PORTAL_REGISTER)
				->setSchema(self::PORTAL_ACCOUNT)
				->findAll(['filters' => ['subjectRef' => $subjectRef], 'limit' => 5], _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			// Portaliq is not installed, or its register is not there.
			return null;
		}

		foreach ($rows as $row) {
			$account = ObjectIdentifier::recordWithId(candidate: $row);
			$value = ($account['claims']['shillinq'][self::CLAIM_NAME] ?? null);
			if (is_string($value) === true && $value !== '') {
				return $value;
			}
		}

		return null;
	}//end claimOf()

	/**
	 * A customer's uuid by uuid or by customer code, or null.
	 *
	 * @param string $id The uuid or the `customerId` code.
	 *
	 * @return string|null The uuid, or null when no such customer exists.
	 */
	private function customer(string $id): ?string {
		$scoped = $this->objectService->setRegister($this->registerSlug())->setSchema(self::CUSTOMER);

		return self::customerById(scoped: $scoped, id: $id) ?? self::customerByCode(scoped: $scoped, id: $id);
	}//end customer()

	/**
	 * The customer found by its OpenRegister id, or null.
	 *
	 * @param object $scoped The ObjectService scoped to the customer schema.
	 * @param string $id     The customer reference.
	 *
	 * @return string|null
	 */
	private static function customerById(object $scoped, string $id): string|null {
		try {
			$record = ObjectIdentifier::recordWithId(candidate: ObjectIdentifier::findScoped(
				scoped: $scoped,
				id: $id,
				named: ['_rbac' => false, '_multitenancy' => false]
			));
			return self::idOfRecord(record: $record);
		} catch (Throwable $notAUuid) {
			// Fall through to the code lookup.
			return null;
		}
	}//end customerById()

	/**
	 * The customer found by its customerId code, or null.
	 *
	 * @param object $scoped The ObjectService scoped to the customer schema.
	 * @param string $id     The customer reference.
	 *
	 * @return string|null
	 */
	private static function customerByCode(object $scoped, string $id): string|null {
		try {
			$rows = $scoped->findAll(['filters' => ['customerId' => $id], 'limit' => 1], _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			return null;
		}

		foreach ($rows as $row) {
			$customerId = self::idOfRecord(record: ObjectIdentifier::recordWithId(candidate: $row));
			if ($customerId !== null) {
				return $customerId;
			}
		}

		return null;
	}//end customerByCode()

	/**
	 * The record's id, or null when there is no record or it has no id.
	 *
	 * @param array<string, mixed>|null $record The record.
	 *
	 * @return string|null
	 */
	private static function idOfRecord(array|null $record): string|null {
		if ($record !== null && (string)($record['id'] ?? '') !== '') {
			return (string)$record['id'];
		}

		return null;
	}//end idOfRecord()

	/**
	 * The first customer with this email in the administration.
	 *
	 * @param string $email The lowercased email.
	 * @param string $administrationId The administration.
	 *
	 * @return string|null The uuid, or null.
	 */
	private function customerByEmail(string $email, string $administrationId): ?string {
		return $this->customerBy(filters: ['email' => $email, 'administrationId' => $administrationId]);
	}//end customerByEmail()

	/**
	 * The first customer matching the filters in the register, or null.
	 *
	 * @param array<string, string> $filters The exact-match filters.
	 *
	 * @return string|null The customer's uuid, or null.
	 *
	 * @spec openspec/changes/archive/2026-11-29-portal-employer-invoices/specs/portal-contribution/spec.md#requirement-an-employer-sees-and-pays-the-invoices-billed-to-their-organisation-req-spc-023
	 */
	private function customerBy(array $filters): ?string {
		$rows = $this->objectService
			->setRegister($this->registerSlug())
			->setSchema(self::CUSTOMER)
			->findAll(
				['filters' => $filters, 'limit' => 1],
				_rbac: false,
				_multitenancy: false,
			);

		foreach ($rows as $row) {
			$record = ObjectIdentifier::recordWithId(candidate: $row);
			if ($record !== null && (string)($record['id'] ?? '') !== '') {
				return (string)$record['id'];
			}
		}

		return null;
	}//end customerBy()

	/**
	 * Create a customer for a guardian nobody has billed before.
	 *
	 * The code is derived from the email, so a second raise that races past the
	 * email lookup still lands on the same code rather than on a new one.
	 *
	 * @param array{name:string,email:string,kvk:string|null} $party The guardian's name, the lowercased
	 *        email and the company's KvK number (null when the debtor is not a company).
	 * @param string $administrationId The administration.
	 *
	 * @return string The new customer's uuid.
	 *
	 * @spec openspec/changes/archive/2026-11-29-portal-employer-invoices/specs/portal-contribution/spec.md#requirement-an-employer-sees-and-pays-the-invoices-billed-to-their-organisation-req-spc-023
	 *
	 * @throws ContributionRefusedException When OpenRegister answers without an id.
	 */
	private function createCustomer(array $party, string $administrationId): string {
		$name = $party['name'];
		$email = $party['email'];
		$kvk = ($party['kvk'] ?? null);
		$customer = [
			'customerId' => 'G-' . strtoupper(substr(sha1($email), 0, 10)),
			'legalName' => $name,
			'email' => $email,
			'administrationId' => $administrationId,
			'lifecycleState' => 'active',
		];
		if ($kvk !== null) {
			$customer['kvkNumber'] = $kvk;
		}

		$saved = $this->objectService->saveObject(
			object: $customer,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $this->registerSlug(), schema: self::CUSTOMER)),
			_rbac: false
		);

		$uuid = ObjectIdentifier::resolve(saved: $saved);
		if ($uuid === '') {
			throw new RuntimeException('The customer was saved but OpenRegister answered without an id.');
		}

		return $uuid;
	}//end createCustomer()

	/**
	 * Ask portaliq to point the guardian's account at the customer.
	 *
	 * @param string $subjectRef The guardian's portal subject.
	 * @param string $customerId The customer's uuid.
	 *
	 * @return bool True when portaliq answered that the claim landed.
	 */
	private function requestClaim(string $subjectRef, string $customerId): bool {
		$class = $this->claimEventClass;
		if (class_exists($class) === false) {
			return false;
		}

		try {
			$event = new $class('shillinq', $subjectRef, self::CLAIM_NAME, $customerId);
			if (($event instanceof Event) === false) {
				return false;
			}

			$this->dispatcher->dispatchTyped($event);

			return method_exists($event, 'getResult') === true && $event->getResult() === 'ok';
		} catch (Throwable $e) {
			$this->logger->warning('Shillinq: the portal account claim for a contribution debtor could not be written', ['exception' => $e->getMessage()]);
			return false;
		}
	}//end requestClaim()

	/**
	 * The register slug holding shillinq's own objects.
	 *
	 * @return string The slug.
	 */
	private function registerSlug(): string {
		$register = $this->appConfig->getValueString('shillinq', 'register', 'shillinq');
		if ($register === '') {
			return 'shillinq';
		}

		return $register;
	}//end registerSlug()
}//end class
