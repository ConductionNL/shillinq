<?php

/**
 * Upload and request-body reads of StatementBodyReader.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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

use OCA\Shillinq\Controller\StatementBodyReader;
use OCA\Shillinq\Tests\Unit\Repair\Support\FunctionShadow;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A real upload is read ('' when that fails), and php://input is decoded
 * into an array only when it holds a JSON object or array.
 *
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\Controller\StatementBodyReader::class)]
final class StatementBodyReaderInputTest extends TestCase {

	/**
	 * Drop the function overrides.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();

	}//end tearDown()

	/**
	 * A reader over a request whose `file` upload is the given value.
	 *
	 * @param mixed $uploaded What getUploadedFile('file') answers.
	 *
	 * @return StatementBodyReader The reader.
	 */
	private function reader(mixed $uploaded = null): StatementBodyReader {
		$request = $this->createMock(IRequest::class);
		$request->method('getUploadedFile')->with('file')->willReturn($uploaded);

		return new StatementBodyReader($request);
	}//end reader()

	/**
	 * An uploaded file is read from its tmp_name; an unreadable one gives ''.
	 *
	 * @return void
	 */
	public function testAnUploadIsReadFromItsTmpName(): void {
		FunctionShadow::set('is_uploaded_file', static fn (string $path): bool => $path === '/tmp/php-upload');
		$reads = [];
		$answer = ':20:STATEMENT';
		FunctionShadow::set(
			'file_get_contents',
			static function (string $path) use (&$reads, &$answer): string|false {
				$reads[] = $path;
				return $answer;
			}
		);

		self::assertSame(':20:STATEMENT', $this->reader(['tmp_name' => '/tmp/php-upload'])->uploadedContents());
		$answer = false;
		self::assertSame('', $this->reader(['tmp_name' => '/tmp/php-upload'])->uploadedContents());
		self::assertSame(['/tmp/php-upload', '/tmp/php-upload'], $reads);

	}//end testAnUploadIsReadFromItsTmpName()

	/**
	 * Request bodies and the JSON body they give.
	 *
	 * @return array<string,array{0:string|false,1:array<string,mixed>|null}>
	 */
	public static function bodies(): array {
		return [
			'object' => ['{"contents":"abc","format":"csv"}', ['contents' => 'abc', 'format' => 'csv']],
			'list' => ['[1,2]', [1, 2]],
			'scalar' => ['"just text"', null],
			'not json' => ['contents=abc', null],
			'unreadable' => [false, null],
			'empty' => ['', null],
		];
	}//end bodies()

	/**
	 * The JSON body is read from php://input.
	 *
	 * @param string|false              $raw      What php://input holds.
	 * @param array<string,mixed>|null  $expected The JSON body.
	 *
	 *
	 * @return void
	 */
	#[DataProvider('bodies')]
	public function testTheJsonBodyIsReadFromTheInputStream(string|false $raw, ?array $expected): void {
		$reads = [];
		FunctionShadow::set(
			'file_get_contents',
			static function (string $path) use (&$reads, $raw): string|false {
				$reads[] = $path;
				return $raw;
			}
		);

		self::assertSame($expected, $this->reader()->jsonBody());
		self::assertSame(['php://input'], $reads);

	}//end testTheJsonBodyIsReadFromTheInputStream()
}//end class
