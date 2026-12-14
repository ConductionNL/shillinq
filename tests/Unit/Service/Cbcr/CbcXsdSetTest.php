<?php

/**
 * Unit tests for CbcXsdSet.
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Service\Cbcr
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.1
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\Shillinq\Tests\Unit\Service\Cbcr;

use OCA\Shillinq\Service\Cbcr\CbcXmlDocument;
use OCA\Shillinq\Service\Cbcr\CbcXsdSet;
use OCA\Shillinq\Service\Cbcr\GirXmlDocument;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Validation against a schema set in a folder, and the refusal while none is there.
 *
 * The fixture schema here stands in for the OECD set, which the change bundles
 * by hand (task 2.1): it asks for a CBC_OECD root with a version and a
 * MessageSpec holding a MessageRefId.
 */
#[CoversClass(CbcXsdSet::class)]
#[UsesClass(CbcXmlDocument::class)]
#[UsesClass(GirXmlDocument::class)]
final class CbcXsdSetTest extends TestCase {

	/**
	 * The fixture folder.
	 *
	 * @var string
	 */
	private string $folder = '';

	/**
	 * A folder with a small schema under the main schema's name.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->folder = sys_get_temp_dir() . '/cbc-xsd-' . bin2hex(random_bytes(4));
		mkdir($this->folder);
		file_put_contents($this->folder . '/' . CbcXsdSet::MAIN_XSD, self::fixtureXsd());
	}//end setUp()

	/**
	 * Remove the fixture folder.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach (glob($this->folder . '/*') as $file) {
			unlink($file);
		}

		rmdir($this->folder);
	}//end tearDown()

	/**
	 * The fixture schema.
	 *
	 * @return string
	 */
	public static function fixtureXsd(): string {
		return <<<XSD
<?xml version="1.0" encoding="UTF-8"?>
<xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema" targetNamespace="urn:oecd:ties:cbc:v2"
  xmlns:cbc="urn:oecd:ties:cbc:v2" elementFormDefault="qualified">
  <xs:element name="CBC_OECD">
    <xs:complexType>
      <xs:sequence>
        <xs:element name="MessageSpec">
          <xs:complexType>
            <xs:sequence>
              <xs:element name="SendingEntityIN" type="xs:string" minOccurs="0"/>
              <xs:element name="TransmittingCountry" type="xs:string" minOccurs="0"/>
              <xs:element name="ReceivingCountry" type="xs:string" minOccurs="0"/>
              <xs:element name="MessageType" type="xs:string" minOccurs="0"/>
              <xs:element name="Language" type="xs:string" minOccurs="0"/>
              <xs:element name="MessageRefId" type="xs:string"/>
              <xs:any namespace="##targetNamespace" processContents="skip" minOccurs="0" maxOccurs="unbounded"/>
            </xs:sequence>
          </xs:complexType>
        </xs:element>
        <xs:any namespace="##any" processContents="skip" minOccurs="0" maxOccurs="unbounded"/>
      </xs:sequence>
      <xs:attribute name="version" type="xs:string" use="required"/>
    </xs:complexType>
  </xs:element>
</xs:schema>
XSD;
	}//end fixtureXsd()

	/**
	 * Without the set the file is not valid, and the answer says why.
	 *
	 * @return void
	 */
	public function testWithoutTheSetNothingIsValid(): void {
		$set = new CbcXsdSet($this->folder . '/missing');

		self::assertFalse($set->isBundled());
		self::assertSame('', $set->checksum());
		$outcome = $set->validate('<cbc:CBC_OECD xmlns:cbc="urn:oecd:ties:cbc:v2" version="2.0"/>');
		self::assertFalse($outcome['valid']);
		self::assertStringContainsString('lib/Standards/Xsd/oecd-cbc-v2.0', $outcome['errors'][0]['message']);
		self::assertSame('2.0', $outcome['schemaVersion']);
	}//end testWithoutTheSetNothingIsValid()

	/**
	 * The default folder is the bundled one, which the change has not filled yet.
	 *
	 * @return void
	 */
	public function testTheDefaultFolderIsTheBundledOne(): void {
		$expected = is_file(__DIR__ . '/../../../../lib/Standards/Xsd/oecd-cbc-v2.0/' . CbcXsdSet::MAIN_XSD);

		self::assertSame($expected, (new CbcXsdSet())->isBundled());
	}//end testTheDefaultFolderIsTheBundledOne()

	/**
	 * A file that matches the schema is valid and carries the set's checksum.
	 *
	 * @return void
	 */
	public function testAMatchingFileIsValid(): void {
		$set     = new CbcXsdSet($this->folder);
		$outcome = $set->validate(
			'<cbc:CBC_OECD xmlns:cbc="urn:oecd:ties:cbc:v2" version="2.0">'
			. '<cbc:MessageSpec><cbc:MessageRefId>M-1</cbc:MessageRefId></cbc:MessageSpec></cbc:CBC_OECD>'
		);

		self::assertTrue($outcome['valid']);
		self::assertSame([], $outcome['errors']);
		self::assertSame(64, strlen($outcome['xsdChecksum']));
		self::assertSame($set->checksum(), $outcome['xsdChecksum']);
	}//end testAMatchingFileIsValid()

	/**
	 * Nextcloud refuses every external entity load (lib/base.php sets a loader
	 * that answers null), which also refuses reading an XSD by its path and
	 * every xs:include of the OECD set. A matching file stays valid there, the
	 * set's own included files still load, and the caller's loader is back after.
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.1
	 *
	 * @return void
	 */
	public function testAMatchingFileStaysValidWithNextcloudsEntityLoader(): void {
		file_put_contents($this->folder . '/' . CbcXsdSet::MAIN_XSD, self::includingXsd());
		file_put_contents($this->folder . '/types.xsd', self::typesXsd());
		$file = '<cbc:CBC_OECD xmlns:cbc="urn:oecd:ties:cbc:v2" version="2.0">'
			. '<cbc:MessageSpec><cbc:MessageRefId>M-1</cbc:MessageRefId></cbc:MessageSpec></cbc:CBC_OECD>';

		$nextcloud = static fn (): mixed => null;
		libxml_set_external_entity_loader($nextcloud);
		try {
			$outcome = (new CbcXsdSet($this->folder))->validate($file);
			$after   = libxml_get_external_entity_loader();
		} finally {
			libxml_set_external_entity_loader(null);
		}

		self::assertSame([], $outcome['errors']);
		self::assertTrue($outcome['valid']);
		self::assertSame($nextcloud, $after);
	}//end testAMatchingFileStaysValidWithNextcloudsEntityLoader()

	/**
	 * The set's loader reads only the set's own folder: a schema that includes
	 * a file outside it does not validate anything.
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.1
	 *
	 * @return void
	 */
	public function testTheSetReadsNothingOutsideItsFolder(): void {
		$outside = $this->folder . '-outside.xsd';
		file_put_contents($outside, self::typesXsd());
		file_put_contents(
			$this->folder . '/' . CbcXsdSet::MAIN_XSD,
			str_replace('schemaLocation="types.xsd"', 'schemaLocation="../' . basename($outside) . '"', self::includingXsd())
		);
		try {
			$outcome = (new CbcXsdSet($this->folder))->validate(
				'<cbc:CBC_OECD xmlns:cbc="urn:oecd:ties:cbc:v2" version="2.0">'
				. '<cbc:MessageSpec><cbc:MessageRefId>M-1</cbc:MessageRefId></cbc:MessageSpec></cbc:CBC_OECD>'
			);
		} finally {
			unlink($outside);
		}

		self::assertFalse($outcome['valid']);
		self::assertNotSame([], $outcome['errors']);
	}//end testTheSetReadsNothingOutsideItsFolder()

	/**
	 * An include that names a file that does not exist resolves to nothing.
	 *
	 * @return void
	 */
	public function testAMissingIncludeIsRefused(): void {
		file_put_contents(
			$this->folder . '/' . CbcXsdSet::MAIN_XSD,
			str_replace('schemaLocation="types.xsd"', 'schemaLocation="absent.xsd"', self::includingXsd())
		);
		$outcome = (new CbcXsdSet($this->folder))->validate(
			'<cbc:CBC_OECD xmlns:cbc="urn:oecd:ties:cbc:v2" version="2.0">'
			. '<cbc:MessageSpec><cbc:MessageRefId>M-1</cbc:MessageRefId></cbc:MessageSpec></cbc:CBC_OECD>'
		);

		self::assertFalse($outcome['valid']);
		self::assertNotSame([], $outcome['errors']);
	}//end testAMissingIncludeIsRefused()

	/**
	 * A main schema that takes its MessageSpec type from an included file, as the OECD set does.
	 *
	 * @return string
	 */
	private static function includingXsd(): string {
		return <<<XSD
<?xml version="1.0" encoding="UTF-8"?>
<xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema" targetNamespace="urn:oecd:ties:cbc:v2"
  xmlns:cbc="urn:oecd:ties:cbc:v2" elementFormDefault="qualified">
  <xs:include schemaLocation="types.xsd"/>
  <xs:element name="CBC_OECD">
    <xs:complexType>
      <xs:sequence>
        <xs:element name="MessageSpec" type="cbc:MessageSpec_Type"/>
      </xs:sequence>
      <xs:attribute name="version" type="xs:string" use="required"/>
    </xs:complexType>
  </xs:element>
</xs:schema>
XSD;
	}//end includingXsd()

	/**
	 * The included types file.
	 *
	 * @return string
	 */
	private static function typesXsd(): string {
		return <<<XSD
<?xml version="1.0" encoding="UTF-8"?>
<xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema" targetNamespace="urn:oecd:ties:cbc:v2"
  xmlns:cbc="urn:oecd:ties:cbc:v2" elementFormDefault="qualified">
  <xs:complexType name="MessageSpec_Type">
    <xs:sequence>
      <xs:element name="MessageRefId" type="xs:string"/>
    </xs:sequence>
  </xs:complexType>
</xs:schema>
XSD;
	}//end typesXsd()

	/**
	 * A file that breaks the schema lists each error with its line and element.
	 *
	 * @return void
	 */
	public function testABreachIsListedByLineAndElement(): void {
		$outcome = (new CbcXsdSet($this->folder))->validate(
			"<cbc:CBC_OECD xmlns:cbc=\"urn:oecd:ties:cbc:v2\">\n<cbc:MessageSpec><cbc:Other/></cbc:MessageSpec></cbc:CBC_OECD>"
		);

		self::assertFalse($outcome['valid']);
		self::assertGreaterThanOrEqual(2, count($outcome['errors']));
		$elements = array_column($outcome['errors'], 'element');
		self::assertContains('CBC_OECD', $elements);
		self::assertContains('MessageSpec', $elements);
		self::assertSame(2, $outcome['errors'][array_search('MessageSpec', $elements, true)]['line']);
	}//end testABreachIsListedByLineAndElement()

	/**
	 * A file that is not XML is not valid.
	 *
	 * @return void
	 */
	public function testNotXmlIsNotValid(): void {
		$outcome = (new CbcXsdSet($this->folder))->validate('not xml');

		self::assertFalse($outcome['valid']);
		self::assertNotSame([], $outcome['errors']);
	}//end testNotXmlIsNotValid()

	/**
	 * The checksum follows the files: it changes when a schema file changes or is added.
	 *
	 * @return void
	 */
	public function testTheChecksumFollowsTheFiles(): void {
		$set    = new CbcXsdSet($this->folder);
		$before = $set->checksum();
		self::assertSame($before, $set->checksum());

		file_put_contents($this->folder . '/oecdcbctypes_v5.0.xsd', '<xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema"/>');
		self::assertNotSame($before, $set->checksum());
	}//end testTheChecksumFollowsTheFiles()

	/**
	 * The GIR set has its own folder, main schema and version, and reads the namespace its main schema declares.
	 *
	 * @spec openspec/changes/tax-cbcr-and-pillar2-returns/tasks.md#task-4.3
	 *
	 * @return void
	 */
	public function testTheGirSetIsItsOwnFolder(): void {
		$gir     = static fn (?string $folder = null): CbcXsdSet => new CbcXsdSet(
			$folder,
			CbcXsdSet::GIR_MAIN_XSD,
			CbcXsdSet::GIR_FOLDER,
			GirXmlDocument::VERSION
		);
		$missing = $gir($this->folder . '/missing');
		self::assertFalse($missing->isBundled());
		self::assertSame('', $missing->targetNamespace());
		$outcome = $missing->validate('<x/>');
		self::assertStringContainsString('lib/Standards/Xsd/oecd-gir-2025-01', $outcome['errors'][0]['message']);
		self::assertSame('1.0', $outcome['schemaVersion']);

		self::assertFalse($gir($this->folder)->isBundled(), 'The CbC main schema is not the GIR one.');
		file_put_contents($this->folder . '/' . CbcXsdSet::GIR_MAIN_XSD, GirXmlDocumentTest::fixtureXsd());
		self::assertTrue($gir($this->folder)->isBundled());
		self::assertSame('urn:test:gir:v1', $gir($this->folder)->targetNamespace());
		self::assertSame('urn:oecd:ties:cbc:v2', (new CbcXsdSet($this->folder))->targetNamespace());

		$expected = is_file(__DIR__ . '/../../../../lib/Standards/Xsd/oecd-gir-2025-01/' . CbcXsdSet::GIR_MAIN_XSD);
		self::assertSame($expected, $gir()->isBundled());
	}//end testTheGirSetIsItsOwnFolder()
	/**
	 * A main schema without a target namespace answers an empty namespace.
	 *
	 * @return void
	 */
	public function testASchemaWithoutATargetNamespaceHasNone(): void {
		file_put_contents($this->folder . '/' . CbcXsdSet::MAIN_XSD, '<?xml version="1.0"?><xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema"><xs:element name="a" type="xs:string"/></xs:schema>');

		$set = new CbcXsdSet($this->folder);

		self::assertTrue($set->isBundled());
		self::assertSame('', $set->targetNamespace());
	}//end testASchemaWithoutATargetNamespaceHasNone()
}//end class
