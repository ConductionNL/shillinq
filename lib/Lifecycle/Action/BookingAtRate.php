<?php

/**
 * Shillinq BookingAtRate
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Books a foreign-currency posting at its rate: each line's amount becomes
 * the base amount and carries the rate snapshot. Split out of
 * MaterialiseGlTransactionAction, which calls it after the posting is mapped.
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
 * @spec openspec/changes/archive/2026-11-24-banking-fx-at-booking/tasks.md#task-2.1
 */

declare(strict_types=1);

namespace OCA\Shillinq\Lifecycle\Action;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\Treasury\FxAtBookingResolver;
use OCP\IAppConfig;
use RuntimeException;

/**
 * One posting booked at its exchange rate.
 */
class BookingAtRate {

	/**
	 * The posting being booked at a rate: its currency, the administration's
	 * base currency, the booking date and the administration.
	 *
	 * @var array{currency:string,base:string,date:string,administrationId:string}
	 */
	private array $booking = ['currency' => '', 'base' => '', 'date' => '', 'administrationId' => ''];

	/**
	 * The booking-date rate of the posting being booked, looked up at the
	 * first line that has no typed rate.
	 *
	 * @var array{rate:float,source:string,date:string}|null
	 */
	private ?array $bookingRate = null;

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface   $objectService OpenRegister's object service.
	 * @param IAppConfig               $appConfig     Register slug and account numbers.
	 * @param FxAtBookingResolver|null $resolver      The booking-date rate lookup; built on first use when not injected.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly IAppConfig $appConfig,
		private ?FxAtBookingResolver $resolver = null,
	) {
	}//end __construct()

	/**
	 * The booking-date rate resolver, built on first use when not injected.
	 *
	 * @return FxAtBookingResolver
	 */
	private function resolver(): FxAtBookingResolver {
		if ($this->resolver === null) {
			$this->resolver = new FxAtBookingResolver(objectService: $this->objectService, appConfig: $this->appConfig);
		}

		return $this->resolver;

	}//end resolver()

	/**
	 * Book a foreign-currency posting at its rate: each line's amount becomes
	 * the base amount and carries the rate snapshot (REQ-BFX-001..003).
	 *
	 * Lines of a posting in the administration's base currency, or with no
	 * currency, are returned untouched. A line with a typed rate is booked at
	 * it as source manual and needs a reason; the others at the booking-date
	 * rate the resolver picks, which refuses when there is none.
	 *
	 * @param array<string,mixed> $booking  `lines` (normalised, in transaction cents), `header`, and
	 *                                      `keepBalanced`: whether the base amounts must balance.
	 * @param string              $currency The posting's ISO 4217 currency, upper case.
	 *
	 * @return array{lines:array<int,array<string,mixed>>,header:array<string,mixed>,keepBalanced:bool}
	 *
	 * @throws RuntimeException When a rate is missing, a typed rate is invalid or has no reason, or rounding unbalances the entry.
	 *
	 * @spec openspec/changes/archive/2026-11-24-banking-fx-at-booking/tasks.md#task-2.1
	 */
	public function bookAtRate(array $booking, string $currency): array {
		$administrationId = (string)$booking['header']['administrationId'];
		$base = $this->foreignBase(currency: $currency, administrationId: $administrationId);
		if ($base === null) {
			return $booking;
		}

		$this->booking     = [
			'currency' => $currency,
			'base' => $base,
			'date' => substr((string)$booking['header']['postingDate'], 0, 10),
			'administrationId' => $administrationId,
		];
		$this->bookingRate = null;
		foreach ($booking['lines'] as $index => $line) {
			$booking['lines'][$index] = $this->bookedLine(line: $line, number: ($index + 1));
		}

		if ($booking['keepBalanced'] === true) {
			$this->assertBalancedInBase(lines: $booking['lines'], label: (string)$booking['header']['description']);
		}

		$booking['header']['currency'] = $base;
		return $booking;

	}//end bookAtRate()

	/**
	 * The administration's base currency when the posting is in another one, else null.
	 *
	 * @param string $currency         The posting's currency, upper case; '' when it names none.
	 * @param string $administrationId The administration.
	 *
	 * @return string|null The base currency to book in, or null to leave the posting as it is.
	 *
	 * @spec openspec/changes/archive/2026-11-24-banking-fx-at-booking/tasks.md#task-2.1
	 */
	private function foreignBase(string $currency, string $administrationId): ?string {
		if ($currency === '') {
			return null;
		}

		$base = $this->resolver()->baseCurrencyFor(administrationId: $administrationId);
		if ($currency === $base) {
			return null;
		}

		return $base;

	}//end foreignBase()

	/**
	 * One line booked at its rate: the amount in base cents, the rate snapshot under `fx`.
	 *
	 * @param array<string,mixed> $line   The line, in transaction cents.
	 * @param int                 $number Its 1-based position, for the messages.
	 *
	 * @return array<string,mixed>
	 *
	 * @throws RuntimeException When the typed rate is invalid or no booking-date rate exists.
	 *
	 * @spec openspec/changes/archive/2026-11-24-banking-fx-at-booking/tasks.md#task-2.1
	 */
	private function bookedLine(array $line, int $number): array {
		$snapshot  = ($this->typedRate(line: $line, number: $number) ?? $this->bookingDateRate());
		$baseCents = FxAtBookingResolver::toBaseCents(cents: (int)$line['cents'], rate: $snapshot['rate']);
		$line['fx'] = [
			'transactionAmount' => (int)$line['cents'],
			'transactionCurrency' => $this->booking['currency'],
			'baseCurrencyAmount' => $baseCents,
			'baseCurrency' => $this->booking['base'],
			'fxRate' => $snapshot['rate'],
			'fxRateSource' => $snapshot['source'],
			'fxRateDate' => $snapshot['date'],
		];
		$line['cents'] = $baseCents;
		unset($line['typedFxRate'], $line['fxRateReason']);
		return $line;

	}//end bookedLine()

	/**
	 * The booking-date rate of the posting being booked, looked up once.
	 *
	 * @return array{rate:float,source:string,date:string}
	 *
	 * @throws RuntimeException When no usable rate exists.
	 *
	 * @spec openspec/changes/archive/2026-11-24-banking-fx-at-booking/tasks.md#task-2.1
	 */
	private function bookingDateRate(): array {
		$this->bookingRate ??= $this->resolver()->resolve(
			transactionCurrency: $this->booking['currency'],
			baseCurrency: $this->booking['base'],
			date: $this->booking['date'],
			administrationId: $this->booking['administrationId']
		);

		return $this->bookingRate;

	}//end bookingDateRate()

	/**
	 * The snapshot of a rate typed on the line, or null when none is typed.
	 *
	 * @param array<string,mixed> $line   The line.
	 * @param int                 $number Its 1-based position, for the message.
	 *
	 * @return array{rate:float,source:string,date:string}|null
	 *
	 * @throws RuntimeException When the typed rate is not positive or has no reason.
	 *
	 * @spec openspec/changes/archive/2026-11-24-banking-fx-at-booking/tasks.md#task-2.2
	 */
	private function typedRate(array $line, int $number): ?array {
		if (array_key_exists('typedFxRate', $line) === false) {
			return null;
		}

		TypedFxRate::assertValid(line: $line, number: $number);
		return ['rate' => (float)$line['typedFxRate'], 'source' => 'manual', 'date' => $this->booking['date']];

	}//end typedRate()

	/**
	 * Refuse when the base amounts no longer balance after rounding, naming the difference.
	 *
	 * @param array<int,array<string,mixed>> $lines The lines in base cents.
	 * @param string                         $label The posting's description.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When debit and credit differ.
	 *
	 * @spec openspec/changes/archive/2026-11-24-banking-fx-at-booking/tasks.md#task-2.1
	 */
	private function assertBalancedInBase(array $lines, string $label): void {
		$debit  = 0;
		$credit = 0;
		foreach ($lines as $line) {
			if ($line['side'] === 'debit') {
				$debit += (int)$line['cents'];
				continue;
			}

			$credit += (int)$line['cents'];
		}

		if ($debit !== $credit) {
			throw new RuntimeException(
				sprintf(
					'%s does not balance in %s after booking at the exchange rate: debit %.2f, credit %.2f, difference %.2f. '
					. 'Type the rate on the lines or correct the amounts.',
					$label,
					$this->booking['base'],
					($debit / 100),
					($credit / 100),
					(abs($debit - $credit) / 100)
				)
			);
		}

	}//end assertBalancedInBase()

	/**
	 * The exchange-rate fields a posting line hands on to its GL line.
	 *
	 * @param array<string,mixed> $line The source line.
	 *
	 * @return array<string,mixed> The typed rate and its reason, when the line carries them.
	 *
	 * @spec openspec/changes/archive/2026-11-24-banking-fx-at-booking/tasks.md#task-2.2
	 */
	public function typedFields(array $line): array {
		return TypedFxRate::fieldsOf(line: $line);

	}//end typedFields()

	/**
	 * The exchange-rate columns a booked line writes onto its GL line.
	 *
	 * @param array<string,mixed> $line The booked line.
	 *
	 * @return array<string,mixed> The rate snapshot columns, when the line carries one.
	 *
	 * @spec openspec/changes/archive/2026-11-24-banking-fx-at-booking/tasks.md#task-2.2
	 */
	public function typedColumns(array $line): array {
		return TypedFxRate::columnsOf(line: $line);

	}//end typedColumns()

}//end class
