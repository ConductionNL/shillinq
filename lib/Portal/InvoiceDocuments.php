<?php

/**
 * Shillinq Invoice Documents
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Portal
 * @package  OCA\Shillinq\Portal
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

namespace OCA\Shillinq\Portal;

use Psr\Container\ContainerInterface;
use Throwable;

/**
 * The papers a customer may open on one of her invoices: the files on the
 * invoice that the organisation released, which is what publishing a file in
 * OpenRegister does (a share). The invoice as a pdf and a proof of payment
 * are such files; an internal note in the same folder is never listed.
 *
 * Portaliq calls this only after it proved the invoice is the customer's,
 * never sends the `file` reference to the browser, and streams only an entry
 * this returned.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-customer-opens-the-papers-of-her-invoice-on-the-portal
 */
final class InvoiceDocuments {
	/**
	 * OpenRegister's file service.
	 */
	private const FILE_SERVICE = 'OCA\\OpenRegister\\Service\\FileService';

	/**
	 * The register and schema the invoices live in.
	 */
	private const REGISTER = 'shillinq';

	private const SCHEMA = 'ARInvoice';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface|null $container Hands out OpenRegister's file service.
	 */
	public function __construct(
		private readonly ?ContainerInterface $container=null,
	) {
	}//end __construct()

	/**
	 * The released files on one invoice, oldest first, each as portaliq's
	 * documents entry: `{id, title, date, file, mimeType?, size?}`. Empty when
	 * OpenRegister is not there, the invoice has no folder or a read fails.
	 *
	 * @param string $invoiceId The invoice, already proven to be the customer's.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-customer-opens-the-papers-of-her-invoice-on-the-portal
	 */
	public function forInvoice(string $invoiceId): array {
		if ($invoiceId === '' || $this->container === null) {
			return [];
		}

		try {
			$files = $this->container->get(self::FILE_SERVICE)->getFiles(object: $invoiceId, sharedFilesOnly: true);
		} catch (Throwable) {
			return [];
		}

		$entries = [];
		foreach ((array) $files as $file) {
			$entry = $this->entryOf(file: $file, invoiceId: $invoiceId);
			if ($entry !== null) {
				$entries[] = $entry;
			}
		}

		usort($entries, static fn (array $a, array $b): int => [$a['date'], $a['title']] <=> [$b['date'], $b['title']]);

		return $entries;
	}//end forInvoice()

	/**
	 * One file as a documents entry, titled by its name without the
	 * extension and dated by its last change; null for anything but a file.
	 *
	 * @param mixed  $file      A node OpenRegister listed.
	 * @param string $invoiceId The invoice.
	 *
	 * @return array<string, mixed>|null
	 */
	private function entryOf(mixed $file, string $invoiceId): ?array {
		if (is_object($file) === false || method_exists($file, 'getMimetype') === false) {
			return null;
		}

		try {
			$fileId = (string) $file->getId();
			$name   = (string) $file->getName();
			$entry = [
				'id' => $fileId,
				'title' => $this->titleOf(name: $name),
				'kind' => 'document',
				'date' => date('Y-m-d', (int) $file->getMTime()),
				'file' => [
					'register' => self::REGISTER,
					'schema' => self::SCHEMA,
					'id' => $invoiceId,
					'fileId' => $fileId,
				],
				'mimeType' => (string) $file->getMimetype(),
				'size' => (int) $file->getSize(),
			];
		} catch (Throwable) {
			return null;
		}

		if ($fileId === '' || $name === '') {
			return null;
		}

		return $entry;
	}//end entryOf()

	/**
	 * The file name without its extension, the full name when that leaves nothing.
	 *
	 * @param string $name The file name.
	 *
	 * @return string The display title.
	 */
	private function titleOf(string $name): string {
		$title = pathinfo($name, PATHINFO_FILENAME);
		if ($title === '') {
			return $name;
		}

		return $title;
	}//end titleOf()
}//end class
