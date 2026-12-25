<?php

/**
 * Time Intake Payload Parser
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Reads the fields of a time-intake request body into typed values and
 * rejects a malformed one with an InvalidArgumentException (HTTP 400).
 * Holds no state and talks to no service.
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
 * @spec openspec/specs/time-expense-invoice-intake/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use InvalidArgumentException;

/**
 * Parses and validates the body of a time-intake request.
 *
 * @spec openspec/specs/time-expense-invoice-intake/spec.md
 */
class TimeIntakePayloadParser {

	/**
	 * The batchId and organisationRef, both required.
	 *
	 * @param array<string,mixed> $body Decoded JSON request body.
	 *
	 * @throws InvalidArgumentException When either is missing.
	 *
	 * @return array{0:string,1:string}
	 *
	 * @spec openspec/specs/time-expense-invoice-intake/spec.md
	 */
	public function requiredBatchRefs(array $body): array {
		$batchId = trim((string)$this->stringField(source: $body, key: 'batchId'));
		if ($batchId === '') {
			throw new InvalidArgumentException('batchId is required.');
		}

		$organisationRef = trim((string)$this->stringField(source: $body, key: 'organisationRef'));
		if ($organisationRef === '') {
			throw new InvalidArgumentException('organisationRef is required.');
		}

		return [$batchId, $organisationRef];
	}//end requiredBatchRefs()

	/**
	 * The raw entries, which must be a non-empty array.
	 *
	 * @param array<string,mixed> $body Decoded JSON request body.
	 *
	 * @throws InvalidArgumentException When there are no entries.
	 *
	 * @return array<int|string,mixed>
	 *
	 * @spec openspec/specs/time-expense-invoice-intake/spec.md
	 */
	public function requiredEntries(array $body): array {
		$entriesRaw = ($body['entries'] ?? null);
		if (is_array($entriesRaw) === false || count($entriesRaw) === 0) {
			throw new InvalidArgumentException('entries must be a non-empty array.');
		}

		return $entriesRaw;
	}//end requiredEntries()

	/**
	 * The period's start and end, both valid ISO dates.
	 *
	 * @param array<string,mixed> $body Decoded JSON request body.
	 *
	 * @throws InvalidArgumentException When either date is not valid.
	 *
	 * @return array{0:string,1:string}
	 *
	 * @spec openspec/specs/time-expense-invoice-intake/spec.md
	 */
	public function requiredPeriod(array $body): array {
		$period = [];
		if (is_array($body['period'] ?? null) === true) {
			$period = $body['period'];
		}

		$periodStart = (string)$this->stringField(source: $period, key: 'start');
		$periodEnd = (string)$this->stringField(source: $period, key: 'end');
		if ($this->isValidIsoDate(value: $periodStart) === false || $this->isValidIsoDate(value: $periodEnd) === false) {
			throw new InvalidArgumentException('period.start and period.end must be valid ISO dates.');
		}

		return [$periodStart, $periodEnd];
	}//end requiredPeriod()

	/**
	 * One entry, which must be an object with an externalId and a valid ISO
	 * date.
	 *
	 * @param mixed $entry The raw entry.
	 *
	 * @throws InvalidArgumentException When the entry is not valid.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/specs/time-expense-invoice-intake/spec.md
	 */
	public function parsedEntry(mixed $entry): array {
		if (is_array($entry) === false) {
			throw new InvalidArgumentException('Each entry must be an object.');
		}

		$externalId = trim((string)$this->stringField(source: $entry, key: 'externalId'));
		$date = (string)$this->stringField(source: $entry, key: 'date');
		if ($externalId === '' || $this->isValidIsoDate(value: $date) === false) {
			throw new InvalidArgumentException('Each entry requires a non-empty externalId and a valid ISO date.');
		}

		return [
			'externalId' => $externalId,
			'date' => $date,
			'minutes' => ($entry['minutes'] ?? null),
			'description' => (string)$this->stringField(source: $entry, key: 'description'),
			'hourlyRate' => ($entry['hourlyRate'] ?? null),
			'rateRef' => $this->stringField(source: $entry, key: 'rateRef'),
			'projectRef' => $this->stringField(source: $entry, key: 'projectRef'),
		];
	}//end parsedEntry()

	/**
	 * The billing model, the currency (EUR by default), the requested rate
	 * card (null when empty), the project reference and the notes.
	 *
	 * @param array<string,mixed> $body Decoded JSON request body.
	 *
	 * @return array{0:string,1:string,2:?string,3:?string,4:?string}
	 *
	 * @spec openspec/specs/time-expense-invoice-intake/spec.md
	 */
	public function optionalBatchFields(array $body): array {
		// Read in this order so a body with several non-string fields names the first of them.
		$billingModel = (string)$this->stringField(source: $body, key: 'billingModel');
		$currency = ($this->stringField(source: $body, key: 'currency') ?? 'EUR');
		$requestRateCardId = $this->stringField(source: $body, key: 'rateCardId');
		if ($requestRateCardId === '') {
			$requestRateCardId = null;
		}

		return [
			$billingModel,
			$currency,
			$requestRateCardId,
			$this->stringField(source: $body, key: 'projectRef'),
			$this->stringField(source: $body, key: 'notes'),
		];
	}//end optionalBatchFields()

	/**
	 * A string field of the request body, or null when it is absent or null.
	 *
	 * @param array<string,mixed> $source The object holding the field.
	 * @param string              $key    The field name.
	 *
	 * @throws InvalidArgumentException When the field holds anything but a string.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/time-expense-invoice-intake/spec.md
	 */
	public function stringField(array $source, string $key): ?string {
		$value = ($source[$key] ?? null);
		if ($value === null || is_string($value) === true) {
			return $value;
		}

		throw new InvalidArgumentException(sprintf('%s must be a string.', $key));

	}//end stringField()

	/**
	 * Validate an ISO 8601 (`YYYY-MM-DD`) date string.
	 *
	 * @param string $value Candidate date string.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/time-expense-invoice-intake/spec.md
	 */
	public function isValidIsoDate(string $value): bool {
		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
			return false;
		}

		return strtotime($value) !== false;
	}//end isValidIsoDate()
}//end class
