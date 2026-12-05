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
 * - JurisdictionSection only for a computed jurisdiction: its ETR computation and,
 *   for NL, the QDMTT amount. That block is not mapped to the schema yet, so a file
 *   with a computed jurisdiction fails validation and is never stored.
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
		$byId  = [];
		foreach ((array)($file['entities'] ?? []) as $entity) {
			$byId[(string)(((array)$entity)['id'] ?? '')] = (array)$entity;
		}

		$other = $this->element(name: 'OtherUPE');
		$other->appendChild($this->id(entity: $upe));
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
			$block = $this->element(name: 'ExcludedEntity');
			$block->appendChild($this->element(name: 'Name', text: $this->lookup->nameOf(entity: $entity)));
			$block->appendChild($this->element(name: 'Type', text: self::excludedCode(entity: $entity)));
			$block->appendChild($this->element(name: 'Change', text: 'false'));
			$structure->appendChild($block);
		}

		$section = $this->element(name: 'GeneralSection');
		$section->appendChild($this->element(name: 'RecJurCode', text: 'NL'));
		$section->appendChild($structure);
		$section->appendChild($this->docSpec(file: $file, key: 'general-section:' . self::returnId(file: $file)));

		return $section;
	}//end generalSection()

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

			$summary->appendChild($this->element(name: 'GLoBETut', text: self::topUpRange(prefix: 'GIR15', value: $computation['topUpTaxAmount'] ?? 0)));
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
	 * The GLoBETax block of a computed jurisdiction, with the QDMTT for NL.
	 *
	 * @param array<string,mixed> $file The file parts.
	 * @param string              $code The jurisdiction.
	 *
	 * @return DOMElement
	 */
	private function globeTax(array $file, string $code): DOMElement {
		$computation = ($this->lookup->computationOf(records: $file, code: $code) ?? []);

		$etr = $this->element(name: 'ETR');
		$etr->appendChild($this->element(name: 'ETRRate', text: self::rate(value: $computation['etrJurisdiction'] ?? 0)));
		$etr->appendChild($this->amount(name: 'GLoBEIncome', value: $computation['globeIncome'] ?? 0, file: $file));
		$etr->appendChild($this->amount(name: 'AdjustedCoveredTaxes', value: $computation['adjustedCoveredTaxes'] ?? 0, file: $file));
		$etr->appendChild($this->amount(name: 'SubstanceExclusion', value: $computation['substanceBasedIncomeExclusion'] ?? 0, file: $file));
		$etr->appendChild($this->amount(name: 'TopUpTax', value: $computation['topUpTaxAmount'] ?? 0, file: $file));

		$tax = $this->element(name: 'GLoBETax');
		$tax->appendChild($etr);

		if ($code === 'NL' && ($computation['qdmttApplicable'] ?? false) === true) {
			$qdmtt = $this->element(name: 'QDMTT');
			$qdmtt->appendChild($this->amount(name: 'Amount', value: $computation['qdmttAmount'] ?? 0, file: $file));
			$qdmtt->appendChild($this->element(name: 'Currency', text: self::currency(file: $file)));
			$tax->appendChild($qdmtt);
		}

		return $tax;
	}//end globeTax()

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
		$element->appendChild($this->id(entity: $entity));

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
	private function id(array $entity): DOMElement {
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
	}//end id()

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
	 * An amount in whole units with its currency.
	 *
	 * @param string              $name  The local name.
	 * @param mixed               $value The amount.
	 * @param array<string,mixed> $file  The file parts.
	 *
	 * @return DOMElement
	 */
	private function amount(string $name, mixed $value, array $file): DOMElement {
		$element = $this->element(name: $name, text: (string)(int)round((float)$value));
		$element->setAttribute('currCode', self::currency(file: $file));

		return $element;
	}//end amount()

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
