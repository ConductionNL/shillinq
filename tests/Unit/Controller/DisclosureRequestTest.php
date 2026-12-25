<?php

/**
 * DisclosureRequestTest — the disclosure request reads, trims and normalises its parameters.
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

use OCA\Shillinq\Controller\DisclosureRequest;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Controller\DisclosureRequest.
 */
#[CoversClass(DisclosureRequest::class)]
final class DisclosureRequestTest extends TestCase {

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
	 * Without parameters the ids are empty, format json and language en.
	 *
	 * @return void
	 */
	public function testDefaultsWhenParametersAreAbsent(): void {
		$disclosure = new DisclosureRequest(request: $this->request(params: []));

		self::assertSame(expected: '', actual: $disclosure->administrationId);
		self::assertSame(expected: '', actual: $disclosure->fiscalPeriod);
		self::assertSame(expected: 'json', actual: $disclosure->format);
		self::assertSame(expected: 'en', actual: $disclosure->language);
	}//end testDefaultsWhenParametersAreAbsent()

	/**
	 * Ids are trimmed; format and language are trimmed and lowercased.
	 *
	 * @return void
	 */
	public function testParametersAreTrimmedAndFormatAndLanguageLowercased(): void {
		$disclosure = new DisclosureRequest(
			request: $this->request(
				params: [
					'administration_id' => '  adm-1 ',
					'fiscal_period' => ' 2026 ',
					'format' => ' PDF ',
					'language' => 'NL',
				]
			)
		);

		self::assertSame(expected: 'adm-1', actual: $disclosure->administrationId);
		self::assertSame(expected: '2026', actual: $disclosure->fiscalPeriod);
		self::assertSame(expected: 'pdf', actual: $disclosure->format);
		self::assertSame(expected: 'nl', actual: $disclosure->language);
	}//end testParametersAreTrimmedAndFormatAndLanguageLowercased()
}//end class
