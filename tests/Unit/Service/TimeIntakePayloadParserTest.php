<?php

/**
 * TimeIntakePayloadParserTest — how a time intake batch body is read and refused.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/time-expense-invoice-intake/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\Shillinq\Service\TimeIntakePayloadParser;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\TimeIntakePayloadParser.
 */
final class TimeIntakePayloadParserTest extends TestCase {

	private TimeIntakePayloadParser $parser;

	protected function setUp(): void {
		$this->parser = new TimeIntakePayloadParser();
	}

	public function testTheBatchRefsAreTrimmed(): void {
		$refs = $this->parser->requiredBatchRefs(['batchId' => ' b-1 ', 'organisationRef' => 'org-9']);

		$this->assertSame(['b-1', 'org-9'], $refs);
	}

	public function testABatchWithoutItsRefsIsRefusedByName(): void {
		try {
			$this->parser->requiredBatchRefs(['batchId' => '  ', 'organisationRef' => 'o']);
			$this->fail('A blank batchId must be refused.');
		} catch (InvalidArgumentException $refusal) {
			$this->assertSame('batchId is required.', $refusal->getMessage());
		}

		$this->expectExceptionMessage('organisationRef is required.');
		$this->parser->requiredBatchRefs(['batchId' => 'b-1']);
	}

	public function testTheEntriesAreReturnedWhenThereIsAtLeastOne(): void {
		$this->assertSame([['externalId' => 'e1']], $this->parser->requiredEntries(['entries' => [['externalId' => 'e1']]]));
	}

	public function testAnEmptyOrMissingEntriesListIsRefused(): void {
		foreach ([[], ['entries' => []], ['entries' => 'x']] as $body) {
			try {
				$this->parser->requiredEntries($body);
				$this->fail('Entries must be a non-empty array.');
			} catch (InvalidArgumentException $refusal) {
				$this->assertSame('entries must be a non-empty array.', $refusal->getMessage());
			}
		}
	}

	public function testThePeriodIsReadAsTwoIsoDates(): void {
		$this->assertSame(
			['2026-01-01', '2026-01-31'],
			$this->parser->requiredPeriod(['period' => ['start' => '2026-01-01', 'end' => '2026-01-31']])
		);
	}

	public function testAPeriodWithABadOrMissingDateIsRefused(): void {
		$bodies = [
			[],
			['period' => ['start' => '2026-01-01']],
			['period' => ['start' => '2026-1-1', 'end' => '2026-01-31']],
			['period' => ['start' => '2026-01-01', 'end' => 'tomorrow']],
		];
		foreach ($bodies as $body) {
			try {
				$this->parser->requiredPeriod($body);
				$this->fail('The period must be refused.');
			} catch (InvalidArgumentException $refusal) {
				$this->assertSame('period.start and period.end must be valid ISO dates.', $refusal->getMessage());
			}
		}
	}

	public function testAnEntryKeepsItsFieldsAndTrimsTheExternalId(): void {
		$entry = $this->parser->parsedEntry([
			'externalId' => ' ext-1 ',
			'date' => '2026-01-05',
			'minutes' => 90,
			'hourlyRate' => 120.5,
			'rateRef' => 'senior',
			'projectRef' => 'p-1',
		]);

		$this->assertSame(
			[
				'externalId' => 'ext-1',
				'date' => '2026-01-05',
				'minutes' => 90,
				'description' => '',
				'hourlyRate' => 120.5,
				'rateRef' => 'senior',
				'projectRef' => 'p-1',
			],
			$entry
		);
	}

	public function testAnEntryWithABlankIdOrABadDateIsRefused(): void {
		$bad = [['date' => '2026-01-05'], ['externalId' => 'e', 'date' => '2026-02-30x'], ['externalId' => '  ', 'date' => '2026-01-05'], ['externalId' => 'e']];
		foreach ($bad as $entry) {
			try {
				$this->parser->parsedEntry($entry);
				$this->fail('The entry must be refused.');
			} catch (InvalidArgumentException $refusal) {
				$this->assertSame('Each entry requires a non-empty externalId and a valid ISO date.', $refusal->getMessage());
			}
		}
	}

	public function testTheMessagesTellAnEntryThatIsNotAnObjectFromOneMissingItsFields(): void {
		try {
			$this->parser->parsedEntry('text');
			$this->fail('Refused.');
		} catch (InvalidArgumentException $refusal) {
			$this->assertSame('Each entry must be an object.', $refusal->getMessage());
		}

		$this->expectExceptionMessage('Each entry requires a non-empty externalId and a valid ISO date.');
		$this->parser->parsedEntry(['date' => '2026-01-05']);
	}

	public function testTheOptionalBatchFieldsDefaultTheCurrencyAndDropABlankRateCard(): void {
		$this->assertSame(['', 'EUR', null, null, null], $this->parser->optionalBatchFields([]));
		$this->assertSame(
			['fixed', 'USD', 'rc-1', 'p-1', 'a note'],
			$this->parser->optionalBatchFields(['billingModel' => 'fixed', 'currency' => 'USD', 'rateCardId' => 'rc-1', 'projectRef' => 'p-1', 'notes' => 'a note'])
		);
		$this->assertNull($this->parser->optionalBatchFields(['rateCardId' => ''])[2]);
	}

	public function testAFieldThatIsNotAStringIsRefusedByName(): void {
		$this->expectExceptionMessage('currency must be a string.');
		$this->parser->optionalBatchFields(['billingModel' => 'fixed', 'currency' => 12]);
	}

	public function testAStringFieldIsNullWhenAbsentAndTheValueWhenAString(): void {
		$this->assertNull($this->parser->stringField(['a' => 'x'], 'b'));
		$this->assertSame('x', $this->parser->stringField(['a' => 'x'], 'a'));
	}

	public function testOnlyRealIsoDatesAreValid(): void {
		$this->assertTrue($this->parser->isValidIsoDate('2026-12-27'));
		$this->assertFalse($this->parser->isValidIsoDate('2026-1-5'));
		$this->assertFalse($this->parser->isValidIsoDate('27-12-2026'));
		$this->assertFalse($this->parser->isValidIsoDate(''));
		$this->assertFalse($this->parser->isValidIsoDate('2026-13-45'));
	}
}
