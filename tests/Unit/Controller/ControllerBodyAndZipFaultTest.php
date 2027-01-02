<?php

/**
 * Fault paths of the controllers' request-body readers and ZIP temp files.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

require_once __DIR__ . '/../Shadow/AppFunctionShadows.php';

use OCA\Shillinq\Tests\Support\DataSets;
use OCA\Shillinq\Controller\AccountantPortalController;
use OCA\Shillinq\Controller\AdministrationExportController;
use OCA\Shillinq\Controller\BankStatementImportController;
use OCA\Shillinq\Controller\BillingIntakeController;
use OCA\Shillinq\Controller\DepositWebhookController;
use OCA\Shillinq\Controller\ExtractionRequestController;
use OCA\Shillinq\Controller\InvoiceApiController;
use OCA\Shillinq\Controller\PaymentRunController;
use OCA\Shillinq\Controller\PaymentWebhookReceiver;
use OCA\Shillinq\Controller\SupplierInvoiceImportController;
use OCA\Shillinq\Tests\Unit\Repair\Support\FunctionShadow;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;
use ZipArchive;

/**
 * A JSON body wins over the params, a non-array params value gives [], an
 * upload or a JSON body feeds the statement readers, an unreadable webhook
 * body is '', and a missing ZIP extension, temp file or archive is refused
 * (removing the temp file it made).
 *
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\Controller\AccountantPortalController::class)]
#[CoversClass(\OCA\Shillinq\Controller\AdministrationExportController::class)]
#[CoversClass(\OCA\Shillinq\Controller\BankStatementImportController::class)]
#[CoversClass(\OCA\Shillinq\Controller\BillingIntakeController::class)]
#[CoversClass(\OCA\Shillinq\Controller\ExtractionRequestController::class)]
#[CoversClass(\OCA\Shillinq\Controller\InvoiceApiController::class)]
#[CoversClass(\OCA\Shillinq\Controller\PaymentRunController::class)]
#[CoversClass(\OCA\Shillinq\Controller\PaymentWebhookReceiver::class)]
#[CoversClass(\OCA\Shillinq\Controller\SupplierInvoiceImportController::class)]
#[UsesClass(\OCA\Shillinq\Controller\StatementBodyReader::class)]
final class ControllerBodyAndZipFaultTest extends TestCase {

	/**
	 * The directory a test made, removed in tearDown().
	 *
	 * @var string|null
	 */
	private ?string $madeDir = null;

	/**
	 * Drop the overrides and any directory a test made.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		if ($this->madeDir !== null && is_dir($this->madeDir) === true) {
			rmdir($this->madeDir);
		}

		parent::tearDown();

	}//end tearDown()

	/**
	 * A controller of the class built without its constructor, over the request.
	 *
	 * @param class-string $class   The controller class.
	 * @param IRequest     $request The request.
	 *
	 * @return object The controller.
	 */
	private static function controller(string $class, IRequest $request): object {
		$reflection = new ReflectionClass($class);
		$controller = $reflection->newInstanceWithoutConstructor();
		$property = new ReflectionClass(\OCP\AppFramework\Controller::class);
		$property->getProperty('request')->setValue($controller, $request);

		return $controller;
	}//end controller()

	/**
	 * Call a private or protected method.
	 *
	 * @param object|string $target The object, or the class for a static method.
	 * @param string        $method The method.
	 * @param array         $args   The named arguments.
	 *
	 * @return mixed What it returns.
	 */
	private static function invoke(object|string $target, string $method, array $args = []): mixed {
		$reflection = new ReflectionMethod($target, $method);
		return $reflection->invokeArgs(is_object($target) === true ? $target : null, $args);
	}//end invoke()

	/**
	 * Controllers whose decodeBody() prefers php://input.
	 *
	 * @return array<string,array{0:class-string}>
	 */
	public static function bodyControllers(): array {
		return [
			'billing intake' => [BillingIntakeController::class],
			'extraction request' => [ExtractionRequestController::class],
			'invoice api' => [InvoiceApiController::class],
			'supplier invoice import' => [SupplierInvoiceImportController::class],
		];
	}//end bodyControllers()

	/**
	 * A JSON object body is returned as decoded, and the params are not read.
	 *
	 * @param class-string $class The controller class.
	 *
	 *
	 * @return void
	 */
	#[DataProvider('bodyControllers')]
	public function testAJsonBodyIsDecoded(string $class): void {
		FunctionShadow::set('file_get_contents', static fn (string $path): string => $path === 'php://input' ? '{"amount":12,"lines":[1]}' : '');
		$request = $this->createMock(IRequest::class);
		$request->expects(self::never())->method('getParams');

		self::assertSame(['amount' => 12, 'lines' => [1]], self::invoke(self::controller($class, $request), 'decodeBody'));

	}//end testAJsonBodyIsDecoded()

	/**
	 * A scalar JSON body falls through to the params; params that are not an
	 * array give [].
	 *
	 * @param class-string $class The controller class.
	 *
	 *
	 * @return void
	 */
	#[DataProvider('bodyControllers')]
	public function testNonArrayParamsGiveAnEmptyBody(string $class): void {
		$sentinel = ['__not_an_array' => true];
		FunctionShadow::set('file_get_contents', static fn (string $path): string => '"just text"');
		FunctionShadow::set('is_array', static fn (mixed $value): bool => $value === $sentinel ? false : \is_array($value));
		$request = $this->createMock(IRequest::class);
		$request->expects(self::once())->method('getParams')->willReturn($sentinel);

		self::assertSame([], self::invoke(self::controller($class, $request), 'decodeBody'));

	}//end testNonArrayParamsGiveAnEmptyBody()

	/**
	 * The supplier-invoice import reads no JSON input from a scalar body.
	 *
	 * @return void
	 */
	public function testAScalarJsonInputIsNoInput(): void {
		FunctionShadow::set('file_get_contents', static fn (string $path): string => '42');

		self::assertNull(self::invoke(SupplierInvoiceImportController::class, 'jsonInput'));

	}//end testAScalarJsonInputIsNoInput()

	/**
	 * A request whose 'file' upload is the given value and whose params answer the defaults.
	 *
	 * @param mixed $uploaded The upload.
	 *
	 * @return IRequest The request.
	 */
	private function uploadRequest(mixed $uploaded): IRequest {
		$request = $this->createMock(IRequest::class);
		$request->method('getUploadedFile')->with('file')->willReturn($uploaded);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => $default);

		return $request;
	}//end uploadRequest()

	/**
	 * An uploaded statement is read from its tmp_name, before any body.
	 *
	 * @return void
	 */
	public function testAnUploadedStatementIsRead(): void {
		FunctionShadow::set('is_uploaded_file', static fn (string $path): bool => $path === '/tmp/php-statement');
		FunctionShadow::set('file_get_contents', static fn (string $path): string|false => $path === '/tmp/php-statement' ? '<Document/>' : false);
		$request = $this->uploadRequest(['tmp_name' => '/tmp/php-statement']);

		self::assertSame('<Document/>', self::invoke(self::controller(PaymentRunController::class, $request), 'readStatement'));
		$payload = self::invoke(self::controller(BankStatementImportController::class, $request), 'readPayload');
		self::assertSame('<Document/>', $payload['contents']);
		self::assertSame('', $payload['format']);

	}//end testAnUploadedStatementIsRead()

	/**
	 * Without an upload, a JSON body's contents and format are used.
	 *
	 * @return void
	 */
	public function testAJsonBodyStatementIsRead(): void {
		FunctionShadow::set('file_get_contents', static fn (string $path): string|false => $path === 'php://input' ? '{"contents":"<Stmt/>","format":"camt053"}' : false);
		$request = $this->uploadRequest(null);

		self::assertSame('<Stmt/>', self::invoke(self::controller(PaymentRunController::class, $request), 'readStatement'));
		$payload = self::invoke(self::controller(BankStatementImportController::class, $request), 'readPayload');
		self::assertSame('<Stmt/>', $payload['contents']);
		self::assertSame('camt053', $payload['format']);

	}//end testAJsonBodyStatementIsRead()

	/**
	 * An unreadable webhook body reads as ''.
	 *
	 * @return void
	 */
	public function testAnUnreadableWebhookBodyIsEmpty(): void {
		$reads = [];
		FunctionShadow::set(
			'file_get_contents',
			static function (string $path) use (&$reads): false {
				$reads[] = $path;
				return false;
			}
		);
		$receiver = (new ReflectionClass(DepositWebhookController::class))->newInstanceWithoutConstructor();

		self::assertSame('', (new ReflectionMethod(PaymentWebhookReceiver::class, 'getRawBody'))->invoke($receiver));
		self::assertSame(['php://input'], $reads);

	}//end testAnUnreadableWebhookBodyIsEmpty()

	/**
	 * The ZIP temp-file helpers: [target, temp-file method, open method, temp-file message, open message].
	 *
	 * @return array<string,array{0:string,1:string,2:string,3:string,4:string}>
	 */
	public static function zipHelpers(): array {
		return [
			'handover pack' => [
				AccountantPortalController::class, 'packFile', 'openArchive',
				'Could not allocate a temp file for the handover pack', 'Could not open the handover-pack ZIP archive',
			],
			'xaf export' => [
				AdministrationExportController::class, 'zipTempFile', 'openZip',
				'Could not allocate a temp file for the ZIP', 'Could not open the ZIP archive',
			],
		];
	}//end zipHelpers()

	/**
	 * The first 4 columns of zipHelpers().
	 *
	 * @return array<int|string, array<int, mixed>>
	 */
	public static function zipHelpersLeading4(): array {
		return DataSets::leading(sets: self::zipHelpers(), count: 4);
	}//end zipHelpersLeading4()

	/**
	 * The first 2 columns of zipHelpers().
	 *
	 * @return array<int|string, array<int, mixed>>
	 */
	public static function zipHelpersLeading2(): array {
		return DataSets::leading(sets: self::zipHelpers(), count: 2);
	}//end zipHelpersLeading2()

	/**
	 * The target to call a ZIP helper on: the class for the static ones, else an instance.
	 *
	 * @param string $class  The controller class.
	 * @param string $method The helper.
	 *
	 * @return object|string The target.
	 */
	private static function zipTarget(string $class, string $method): object|string {
		if ((new ReflectionMethod($class, $method))->isStatic() === true) {
			return $class;
		}

		return (new ReflectionClass($class))->newInstanceWithoutConstructor();
	}//end zipTarget()

	/**
	 * Without the ZIP extension no temp file is made.
	 *
	 * @param string $class    The controller class.
	 * @param string $tempFile The temp-file helper.
	 *
	 *
	 * @return void
	 */
	#[DataProvider('zipHelpersLeading2')]
	public function testAMissingZipExtensionIsRefused(string $class, string $tempFile): void {
		$probed = [];
		FunctionShadow::set(
			'class_exists',
			static function (string $name) use (&$probed): bool {
				$probed[] = $name;
				return false;
			}
		);
		FunctionShadow::set('tempnam', static fn (): never => throw new \LogicException('no temp file without ZIP'));

		try {
			self::invoke(self::zipTarget($class, $tempFile), $tempFile);
			self::fail('Expected the missing ZIP extension to be refused');
		} catch (RuntimeException $e) {
			self::assertSame('ZIP extension unavailable', $e->getMessage());
		}

		self::assertSame([ZipArchive::class], $probed);

	}//end testAMissingZipExtensionIsRefused()

	/**
	 * A temp file that cannot be allocated is refused.
	 *
	 * @param string $class    The controller class.
	 * @param string $tempFile The temp-file helper.
	 * @param string $open     The open helper (unused).
	 * @param string $message  The refusal.
	 *
	 *
	 * @return void
	 */
	#[DataProvider('zipHelpersLeading4')]
	public function testAnUnallocatableTempFileIsRefused(string $class, string $tempFile, string $open, string $message): void {
		FunctionShadow::set('tempnam', static fn (string $dir, string $prefix): false => false);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage($message);
		self::invoke(self::zipTarget($class, $tempFile), $tempFile);

	}//end testAnUnallocatableTempFileIsRefused()

	/**
	 * An archive that cannot be opened (the temp path is a directory) is
	 * refused, and the temp path is removed first.
	 *
	 * @param string $class    The controller class.
	 * @param string $tempFile The temp-file helper (unused).
	 * @param string $open     The open helper.
	 * @param string $tempMsg  The temp-file refusal (unused).
	 * @param string $message  The refusal.
	 *
	 *
	 * @return void
	 */
	#[DataProvider('zipHelpers')]
	public function testAnUnopenableArchiveIsRefusedAndRemoved(
		string $class,
		string $tempFile,
		string $open,
		string $tempMsg,
		string $message
	): void {
		$dir = sys_get_temp_dir() . '/shillinq-zip-fault-' . bin2hex(random_bytes(4));
		mkdir($dir);
		$this->madeDir = $dir;
		$removed = [];
		FunctionShadow::set(
			'unlink',
			static function (string $path) use (&$removed): bool {
				$removed[] = $path;
				return rmdir($path);
			}
		);

		try {
			self::invoke(self::zipTarget($class, $open), $open, ['tmp' => $dir]);
			self::fail('Expected the unopenable archive to be refused');
		} catch (RuntimeException $e) {
			self::assertSame($message, $e->getMessage());
		}

		self::assertSame([$dir], $removed);
		self::assertDirectoryDoesNotExist($dir);

	}//end testAnUnopenableArchiveIsRefusedAndRemoved()
}//end class
