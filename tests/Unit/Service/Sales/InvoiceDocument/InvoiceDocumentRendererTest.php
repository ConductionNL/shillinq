<?php

/**
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Service\Sales\InvoiceDocument
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-sales-invoice-document/tasks.md#task-2.2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

// phpcs:disable CustomSniffs.Functions.NamedParameters

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Sales\InvoiceDocument;

use OCA\Shillinq\Reporting\DocudeskUnavailableException;
use OCA\Shillinq\Service\InvoicePdfGenerator;
use OCA\Shillinq\Service\Payment\PayLinkService;
use OCA\Shillinq\Service\Sales\InvoiceDocument\EpcQrPayload;
use OCA\Shillinq\Service\Sales\InvoiceDocument\InvoiceDocumentData;
use OCA\Shillinq\Service\Sales\InvoiceDocument\InvoiceDocumentParties;
use OCA\Shillinq\Service\Sales\InvoiceDocument\InvoiceDocumentLanguage;
use OCA\Shillinq\Service\Sales\InvoiceDocument\InvoiceDocumentRenderer;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * The invoice PDF is rendered through docudesk, and refused without it
 * (REQ-SID-002).
 */
#[CoversClass(\OCA\Shillinq\Service\Sales\InvoiceDocument\InvoiceDocumentRenderer::class)]
#[CoversClass(\OCA\Shillinq\Service\InvoicePdfGenerator::class)]
#[UsesClass(\OCA\Shillinq\Service\Sales\InvoiceDocument\InvoiceDocumentData::class)]
#[UsesClass(\OCA\Shillinq\Service\Sales\InvoiceDocument\InvoiceDocumentLanguage::class)]
#[UsesClass(\OCA\Shillinq\Service\Sales\InvoiceDocument\EpcQrPayload::class)]
#[UsesClass(\OCA\Shillinq\Reporting\Generator\DocudeskTemplateSelection::class)]
#[UsesClass(\OCA\Shillinq\Support\FleetAppId::class)]
#[UsesClass(\OCA\Shillinq\Support\Cents::class)]
final class InvoiceDocumentRendererTest extends TestCase {

	/**
	 * What the fake DocumentService was asked, per call.
	 *
	 * @var array<int, array{0: string, 1: array<string, mixed>}>
	 */
	private array $calls = [];

	/**
	 * A renderer over a container that does or does not hold docudesk.
	 *
	 * @param bool                             $installed  Whether the document app is installed.
	 * @param string                           $content    What docudesk renders.
	 * @param array<int, array<string, mixed>> $templates  The templates in namespace shillinq.
	 * @param string                           $configured An admin-configured template id.
	 *
	 * @return InvoiceDocumentRenderer
	 */
	private function renderer(
		bool $installed = true,
		string $content = "%PDF-1.7\n1 0 obj",
		array $templates = [],
		string $configured = ''
	): InvoiceDocumentRenderer {
		$calls = &$this->calls;
		$documents = new class($content, $calls) {
			/**
			 * @param string                                                   $content The rendered content.
			 * @param array<int, array{0: string, 1: array<string, mixed>}> $calls   The calls so far.
			 */
			public function __construct(private string $content, private array &$calls) {
			}

			/**
			 * @param string               $templateId The template.
			 * @param array<int, mixed>    $refs       The data refs.
			 * @param array<string, mixed> $options    The options.
			 *
			 * @return array<string, string>
			 */
			public function generateDocument(string $templateId, array $refs, array $options): array {
				$this->calls[] = [$templateId, $options];
				return ['content' => $this->content];
			}
		};
		$templateService = new class($templates) {
			/**
			 * @param array<int, array<string, mixed>> $templates The templates.
			 */
			public function __construct(private array $templates) {
			}

			/**
			 * @param string $namespace The namespace.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function getTemplatesByNamespace(string $namespace): array {
				if ($namespace !== 'shillinq') {
					return [];
				}

				return $this->templates;
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($installed, $documents, $templateService): object {
				if ($installed === true && str_ends_with($id, '\\Service\\DocumentService') === true) {
					return $documents;
				}

				if ($installed === true && str_ends_with($id, '\\Service\\TemplateService') === true) {
					return $templateService;
				}

				throw new RuntimeException('not registered: '.$id);
			}
		);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isInstalled')->willReturnCallback(static fn (string $app): bool => $installed === true && $app === 'docudesk');
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use ($configured): string {
				if ($key === 'documents_template_sales-invoice') {
					return $configured;
				}

				return $default;
			}
		);

		return new InvoiceDocumentRenderer($container, $apps, $config);
	}

	/**
	 * The one sales-invoice template in docudesk.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function oneTemplate(): array {
		return [
			['id' => 'tpl-invoice', 'namespace' => 'shillinq', 'category' => 'sales-invoice'],
			['id' => 'tpl-balans', 'namespace' => 'shillinq', 'category' => 'shillinq-balans'],
		];
	}

	/**
	 * A generator wired to the renderer.
	 *
	 * @param InvoiceDocumentRenderer $renderer The renderer.
	 *
	 * @return InvoicePdfGenerator
	 */
	private function generator(InvoiceDocumentRenderer $renderer): InvoicePdfGenerator {
		$payLinks = $this->createMock(PayLinkService::class);
		$payLinks->method('forOpenInvoice')->willReturn(null);
		$data = new InvoiceDocumentData(new InvoiceDocumentLanguage(InvoiceDocumentLanguageTest::factory($this)), new EpcQrPayload(), $payLinks);

		return new InvoicePdfGenerator($payLinks, $data, $renderer);
	}

	/**
	 * With docudesk present the served file is the PDF it renders from the
	 * sales-invoice template, with the assembled data in the document language.
	 *
	 * @return void
	 */
	public function testWithDocudeskTheServedFileIsAPdf(): void {
		$generator = $this->generator($this->renderer(templates: self::oneTemplate()));

		self::assertTrue($generator->documentsAvailable());
		$result = $generator->generatePdf(
			invoice: ['invoiceNumber' => '2026-0042', 'currency' => 'GBP', 'grossAmount' => 4800.0, 'documentLanguage' => 'en'],
			lines: [['description' => 'Advisory', 'quantity' => 1, 'unitPrice' => 4800.0]],
			context: [
				'creditor' => ['legalName' => 'Adviesbureau Van Dijk'],
				'recipient' => ['legalName' => 'Brightside Consulting Ltd', 'language' => 'en'],
				'userId' => 'bookkeeper',
				'layout' => ['variant' => 'modern'],
			]
		);

		self::assertSame(['filename', 'pdf', 'mimeType'], array_keys($result));
		self::assertStringStartsWith('%PDF', $result['pdf']);
		self::assertSame(['invoice-2026-0042.pdf', 'application/pdf'], [$result['filename'], $result['mimeType']]);
		self::assertCount(1, $this->calls);
		[$templateId, $options] = $this->calls[0];
		self::assertSame(['tpl-invoice', 'pdf', 'bookkeeper'], [$templateId, $options['format'], $options['userId']]);
		$data = $options['adHocData']['invoiceDocument'];
		self::assertSame(['en', 'GBP', 'modern'], [$data['language'], $data['currency'], $data['layout']['variant']]);
		self::assertSame('2026-0042', $data['invoice']['number']);
		self::assertSame(['modern', 'variant-modern'], [$options['adHocData']['variant']['name'], $options['adHocData']['variant']['className']]);
	}

	/**
	 * A caller that passes only the user (the PDF route) still gets the
	 * invoice's creditor, recipient and layout, so the EPC QR has an IBAN to
	 * pay to (REQ-SID-005); a part the caller passes wins.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-sales-invoice-document/tasks.md#task-4.2
	 */
	public function testTheRouteGetsTheInvoicePartiesItDidNotPass(): void {
		$payLinks = $this->createMock(originalClassName: PayLinkService::class);
		$payLinks->method('forOpenInvoice')->willReturn(value: null);
		$data = new InvoiceDocumentData(
			language: new InvoiceDocumentLanguage(InvoiceDocumentLanguageTest::factory($this)),
			epc: new EpcQrPayload(),
			payLinks: $payLinks
		);
		$invoice = ['invoiceNumber' => '2026-0050', 'currency' => 'EUR', 'grossAmount' => 24200.0, 'administrationId' => 'ADM-001'];
		$parties = $this->createMock(originalClassName: InvoiceDocumentParties::class);
		$parties->expects(self::once())->method('forInvoice')->with($invoice)->willReturn(
			value: [
				'creditor' => ['legalName' => 'Gemeente Zuidoost', 'iban' => 'NL91ABNA0417164300'],
				'recipient' => ['legalName' => 'Advies B.V.', 'language' => 'nl'],
				'layout' => ['variant' => 'compact'],
				'language' => 'nl',
				'userId' => 'not-this-one',
			]
		);
		$generator = new InvoicePdfGenerator(
			payLinks: $payLinks,
			documentData: $data,
			renderer: $this->renderer(templates: self::oneTemplate()),
			parties: $parties
		);

		$generator->generatePdf(invoice: $invoice, lines: [], context: ['userId' => 'bookkeeper']);

		[, $options] = $this->calls[0];
		$document = $options['adHocData']['invoiceDocument'];
		self::assertSame(expected: 'bookkeeper', actual: $options['userId']);
		self::assertSame(expected: 'NL91ABNA0417164300', actual: $document['creditor']['iban']);
		self::assertSame(expected: ['nl', 'compact'], actual: [$document['language'], $document['layout']['variant']]);
		self::assertStringContainsString(needle: "NL91ABNA0417164300\nEUR24200.00\n", haystack: (string)$document['qr']['epc']);
	}

	/**
	 * Without docudesk nothing is rendered and the refusal says docudesk is needed.
	 *
	 * @return void
	 */
	public function testWithoutDocudeskTheRefusalSaysItIsNeeded(): void {
		$generator = $this->generator($this->renderer(installed: false, templates: self::oneTemplate()));
		self::assertFalse($generator->documentsAvailable());

		$this->expectException(DocudeskUnavailableException::class);
		$this->expectExceptionMessage('Docudesk is needed to produce invoice documents.');
		try {
			$generator->generatePdf(invoice: ['invoiceNumber' => '2026-0042'], lines: []);
		} finally {
			self::assertSame([], $this->calls);
		}
	}

	/**
	 * A generator built without the docudesk hand-off refuses the same way.
	 *
	 * @return void
	 */
	public function testAGeneratorWithoutTheRendererRefuses(): void {
		self::assertFalse((new InvoicePdfGenerator())->documentsAvailable());
		$this->expectException(DocudeskUnavailableException::class);
		(new InvoicePdfGenerator())->generatePdf(invoice: ['invoiceNumber' => '2026-0042'], lines: []);
	}

	/**
	 * An admin-configured template wins over discovery.
	 *
	 * @return void
	 */
	public function testAConfiguredTemplateWins(): void {
		$this->renderer(templates: self::oneTemplate(), configured: 'tpl-house-style')->render(data: [], userId: '');

		self::assertSame(['tpl-house-style', 'system'], [$this->calls[0][0], $this->calls[0][1]['userId']]);
	}

	/**
	 * No sales-invoice template, or docudesk rendering no PDF, is an error,
	 * never a file.
	 *
	 * @return void
	 */
	public function testNoTemplateOrNoPdfIsAnError(): void {
		$errors = [];
		foreach ([$this->renderer(templates: []), $this->renderer(content: '<html></html>', templates: self::oneTemplate())] as $renderer) {
			try {
				$renderer->render(data: [], userId: 'u');
				$errors[] = null;
			} catch (DocudeskUnavailableException $e) {
				$errors[] = 'unavailable';
			} catch (RuntimeException $e) {
				$errors[] = 'error';
			}
		}

		self::assertSame(['error', 'error'], $errors);
		self::assertCount(1, $this->calls);
	}

	/**
	 * A renderer over hand-made docudesk doubles.
	 *
	 * @param object      $documents The DocumentService double.
	 * @param object|null $templates     The TemplateService double.
	 * @param bool        $templatesOnce Resolve the TemplateService only once.
	 *
	 * @return InvoiceDocumentRenderer
	 */
	private function rendererOver(object $documents, ?object $templates, bool $templatesOnce = false): InvoiceDocumentRenderer {
		$resolved = 0;
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($documents, $templates, $templatesOnce, &$resolved): object {
				if (str_ends_with($id, '\\Service\\DocumentService') === true) {
					return $documents;
				}

				if (str_ends_with($id, '\\Service\\TemplateService') === true && ($templatesOnce === false || $resolved++ === 0)) {
					return $templates;
				}

				throw new RuntimeException('not registered: '.$id);
			}
		);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isInstalled')->willReturnCallback(static fn (string $app): bool => $app === 'docudesk');
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(static fn (string $app, string $key, string $default = ''): string => $default);

		return new InvoiceDocumentRenderer($container, $apps, $config);
	}

	/**
	 * Entity template rows are read through jsonSerialize(), and a docudesk
	 * failure while rendering is wrapped with its cause.
	 *
	 * @return void
	 */
	public function testEntityRowsAreReadAndARenderFailureIsWrapped(): void {
		$documents = new class {
			public ?string $templateId = null;

			public function generateDocument(string $templateId, array $refs, array $options): array {
				$this->templateId = $templateId;
				throw new RuntimeException('engine down');
			}
		};
		$entity = new class implements \JsonSerializable {
			public function jsonSerialize(): array {
				return ['id' => 'tpl-entity', 'namespace' => 'shillinq', 'category' => 'sales-invoice'];
			}
		};
		$templates = new class($entity) {
			public function __construct(private object $entity) {
			}

			public function getTemplatesByNamespace(string $namespace): array {
				return [$this->entity];
			}
		};

		try {
			$this->rendererOver($documents, $templates)->render(data: [], userId: 'u');
			self::fail('A render failure produced a file');
		} catch (RuntimeException $e) {
			self::assertSame('Docudesk could not render the invoice: engine down', $e->getMessage());
			self::assertInstanceOf(RuntimeException::class, $e->getPrevious());
		}

		self::assertSame('tpl-entity', $documents->templateId);
	}

	/**
	 * A failing template lookup is an error naming its cause.
	 *
	 * @return void
	 */
	public function testAFailingTemplateLookupIsAnError(): void {
		$templates = new class {
			public function getTemplatesByNamespace(string $namespace): array {
				throw new RuntimeException('db gone');
			}
		};
		$documents = new class {
			public function generateDocument(string $templateId, array $refs, array $options): array {
				return ['content' => '%PDF'];
			}
		};

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Could not look up docudesk templates: db gone');
		$this->rendererOver($documents, $templates)->render(data: [], userId: 'u');
	}

	/**
	 * A template service that stops resolving between the availability check
	 * and the render is the docudesk-needed refusal.
	 *
	 * @return void
	 */
	public function testAServiceVanishingAfterTheCheckIsUnavailable(): void {
		$documents = new class {
		};
		$templates = new class {
		};

		$this->expectException(DocudeskUnavailableException::class);
		$this->rendererOver($documents, $templates, true)->render(data: [], userId: 'u');
	}
}
