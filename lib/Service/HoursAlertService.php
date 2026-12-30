<?php

/**
 * Uren Alert Service
 *
 * Quarterly + drempel-omslag alert generator per REQ-URC-003. Fires on:
 *  - the four quarter-end dates (31 Mar, 30 Jun, 30 Sep, 31 Dec) — always informative,
 *  - any drempel-omslag from a lower- to a higher-severity status
 *    (OP_KOERS → RISICO, RISICO → KRITIEK, OP_KOERS → KRITIEK).
 *
 * Every alert carries at least three handelingsperspectief (REQ-URC-003): concrete
 * acties the entrepreneur can take — extra acquisitie-uren, revising planned
 * vakantie, fiscaal-verlies EUR context — derived deterministically from the
 * lopende vs prognose vs norm shape.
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
 * @spec openspec/changes/archive/2026-06-14-zzp-urencriterium-tracker/tasks.md#task-13
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use Psr\Log\LoggerInterface;

/**
 * Generates UrenAlert records from UrencriteriumYear state transitions and quarter-end dates.
 *
 * @spec openspec/changes/archive/2026-06-14-zzp-urencriterium-tracker/tasks.md#task-13
 *
 * @SuppressWarnings(PHPMD.ElseExpression) Pre-existing style debt (issue
 *     #506): early-return refactor deferred pending full behavioral
 *     verification of each branch.
 */
final class HoursAlertService {

	/**
	 * Quarter-end dates (MM-DD) at which an informative alert fires.
	 *
	 * @var array<int, string>
	 */
	public const QUARTER_END_MD = [
		'03-31',
		'06-30',
		'09-30',
		'12-31',
	];

	/**
	 * Severity-rank of drempel-status (lower → less severe).
	 *
	 * @var array<string, int>
	 */
	private const SEVERITY_RANK = [
		'ACHIEVED' => 0,
		'ON_RATE' => 1,
		'RISK' => 2,
		'CRITICAL' => 3,
	];

	/**
	 * Construct the service.
	 *
	 * @param LoggerInterface $logger Diagnostics logger.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Decide whether the given Y-m-d is a quarter-end date.
	 *
	 * @param string $date Y-m-d.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-06-14-zzp-urencriterium-tracker/tasks.md#task-13
	 */
	public function isKwartaalEinde(string $date): bool {
		return in_array(substr($date, 5), self::QUARTER_END_MD, true);
	}//end isKwartaalEinde()

	/**
	 * Whether the transition from old → new drempel-status is an omslag worth alerting on.
	 *
	 * Higher-severity transitions only (BEHAALD → OP_KOERS does NOT alert).
	 *
	 * @param string $oldStatus Previous status.
	 * @param string $newStatus New status.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-06-14-zzp-urencriterium-tracker/tasks.md#task-13
	 */
	public function isSwitch(string $oldStatus, string $newStatus): bool {
		$oldRank = (self::SEVERITY_RANK[$oldStatus] ?? -1);
		$newRank = (self::SEVERITY_RANK[$newStatus] ?? -1);
		if ($oldRank < 0 || $newRank < 0) {
			return false;
		}

		return ($newRank > $oldRank && $newRank >= self::SEVERITY_RANK['RISK']);
	}//end isSwitch()

	/**
	 * Build a quarterly informative alert for an onderneming.
	 *
	 * @param array<string, mixed> $year UrencriteriumYear record.
	 * @param string $date Quarter-end Y-m-d.
	 *
	 * @return array<string, mixed> UrenAlert shape.
	 *
	 * @spec openspec/changes/archive/2026-06-14-zzp-urencriterium-tracker/tasks.md#task-13
	 */
	public function buildQuarterAlert(array $year, string $date): array {
		$this->logNonQuarterEnd(date: $date);
		$alert = $this->seedAlert(year: $year, alert: ['type' => 'QUARTER_END', 'urgency' => 'INFO', 'triggerDate' => $date]);

		$alert['actionPerspective'] = $this->handelingsperspectief(year: $year);
		$this->logQuarterAlert(alert: $alert, year: $year);

		return $alert;
	}//end buildQuarterAlert()

	/**
	 * Build the alerts a quarter-end batch raises: the informative notice, plus a forecast-shortfall alert when the year-end forecast is under the norm.
	 *
	 * @param array<string, mixed> $year UrencriteriumYear record.
	 * @param string $date Quarter-end Y-m-d.
	 *
	 * @return list<array<string, mixed>> One or two UrenAlert shapes, the quarter-end notice first.
	 *
	 * @spec openspec/changes/forecast-risk-drop-alert/tasks.md
	 */
	public function buildQuarterAlerts(array $year, string $date): array {
		$alerts = [$this->buildQuarterAlert(year: $year, date: $date)];
		if ($this->isForecastShortfall(year: $year) === true) {
			$alerts[] = $this->buildForecastRiskAlert(year: $year, date: $date);
		}

		return $alerts;
	}//end buildQuarterAlerts()

	/**
	 * Build the forecast-shortfall alert (FORECAST_RISK_DROP) at warning urgency.
	 *
	 * @param array<string, mixed> $year UrencriteriumYear record.
	 * @param string $date Quarter-end Y-m-d.
	 *
	 * @return array<string, mixed> UrenAlert shape with its action perspective.
	 *
	 * @spec openspec/changes/forecast-risk-drop-alert/tasks.md
	 */
	public function buildForecastRiskAlert(array $year, string $date): array {
		$alert = $this->seedAlert(year: $year, alert: ['type' => 'FORECAST_RISK_DROP', 'urgency' => 'WARNING', 'triggerDate' => $date]);
		$alert['actionPerspective'] = $this->handelingsperspectief(year: $year);

		return $alert;
	}//end buildForecastRiskAlert()

	/**
	 * Whether the year-end forecast is under the hours norm.
	 *
	 * @param array<string, mixed> $year UrencriteriumYear record.
	 *
	 * @return bool
	 */
	private function isForecastShortfall(array $year): bool {
		$norm = (int)($year['purposeNorm'] ?? 1225);
		return (float)($year['forecastYearEnd'] ?? 0) < $norm;
	}//end isForecastShortfall()

	/**
	 * Log a quarter-end alert call on a date that is not a quarter end.
	 *
	 * @param string $date The trigger date.
	 *
	 * @return void
	 */
	private function logNonQuarterEnd(string $date): void {
		if ($this->isKwartaalEinde(date: $date) === false) {
			$this->logger->debug(
				'HoursAlertService: buildQuarterAlert called on non-quarter-end date',
				['date' => $date]
			);
		}

	}//end logNonQuarterEnd()

	/**
	 * Log a built quarter-end alert.
	 *
	 * @param array<string, mixed> $alert The alert.
	 * @param array<string, mixed> $year  UrencriteriumYear record.
	 *
	 * @return void
	 */
	private function logQuarterAlert(array $alert, array $year): void {
		$this->logger->info(
			'HoursAlertService: quarter-end alert built',
			[
				'enterpriseId' => $alert['enterpriseId'],
				'date' => $alert['triggerDate'],
				'thresholdStatus' => ($year['thresholdStatus'] ?? null),
			]
		);

	}//end logQuarterAlert()

	/**
	 * Log an omslag alert call for a transition that does not escalate.
	 *
	 * @param string $oldStatus Previous status.
	 * @param string $newStatus New status.
	 *
	 * @return void
	 */
	private function meldNietEscalerend(string $oldStatus, string $newStatus): void {
		if ($this->isSwitch(oldStatus: $oldStatus, newStatus: $newStatus) === false) {
			$this->logger->debug(
				'HoursAlertService: buildSwitchAlert called for non-escalating transition',
				['oldStatus' => $oldStatus, 'newStatus' => $newStatus]
			);
		}

	}//end meldNietEscalerend()

	/**
	 * Build an omslag alert (status drop).
	 *
	 * When a registered sick period triggered the recalculation, pass the alert
	 * through {@see withSickPeriod()} so its cause names that period.
	 *
	 * @param array<string, mixed> $year      UrencriteriumYear record after the switch: its thresholdStatus is the new status.
	 * @param string               $oldStatus Previous status.
	 *
	 * @return array<string, mixed> UrenAlert shape.
	 *
	 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#scenario-omslagalert-bij-ziekte
	 */
	public function buildSwitchAlert(array $year, string $oldStatus): array {
		$newStatus = (string)($year['thresholdStatus'] ?? '');
		$this->meldNietEscalerend(oldStatus: $oldStatus, newStatus: $newStatus);
		$alert = $this->omslagSeed(year: $year, newStatus: $newStatus);

		$alert['cause'] = sprintf(
			'Prognose-omslag van %s naar %s',
			$oldStatus,
			$newStatus
		);
		$alert['actionPerspective'] = $this->handelingsperspectief(year: $year);

		return $alert;
	}//end buildSwitchAlert()

	/**
	 * The switch alert with the sick period that caused it named in its cause.
	 *
	 * Without a complete period (a start and an end date) the alert is returned unchanged.
	 *
	 * @param array<string, mixed>                $alert      A switch alert from {@see buildSwitchAlert()}.
	 * @param array{start?: string, end?: string} $sickPeriod The sick period that triggered the recalculation, dates Y-m-d.
	 *
	 * @return array<string, mixed> The alert.
	 *
	 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#scenario-omslagalert-bij-ziekte
	 */
	public function withSickPeriod(array $alert, array $sickPeriod): array {
		$start = trim((string)($sickPeriod['start'] ?? ''));
		$end   = trim((string)($sickPeriod['end'] ?? ''));
		if ($start === '' || $end === '') {
			return $alert;
		}

		$alert['cause'] = ($alert['cause'] ?? '').sprintf(' door de ziekteperiode van %s tot en met %s', $start, $end);
		return $alert;
	}//end withSickPeriod()

	/**
	 * Generate handelingsperspectief acties from the year-state. Returns ≥3 acties.
	 *
	 * @param array<string, mixed> $year UrencriteriumYear record.
	 *
	 * @return array<int, string> ≥3 acties.
	 */
	public function handelingsperspectief(array $year): array {
		$prognose = (float)($year['forecastYearEnd'] ?? 0);
		$norm = (int)($year['purposeNorm'] ?? 1225);
		$deficit = max(0.0, ($norm - $prognose));

		$acties = [];
		if ($deficit > 0.0) {
			$acties = $this->inhaalActies(deficit: $deficit);
		}

		// Acquisitie-suggestie based on prognose distance.
		if ($prognose < $norm) {
			$acties[] = 'Plan minimaal 20 acquisitie-uren om nieuwe opdrachten te genereren';
		}

		// Fiscaal verlies context (informational).
		if ($deficit > 0.0) {
			$acties[] = $this->fiscaalVerliesActie(deficit: $deficit);
		}

		return array_slice($this->aangevuld(acties: $acties), 0, 5);
	}//end handelingsperspectief()

	/**
	 * The acties that close a deficit.
	 *
	 * @param float $deficit The hours short of the norm.
	 *
	 * @return list<string> The three inhaal-acties.
	 */
	private function inhaalActies(float $deficit): array {
		return [
			sprintf(
				'Plan %s extra uur in de resterende maanden om de norm te halen',
				rtrim(rtrim(number_format($deficit, 1, '.', ''), '0'), '.')
			),
			'Heroverweeg geplande vakantie of niet-essentiële vrije dagen in Q4',
			'Registreer vergeten administratie- of scholing-uren uit Q1-Q3',
		];

	}//end inhaalActies()

	/**
	 * The fiscal loss a deficit puts at risk.
	 *
	 * @param float $deficit The hours short of the norm.
	 *
	 * @return string The actie.
	 */
	private function fiscaalVerliesActie(float $deficit): string {
		return sprintf(
			'Bij niet behalen norm: zelfstandigenaftrek + startersaftrek vervalt — '
			. 'gederfd fiscaal voordeel circa %.0f EUR (indicatief, art. 3.76 Wet IB 2001)',
			($deficit * 5.0)
		);

	}//end fiscaalVerliesActie()

	/**
	 * The acties topped up with the informational ones when fewer than three.
	 *
	 * @param list<string> $acties The acties so far.
	 *
	 * @return list<string> The acties.
	 */
	private function aangevuld(array $acties): array {
		if (count($acties) < 3) {
			// BEHAALD or OP_KOERS still gets informational acties.
			$acties[] = 'Houd urenregistratie sluitend tot 31 december (zorgvuldigheidsbewijs)';
			$acties[] = 'Genereer kwartaal-evidence-export ter borging (REQ-URC-010)';
			$acties[] = 'Plan tijdig de IB-aangifte-integratie voor jaareinde';
		}

		return $acties;

	}//end aangevuld()

	/**
	 * The seeded omslag alert: critical for a drop to CRITICAL, a warning otherwise.
	 *
	 * @param array<string, mixed> $year      UrencriteriumYear record.
	 * @param string               $newStatus New status.
	 *
	 * @return array<string, mixed> The seeded alert.
	 */
	private function omslagSeed(array $year, string $newStatus): array {
		$type    = 'APPORTIONMENT_RISK';
		$urgency = 'WARNING';
		if ($newStatus === 'CRITICAL') {
			$type    = 'APPORTIONMENT_CRITICAL';
			$urgency = 'CRITICAL';
		}

		return $this->seedAlert(year: $year, alert: ['type' => $type, 'urgency' => $urgency, 'triggerDate' => gmdate('Y-m-d')]);

	}//end omslagSeed()

	/**
	 * Build the canonical alert seed (type, urgentie, etc) shared across alert kinds.
	 *
	 * @param array<string, mixed> $year  UrencriteriumYear record.
	 * @param array<string, mixed> $alert Keys: type (alert type enum), urgency (alert urgency enum), triggerDate (trigger date Y-m-d).
	 *
	 * @return array<string, mixed> Alert seed.
	 */
	private function seedAlert(array $year, array $alert): array {
		$type        = (string)$alert['type'];
		$urgency     = (string)$alert['urgency'];
		$triggerDate = (string)$alert['triggerDate'];
		$norm = (int)($year['purposeNorm'] ?? 1225);
		$prognose = (float)($year['forecastYearEnd'] ?? 0);
		$deficit = max(0.0, ($norm - $prognose));

		return [
			'administrationId' => (string)($year['administrationId'] ?? ''),
			'enterpriseId' => (string)($year['enterpriseId'] ?? ''),
			'type' => $type,
			'urgency' => $urgency,
			'triggerDate' => $triggerDate,
			'currentHours' => (float)($year['currentHours'] ?? 0),
			'norm' => $norm,
			'forecastYearEnd' => $prognose,
			'deficit' => $deficit,
		];

	}//end seedAlert()
}//end class
