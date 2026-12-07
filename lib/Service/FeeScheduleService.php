<?php

/**
 * Fee Schedule Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What a case type costs. A fee is a council decision published in a
 * verordening, so it is administered as configuration with a validity window,
 * never typed into code: reading it rather than retyping it is the whole
 * difference the competitor register is pointing at.
 *
 * Two rules carry the weight. Resolution prefers the schedule for the intake
 * channel the application came in through, and falls back to the channel-less
 * default; a counter and a website may charge differently and a schedule that
 * ignored the channel would quietly charge one of them wrong. And an overlap is
 * refused by name: two schedules valid for one type on one day is a question
 * nothing can answer, so the second one is rejected and told which one it
 * collides with.
 *
 * Where pipelinq is installed the fee originates as a product (ADR-107
 * decision 3). A schedule with a `productRef` reads its amount from the
 * product, so the price lives in one place; a schedule without one holds the
 * amount itself, which is the case on an instance with no pipelinq.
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
 * @spec openspec/changes/leges-at-intake/specs/object-payment-requests/spec.md (REQ-SOPR-006)
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Kernel\Contracts\FeeScheduleServiceInterface;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * Resolves and validates fee schedules.
 *
 * @spec openspec/changes/leges-at-intake/specs/object-payment-requests/spec.md (REQ-SOPR-006)
 */
final class FeeScheduleService implements FeeScheduleServiceInterface {
	/**
	 * The schema holding fee schedules.
	 *
	 * @var string
	 */
	public const SCHEMA = 'FeeSchedule';

	/**
	 * The schema holding pipelinq products, read when a schedule references one.
	 *
	 * @var string
	 */
	public const PRODUCT_SCHEMA = 'Product';

	/**
	 * The parts that identify which type a schedule applies to. The intake
	 * channel is deliberately absent: a channel-specific row and the default row
	 * for the same type are two rows of the SAME tuple, and an overlap check that
	 * counted the channel would let a second default slip past. The variant is
	 * present: a fee for one route of a type and the fee for the type as a whole
	 * are different rules, and a row without one reads as the empty variant.
	 *
	 * @var array<int, string>
	 */
	public const TUPLE_PARTS = ['targetApp', 'register', 'schema', 'typeProperty', 'typeValue', 'variantValue'];

	/**
	 * OpenRegister read flags for the resolve in progress; empty reads as the caller.
	 *
	 * @var array<string, bool>
	 */
	private array $readScope = [];

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service (ADR-083).
	 * @param IAppConfig $appConfig App config, for the register slug.
	 * @param LoggerInterface $logger Logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The schedule that applies to a type value on a day, or null when the type
	 * carries no fee.
	 *
	 * Prefers the schedule for the given intake channel; falls back to the
	 * channel-less default. Returns null rather than zero, because "this type is
	 * free" and "this type costs nothing yet" are different answers and only the
	 * caller knows which one to act on.
	 *
	 * @param array<string, mixed> $tuple The tuple parts: targetApp, register, schema, typeProperty, typeValue.
	 * @param string $intakeChannel Where the application came in, or an empty string.
	 * @param string $onDate The day to resolve for, as Y-m-d; today when empty.
	 *
	 * @return array<string, mixed>|null The schedule with its amount resolved, or null.
	 *
	 * @spec openspec/changes/leges-at-intake/specs/object-payment-requests/spec.md (REQ-SOPR-006)
	 */
	public function resolve(array $tuple, string $intakeChannel = '', string $onDate = ''): ?array {
		$day   = $this->dayOrToday(onDate: $onDate);
		$match = (new FeeScheduleMatcher())->channelEntry(
			entries: $this->intakeSchedulesOn(tuple: $tuple, day: $day),
			intakeChannel: $intakeChannel
		);
		if ($match === null) {
			return null;
		}

		return $this->withResolvedAmount(
			schedule: $this->applyChannelAmount(schedule: $match, intakeChannel: $intakeChannel)
		);
	}//end resolve()

	/**
	 * The given day, or today (UTC) when it is empty.
	 *
	 * @param string $onDate The day as Y-m-d, or an empty string.
	 *
	 * @return string The day as Y-m-d.
	 */
	private function dayOrToday(string $onDate): string {
		if ($onDate === '') {
			return gmdate('Y-m-d');
		}

		return $onDate;
	}//end dayOrToday()

	/**
	 * The tuple's charge schedules valid on a day, in stored order.
	 *
	 * A refund is paid back after the fact, never charged at intake.
	 *
	 * @param array<string, mixed> $tuple The tuple parts.
	 * @param string $day The day as Y-m-d.
	 *
	 * @return array<int, array<string, mixed>> The valid schedules.
	 */
	private function intakeSchedulesOn(array $tuple, string $day): array {
		$valid = [];
		foreach ((new FeeCalculation())->ofKind(schedules: $this->schedulesFor(tuple: $tuple), refund: false) as $schedule) {
			if ($this->isValidOn(schedule: $schedule, day: $day) === true) {
				$valid[] = $schedule;
			}
		}

		return $valid;
	}//end intakeSchedulesOn()

	/**
	 * Take the amount for the intake channel out of the schedule's `amounts`
	 * list, falling back to the default entry.
	 *
	 * A schedule written before `amounts` existed carries a flat `amount`, and
	 * that is read as its default entry. This is the migration: no stored
	 * schedule stops resolving the day `amounts` ships (REQ-FPCR-002).
	 *
	 * @param array<string, mixed> $schedule The schedule.
	 * @param string $intakeChannel The channel the application came in through.
	 *
	 * @return array<string, mixed> The schedule with `amount`, `currency` and `amountChannel` set.
	 *
	 * @spec openspec/specs/fees-payments-and-the-contract-register/spec.md (REQ-FPCR-002)
	 */
	public function applyChannelAmount(array $schedule, string $intakeChannel): array {
		$amounts = ($schedule['amounts'] ?? null);
		if (is_array($amounts) === false || $amounts === []) {
			$schedule['amountChannel'] = '';

			return $schedule;
		}

		$chosen = (new FeeScheduleMatcher())->channelEntry(entries: array_values(array_filter($amounts, 'is_array')), intakeChannel: $intakeChannel);
		if ($chosen === null) {
			// No default and no matching channel. assertNoOverlap refuses this at
			// save, so reaching it means a schedule was written another way;
			// leaving the amount off makes the caller report `unpriced` rather
			// than charging some other channel's fee.
			unset($schedule['amount']);
			$schedule['amountChannel'] = 'none';

			return $schedule;
		}

		$schedule['amount']        = (float)($chosen['amount'] ?? 0);
		$schedule['currency']      = (string)($chosen['currency'] ?? ($schedule['currency'] ?? 'EUR'));
		$schedule['amountChannel'] = (string)($chosen['intakeChannel'] ?? '');

		return $schedule;
	}//end applyChannelAmount()

	/**
	 * The schedule that applies to an object the caller already has in hand.
	 *
	 * The leaf knows a register, a schema and an object; it does not know which
	 * property on that schema carries the type, because that is the schedule's
	 * own declaration. So the schedules for the register are read first and each
	 * one is asked which property it looks at, rather than the caller guessing a
	 * property name that would silently resolve nothing.
	 *
	 * @param string $register The object's register slug.
	 * @param string $schema The object's schema slug.
	 * @param array<string, mixed> $object The object itself.
	 * @param string $intakeChannel Where the application came in, or an empty string.
	 * @param string $onDate The day to resolve for, as Y-m-d; today when empty.
	 * @param array<string, bool> $readScope OpenRegister read flags (`_rbac`, `_multitenancy`) for a caller without
	 *                                       a Nextcloud user; empty reads as the caller.
	 *
	 * @return array<string, mixed>|null The schedule with its amount resolved, or null.
	 *
	 * @spec openspec/changes/leges-at-intake/specs/object-payment-requests/spec.md (REQ-SOPR-008)
	 */
	public function resolveForObject(
		string $register,
		string $schema,
		array $object,
		string $intakeChannel = '',
		string $onDate = '',
		array $readScope = [],
	): ?array {
		$lookup = new FeeObjectLookup();
		$lookup->register      = $register;
		$lookup->schema        = $schema;
		$lookup->object        = $object;
		$lookup->intakeChannel = $intakeChannel;
		$lookup->onDate        = $onDate;

		$previous        = $this->readScope;
		$this->readScope = $readScope;
		try {
			return $this->resolveLookup(lookup: $lookup);
		} finally {
			$this->readScope = $previous;
		}
	}//end resolveForObject()

	/**
	 * Walk the register's schedules for the first one that applies to the
	 * looked-up object, and price it for that object.
	 *
	 * @param FeeObjectLookup $lookup The object and what is asked of it.
	 *
	 * @return array<string, mixed>|null The schedule with its amount resolved, or null.
	 *
	 * @spec openspec/changes/leges-at-intake/tasks.md#task-4.2
	 */
	private function resolveLookup(FeeObjectLookup $lookup): ?array {
		// No `register` filter: OpenRegister reads a `register` filter as its own
		// register metadata, not the schedule's property, so it matched no row.
		// rowInScope() compares the schedule's register and schema instead.
		$rows = $this->scheduleRows(filters: []);

		foreach ($rows as $row) {
			if ($this->inObjectsOrganisation(row: $row, object: $lookup->object) === false) {
				continue;
			}

			$tuple = $this->objectTuple(row: $row, lookup: $lookup);
			if ($tuple === null) {
				continue;
			}

			$lookup->variant = (string)($lookup->object[(string)($row['variantProperty'] ?? 'variant')] ?? '');
			$resolved        = $this->resolveVariantFirst(tuple: $tuple, lookup: $lookup);
			if ($resolved !== null) {
				return (new FeeCalculation())->applyTo(schedule: $resolved, object: $lookup->object);
			}
		}

		return null;
	}//end resolveLookup()

	/**
	 * The tuple a stored row asks the object for, or null when the row is for
	 * another register or schema, names no type property, names one already
	 * tried, or the object carries no value for it.
	 *
	 * @param mixed $row A stored FeeSchedule row.
	 * @param FeeObjectLookup $lookup The walk; records the type property as tried.
	 *
	 * @return array<string, string>|null The tuple, or null.
	 */
	private function objectTuple(mixed $row, FeeObjectLookup $lookup): ?array {
		if ($this->rowInScope(row: $row, lookup: $lookup) === false) {
			return null;
		}

		$typeProperty = $this->untriedTypeProperty(row: $row, lookup: $lookup);
		if ($typeProperty === '') {
			return null;
		}

		$typeValue = (string)($lookup->object[$typeProperty] ?? '');
		if ($typeValue === '') {
			return null;
		}

		return [
			'targetApp' => (string)($row['targetApp'] ?? $lookup->register),
			'register' => $lookup->register,
			'schema' => $lookup->schema,
			'typeProperty' => $typeProperty,
			'typeValue' => $typeValue,
		];
	}//end objectTuple()

	/**
	 * Whether a stored row is a schedule for the lookup's register and schema.
	 *
	 * @param mixed $row A stored FeeSchedule row.
	 * @param FeeObjectLookup $lookup The walk.
	 *
	 * @return bool True when the row applies.
	 */
	private function rowInScope(mixed $row, FeeObjectLookup $lookup): bool {
		return is_array($row) === true
			&& (string)($row['register'] ?? '') === $lookup->register
			&& (string)($row['schema'] ?? '') === $lookup->schema;
	}//end rowInScope()

	/**
	 * The row's type property, marked as tried; '' when it has none or it was
	 * tried before.
	 *
	 * @param array<string, mixed> $row A stored FeeSchedule row.
	 * @param FeeObjectLookup $lookup The walk.
	 *
	 * @return string The type property, or ''.
	 */
	private function untriedTypeProperty(array $row, FeeObjectLookup $lookup): string {
		$typeProperty = (string)($row['typeProperty'] ?? '');
		if ($typeProperty === '' || isset($lookup->seen[$typeProperty]) === true) {
			return '';
		}

		$lookup->seen[$typeProperty] = true;

		return $typeProperty;
	}//end untriedTypeProperty()

	/**
	 * The fee for the object's own variant first, then the type's.
	 *
	 * @param array<string, string> $tuple The tuple without a variant.
	 * @param FeeObjectLookup $lookup The walk, carrying the row's variant value.
	 *
	 * @return array<string, mixed>|null The resolved schedule, or null.
	 */
	private function resolveVariantFirst(array $tuple, FeeObjectLookup $lookup): ?array {
		foreach (array_unique([$lookup->variant, '']) as $variantValue) {
			$resolved = $this->resolve(
				tuple: ($tuple + ['variantValue' => $variantValue]),
				intakeChannel: $lookup->intakeChannel,
				onDate: $lookup->onDate
			);
			if ($resolved !== null) {
				return $resolved;
			}
		}

		return null;
	}//end resolveVariantFirst()

	/**
	 * Refuse a schedule whose validity window overlaps an existing one for the
	 * same tuple and channel, naming the schedule it collides with.
	 *
	 * @param array<string, mixed> $schedule The schedule about to be written.
	 * @param array<int, array<string, mixed>>|null $existing Schedules already stored, or null to read them.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the window overlaps, or the schedule names no window.
	 *
	 * @spec openspec/changes/leges-at-intake/specs/object-payment-requests/spec.md (REQ-SOPR-006)
	 */
	public function assertNoOverlap(array $schedule, ?array $existing = null): void {
		$this->assertLegalBasis(schedule: $schedule);
		(new FeeCalculation())->assertValid(schedule: $schedule);
		$this->assertAmountsHaveADefault(schedule: $schedule);

		$from = (string)($schedule['validFrom'] ?? '');
		if ($from === '') {
			throw new InvalidArgumentException('A fee schedule needs a validFrom; a fee without a start date cannot be applied to a day.');
		}

		// A refund rule and a charge for the same type are two rules, not an overlap.
		$calculation = new FeeCalculation();
		$candidates  = $calculation->ofKind(
			schedules: ($existing ?? $this->schedulesFor(tuple: $schedule)),
			refund: $calculation->isRefund(schedule: $schedule)
		);

		$matcher = new FeeScheduleMatcher();
		foreach ($candidates as $candidate) {
			if ($matcher->overlapsWith(schedule: $schedule, candidate: $candidate) === true) {
				throw new InvalidArgumentException($matcher->overlapMessage(candidate: $candidate));
			}
		}
	}//end assertNoOverlap()

	/**
	 * Refuse a schedule that cannot say which council decision its amount comes
	 * from (REQ-FPCR-001).
	 *
	 * @param array<string, mixed> $schedule The schedule.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the basis is missing or incomplete.
	 *
	 * @spec openspec/specs/fees-payments-and-the-contract-register/spec.md (REQ-FPCR-001)
	 */
	public function assertLegalBasis(array $schedule): void {
		$basis = ($schedule['legalBasis'] ?? null);
		if (is_array($basis) === false || $basis === []) {
			throw new InvalidArgumentException(
				'A fee needs a legalBasis: the regulation, the article and the date it '
				. 'took effect. An amount nobody can trace to a council decision cannot '
				. 'be charged.'
			);
		}

		$missing = [];
		foreach (['regulation', 'article', 'effectiveDate'] as $part) {
			if ((string)($basis[$part] ?? '') === '') {
				$missing[] = $part;
			}
		}

		if ($missing !== []) {
			throw new InvalidArgumentException(
				sprintf('The legalBasis is missing %s.', implode(', ', $missing))
			);
		}
	}//end assertLegalBasis()

	/**
	 * Refuse an `amounts` list with no default entry, or with more than one
	 * (REQ-FPCR-002).
	 *
	 * A schedule whose only entry names one channel resolves to nothing for
	 * every other channel, and a fee that resolves to nothing looks exactly like
	 * a type that is free. That is the refusal this is.
	 *
	 * @param array<string, mixed> $schedule The schedule.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When there is no single default entry.
	 *
	 * @spec openspec/specs/fees-payments-and-the-contract-register/spec.md (REQ-FPCR-002)
	 */
	public function assertAmountsHaveADefault(array $schedule): void {
		$amounts = ($schedule['amounts'] ?? null);
		if (is_array($amounts) === false || $amounts === []) {
			// A schedule with no amounts list carries a flat amount, or a
			// productRef. Both are their own default.
			return;
		}

		$channels = $this->entryChannels(amounts: $amounts);
		$defaults = count(array_keys($channels, '', true));

		if ($defaults === 0) {
			throw new InvalidArgumentException(
				sprintf(
					'This fee names only %s and no default, so every other channel would resolve to no fee at all. Add an entry without an intakeChannel.',
					implode(', ', $channels)
				)
			);
		}

		if ($defaults > 1) {
			throw new InvalidArgumentException('This fee names more than one default amount; only one entry may omit its intakeChannel.');
		}
	}//end assertAmountsHaveADefault()

	/**
	 * The intake channel of every entry of an `amounts` list, in order; a
	 * default entry is an empty string and a malformed entry is skipped.
	 *
	 * @param array<mixed> $amounts The amounts list.
	 *
	 * @return list<string> One channel per well-formed entry.
	 */
	private function entryChannels(array $amounts): array {
		$channels = [];
		foreach ($amounts as $entry) {
			if (is_array($entry) === true) {
				$channels[] = (string)($entry['intakeChannel'] ?? '');
			}
		}

		return $channels;
	}//end entryChannels()

	/**
	 * The sentence a payer reads on the checkout for a leges request on this
	 * schedule. A dossiq case type is keyed by uuid, and a uuid says nothing to
	 * a citizen, so the schedule's name stands in for it.
	 *
	 * @param array<string, mixed> $schedule  The resolved schedule.
	 * @param string               $typeValue The type value the request is for.
	 *
	 * @return string The description.
	 *
	 * @spec openspec/changes/leges-at-intake/specs/object-payment-requests/spec.md (REQ-SOPR-008)
	 */
	public function describe(array $schedule, string $typeValue): string {
		return (new FeeDescription())->describe(
			typeValue: $typeValue,
			name: (string)($schedule['name'] ?? ''),
			citation: $this->citation(schedule: $schedule),
		);
	}//end describe()

	/**
	 * The citation as an administrator reads it beside the amount
	 * (REQ-FPCR-001).
	 *
	 * @param array<string, mixed> $schedule The schedule.
	 *
	 * @return string The citation, or an empty string when there is none.
	 */
	public function citation(array $schedule): string {
		$basis = ($schedule['legalBasis'] ?? null);
		if (is_array($basis) === false) {
			return '';
		}

		$regulation = (string)($basis['regulation'] ?? '');
		$article = (string)($basis['article'] ?? '');
		$effective = (string)($basis['effectiveDate'] ?? '');

		if ($regulation === '' || $article === '') {
			return '';
		}

		if ($effective === '') {
			return sprintf('%s, article %s', $regulation, $article);
		}

		return sprintf('%s, article %s, in force since %s', $regulation, $article, $effective);
	}//end citation()

	/**
	 * The tuple key of a schedule or a lookup, for comparing two of them.
	 *
	 * @param array<string, mixed> $tuple The tuple parts.
	 *
	 * @return string The key.
	 */
	public function tupleKey(array $tuple): string {
		$parts = [];
		foreach (self::TUPLE_PARTS as $part) {
			$parts[] = (string)($tuple[$part] ?? '');
		}

		return implode('|', $parts);
	}//end tupleKey()

	/**
	 * True when the schedule applies on the given day.
	 *
	 * @param array<string, mixed> $schedule The schedule.
	 * @param string $day The day, as Y-m-d.
	 *
	 * @return bool True when it applies.
	 */
	public function isValidOn(array $schedule, string $day): bool {
		$from = (string)($schedule['validFrom'] ?? '');
		if ($from === '' || $day < $from) {
			return false;
		}

		$to = (string)($schedule['validTo'] ?? '');

		return ($to === '' || $day <= $to);
	}//end isValidOn()

	/**
	 * Read the amount from the referenced pipelinq product where one is named,
	 * so the price lives in one place (ADR-107 decision 3).
	 *
	 * A schedule that names a product nothing answers for is returned WITHOUT an
	 * amount rather than with its own stale one: the caller then reports a fee it
	 * cannot price, which is visible, instead of charging a number the product
	 * no longer agrees with.
	 *
	 * @param array<string, mixed> $schedule The schedule.
	 *
	 * @return array<string, mixed> The schedule with `amount` and `amountSource` set.
	 *
	 * @spec openspec/changes/leges-at-intake/specs/object-payment-requests/spec.md (REQ-SOPR-006)
	 */
	private function withResolvedAmount(array $schedule): array {
		$productRef = (string)($schedule['productRef'] ?? '');
		if ($productRef === '') {
			$schedule['amountSource'] = 'schedule';

			return $schedule;
		}

		$product = $this->readProduct(productRef: $productRef);
		if ($product === null) {
			unset($schedule['amount']);
			$schedule['amountSource'] = 'product-missing';
			$this->logger->warning(
				'Shillinq: a fee schedule references a product that cannot be read',
				['productRef' => $productRef]
			);

			return $schedule;
		}

		$schedule['amount'] = (float)($product['price'] ?? ($product['amount'] ?? 0));
		$schedule['currency'] = (string)($product['currency'] ?? ($schedule['currency'] ?? 'EUR'));
		$schedule['amountSource'] = 'product';

		return $schedule;
	}//end withResolvedAmount()

	/**
	 * Read a pipelinq product by reference.
	 *
	 * @param string $productRef The product reference.
	 *
	 * @return array<string, mixed>|null The product, or null when it cannot be read.
	 */
	private function readProduct(string $productRef): ?array {
		try {
			$rows = $this->objectService
				->setRegister($this->registerSlug())
				->setSchema(self::PRODUCT_SCHEMA)
				->findAll(['filters' => ['id' => $productRef], 'limit' => 1], ...$this->readScope);
		} catch (\Throwable $e) {
			return null;
		}

		if ($rows === []) {
			return null;
		}

		if (is_array($rows[0]) === false) {
			return null;
		}

		return $rows[0];
	}//end readProduct()

	/**
	 * Every stored schedule for the tuple of the given lookup.
	 *
	 * @param array<string, mixed> $tuple The tuple parts.
	 *
	 * @return array<int, array<string, mixed>> The schedules.
	 *
	 * @spec openspec/changes/leges-at-intake/tasks.md#task-4.2
	 */
	private function schedulesFor(array $tuple): array {
		$rows = $this->scheduleRows(filters: ['targetApp' => (string)($tuple['targetApp'] ?? '')]);

		$key = $this->tupleKey(tuple: $tuple);

		$mine = [];
		foreach ($rows as $row) {
			if ($this->tupleKey(tuple: $row) === $key) {
				$mine[] = $row;
			}
		}

		return $mine;
	}//end schedulesFor()

	/**
	 * Whether a schedule may price an object read across organisations.
	 *
	 * Only a read scope that switches multitenancy off (the portal's forward,
	 * which has no Nextcloud user) sees other organisations' schedules; there
	 * a schedule prices only an object of its own organisation. A row or an
	 * object that names no organisation is not filtered.
	 *
	 * @param array<string, mixed> $row    A stored FeeSchedule row.
	 * @param array<string, mixed> $object The object being priced.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/leges-at-intake/tasks.md#task-2.2
	 */
	private function inObjectsOrganisation(array $row, array $object): bool {
		if (($this->readScope['_multitenancy'] ?? true) !== false) {
			return true;
		}

		$rowOrganisation    = (string)($row['@self']['organisation'] ?? '');
		$objectOrganisation = (string)($object['@self']['organisation'] ?? '');
		if ($rowOrganisation === '' || $objectOrganisation === '') {
			return true;
		}

		return $rowOrganisation === $objectOrganisation;
	}//end inObjectsOrganisation()

	/**
	 * The stored schedules matching the filters, as arrays.
	 *
	 * OpenRegister's findAll() answers ObjectEntity rows, not arrays; a row is
	 * read through its own jsonSerialize(). Taking only array rows left every
	 * schedule out on a live instance, so no fee ever resolved.
	 *
	 * @param array<string, mixed> $filters Property filters.
	 *
	 * @return array<int, array<string, mixed>> The schedules.
	 *
	 * @spec openspec/changes/leges-at-intake/tasks.md#task-4.2
	 */
	private function scheduleRows(array $filters): array {
		$rows = $this->objectService
			->setRegister($this->registerSlug())
			->setSchema(self::SCHEMA)
			->findAll(['filters' => $filters, 'limit' => 500], ...$this->readScope);

		$schedules = [];
		foreach ($rows as $row) {
			if ($row instanceof \JsonSerializable) {
				$row = $row->jsonSerialize();
			}

			if (is_array($row) === true && $row !== []) {
				$schedules[] = $row;
			}
		}

		return $schedules;
	}//end scheduleRows()

	/**
	 * The register slug holding shillinq's own objects.
	 *
	 * @return string The slug.
	 */
	private function registerSlug(): string {
		$register = $this->appConfig->getValueString('shillinq', 'register', 'shillinq');
		if ($register === '') {
			// An admin who blanks the setting must not silently point every
			// read and write at the empty register. Fall back to the default.
			return 'shillinq';
		}

		return $register;
	}//end registerSlug()
}//end class
