<?php

/**
 * Tests for InvoiceDocuments.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-customer-opens-the-papers-of-her-invoice-on-the-portal
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Portal;

use OCA\Shillinq\Portal\InvoiceDocuments;
use OCA\Shillinq\Portal\PortalContributionProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * The papers of one invoice: OpenRegister's released files, shaped for portaliq.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-customer-opens-the-papers-of-her-invoice-on-the-portal
 */
class InvoiceDocumentsTest extends TestCase {
	/**
	 * A file node as OpenRegister lists it.
	 *
	 * @param int    $id    The file id.
	 * @param string $name  The file name.
	 * @param int    $mtime The last change.
	 * @param string $mime  The mime type.
	 *
	 * @return object
	 */
	private function node(int $id, string $name, int $mtime, string $mime='application/pdf'): object {
		return new class($id, $name, $mtime, $mime) {
			/**
			 * @param int    $id    The id.
			 * @param string $name  The name.
			 * @param int    $mtime The last change.
			 * @param string $mime  The mime type.
			 */
			public function __construct(private int $id, private string $name, private int $mtime, private string $mime) {
			}

			/** @return int */
			public function getId(): int {
				return $this->id;
			}

			/** @return string */
			public function getName(): string {
				return $this->name;
			}

			/** @return int */
			public function getMTime(): int {
				return $this->mtime;
			}

			/** @return string */
			public function getMimetype(): string {
				return $this->mime;
			}

			/** @return int */
			public function getSize(): int {
				return 2350;
			}
		};
	}//end node()

	/**
	 * A container whose file service answers $files, and records what it was asked.
	 *
	 * @param mixed                    $files What getFiles answers, or a Throwable to throw.
	 * @param array<int, array<mixed>> $calls Filled with the getFiles arguments.
	 *
	 * @return ContainerInterface
	 */
	private function container(mixed $files, array &$calls): ContainerInterface {
		$service = new class($files, $calls) {
			/**
			 * @param mixed                    $files The answer.
			 * @param array<int, array<mixed>> $calls The calls.
			 */
			public function __construct(private mixed $files, private array &$calls) {
			}

			/**
			 * @param string    $object          The object id.
			 * @param bool|null $sharedFilesOnly Only shared files.
			 *
			 * @return mixed
			 */
			public function getFiles(string $object, ?bool $sharedFilesOnly=false): mixed {
				$this->calls[] = [$object, $sharedFilesOnly];
				if ($this->files instanceof \Throwable) {
					throw $this->files;
				}

				return $this->files;
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($service);

		return $container;
	}//end container()

	/**
	 * Only the shared files are asked for; each reads as portaliq's entry, oldest first.
	 *
	 * @return void
	 */
	public function testTheReleasedFilesReadAsEntriesOldestFirst(): void {
		$calls   = [];
		$mtime   = mktime(12, 0, 0, 11, 7, 2026);
		$files   = [
			$this->node(id: 12, name: 'Factuur VF-2026-0288.pdf', mtime: ($mtime + 60)),
			$this->node(id: 11, name: 'Betaalbewijs aanbetaling VF-2026-0288.pdf', mtime: $mtime),
		];
		$entries = (new InvoiceDocuments(container: $this->container(files: $files, calls: $calls)))->forInvoice(invoiceId: 'inv-1');

		$this->assertSame([['inv-1', true]], $calls);
		$this->assertSame(['Betaalbewijs aanbetaling VF-2026-0288', 'Factuur VF-2026-0288'], array_column($entries, 'title'));
		$this->assertSame(
			[
				'id' => '11',
				'title' => 'Betaalbewijs aanbetaling VF-2026-0288',
				'kind' => 'PDF',
				'date' => '2026-11-07',
				'file' => ['register' => 'shillinq', 'schema' => 'ARInvoice', 'id' => 'inv-1', 'fileId' => '11'],
				'mimeType' => 'application/pdf',
				'size' => 2350,
			],
			$entries[0]
		);
	}//end testTheReleasedFilesReadAsEntriesOldestFirst()

	/**
	 * A sent invoice's papers are its pdf and its UBL file, the UBL file as `application/xml`.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/sales-invoice-ubl-file/specs/portal-contribution/spec.md#requirement-a-sent-sales-invoice-carries-its-ubl-file
	 */
	public function testASentInvoiceListsItsPdfAndItsUblFile(): void {
		$calls   = [];
		$mtime   = mktime(12, 0, 0, 11, 7, 2026);
		$files   = [
			$this->node(id: 21, name: 'Factuur-2026-0412.xml', mtime: ($mtime + 86400), mime: 'application/xml'),
			$this->node(id: 20, name: 'Factuur-2026-0412.pdf', mtime: $mtime),
		];
		$entries = (new InvoiceDocuments(container: $this->container(files: $files, calls: $calls)))->forInvoice(invoiceId: 'inv-1');

		$this->assertSame([['inv-1', true]], $calls);
		$this->assertSame(['application/pdf', 'application/xml'], array_column($entries, 'mimeType'));
		$this->assertSame(['20', '21'], array_column($entries, 'id'));
		$this->assertSame(['Factuur-2026-0412', 'Factuur-2026-0412'], array_column($entries, 'title'));
		$this->assertSame(['PDF', 'UBL'], array_column($entries, 'kind'), 'each paper names its own kind');
	}//end testASentInvoiceListsItsPdfAndItsUblFile()

	/**
	 * An invoice with no UBL file (a draft never gets one) lists no UBL kind.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/invoice-papers-name-their-kind/specs/portal-contribution/spec.md#requirement-each-paper-of-an-invoice-names-its-kind
	 */
	public function testAnInvoiceWithoutAUblFileListsNoUblKind(): void {
		$calls   = [];
		$files   = [$this->node(id: 30, name: 'Factuur-2026-0413.pdf', mtime: mktime(12, 0, 0, 11, 7, 2026))];
		$entries = (new InvoiceDocuments(container: $this->container(files: $files, calls: $calls)))->forInvoice(invoiceId: 'inv-2');

		$this->assertSame(['PDF'], array_column($entries, 'kind'));
	}//end testAnInvoiceWithoutAUblFileListsNoUblKind()

	/**
	 * The kind follows the mime type or the extension, and anything else gets no badge.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/invoice-papers-name-their-kind/specs/portal-contribution/spec.md#requirement-each-paper-of-an-invoice-names-its-kind
	 */
	public function testTheKindFollowsTheMimeTypeOrTheExtension(): void {
		$calls   = [];
		$mtime   = mktime(12, 0, 0, 11, 7, 2026);
		$files   = [
			$this->node(id: 1, name: 'a.pdf', mtime: $mtime, mime: 'application/octet-stream'),
			$this->node(id: 2, name: 'b', mtime: ($mtime + 1), mime: 'text/xml'),
			$this->node(id: 3, name: 'c.XML', mtime: ($mtime + 2), mime: 'application/octet-stream'),
			$this->node(id: 4, name: 'd.png', mtime: ($mtime + 3), mime: 'image/png'),
		];
		$entries = (new InvoiceDocuments(container: $this->container(files: $files, calls: $calls)))->forInvoice(invoiceId: 'inv-3');

		$this->assertSame(['PDF', 'UBL', 'UBL', 'document'], array_column($entries, 'kind'));
	}//end testTheKindFollowsTheMimeTypeOrTheExtension()

	/**
	 * A failing read, no OpenRegister, no id and anything but a file answer nothing.
	 *
	 * @return void
	 */
	public function testAFailureAnswersNothing(): void {
		$calls = [];
		$this->assertSame([], (new InvoiceDocuments(container: $this->container(files: new RuntimeException('no folder'), calls: $calls)))->forInvoice(invoiceId: 'inv-1'));
		$this->assertSame([], (new InvoiceDocuments(container: $this->container(files: ['not a node'], calls: $calls)))->forInvoice(invoiceId: 'inv-1'));
		$this->assertSame([], (new InvoiceDocuments())->forInvoice(invoiceId: 'inv-1'));
		$this->assertSame([], (new InvoiceDocuments(container: $this->container(files: [], calls: $calls)))->forInvoice(invoiceId: ''));
	}//end testAFailureAnswersNothing()

	/**
	 * The customer's invoices declare the provider, and their page lists the papers under the detail.
	 *
	 * @return void
	 */
	public function testTheInvoicesPageListsThePapersOfTheOpenInvoice(): void {
		$manifest    = (new PortalContributionProvider())->getContribution(['audience' => 'customer']);
		$collections = array_column($manifest['collections'], null, 'id');
		$pages       = array_column($manifest['pages'], null, 'id');

		$this->assertSame(
			[
				'label' => 'Documents',
				'provider' => 'invoiceDocuments',
				'year' => ['dateField' => 'invoiceDate', 'mimeType' => 'application/pdf'],
			],
			$collections['salesInvoices']['documents']
		);
		$this->assertSame(
			[
				['type' => 'collection', 'collection' => 'salesInvoices'],
				['type' => 'detail', 'collection' => 'salesInvoices'],
				['type' => 'documents', 'collection' => 'salesInvoices', 'label' => 'Documents'],
				[
					'type' => 'documents',
					'collection' => 'salesInvoices',
					'label' => 'Proofs of payment',
					'eachRecord' => true,
					'together' => true,
					'rowWhen' => ['field' => 'lifecycleState', 'in' => ['paid']],
				],
			],
			$pages['salesInvoices']['blocks']
		);
		$this->assertSame([], (new PortalContributionProvider())->invoiceDocuments(invoiceId: 'inv-1'));
	}//end testTheInvoicesPageListsThePapersOfTheOpenInvoice()
	/**
	 * A dot-file keeps its whole name as title; a nameless file and one whose getters fail are left out.
	 *
	 * @return void
	 */
	public function testOddFilesAreTitledOrLeftOut(): void {
		$calls    = [];
		$dotFile  = $this->node(id: 21, name: '.pdf', mtime: mktime(12, 0, 0, 11, 7, 2026));
		$nameless = $this->node(id: 22, name: '', mtime: mktime(12, 0, 0, 11, 7, 2026));
		$broken   = new class {
			public function getId(): int {
				throw new RuntimeException('node gone');
			}

			public function getMimetype(): string {
				return 'application/pdf';
			}
		};

		$entries = (new InvoiceDocuments(container: $this->container(files: [$dotFile, $nameless, $broken], calls: $calls)))->forInvoice(invoiceId: 'inv-1');

		$this->assertCount(1, $entries);
		$this->assertSame('21', $entries[0]['id']);
		$this->assertSame('.pdf', $entries[0]['title']);
	}//end testOddFilesAreTitledOrLeftOut()
}//end class
