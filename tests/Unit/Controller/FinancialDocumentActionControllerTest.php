<?php

/**
 * Unit tests for FinancialDocumentActionController.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/financial-documents-on-any-object/spec.md (REQ-FDO-003, REQ-FDO-004)
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\FinancialDocumentActionController;
use OCA\Shillinq\Kernel\Exception\FinancialDocumentActionRefusedException;
use OCA\Shillinq\Service\FinancialDocumentActions;
use OCA\Shillinq\Service\FinancialDocumentAuthoring;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The controller hands the acts to the service and answers a refusal with its status.
 */
final class FinancialDocumentActionControllerTest extends TestCase {
	/**
	 * The controller over an actions double.
	 *
	 * @param FinancialDocumentActions $actions The service.
	 *
	 * @return FinancialDocumentActionController
	 */
	private function controller(FinancialDocumentActions $actions, ?FinancialDocumentAuthoring $authoring = null): FinancialDocumentActionController {
		return new FinancialDocumentActionController(
			appName: 'shillinq',
			request: $this->createMock(IRequest::class),
			actions: $actions,
			authoring: ($authoring ?? $this->createMock(FinancialDocumentAuthoring::class)),
		);
	}//end controller()

	public function testIssueInvoicePassesTheObjectAndThePayload(): void {
		$actions = $this->createMock(FinancialDocumentActions::class);
		$actions->expects(self::once())->method('issueInvoice')
			->with(['register' => 'dossiq', 'schema' => 'case', 'objectId' => 'c-1'], ['amount' => 250.0, 'description' => 'Leges', 'currency' => 'EUR', 'debtor' => ['name' => 'J'], 'administrationId' => '', 'objectType' => 'case'])
			->willReturn(['id' => 'inv-9']);

		$response = $this->controller($actions)->issueInvoice(register: 'dossiq', schema: 'case', objectId: 'c-1', amount: 250.0, description: 'Leges', debtor: ['name' => 'J'], objectType: 'case');

		self::assertSame(201, $response->getStatus());
		self::assertSame(['invoice' => ['id' => 'inv-9']], $response->getData());
	}//end testIssueInvoicePassesTheObjectAndThePayload()

	public function testIssueInvoiceNeedsTheObject(): void {
		$actions = $this->createMock(FinancialDocumentActions::class);
		$actions->expects(self::never())->method('issueInvoice');

		self::assertSame(400, $this->controller($actions)->issueInvoice(register: 'dossiq', schema: '', objectId: 'c-1')->getStatus());
	}//end testIssueInvoiceNeedsTheObject()

	public function testAnIssueRefusalAnswersWithItsStatusAndWords(): void {
		$actions = $this->createMock(FinancialDocumentActions::class);
		$actions->method('issueInvoice')->willThrowException(new FinancialDocumentActionRefusedException(message: 'This needs the invoice.issue action.', status: 403));

		$response = $this->controller($actions)->issueInvoice(register: 'dossiq', schema: 'case', objectId: 'c-1', amount: 1.0);

		self::assertSame(
			[403, ['message' => 'This needs the invoice.issue action.', 'error' => 'financial-document-action-refused']],
			[$response->getStatus(), $response->getData()]
		);
	}//end testAnIssueRefusalAnswersWithItsStatusAndWords()

	public function testAQuoteNeedsTheObject(): void {
		$authoring = $this->createMock(FinancialDocumentAuthoring::class);
		$authoring->expects(self::never())->method('createQuote');

		$response = $this->controller($this->createMock(FinancialDocumentActions::class), $authoring)->createQuote(register: 'dossiq', schema: 'case', objectId: '');

		self::assertSame([400, ['error' => 'Name the register, the schema and the object to quote for.']], [$response->getStatus(), $response->getData()]);
	}//end testAQuoteNeedsTheObject()

	/**
	 * A refusal answers its words as `message` and its own slug as `error`,
	 * never another exception's text (REQ-003).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/security-endpoint-guards/spec.md#requirement-req-003-exception-responses-shall-not-leak-raw-exception-text
	 */
	public function testARefusalAnswersItsOwnSlug(): void {
		// phpcs:disable CustomSniffs.Functions.NamedParameters
		$actions = $this->createMock(FinancialDocumentActions::class);
		$actions->method('requestPayment')->willThrowException(
			new FinancialDocumentActionRefusedException(message: 'This invoice is already paid.', status: 409, slug: 'invoice-already-paid')
		);

		$response = $this->controller($actions, $this->createMock(FinancialDocumentAuthoring::class))->requestPayment(id: 'inv-1');

		self::assertSame(
			[409, ['message' => 'This invoice is already paid.', 'error' => 'invoice-already-paid']],
			[$response->getStatus(), $response->getData()]
		);
		// phpcs:enable CustomSniffs.Functions.NamedParameters
	}//end testARefusalAnswersItsOwnSlug()

	public function testARefusalAnswersWithItsStatusAndWords(): void {
		$actions = $this->createMock(FinancialDocumentActions::class);
		$actions->method('requestPayment')->willThrowException(new FinancialDocumentActionRefusedException(message: 'This needs the payment.request action.', status: 403));

		$response = $this->controller($actions)->requestPayment(id: 'i-1');

		self::assertSame(403, $response->getStatus());
		self::assertSame(
			['message' => 'This needs the payment.request action.', 'error' => 'financial-document-action-refused'],
			$response->getData()
		);
	}//end testARefusalAnswersWithItsStatusAndWords()

	public function testRequestPaymentAnswersTheRequest(): void {
		$actions = $this->createMock(FinancialDocumentActions::class);
		$actions->method('requestPayment')->with('i-1')->willReturn(['id' => 'p-9', 'state' => 'pending']);

		$response = $this->controller($actions)->requestPayment(id: 'i-1');

		self::assertSame(201, $response->getStatus());
		self::assertSame(['request' => ['id' => 'p-9', 'state' => 'pending']], $response->getData());
	}//end testRequestPaymentAnswersTheRequest()

	public function testTheNewActsPassTheObjectAndAnswerTheirRefusal(): void {
		$authoring = $this->createMock(FinancialDocumentAuthoring::class);
		$authoring->expects(self::once())->method('createQuote')
			->with(['register' => 'dossiq', 'schema' => 'case', 'objectId' => 'c-1'], ['amount' => 4500.0, 'description' => 'Plein', 'currency' => 'EUR', 'debtor' => ['customerMasterId' => 'cm-1'], 'administrationId' => '', 'objectType' => 'case'])
			->willReturn(['id' => 'q-1']);
		$authoring->method('creditInvoice')->with('i-1')->willReturn(['id' => 'crn-1']);
		$authoring->method('raisePayout')->willThrowException(new FinancialDocumentActionRefusedException(message: 'This needs the payable.raise action.', status: 403));
		$controller = $this->controller($this->createMock(FinancialDocumentActions::class), $authoring);

		$quote = $controller->createQuote(register: 'dossiq', schema: 'case', objectId: 'c-1', amount: 4500.0, description: 'Plein', debtor: ['customerMasterId' => 'cm-1'], objectType: 'case');
		self::assertSame([201, ['quote' => ['id' => 'q-1']]], [$quote->getStatus(), $quote->getData()]);
		$credit = $controller->creditInvoice(id: 'i-1');
		self::assertSame([201, ['creditNote' => ['id' => 'crn-1']]], [$credit->getStatus(), $credit->getData()]);
		$payout = $controller->raisePayout(register: 'dossiq', schema: 'case', objectId: 'c-1', amount: 10.0, payeeName: 'X', iban: 'NL91ABNA0417164300');
		self::assertSame(
			[403, ['message' => 'This needs the payable.raise action.', 'error' => 'financial-document-action-refused']],
			[$payout->getStatus(), $payout->getData()]
		);
		self::assertSame(400, $controller->raisePayout(register: '', schema: 'case', objectId: 'c-1')->getStatus());
	}//end testTheNewActsPassTheObjectAndAnswerTheirRefusal()

	public function testBothActsAreOpenToAnyUserAndRoutedAsPosts(): void {
		$routes = (string)file_get_contents(dirname(__DIR__, 3) . '/appinfo/routes.php');

		foreach ([
			'issueInvoice' => '/api/financial-documents/invoices',
			'requestPayment' => '/api/financial-documents/invoices/{id}/payment-request',
			'createQuote' => '/api/financial-documents/quotes',
			'creditInvoice' => '/api/financial-documents/invoices/{id}/credit',
			'raisePayout' => '/api/financial-documents/payouts',
		] as $method => $url) {
			$attributes = array_map(static fn ($a): string => $a->getName(), (new ReflectionMethod(FinancialDocumentActionController::class, $method))->getAttributes());
			self::assertContains(NoAdminRequired::class, $attributes, $method);
			self::assertStringContainsString("['name' => 'financialDocumentAction#" . $method . "', 'url' => '" . $url . "', 'verb' => 'POST']", $routes, $method);
		}
	}//end testBothActsAreOpenToAnyUserAndRoutedAsPosts()
}//end class
