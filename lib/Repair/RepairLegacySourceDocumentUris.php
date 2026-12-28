<?php

/**
 * RepairLegacySourceDocumentUris
 *
 * @category Repair
 * @package  OCA\Shillinq\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/bookkeeping-document-attachment-integration/spec.md#requirement-req-da-002-the-fk-uri-shall-conform-to-the-docudeskattachmentsuuidfilename-scheme-external-sources-use-a-stable-uri
 */

declare(strict_types=1);

namespace OCA\Shillinq\Repair;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Shillinq\Kernel\Contracts\RegisterLocationInterface;
use OCA\Shillinq\Kernel\Contracts\SourceDocumentAttachmentLookupInterface;
use OCA\Shillinq\Kernel\Support\ReadsSourceRowsInBatches;
use OCA\Shillinq\Repair\Support\LegacySourceDocumentUri;
use OCA\Shillinq\Util\ObjectIdentifier;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Rewrites or moves aside the old `docudesk://files/...` source-document links, so those records save again.
 */
class RepairLegacySourceDocumentUris implements IRepairStep {
	use ReadsSourceRowsInBatches;

	/**
	 * The schemas that carry `sourceDocumentUri`.
	 */
	private const SCHEMAS = ['APInvoice', 'APTransaction', 'ARInvoice', 'BankStatement'];

	/**
	 * Constructor.
	 *
	 * @param RegisterLocationInterface               $settingsService Where the register lives.
	 * @param LoggerInterface                         $logger          Logs a schema the repair could not read.
	 * @param ObjectServiceInterface                  $objectService   Reads and saves the records.
	 * @param SourceDocumentAttachmentLookupInterface $attachments     Maps an old files path to its attachment.
	 * @param LegacySourceDocumentUri                 $uri             Decides per record.
	 */
	public function __construct(
		private readonly RegisterLocationInterface $settingsService,
		private readonly LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
		private readonly SourceDocumentAttachmentLookupInterface $attachments,
		private readonly LegacySourceDocumentUri $uri = new LegacySourceDocumentUri(),
	) {
	}//end __construct()

	/**
	 * The step's name.
	 *
	 * @return string The name.
	 */
	public function getName(): string {
		return 'Shillinq: bring old docudesk files links on source documents to the attachment form, or keep them aside';
	}//end getName()

	/**
	 * Repair every record of the four schemas and report what changed.
	 *
	 * @param IOutput $output The upgrade output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-document-attachment-integration/spec.md#requirement-req-da-002-the-fk-uri-shall-conform-to-the-docudeskattachmentsuuidfilename-scheme-external-sources-use-a-stable-uri
	 */
	public function run(IOutput $output): void {
		$counts = [LegacySourceDocumentUri::REWRITTEN => 0, LegacySourceDocumentUri::MOVED_ASIDE => 0];
		$registerSlug = $this->settingsService->getRegisterSlug();
		foreach (self::SCHEMAS as $schema) {
			try {
				foreach ($this->readAllRows(objectService: $this->objectService, registerSlug: $registerSlug, schema: $schema) as $row) {
					$outcome = $this->repairRow(row: $row, target: new ObjectFindTarget(register: $registerSlug, schema: $schema));
					if ($outcome !== null) {
						$counts[$outcome]++;
					}
				}
			} catch (Throwable $e) {
				$output->warning('Shillinq: the source document links of '.$schema.' were not repaired: '.$e->getMessage());
				$this->logger->warning('Shillinq: source document link repair failed', ['schema' => $schema, 'exception' => $e->getMessage()]);
			}//end try
		}//end foreach

		$output->info(
			sprintf(
				'Shillinq: %d old source document link(s) rewritten to an attachment, %d kept aside and cleared.',
				$counts[LegacySourceDocumentUri::REWRITTEN],
				$counts[LegacySourceDocumentUri::MOVED_ASIDE]
			)
		);
	}//end run()

	/**
	 * Repair one record and save it when it changed.
	 *
	 * @param mixed            $row    The stored row.
	 * @param ObjectFindTarget $target Its register and schema.
	 *
	 * @return string|null The outcome, or null when the record needed nothing.
	 */
	private function repairRow(mixed $row, ObjectFindTarget $target): ?string {
		$uuid = ObjectIdentifier::resolve(saved: $row);
		if ($uuid === '') {
			return null;
		}

		[$record, $outcome] = $this->uri->repaired(
			record: $this->rowPayload(row: $row),
			resolve: fn (string $path): ?string => $this->attachments->attachmentFor(filesPath: $path)
		);
		if ($outcome === null) {
			return null;
		}

		$this->objectService->saveObject(
			object: array_filter($record, static fn ($key): bool => $key !== 'id' && str_starts_with((string) $key, '@') === false, ARRAY_FILTER_USE_KEY),
			options: new ObjectSaveOptions(target: $target, uuid: $uuid),
			_rbac: false,
			_multitenancy: false
		);
		return $outcome;
	}//end repairRow()
}//end class
