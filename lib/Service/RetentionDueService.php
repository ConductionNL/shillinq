<?php

/**
 * Shillinq Retention Due Service
 *
 * Which retention-bound records have reached the end of their retention
 * period. The end date of a record is its own reference date (a posting
 * date, an invoice date) plus the retention period of the rule that binds
 * its schema. A record under a legal hold is never due.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-ledger-retention-due-records/tasks.md#1-retention-end-date
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use DateTimeImmutable;
use DateTimeZone;
use JsonSerializable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Kernel\Contracts\RetentionDueServiceInterface;
use OCA\Shillinq\Service\Relation\RelationRecords;
use Throwable;

/**
 * Lists the records whose retention end date lies before today.
 *
 * @spec openspec/changes/archive/2026-11-24-ledger-retention-due-records/specs/bookkeeping-archiefwet-retention/spec.md#requirement-a-list-shows-the-records-whose-retention-period-has-ended-req-ret-015
 */
class RetentionDueService implements RetentionDueServiceInterface {

	/**
	 * The retention-bound schemas: the field holding each record's reference
	 * date, and the Selectielijst code of the rule that binds it.
	 *
	 * @var array<string, array{dateField: string, ruleCode: string}>
	 */
	public const BINDINGS = [
		'GLTransaction' => ['dateField' => 'postingDate', 'ruleCode' => '5.1.2'],
		'APInvoice'     => ['dateField' => 'invoiceDate', 'ruleCode' => '5.1.2'],
		'ARInvoice'     => ['dateField' => 'invoiceDate', 'ruleCode' => '5.1.2'],
	];

	/**
	 * Dispositions that never make a record due.
	 */
	private const NEVER_DUE = ['keep_indefinite'];

	/**
	 * The most rules read for one Selectielijst code.
	 */
	private const RULE_LIMIT = 200;

	/**
	 * Constructor.
	 *
	 * @param RelationRecords        $records       Administration-scoped reads of the records and holds.
	 * @param ObjectServiceInterface $objectService Reads the rules, which may belong to no administration.
	 * @param RegisterLocation       $settings      Where the register lives.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly RelationRecords $records,
		private readonly ObjectServiceInterface $objectService,
		private readonly RegisterLocation $settings,
	) {
	}//end __construct()

	/**
	 * The records of one administration whose retention period has ended, oldest end date first.
	 *
	 * @param string            $administrationId The administration.
	 * @param DateTimeImmutable $today            The day the list is drawn up.
	 *
	 * @return array<int, array{register: string, recordId: string, ruleCode: string, endDate: string, disposition: string}>
	 *
	 * @spec openspec/changes/archive/2026-11-24-ledger-retention-due-records/specs/bookkeeping-archiefwet-retention/spec.md#requirement-a-list-shows-the-records-whose-retention-period-has-ended-req-ret-015
	 */
	public function dueFor(string $administrationId, DateTimeImmutable $today): array {
		if ($administrationId === '') {
			return [];
		}

		$held = $this->heldIds(administrationId: $administrationId);

		$due = [];
		foreach (self::BINDINGS as $schema => $binding) {
			$rule = self::ruleFor(rules: $this->rules(code: $binding['ruleCode']), code: $binding['ruleCode'], administrationId: $administrationId);
			if ($rule === null) {
				continue;
			}

			$rows = $this->records->rows(schema: $schema, administrationId: $administrationId);
			$due  = array_merge(
				$due,
				self::due(
					records: $rows,
					source: ['schema' => $schema, 'dateField' => $binding['dateField']],
					rule: $rule,
					scope: ['heldIds' => $held, 'today' => $today]
				)
			);
		}

		usort(
			$due,
			static fn (array $a, array $b): int => [$a['endDate'], $a['register'], $a['recordId']] <=> [$b['endDate'], $b['register'], $b['recordId']]
		);

		return $due;
	}//end dueFor()

	/**
	 * The records of one schema that are past their end date and not held.
	 *
	 * A record without a readable reference date, or a rule without a whole
	 * number of years, is never listed: an end date that cannot be computed
	 * is not an end date that has passed.
	 *
	 * @param array<int, array<string, mixed>>                            $records The records.
	 * @param array{schema: string, dateField: string}                    $source  Their schema and the field
	 *                                                                             holding the reference date.
	 * @param array<string, mixed>                                        $rule    The retention rule.
	 * @param array{heldIds: array<int, string>, today: DateTimeImmutable} $scope   Ids of records under a legal
	 *                                                                             hold and the day the list is
	 *                                                                             drawn up.
	 *
	 * @return array<int, array{register: string, recordId: string, ruleCode: string, endDate: string, disposition: string}>
	 *
	 * @spec openspec/changes/archive/2026-11-24-ledger-retention-due-records/specs/bookkeeping-archiefwet-retention/spec.md#requirement-a-list-shows-the-records-whose-retention-period-has-ended-req-ret-015
	 */
	public static function due(array $records, array $source, array $rule, array $scope): array {
		$schema    = $source['schema'];
		$dateField = $source['dateField'];
		$heldIds   = $scope['heldIds'];
		$today     = $scope['today'];

		$years       = self::years(rule: $rule);
		$disposition = (string) ($rule['disposition'] ?? '');
		if (self::isNeverDue(years: $years, disposition: $disposition) === true) {
			return [];
		}

		$day = $today->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d');
		$due = [];
		foreach ($records as $record) {
			$id  = (string) ($record['id'] ?? '');
			$end = self::endDate(reference: ($record[$dateField] ?? null), years: $years);
			if (self::hasNotEnded(id: $id, end: $end, day: $day) === true) {
				continue;
			}

			if (self::isHeld(record: $record, id: $id, heldIds: $heldIds) === true) {
				continue;
			}

			$due[] = [
				'register'    => $schema,
				'recordId'    => $id,
				'ruleCode'    => (string) ($rule['selectionListCode'] ?? ''),
				'endDate'     => $end,
				'disposition' => $disposition,
			];
		}//end foreach

		return $due;
	}//end due()

	/**
	 * Whether a rule never makes a record due: no whole number of years, or a never-due disposition.
	 *
	 * @param int|null $years       The retention period in years.
	 * @param string   $disposition The rule's disposition.
	 *
	 * @return bool True when nothing under the rule is ever due.
	 *
	 * @spec openspec/changes/archive/2026-11-24-ledger-retention-due-records/specs/bookkeeping-archiefwet-retention/spec.md#requirement-a-list-shows-the-records-whose-retention-period-has-ended-req-ret-015
	 */
	private static function isNeverDue(int|null $years, string $disposition): bool {
		return $years === null || in_array($disposition, self::NEVER_DUE, true) === true;
	}//end isNeverDue()

	/**
	 * Whether a record has no id, no computable end date, or an end date not yet passed.
	 *
	 * @param string      $id  The record id.
	 * @param string|null $end The retention end date (Y-m-d).
	 * @param string      $day The day the list is drawn up (Y-m-d).
	 *
	 * @return bool True when the record is not due.
	 *
	 * @spec openspec/changes/archive/2026-11-24-ledger-retention-due-records/specs/bookkeeping-archiefwet-retention/spec.md#requirement-a-list-shows-the-records-whose-retention-period-has-ended-req-ret-015
	 */
	private static function hasNotEnded(string $id, string|null $end, string $day): bool {
		return $id === '' || $end === null || $end >= $day;
	}//end hasNotEnded()

	/**
	 * Whether a record is under a legal hold.
	 *
	 * @param array<string, mixed> $record  The record.
	 * @param string               $id      The record id.
	 * @param array<int, string>   $heldIds Ids of records under a legal hold.
	 *
	 * @return bool True when held.
	 *
	 * @spec openspec/changes/archive/2026-11-24-ledger-retention-due-records/specs/bookkeeping-archiefwet-retention/spec.md#requirement-a-list-shows-the-records-whose-retention-period-has-ended-req-ret-015
	 */
	private static function isHeld(array $record, string $id, array $heldIds): bool {
		return ($record['legalHold'] ?? false) === true || in_array($id, $heldIds, true) === true;
	}//end isHeld()

	/**
	 * The rule with a Selectielijst code: the administration's own override when there is one, else the statutory rule.
	 *
	 * Another administration's override is never used.
	 *
	 * @param array<int, array<string, mixed>> $rules            The rules with that code.
	 * @param string                           $code             The Selectielijst code.
	 * @param string                           $administrationId The administration.
	 *
	 * @return array<string, mixed>|null The rule, or null.
	 *
	 * @spec openspec/changes/archive/2026-11-24-ledger-retention-due-records/specs/bookkeeping-archiefwet-retention/spec.md#requirement-a-list-shows-the-records-whose-retention-period-has-ended-req-ret-015
	 */
	public static function ruleFor(array $rules, string $code, string $administrationId): ?array {
		$found = null;
		foreach ($rules as $rule) {
			$owner = (string) ($rule['administrationId'] ?? '');
			if (self::applies(rule: $rule, code: $code, administrationId: $administrationId) === false) {
				continue;
			}

			if ($found === null || $owner !== '') {
				$found = $rule;
			}
		}

		return $found;
	}//end ruleFor()

	/**
	 * Whether a rule carries the code and is statutory or owned by the administration.
	 *
	 * @param array<string,mixed> $rule             The rule.
	 * @param string              $code             The Selectielijst code.
	 * @param string              $administrationId The administration.
	 *
	 * @return bool True when the rule applies.
	 */
	private static function applies(array $rule, string $code, string $administrationId): bool {
		if ((string) ($rule['selectionListCode'] ?? '') !== $code) {
			return false;
		}

		$owner = (string) ($rule['administrationId'] ?? '');

		return $owner === '' || $owner === $administrationId;
	}//end applies()

	/**
	 * Every rule with a Selectielijst code, statutory and overrides alike.
	 *
	 * @param string $code The Selectielijst code.
	 *
	 * @return array<int, array<string, mixed>> The rules.
	 */
	private function rules(string $code): array {
		$rows = $this->objectService
			->setRegister($this->settings->getRegisterSlug())
			->setSchema('RetentionRule')
			->findAll(['limit' => self::RULE_LIMIT, 'filters' => ['selectionListCode' => $code]]);

		$rules = [];
		foreach ($rows as $row) {
			if ($row instanceof JsonSerializable) {
				$row = $row->jsonSerialize();
			}

			if (is_array($row) === true) {
				$rules[] = $row;
			}
		}

		return $rules;
	}//end rules()

	/**
	 * The retention period of a rule in years: an operator's longer period, else the statutory one.
	 *
	 * @param array<string, mixed> $rule The rule.
	 *
	 * @return integer|null The years, or null when the rule names no whole number of years.
	 */
	private static function years(array $rule): ?int {
		$statutory = $rule['retentionYears'] ?? null;
		if (is_int($statutory) === false || $statutory < 0) {
			return null;
		}

		$custom = $rule['customRetentionYears'] ?? null;
		if (is_int($custom) === true && $custom > $statutory) {
			return $custom;
		}

		return $statutory;
	}//end years()

	/**
	 * A reference date plus a number of years, as a date.
	 *
	 * @param mixed $reference The reference date.
	 * @param int   $years     The retention period.
	 *
	 * @return string|null The end date (Y-m-d), or null when the reference date cannot be read.
	 */
	private static function endDate(mixed $reference, int $years): ?string {
		if (is_string($reference) === false || trim($reference) === '') {
			return null;
		}

		try {
			$date = new DateTimeImmutable(trim($reference), new DateTimeZone('UTC'));
		} catch (Throwable) {
			return null;
		}

		return $date->modify('+'.$years.' years')->format('Y-m-d');
	}//end endDate()

	/**
	 * The ids of the documents of an administration that carry a legal hold.
	 *
	 * @param string $administrationId The administration.
	 *
	 * @return array<int, string> The document ids.
	 */
	private function heldIds(string $administrationId): array {
		$held = [];
		foreach ($this->records->rows(schema: 'DocumentRetention', administrationId: $administrationId, filters: ['legalHold' => true]) as $row) {
			if (($row['legalHold'] ?? false) === true && (string) ($row['documentId'] ?? '') !== '') {
				$held[] = (string) $row['documentId'];
			}
		}

		return $held;
	}//end heldIds()
}//end class
