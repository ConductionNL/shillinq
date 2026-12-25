<?php

/**
 * Shillinq GloBE information return XML element builder
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Cbcr
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Cbcr;

use DOMDocument;
use DOMElement;

/**
 * Builds the blocks of a GloBE information return in the layout of the OECD
 * GloBE XML Schema 1.0 (GLOBEXML_v1.0.xsd, design D5).
 *
 * - MessageSpec: sender, NL to NL, message type GIR, new information (GIR101), period and timestamp.
 * - FilingInfo: the filing constituent entity (the ultimate parent, role GIR401),
 *   the accounting standard of the consolidated statements, the period and the group's name.
 * - GeneralSection/CorporateStructure: the ultimate parent and every constituent entity
 *   with its owner and ownership share; an excluded entity as ExcludedEntity.
 * - Summary per jurisdiction: the safe harbour claimed (GIR1203-GIR1205), or the
 *   ETR range and the top-up tax ranges.
 * - JurisdictionSection only for a computed jurisdiction: GLoBETax/ETR/ETRStatus/
 *   ETRComputation with the jurisdiction's OverallComputation and, for NL, the QDMTT
 *   (task 4.4). Per-entity CEComputation is not written; GirXmlDocument refuses the
 *   file where the GIR asks for it.
 *
 * Every block carries a DocSpec whose children sit in the schema's stf namespace.
 *
 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.3
 */
final class GirXmlBuilder {

	/**
	 * The schema's code per safe harbour test (transitional CbCR safe harbours).
	 */
	public const SAFE_HARBOUR_CODES = [
		'de-minimis' => 'GIR1203',
		'simplified-etr' => 'GIR1204',
		'routine-profits' => 'GIR1205',
	];

	/**
	 * The schema's code per excluded-entity type of a group entity.
	 */
	public const EXCLUDED_ENTITY_CODES = [
		'governmental' => 'GIR1001',
		'non-profit' => 'GIR1003',
		'pension-fund' => 'GIR1004',
		'investment-fund-upe' => 'GIR1005',
		'real-estate-investment-vehicle-upe' => 'GIR1006',
	];

	/**
	 * The schema's AdjustmentItem code (GIR20xx, Model Rules art. 3.2) per GloBE income
	 * adjustment type of a computation. A type without one is a missing element.
	 */
	public const ADJUSTMENT_CODES = [
		'excluded-dividends' => 'GIR2003',
		'excluded-equity-gains-losses' => 'GIR2004',
		'asymmetric-fx' => 'GIR2007',
		'policy-disallowed-expenses' => 'GIR2008',
		'prior-period-errors' => 'GIR2009',
		'accrued-pension' => 'GIR2011',
		'stock-based-compensation' => 'GIR2013',
		'arms-length-adjustment' => 'GIR2014',
		'qualified-refundable-tax-credit' => 'GIR2015',
		'intragroup-financing' => 'GIR2018',
	];

	/**
	 * Constructor.
	 *
	 * @param DOMDocument     $doc       The document the elements belong to.
	 * @param string          $namespace The GIR namespace.
	 * @param GirRecordLookup $lookup    Reads the records.
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.3
	 */
	public function __construct(
		private readonly DOMDocument $doc,
		private readonly string $namespace,
		private readonly GirRecordLookup $lookup,
	) {
	}//end __construct()

	/**
	 * An element in the GIR namespace, with text when given.
	 *
	 * @param string      $name The local name.
	 * @param string|null $text The text, null for none.
	 *
	 * @return DOMElement
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.3
	 */
	public function element(string $name, ?string $text = null): DOMElement {
		$element = $this->doc->createElementNS($this->namespace, 'gir:' . $name);
		if ($text !== null) {
			$element->appendChild($this->doc->createTextNode($text));
		}

		return $element;
	}//end element()

	/**
	 * The MessageSpec.
	 *
	 * @param array<string,mixed> $file The file parts.
	 *
	 * @return DOMElement
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.3
	 */
	public function messageSpec(array $file): DOMElement {
		$spec = $this->element(name: 'MessageSpec');
		$year = (string)($file['year'] ?? '0000');
		$this->children(
			parent: $spec,
			children: [
				'SendingEntityIN' => $this->lookup->tinOf(entity: (array)($file['upe'] ?? []))['value'],
				'TransmittingCountry' => 'NL',
				'ReceivingCountry' => 'NL',
				'MessageType' => 'GIR',
				'MessageRefId' => (string)($file['messageRefId'] ?? ''),
				'MessageTypeIndic' => 'GIR101',
				'ReportingPeriod' => $year . '-12-31',
				'Timestamp' => (string)($file['timestamp'] ?? ''),
			]
		);

		return $spec;
	}//end messageSpec()

	/**
	 * The FilingInfo: the filing constituent entity, its accounting, the period, the group's name and a DocSpec.
	 *
	 * @param array<string,mixed> $file The file parts.
	 *
	 * @return DOMElement
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.3
	 */
	public function filingInfo(array $file): DOMElement {
		$upe    = (array)($file['upe'] ?? []);
		$filing = $this->element(name: 'FilingCE');
		$filing->appendChild($this->element(name: 'ResCountryCode', text: $this->lookup->jurisdictionOf(entity: $upe)));
		$filing->appendChild($this->element(name: 'Name', text: $this->lookup->nameOf(entity: $upe)));
		$filing->appendChild($this->tin(entity: $upe));
		$filing->appendChild($this->element(name: 'Role', text: 'GIR401'));

		$accounting = $this->element(name: 'AccountingInfo');
		$this->children(
			parent: $accounting,
			children: [
				'CFSofUPE' => 'GIR501',
				'FAS' => self::accountingStandard(file: $file),
				'Currency' => self::currency(file: $file),
			]
		);

		$year   = (string)($file['year'] ?? '0000');
		$period = $this->element(name: 'Period');
		$this->children(parent: $period, children: ['Start' => $year . '-01-01', 'End' => $year . '-12-31']);

		$info = $this->element(name: 'FilingInfo');
		$info->appendChild($filing);
		$info->appendChild($accounting);
		$info->appendChild($period);
		$info->appendChild($this->element(name: 'NameMNE', text: $this->lookup->nameOf(entity: $upe)));
		$info->appendChild($this->docSpec(file: $file, key: 'filing-info:' . self::returnId(file: $file)));

		return $info;
	}//end filingInfo()

	/**
	 * The GeneralSection with the corporate structure.
	 *
	 * @param array<string,mixed> $file The file parts.
	 *
	 * @return DOMElement
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.3
	 */
	public function generalSection(array $file): DOMElement {
		$upe   = (array)($file['upe'] ?? []);
		$upeId = (string)($upe['id'] ?? '');
		$byId  = self::entitiesById(file: $file);

		$other = $this->element(name: 'OtherUPE');
		$other->appendChild($this->idElement(entity: $upe));
		$upeElement = $this->element(name: 'UPE');
		$upeElement->appendChild($other);

		$structure = $this->element(name: 'CorporateStructure');
		$structure->appendChild($upeElement);
		$excluded = [];
		foreach ($byId as $id => $entity) {
			if ($id === $upeId) {
				continue;
			}

			if (self::excludedCode(entity: $entity) !== '') {
				$excluded[] = $entity;
				continue;
			}

			$owner = ($byId[(string)($entity['parentEntity'] ?? '')] ?? $upe);
			$structure->appendChild($this->constituentEntity(entity: $entity, owner: $owner, ownerIsUpe: ((string)($owner['id'] ?? '') === $upeId)));
		}

		foreach ($excluded as $entity) {
			$structure->appendChild($this->excludedEntity(entity: $entity));
		}

		$section = $this->element(name: 'GeneralSection');
		$section->appendChild($this->element(name: 'RecJurCode', text: 'NL'));
		$section->appendChild($structure);
		$section->appendChild($this->docSpec(file: $file, key: 'general-section:' . self::returnId(file: $file)));

		return $section;
	}//end generalSection()

	/**
	 * The file's group entities by their id.
	 *
	 * @param array<string,mixed> $file The file parts.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function entitiesById(array $file): array {
		$byId = [];
		foreach ((array)($file['entities'] ?? []) as $entity) {
			$byId[(string)(((array)$entity)['id'] ?? '')] = (array)$entity;
		}

		return $byId;
	}//end entitiesById()

	/**
	 * The ExcludedEntity block of an excluded group entity.
	 *
	 * @param array<string,mixed> $entity The excluded entity.
	 *
	 * @return DOMElement
	 */
	private function excludedEntity(array $entity): DOMElement {
		$block = $this->element(name: 'ExcludedEntity');
		$block->appendChild($this->element(name: 'Name', text: $this->lookup->nameOf(entity: $entity)));
		$block->appendChild($this->element(name: 'Type', text: self::excludedCode(entity: $entity)));
		$block->appendChild($this->element(name: 'Change', text: 'false'));

		return $block;
	}//end excludedEntity()

	/**
	 * The Summary of one jurisdiction.
	 *
	 * @param array<string,mixed> $file The file parts.
	 * @param string              $code The jurisdiction.
	 *
	 * @return DOMElement
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.3
	 */
	public function summary(array $file, string $code): DOMElement {
		$summary = $this->element(name: 'Summary');
		$summary->appendChild($this->element(name: 'RecJurCode', text: 'NL'));
		$jurisdiction = $this->element(name: 'Jurisdiction');
		$jurisdiction->appendChild($this->element(name: 'JurisdictionName', text: $code));
		$summary->appendChild($jurisdiction);

		$test = $this->lookup->passedTest(records: $file, code: $code);
		if ($test !== null) {
			$summary->appendChild($this->element(name: 'SafeHarbour', text: self::safeHarbourCode(test: $test)));
		}

		if ($test === null) {
			$computation = ($this->lookup->computationOf(records: $file, code: $code) ?? []);
			$summary->appendChild($this->element(name: 'ETRRange', text: self::etrRange(value: $computation['etrJurisdiction'] ?? null)));
			if ($code === 'NL') {
				$summary->appendChild($this->element(name: 'QDMTTut', text: self::topUpRange(prefix: 'GIR14', value: $computation['qdmttAmount'] ?? 0)));
			}

			$topUp = self::jurisdictionalTopUpTax(computation: $computation);
			$summary->appendChild($this->element(name: 'GLoBETut', text: self::topUpRange(prefix: 'GIR15', value: $topUp)));
		}

		$summary->appendChild($this->docSpec(file: $file, key: 'summary:' . $code));

		return $summary;
	}//end summary()

	/**
	 * The JurisdictionSection of a computed jurisdiction.
	 *
	 * @param array<string,mixed> $file The file parts.
	 * @param string              $code The jurisdiction.
	 *
	 * @return DOMElement
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.3
	 */
	public function jurisdictionSection(array $file, string $code): DOMElement {
		$section = $this->element(name: 'JurisdictionSection');
		$section->appendChild($this->element(name: 'RecJurCode', text: 'NL'));
		$section->appendChild($this->element(name: 'Jurisdiction', text: $code));
		$section->appendChild($this->globeTax(file: $file, code: $code));
		$section->appendChild($this->docSpec(file: $file, key: 'jurisdiction:' . $code));

		return $section;
	}//end jurisdictionSection()

	/**
	 * The schema's code for a safe harbour test, the test itself when it has none.
	 *
	 * @param string $test The test applied.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.3
	 */
	public static function safeHarbourCode(string $test): string {
		return (self::SAFE_HARBOUR_CODES[$test] ?? $test);
	}//end safeHarbourCode()

	/**
	 * The schema's excluded-entity code of an entity: '' for a constituent entity,
	 * the raw type for one the schema has no code for (listed as missing).
	 *
	 * @param array<string,mixed> $entity The entity.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.3
	 */
	public static function excludedCode(array $entity): string {
		$type = trim((string)($entity['excludedEntityType'] ?? ''));
		if ($type === '' || $type === 'none') {
			return '';
		}

		return (self::EXCLUDED_ENTITY_CODES[$type] ?? $type);
	}//end excludedCode()

	/**
	 * The accounting standard of the consolidated statements, '' when the return names none.
	 *
	 * @param array<string,mixed> $file The file parts.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.3
	 */
	public static function accountingStandard(array $file): string {
		return trim((string)(((array)($file['return'] ?? []))['accountingStandard'] ?? ''));
	}//end accountingStandard()

	/**
	 * The GLoBETax block of a computed jurisdiction: one ETR whose ETRComputation
	 * carries the jurisdiction's OverallComputation, with the QDMTT for NL.
	 *
	 * Per-entity CEComputation blocks are not written: the records hold the
	 * computation per jurisdiction. GirXmlDocument::missingElements() refuses the
	 * file where the GIR asks for them (see GirXmlDocument::needsEntityComputations()).
	 *
	 * @param array<string,mixed> $file The file parts.
	 * @param string              $code The jurisdiction.
	 *
	 * @return DOMElement
	 */
	private function globeTax(array $file, string $code): DOMElement {
		$computation = ($this->lookup->computationOf(records: $file, code: $code) ?? []);

		$etrComputation = $this->element(name: 'ETRComputation');
		$etrComputation->appendChild($this->overallComputation(file: $file, code: $code, computation: $computation));

		$status = $this->element(name: 'ETRStatus');
		$status->appendChild($etrComputation);

		$etr = $this->element(name: 'ETR');
		$etr->appendChild($status);

		$tax = $this->element(name: 'GLoBETax');
		$tax->appendChild($etr);

		return $tax;
	}//end globeTax()

	/**
	 * The jurisdiction's OverallComputation (GLOBEXML_v1.0 ETRComputationType), in schema order.
	 *
	 * - FANIL and AdjustedFANIL: the commercial profit before tax (no FANIL adjustments are recorded).
	 * - NetGlobeIncome: the GloBE income with each recorded adjustment under its GIR20xx code.
	 * - IncomeTaxExpense, ETRRate, TopUpTaxPercentage.
	 * - SubstanceExclusion: the payroll and tangible asset carve-outs, when either is recorded.
	 * - ExcessProfits, the QDMTT (NL), TopUpTax after the QDMTT (Art. 5.2.3) and the excess negative tax expense.
	 *
	 * @param array<string,mixed> $file        The file parts.
	 * @param string              $code        The jurisdiction.
	 * @param array<string,mixed> $computation The jurisdiction's computation.
	 *
	 * @return DOMElement
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.4
	 */
	public function overallComputation(array $file, string $code, array $computation): DOMElement {
		$overall = $this->element(name: 'OverallComputation');
		$fanil   = self::whole(value: $computation['commercialProfitBeforeTax'] ?? 0);
		$this->children(parent: $overall, children: ['FANIL' => $fanil, 'AdjustedFANIL' => $fanil]);

		$overall->appendChild($this->netGlobeIncome(computation: $computation));
		$this->children(
			parent: $overall,
			children: [
				'IncomeTaxExpense' => self::whole(value: $computation['incomeTaxExpense'] ?? 0),
				'ETRRate' => self::rate(value: self::fraction(value: $computation['etrJurisdiction'] ?? 0)),
				'TopUpTaxPercentage' => self::rate(value: self::fraction(value: $computation['topUpTaxRate'] ?? 0)),
			]
		);

		$this->appendSubstanceExclusion(overall: $overall, computation: $computation);
		$overall->appendChild($this->element(name: 'ExcessProfits', text: self::whole(value: $computation['excessProfit'] ?? 0)));

		if ($code === 'NL') {
			$this->appendQdmtt(overall: $overall, file: $file, computation: $computation);
		}

		$overall->appendChild($this->element(name: 'TopUpTax', text: self::whole(value: self::jurisdictionalTopUpTax(computation: $computation))));
		$overall->appendChild($this->excessNegativeTaxExpense(computation: $computation));

		return $overall;
	}//end overallComputation()

	/**
	 * The NetGlobeIncome: the GloBE income with each recorded adjustment under its GIR20xx code.
	 *
	 * @param array<string,mixed> $computation The jurisdiction's computation.
	 *
	 * @return DOMElement
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.4
	 */
	private function netGlobeIncome(array $computation): DOMElement {
		$income = $this->element(name: 'NetGlobeIncome');
		$income->appendChild($this->element(name: 'Total', text: self::whole(value: $computation['globeIncome'] ?? 0)));
		foreach ((array)($computation['globeIncomeAdjustments'] ?? []) as $adjustment) {
			$item = self::ADJUSTMENT_CODES[(string)(((array)$adjustment)['type'] ?? '')] ?? '';
			if ($item === '') {
				continue;
			}

			$line = $this->element(name: 'Adjustments');
			$this->children(parent: $line, children: ['Amount' => self::whole(value: ((array)$adjustment)['amount'] ?? 0), 'AdjustmentItem' => $item]);
			$income->appendChild($line);
		}

		return $income;
	}//end netGlobeIncome()

	/**
	 * Appends the SubstanceExclusion with the payroll and tangible asset carve-outs, when either is recorded.
	 *
	 * @param DOMElement          $overall     The OverallComputation being built.
	 * @param array<string,mixed> $computation The jurisdiction's computation.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.4
	 */
	private function appendSubstanceExclusion(DOMElement $overall, array $computation): void {
		if ((float)($computation['payroll'] ?? 0) <= 0 && (float)($computation['tangibleAssetsNbv'] ?? 0) <= 0) {
			return;
		}

		$substance = $this->element(name: 'SubstanceExclusion');
		$this->children(
			parent: $substance,
			children: [
				'Total' => self::whole(value: $computation['substanceBasedIncomeExclusion'] ?? 0),
				'PayrollCost' => self::whole(value: $computation['payroll'] ?? 0),
				'PayrollMarkUp' => self::rate(value: self::fraction(value: $computation['carveOutRatePayroll'] ?? 0)),
				'TangibleAssetValue' => self::whole(value: $computation['tangibleAssetsNbv'] ?? 0),
				'TangibleAssetMarkup' => self::rate(value: self::fraction(value: $computation['carveOutRateTangible'] ?? 0)),
			]
		);
		$overall->appendChild($substance);
	}//end appendSubstanceExclusion()

	/**
	 * Appends the QDMTT of an NL computation, when it applies.
	 *
	 * @param DOMElement          $overall     The OverallComputation being built.
	 * @param array<string,mixed> $file        The file parts.
	 * @param array<string,mixed> $computation The jurisdiction's computation.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.4
	 */
	private function appendQdmtt(DOMElement $overall, array $file, array $computation): void {
		if (($computation['qdmttApplicable'] ?? false) !== true) {
			return;
		}

		$qdmtt = $this->element(name: 'QDMTT');
		$this->children(
			parent: $qdmtt,
			children: [
				'FAS' => self::accountingStandard(file: $file),
				'Amount' => self::whole(value: $computation['qdmttAmount'] ?? 0),
				'MinRate' => self::rate(value: self::fraction(value: $computation['minimumRate'] ?? 0.15)),
				'SBIEAvailable' => 'true',
				'DeMinAvailable' => 'true',
				'Currency' => self::currency(file: $file),
			]
		);
		$overall->appendChild($qdmtt);
	}//end appendQdmtt()

	/**
	 * The ExcessNegTaxExpense: the prior balance, what the year generated and used, and what remains.
	 *
	 * @param array<string,mixed> $computation The jurisdiction's computation.
	 *
	 * @return DOMElement
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.4
	 */
	private function excessNegativeTaxExpense(array $computation): DOMElement {
		$negative = (array)($computation['excessNegativeTaxExpense'] ?? []);
		$prior    = (int)round((float)($negative['priorYearBalance'] ?? 0));
		$created  = (int)round((float)($negative['generatedInYear'] ?? 0));
		$used     = (int)round((float)($negative['utilizedInYear'] ?? 0));
		$excess   = $this->element(name: 'ExcessNegTaxExpense');
		$this->children(
			parent: $excess,
			children: [
				'PriorYearBalance' => (string)$prior,
				'GeneratedInRFY' => (string)$created,
				'UtilizedInRFY' => (string)$used,
				'Remaining' => (string)max(0, $prior + $created - $used),
			]
		);

		return $excess;
	}//end excessNegativeTaxExpense()

	/**
	 * The top-up tax of a jurisdiction after its QDMTT (GloBE Model Rules art. 5.2.3).
	 *
	 * @param array<string,mixed> $computation The jurisdiction's computation.
	 *
	 * @return float
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.4
	 */
	public static function jurisdictionalTopUpTax(array $computation): float {
		$qdmtt = 0.0;
		if (($computation['qdmttApplicable'] ?? false) === true) {
			$qdmtt = (float)($computation['qdmttAmount'] ?? 0);
		}

		return max(0.0, (float)($computation['topUpTaxAmount'] ?? 0) - $qdmtt);
	}//end jurisdictionalTopUpTax()

	/**
	 * A constituent entity: its identification and its owner's share.
	 *
	 * @param array<string,mixed> $entity     The entity.
	 * @param array<string,mixed> $owner      Its parent entity, the ultimate parent when it names none.
	 * @param bool                $ownerIsUpe Whether the owner is the ultimate parent.
	 *
	 * @return DOMElement
	 */
	private function constituentEntity(array $entity, array $owner, bool $ownerIsUpe): DOMElement {
		$element = $this->element(name: 'CE');
		$element->appendChild($this->idElement(entity: $entity));

		$type = 'GIR802';
		if ($ownerIsUpe === true) {
			$type = 'GIR801';
		}

		$ownership = $this->element(name: 'Ownership');
		$ownership->appendChild($this->element(name: 'OwnershipType', text: $type));
		$ownership->appendChild($this->tin(entity: $owner));
		$share = ((float)($entity['consolidationPercentage'] ?? 100)) / 100;
		$ownership->appendChild($this->element(name: 'OwnershipPercentage', text: self::rate(value: max(0.0, min(1.0, $share)))));
		$element->appendChild($ownership);

		return $element;
	}//end constituentEntity()

	/**
	 * An entity's identification (ID_Type): name, residence, TIN, the GloBE rules
	 * applied (GIR205 not applicable unless the entity names them) and its status
	 * as constituent entity (GIR301).
	 *
	 * @param array<string,mixed> $entity The entity.
	 *
	 * @return DOMElement
	 */
	private function idElement(array $entity): DOMElement {
		$element = $this->element(name: 'ID');
		$element->appendChild($this->element(name: 'Name', text: $this->lookup->nameOf(entity: $entity)));
		$element->appendChild($this->element(name: 'ResCountryCode', text: $this->lookup->jurisdictionOf(entity: $entity)));
		$element->appendChild($this->tin(entity: $entity));

		$rules = array_values(array_filter(array_map('strval', (array)($entity['globeRules'] ?? []))));
		if ($rules === []) {
			$rules = ['GIR205'];
		}

		foreach ($rules as $rule) {
			$element->appendChild($this->element(name: 'Rules', text: $rule));
		}

		$element->appendChild($this->element(name: 'GlobeStatus', text: 'GIR301'));

		return $element;
	}//end idElement()

	/**
	 * An entity's TIN with its issuer and, for an RSIN, its type.
	 *
	 * @param array<string,mixed> $entity The entity.
	 *
	 * @return DOMElement
	 */
	private function tin(array $entity): DOMElement {
		$tin     = $this->lookup->tinOf(entity: $entity);
		$element = $this->element(name: 'TIN', text: $tin['value']);
		if ($tin['issuedBy'] !== '') {
			$element->setAttribute('issuedBy', $tin['issuedBy']);
		}

		if ($tin['type'] !== '') {
			$element->setAttribute('TypeOfTIN', $tin['type']);
		}

		return $element;
	}//end tin()

	/**
	 * A DocSpec for a record key: a new record (OECD1) with its DocRefId, the children in the stf namespace.
	 *
	 * @param array<string,mixed> $file The file parts.
	 * @param string              $key  The record key.
	 *
	 * @return DOMElement
	 */
	private function docSpec(array $file, string $key): DOMElement {
		$spec = $this->element(name: 'DocSpec');
		$spec->appendChild($this->doc->createElementNS(GirXmlDocument::NS_STF, 'stf:DocTypeIndic', 'OECD1'));
		$refId = $this->doc->createElementNS(GirXmlDocument::NS_STF, 'stf:DocRefId');
		$refId->appendChild($this->doc->createTextNode((string)(((array)($file['docRefIds'] ?? []))[$key] ?? $key)));
		$spec->appendChild($refId);

		return $spec;
	}//end docSpec()

	/**
	 * Append a text child per name.
	 *
	 * @param DOMElement           $parent   The parent.
	 * @param array<string,string> $children Local name => text.
	 *
	 * @return void
	 */
	private function children(DOMElement $parent, array $children): void {
		foreach ($children as $name => $text) {
			$parent->appendChild($this->element(name: (string)$name, text: $text));
		}
	}//end children()

	/**
	 * The ETR range code of an effective tax rate (a fraction; GIR1314 when not computed).
	 *
	 * @param mixed $value The rate.
	 *
	 * @return string
	 */
	private static function etrRange(mixed $value): string {
		if (is_numeric($value) === false) {
			return 'GIR1314';
		}

		$band = (int)floor(((float)$value * 100) / 2.5);

		return 'GIR' . (1301 + max(0, min(12, $band)));
	}//end etrRange()

	/**
	 * The range code of a top-up tax amount in euros: no top-up tax, below 1 million, and on.
	 *
	 * @param string $prefix The code list's prefix (GIR14 QDMTT, GIR15 GloBE).
	 * @param mixed  $value  The amount.
	 *
	 * @return string
	 */
	private static function topUpRange(string $prefix, mixed $value): string {
		$amount = (float)$value;
		$bounds = [0.0, 1000000.0, 5000000.0, 25000000.0, 50000000.0, 75000000.0, 100000000.0, 250000000.0];
		if ($amount <= 0.0) {
			return $prefix . '01';
		}

		$index = 2;
		foreach (array_slice($bounds, 1) as $bound) {
			if ($amount < $bound) {
				return $prefix . sprintf('%02d', $index);
			}

			$index++;
		}

		return $prefix . '09';
	}//end topUpRange()

	/**
	 * The file's currency.
	 *
	 * @param array<string,mixed> $file The file parts.
	 *
	 * @return string
	 */
	private static function currency(array $file): string {
		$currency = strtoupper(trim((string)($file['currency'] ?? '')));
		if ($currency === '') {
			$currency = 'EUR';
		}

		return $currency;
	}//end currency()

	/**
	 * An amount in whole units.
	 *
	 * @param mixed $value The amount.
	 *
	 * @return string
	 */
	private static function whole(mixed $value): string {
		return (string)(int)round((float)$value);
	}//end whole()

	/**
	 * A rate as a fraction between 0 and 1 (the schema's percentage type).
	 *
	 * @param mixed $value The rate.
	 *
	 * @return float
	 */
	private static function fraction(mixed $value): float {
		return max(0.0, min(1.0, (float)$value));
	}//end fraction()

	/**
	 * A rate with four decimals.
	 *
	 * @param mixed $value The rate.
	 *
	 * @return string
	 */
	private static function rate(mixed $value): string {
		return number_format((float)$value, 4, '.', '');
	}//end rate()

	/**
	 * The return's id.
	 *
	 * @param array<string,mixed> $file The file parts.
	 *
	 * @return string
	 */
	private static function returnId(array $file): string {
		return (string)(((array)($file['return'] ?? []))['id'] ?? '');
	}//end returnId()
}//end class
