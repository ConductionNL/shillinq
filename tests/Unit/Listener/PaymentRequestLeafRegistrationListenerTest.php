<?php

/**
 * Unit tests for PaymentRequestLeafRegistrationListener.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/case-payment-requests/specs/object-payment-requests/spec.md (REQ-SOPR-003, REQ-SOPR-004)
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Listener;

use OCA\OpenRegister\Event\RegisterLeafProvidersEvent;
use OCA\OpenRegister\Service\Integration\LeafDescriptor;
use OCA\Shillinq\Integration\ContractLeafProvider;
use OCA\Shillinq\Integration\FinancialDocumentLeafProvider;
use OCA\Shillinq\Integration\PaymentRequestLeafProvider;
use OCA\Shillinq\Kernel\Contracts\PaymentRequestLeafProviderInterface;
use OCA\Shillinq\Listener\PaymentRequestLeafRegistrationListener;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Pins every leaf the listener contributes, field by field, so writing the
 * descriptors out per leaf (readable for the integration parity check)
 * registers exactly what the shared helpers did.
 */
final class PaymentRequestLeafRegistrationListenerTest extends TestCase {
	/**
	 * Run the listener on a fresh registration event.
	 *
	 * @return array{providers: array<string, object>, leaves: array<string, array{descriptor: LeafDescriptor, provider: mixed}>}
	 */
	private function register(): array {
		$providers = [
			'payments'  => (new ReflectionClass(PaymentRequestLeafProvider::class))->newInstanceWithoutConstructor(),
			'contracts' => (new ReflectionClass(ContractLeafProvider::class))->newInstanceWithoutConstructor(),
			'documents' => (new ReflectionClass(FinancialDocumentLeafProvider::class))->newInstanceWithoutConstructor(),
		];
		$listener = new PaymentRequestLeafRegistrationListener(
			provider: $providers['payments'],
			contracts: $providers['contracts'],
			documents: $providers['documents'],
		);
		$event = new RegisterLeafProvidersEvent();
		$listener->handle($event);

		$leaves = [];
		foreach ($event->getLeaves() as $leaf) {
			$leaves[$leaf['descriptor']->getId()] = $leaf;
		}

		return ['providers' => $providers, 'leaves' => $leaves];
	}//end register()

	/**
	 * Six leaves (three data providers, three panels), in registration order, each in the Finance group behind shillinq.
	 *
	 * @return void
	 */
	public function testRegistersTheSixFinanceLeaves(): void {
		$leaves = $this->register()['leaves'];

		self::assertSame(
			expected: [
				'shillinq-payment-requests',
				'shillinq-payment-requests-panel',
				'shillinq-contracts',
				'shillinq-financial-documents',
				'shillinq-financial-documents-panel',
				'shillinq-contracts-panel',
			],
			actual: array_keys(array: $leaves),
		);
		foreach ($leaves as $id => $leaf) {
			self::assertSame(expected: 'Finance', actual: $leaf['descriptor']->getGroup(), message: $id);
			self::assertSame(expected: 'shillinq', actual: $leaf['descriptor']->getRequiredApp(), message: $id);
		}
	}//end testRegistersTheSixFinanceLeaves()

	/**
	 * The data providers carry their provider; only payment requests need a permission.
	 *
	 * @return void
	 */
	public function testDataProvidersCarryTheirProviderAndPermission(): void {
		$run = $this->register();
		$leaves = $run['leaves'];

		$expected = [
			'shillinq-payment-requests'    => ['payments', 'Payment requests', 'CreditCardOutline', PaymentRequestLeafProviderInterface::ACTION_REQUEST],
			'shillinq-contracts'           => ['contracts', 'Contract', 'FileDocumentOutline', null],
			'shillinq-financial-documents' => ['documents', 'Financial documents', 'FileDocumentMultipleOutline', null],
		];
		foreach ($expected as $id => [$provider, $label, $icon, $permission]) {
			$descriptor = $leaves[$id]['descriptor'];
			self::assertSame(expected: [LeafDescriptor::KIND_DATA_PROVIDER], actual: $descriptor->getKinds(), message: $id);
			self::assertSame(expected: $label, actual: $descriptor->getLabel(), message: $id);
			self::assertSame(expected: $icon, actual: $descriptor->getIcon(), message: $id);
			self::assertSame(expected: $permission, actual: $descriptor->requiresPermission(), message: $id);
			self::assertSame(expected: $run['providers'][$provider], actual: $leaves[$id]['provider'], message: $id);
		}
	}//end testDataProvidersCarryTheirProviderAndPermission()

	/**
	 * The three panels mount on the declared panel surfaces and have no provider.
	 *
	 * @return void
	 */
	public function testPanelsMountOnThePanelSurfaces(): void {
		$leaves = $this->register()['leaves'];

		$expected = [
			PaymentRequestLeafRegistrationListener::PANEL_ID           => ['Payment requests', 'CreditCardOutline'],
			PaymentRequestLeafRegistrationListener::DOCUMENTS_PANEL_ID => ['Financial documents', 'FileDocumentMultipleOutline'],
			PaymentRequestLeafRegistrationListener::CONTRACT_PANEL_ID  => ['Contract', 'FileDocumentOutline'],
		];
		foreach ($expected as $id => [$label, $icon]) {
			$descriptor = $leaves[$id]['descriptor'];
			self::assertSame(expected: [LeafDescriptor::KIND_RENDER_SURFACE], actual: $descriptor->getKinds(), message: $id);
			self::assertSame(expected: LeafDescriptor::RENDER_MODE_MOUNT, actual: $descriptor->getRenderMode(), message: $id);
			self::assertSame(expected: PaymentRequestLeafRegistrationListener::PANEL_SURFACES, actual: $descriptor->getSurfaces(), message: $id);
			self::assertSame(expected: $label, actual: $descriptor->getLabel(), message: $id);
			self::assertSame(expected: $icon, actual: $descriptor->getIcon(), message: $id);
			self::assertNull(actual: $descriptor->requiresPermission(), message: $id);
			self::assertNull(actual: $leaves[$id]['provider'], message: $id);
		}
	}//end testPanelsMountOnThePanelSurfaces()

	/**
	 * Any other event registers nothing and asks no provider for anything.
	 *
	 * @return void
	 */
	public function testAForeignEventIsIgnored(): void {
		$payments = $this->createMock(PaymentRequestLeafProviderInterface::class);
		$payments->expects(self::never())->method(self::anything());
		$contracts = $this->createMock(\OCA\Shillinq\Kernel\Contracts\ContractLeafProviderInterface::class);
		$contracts->expects(self::never())->method(self::anything());
		$documents = $this->createMock(\OCA\Shillinq\Kernel\Contracts\FinancialDocumentLeafProviderInterface::class);
		$documents->expects(self::never())->method(self::anything());
		$event = new \OCP\EventDispatcher\Event();

		(new PaymentRequestLeafRegistrationListener(provider: $payments, contracts: $contracts, documents: $documents))->handle($event);

		self::assertFalse($event->isPropagationStopped());
	}//end testAForeignEventIsIgnored()
}//end class
