<?php

/**
 * ExtractionCorrectionGuardTest — who may correct an extracted receipt or invoice draft, and when it is refused.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Extraction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/receipt-extraction-consume/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Extraction;

use OCA\Shillinq\Kernel\Contracts\AdministrationContextServiceInterface;
use OCA\Shillinq\Kernel\Contracts\SupplierInvoiceChecksInterface;
use OCA\Shillinq\Service\Extraction\ExtractionCorrectionGuard;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Covers OCA\Shillinq\Service\Extraction\ExtractionCorrectionGuard.
 */
final class ExtractionCorrectionGuardTest extends TestCase {

	/**
	 * Build the guard with a signed-in user and fixtures.
	 *
	 * @param string|null          $uid       The signed-in user, or null when nobody is.
	 * @param array<string, mixed> $context   What the administration context answers to buildContext().
	 * @param bool                 $canAccess Whether the user can access the draft's administration.
	 * @param string|null          $duplicate The id of a duplicate invoice, or null.
	 * @param mixed                $found     What the object service finds, or a Throwable to throw.
	 *
	 * @return ExtractionCorrectionGuard
	 */
	private function guard(?string $uid='u-1', array $context=[], bool $canAccess=true, ?string $duplicate=null, mixed $found=null): ExtractionCorrectionGuard {
		$session = $this->createMock(IUserSession::class);
		if ($uid === null) {
			$session->method('getUser')->willReturn(null);
		} else {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			$session->method('getUser')->willReturn($user);
		}

		$administrations = $this->createMock(AdministrationContextServiceInterface::class);
		$administrations->method('buildContext')->willReturn($context);
		$administrations->method('canAccess')->willReturn($canAccess);

		$checks = $this->createMock(SupplierInvoiceChecksInterface::class);
		$checks->method('duplicateOf')->willReturn($duplicate);

		$objectService = new class($found) {

			public function __construct(private mixed $found) {
			}

			public function setRegister(string $register): static {
				return $this;
			}

			public function setSchema(string $schema): static {
				return $this;
			}

			public function find(string $id, mixed ...$rest): mixed {
				if ($this->found instanceof \Throwable) {
					throw $this->found;
				}

				return $this->found;
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objectService);

		return new ExtractionCorrectionGuard($checks, $administrations, $session, $container);
	}

	public function testAnotherSchemaIsNotRefusedAsAReceipt(): void {
		$this->assertNull($this->guard()->receiptRefusal('Contract', 'x', []));
	}

	public function testABookkeeperOfTheAdministrationMayChangeAReceipt(): void {
		$context = ['administrations' => [['administrationId' => 'adm-1', 'role' => 'boekhouder']]];

		$this->assertNull($this->guard(context: $context)->receiptRefusal('Receipt', 'r-1', ['administrationId' => 'adm-1']));
	}

	public function testAnOrdinaryMemberOfTheAdministrationMayNotChangeSomeoneElsesReceipt(): void {
		$context = ['administrations' => [['administrationId' => 'adm-1', 'role' => 'medewerker']]];

		$refusal = $this->guard(context: $context, found: ['id' => 'r-1', 'owner' => 'u-2'])->receiptRefusal('Receipt', 'r-1', ['administrationId' => 'adm-1']);

		$this->assertSame(403, $refusal->getStatus());
		$this->assertStringContainsString('Only the employee who submitted this receipt', $refusal->getData()['error']);
	}

	public function testABookkeeperRoleInAnotherAdministrationDoesNotCount(): void {
		$context = ['administrations' => [['administrationId' => 'adm-2', 'role' => 'controller']]];

		$refusal = $this->guard(context: $context)->receiptRefusal('Receipt', 'r-1', ['administrationId' => 'adm-1']);

		$this->assertSame(403, $refusal->getStatus());
	}

	public function testTheEmployeeWhoSubmittedAReceiptMayChangeIt(): void {
		$this->assertNull($this->guard(found: ['id' => 'r-1', '@self' => ['owner' => 'u-1']])->receiptRefusal('Receipt', 'r-1', ['administrationId' => 'adm-1']));
		$this->assertNull($this->guard(found: ['id' => 'r-1', 'owner' => 'u-1'])->receiptRefusal('Receipt', 'r-1', []));
	}

	public function testNobodySignedInOrAnUnreadableReceiptIsRefused(): void {
		$this->assertSame(403, $this->guard(uid: null)->receiptRefusal('Receipt', 'r-1', [])->getStatus());
		$this->assertSame(403, $this->guard(found: new \RuntimeException('down'))->receiptRefusal('Receipt', 'r-1', [])->getStatus());
	}

	public function testAnInvoiceThatIsNotPendingReviewIsRefusedAsConfirmed(): void {
		$refusal = $this->guard()->invoiceRefusal('SupplierInvoice', ['extractionStatus' => 'confirmed'], []);

		$this->assertSame(409, $refusal->getStatus());
		$this->assertSame('This invoice is already confirmed.', $refusal->getData()['error']);
	}

	public function testAPendingInvoiceWithADuplicateNumberIsRefused(): void {
		$existing = ['id' => 'i-1', 'extractionStatus' => 'pending-review', 'administrationId' => 'adm-1', 'supplierId' => 's-1'];

		$refusal = $this->guard(duplicate: 'i-0')->invoiceRefusal('SupplierInvoice', $existing, ['invoiceNumber' => 'F-1']);

		$this->assertSame(409, $refusal->getStatus());
		$this->assertSame('This invoice number already exists for this supplier', $refusal->getData()['error']);
	}

	public function testAPendingInvoiceWithoutADuplicateOrOfAnotherSchemaPasses(): void {
		$existing = ['id' => 'i-1', 'extractionStatus' => 'pending-review'];

		$this->assertNull($this->guard()->invoiceRefusal('SupplierInvoice', $existing, ['invoiceNumber' => 'F-1']));
		$this->assertNull($this->guard()->invoiceRefusal('Receipt', ['extractionStatus' => 'confirmed'], []));
	}

	public function testADraftWithoutASchemaOrIdIsNotFound(): void {
		$this->assertSame(404, $this->guard()->guardDraftAccess('', 'd-1')->getStatus());
		$this->assertSame(404, $this->guard()->guardDraftAccess('Receipt', '')->getStatus());
	}

	public function testADraftThatDoesNotExistOrBelongsToAnotherTenantIsAMaskedNotFound(): void {
		$missing = $this->guard(found: null)->guardDraftAccess('Receipt', 'd-1');
		$foreign = $this->guard(canAccess: false, found: ['id' => 'd-1', 'administrationId' => 'adm-9'])->guardDraftAccess('Receipt', 'd-1');

		$this->assertSame(404, $missing->getStatus());
		$this->assertSame(404, $foreign->getStatus());
		$this->assertSame($missing->getData(), $foreign->getData(), 'a foreign draft is not told apart from a missing one');
	}

	public function testADraftOfAnAccessibleAdministrationPasses(): void {
		$this->assertNull($this->guard(found: ['id' => 'd-1', 'administrationId' => 'adm-1'])->guardDraftAccess('Receipt', 'd-1'));
		$this->assertNull($this->guard()->tenantRefusal(['administrationId' => 'adm-1']));
		$this->assertSame(404, $this->guard()->tenantRefusal(null)->getStatus());
	}

	public function testAnObjectIsFoundByIdAndAFailureIsNull(): void {
		$this->assertSame(['id' => 'd-1'], $this->guard(found: ['id' => 'd-1'])->findById('Receipt', 'd-1'));
		$this->assertNull($this->guard(found: new \RuntimeException('down'))->findById('Receipt', 'd-1'));
	}
}
