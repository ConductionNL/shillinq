<?php

/**
 * Journal Entry Guard
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ADR-031 exception-path lifecycle guards for the JournalEntry register
 * (bookkeeping-journal-entries, T1 foundation). Two preconditions are
 * referenced from the JournalEntry schema's x-openregister-lifecycle
 * transitions because they require cross-line aggregation / cross-schema
 * lookups that OpenRegister's declarative `requires:` clause cannot yet
 * express:
 *
 *  - canPost():  the embedded `lines` must balance (sum of debit amounts
 *                equals sum of credit amounts) before a journal may
 *                materialise its GLTransaction (REQ-JE-007). This mirrors
 *                BalanceGuard but operates on the JournalEntry's own
 *                embedded line preview rather than persisted GLLine rows.
 *  - canVoid():  a posted journal may only be voided once its materialised
 *                GLTransaction has been reversed (REQ-JE-010).
 *
 * ADR-031 exception reason: cross-line SUM and cross-schema state lookups
 * are not yet expressible in the declarative lifecycle DSL. When the engine
 * gains those capabilities, replace these references with declarative
 * conditions and delete this file.
 *
 * @category Lifecycle
 * @package  OCA\Shillinq\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-journal-entries/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Lifecycle;

use OCA\Shillinq\Support\RegisterSlug;
use OCA\Shillinq\Util\ObjectRows;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Support\Cents;

/**
 * Lifecycle precondition guards for JournalEntry post and void transitions.
 *
 * Referenced from the JournalEntry schema (register.d fragment)
 * x-openregister-lifecycle transitions.{post,postDirect}.requires as
 * OCA\Shillinq\Lifecycle\JournalEntryGuard::canPost and transitions.void.requires
 * as OCA\Shillinq\Lifecycle\JournalEntryGuard::canVoid.
 *
 * @spec openspec/specs/bookkeeping-journal-entries/spec.md
 */
class JournalEntryGuard {
	/**
	 * Construct the guard with DI dependencies.
	 *
	 * @param IAppConfig $appConfig App config for the register slug.
	 * @param LoggerInterface $logger Logger for fail-closed diagnostics.
	 * @param ObjectServiceInterface $objectService OpenRegister's object service, injected per ADR-083.
	 * @param PostingRestrictionGuard $restrictions The booking rules (ledger-booking-rules).
	 * @param LineDimensionCheck $dimensions The lines' cost centre, cost carrier and project codes (ledger-journal-line-dimensions).
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
		private readonly PostingRestrictionGuard $restrictions,
		private readonly LineDimensionCheck $dimensions,
	) {
	}//end __construct()

	/**
	 * Returns true iff the journal entry's embedded lines balance (debit = credit).
	 *
	 * REQ-JE-007: posting a journal materialises exactly one balanced
	 * GLTransaction or fails without partial state. The balance is computed
	 * over the JournalEntry's embedded `lines` preview using integer-cent
	 * arithmetic to avoid IEEE-754 float equality issues.
	 *
	 * Fail-closed: returns false on any exception or malformed input
	 * (REQ-JE-007 / CWE-863).
	 *
	 * Takes the JournalEntry id (with the object as a second argument), or
	 * the JournalEntry object alone: the latter is what
	 * RegisterRequiresGuardAdapter passes on the transition (#1103).
	 *
	 * The first parameter keeps its old name, `journalEntryId`, so callers
	 * that pass it by name keep working.
	 *
	 * @param string|array<string,mixed> $journalEntryId The JournalEntry.id, or the JournalEntry being posted.
	 * @param array<string,mixed>|null $object The JournalEntry object being transitioned.
	 *
	 * @return bool True when the journal entry's lines balance and it may post.
	 * @throws PostingRefusedException When a line breaks a booking rule, naming it.
	 *
	 * @spec openspec/specs/bookkeeping-journal-entries/spec.md
	 */
	public function canPost(string|array $journalEntryId, array|null $object = null): bool {
		if (is_array($journalEntryId) === true) {
			$object = $journalEntryId;
			$journalEntryId = (string)($journalEntryId['id'] ?? ($journalEntryId['@self']['id'] ?? ''));
		}

		try {
			$lines = $this->resolveLines(journalEntryId: $journalEntryId, object: $object);
			return $this->linesBalance(lines: $lines) && $this->bookable(lines: $lines, object: $object);
		} catch (PostingRefusedException $e) {
			throw $e;
		} catch (\Throwable $e) {
			return $this->denyPost(journalEntryId: $journalEntryId, error: $e);
		}
	}//end canPost()

	/**
	 * True when there are at least two lines, every one valid, and the
	 * debit and credit cents are equal and positive (REQ-JE-007).
	 *
	 * @param array<int,mixed> $lines The embedded line rows.
	 *
	 * @return bool
	 */
	private function linesBalance(array $lines): bool {
		if (count($lines) < 2) {
			return false;
		}

		$cents = ['debit' => 0, 'credit' => 0];
		foreach ($lines as $line) {
			$amount = $this->lineCents(line: $line);
			if ($amount === null) {
				return false;
			}

			$cents[$line['side']] += $amount;
		}

		return $cents['debit'] > 0 && $cents['debit'] === $cents['credit'];
	}//end linesBalance()

	/**
	 * A line's amount in integer cents, or null when the line is not an
	 * array, is negative, or has a side other than debit or credit (fail closed).
	 *
	 * @param mixed $line One embedded line row.
	 *
	 * @return int|null
	 */
	private function lineCents(mixed $line): int|null {
		if (is_array($line) === false) {
			return null;
		}

		$cents = Cents::fromEuros(amount: ($line['amount'] ?? 0));
		if ($cents < 0 || in_array(($line['side'] ?? ''), ['debit', 'credit'], true) === false) {
			return null;
		}

		return $cents;
	}//end lineCents()

	/**
	 * A person may not post on a control account or a blocked combination,
	 * nor name an unknown or inactive dimension on a line; the refusal names
	 * which (ledger-booking-rules, ledger-journal-line-dimensions).
	 *
	 * @param array<int,mixed>         $lines  The balanced line rows.
	 * @param array<string,mixed>|null $object The JournalEntry being posted.
	 *
	 * @return true
	 * @throws PostingRefusedException When a line breaks a booking rule or names an unknown dimension.
	 *
	 * @spec openspec/changes/archive/2026-11-25-ledger-journal-line-dimensions/specs/bookkeeping-general-ledger/spec.md#requirement-posting-refuses-an-unknown-or-inactive-code-req-ljd-002
	 */
	private function bookable(array $lines, array|null $object): bool {
		$this->restrictions->assertAllowed(
			lines: array_values($lines),
			administrationId: (string)($object['administrationId'] ?? ''),
			postingDate: (string)($object['entryDate'] ?? ''),
			sourceApp: (string)($object['sourceApp'] ?? '')
		);
		// A line's cost centre, cost carrier and project must be active
		// dimensions of the administration (ledger-journal-line-dimensions
		// REQ-LJD-002); the refusal names the line and the code.
		$this->dimensions->assertKnown(
			lines: array_values($lines),
			administrationId: (string)($object['administrationId'] ?? ''),
			postingDate: (string)($object['entryDate'] ?? '')
		);
		return true;
	}//end bookable()

	/**
	 * Log a failed post check and deny the transition (fail-closed).
	 *
	 * @param string     $journalEntryId The JournalEntry.id.
	 * @param \Throwable $error          What went wrong.
	 *
	 * @return false
	 */
	private function denyPost(string $journalEntryId, \Throwable $error): bool {
		$this->logger->error(
			'JournalEntryGuard: post balance check failed — denying post transition (fail-closed)',
			['journalEntryId' => $journalEntryId, 'exception' => $error->getMessage()]
		);
		return false;
	}//end denyPost()

	/**
	 * Returns true iff the journal's materialised GLTransaction is already reversed.
	 *
	 * REQ-JE-010: voiding a posted journal requires the materialised
	 * GLTransaction to already be in lifecycle state `reversed`. Without a
	 * materialised transaction (glTransactionId unset) the void is denied —
	 * there is nothing to reverse, so the journal should not be voided.
	 *
	 * Fail-closed: returns false on any exception (REQ-JE-010 / CWE-863).
	 *
	 * @param string $journalEntryId The JournalEntry.id (unused; call-signature parity).
	 * @param array<string,mixed>|null $object The JournalEntry object being transitioned.
	 *
	 * @return bool True when the journal may be voided.
	 *
	 * @spec openspec/specs/bookkeeping-journal-entries/spec.md
	 */
	public function canVoid(string $journalEntryId, ?array $object = null): bool {
		try {
			$glTransactionId = $this->glTransactionIdOf(object: $object);
			if ($glTransactionId === '') {
				return false;
			}

			return $this->isReversed(glTransactionId: $glTransactionId);
		} catch (\Throwable $e) {
			$this->logger->error(
				'JournalEntryGuard: void check failed — denying void transition (fail-closed)',
				['journalEntryId' => $journalEntryId, 'exception' => $e->getMessage()]
			);
			return false;
		}//end try
	}//end canVoid()

	/**
	 * The journal's materialised GLTransaction id, or ''.
	 *
	 * @param array<string,mixed>|null $object The JournalEntry object being transitioned.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/bookkeeping-journal-entries/spec.md
	 */
	private function glTransactionIdOf(array|null $object): string {
		$glTransactionId = '';
		if ($object !== null && isset($object['glTransactionId']) === true) {
			$glTransactionId = (string)$object['glTransactionId'];
		}

		return $glTransactionId;
	}//end glTransactionIdOf()

	/**
	 * Whether the GLTransaction is in lifecycle state `reversed`.
	 *
	 * @param string $glTransactionId The GLTransaction id.
	 *
	 * @return bool
	 *
	 * @throws \Throwable When the lookup fails.
	 *
	 * @spec openspec/specs/bookkeeping-journal-entries/spec.md
	 */
	private function isReversed(string $glTransactionId): bool {
		$register = $this->resolveRegister();

		$transactions = ObjectRows::all(rows: $this->objectService
			->setRegister($register)
			->setSchema('GLTransaction')
			->findAll(['filters' => ['id' => $glTransactionId]]));

		foreach ($transactions as $transaction) {
			if (is_array($transaction) === true && ($transaction['state'] ?? '') === 'reversed') {
				return true;
			}
		}

		return false;
	}//end isReversed()

	/**
	 * Resolve the journal entry's embedded `lines`, preferring the supplied
	 * object and falling back to an ObjectService lookup by id.
	 *
	 * @param string $journalEntryId The JournalEntry.id to look up if no object given.
	 * @param array<string,mixed>|null $object The in-flight object, if provided by the engine.
	 *
	 * @return array<int,mixed> The embedded line rows (possibly empty).
	 */
	private function resolveLines(string $journalEntryId, ?array $object): array {
		$given = $this->embeddedLines(row: (array)$object);
		if ($given !== null) {
			return $given;
		}

		return $this->storedLines(journalEntryId: $journalEntryId);
	}//end resolveLines()

	/**
	 * The embedded `lines` of a journal entry row, or null when it carries none.
	 *
	 * @param array<string,mixed> $row The journal entry row.
	 *
	 * @return array<int,mixed>|null
	 */
	private function embeddedLines(array $row): ?array {
		if (isset($row['lines']) === true && is_array($row['lines']) === true) {
			return array_values($row['lines']);
		}

		return null;
	}//end embeddedLines()

	/**
	 * The embedded `lines` of the stored journal entry, an empty list when there is none.
	 *
	 * @param string $journalEntryId The JournalEntry.id to look up.
	 *
	 * @return array<int,mixed>
	 */
	private function storedLines(string $journalEntryId): array {
		if ($journalEntryId === '') {
			return [];
		}

		$scoped  = $this->objectService->setRegister($this->resolveRegister())->setSchema('JournalEntry');
		$entries = ObjectRows::all(rows: $scoped->findAll(['filters' => ['id' => $journalEntryId]]));
		foreach ($entries as $entry) {
			$lines = $this->embeddedLines(row: (array)$entry);
			if ($lines !== null) {
				return $lines;
			}
		}

		return [];
	}//end storedLines()

	/**
	 * Resolve the configured OpenRegister register slug, defaulting to `shillinq`.
	 *
	 * @return string The register slug.
	 */
	private function resolveRegister(): string {
		return RegisterSlug::fromConfig(config: $this->appConfig);
	}//end resolveRegister()
}//end class
