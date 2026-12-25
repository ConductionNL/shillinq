<?php

/**
 * Shillinq GlTransactionWriter
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Writes a posted GLTransaction and its GLLines to the register, withdrawing
 * the half-written transaction when a line fails, and finds the transaction
 * already booked for a source. Used by MaterialiseGlTransactionAction.
 *
 * @category Lifecycle
 * @package  OCA\Shillinq\Lifecycle\Action
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-journal-entries/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Lifecycle\Action;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Support\RegisterWrite;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Writes and finds GLTransactions with their lines.
 *
 * @spec openspec/specs/bookkeeping-journal-entries/spec.md
 */
final class GlTransactionWriter {

	/**
	 * The dimension codes a source line hands on to its GL line, under the GL line's own names.
	 *
	 * @var list<string>
	 */
	public const LINE_DIMENSIONS = ['costCenterCode', 'costCarrierCode', 'projectCode'];

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service (ADR-083).
	 * @param LoggerInterface        $logger        Logger for a withdrawn transaction.
	 * @param string                 $register      The register slug the ledger lives in.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly LoggerInterface $logger,
		private readonly string $register,
	) {
	}//end __construct()

	/**
	 * The id of a GLTransaction already booked for this source, or ''.
	 *
	 * @param string $sourceReference `<Schema>:<id>`.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/bookkeeping-journal-entries/spec.md#requirement-no-declared-transition-posts-to-the-ledger-twice-req-lpp-006
	 */
	public function find(string $sourceReference): string {
		$rows = $this->objectService
			->setRegister($this->register)
			->setSchema('GLTransaction')
			->findAll(['filters' => ['sourceReference' => $sourceReference], 'limit' => 1]);

		foreach ($rows as $row) {
			$data = self::rowData(row: $row);
			if (is_array($data) === true && ($data['sourceReference'] ?? null) === $sourceReference) {
				return $this->idOf(saved: $data);
			}
		}

		return '';
	}//end find()

	/**
	 * A found row as data: an entity is serialised, anything else is returned as is.
	 *
	 * @param mixed $row An entity or an array from findAll().
	 *
	 * @return mixed
	 */
	private static function rowData(mixed $row): mixed {
		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			return $row->jsonSerialize();
		}

		return $row;
	}//end rowData()

	/**
	 * Write the transaction and its lines; undo the header when a line fails,
	 * so a failed post leaves no half-written transaction behind.
	 *
	 * @param array<string,mixed> $header The GLTransaction header.
	 * @param list<array<string,mixed>> $lines The normalised lines.
	 * @param string $sourceId The source id, for the log.
	 *
	 * @return string The new GLTransaction id.
	 *
	 * @spec openspec/specs/bookkeeping-journal-entries/spec.md#requirement-a-posted-journal-entry-materialises-one-balanced-transaction-req-lpp-004
	 */
	public function write(array $header, array $lines, string $sourceId): string {
		$writes = new RegisterWrite(register: $this->register);
		$transactionId = $this->idOf(
			saved: $this->objectService->saveObject(
				object: $header,
				options: $writes->saveOptions(schema: 'GLTransaction')
			)->jsonSerialize()
		);
		if ($transactionId === '') {
			throw new RuntimeException(sprintf('The ledger transaction for %s was not saved.', (string)$header['sourceReference']));
		}

		$written = [];
		try {
			foreach ($lines as $index => $line) {
				$row = self::lineRow(line: $line, header: $header, context: ['transactionId' => $transactionId, 'lineNumber' => ($index + 1)]);

				$written[] = $this->idOf(
					saved: $this->objectService->saveObject(
						object: $row,
						options: $writes->saveOptions(schema: 'GLLine')
					)->jsonSerialize()
				);
			}//end foreach
		} catch (\Throwable $e) {
			$this->rollBack(transactionId: $transactionId, lineIds: $written);
			$this->logger->error(
				'MaterialiseGlTransactionAction: a GL line failed; the transaction was withdrawn',
				['sourceId' => $sourceId, 'transactionId' => $transactionId, 'exception' => $e->getMessage()]
			);
			throw new RuntimeException(message: 'The ledger transaction could not be written: ' . $e->getMessage(), previous: $e);
		}//end try

		return $transactionId;
	}//end write()

	/**
	 * The GLLine row for one normalised line: the fixed columns, then each optional column the line carries.
	 *
	 * @param array<string,mixed> $line    The normalised line.
	 * @param array<string,mixed> $header  The GLTransaction header.
	 * @param array<string,mixed> $context The transaction id and the 1-based line number.
	 *
	 * @return array<string,mixed> The row to save.
	 */
	private static function lineRow(array $line, array $header, array $context): array {
		$row = [
			'transactionId' => $context['transactionId'],
			'lineNumber' => $context['lineNumber'],
			'accountNumber' => (string)$line['accountNumber'],
			'side' => (string)$line['side'],
			'amount' => round(((int)$line['cents'] / 100), 2),
			'currency' => (string)$header['currency'],
			'periodId' => (string)$header['periodId'],
			'administrationId' => (string)$header['administrationId'],
			'description' => (string)($line['description'] ?? ''),
		];
		foreach ([...self::LINE_DIMENSIONS, 'vatTariffCode', 'vatReturnBox', 'vatAmountKind', 'taxTreatment'] as $column) {
			if (isset($line[$column]) === true) {
				$row[$column] = (string)$line[$column];
			}
		}

		$row = array_merge($row, TypedFxRate::columnsOf(line: $line));

		if (isset($line['subLedgerType']) === true) {
			$row['subLedgerType'] = (string)$line['subLedgerType'];
			$row['subLedgerRef'] = (string)$line['subLedgerRef'];
		}

		return $row;
	}//end lineRow()

	/**
	 * Remove a partially written transaction and its lines, best effort.
	 *
	 * @param string $transactionId The GLTransaction id.
	 * @param list<string> $lineIds The GLLine ids already written.
	 *
	 * @return void
	 */
	private function rollBack(string $transactionId, array $lineIds): void {
		$writes = new RegisterWrite(register: $this->register);
		foreach (array_filter($lineIds) as $lineId) {
			try {
				$this->objectService->deleteObject(
					$writes->deletion(uuid: $lineId, schema: 'GLLine')
				);
			} catch (\Throwable $e) {
				$this->logger->error('MaterialiseGlTransactionAction: could not withdraw GL line ' . $lineId, ['exception' => $e->getMessage()]);
			}
		}

		try {
			$this->objectService->deleteObject(
				$writes->deletion(uuid: $transactionId, schema: 'GLTransaction')
			);
		} catch (\Throwable $e) {
			$this->logger->error('MaterialiseGlTransactionAction: could not withdraw GL transaction ' . $transactionId, ['exception' => $e->getMessage()]);
		}
	}//end rollBack()

	/**
	 * The id of a saved or found object.
	 *
	 * @param mixed $saved The serialised object.
	 *
	 * @return string
	 */
	private function idOf(mixed $saved): string {
		if (is_array($saved) === false) {
			return '';
		}

		return (string)($saved['id'] ?? ($saved['@self']['id'] ?? ''));
	}//end idOf()
}//end class
