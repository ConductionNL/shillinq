<?php

/**
 * Shillinq GloBE information return XML document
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

/**
 * Renders a GloBE information return in the layout of the OECD GIR XML Schema (January 2025).
 *
 * The document is built from records only: the return, the ultimate parent,
 * the group's entities in the minimum tax, the safe harbour records and the
 * jurisdiction computations (design D5). Before rendering, missingElements()
 * lists every mandatory element those records cannot fill: a computed
 * jurisdiction is reported at jurisdiction level (OverallComputation, task 4.4);
 * its figures per constituent entity are not recorded, so where the GIR asks for
 * them (needsEntityComputations()) they are listed. The generator renders
 * nothing while that list is not empty.
 *
 * The namespace is the one the bundled main schema declares; until task 2.1
 * bundles the set, the file is refused by validation anyway (CbcXsdSet), so the
 * fallback namespace never reaches a stored file.
 *
 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.3
 */
final class GirXmlDocument {

	/**
	 * The GIR message namespace used while the set does not name one.
	 */
	public const NS_GIR = 'urn:oecd:ties:globe:v1';

	/**
	 * The schema version written on the root.
	 */
	public const VERSION = '1.0';

	/**
	 * The namespace of the DocSpec's children (oecdglobetypes_v5.0.xsd).
	 */
	public const NS_STF = 'urn:oecd:ties:globestf:v5';

	/**
	 * The TIN value of an entity without a tax identification number.
	 */
	public const NO_TIN = 'NOTIN';

	/**
	 * The TIN type of a Dutch RSIN (FAQ GIR).
	 */
	public const DUTCH_TIN_TYPE = 'GIR3001';

	/**
	 * The per-entity elements of a computed jurisdiction the records do not hold
	 * (CEComputation of GLOBEXML_v1.0): asked for wherever the transitional simplified
	 * jurisdictional reporting does not apply.
	 *
	 * @var array<int,string>
	 */
	public const ENTITY_ELEMENTS = [
		'JurisdictionSection/GLoBETax/ETR/ETRStatus/ETRComputation/CEComputation/AdjustedFANIL',
		'JurisdictionSection/GLoBETax/ETR/ETRStatus/ETRComputation/CEComputation/NetGlobeIncome',
		'JurisdictionSection/GLoBETax/ETR/ETRStatus/ETRComputation/CEComputation/AdjustedCoveredTax',
	];

	/**
	 * The jurisdiction's OverallComputation elements and the computation field each is read from.
	 *
	 * @var array<string,string>
	 */
	public const OVERALL_ELEMENTS = [
		'commercialProfitBeforeTax' => 'FANIL',
		'globeIncome' => 'NetGlobeIncome/Total',
		'incomeTaxExpense' => 'IncomeTaxExpense',
		'etrJurisdiction' => 'ETRRate',
		'topUpTaxRate' => 'TopUpTaxPercentage',
		'excessProfit' => 'ExcessProfits',
		'topUpTaxAmount' => 'TopUpTax',
	];

	/**
	 * The path of the OverallComputation block.
	 */
	public const OVERALL_PATH = 'JurisdictionSection/GLoBETax/ETR/ETRStatus/ETRComputation/OverallComputation/';

	/**
	 * The last fiscal year that may start under the transitional simplified jurisdictional reporting.
	 */
	public const SIMPLIFIED_REPORTING_LAST_YEAR = 2028;

	/**
	 * The schema set the file is validated against.
	 *
	 * @var CbcXsdSet
	 */
	private readonly CbcXsdSet $xsd;

	/**
	 * Reads the records.
	 *
	 * @var GirRecordLookup
	 */
	private readonly GirRecordLookup $lookup;

	/**
	 * Constructor.
	 *
	 * @param string|null $xsdFolder The folder holding the GIR set; null for the bundled one.
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.3
	 */
	public function __construct(?string $xsdFolder = null) {
		$this->xsd    = new CbcXsdSet(folder: $xsdFolder, mainXsd: CbcXsdSet::GIR_MAIN_XSD, folderName: CbcXsdSet::GIR_FOLDER, version: self::VERSION);
		$this->lookup = new GirRecordLookup();
	}//end __construct()

	/**
	 * Validate a rendered file against the GIR schema set.
	 *
	 * @param string $xml The file.
	 *
	 * @return array{valid:bool,errors:array<int,array{line:int,element:string,message:string}>,schemaVersion:string,xsdChecksum:string}
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.3
	 */
	public function validate(string $xml): array {
		return $this->xsd->validate(xml: $xml);
	}//end validate()

	/**
	 * Every mandatory element the records cannot fill, per jurisdiction and entity.
	 *
	 * A jurisdiction under a passed safe harbour test needs its election only.
	 * A computed jurisdiction needs its computation with the figures of its
	 * OverallComputation and, where the GIR asks for them, per constituent entity
	 * resident there, the entity's FANIL, GloBE income and covered taxes.
	 * Every entity needs a tax identification number.
	 *
	 * @param array<string,mixed> $records The records of CbcrCheckRunner::girRecords().
	 *
	 * @return array<int,array{jurisdiction:string,entity:string,element:string}>
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.3
	 */
	public function missingElements(array $records): array {
		return array_merge(
			$this->filingGaps(records: $records),
			$this->entityGaps(entities: (array)($records['entities'] ?? [])),
			$this->jurisdictionGaps(records: $records)
		);
	}//end missingElements()

	/**
	 * The filing information the GIR needs and the records lack: the UPE and the accounting standard.
	 *
	 * @param array<string,mixed> $records The records of CbcrCheckRunner::girRecords().
	 *
	 * @return array<int,array{jurisdiction:string,entity:string,element:string}>
	 */
	private function filingGaps(array $records): array {
		$gaps = [];
		if (($records['upe'] ?? null) === null) {
			$gaps[] = ['jurisdiction' => '', 'entity' => '', 'element' => 'FilingInfo/FilingCE'];
		}

		if (array_key_exists('return', $records) === true && GirXmlBuilder::accountingStandard(file: $records) === '') {
			$gaps[] = ['jurisdiction' => '', 'entity' => '', 'element' => 'FilingInfo/AccountingInfo/FAS'];
		}

		return $gaps;
	}//end filingGaps()

	/**
	 * What the constituent entities lack: a valid excluded-entity type and a tax identification number.
	 *
	 * @param array<int|string,mixed> $entities The constituent entities.
	 *
	 * @return array<int,array{jurisdiction:string,entity:string,element:string}>
	 */
	private function entityGaps(array $entities): array {
		$gaps = [];
		foreach ($entities as $entity) {
			$gaps = array_merge($gaps, $this->entityElementGaps(entity: (array)$entity));
		}

		return $gaps;
	}//end entityGaps()

	/**
	 * What one constituent entity lacks.
	 *
	 * @param array<string,mixed> $entity The entity.
	 *
	 * @return array<int,array{jurisdiction:string,entity:string,element:string}>
	 */
	private function entityElementGaps(array $entity): array {
		$gaps     = [];
		$excluded = GirXmlBuilder::excludedCode(entity: $entity);
		if ($excluded !== '' && in_array($excluded, GirXmlBuilder::EXCLUDED_ENTITY_CODES, true) === false) {
			$gaps[] = $this->entityGap(entity: $entity, element: 'GeneralSection/CorporateStructure/ExcludedEntity/Type');
		}

		if ($this->lookup->tinOf(entity: $entity)['value'] === self::NO_TIN) {
			$gaps[] = $this->entityGap(entity: $entity, element: 'TIN');
		}

		return $gaps;
	}//end entityElementGaps()

	/**
	 * A missing element of an entity, named by its jurisdiction and name.
	 *
	 * @param array<string,mixed> $entity  The entity.
	 * @param string              $element The missing element.
	 *
	 * @return array{jurisdiction:string,entity:string,element:string}
	 */
	private function entityGap(array $entity, string $element): array {
		$jurisdiction = $this->lookup->jurisdictionOf(entity: $entity);
		return ['jurisdiction' => $jurisdiction, 'entity' => $this->lookup->nameOf(entity: $entity), 'element' => $element];
	}//end entityGap()

	/**
	 * What the jurisdictions without a passed safe harbour test lack in their computation.
	 *
	 * @param array<string,mixed> $records The records of CbcrCheckRunner::girRecords().
	 *
	 * @return array<int,array{jurisdiction:string,entity:string,element:string}>
	 */
	private function jurisdictionGaps(array $records): array {
		$gaps = [];
		foreach ((array)($records['jurisdictions'] ?? []) as $code) {
			if ($this->lookup->passedTest(records: $records, code: (string)$code) === null) {
				$gaps = array_merge($gaps, $this->computedJurisdictionGaps(records: $records, code: (string)$code));
			}
		}

		return $gaps;
	}//end jurisdictionGaps()

	/**
	 * Render the file.
	 *
	 * @param array<string,mixed> $file The parts: `return` (GlobeInformationReturn), `upe`, `entities`,
	 *                                  `safeHarbours`, `computations`, `jurisdictions` (see
	 *                                  CbcrCheckRunner::girRecords()), `year`, `messageRefId`, `timestamp`
	 *                                  (ISO 8601), `docRefIds` (record key => DocRefId), `language`
	 *                                  and `currency`.
	 *
	 * @return string The XML.
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.3
	 */
	public function render(array $file): string {
		$namespace = $this->xsd->targetNamespace();
		if ($namespace === '') {
			$namespace = self::NS_GIR;
		}

		$doc = new DOMDocument('1.0', 'UTF-8');

		$doc->formatOutput = true;

		$root = $doc->createElementNS($namespace, 'gir:GLOBE_OECD');
		$root->setAttribute('version', self::VERSION);
		$doc->appendChild($root);

		$builder = new GirXmlBuilder(doc: $doc, namespace: $namespace, lookup: $this->lookup);
		$root->appendChild($builder->messageSpec(file: $file));

		$body = $builder->element(name: 'GLOBEBody');
		$root->appendChild($body);
		$body->appendChild($builder->filingInfo(file: $file));
		$body->appendChild($builder->generalSection(file: $file));

		foreach ((array)($file['jurisdictions'] ?? []) as $code) {
			$body->appendChild($builder->summary(file: $file, code: (string)$code));
		}

		foreach ((array)($file['jurisdictions'] ?? []) as $code) {
			if ($this->lookup->passedTest(records: $file, code: (string)$code) === null) {
				$body->appendChild($builder->jurisdictionSection(file: $file, code: (string)$code));
			}
		}

		return (string)$doc->saveXML();
	}//end render()

	/**
	 * An entity's TIN as the GIR asks it (see GirRecordLookup::tinOf()).
	 *
	 * @param array<string,mixed> $entity The GroupEntityRegistry row.
	 *
	 * @return array{value:string,issuedBy:string,type:string}
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.3
	 */
	public function tinOf(array $entity): array {
		return $this->lookup->tinOf(entity: $entity);
	}//end tinOf()

	/**
	 * The record keys a DocSpec is written for: the filing info, the general section and each jurisdiction.
	 *
	 * @param string            $returnId      The return.
	 * @param array<int,string> $jurisdictions The jurisdictions.
	 *
	 * @return array<int,string>
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.3
	 */
	public function docRefKeys(string $returnId, array $jurisdictions): array {
		$keys = ['filing-info:' . $returnId, 'general-section:' . $returnId];
		foreach ($jurisdictions as $code) {
			$keys[] = 'summary:' . strtoupper((string)$code);
			$keys[] = 'jurisdiction:' . strtoupper((string)$code);
		}

		return $keys;
	}//end docRefKeys()

	/**
	 * Whether the GIR asks for a computed jurisdiction's figures per constituent entity.
	 *
	 * The GIR's transitional simplified jurisdictional reporting framework lets a
	 * filing report a jurisdiction at jurisdiction level for fiscal years starting
	 * on or before 31 December 2028, unless top-up tax is allocated to constituent
	 * entities under the IIR or UTPR. Read conservatively: per-entity figures are
	 * needed when the year is later or unknown, when any top-up tax is left after
	 * the jurisdiction's QDMTT, or when an IIR or UTPR amount is recorded.
	 *
	 * @param array<string,mixed> $records     The records (with `year` or `return.period`).
	 * @param array<string,mixed> $computation The jurisdiction's computation.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.4
	 */
	public static function needsEntityComputations(array $records, array $computation): bool {
		$year = (int)preg_replace('/\D/', '', (string)($records['year'] ?? (((array)($records['return'] ?? []))['period'] ?? '')));
		if ($year === 0 || $year > self::SIMPLIFIED_REPORTING_LAST_YEAR) {
			return true;
		}

		if (GirXmlBuilder::jurisdictionalTopUpTax(computation: $computation) > 0.0) {
			return true;
		}

		return (float)($computation['iirAmount'] ?? 0) > 0.0 || (float)($computation['utprAmount'] ?? 0) > 0.0;
	}//end needsEntityComputations()

	/**
	 * What a jurisdiction without a passed test lacks: its computation, its entities,
	 * the figures of its OverallComputation and, where the GIR asks for them, the
	 * per-entity figures.
	 *
	 * @param array<string,mixed> $records The records.
	 * @param string              $code    The jurisdiction.
	 *
	 * @return array<int,array{jurisdiction:string,entity:string,element:string}>
	 */
	private function computedJurisdictionGaps(array $records, string $code): array {
		$gaps        = [];
		$computation = $this->lookup->computationOf(records: $records, code: $code);
		if ($computation === null) {
			$gaps[] = ['jurisdiction' => $code, 'entity' => '', 'element' => 'JurisdictionSection/GLoBETax/ETR'];
		}

		$residents = $this->lookup->residentsOf(entities: (array)($records['entities'] ?? []), code: $code);
		if ($residents === []) {
			$gaps[] = ['jurisdiction' => $code, 'entity' => '', 'element' => 'JurisdictionSection/GLoBETax/ETR/ETRStatus/ETRComputation/CEComputation'];
		}

		if ($computation === null) {
			return $gaps;
		}

		$gaps = array_merge($gaps, self::overallGaps(computation: $computation, code: $code));

		if (self::needsEntityComputations(records: $records, computation: $computation) === true) {
			foreach ($residents as $entity) {
				foreach (self::ENTITY_ELEMENTS as $element) {
					$gaps[] = ['jurisdiction' => $code, 'entity' => $this->lookup->nameOf(entity: $entity), 'element' => $element];
				}
			}
		}

		return $gaps;
	}//end computedJurisdictionGaps()

	/**
	 * The OverallComputation figures a computation does not hold: an unrecorded figure,
	 * an adjustment type without a GIR code, the QDMTT amount of an NL QDMTT, and the
	 * excess negative tax expense when the adjusted covered taxes are negative.
	 *
	 * @param array<string,mixed> $computation The computation.
	 * @param string              $code        The jurisdiction.
	 *
	 * @return array<int,array{jurisdiction:string,entity:string,element:string}>
	 */
	private static function overallGaps(array $computation, string $code): array {
		return array_merge(
			self::fieldGaps(computation: $computation, code: $code),
			self::adjustmentGaps(computation: $computation, code: $code),
			self::conditionalGaps(computation: $computation, code: $code)
		);
	}//end overallGaps()

	/**
	 * A missing element of a jurisdiction's overall computation.
	 *
	 * @param string $code The jurisdiction.
	 * @param string $path The element path below the overall computation.
	 *
	 * @return array{jurisdiction:string,entity:string,element:string}
	 */
	private static function overallGap(string $code, string $path): array {
		return ['jurisdiction' => $code, 'entity' => '', 'element' => self::OVERALL_PATH . $path];
	}//end overallGap()

	/**
	 * The figures of the overall computation that are not numbers.
	 *
	 * @param array<string,mixed> $computation The computation.
	 * @param string              $code        The jurisdiction.
	 *
	 * @return array<int,array{jurisdiction:string,entity:string,element:string}>
	 */
	private static function fieldGaps(array $computation, string $code): array {
		$gaps = [];
		foreach (self::OVERALL_ELEMENTS as $field => $element) {
			if (is_numeric($computation[$field] ?? null) === false) {
				$gaps[] = self::overallGap(code: $code, path: $element);
			}
		}

		return $gaps;
	}//end fieldGaps()

	/**
	 * The adjustments whose type has no GIR code.
	 *
	 * @param array<string,mixed> $computation The computation.
	 * @param string              $code        The jurisdiction.
	 *
	 * @return array<int,array{jurisdiction:string,entity:string,element:string}>
	 */
	private static function adjustmentGaps(array $computation, string $code): array {
		$gaps = [];
		foreach ((array)($computation['globeIncomeAdjustments'] ?? []) as $adjustment) {
			if (array_key_exists((string)(((array)$adjustment)['type'] ?? ''), GirXmlBuilder::ADJUSTMENT_CODES) === false) {
				$gaps[] = self::overallGap(code: $code, path: 'NetGlobeIncome/Adjustments/AdjustmentItem');
			}
		}

		return $gaps;
	}//end adjustmentGaps()

	/**
	 * The QDMTT amount of an NL QDMTT and the excess negative tax expense of negative adjusted covered taxes, when missing.
	 *
	 * @param array<string,mixed> $computation The computation.
	 * @param string              $code        The jurisdiction.
	 *
	 * @return array<int,array{jurisdiction:string,entity:string,element:string}>
	 */
	private static function conditionalGaps(array $computation, string $code): array {
		return array_merge(self::qdmttGaps(computation: $computation, code: $code), self::negativeTaxGaps(computation: $computation, code: $code));
	}//end conditionalGaps()

	/**
	 * The QDMTT amount of an NL QDMTT, when missing.
	 *
	 * @param array<string,mixed> $computation The computation.
	 * @param string              $code        The jurisdiction.
	 *
	 * @return array<int,array{jurisdiction:string,entity:string,element:string}>
	 */
	private static function qdmttGaps(array $computation, string $code): array {
		$qdmtt = ($code === 'NL' && ($computation['qdmttApplicable'] ?? false) === true);
		if ($qdmtt === true && is_numeric($computation['qdmttAmount'] ?? null) === false) {
			return [self::overallGap(code: $code, path: 'QDMTT/Amount')];
		}

		return [];
	}//end qdmttGaps()

	/**
	 * The excess negative tax expense of negative adjusted covered taxes, when missing.
	 *
	 * @param array<string,mixed> $computation The computation.
	 * @param string              $code        The jurisdiction.
	 *
	 * @return array<int,array{jurisdiction:string,entity:string,element:string}>
	 */
	private static function negativeTaxGaps(array $computation, string $code): array {
		$negative = ((float)($computation['adjustedCoveredTaxes'] ?? 0) < 0.0);
		if ($negative === true && is_array($computation['excessNegativeTaxExpense'] ?? null) === false) {
			return [self::overallGap(code: $code, path: 'ExcessNegTaxExpense')];
		}

		return [];
	}//end negativeTaxGaps()
}//end class
