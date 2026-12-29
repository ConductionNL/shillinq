<?php

/**
 * Scenario tests for the customer pages of the portal-contribution spec.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Portal;

use OCA\Shillinq\Portal\PortalContributionProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/CatalogueFactory.php';

/**
 * What Wilma Brands and a supplier read in the manifest the portal asks for.
 *
 * @covers \OCA\Shillinq\Portal\PortalContributionProvider
 */
final class PortalContributionScenariosTest extends TestCase {
	use CatalogueFactory;

	/**
	 * The manifest of one audience in one language.
	 *
	 * @param string $audience The audience.
	 * @param string $language The portal's language, nl or en.
	 *
	 * @return array<string, mixed>
	 */
	private function manifest(string $audience, string $language = 'nl'): array {
		$provider = new PortalContributionProvider(l10nFactory: $this->catalogueFactory(language: $language));

		return $provider->getContribution(['audience' => $audience, 'subjectRef' => 'wilma', 'trust' => 'low']);
	}//end manifest()

	/**
	 * One entry of a manifest list by its id.
	 *
	 * @param array<string, mixed> $manifest The manifest.
	 * @param string $list The list: pages, collections or actions.
	 * @param string $id The entry id.
	 *
	 * @return array<string, mixed>
	 */
	private function entry(array $manifest, string $list, string $id): array {
		$byId = array_column($manifest[$list], null, 'id');
		$this->assertArrayHasKey($id, $byId, $list . ' ' . $id);

		return $byId[$id];
	}//end entry()

	/**
	 * A supplier finds both pages under one group.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-a-suppliers-menu
	 *
	 * @return void
	 */
	public function testASupplierMenuGroupsOrdersAndInvoices(): void {
		$pages = $this->manifest(audience: 'supplier')['pages'];

		$this->assertSame(['purchaseOrders', 'supplierInvoices'], array_column($pages, 'id'));
		$this->assertSame(['Inkooporders', 'Mijn facturen'], array_column($pages, 'label'));
		$this->assertSame(['Opdrachten en facturen'], array_values(array_unique(array_column($pages, 'group'))));
	}//end testASupplierMenuGroupsOrdersAndInvoices()

	/**
	 * The overview card reads in English when the portal speaks English.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-wilma-brands-reads-her-invoices-in-english
	 *
	 * @return void
	 */
	public function testTheInvoiceCardReadsInEnglish(): void {
		$manifest = $this->manifest(audience: 'customer', language: 'en');
		$section = $this->entry(manifest: $manifest, list: 'pages', id: 'invoicesOnOverview');
		$labels = $this->entry(manifest: $manifest, list: 'collections', id: 'salesInvoices')['fieldConfigs']['lifecycleState']['valueLabels'];

		$this->assertSame('Invoices', $section['blocks'][0]['label']);
		$this->assertSame('All invoices', $section['blocks'][1]['label']);
		$this->assertSame('Unpaid', $labels['issued']);
	}//end testTheInvoiceCardReadsInEnglish()

	/**
	 * The same card reads in Dutch for a Dutch portal.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-the-same-card-in-dutch
	 *
	 * @return void
	 */
	public function testTheInvoiceCardReadsInDutch(): void {
		$manifest = $this->manifest(audience: 'customer', language: 'nl');
		$section = $this->entry(manifest: $manifest, list: 'pages', id: 'invoicesOnOverview');
		$labels = $this->entry(manifest: $manifest, list: 'collections', id: 'salesInvoices')['fieldConfigs']['lifecycleState']['valueLabels'];

		$this->assertSame('Facturen', $section['blocks'][0]['label']);
		$this->assertSame('Alle facturen', $section['blocks'][1]['label']);
		$this->assertSame('Open', $labels['issued']);
	}//end testTheInvoiceCardReadsInDutch()

	/**
	 * The card names the invoice by its first line and words its sub line, paid ones without a due date.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-wilmas-facturen-card-on-mijn-zuidwaard
	 *
	 * @return void
	 */
	public function testTheOverviewCardTitlesAndSubLinesTheInvoices(): void {
		$block = $this->entry(manifest: $this->manifest(audience: 'customer'), list: 'pages', id: 'invoicesOnOverview')['blocks'][0];

		$this->assertSame('{invoiceLines.0.itemName}', $block['titleTemplate']);
		$this->assertSame('factuur {invoiceNumber} · {invoiceDate} · betalen voor {dueDate}', $block['subtitleTemplate']);
		$this->assertSame('factuur {invoiceNumber} · {invoiceDate}', $block['subtitleTemplates']['paid']);
		$this->assertSame(3, $block['limit']);
		$this->assertSame(['field' => 'invoiceDate', 'direction' => 'desc'], $block['sort']);
	}//end testTheOverviewCardTitlesAndSubLinesTheInvoices()

	/**
	 * A draft or waiting invoice is never in the list the portal may read.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-wilma-does-not-see-a-draft-invoice
	 *
	 * @return void
	 */
	public function testADraftInvoiceIsFilteredOut(): void {
		foreach (['customer', 'parent', 'employer'] as $audience) {
			$filter = $this->entry(manifest: $this->manifest(audience: $audience), list: 'collections', id: 'salesInvoices')['filter']['lifecycleState'];

			$this->assertSame(['issued', 'overdue', 'disputed', 'paid', 'written-off', 'cancelled', 'declined'], $filter, $audience);
			$this->assertNotContains('draft', $filter, $audience);
			$this->assertNotContains('awaiting-approval', $filter, $audience);
		}
	}//end testADraftInvoiceIsFilteredOut()

	/**
	 * Her billing details are one non-listable record of her own debtor, worded in her terms.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-wilma-reads-betalen-en-facturen-under-mijn-gegevens
	 *
	 * @return void
	 */
	public function testShePaysAndGetsInvoicesCardOnHerDetails(): void {
		$manifest = $this->manifest(audience: 'customer');
		$page = $this->entry(manifest: $manifest, list: 'pages', id: 'billingOnDetails');
		$billing = $this->entry(manifest: $manifest, list: 'collections', id: 'myBilling');

		$this->assertTrue($page['detailsSection']);
		$this->assertFalse($page['menu']);
		$this->assertSame(['collection' => 'myBilling'], $page['record']);
		$this->assertSame('Betalen en facturen', $page['blocks'][0]['label']);
		$this->assertFalse($billing['listable']);
		$this->assertSame(['id', 'customerMasterId'], [$billing['scopeField'], $billing['scopeClaim']]);
		$this->assertSame(['deliveryMethod', 'iban', 'ibanHolder', 'paymentTermDays'], $billing['fields']);
		$this->assertSame('in dit portaal en per e-mail, als pdf', $billing['fieldConfigs']['deliveryMethod']['valueLabels']['email']);
		$this->assertSame(['iban', '{value} · {ibanHolder}'], [$billing['fieldConfigs']['iban']['format'], $billing['fieldConfigs']['iban']['template']]);
		$this->assertSame('{value} dagen · iDEAL of overmaken', $billing['fieldConfigs']['paymentTermDays']['template']);
		$this->assertNotContains('myBilling', array_column($this->manifest(audience: 'supplier')['collections'], 'id'));
	}//end testShePaysAndGetsInvoicesCardOnHerDetails()

	/**
	 * Her contact details are one record of her own debtor with the words she reads.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-wilma-reads-her-contact-details-under-mijn-gegevens
	 *
	 * @return void
	 */
	public function testSheReadsHerContactDetails(): void {
		$manifest = $this->manifest(audience: 'customer');
		$page = $this->entry(manifest: $manifest, list: 'pages', id: 'contactOnDetails');
		$contact = $this->entry(manifest: $manifest, list: 'collections', id: 'myContact');
		$configs = $contact['fieldConfigs'];

		$this->assertSame(['detailsSection' => true, 'menu' => false, 'label' => 'Contactgegevens'], ['detailsSection' => $page['detailsSection'], 'menu' => $page['menu'], 'label' => $page['blocks'][0]['label']]);
		$this->assertSame(['legalName', 'email', 'telephone', 'contactPreference', 'address', 'language'], $contact['fields']);
		$this->assertSame(['Naam', 'E-mailadres', 'Telefoon', 'Liefst bereikbaar', 'Adres', 'Taal'], array_column($configs, 'label'));
		$this->assertSame('address', $configs['address']['format']);
		$this->assertSame('Nederlands', $configs['language']['valueLabels']['nl']);
	}//end testSheReadsHerContactDetails()

	/**
	 * Her change reaches only the phone number and how she is best reached.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-wilma-changes-when-she-is-best-reached
	 *
	 * @return void
	 */
	public function testSheChangesOnlyHowSheIsReached(): void {
		$manifest = $this->manifest(audience: 'customer');
		$action = $this->entry(manifest: $manifest, list: 'actions', id: 'contactEdit');

		$this->assertSame(['update', 'CustomerMaster', 'id', 'customerMasterId', 'low'], [$action['type'], $action['schema'], $action['scopeField'], $action['scopeClaim'], $action['minTrust']]);
		$this->assertSame(['telephone', 'contactPreference'], $action['fields']);
		$this->assertNotContains('email', $action['fields']);
		$this->assertSame(['contactEdit'], $this->entry(manifest: $manifest, list: 'collections', id: 'myContact')['rowActions']);
	}//end testSheChangesOnlyHowSheIsReached()

	/**
	 * The customer line is one text block with the month and year of her start.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-wilma-reads-the-line-under-mijn-gegevens
	 *
	 * @return void
	 */
	public function testSheReadsSinceWhenAndHerCustomerNumber(): void {
		$manifest = $this->manifest(audience: 'customer');
		$page = $this->entry(manifest: $manifest, list: 'pages', id: 'customerLineOnDetails');
		$line = $this->entry(manifest: $manifest, list: 'collections', id: 'myCustomerLine');

		$this->assertTrue($page['detailsLead']);
		$this->assertTrue($page['detailsSection']);
		$this->assertFalse($page['menu']);
		$this->assertSame('Klant sinds {customerSince} · klantnummer {customerNumber}', $page['blocks'][0]['template']);
		$this->assertSame(['customerSince'], $page['blocks'][0]['months']);
		$this->assertSame(['customerSince', 'customerNumber'], $line['fields']);
		$this->assertFalse($line['listable']);
	}//end testSheReadsSinceWhenAndHerCustomerNumber()

	/**
	 * The invoice page lists the papers of the invoice after its detail, and the paid ones' proofs.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-wilma-opens-the-proof-of-payment-of-her-down-payment
	 *
	 * @return void
	 */
	public function testTheInvoicePageListsItsDocuments(): void {
		$manifest = $this->manifest(audience: 'customer');
		$blocks = $this->entry(manifest: $manifest, list: 'pages', id: 'salesInvoices')['blocks'];
		$invoices = $this->entry(manifest: $manifest, list: 'collections', id: 'salesInvoices');

		$this->assertSame(['collection', 'detail', 'documents', 'documents'], array_column($blocks, 'type'));
		$this->assertSame('Documenten', $blocks[2]['label']);
		$this->assertSame(['label' => 'Documenten', 'provider' => 'invoiceDocuments'], $invoices['documents']);
		$this->assertSame(['field' => 'lifecycleState', 'in' => ['paid']], $blocks[3]['rowWhen']);
	}//end testTheInvoicePageListsItsDocuments()

	/**
	 * The subscriptions the customer reads carry the contracted seats and storage.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-the-portal-reads-the-contracted-seats-and-storage
	 *
	 * @return void
	 */
	public function testTheSubscriptionsCarryTheContractedSeatsAndStorage(): void {
		$subscriptions = $this->entry(manifest: $this->manifest(audience: 'customer'), list: 'collections', id: 'subscriptions');

		$this->assertContains('contractedSeats', $subscriptions['fields']);
		$this->assertContains('contractedStorageBytes', $subscriptions['fields']);
		$this->assertSame(['customerMasterId', 'customerMasterId'], [$subscriptions['scopeField'], $subscriptions['scopeClaim']]);
	}//end testTheSubscriptionsCarryTheContractedSeatsAndStorage()
}//end class
