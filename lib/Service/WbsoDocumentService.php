<?php

/**
 * WBSO Document Service
 *
 * The Bookkeeping > Documents list reads the administration's financial
 * documents (quotes, invoices, payment requests, payouts) in the row shape
 * the financial-documents panel already uses. The register holds no
 * separate Document schema; documents are issued in their own pages and
 * kept under the Archiefwet retention schedule, so this service only reads.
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
 * @spec openspec/changes/archive/2026-12-07-wbso-lists-read-the-ledger/tasks.md#task-1.2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Kernel\Contracts\FinancialDocumentRowsInterface;
use OCA\Shillinq\Kernel\Contracts\WbsoDocumentServiceInterface;
use OCA\Shillinq\Support\RegisterSlug;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\IAppConfig;

/**
 * Reads financial documents in the Documents list shape.
 *
 * @spec openspec/changes/archive/2026-12-07-wbso-lists-read-the-ledger/tasks.md#task-1.2
 */
class WbsoDocumentService implements WbsoDocumentServiceInterface {
	/**
	 * The document types a list can be filtered on.
	 *
	 * @var array<int,string>
	 */
	public const TYPES = ['quote', 'invoice', 'credit-note', 'payment-request', 'payout'];

	/**
	 * Rows per page.
	 *
	 * @var integer
	 */
	private const PAGE = 200;

	/**
	 * A ceiling on pages, so a store that ignores `offset` cannot loop forever.
	 *
	 * @var integer
	 */
	private const MAX_PAGES = 50;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig App config, for the register slug.
	 * @param ObjectServiceInterface $objectService OpenRegister object service.
	 * @param FinancialDocumentRowsInterface $rows The one row shape of a financial document.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ObjectServiceInterface $objectService,
		private readonly FinancialDocumentRowsInterface $rows,
	) {
	}//end __construct()

	/**
	 * The administration's financial documents in the list shape.
	 *
	 * @param string $administrationId Administration scope.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/changes/archive/2026-12-07-wbso-lists-read-the-ledger/tasks.md#task-1.2
	 */
	public function getDocumentsByAdministration(string $administrationId): array {
		$documents = [];
		foreach (FinancialDocumentFinder::SCHEMAS as $schema) {
			foreach ($this->all(schema: $schema, administrationId: $administrationId) as $document) {
				$documents[] = $this->shape(row: $this->rows->row(schema: $schema, document: $document));
			}
		}

		return $documents;

	}//end getDocumentsByAdministration()

	/**
	 * The administration's financial documents of one type.
	 *
	 * @param string $administrationId Administration scope.
	 * @param string $type One of self::TYPES.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @throws InvalidArgumentException When the type is not one of self::TYPES.
	 *
	 * @spec openspec/changes/archive/2026-12-07-wbso-lists-read-the-ledger/tasks.md#task-1.2
	 */
	public function getDocumentsByType(string $administrationId, string $type): array {
		if (in_array($type, self::TYPES, true) === false) {
			throw new InvalidArgumentException('type must be one of: ' . implode(', ', self::TYPES));
		}

		return array_values(
			array_filter(
				$this->getDocumentsByAdministration(administrationId: $administrationId),
				static fn (array $row): bool => $row['documentType'] === $type
			)
		);

	}//end getDocumentsByType()

	/**
	 * One financial document of the administration, by id or number.
	 *
	 * @param string $administrationId Administration scope.
	 * @param string $documentId The id or document number.
	 *
	 * @return array<string,mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-12-07-wbso-lists-read-the-ledger/tasks.md#task-1.2
	 */
	public function getDocument(string $administrationId, string $documentId): ?array {
		foreach ($this->getDocumentsByAdministration(administrationId: $administrationId) as $row) {
			if ($row['id'] === $documentId || ($row['documentNumber'] !== '' && $row['documentNumber'] === $documentId)) {
				return $row;
			}
		}

		return null;

	}//end getDocument()

	/**
	 * A financial-document row in the list shape.
	 *
	 * @param array<string,mixed> $row The row FinancialDocumentRows gives.
	 *
	 * @return array<string,mixed>
	 */
	private function shape(array $row): array {
		return [
			'id' => (string)$row['id'],
			'documentNumber' => (string)$row['number'],
			'documentType' => (string)$row['kind'],
			'documentDate' => (string)$row['issuedOn'],
			'status' => (string)$row['status'],
			'amount' => $row['amount'],
			'currency' => (string)$row['currency'],
			'fileReference' => (string)$row['path'],
		];

	}//end shape()

	/**
	 * Every document of a schema in the administration, page by page.
	 *
	 * @param string $schema The schema.
	 * @param string $administrationId The administration.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function all(string $schema, string $administrationId): array {
		$scoped = $this->objectService->setRegister(RegisterSlug::fromConfig(config: $this->appConfig))->setSchema($schema);

		$kept = [];
		for ($page = 0; $page < self::MAX_PAGES; $page++) {
			$rows = $scoped->findAll(
				['filters' => ['administrationId' => $administrationId], 'limit' => self::PAGE, 'offset' => ($page * self::PAGE)]
			);
			foreach ($rows as $row) {
				$record = ObjectIdentifier::recordWithId(candidate: $row);
				if ($record !== null && (string)($record['id'] ?? '') !== '') {
					$kept[] = $record;
				}
			}

			if (count($rows) < self::PAGE) {
				break;
			}
		}

		return $kept;

	}//end all()
}//end class
