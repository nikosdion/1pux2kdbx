<?php
/*
 * @package   1pux2kdbx
 * @copyright Copyright (c) 2026 Nicholas K. Dionysopoulos
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GNU General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Dionysopoulos\PuxToKdbx\Tests\Kdbx\Xml;

use Dionysopoulos\PuxToKdbx\Kdbx\Crypto\Salsa20;
use Dionysopoulos\PuxToKdbx\Kdbx\Model\Database;
use Dionysopoulos\PuxToKdbx\Kdbx\Model\Entry;
use Dionysopoulos\PuxToKdbx\Kdbx\Model\EntryBinary;
use Dionysopoulos\PuxToKdbx\Kdbx\Model\Group;
use Dionysopoulos\PuxToKdbx\Kdbx\Xml\KdbxXmlWriter;
use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(KdbxXmlWriter::class)]
final class KdbxXmlWriterTest extends TestCase
{
	private const SALSA20_NONCE = "\xE8\x30\x09\x4B\x97\x20\x5D\x2A";

	/**
	 * A deterministic stream key used across all tests.
	 */
	private const STREAM_KEY = 'test-random-stream-key-32-bytes!';

	public function testGenerateBasicStructure(): void
	{
		$db = new Database('TestDB');

		$entry           = new Entry();
		$entry->title    = 'My Login';
		$entry->username = 'alice';
		$entry->password = 's3cret';
		$entry->url      = 'https://example.com';
		$entry->notes    = 'Some notes here';

		$db->rootGroup->entries[] = $entry;

		$writer = new KdbxXmlWriter();
		$xml    = $writer->generate($db, self::STREAM_KEY);

		$doc = new DOMDocument();
		$doc->loadXML($xml);
		$xpath = new DOMXPath($doc);

		// Top-level structure
		self::assertSame(1, $xpath->query('/KeePassFile')->length, 'Root element must be KeePassFile');
		self::assertSame(1, $xpath->query('/KeePassFile/Meta')->length, 'Meta element must exist');
		self::assertSame(1, $xpath->query('/KeePassFile/Root')->length, 'Root element must exist');

		// Meta fields
		self::assertSame('1pux2kdbx', $xpath->query('/KeePassFile/Meta/Generator')->item(0)->textContent);
		self::assertSame('TestDB', $xpath->query('/KeePassFile/Meta/DatabaseName')->item(0)->textContent);

		// MemoryProtection
		self::assertSame('True', $xpath->query('//MemoryProtection/ProtectPassword')->item(0)->textContent);
		self::assertSame('False', $xpath->query('//MemoryProtection/ProtectTitle')->item(0)->textContent);

		// Root group
		$rootGroup = $xpath->query('/KeePassFile/Root/Group');
		self::assertSame(1, $rootGroup->length, 'Root group must exist');
		self::assertSame('TestDB', $xpath->query('/KeePassFile/Root/Group/Name')->item(0)->textContent);

		// Entry
		$entries = $xpath->query('/KeePassFile/Root/Group/Entry');
		self::assertSame(1, $entries->length, 'One entry must exist');

		// Entry fields – check Title, UserName, URL, Notes (non-protected)
		$stringNodes = $xpath->query('/KeePassFile/Root/Group/Entry/String');
		$fields      = [];

		foreach ($stringNodes as $stringNode)
		{
			$key          = $xpath->query('Key', $stringNode)->item(0)->textContent;
			$valueNode    = $xpath->query('Value', $stringNode)->item(0);
			$fields[$key] = [
				'value'     => $valueNode->textContent,
				'protected' => $valueNode->getAttribute('Protected') === 'True',
			];
		}

		self::assertSame('My Login', $fields['Title']['value']);
		self::assertFalse($fields['Title']['protected']);
		self::assertSame('alice', $fields['UserName']['value']);
		self::assertSame('https://example.com', $fields['URL']['value']);
		self::assertSame('Some notes here', $fields['Notes']['value']);
		self::assertTrue($fields['Password']['protected'], 'Password must be protected');

		// Times elements
		self::assertSame(1, $xpath->query('/KeePassFile/Root/Group/Times')->length);
		self::assertSame(1, $xpath->query('/KeePassFile/Root/Group/Entry/Times')->length);

		// DeletedObjects
		self::assertSame(1, $xpath->query('/KeePassFile/Root/DeletedObjects')->length);

		// AutoType
		self::assertSame(1, $xpath->query('/KeePassFile/Root/Group/Entry/AutoType')->length);
		self::assertSame('True', $xpath->query('/KeePassFile/Root/Group/Entry/AutoType/Enabled')->item(0)->textContent);
	}

	public function testProtectedPasswordIsEncrypted(): void
	{
		$db = new Database('TestDB');

		$entry                    = new Entry();
		$entry->password          = 'MySecretPassword123!';
		$db->rootGroup->entries[] = $entry;

		$writer = new KdbxXmlWriter();
		$xml    = $writer->generate($db, self::STREAM_KEY);

		$doc = new DOMDocument();
		$doc->loadXML($xml);
		$xpath = new DOMXPath($doc);

		// Find the Password Value node
		$passwordValueNode = null;

		foreach ($xpath->query('//Entry/String') as $stringNode)
		{
			$key = $xpath->query('Key', $stringNode)->item(0)->textContent;

			if ($key === 'Password')
			{
				$passwordValueNode = $xpath->query('Value', $stringNode)->item(0);

				break;
			}
		}

		self::assertNotNull($passwordValueNode, 'Password Value node must exist');
		self::assertSame('True', $passwordValueNode->getAttribute('Protected'));

		// The content must NOT be the plaintext password
		$encodedContent = $passwordValueNode->textContent;
		self::assertNotSame('MySecretPassword123!', $encodedContent, 'Password must not be stored as plaintext');

		// Must be valid base64
		$decoded = base64_decode($encodedContent, true);
		self::assertNotFalse($decoded, 'Protected value must be valid base64');

		// Decrypt with Salsa20 using the same key derivation
		$salsaKey  = hash('sha256', self::STREAM_KEY, true);
		$salsa     = new Salsa20($salsaKey, self::SALSA20_NONCE);
		$decrypted = $salsa->encrypt($decoded);

		self::assertSame('MySecretPassword123!', $decrypted, 'Decrypted password must match original');
	}

	public function testCustomFields(): void
	{
		$db = new Database('TestDB');

		$entry                    = new Entry();
		$entry->title             = 'With Custom Fields';
		$entry->customFields      = [
			'SecurityQuestion' => ['value' => 'What is your pet?', 'protected' => false],
			'SecurityAnswer'   => ['value' => 'Fluffy', 'protected' => true],
			'TOTP Seed'        => ['value' => 'JBSWY3DPEHPK3PXP', 'protected' => true],
		];
		$db->rootGroup->entries[] = $entry;

		$writer = new KdbxXmlWriter();
		$xml    = $writer->generate($db, self::STREAM_KEY);

		$doc = new DOMDocument();
		$doc->loadXML($xml);
		$xpath = new DOMXPath($doc);

		// Collect all String elements from the entry
		$fields = [];

		foreach ($xpath->query('//Entry/String') as $stringNode)
		{
			$key          = $xpath->query('Key', $stringNode)->item(0)->textContent;
			$valueNode    = $xpath->query('Value', $stringNode)->item(0);
			$fields[$key] = [
				'value'     => $valueNode->textContent,
				'protected' => $valueNode->getAttribute('Protected') === 'True',
			];
		}

		// Standard fields must be present
		self::assertArrayHasKey('Title', $fields);
		self::assertArrayHasKey('Password', $fields);

		// Custom fields must be present
		self::assertArrayHasKey('SecurityQuestion', $fields);
		self::assertFalse($fields['SecurityQuestion']['protected']);
		self::assertSame('What is your pet?', $fields['SecurityQuestion']['value']);

		self::assertArrayHasKey('SecurityAnswer', $fields);
		self::assertTrue($fields['SecurityAnswer']['protected']);

		self::assertArrayHasKey('TOTP Seed', $fields);
		self::assertTrue($fields['TOTP Seed']['protected']);
	}

	public function testBinaries(): void
	{
		$db = new Database('TestDB');

		$binaryContent  = random_bytes(256);
		$db->binaries[] = $binaryContent;

		$entry                    = new Entry();
		$entry->title             = 'Entry with attachment';
		$entry->binaries[]        = new EntryBinary('document.pdf', 0);
		$db->rootGroup->entries[] = $entry;

		$writer = new KdbxXmlWriter();
		$xml    = $writer->generate($db, self::STREAM_KEY);

		$doc = new DOMDocument();
		$doc->loadXML($xml);
		$xpath = new DOMXPath($doc);

		// Meta/Binaries section
		$metaBinaries = $xpath->query('/KeePassFile/Meta/Binaries/Binary');
		self::assertSame(1, $metaBinaries->length, 'One binary must exist in Meta/Binaries');

		$binaryEl = $metaBinaries->item(0);
		self::assertSame('0', $binaryEl->getAttribute('ID'));
		self::assertSame('True', $binaryEl->getAttribute('Compressed'));

		// Verify content: base64 -> gzuncompress should yield original data
		$storedData = gzuncompress(base64_decode($binaryEl->textContent));
		self::assertSame($binaryContent, $storedData, 'Binary content must survive compression round-trip');

		// Entry binary reference
		$entryBinaries = $xpath->query('//Entry/Binary');
		self::assertSame(1, $entryBinaries->length);

		$entryBinaryEl = $entryBinaries->item(0);
		$keyEl         = $xpath->query('Key', $entryBinaryEl)->item(0);
		$valueEl       = $xpath->query('Value', $entryBinaryEl)->item(0);

		self::assertSame('document.pdf', $keyEl->textContent);
		self::assertSame('0', $valueEl->getAttribute('Ref'));
	}

	public function testMultipleGroupsAndEntries(): void
	{
		$db = new Database('VaultDB');

		// Create sub-groups
		$group1          = new Group('Email');
		$entry1a         = new Entry();
		$entry1a->title  = 'Gmail';
		$entry1b         = new Entry();
		$entry1b->title  = 'Outlook';
		$group1->entries = [$entry1a, $entry1b];

		$group2          = new Group('Social');
		$entry2a         = new Entry();
		$entry2a->title  = 'Twitter';
		$group2->entries = [$entry2a];

		// Nested group
		$group2sub          = new Group('Archived');
		$entry2s            = new Entry();
		$entry2s->title     = 'MySpace';
		$group2sub->entries = [$entry2s];
		$group2->groups     = [$group2sub];

		$db->rootGroup->groups = [$group1, $group2];

		$writer = new KdbxXmlWriter();
		$xml    = $writer->generate($db, self::STREAM_KEY);

		$doc = new DOMDocument();
		$doc->loadXML($xml);
		$xpath = new DOMXPath($doc);

		// Root group
		$rootGroups = $xpath->query('/KeePassFile/Root/Group');
		self::assertSame(1, $rootGroups->length);

		// Two child groups of root
		$childGroups = $xpath->query('/KeePassFile/Root/Group/Group');
		self::assertSame(2, $childGroups->length);

		// Find group names
		$groupNames = [];

		foreach ($childGroups as $g)
		{
			$groupNames[] = $xpath->query('Name', $g)->item(0)->textContent;
		}

		self::assertContains('Email', $groupNames);
		self::assertContains('Social', $groupNames);

		// Email group has 2 entries
		$emailEntries = $xpath->query("/KeePassFile/Root/Group/Group[Name='Email']/Entry");
		self::assertSame(2, $emailEntries->length);

		// Social group has 1 entry and 1 sub-group
		$socialEntries = $xpath->query("/KeePassFile/Root/Group/Group[Name='Social']/Entry");
		self::assertSame(1, $socialEntries->length);

		$socialSubGroups = $xpath->query("/KeePassFile/Root/Group/Group[Name='Social']/Group");
		self::assertSame(1, $socialSubGroups->length);

		$archivedName = $xpath->query("/KeePassFile/Root/Group/Group[Name='Social']/Group/Name")->item(0)->textContent;
		self::assertSame('Archived', $archivedName);

		// Archived sub-group has 1 entry
		$archivedEntries = $xpath->query("/KeePassFile/Root/Group/Group[Name='Social']/Group/Entry");
		self::assertSame(1, $archivedEntries->length);

		// Total entries = 4
		$allEntries = $xpath->query('//Entry');
		self::assertSame(4, $allEntries->length);
	}

	public function testSalsa20StreamOrder(): void
	{
		$db = new Database('StreamOrderDB');

		$entry1           = new Entry();
		$entry1->title    = 'First';
		$entry1->password = 'password-alpha';

		$entry2           = new Entry();
		$entry2->title    = 'Second';
		$entry2->password = 'password-beta';

		$db->rootGroup->entries = [$entry1, $entry2];

		$writer = new KdbxXmlWriter();
		$xml    = $writer->generate($db, self::STREAM_KEY);

		$doc = new DOMDocument();
		$doc->loadXML($xml);
		$xpath = new DOMXPath($doc);

		// Collect all protected values in document order
		$protectedNodes = $xpath->query("//Value[@Protected='True']");
		self::assertGreaterThanOrEqual(2, $protectedNodes->length, 'At least 2 protected values expected');

		$encryptedValues = [];

		foreach ($protectedNodes as $node)
		{
			$encryptedValues[] = base64_decode($node->textContent, true);
		}

		// Decrypt with a fresh Salsa20 instance, consuming keystream in order
		$salsaKey = hash('sha256', self::STREAM_KEY, true);
		$salsa    = new Salsa20($salsaKey, self::SALSA20_NONCE);

		$decrypted = [];

		foreach ($encryptedValues as $ciphertext)
		{
			$decrypted[] = $salsa->encrypt($ciphertext);
		}

		// The two passwords must decrypt to the correct values, in order
		self::assertSame('password-alpha', $decrypted[0], 'First protected value must decrypt to first password');
		self::assertSame('password-beta', $decrypted[1], 'Second protected value must decrypt to second password');
	}
}
