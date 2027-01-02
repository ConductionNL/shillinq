<?php

/**
 * Tests for InvoiceSendingService (sales-invoice-sending tasks 2.1, 2.2).
 *
 * The PDF generator, the UBL mapper and the e-invoice send are the real
 * classes over an in-memory store; only the mailer and the Peppol port are
 * doubles, the two places the send leaves the process.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-17-sales-invoice-sending/tasks.md#task-2.1
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use DateTimeImmutable;
use DomainException;
use OCA\Shillinq\Service\AdministrationContextService;
use OCA\Shillinq\Service\EInvoice\ArInvoiceCiiMapper;
use OCA\Shillinq\Service\EInvoice\ArInvoiceUblMapper;
use OCA\Shillinq\Service\EInvoice\EInvoiceArtefactStore;
use OCA\Shillinq\Service\EInvoice\EInvoiceService;
use OCA\Shillinq\Service\EInvoice\EInvoiceValidationService;
use OCA\Shillinq\Service\EInvoice\InvoiceUblFile;
use OCA\Shillinq\Service\EInvoice\InvoiceXmlProfile;
use OCA\Shillinq\Service\InvoicePdfGenerator;
use OCA\Shillinq\Service\IntegriqCloudEventPublisher;
use OCA\Shillinq\Service\InvoiceSendingService;
use OCA\Shillinq\Service\Peppol\PeppolTransmissionPortInterface;
use OCA\Shillinq\Service\ViesService;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCA\Shillinq\Service\External\Mollie\MolliePaymentAdapterInterface;
use OCA\Shillinq\Service\Payment\PayLinkService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IL10N;
use OCP\Mail\IAttachment;
use OCP\Mail\IMailer;
use OCP\Mail\IMessage;
use OutOfBoundsException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectSaveOptions as PublishedObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use RuntimeException;

/**
 * The send by delivery method, and what it records on the invoice.
 *
 * @spec openspec/specs/bookkeeping-accounts-receivable-core/spec.md#requirement-an-issued-invoice-is-sent-by-email-with-its-pdf-attached-req-sis-001
 */
class InvoiceSendingServiceTest extends TestCase {

	private IMailer&MockObject $mailer;

	/**
	 * What the mail carried: to, subject, attachment name and type.
	 *
	 * @var array<string, mixed>
	 */
	private array $mailed = [];

	/**
	 * The bytes of the last attachment.
	 *
	 * @var string
	 */
	private string $attachedPdf = '';

	/**
	 * The saves the store saw.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $saved = [];

	/**
	 * What the mailer's send answers: the refused addresses, or a throwable.
	 *
	 * @var array<int, string>|RuntimeException
	 */
	private array|RuntimeException $mailAnswer = [];

	/**
	 * The CloudEvent types handed to integriq.
	 *
	 * @var array<int,string>
	 */
	private array $published = [];

	/**
	 * The PDF generator the next service mails with; null for the real one.
	 *
	 * @var InvoicePdfGenerator|null
	 */
	private ?InvoicePdfGenerator $pdfOverride = null;

	/**
	 * The register slug the next service is configured with.
	 *
	 * @var string
	 */
	private string $registerSlug = 'shillinq';

	/**
	 * The store of the last service built.
	 *
	 * @var FlakyInvoiceStore
	 */
	private FlakyInvoiceStore $store;

	/**
	 * The logger of the last service built.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	protected function setUp(): void {
		$this->mailer = $this->createMock(IMailer::class);
		$this->mailer->method('validateMailAddress')->willReturnCallback(static fn (string $address): bool => str_contains($address, '@'));
		$message = $this->createMock(IMessage::class);
		$message->method('setTo')->willReturnCallback(function (array $to) use ($message) {
			$this->mailed['to'] = $to;
			return $message;
		});
		$message->method('setSubject')->willReturnCallback(function (string $subject) use ($message) {
			$this->mailed['subject'] = $subject;
			return $message;
		});
		$message->method('setPlainBody')->willReturnCallback(function (string $body) use ($message) {
			$this->mailed['body'] = $body;
			return $message;
		});
		$message->method('attach')->willReturnSelf();
		$this->mailer->method('createMessage')->willReturn($message);
		$this->mailer->method('createAttachment')->willReturnCallback(function (string $data, string $name, string $type) {
			$this->mailed['attachment'] = ['name' => $name, 'type' => $type, 'isPdf' => str_starts_with($data, '%PDF')];
			$this->attachedPdf = $data;
			return $this->createMock(IAttachment::class);
		});
		$this->mailer->method('send')->willReturnCallback(function () {
			if ($this->mailAnswer instanceof RuntimeException) {
				throw $this->mailAnswer;
			}

			$this->mailed['sent'] = true;
			return $this->mailAnswer;
		});
	}//end setUp()

	public function testAnIssuedInvoiceIsMailedWithItsPdfToTheInvoiceAddressAndRecorded(): void {
		$service = $this->service(customer: ['deliveryMethod' => 'email', 'invoiceEmail' => 'facturen@dekorenaar.example', 'email' => 'info@dekorenaar.example']);

		$outcome = $service->send(administrationId: 'adm-1', invoiceId: 'inv-1');

		$this->assertSame(InvoiceSendingService::STATUS_SENT, $outcome['status']);
		$this->assertSame(['facturen@dekorenaar.example' => 'Bakkerij De Korenaar B.V.'], $this->mailed['to']);
		$this->assertSame(['name' => 'Factuur-2026-0412.pdf', 'type' => 'application/pdf', 'isPdf' => true], $this->mailed['attachment']);
		$this->assertSame('Invoice 2026-0412', $this->mailed['subject']);
		$this->assertStringContainsString('EUR 1.210,00', $this->mailed['body']);
		$sending = $this->lastSaved()['sending'];
		$this->assertSame('email', $sending['sentVia']);
		$this->assertSame('facturen@dekorenaar.example', $sending['sentTo']);
		$this->assertSame('2026-10-01T08:30:00Z', $sending['sentAt']);
		$this->assertSame(1, $sending['attempts']);
		$this->assertSame('', $sending['lastError']);
	}//end testAnIssuedInvoiceIsMailedWithItsPdfToTheInvoiceAddressAndRecorded()

	/**
	 * With the CII profile on, the mailed PDF is the PDF/A-3 Factur-X PDF with
	 * the invoice's CII as factur-x.xml, still named Factuur-<number>.pdf.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/facturx-pdfa3-invoice/specs/bookkeeping-einvoicing-ubl-peppol/spec.md#requirement-req-einv-011-the-invoice-pdf-of-the-cii-profile-shall-be-pdfa-3-factur-x
	 */
	public function testTheCiiProfileMailsTheFacturXPdf(): void {
		$config = $this->createStub(IAppConfig::class);
		$config->method('getValueString')->willReturn(InvoiceXmlProfile::FACTURX_CII);
		$profile = new InvoiceXmlProfile(ublMapper: new ArInvoiceUblMapper(), ciiMapper: new ArInvoiceCiiMapper(), appConfig: $config);
		$service = $this->service(customer: ['deliveryMethod' => 'email', 'invoiceEmail' => 'facturen@dekorenaar.example'], xmlProfile: $profile);

		$outcome = $service->send(administrationId: 'adm-1', invoiceId: 'inv-1');

		$this->assertSame(InvoiceSendingService::STATUS_SENT, $outcome['status']);
		$this->assertSame(['name' => 'Factuur-2026-0412.pdf', 'type' => 'application/pdf', 'isPdf' => true], $this->mailed['attachment']);
		$this->assertStringContainsString('/F (factur-x.xml)', $this->attachedPdf);
		$this->assertStringContainsString('<pdfaid:part>3</pdfaid:part>', $this->attachedPdf);
		$this->assertStringContainsString('<rsm:CrossIndustryInvoice', $this->attachedPdf);
		$this->assertStringNotContainsString('ubl-invoice.xml', $this->attachedPdf);
	}//end testTheCiiProfileMailsTheFacturXPdf()

	public function testWithoutAnInvoiceAddressTheCustomersEmailIsUsedAndAnOverdueInvoiceCanBeSent(): void {
		$service = $this->service(customer: ['email' => 'info@dekorenaar.example'], invoice: ['lifecycleState' => 'overdue']);

		$outcome = $service->send(administrationId: 'adm-1', invoiceId: 'inv-1');

		$this->assertSame(InvoiceSendingService::STATUS_SENT, $outcome['status']);
		$this->assertSame(['info@dekorenaar.example'], array_keys($this->mailed['to']));
		$this->assertSame('overdue', $this->lastSaved()['lifecycleState'], 'the send does not touch the lifecycle');
	}//end testWithoutAnInvoiceAddressTheCustomersEmailIsUsedAndAnOverdueInvoiceCanBeSent()

	public function testADraftInvoiceIsRefusedAndNothingIsMailedOrSaved(): void {
		$service = $this->service(customer: ['email' => 'info@dekorenaar.example'], invoice: ['lifecycleState' => 'draft']);
		$this->mailer->expects($this->never())->method('send');

		try {
			$service->send(administrationId: 'adm-1', invoiceId: 'inv-1');
			$this->fail('a draft was sent');
		} catch (DomainException $e) {
			$this->assertSame('Only an issued invoice can be sent.', $e->getMessage());
		}

		$this->assertSame([], $this->saved);
	}//end testADraftInvoiceIsRefusedAndNothingIsMailedOrSaved()

	public function testAnotherAdministrationsInvoiceIsNotFound(): void {
		$service = $this->service(customer: ['email' => 'a@b.example'], invoice: ['administrationId' => 'adm-2']);
		$this->mailer->expects($this->never())->method('send');

		$this->expectException(OutOfBoundsException::class);
		$service->send(administrationId: 'adm-1', invoiceId: 'inv-1');
	}//end testAnotherAdministrationsInvoiceIsNotFound()

	public function testAnAdministrationTheUserMayNotActOnIsNotFound(): void {
		$service = $this->service(customer: ['email' => 'a@b.example'], accessible: []);
		$this->mailer->expects($this->never())->method('send');

		$this->expectException(OutOfBoundsException::class);
		$service->send(administrationId: 'adm-1', invoiceId: 'inv-1');
	}//end testAnAdministrationTheUserMayNotActOnIsNotFound()

	public function testAMailFailureIsRecordedWithItsReasonAndNoSentAt(): void {
		$this->mailAnswer = new RuntimeException('Connection refused');
		$service = $this->service(customer: ['email' => 'info@dekorenaar.example']);

		$outcome = $service->send(administrationId: 'adm-1', invoiceId: 'inv-1');

		$this->assertSame(InvoiceSendingService::STATUS_FAILED, $outcome['status']);
		$this->assertSame('The mail could not be sent: Connection refused', $outcome['error']);
		$sending = $this->lastSaved()['sending'];
		$this->assertArrayNotHasKey('sentAt', $sending);
		$this->assertSame('The mail could not be sent: Connection refused', $sending['lastError']);
		$this->assertSame(1, $sending['attempts']);
	}//end testAMailFailureIsRecordedWithItsReasonAndNoSentAt()

	public function testARefusedRecipientIsAFailureAndAnEarlierSendKeepsItsMoment(): void {
		$this->mailAnswer = ['info@dekorenaar.example'];
		$earlier = ['sentVia' => 'email', 'sentTo' => 'old@dekorenaar.example', 'sentAt' => '2026-09-01T10:00:00Z', 'attempts' => 1];
		$service = $this->service(customer: ['email' => 'info@dekorenaar.example'], invoice: ['sending' => $earlier]);

		$outcome = $service->send(administrationId: 'adm-1', invoiceId: 'inv-1');

		$this->assertSame(InvoiceSendingService::STATUS_FAILED, $outcome['status']);
		$sending = $this->lastSaved()['sending'];
		$this->assertSame('2026-09-01T10:00:00Z', $sending['sentAt']);
		$this->assertSame(2, $sending['attempts']);
		$this->assertSame('The mail server refused the address info@dekorenaar.example.', $sending['lastError']);
	}//end testARefusedRecipientIsAFailureAndAnEarlierSendKeepsItsMoment()

	public function testACustomerWithoutAnEmailAddressFailsBeforeAnyMail(): void {
		$service = $this->service(customer: ['email' => '', 'invoiceEmail' => 'not-an-address']);
		$this->mailer->expects($this->never())->method('createMessage');

		$outcome = $service->send(administrationId: 'adm-1', invoiceId: 'inv-1');

		$this->assertSame([InvoiceSendingService::STATUS_FAILED, 'The customer has no email address to send the invoice to.'], [$outcome['status'], $outcome['error']]);
	}//end testACustomerWithoutAnEmailAddressFailsBeforeAnyMail()

	/**
	 * REQ-SIS-002: a post customer is not mailed and the method is recorded.
	 *
	 * @spec openspec/changes/archive/2026-11-17-sales-invoice-sending/tasks.md#task-2.2
	 */
	public function testAPostCustomerIsNotMailedAndThePostIsRecorded(): void {
		$service = $this->service(customer: ['deliveryMethod' => 'post', 'email' => 'linde@example.org']);
		$this->mailer->expects($this->never())->method('send');

		$outcome = $service->send(administrationId: 'adm-1', invoiceId: 'inv-1');

		$this->assertSame(InvoiceSendingService::STATUS_RECORDED, $outcome['status']);
		$sending = $this->lastSaved()['sending'];
		$this->assertSame(['post', null, 'The letter is printed and posted by hand.'], [$sending['sentVia'], $sending['sentAt'], $sending['note']]);
	}//end testAPostCustomerIsNotMailedAndThePostIsRecorded()

	/**
	 * @spec openspec/changes/archive/2026-11-17-sales-invoice-sending/tasks.md#task-2.2
	 */
	public function testANoneCustomerIsNotMailedAndAnUnknownMethodReadsAsEmail(): void {
		$none = $this->service(customer: ['deliveryMethod' => 'none', 'email' => 'x@example.org']);
		$this->assertSame('none', $none->send(administrationId: 'adm-1', invoiceId: 'inv-1')['sending']['sentVia']);
		$this->assertArrayNotHasKey('sent', $this->mailed);

		$this->assertSame('email', $none->methodOf(customer: ['deliveryMethod' => 'carrier-pigeon']));
		$this->assertSame('email', $none->methodOf(customer: null));
	}//end testANoneCustomerIsNotMailedAndAnUnknownMethodReadsAsEmail()

	/**
	 * REQ-SIS-002: a Peppol customer without a participant is offered the mail,
	 * nothing is recorded, and choosing email mails it.
	 *
	 * @spec openspec/changes/archive/2026-11-17-sales-invoice-sending/tasks.md#task-2.2
	 */
	public function testAPeppolCustomerWithoutAParticipantIsOfferedTheMailAndEmailSendsIt(): void {
		$service = $this->service(customer: ['deliveryMethod' => 'peppol', 'email' => 'facturen@voorbeeld.example'], participant: null);

		$offered = $service->send(administrationId: 'adm-1', invoiceId: 'inv-1');

		$this->assertSame(InvoiceSendingService::STATUS_FALLBACK, $offered['status']);
		$this->assertSame('No Peppol participant was found for this customer. Send the invoice by email instead.', $offered['error']);
		$this->assertSame([], $this->saved, 'an offer records nothing');
		$this->assertArrayNotHasKey('sent', $this->mailed);

		$mailed = $service->send(administrationId: 'adm-1', invoiceId: 'inv-1', via: 'email');

		$this->assertSame(InvoiceSendingService::STATUS_SENT, $mailed['status']);
		$this->assertSame('email', $this->lastSaved()['sending']['sentVia']);
	}//end testAPeppolCustomerWithoutAParticipantIsOfferedTheMailAndEmailSendsIt()

	/**
	 * A send nobody watches mails at once on the Peppol fallback and says so.
	 *
	 * @spec openspec/changes/archive/2026-11-17-sales-invoice-sending/tasks.md#task-2.2
	 */
	public function testAnUnwatchedSendMailsOnThePeppolFallbackAndNotesIt(): void {
		$service = $this->service(customer: ['deliveryMethod' => 'peppol', 'email' => 'facturen@voorbeeld.example'], participant: null);

		$outcome = $service->send(administrationId: 'adm-1', invoiceId: 'inv-1', mailOnFallback: true);

		$this->assertSame(InvoiceSendingService::STATUS_SENT, $outcome['status']);
		$sending = $this->lastSaved()['sending'];
		$this->assertSame('email', $sending['sentVia']);
		$this->assertSame('No Peppol participant was found for this customer, so the invoice was mailed.', $sending['note']);
	}//end testAnUnwatchedSendMailsOnThePeppolFallbackAndNotesIt()

	/**
	 * A Peppol customer with a participant goes through Peppol and is not mailed.
	 *
	 * @spec openspec/changes/archive/2026-11-17-sales-invoice-sending/tasks.md#task-2.2
	 */
	public function testAPeppolCustomerWithAParticipantIsSentThroughPeppol(): void {
		$service = $this->service(customer: ['deliveryMethod' => 'peppol', 'email' => 'x@example.org'], participant: '0190:00000000000000000000');
		$this->mailer->expects($this->never())->method('send');

		$outcome = $service->send(administrationId: 'adm-1', invoiceId: 'inv-1');

		$this->assertSame(InvoiceSendingService::STATUS_SENT, $outcome['status']);
		$this->assertSame('peppol', $outcome['sending']['sentVia']);
		// The invoice is handed to integriq's Peppol connection; the transmission
		// id comes back later with the delivery status (sales-einvoice-exchange).
		$this->assertSame('', $outcome['sending']['sentTo']);
		$this->assertCount(1, $this->published);
	}//end testAPeppolCustomerWithAParticipantIsSentThroughPeppol()

	/**
	 * A run nobody signed in to sends without a user check, finds the invoice
	 * by its number, and refuses an invoice of another administration.
	 *
	 * @spec openspec/changes/archive/2026-11-17-sales-invoice-sending/tasks.md#task-4.1
	 */
	public function testAnUnattendedSendNeedsNoUserAndFindsTheInvoiceByNumber(): void {
		$service = $this->service(customer: ['email' => 'info@dekorenaar.example'], accessible: []);

		$outcome = $service->sendUnattended(administrationId: 'adm-1', invoiceId: '2026-0412', via: 'email');

		$this->assertSame(InvoiceSendingService::STATUS_SENT, $outcome['status']);
		$this->assertSame('email', $this->lastSaved()['sending']['sentVia']);

		$this->expectException(OutOfBoundsException::class);
		$service->sendUnattended(administrationId: 'adm-2', invoiceId: '2026-0412');
	}//end testAnUnattendedSendNeedsNoUserAndFindsTheInvoiceByNumber()

	/**
	 * With a live payment adapter the mail of an open invoice carries the
	 * signed pay link (receivables-payment-links task 3.2, REQ-RPL-004).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-26-receivables-payment-links/tasks.md#task-3.2
	 */
	public function testALiveAdapterPutsThePayLinkInTheMail(): void {
		$payLinks = $this->payLinks(dormant: false);
		$service  = $this->service(customer: ['email' => 'info@dekorenaar.example'], payLinks: $payLinks);

		$outcome = $service->send(administrationId: 'adm-1', invoiceId: 'inv-1');

		$this->assertSame(InvoiceSendingService::STATUS_SENT, $outcome['status']);
		$this->assertSame(1, preg_match('#Pay online: (https://portal\.example/betalen\?pay=(\S+))\n\nKind regards$#', $this->mailed['body'], $match));
		$this->assertSame(['administrationId' => 'adm-1', 'invoiceId' => 'inv-1'], $payLinks->verify(token: rawurldecode($match[2])));
		$this->assertStringContainsString('EUR 1.210,00', $this->mailed['body']);
	}//end testALiveAdapterPutsThePayLinkInTheMail()

	/**
	 * A dormant adapter, no adapter and no pay link service each mail the
	 * invoice without a pay link (receivables-payment-links D5).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-26-receivables-payment-links/tasks.md#task-3.2
	 */
	public function testWithoutALiveAdapterTheMailHasNoPayLink(): void {
		foreach ([$this->payLinks(dormant: true), $this->payLinks(dormant: null), null] as $payLinks) {
			$this->mailed = [];
			$service = $this->service(customer: ['email' => 'info@dekorenaar.example'], payLinks: $payLinks);

			$this->assertSame(InvoiceSendingService::STATUS_SENT, $service->send(administrationId: 'adm-1', invoiceId: 'inv-1')['status']);
			$this->assertStringNotContainsString('Pay online', $this->mailed['body']);
			$this->assertStringNotContainsString('pay=', $this->mailed['body']);
			$this->assertStringEndsWith("\n\nKind regards", $this->mailed['body']);
		}
	}//end testWithoutALiveAdapterTheMailHasNoPayLink()

	/**
	 * A pay link service over a test secret and an https pay page.
	 *
	 * @param bool|null $dormant Whether the bound adapter is dormant; null binds none.
	 *
	 * @return PayLinkService
	 */
	private function payLinks(?bool $dormant): PayLinkService {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->willReturnCallback(static fn (string $key, string $default = ''): string => $key === 'secret' ? 'instance-secret-of-test' : $default);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueInt')->willReturnCallback(static fn (string $app, string $key, int $default = 0): int => $default);
		$appConfig->method('getValueString')->willReturnCallback(static fn (string $app, string $key, string $default = ''): string => $key === PayLinkService::PAGE_KEY ? 'https://portal.example/betalen' : $default);

		$adapter = null;
		if ($dormant !== null) {
			$adapter = $this->createMock(MolliePaymentAdapterInterface::class);
			$adapter->method('isDormant')->willReturn($dormant);
		}

		return new PayLinkService(config: $config, appConfig: $appConfig, adapter: $adapter);
	}//end payLinks()

	/**
	 * The service over the in-memory store, with one invoice and its customer.
	 *
	 * @param array<string, mixed> $customer    The customer's own fields.
	 * @param array<string, mixed> $invoice     Overrides of the invoice.
	 * @param array<int, string>   $accessible  The administrations the user may act on.
	 * @param string|null          $participant The Peppol participant the port finds.
	 * @param PayLinkService|null  $payLinks    The pay link service, or none.
	 * @param InvoiceUblFile|null  $ublFile     The UBL file store, or none.
	 * @param InvoiceXmlProfile|null $xmlProfile The e-invoice profile, or none.
	 *
	 * @return InvoiceSendingService
	 */
	private function service(array $customer, array $invoice = [], array $accessible = ['adm-1'], ?string $participant = null, ?PayLinkService $payLinks = null, ?InvoiceUblFile $ublFile = null, ?InvoiceXmlProfile $xmlProfile = null): InvoiceSendingService {
		$this->saved = [];
		$store = new FlakyInvoiceStore(
			data: [
				'ARInvoice' => [array_merge(self::invoice(), $invoice)],
				'CustomerMaster' => [array_merge(['id' => 'cus-1', 'customerId' => 'C-001', 'administrationId' => 'adm-1', 'legalName' => 'Bakkerij De Korenaar B.V.'], $customer)],
			],
			saveSink: $this->saved
		);
		$this->store = $store;
		$this->logger = $this->createMock(LoggerInterface::class);
		$context = $this->createMock(AdministrationContextService::class);
		$context->method('canAccess')->willReturnCallback(static fn (string $id): bool => in_array($id, $accessible, true));
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn($this->registerSlug);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));
		$time = $this->createMock(ITimeFactory::class);
		$time->method('now')->willReturn(new DateTimeImmutable('2026-10-01T10:30:00+02:00'));
		$port = $this->port(participant: $participant);
		$vies = $this->createMock(ViesService::class);
		$vies->method('validate')->willReturn(['valid' => true, 'outage' => false]);

		return new InvoiceSendingService(
			objectService: $store,
			administrationContext: $context,
			appConfig: $appConfig,
			mailer: $this->mailer,
			pdfGenerator: ($this->pdfOverride ?? new InvoicePdfGenerator()),
			ublMapper: new ArInvoiceUblMapper(),
			einvoice: new EInvoiceService(
				appConfig: $appConfig,
				administrationContext: $context,
				logger: new NullLogger(),
				ublMapper: new ArInvoiceUblMapper(),
				pdfGenerator: new InvoicePdfGenerator(),
				validationService: new EInvoiceValidationService(vies: $vies, peppolPort: $port),
				objectService: $store,
				artefactStore: $this->artefactStore(),
				publisher: $this->publisher(),
			),
			l10n: $l10n,
			time: $time,
			logger: $this->logger,
			payLinks: $payLinks,
			ublFile: $ublFile,
			xmlProfile: $xmlProfile,
		);
	}//end service()

	/**
	 * A UBL file store whose OpenRegister file service records what it is
	 * asked to add, and answers file 917.
	 *
	 * @param array<int, array<string, mixed>> $added Filled with each added file.
	 *
	 * @return InvoiceUblFile
	 */
	private function ublFile(array &$added): InvoiceUblFile {
		$files = new class($added) {
			/**
			 * @param array<int, array<string, mixed>> $added The added files.
			 */
			public function __construct(private array &$added) {
			}

			/**
			 * @param string $objectEntity The object id.
			 * @param string $fileName     The file name.
			 * @param string $content      The content.
			 * @param bool   $share        Whether to share.
			 *
			 * @return object
			 */
			public function addFile(string $objectEntity, string $fileName, string $content, bool $share = false): object {
				$this->added[] = ['object' => $objectEntity, 'name' => $fileName, 'share' => $share, 'content' => $content];
				return new class {
					/** @return int */
					public function getId(): int {
						return 917;
					}
				};
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($files);

		return new InvoiceUblFile(ublMapper: new ArInvoiceUblMapper(), container: $container);
	}//end ublFile()

	/**
	 * A sent invoice stores its shared UBL file and names it in `ublRef`.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/sales-invoice-ubl-file/specs/portal-contribution/spec.md#requirement-a-sent-sales-invoice-carries-its-ubl-file
	 */
	public function testASentInvoiceStoresItsUblFileAndNamesItInUblRef(): void {
		$added   = [];
		$service = $this->service(customer: ['email' => 'info@dekorenaar.example'], ublFile: $this->ublFile(added: $added));

		$outcome = $service->send(administrationId: 'adm-1', invoiceId: 'inv-1');

		$this->assertSame(InvoiceSendingService::STATUS_SENT, $outcome['status']);
		$this->assertCount(1, $added);
		$this->assertSame(['inv-1', 'Factuur-2026-0412.xml', true], [$added[0]['object'], $added[0]['name'], $added[0]['share']]);
		$this->assertStringContainsString('<cbc:ID>2026-0412</cbc:ID>', $added[0]['content']);
		$this->assertSame('917', $this->lastSaved()['ublRef']);
	}//end testASentInvoiceStoresItsUblFileAndNamesItInUblRef()

	/**
	 * A failed send writes no UBL file and leaves `ublRef` alone.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/sales-invoice-ubl-file/specs/portal-contribution/spec.md#requirement-a-sent-sales-invoice-carries-its-ubl-file
	 */
	public function testAFailedSendWritesNoUblFile(): void {
		$this->mailAnswer = new RuntimeException('Connection refused');
		$added   = [];
		$service = $this->service(customer: ['email' => 'info@dekorenaar.example'], ublFile: $this->ublFile(added: $added));

		$outcome = $service->send(administrationId: 'adm-1', invoiceId: 'inv-1');

		$this->assertSame(InvoiceSendingService::STATUS_FAILED, $outcome['status']);
		$this->assertSame([], $added);
		$this->assertArrayNotHasKey('ublRef', $this->lastSaved());
	}//end testAFailedSendWritesNoUblFile()

	/**
	 * An e-invoice file store that stores every file.
	 *
	 * @return EInvoiceArtefactStore
	 */
	private function artefactStore(): EInvoiceArtefactStore {
		$store = $this->createMock(EInvoiceArtefactStore::class);
		$store->method('store')->willReturn('/jan/files/Shillinq/adm-1/e-invoices/2026/invoice.xml');
		return $store;
	}//end artefactStore()

	/**
	 * An integriq publisher that is available and records what it publishes.
	 *
	 * @return IntegriqCloudEventPublisher
	 */
	private function publisher(): IntegriqCloudEventPublisher {
		$publisher = $this->createMock(IntegriqCloudEventPublisher::class);
		$publisher->method('isAvailable')->willReturn(true);
		$publisher->method('publish')->willReturnCallback(
			function (string $type, string $source, string $subject, array $data): bool {
				$this->published[] = $type;
				return true;
			}
		);
		return $publisher;
	}//end publisher()

	/**
	 * A Peppol port that finds the given participant and accepts every submit.
	 *
	 * @param string|null $participant The participant, or null for none.
	 *
	 * @return PeppolTransmissionPortInterface
	 */
	private function port(?string $participant): PeppolTransmissionPortInterface {
		return new class($participant) implements PeppolTransmissionPortInterface {
			/**
			 * @param string|null $participant The participant.
			 */
			public function __construct(private readonly ?string $participant) {
			}

			/**
			 * @inheritDoc
			 */
			public function lookupParticipant(string $administrationId, string $partyId): ?string {
				unset($administrationId, $partyId);
				return $this->participant;
			}

			/**
			 * @inheritDoc
			 */
			public function submit(string $participantId, string $documentType, string $payloadFileUri): string {
				unset($documentType, $payloadFileUri);
				return 'urn:uuid:' . substr(hash('sha256', $participantId), 0, 32);
			}
		};
	}//end port()

	/**
	 * An issued invoice that passes the e-invoice validation.
	 *
	 * @return array<string, mixed>
	 */
	private static function invoice(): array {
		return [
			'id' => 'inv-1',
			'invoiceNumber' => '2026-0412',
			'customerId' => 'cus-1',
			'administrationId' => 'adm-1',
			'invoiceDate' => '2026-10-01',
			'dueDate' => '2026-10-15',
			'netAmount' => 1000.0,
			'vatAmount' => 210.0,
			'grossAmount' => 1210.0,
			'currency' => 'EUR',
			'lifecycleState' => 'issued',
			'deliveryStatus' => 'not-sent',
			'sellerName' => 'Adviesbureau Kade B.V.',
			'sellerVatId' => 'NL809876543B01',
			'buyerVatId' => 'NL001234567B01',
			'buyerLegalRegId' => '12340001',
		];
	}//end invoice()

	/**
	 * The invoice as last saved.
	 *
	 * @return array<string, mixed>
	 */
	private function lastSaved(): array {
		$this->assertNotSame([], $this->saved, 'the invoice was saved');
		return end($this->saved)['object'];
	}//end lastSaved()

	/**
	 * An unattended send without an administration finds nothing.
	 *
	 * @return void
	 */
	public function testAnUnattendedSendWithoutAnAdministrationIsNotFound(): void {
		$service = $this->service(customer: ['email' => 'a@b.example']);
		$this->mailer->expects($this->never())->method('send');

		$this->expectException(OutOfBoundsException::class);
		$this->expectExceptionMessage('ARInvoice not found');
		$service->sendUnattended(administrationId: '', invoiceId: 'inv-1');
	}//end testAnUnattendedSendWithoutAnAdministrationIsNotFound()

	/**
	 * A PDF that cannot be made is logged and the send fails without a mail.
	 *
	 * @return void
	 */
	public function testAPdfThatCannotBeMadeFailsTheSend(): void {
		$pdf = $this->createMock(InvoicePdfGenerator::class);
		$pdf->method('generateHybridPdf')->willThrowException(new RuntimeException('no fonts'));
		$this->pdfOverride = $pdf;
		$service = $this->service(customer: ['email' => 'info@dekorenaar.example']);
		$this->mailer->expects($this->never())->method('send');
		$this->logger->expects($this->once())->method('warning')->with(
			'Shillinq: invoice PDF not made',
			['invoiceNumber' => '2026-0412', 'exception' => 'no fonts']
		);

		$outcome = $service->send(administrationId: 'adm-1', invoiceId: 'inv-1');

		$this->assertSame(InvoiceSendingService::STATUS_FAILED, $outcome['status']);
		$this->assertSame('The invoice PDF could not be made.', $outcome['error']);
		$this->assertSame('The invoice PDF could not be made.', $this->lastSaved()['sending']['lastError']);
	}//end testAPdfThatCannotBeMadeFailsTheSend()

	/**
	 * A PDF over 10 MB is not mailed.
	 *
	 * @return void
	 */
	public function testAPdfOverTenMegabytesIsNotMailed(): void {
		$pdf = $this->createMock(InvoicePdfGenerator::class);
		$pdf->method('generateHybridPdf')->willReturn(['pdf' => str_repeat('x', (InvoiceSendingService::MAX_ATTACHMENT_BYTES + 1))]);
		$this->pdfOverride = $pdf;
		$service = $this->service(customer: ['email' => 'info@dekorenaar.example']);
		$this->mailer->expects($this->never())->method('send');

		$outcome = $service->send(administrationId: 'adm-1', invoiceId: 'inv-1');

		$this->assertSame(InvoiceSendingService::STATUS_FAILED, $outcome['status']);
		$this->assertSame('The invoice PDF is larger than 10 MB and is not mailed.', $outcome['error']);
	}//end testAPdfOverTenMegabytesIsNotMailed()

	/**
	 * A send whose record cannot be saved is logged, and the answer still
	 * tells the user it was sent; an empty register setting reads as shillinq.
	 *
	 * @return void
	 */
	public function testAnUnsavedRecordIsLoggedAndTheSendStillReported(): void {
		$this->registerSlug = '';
		$service = $this->service(customer: ['email' => 'info@dekorenaar.example']);
		$this->store->failSave = true;
		$this->logger->expects($this->once())->method('error')->with(
			'Shillinq: invoice send not recorded',
			['invoiceNumber' => '2026-0412', 'exception' => 'disk full']
		);

		$outcome = $service->send(administrationId: 'adm-1', invoiceId: 'inv-1');

		$this->assertSame(InvoiceSendingService::STATUS_SENT, $outcome['status']);
		$this->assertTrue($this->mailed['sent']);
		$this->assertSame(['shillinq'], array_values(array_unique($this->store->registers)));
	}//end testAnUnsavedRecordIsLoggedAndTheSendStillReported()

	/**
	 * An invoice without a customer, or whose customer lookup throws, has no
	 * address to mail to.
	 *
	 * @return void
	 */
	public function testWithoutAReadableCustomerThereIsNoAddress(): void {
		foreach ([['customerId' => ''], []] as $override) {
			$service = $this->service(customer: ['email' => 'info@dekorenaar.example'], invoice: $override);
			if ($override === []) {
				$this->store->failSchemas = ['CustomerMaster'];
			}

			$outcome = $service->send(administrationId: 'adm-1', invoiceId: 'inv-1');

			$this->assertSame(InvoiceSendingService::STATUS_FAILED, $outcome['status']);
			$this->assertSame('The customer has no email address to send the invoice to.', $outcome['error']);
		}
	}//end testWithoutAReadableCustomerThereIsNoAddress()

	/**
	 * A Peppol send the e-invoice service refuses (it sends issued invoices
	 * only, not overdue ones) fails with its reason.
	 *
	 * @return void
	 */
	public function testARefusedPeppolSendFailsWithItsReason(): void {
		$service = $this->service(customer: ['deliveryMethod' => 'peppol', 'email' => 'a@b.example'], invoice: ['lifecycleState' => 'overdue'], participant: '0106:12340001');
		$this->mailer->expects($this->never())->method('send');

		$outcome = $service->send(administrationId: 'adm-1', invoiceId: 'inv-1');

		$this->assertSame(InvoiceSendingService::STATUS_FAILED, $outcome['status']);
		$this->assertSame('ARInvoice must be in lifecycleState "issued" to send an e-invoice', $outcome['error']);
		$this->assertSame($outcome['error'], $this->lastSaved()['sending']['lastError']);
	}//end testARefusedPeppolSendFailsWithItsReason()
}//end class

/**
 * In-memory store that can refuse saves and lookups of given ids, and
 * records the registers it was scoped to.
 */
class FlakyInvoiceStore extends InMemoryObjectServiceStub {

	/**
	 * Whether saveObject() throws.
	 *
	 * @var bool
	 */
	public bool $failSave = false;

	/**
	 * Schemas whose scoping throws.
	 *
	 * @var array<int, string>
	 */
	public array $failSchemas = [];

	/**
	 * Registers scoped to, in order.
	 *
	 * @var array<int, string>
	 */
	public array $registers = [];

	/**
	 * Scope to a register, recording it.
	 *
	 * @param string|int $register The register.
	 *
	 * @return static
	 */
	public function setRegister(string|int $register): static {
		$this->registers[] = (string)$register;
		return parent::setRegister($register);
	}//end setRegister()

	/**
	 * Scope to a schema, or refuse a listed one.
	 *
	 * @param string|int $schema The schema.
	 *
	 * @return static
	 *
	 * @throws RuntimeException For a listed schema.
	 */
	public function setSchema(string|int $schema): static {
		if (in_array((string)$schema, $this->failSchemas, true) === true) {
			throw new RuntimeException('lookup refused');
		}

		return parent::setSchema($schema);
	}//end setSchema()

	/**
	 * Save, or refuse.
	 *
	 * @param array<string, mixed>                          $object        The row.
	 * @param ObjectSaveOptions|PublishedObjectSaveOptions $options       The options.
	 * @param bool                                          $_rbac         Unused.
	 * @param bool                                          $_multitenancy Unused.
	 *
	 * @return ObjectEntityInterface
	 *
	 * @throws RuntimeException When configured to fail.
	 */
	public function saveObject(
		array $object,
		ObjectSaveOptions|PublishedObjectSaveOptions $options = new ObjectSaveOptions(),
		bool $_rbac = true,
		bool $_multitenancy = true
	): ObjectEntityInterface {
		if ($this->failSave === true) {
			throw new RuntimeException('disk full');
		}

		return parent::saveObject($object, $options, $_rbac, $_multitenancy);
	}//end saveObject()
}//end class
