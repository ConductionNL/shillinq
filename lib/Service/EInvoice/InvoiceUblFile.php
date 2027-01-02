<?php

/**
 * Shillinq Invoice UBL File
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\Shillinq\Service\EInvoice
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/sales-invoice-ubl-file/specs/portal-contribution/spec.md#requirement-a-sent-sales-invoice-carries-its-ubl-file
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\EInvoice;

use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Stores a sent sales invoice's UBL 2.1 file (Peppol BIS Billing 3.0) on the
 * invoice itself, shared, so the customer can open it beside the pdf on the
 * portal and load it into her own bookkeeping.
 *
 * Only a sent invoice gets one: a draft or an invoice waiting for approval
 * is not the customer's yet. An invoice that already names its file keeps it.
 *
 * @spec openspec/changes/sales-invoice-ubl-file/specs/portal-contribution/spec.md#requirement-a-sent-sales-invoice-carries-its-ubl-file
 */
final class InvoiceUblFile {
	/**
	 * The lifecycle states of a sent invoice.
	 *
	 * @var array<int, string>
	 */
	public const SENT_STATES = ['issued', 'overdue', 'disputed', 'paid'];

	/**
	 * OpenRegister's file service.
	 */
	private const FILE_SERVICE = 'OCA\\OpenRegister\\Service\\FileService';

	/**
	 * Constructor.
	 *
	 * @param ArInvoiceUblMapper      $ublMapper  Renders the invoice as UBL.
	 * @param ContainerInterface|null $container  Hands out OpenRegister's file service.
	 * @param LoggerInterface|null    $logger     A file that could not be stored.
	 * @param InvoiceXmlProfile|null  $xmlProfile Picks UBL or Factur-X CII; without it the file is UBL.
	 */
	public function __construct(
		private readonly ArInvoiceUblMapper $ublMapper,
		private readonly ?ContainerInterface $container=null,
		private readonly ?LoggerInterface $logger=null,
		private readonly ?InvoiceXmlProfile $xmlProfile=null,
	) {
	}//end __construct()

	/**
	 * Whether the invoice is sent, so its UBL file may exist.
	 *
	 * @param array<string, mixed> $invoice The ARInvoice.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/sales-invoice-ubl-file/specs/portal-contribution/spec.md#requirement-a-sent-sales-invoice-carries-its-ubl-file
	 */
	public function isSent(array $invoice): bool {
		return in_array((string) ($invoice['lifecycleState'] ?? ''), self::SENT_STATES, true);
	}//end isSent()

	/**
	 * The file name of the invoice's UBL file: `Factuur-<invoiceNumber>.xml`,
	 * matching the pdf's `Factuur-<invoiceNumber>.pdf`.
	 *
	 * @param array<string, mixed> $invoice The ARInvoice.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/sales-invoice-ubl-file/specs/portal-contribution/spec.md#requirement-a-sent-sales-invoice-carries-its-ubl-file
	 */
	public function fileNameOf(array $invoice): string {
		return 'Factuur-' . (string) ($invoice['invoiceNumber'] ?? '') . '.xml';
	}//end fileNameOf()

	/**
	 * The invoice as an XML document: NLCIUS UBL 2.1, or Factur-X EN 16931 CII
	 * when the profile setting says so. The mappers render issued invoices;
	 * an overdue, disputed or paid invoice is an issued one later in its life,
	 * so its document is made as issued.
	 *
	 * @param array<string, mixed> $invoice The ARInvoice.
	 *
	 * @return string The invoice XML.
	 *
	 * @spec openspec/changes/sales-invoice-ubl-file/specs/portal-contribution/spec.md#requirement-a-sent-sales-invoice-carries-its-ubl-file
	 * @spec openspec/changes/facturx-cii-invoice-output/specs/bookkeeping-einvoicing-ubl-peppol/spec.md
	 */
	public function xmlOf(array $invoice): string {
		$asIssued = $invoice;
		$asIssued['lifecycleState'] = ArInvoiceUblMapper::REQUIRED_LIFECYCLE_STATE;

		if ($this->xmlProfile !== null) {
			return $this->xmlProfile->render(arInvoice: $asIssued);
		}

		return $this->ublMapper->toNlciusXml(arInvoice: $asIssued);
	}//end xmlOf()

	/**
	 * Store and share the UBL file on a sent invoice, and answer what its
	 * `ublRef` should be: the stored file's id, the reference it already
	 * has, or '' when the invoice is not sent or the file could not be stored.
	 *
	 * @param array<string, mixed> $invoice The ARInvoice.
	 *
	 * @return string The `ublRef`.
	 *
	 * @spec openspec/changes/sales-invoice-ubl-file/specs/portal-contribution/spec.md#requirement-a-sent-sales-invoice-carries-its-ubl-file
	 */
	public function store(array $invoice): string {
		$existing = trim((string) ($invoice['ublRef'] ?? ''));
		if ($existing !== '') {
			return $existing;
		}

		if ($this->canWrite(invoice: $invoice) === false) {
			return '';
		}

		return $this->write(invoice: $invoice);
	}//end store()

	/**
	 * Whether a file can be written for this invoice: it has an id, it is sent, and OpenRegister is there.
	 *
	 * @param array<string, mixed> $invoice The ARInvoice.
	 *
	 * @return bool
	 */
	private function canWrite(array $invoice): bool {
		return (string) ($invoice['id'] ?? '') !== '' && $this->container !== null && $this->isSent(invoice: $invoice) === true;
	}//end canWrite()

	/**
	 * Write and share the UBL file on the invoice, and answer its file id; '' when it could not be stored.
	 *
	 * @param array<string, mixed> $invoice The sent ARInvoice.
	 *
	 * @return string The file id.
	 */
	private function write(array $invoice): string {
		try {
			return (string) $this->addSharedFile(invoice: $invoice)->getId();
		} catch (Throwable $e) {
			$this->logger?->warning(
				'Shillinq: invoice UBL file not stored',
				['invoiceNumber' => ($invoice['invoiceNumber'] ?? ''), 'exception' => $e->getMessage()]
			);
			return '';
		}
	}//end write()

	/**
	 * Add the invoice's UBL file to it through OpenRegister's file service, shared.
	 *
	 * @param array<string, mixed> $invoice The sent ARInvoice.
	 *
	 * @return object The stored file node.
	 */
	private function addSharedFile(array $invoice): object {
		return $this->container->get(self::FILE_SERVICE)->addFile(
			objectEntity: (string) $invoice['id'],
			fileName: $this->fileNameOf(invoice: $invoice),
			content: $this->xmlOf(invoice: $invoice),
			share: true
		);
	}//end addSharedFile()
}//end class
