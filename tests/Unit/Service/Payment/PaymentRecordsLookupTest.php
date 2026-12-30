<?php

/**
 * PaymentRecordsLookupTest — the register lookups and saves of PaymentRecords, against a recording object service.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Payment
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/ar-invoice-payment-links/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Payment;

use OCA\Shillinq\Service\Payment\PaymentRecords;
use OCA\Shillinq\Service\Payment\PaymentTargetLookup;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\Payment\PaymentRecords: findOwnedPayableInvoice, invoiceById, invoiceBySlug,
 * loadPaymentRequest, findPaymentRequest, mintOrReusePaymentRequest, pendingPaymentRequest and persistPaymentIntentId.
 */
final class PaymentRecordsLookupTest extends TestCase {

	private PaymentRecords $records;

	protected function setUp(): void {
		$this->records = new PaymentRecords();
	}

	/**
	 * A fluent object service that answers `find` and `findAll` from fixtures and records every call.
	 *
	 * @param mixed $found    What find() returns, or a Throwable to throw.
	 * @param mixed $foundAll What findAll() returns.
	 *
	 * @return object
	 */
	private function service(mixed $found=null, mixed $foundAll=[]): object {
		return new class($found, $foundAll) {

			/** @var array<int, array<string, mixed>> */
			public array $calls = [];

			public function __construct(private mixed $found, private mixed $foundAll) {
			}

			public function setRegister(string $register): static {
				$this->calls[] = ['register' => $register];
				return $this;
			}

			public function setSchema(string $schema): static {
				$this->calls[] = ['schema' => $schema];
				return $this;
			}

			public function find(string $id, mixed ...$rest): mixed {
				$this->calls[] = ['find' => $id, 'rest' => $rest];
				if ($this->found instanceof \Throwable) {
					throw $this->found;
				}

				return $this->found;
			}

			public function findAll(mixed ...$args): mixed {
				$this->calls[] = ['findAll' => $args];
				return $this->foundAll;
			}

			public function saveObject(mixed ...$args): array {
				$this->calls[] = ['save' => $args];
				return ['id' => 'saved-1'] + $args['object'];
			}
		};
	}

	public function testAnInvoiceIsFoundByIdInTheInvoiceSchema(): void {
		$service = $this->service(found: ['id' => 'inv-1', 'customerId' => 'c-1']);
		$lookup  = new PaymentTargetLookup($service, 'inv-1', 'invoice');

		$this->assertSame(['id' => 'inv-1', 'customerId' => 'c-1'], $this->records->invoiceById($lookup));
		$this->assertSame(['register' => 'shillinq'], $service->calls[0]);
		$this->assertSame(['schema' => 'ARInvoice'], $service->calls[1]);
		$this->assertSame('inv-1', $service->calls[2]['find']);
		$this->assertFalse($service->calls[2]['rest']['_rbac']);
	}

	public function testAnInvoiceThatDoesNotExistIsNull(): void {
		$service = $this->service(found: new \OCP\AppFramework\Db\DoesNotExistException('gone'));

		$this->assertNull($this->records->invoiceById(new PaymentTargetLookup($service, 'inv-9', 'invoice')));
	}

	public function testAnInvoiceIsFoundBySlugWithinTheCustomersOwnInvoices(): void {
		$service = $this->service(foundAll: [['id' => 'inv-2', 'slug' => 'march']]);
		$lookup  = new PaymentTargetLookup($service, 'march', 'invoice');

		$this->assertSame(['id' => 'inv-2', 'slug' => 'march'], $this->records->invoiceBySlug($lookup, 'c-1'));
		$query = $service->calls[2]['findAll']['config'];
		$this->assertSame(['slug' => 'march', 'customerId' => 'c-1'], $query['filters']);
		$this->assertSame(1, $query['limit']);
		$this->assertFalse($service->calls[2]['findAll']['_multitenancy']);
	}

	public function testNoSlugMatchIsNull(): void {
		$lookup = new PaymentTargetLookup($this->service(foundAll: []), 'march', 'invoice');

		$this->assertNull($this->records->invoiceBySlug($lookup, 'c-1'));
	}

	public function testAnOwnedPayableInvoiceIsReturnedWithItsTargetId(): void {
		$lookup = new PaymentTargetLookup($this->service(found: ['customerId' => 'c-1', 'state' => 'issued']), 'inv-1', 'invoice');

		$invoice = $this->records->findOwnedPayableInvoice($lookup, 'c-1');

		$this->assertSame('inv-1', $invoice['id']);
	}

	public function testAnInvoiceOfAnotherCustomerOrOneAlreadyPaidIsNotReturned(): void {
		$other = new PaymentTargetLookup($this->service(found: ['id' => 'inv-1', 'customerId' => 'c-2', 'state' => 'issued']), 'inv-1', 'invoice');
		$paid  = new PaymentTargetLookup($this->service(found: ['id' => 'inv-1', 'customerId' => 'c-1', 'state' => 'paid']), 'inv-1', 'invoice');
		$none  = new PaymentTargetLookup($this->service(found: null, foundAll: []), 'inv-1', 'invoice');

		$this->assertNull($this->records->findOwnedPayableInvoice($other, 'c-1'));
		$this->assertNull($this->records->findOwnedPayableInvoice($paid, 'c-1'));
		$this->assertNull($this->records->findOwnedPayableInvoice($none, 'c-1'));
	}

	public function testAPaymentRequestIsLoadedWithItsTargetId(): void {
		$service = $this->service(found: ['state' => 'pending']);

		$request = $this->records->loadPaymentRequest(new PaymentTargetLookup($service, 'req-1', 'request'));

		$this->assertSame(['state' => 'pending', 'id' => 'req-1'], $request);
		$this->assertSame(['schema' => 'PaymentRequest'], $service->calls[1]);
	}

	public function testAMissingPaymentRequestLoadsAsNull(): void {
		$service = $this->service(found: new \RuntimeException('boom'));
		$lookup  = new PaymentTargetLookup($service, 'req-1', 'request');

		$this->assertNull($this->records->findPaymentRequest($lookup));
		$this->assertNull($this->records->loadPaymentRequest($lookup));
	}

	public function testAPendingRequestOfTheInvoiceIsReusedWithoutSaving(): void {
		$service = $this->service(foundAll: [['id' => 'req-7', 'state' => 'pending']]);

		$request = $this->records->mintOrReusePaymentRequest($service, ['id' => 'inv-1', 'totalAmount' => 50], 'mollie');

		$this->assertSame('req-7', $request['id']);
		$filters = $service->calls[2]['findAll']['config']['filters'];
		$this->assertSame(['invoiceReference' => 'inv-1', 'state' => 'pending'], $filters);
		$this->assertCount(3, $service->calls, 'nothing was saved');
	}

	public function testWithoutAPendingRequestANewOneIsSavedForTheInvoice(): void {
		$service = $this->service(foundAll: []);

		$request = $this->records->mintOrReusePaymentRequest($service, ['id' => 'inv-1', 'totalAmount' => 50, 'currency' => 'EUR'], 'mollie');

		$this->assertSame('saved-1', $request['id']);
		$this->assertSame('inv-1', $request['invoiceReference']);
		$this->assertSame(50.0, $request['amount']);
		$this->assertSame('mollie', $request['paymentGateway']);
		$this->assertSame('pending', $request['state']);
		$save = end($service->calls)['save'];
		$this->assertFalse($save['_rbac']);
	}

	public function testNoPendingRequestIsNull(): void {
		$this->assertNull($this->records->pendingPaymentRequest($this->service(foundAll: []), 'inv-1'));
	}

	public function testThePaymentIntentIdIsSavedOnTheExistingRequestWithoutItsMetadataKeys(): void {
		$service = $this->service();

		$this->records->persistPaymentIntentId($service, ['id' => 'req-1', '@self' => ['x'], 'amount' => 5.0], 'pi_123');

		$save = end($service->calls)['save'];
		$this->assertSame(['amount' => 5.0, 'paymentIntentId' => 'pi_123'], $save['object']);
		$this->assertSame('req-1', $save['options']->uuid);
	}

	public function testARequestWithoutAnIdIsSavedAsNew(): void {
		$service = $this->service();

		$this->records->persistPaymentIntentId($service, ['amount' => 5.0], 'pi_123');

		$this->assertNull(end($service->calls)['save']['options']->uuid);
	}
}
