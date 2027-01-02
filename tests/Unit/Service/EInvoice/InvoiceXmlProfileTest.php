<?php

/**
 * Unit tests for InvoiceXmlProfile (REQ-EINV-008).
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\EInvoice
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/facturx-cii-invoice-output/specs/bookkeeping-einvoicing-ubl-peppol/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\EInvoice;

use OCA\Shillinq\Service\EInvoice\ArInvoiceCiiMapper;
use OCA\Shillinq\Service\EInvoice\ArInvoiceUblMapper;
use OCA\Shillinq\Service\EInvoice\InvoiceUblFile;
use OCA\Shillinq\Service\EInvoice\InvoiceXmlProfile;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

/**
 * The profile setting picks UBL or CII; UBL is unchanged when it is off.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class InvoiceXmlProfileTest extends TestCase {
	/**
	 * An issued invoice.
	 *
	 * @return array<string,mixed>
	 */
	private function invoice(): array {
		return [
			'invoiceNumber' => '2026-0042',
			'lifecycleState' => 'issued',
			'sellerName' => 'Shillinq Consultancy B.V.',
			'netAmount' => 100.0,
			'vatAmount' => 21.0,
			'grossAmount' => 121.0,
		];
	}//end invoice()

	/**
	 * A profile whose app config answers the given setting.
	 *
	 * @param string $value The stored `einvoice_xml_profile`.
	 *
	 * @return InvoiceXmlProfile
	 */
	private function profileWith(string $value): InvoiceXmlProfile {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default) use ($value): string {
				if ($app === 'shillinq' && $key === InvoiceXmlProfile::SETTING) {
					return $value;
				}

				return $default;
			}
		);

		return new InvoiceXmlProfile(ublMapper: new ArInvoiceUblMapper(), ciiMapper: new ArInvoiceCiiMapper(), appConfig: $config);
	}//end profileWith()

	/**
	 * With the CII profile on, the invoice renders as Factur-X CII.
	 *
	 * @return void
	 */
	public function testTheCiiProfileRendersCii(): void {
		$profile = $this->profileWith(value: InvoiceXmlProfile::FACTURX_CII);

		self::assertSame(InvoiceXmlProfile::FACTURX_CII, $profile->profile());
		self::assertSame(
			(new ArInvoiceCiiMapper())->toFacturXXml(arInvoice: $this->invoice()),
			$profile->render(arInvoice: $this->invoice())
		);
	}//end testTheCiiProfileRendersCii()

	/**
	 * With the setting off, empty, unknown or unreadable, the output is the
	 * NLCIUS UBL the mapper already produced.
	 *
	 * @return void
	 */
	public function testEveryOtherSettingKeepsTheUblOutput(): void {
		$ubl = (new ArInvoiceUblMapper())->toNlciusXml(arInvoice: $this->invoice());

		foreach ([InvoiceXmlProfile::NLCIUS_UBL, '', 'facturx', 'FACTURX-EN16931-CII'] as $value) {
			$profile = $this->profileWith(value: $value);
			self::assertSame(InvoiceXmlProfile::NLCIUS_UBL, $profile->profile(), 'setting "' . $value . '"');
			self::assertSame($ubl, $profile->render(arInvoice: $this->invoice()), 'setting "' . $value . '"');
		}

		$noConfig = new InvoiceXmlProfile(ublMapper: new ArInvoiceUblMapper(), ciiMapper: new ArInvoiceCiiMapper());
		self::assertSame($ubl, $noConfig->render(arInvoice: $this->invoice()));
	}//end testEveryOtherSettingKeepsTheUblOutput()

	/**
	 * The invoice's stored XML file follows the profile; a sent invoice that
	 * is already paid is still rendered as issued.
	 *
	 * @return void
	 */
	public function testTheInvoiceFileFollowsTheProfile(): void {
		$paid = array_merge($this->invoice(), ['lifecycleState' => 'paid']);

		$cii = new InvoiceUblFile(ublMapper: new ArInvoiceUblMapper(), xmlProfile: $this->profileWith(value: InvoiceXmlProfile::FACTURX_CII));
		self::assertStringContainsString('<rsm:CrossIndustryInvoice', $cii->xmlOf(invoice: $paid));

		$ubl = new InvoiceUblFile(ublMapper: new ArInvoiceUblMapper(), xmlProfile: $this->profileWith(value: InvoiceXmlProfile::NLCIUS_UBL));
		self::assertSame((new ArInvoiceUblMapper())->toNlciusXml(arInvoice: $this->invoice()), $ubl->xmlOf(invoice: $paid));
	}//end testTheInvoiceFileFollowsTheProfile()
}//end class
