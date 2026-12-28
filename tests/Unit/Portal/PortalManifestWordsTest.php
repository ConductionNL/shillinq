<?php

/**
 * The portal pages read in the reader's language.
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/portal-words-in-the-readers-language/specs/portal-contribution/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Portal;

use OCA\Shillinq\Portal\PortalContributionProvider;
use OCA\Shillinq\Portal\PortalManifestWords;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/CatalogueFactory.php';

#[CoversClass(\OCA\Shillinq\Portal\PortalManifestWords::class)]
#[CoversClass(\OCA\Shillinq\Portal\PortalContributionProvider::class)]
final class PortalManifestWordsTest extends TestCase {
	use CatalogueFactory;

	/**
	 * Words Dutch writes the same as English.
	 *
	 * @var array<int, string>
	 */
	private const SAME_IN_DUTCH = ['Status'];

	/**
	 * Scenario: a Dutch portal reads the customer's invoice card in Dutch.
	 *
	 * @return void
	 */
	public function testDutchPortalReadsDutch(): void {
		$card = $this->invoiceCard(language: 'nl');

		self::assertSame(['Bestellingen en facturen', 'Facturen', 'Alle facturen'], $card['words']);
		self::assertSame(['Open', 'Betaald', 'Te laat'], $card['states']);
	}//end testDutchPortalReadsDutch()

	/**
	 * Scenario: an English portal (?lang=en) reads the same card in English.
	 *
	 * @return void
	 */
	public function testEnglishPortalReadsEnglish(): void {
		$card = $this->invoiceCard(language: 'en');

		self::assertSame(['Orders and invoices', 'Invoices', 'All invoices'], $card['words']);
		self::assertSame(['Unpaid', 'Paid', 'Late'], $card['states']);
	}//end testEnglishPortalReadsEnglish()

	/**
	 * Every word any audience reads is a catalogue key with a Dutch entry of
	 * its own (identical only where Dutch writes it the same).
	 *
	 * @return void
	 */
	public function testEveryWordIsInTheCatalogue(): void {
		$words = [];
		foreach (['customer', 'supplier', 'accountant', 'parent', 'employer'] as $audience) {
			$this->collect(node: (new PortalContributionProvider())->getContribution(['audience' => $audience]), words: $words);
		}

		$catalogue = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/source/en.json'), true)['translations'];
		$dutch     = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/source/nl.json'), true)['translations'];
		self::assertGreaterThan(30, count(array_unique($words)));
		foreach (array_unique($words) as $word) {
			self::assertArrayHasKey($word, $catalogue, 'not in l10n/en.json: ' . $word);
			self::assertArrayHasKey($word, $dutch, 'no Dutch for: ' . $word);
			if (in_array($word, self::SAME_IN_DUTCH, true) === false) {
				self::assertNotSame($word, $dutch[$word], 'Dutch is the English: ' . $word);
			}
		}
	}//end testEveryWordIsInTheCatalogue()

	/**
	 * Only words are translated: ids, fields, tones and other values stay.
	 *
	 * @return void
	 */
	public function testOnlyWordsAreTranslated(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => strtoupper($text));

		$manifest = (new PortalManifestWords(l10n: $l10n))->translate(
			manifest: [
				'label' => 'Steps',
				'pages' => [['id' => 'steps', 'group' => 'My project', 'blocks' => [['type' => 'cta', 'page' => 'steps', 'label' => 'Go']]]],
				'fieldConfigs' => ['status' => ['valueLabels' => ['open' => 'Planned', 'n' => 3]]],
				'statusTones' => ['open' => 'neutral'],
				'subtitleTemplate' => 'invoice {n}',
				'subtitleTemplates' => ['paid' => 'paid {n}'],
				'detailNotes' => [['label' => 'Note', 'textTemplate' => 'pay {n}', 'where' => ['field' => 'state', 'values' => ['open']]]],
			]
		);

		self::assertSame(
			[
				'label' => 'STEPS',
				'pages' => [['id' => 'steps', 'group' => 'MY PROJECT', 'blocks' => [['type' => 'cta', 'page' => 'steps', 'label' => 'GO']]]],
				'fieldConfigs' => ['status' => ['valueLabels' => ['open' => 'PLANNED', 'n' => 3]]],
				'statusTones' => ['open' => 'neutral'],
				'subtitleTemplate' => 'INVOICE {N}',
				'subtitleTemplates' => ['paid' => 'PAID {N}'],
				'detailNotes' => [['label' => 'NOTE', 'textTemplate' => 'PAY {N}', 'where' => ['field' => 'state', 'values' => ['open']]]],
			],
			$manifest
		);
	}//end testOnlyWordsAreTranslated()

	/**
	 * Without a factory the manifest stays in English, its source language.
	 *
	 * @return void
	 */
	public function testWithoutFactoryTheWordsStayEnglish(): void {
		$manifest = (new PortalContributionProvider())->getContribution(['audience' => 'customer']);

		self::assertSame('Orders and invoices', $manifest['label']);
	}//end testWithoutFactoryTheWordsStayEnglish()

	/**
	 * The customer manifest label, the overview card's words and three state names.
	 *
	 * @param string $language The catalogue.
	 *
	 * @return array{words: array<int, string>, states: array<int, string>} What the reader sees.
	 */
	private function invoiceCard(string $language): array {
		$provider = new PortalContributionProvider(l10nFactory: $this->catalogueFactory(language: $language));
		$manifest = (array)$provider->getContribution(['audience' => 'customer']);
		$pages    = array_column($manifest['pages'], null, 'id');
		$card     = $pages['invoicesOnOverview'];
		$states   = array_column($manifest['collections'], null, 'id')['salesInvoices']['fieldConfigs']['lifecycleState']['valueLabels'];

		return [
			'words' => [$manifest['label'], $card['blocks'][0]['label'], $card['blocks'][1]['label']],
			'states' => [$states['issued'], $states['paid'], $states['overdue']],
		];
	}//end invoiceCard()

	/**
	 * Every label, group and value name in a manifest.
	 *
	 * @param mixed              $node  A manifest node.
	 * @param array<int, string> $words Collected so far.
	 *
	 * @return void
	 */
	private function collect(mixed $node, array &$words): void {
		if (is_array($node) === false) {
			return;
		}

		foreach ($node as $key => $value) {
			if (($key === 'valueLabels' || $key === 'subtitleTemplates') && is_array($value) === true) {
				array_push($words, ...array_values($value));
				continue;
			}

			if (in_array($key, ['label', 'group', 'subtitleTemplate', 'textTemplate'], true) === true && is_string($value) === true) {
				// An empty label is the choice of no label, not a word.
				if ($value !== '') {
					$words[] = $value;
				}

				continue;
			}

			$this->collect(node: $value, words: $words);
		}
	}//end collect()
}//end class
