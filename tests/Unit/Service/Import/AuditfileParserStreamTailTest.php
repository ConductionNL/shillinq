<?php

/**
 * Unit tests for AuditfileParser's stream failures.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Import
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

namespace OCA\Shillinq\Tests\Unit\Service\Import;

use OCA\Shillinq\Service\Import\AuditfileParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A path that reports readable but cannot be opened yields an open-failed
 * finding; a stream that breaks mid-read yields a stream-error finding and
 * keeps the company read before the break.
 *
 * Both are driven through a test-only stream wrapper, which libxml reads via
 * PHP's own stream layer.
 */
#[CoversClass(\OCA\Shillinq\Service\Import\AuditfileParser::class)]
final class AuditfileParserStreamTailTest extends TestCase {

	/**
	 * Register the wrapper.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		if (in_array('afptail', stream_get_wrappers(), true) === false) {
			stream_wrapper_register('afptail', AuditfileParserTailStream::class);
		}
	}//end setUp()

	/**
	 * Unregister the wrapper.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if (in_array('afptail', stream_get_wrappers(), true) === true) {
			stream_wrapper_unregister('afptail');
		}
	}//end tearDown()

	/**
	 * A readable path whose open fails is reported as open-failed, not as no-company.
	 *
	 * @return void
	 */
	public function testAPathThatCannotBeOpenedIsReportedAsOpenFailed(): void {
		// XMLReader::open() warns before returning false; capture rather than leak it.
		$warnings = [];
		set_error_handler(
			static function (int $errno, string $errstr) use (&$warnings): bool {
				$warnings[] = $errstr;
				return true;
			},
			E_WARNING
		);
		try {
			$result = (new AuditfileParser())->parseFile('afptail://refuse');
		} finally {
			restore_error_handler();
		}

		$this->assertNotSame([], $warnings);

		$codes = array_column($result['findings'], 'code');
		$this->assertContains('open-failed', $codes);
		$this->assertNotContains('no-company', $codes);
		$this->assertNotContains('unreadable-file', $codes);
	}//end testAPathThatCannotBeOpenedIsReportedAsOpenFailed()

	/**
	 * A stream that throws mid-read is reported as stream-error with the detail.
	 *
	 * @return void
	 */
	public function testAStreamThatBreaksIsReportedAsStreamError(): void {
		$result = (new AuditfileParser())->parseFile('afptail://break');

		$errors = array_values(array_filter($result['findings'], static fn (array $f): bool => $f['code'] === 'stream-error'));
		$this->assertCount(1, $errors);
		$this->assertStringContainsString('stream broke', json_encode($errors[0]));
	}//end testAStreamThatBreaksIsReportedAsStreamError()
}//end class

/**
 * Stream wrapper: "refuse" stats readable but will not open; "break" serves
 * a company element and then throws.
 */
final class AuditfileParserTailStream {

	/**
	 * Stream context, set by PHP.
	 *
	 * @var resource|null
	 */
	public $context;

	/**
	 * Which behaviour.
	 *
	 * @var string
	 */
	private string $mode = '';

	/**
	 * Reads served.
	 *
	 * @var integer
	 */
	private int $reads = 0;

	/**
	 * Open the stream.
	 *
	 * @param string      $path       The url.
	 * @param string      $mode       The mode.
	 * @param int         $options    Options.
	 * @param string|null $openedPath Opened path.
	 *
	 * @return bool Whether it opened.
	 */
	public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool {
		$this->mode = substr($path, strlen('afptail://'));
		return $this->mode !== 'refuse';
	}

	/**
	 * Read a chunk.
	 *
	 * @param int $count Bytes asked for.
	 *
	 * @return string The chunk.
	 */
	public function stream_read(int $count): string {
		$this->reads += 1;
		if ($this->reads === 1) {
			return '<?xml version="1.0"?><auditfile xmlns="http://www.auditfiles.nl/XAF/3.2"><company><companyIdent>1</companyIdent><companyName>A</companyName></company>';
		}

		throw new \RuntimeException('stream broke');
	}

	/**
	 * End of stream.
	 *
	 * @return bool Never.
	 */
	public function stream_eof(): bool {
		return false;
	}

	/**
	 * Stat the url: always a readable regular file.
	 *
	 * @param string $path  The url.
	 * @param int    $flags Flags.
	 *
	 * @return array<int|string, int> The stat.
	 */
	public function url_stat(string $path, int $flags): array {
		return ['mode' => 0100444, 'size' => 1, 'uid' => 0, 'gid' => 0];
	}

	/**
	 * Stat the open stream.
	 *
	 * @return array<int|string, int> The stat.
	 */
	public function stream_stat(): array {
		return ['mode' => 0100444, 'size' => 1];
	}

	/**
	 * Close.
	 *
	 * @return void
	 */
	public function stream_close(): void {
	}
}//end class
