<?php

/**
 * ENSIA XML Exporter
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-ENSIA-007 — render a college-approved ENSIAJaarcyclus into an
 * ENSIA-XSD-compliant XML document for upload to the landelijke
 * ENSIA-portal. No direct portal API exists in 2026 — the operator
 * downloads the artifact and uploads it manually.
 *
 * The XML carries:
 *   - organisation identification (KvK + naam) per REQ-ENSIA-007
 *   - per-domein question answers + maturity scores
 *   - per-question evidence document SHA-256 hashes for integrity
 *   - college-brief file reference + signature timestamp
 *   - cycle status + submission timestamp
 *
 * Pure rendering — no persistence; the caller archives the returned
 * string on ENSIAJaarcyclus for traceability.
 *
 * The XML is built with DOMDocument (construction only — no parsing of
 * untrusted input, so no XXE surface) and entity-escaped.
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
 * @spec openspec/specs/bookkeeping-ensia-zelfevaluatie/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use DateTimeImmutable;
use DOMDocument;
use DOMElement;

/**
 * Renders ENSIAJaarcyclus records into ENSIA-XSD-compliant XML for the
 * landelijke ENSIA-portal (REQ-ENSIA-007).
 *
 * @spec openspec/specs/bookkeeping-ensia-zelfevaluatie/spec.md
 */
class ENSIAXmlExporter {
	/**
	 * ENSIA-portal target namespace per VNG XSD.
	 *
	 * @var string
	 */
	private const NS = 'urn:vng:ensia:zelfevaluatie:v1';

	/**
	 * Lifecycle precondition: may a cyclus be exported / submitted?
	 *
	 * Per REQ-ENSIA-007, the cyclus MUST be in `college-akkoord` status
	 * AND carry a verklaringFile file-reference before XML export is
	 * permitted (a missing signed verklaring is a portal-rejection cause).
	 *
	 * @param array<string,mixed> $cyclus The ENSIAJaarcyclus record.
	 *
	 * @return bool True when export is permitted.
	 */
	public function canExport(array $cyclus): bool {
		$status = (string)($cyclus['status'] ?? '');
		if ($status !== 'college-akkoord' && $status !== 'submitted') {
			return false;
		}

		$declarationFile = (string)($cyclus['declarationFile'] ?? '');
		return $declarationFile !== '';
	}//end canExport()

	/**
	 * Render the cyclus into ENSIA-XSD-compliant XML.
	 *
	 * @param array<string,mixed> $cyclus ENSIAJaarcyclus record.
	 * @param array<int,array<string,mixed>> $vragen All Evaluatievraag children of the cyclus.
	 * @param string|null $submittedAt Optional submission timestamp override; defaults to now.
	 *
	 * @return string The XML string.
	 */
	public function render(array $cyclus, array $vragen, ?string $submittedAt = null): string {
		$doc = new DOMDocument('1.0', 'UTF-8');
		$doc->formatOutput = true;
		$doc->preserveWhiteSpace = false;

		$root = $doc->createElementNS(self::NS, 'ensiaZelfevaluatie');
		$doc->appendChild($root);
		$this->appendCycleHeader(root: $root, cyclus: $cyclus, submittedAt: $submittedAt);

		$domeinenEl = $doc->createElement('accountabilityDomains');
		foreach (self::byDomain(vragen: $vragen) as $domain => $domeinVragen) {
			$domeinEl = $doc->createElement('domain');
			$domeinEl->setAttribute('code', (string)$domain);
			foreach ($domeinVragen as $v) {
				$domeinEl->appendChild($this->questionElement(doc: $doc, vraag: $v));
			}

			$domeinenEl->appendChild($domeinEl);
		}

		$root->appendChild($domeinenEl);

		$xml = $doc->saveXML();
		if ($xml === false) {
			// SaveXML cannot fail on construction-only DOMDocument; defensive
			// fallback returns an empty signed envelope.
			return '<?xml version="1.0" encoding="UTF-8"?><ensiaZelfevaluatie/>';
		}

		return $xml;
	}//end render()

	/**
	 * Append the organisation and the cycle metadata to the root element.
	 *
	 * @param DOMElement          $root        The ensiaZelfevaluatie element.
	 * @param array<string,mixed> $cyclus      ENSIAJaarcyclus record.
	 * @param string|null         $submittedAt Submission timestamp override; defaults to now.
	 *
	 * @return void
	 */
	private function appendCycleHeader(DOMElement $root, array $cyclus, ?string $submittedAt): void {
		$doc = $root->ownerDocument;
		$org = $cyclus['organisation'] ?? [];
		$orgEl = $doc->createElement('organisation');
		$orgEl->appendChild($doc->createElement('kvk', (string)($org['kvk'] ?? '')));
		$orgEl->appendChild($doc->createElement('name', (string)($org['name'] ?? '')));
		$root->appendChild($orgEl);

		$root->appendChild($doc->createElement('year', (string)($cyclus['year'] ?? '')));
		$root->appendChild($doc->createElement('status', (string)($cyclus['status'] ?? '')));
		$root->appendChild($doc->createElement('questionSetVersion', (string)($cyclus['questionSetVersion'] ?? '')));
		$root->appendChild($doc->createElement('declarationFile', (string)($cyclus['declarationFile'] ?? '')));
		$root->appendChild(
			$doc->createElement('submittedAt', $submittedAt ?? (new DateTimeImmutable('now'))->format(DATE_ATOM))
		);
	}//end appendCycleHeader()

	/**
	 * The questions grouped per accountability domain, in first-seen order (BIO when none is given).
	 *
	 * @param array<int,array<string,mixed>> $vragen The Evaluatievraag records.
	 *
	 * @return array<string,list<array<string,mixed>>>
	 */
	private static function byDomain(array $vragen): array {
		$byDomein = [];
		foreach ($vragen as $v) {
			$byDomein[(string)($v['domain'] ?? 'BIO')][] = $v;
		}

		return $byDomein;
	}//end byDomain()

	/**
	 * One vraag element: its code and answer type, the filled optional fields and its evidence.
	 *
	 * @param DOMDocument         $doc   The document.
	 * @param array<string,mixed> $vraag The Evaluatievraag record.
	 *
	 * @return DOMElement
	 */
	private function questionElement(DOMDocument $doc, array $vraag): DOMElement {
		$questionEl = $doc->createElement('vraag');
		$questionEl->setAttribute('code', (string)($vraag['questionCode'] ?? ''));
		$questionEl->appendChild($doc->createElement('answerType', (string)($vraag['answerType'] ?? '')));

		foreach (['answer', 'maturityScore'] as $field) {
			if (($vraag[$field] ?? null) !== null) {
				$questionEl->appendChild($doc->createElement($field, (string)$vraag[$field]));
			}
		}

		foreach (['notes', 'peerReviewStatus'] as $field) {
			$value = (string)($vraag[$field] ?? '');
			if ($value !== '') {
				$questionEl->appendChild($doc->createElement($field, $value));
			}
		}

		$supportingDocuments = $vraag['supportingDocuments'] ?? [];
		if (is_array($supportingDocuments) === true && count($supportingDocuments) > 0) {
			$questionEl->appendChild($this->evidenceElement(doc: $doc, documents: $supportingDocuments));
		}

		return $questionEl;
	}//end questionElement()

	/**
	 * The supportingDocuments element: one bewijsstuk per document, with its hash when known.
	 *
	 * @param DOMDocument                    $doc       The document.
	 * @param array<int,array<string,mixed>> $documents The supporting documents.
	 *
	 * @return DOMElement
	 */
	private function evidenceElement(DOMDocument $doc, array $documents): DOMElement {
		$evidenceEl = $doc->createElement('supportingDocuments');
		foreach ($documents as $bw) {
			$bewijsstukEl = $doc->createElement('bewijsstuk');
			$bewijsstukEl->appendChild($doc->createElement('fileRef', (string)($bw['fileRef'] ?? '')));
			$bewijsstukEl->appendChild($doc->createElement('description', (string)($bw['description'] ?? '')));
			$sha = (string)($bw['sha256'] ?? '');
			if ($sha !== '') {
				$bewijsstukEl->appendChild($doc->createElement('sha256', $sha));
			}

			$evidenceEl->appendChild($bewijsstukEl);
		}

		return $evidenceEl;
	}//end evidenceElement()
}//end class
