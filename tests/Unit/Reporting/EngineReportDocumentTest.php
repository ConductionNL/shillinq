<?php

/**
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Reporting;

use InvalidArgumentException;
use OCA\Shillinq\Reporting\EngineReportDocument;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The engine's JSON document is read by section key.
 */
#[CoversClass(EngineReportDocument::class)]
final class EngineReportDocumentTest extends TestCase {

	/**
	 * A document shaped as OpenRegister's JsonReportWriter writes it.
	 *
	 * @return string
	 */
	private static function document(): string {
		return (string)json_encode(
			[
				'version' => 1,
				'title' => 'Cash flow statement',
				'sections' => [
					['key' => 'result', 'type' => 'metric', 'groups' => [['key' => 'Result', 'value' => 1250.5]], 'metric' => ['value' => 1250.5, 'decimals' => 2]],
					['key' => 'openingCash', 'type' => 'metric', 'groups' => [], 'metric' => ['value' => null, 'decimals' => 2]],
					[
						'key' => 'operating',
						'type' => 'grouped',
						'groups' => [['key' => 'receivables', 'value' => -300], ['key' => 'bad', 'value' => 'x'], ['key' => 'payables', 'value' => 120.25]],
					],
					['type' => 'metric', 'metric' => ['value' => 9]],
				],
			]
		);
	}//end document()

	/**
	 * A metric section gives its value; a missing one or one without a value gives null.
	 *
	 * @return void
	 */
	public function testAMetricIsReadByKey(): void {
		$document = EngineReportDocument::fromJson(json: self::document());

		self::assertSame(expected: 1250.5, actual: $document->metric(key: 'result'));
		self::assertNull(actual: $document->metric(key: 'openingCash'));
		self::assertNull(actual: $document->metric(key: 'difference'));
		self::assertNull(actual: $document->metric(key: 'operating'));
	}//end testAMetricIsReadByKey()

	/**
	 * A grouped section gives its numeric groups; a missing one gives none.
	 *
	 * @return void
	 */
	public function testGroupsAreReadByKey(): void {
		$document = EngineReportDocument::fromJson(json: self::document());

		$expected = [['key' => 'receivables', 'value' => -300.0], ['key' => 'payables', 'value' => 120.25]];
		self::assertSame(expected: $expected, actual: $document->groups(key: 'operating'));
		self::assertSame(expected: [], actual: $document->groups(key: 'financing'));
	}//end testGroupsAreReadByKey()

	/**
	 * Anything but a document with sections is refused.
	 *
	 * @return void
	 */
	public function testANonDocumentIsRefused(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		EngineReportDocument::fromJson(json: '{"title":"no sections"}');
	}//end testANonDocumentIsRefused()
}//end class
