<?php

/**
 * Accounting Source Reader
 *
 * Reads the staged structure of an accounting-source import batch through
 * integriq's typed pull command (ADR-041): shillinq never calls the accounting
 * package itself. The answer comes back in the auditfile parser's shape
 * (ledger accounts, relations, journals), so the mapping, dry-run and posting
 * steps run unchanged. When integriq or its command is absent, or the pull is
 * refused, the batch stages empty with an error finding that says why.
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/administration-import-migration/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Import;

use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Service\Ledger\Booking\LedgerCodeCollisions;
use OCP\EventDispatcher\IEventDispatcher;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Pulls an accounting source page by page into the parser's structure.
 *
 * @spec openspec/specs/administration-import-migration/spec.md
 */
class AccountingSourceReader {

	/**
	 * Integriq's pull command, named by string so shillinq loads without integriq.
	 *
	 * @var string
	 */
	public const COMMAND_EVENT = 'OCA\Integriq\Event\AccountingSourcePullRequestedEvent';

	/**
	 * The most pages one stage reads; a longer source is an error finding, not a silent cut.
	 *
	 * @var int
	 */
	public const MAX_PAGES = 200;

	/**
	 * The pull command's `reads` value for a page that reads the ledgers, relations and mutations.
	 *
	 * @var string
	 */
	public const READS_ALL = 'all';

	/**
	 * The pull command's `reads` value for a later page: the mutations only.
	 *
	 * @var string
	 */
	public const READS_MUTATIONS = 'mutations';

	/**
	 * The journal id the pulled mutations are staged under.
	 *
	 * @var string
	 */
	public const JOURNAL_ID = 'accounting-source';

	/**
	 * Constructor.
	 *
	 * @param IEventDispatcher $eventDispatcher The dispatcher integriq listens on.
	 * @param LoggerInterface  $logger          Records a command that could not be sent.
	 * @param string           $commandEvent    The command class; integriq's unless a test names another.
	 *
	 * @spec openspec/specs/administration-import-migration/spec.md
	 */
	public function __construct(
		private readonly IEventDispatcher $eventDispatcher,
		private readonly LoggerInterface $logger,
		private readonly string $commandEvent=self::COMMAND_EVENT,
	) {
	}//end __construct()

	/**
	 * The parser-shaped structure of the batch's accounting source.
	 *
	 * A batch with a pageLimit reads one page of at most that many mutations
	 * after its sourceCursor and stops there: a bounded first read. Only the
	 * first page asks for the ledgers and relations; later pages keep them.
	 *
	 * @param array<string,mixed> $batch The batch: sourceConnection, periodFrom, periodTo, sourceCursor, pageLimit.
	 *
	 * @return array<string,mixed> company, ledgerAccounts, relations, openingBalances, journals, findings, balances, nextCursor.
	 *
	 * @spec openspec/specs/administration-import-migration/spec.md
	 */
	public function read(array $batch): array {
		$parsed = array_merge(AuditfileParser::EMPTY_STRUCTURE, ['balances' => [], 'nextCursor' => (int)($batch['sourceCursor'] ?? 0)]);
		if (class_exists($this->commandEvent) === false) {
			$parsed['findings'][] = self::absent();
			return $parsed;
		}

		$mutations = $this->readPages(batch: $batch, parsed: $parsed);
		if ($mutations !== null) {
			$parsed['journals'] = [['journalId' => self::JOURNAL_ID, 'transactions' => self::inPeriod(mutations: $mutations, batch: $batch)]];
		}

		return self::withCompleteness(parsed: $parsed, read: $mutations !== null);

	}//end read()

	/**
	 * Pull the pages into the structure; the mutations, or null when the source refused.
	 *
	 * @param array<string,mixed> $batch  The batch.
	 * @param array<string,mixed> $parsed The structure, filled page by page.
	 *
	 * @return array<int,array<string,mixed>>|null
	 */
	private function readPages(array $batch, array &$parsed): ?array {
		$mutations = [];
		$parsed['complete'] = false;
		for ($page = 0; $parsed['complete'] === false && $page < self::pagesOf(batch: $batch); $page++) {
			$answer = $this->pull(batch: $batch, cursor: $parsed['nextCursor']);
			if (isset($answer['refusal']) === true) {
				$parsed['findings'][] = self::error(code: 'accounting-source-refused', message: $answer['refusal']);
				return null;
			}

			$mutations = array_merge($mutations, (array)($answer['mutations'] ?? []));
			$parsed    = self::withPage(parsed: $parsed, answer: $answer);
			$batch['masterDataRead'] = true;
		}

		return $mutations;

	}//end readPages()

	/**
	 * How many pages the batch reads: one for a bounded batch, else up to MAX_PAGES.
	 *
	 * @param array<string,mixed> $batch The batch.
	 *
	 * @return int
	 */
	private static function pagesOf(array $batch): int {
		if (self::pageLimitOf(batch: $batch) > 0) {
			return 1;
		}

		return self::MAX_PAGES;

	}//end pagesOf()

	/**
	 * The batch's page limit, or 0 when it reads the whole source.
	 *
	 * @param array<string,mixed> $batch The batch.
	 *
	 * @return int
	 */
	private static function pageLimitOf(array $batch): int {
		return max(0, (int)($batch['pageLimit'] ?? 0));

	}//end pageLimitOf()

	/**
	 * What a page reads: everything on the first, the mutations only once the ledgers and relations are read.
	 *
	 * @param array<string,mixed> $batch The batch, `masterDataRead` set after its first page.
	 *
	 * @return string The pull command's `reads` value.
	 */
	private static function readsOf(array $batch): string {
		if (($batch['masterDataRead'] ?? false) === true) {
			return self::READS_MUTATIONS;
		}

		return self::READS_ALL;

	}//end readsOf()

	/**
	 * The structure with one page's answer taken in, `complete` set from the page.
	 *
	 * @param array<string,mixed> $parsed The structure so far.
	 * @param array<string,mixed> $answer The page.
	 *
	 * @return array<string,mixed>
	 */
	private static function withPage(array $parsed, array $answer): array {
		$parsed['ledgerAccounts'] = self::merged(known: $parsed['ledgerAccounts'], page: (array)($answer['ledgerAccounts'] ?? []));
		$parsed['relations']      = self::merged(known: $parsed['relations'], page: (array)($answer['relations'] ?? []));
		$parsed['findings']       = array_merge($parsed['findings'], (array)($answer['findings'] ?? []));
		$parsed['nextCursor']     = (int)($answer['nextCursor'] ?? $parsed['nextCursor']);
		$parsed['complete']       = (($answer['complete'] ?? true) === true);
		if (empty($answer['balances']) === false) {
			$parsed['balances'] = (array)$answer['balances'];
		}

		return $parsed;

	}//end withPage()

	/**
	 * The records so far plus a page's records, once each by sourceRef or code.
	 *
	 * A source pages its ledgers and relations as well as its mutations, so a
	 * later page adds to the earlier ones; a record a later page repeats wins.
	 *
	 * @param array<int,mixed> $known The records of the earlier pages.
	 * @param array<int,mixed> $page  The records of this page.
	 *
	 * @return array<int,mixed>
	 */
	private static function merged(array $known, array $page): array {
		$byKey = [];
		foreach (array_merge($known, $page) as $index => $record) {
			$slot = 'row:' . $index;
			$key  = (string)(((array)$record)['sourceRef'] ?? (((array)$record)['code'] ?? ''));
			if ($key !== '') {
				$slot = 'key:' . $key;
			}

			$byKey[$slot] = $record;
		}

		return array_values($byKey);

	}//end merged()

	/**
	 * The source's balances for one period, without reading its mutations.
	 *
	 * Integriq answers the period's balances with every page. Asking for the
	 * page after the highest possible id gets them with an empty mutation page.
	 *
	 * @param array{sourceConnection:string,periodFrom:string,periodTo:string} $period The connection key (for
	 *                                                                             example `eboekhouden`) and the
	 *                                                                             first and last day, YYYY-MM-DD.
	 *
	 * @return array{balances:array<string,mixed>,items:list<array<string,mixed>>,findings:list<array<string,mixed>>} The balances by
	 *         code, and the same balances as items (`ledgerRef` when the source names the ledger, `code`, `balance`).
	 *
	 * @spec openspec/specs/administration-import-migration/spec.md
	 */
	public function readBalances(array $period): array {
		if (class_exists($this->commandEvent) === false) {
			return ['balances' => [], 'items' => [], 'findings' => [self::absent()]];
		}

		$answer = $this->pull(batch: $period, cursor: PHP_INT_MAX);
		if (isset($answer['refusal']) === true) {
			return ['balances' => [], 'items' => [], 'findings' => [self::error(code: 'accounting-source-refused', message: $answer['refusal'])]];
		}

		return [
			'balances' => (array)($answer['balances'] ?? []),
			'items'    => array_values((array)($answer['balanceItems'] ?? [])),
			'findings' => array_values((array)($answer['findings'] ?? [])),
		];

	}//end readBalances()

	/**
	 * One page from integriq, or the refusal as text.
	 *
	 * @param array<string,mixed> $batch  The batch.
	 * @param int                 $cursor The cursor to pull after.
	 *
	 * @return array<string,mixed>
	 */
	private function pull(array $batch, int $cursor): array {
		try {
			$event = $this->dispatch(batch: $batch, cursor: $cursor);
		} catch (Throwable $e) {
			$this->logger->warning('Shillinq: the accounting-source pull could not be sent', ['error' => $e->getMessage()]);
			return ['refusal' => sprintf('The pull could not be sent: %s', $e->getMessage())];
		}

		return self::answerOf(event: $event);

	}//end pull()

	/**
	 * Send the pull command for one page.
	 *
	 * @param array<string,mixed> $batch  The batch.
	 * @param int                 $cursor The cursor to pull after.
	 *
	 * @return object The dispatched command.
	 */
	private function dispatch(array $batch, int $cursor): object {
		$event = new ($this->commandEvent)(
			AppIdentity::APP_ID,
			(string)($batch['sourceConnection'] ?? ''),
			$cursor,
			substr((string)($batch['periodFrom'] ?? ''), 0, 10),
			substr((string)($batch['periodTo'] ?? ''), 0, 10),
			(string)($batch['id'] ?? ''),
			self::pageLimitOf(batch: $batch),
			self::readsOf(batch: $batch)
		);
		$this->eventDispatcher->dispatchTyped($event);
		return $event;

	}//end dispatch()

	/**
	 * The answered page, or the refusal as text.
	 *
	 * @param object $event The dispatched command.
	 *
	 * @return array<string,mixed>
	 */
	private static function answerOf(object $event): array {
		if ($event->isHandled() === false) {
			return ['refusal' => 'Integriq did not answer the pull.'];
		}

		$refusal = $event->getRefusal();
		if ($refusal !== null) {
			return ['refusal' => sprintf('%s (%s)', (string)($refusal['reason'] ?? ''), (string)($refusal['code'] ?? ''))];
		}

		return (array)$event->getResult();

	}//end answerOf()


	/**
	 * The mutations dated inside the batch's period; all of them when it names none.
	 *
	 * @param array<int,array<string,mixed>> $mutations The pulled mutations.
	 * @param array<string,mixed>            $batch     The batch.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function inPeriod(array $mutations, array $batch): array {
		$from = substr((string)($batch['periodFrom'] ?? ''), 0, 10);
		$until = substr((string)($batch['periodTo'] ?? ''), 0, 10);

		return array_values(
			array_filter(
				$mutations,
				static function (array $mutation) use ($from, $until): bool {
					$date = substr((string)($mutation['date'] ?? ''), 0, 10);
					return ($from === '' || $date >= $from) && ($until === '' || $date <= $until);
				}
			)
		);

	}//end inPeriod()

	/**
	 * The finding for an absent integriq.
	 *
	 * @return array<string,mixed>
	 */
	private static function absent(): array {
		return self::error(code: 'accounting-source-absent', message: 'Integriq is not installed or does not offer the accounting-source pull.');

	}//end absent()

	/**
	 * The structure without its completeness flag, with an error finding when the pull was cut off
	 * and a warning per ledger code more than one ledger shares (REQ-LBT-005).
	 *
	 * @param array<string,mixed> $parsed The structure, `complete` set by the page loop when it ran.
	 * @param bool                $read   Whether the pages were read; a refused pull has its own finding.
	 *
	 * @return array<string,mixed>
	 */
	private static function withCompleteness(array $parsed, bool $read): array {
		$collisions         = (new LedgerCodeCollisions())->findings(ledgers: (array) $parsed['ledgerAccounts']);
		$parsed['findings'] = array_merge($parsed['findings'], $collisions);
		if ($read === true && ($parsed['complete'] ?? true) === false) {
			$parsed['findings'][] = self::incomplete(cursor: (int)$parsed['nextCursor']);
		}

		unset($parsed['complete']);
		return $parsed;

	}//end withCompleteness()

	/**
	 * The finding for a pull that stopped before the source said complete.
	 *
	 * Mutations come in id order, not date order, so an unread page can still
	 * hold mutations of the batch's period: posting what was read would guess.
	 *
	 * @param int $cursor The cursor the pull reached.
	 *
	 * @return array<string,mixed>
	 */
	private static function incomplete(int $cursor): array {
		$finding = self::error(
			code: 'accounting-source-incomplete',
			message: sprintf(
				'The source was not complete when the read stopped (a bounded batch reads one page, any other at most %d); the period may miss mutations.',
				self::MAX_PAGES
			)
		);
		$finding['context'] = ['nextCursor' => $cursor];
		return $finding;

	}//end incomplete()

	/**
	 * An error finding.
	 *
	 * @param string $code    The code.
	 * @param string $message The message.
	 *
	 * @return array<string,mixed>
	 */
	private static function error(string $code, string $message): array {
		return ['severity' => ImportPipelineService::SEVERITY_ERROR, 'code' => $code, 'message' => $message, 'context' => []];

	}//end error()
}//end class
