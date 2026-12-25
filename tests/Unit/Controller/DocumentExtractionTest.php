<?php

/**
 * DocumentExtractionTest — the document extraction request reads its parameters and checks completeness.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\DocumentExtraction;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Controller\DocumentExtraction.
 */
#[CoversClass(DocumentExtraction::class)]
final class DocumentExtractionTest extends TestCase {

	/**
	 * A request whose getParam answers from the given parameters.
	 *
	 * @param array<string,mixed> $params The request parameters.
	 *
	 * @return IRequest
	 */
	private function request(array $params): IRequest {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);

		return $request;
	}//end request()

	/**
	 * The document, type and draft id are read from the request and trimmed.
	 *
	 * @return void
	 */
	public function testParametersAreReadAndTrimmed(): void {
		$extraction = new DocumentExtraction(
			request: $this->request(params: ['documentUri' => ' /f/a.pdf ', 'docType' => ' receipt ', 'id' => ' d-1 '])
		);

		self::assertSame(expected: '/f/a.pdf', actual: $extraction->documentUri);
		self::assertSame(expected: 'receipt', actual: $extraction->docType);
		self::assertSame(expected: 'd-1', actual: $extraction->draftId);
		self::assertTrue(condition: $extraction->isComplete());
	}//end testParametersAreReadAndTrimmed()

	/**
	 * A supplier invoice with a document is complete.
	 *
	 * @return void
	 */
	public function testSupplierInvoiceIsAKnownType(): void {
		$extraction = new DocumentExtraction(
			request: $this->request(params: ['documentUri' => '/f/a.pdf', 'docType' => 'supplier-invoice'])
		);

		self::assertTrue(condition: $extraction->isComplete());
		self::assertSame(expected: '', actual: $extraction->draftId);
	}//end testSupplierInvoiceIsAKnownType()

	/**
	 * A missing document or an unknown type is incomplete.
	 *
	 * @return void
	 */
	public function testIncompleteWithoutDocumentOrWithUnknownType(): void {
		$noDocument = new DocumentExtraction(request: $this->request(params: ['docType' => 'receipt']));
		$unknownType = new DocumentExtraction(request: $this->request(params: ['documentUri' => '/f/a.pdf', 'docType' => 'Receipt']));

		self::assertFalse(condition: $noDocument->isComplete());
		self::assertFalse(condition: $unknownType->isComplete());
	}//end testIncompleteWithoutDocumentOrWithUnknownType()
}//end class
