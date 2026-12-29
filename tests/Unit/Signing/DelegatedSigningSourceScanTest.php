<?php

/**
 * Source scan: shillinq delegates signing and never signs on local authority.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Signing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/shillinq-delegate-signing/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Signing;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Scans lib/ for the three things the delegate-signing spec forbids.
 *
 * - REQ-SIGN-001 "No phantom integration-registry call remains": no
 *   `->call('docudesk'` and no `createSigningRequest`.
 * - REQ-SIGN-005 "No phantom integration-registry call remains for either
 *   delegation path": no `->call('decidesk'` either.
 * - REQ-SIGN-004 "No local PKI signature is produced": no OpenSSL signing and
 *   no `sign()` method on the report generator.
 */
final class DelegatedSigningSourceScanTest extends TestCase {
	/**
	 * Pattern for the integration-registry transport the spec removed.
	 */
	private const REGISTRY_CALL = '/->call\(\s*[\'"](docudesk|decidesk)[\'"]/';

	/**
	 * Pattern for the removed docudesk request factory.
	 */
	private const LEGACY_REQUEST = '/createSigningRequest/';

	/**
	 * Pattern for local cryptographic signing.
	 */
	private const LOCAL_PKI = '/\bopenssl_(sign|pkcs7_sign|csr_sign|x509_[a-z_]+)\s*\(/';

	/**
	 * Pattern for a public sign() handler.
	 */
	private const SIGN_METHOD = '/function\s+sign\s*\(/';

	/**
	 * Every PHP file under lib/ with its source.
	 *
	 * @return array<string,string> Relative path to file contents.
	 */
	private function libSources(): array {
		$root = dirname(path: __DIR__, levels: 3) . '/lib';
		$sources = [];
		$dir = new RecursiveDirectoryIterator(directory: $root, flags: RecursiveDirectoryIterator::SKIP_DOTS);
		$files = new RecursiveIteratorIterator(iterator: $dir);
		foreach ($files as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}

			$path = $file->getPathname();
			$sources[substr(string: $path, offset: (strlen(string: $root) + 1))] = (string)file_get_contents(filename: $path);
		}

		return $sources;
	}

	/**
	 * Paths of the sources whose contents match a pattern.
	 *
	 * @param array<string,string> $sources Sources by path.
	 * @param string $pattern Regular expression.
	 *
	 * @return array<int,string> Matching paths.
	 */
	private function matching(array $sources, string $pattern): array {
		$hits = [];
		foreach ($sources as $path => $source) {
			if (preg_match(pattern: $pattern, subject: $source) === 1) {
				$hits[] = $path;
			}
		}

		return $hits;
	}

	/**
	 * The scan really reads the app: a lib/ with no sources would pass every check below.
	 *
	 * @return void
	 */
	public function testScanReadsTheSigningCode(): void {
		$sources = $this->libSources();

		self::assertGreaterThan(expected: 100, actual: count(value: $sources));
		self::assertNotEmpty(actual: $this->matching(sources: $sources, pattern: '/SigningConcludedEvent/'));
	}

	/**
	 * No docudesk or decidesk call goes through the integration registry.
	 *
	 * @return void
	 */
	public function testNoRegistryCallToDocudeskOrDecidesk(): void {
		self::assertSame(expected: [], actual: $this->matching(sources: $this->libSources(), pattern: self::REGISTRY_CALL));
	}

	/**
	 * The registry call pattern catches the call it exists to forbid.
	 *
	 * @return void
	 */
	public function testRegistryPatternCatchesTheForbiddenCall(): void {
		self::assertSame(expected: 1, actual: preg_match(pattern: self::REGISTRY_CALL, subject: "\$registry->call('docudesk', 'x');"));
		self::assertSame(expected: 1, actual: preg_match(pattern: self::REGISTRY_CALL, subject: '$this->registry->call( "decidesk", []);'));
		self::assertSame(expected: 0, actual: preg_match(pattern: self::REGISTRY_CALL, subject: '$dispatcher->dispatchTyped($event);'));
	}

	/**
	 * The legacy createSigningRequest path is gone.
	 *
	 * @return void
	 */
	public function testNoLegacyCreateSigningRequest(): void {
		self::assertSame(expected: [], actual: $this->matching(sources: $this->libSources(), pattern: self::LEGACY_REQUEST));
	}

	/**
	 * No local cryptographic signature is produced anywhere in lib/.
	 *
	 * @return void
	 */
	public function testNoLocalPkiSigning(): void {
		self::assertSame(expected: [], actual: $this->matching(sources: $this->libSources(), pattern: self::LOCAL_PKI));
		self::assertSame(expected: 1, actual: preg_match(pattern: self::LOCAL_PKI, subject: 'openssl_sign($d, $s, $k);'));
	}

	/**
	 * The report generator has no sign() handler; signing is requested, not performed.
	 *
	 * @return void
	 */
	public function testNoSignHandlerOnTheReportGenerator(): void {
		$sources = $this->libSources();
		$hits = [];
		foreach ($sources as $path => $source) {
			if (stripos(haystack: $path, needle: 'AcmReportGenerator') !== false && preg_match(pattern: self::SIGN_METHOD, subject: $source) === 1) {
				$hits[] = $path;
			}
		}

		self::assertSame(expected: [], actual: $hits);
		self::assertSame(expected: 1, actual: preg_match(pattern: self::SIGN_METHOD, subject: 'public function sign($r) {}'));
	}

	/**
	 * No class of its own decides approval or sign-off for the three finance reports.
	 *
	 * @spec openspec/specs/shillinq-delegate-signing/spec.md#scenario-shillinq-owns-no-approval-state-machine
	 *
	 * @return void
	 */
	public function testNoApprovalStateMachineForTheFinanceReports(): void {
		$own = '/class\s+\w*(AcmReport|ActuarialValuation|AnnualReport)\w*(Approval|Authority|StateMachine)\w*/i';
		self::assertSame(expected: [], actual: $this->matching(sources: $this->libSources(), pattern: $own));
		self::assertSame(expected: 1, actual: preg_match(pattern: $own, subject: 'final class AnnualReportApprovalService {}'));
		self::assertSame(expected: 1, actual: preg_match(pattern: $own, subject: 'class ActuarialValuationAuthority {}'));
	}
}
