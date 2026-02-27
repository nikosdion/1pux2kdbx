<?php
/*
 * @package   1pux2kdbx
 * @copyright Copyright (c) 2026 Nicholas K. Dionysopoulos
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GNU General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Dionysopoulos\PuxToKdbx\Kdbx\Xml;

use DateTimeImmutable;
use DateTimeZone;
use Dionysopoulos\PuxToKdbx\Kdbx\Crypto\Salsa20;
use Dionysopoulos\PuxToKdbx\Kdbx\Model\Database;
use Dionysopoulos\PuxToKdbx\Kdbx\Model\Entry;
use Dionysopoulos\PuxToKdbx\Kdbx\Model\Group;
use Dionysopoulos\PuxToKdbx\Kdbx\Model\TimeInfo;
use DOMDocument;
use DOMElement;
use DOMXPath;

final class KdbxXmlWriter
{
	/**
	 * KeePass fixed nonce for Salsa20 inner stream cipher.
	 */
	private const SALSA20_NONCE = "\xE8\x30\x09\x4B\x97\x20\x5D\x2A";

	/**
	 * Generate the KDBX XML payload for the given database.
	 *
	 * Pass 1: Build the complete DOM tree with plaintext values.
	 * Pass 2: Walk all Protected="True" value nodes in document order,
	 *          encrypt each with Salsa20 and base64-encode the result.
	 *
	 * @param   Database  $database         The database model to serialise
	 * @param   string    $randomStreamKey  Raw key bytes (will be SHA-256 hashed for Salsa20)
	 *
	 * @return string UTF-8 XML document
	 */
	public function generate(Database $database, string $randomStreamKey): string
	{
		$doc               = new DOMDocument('1.0', 'utf-8');
		$doc->formatOutput = true;

		// --- Pass 1: build DOM tree ---
		$root = $doc->createElement('KeePassFile');
		$doc->appendChild($root);

		$this->buildMeta($doc, $root, $database);
		$this->buildRoot($doc, $root, $database);

		// --- Pass 2: encrypt all protected values ---
		$this->encryptProtectedValues($doc, $randomStreamKey);

		return $doc->saveXML();
	}

	// ------------------------------------------------------------------
	//  Pass 1 helpers – Meta
	// ------------------------------------------------------------------

	private function buildMeta(DOMDocument $doc, DOMElement $parent, Database $database): void
	{
		$meta = $doc->createElement('Meta');
		$parent->appendChild($meta);

		$now = $this->nowIso8601();

		$meta->appendChild($this->createTextElement($doc, 'Generator', '1pux2kdbx'));
		$meta->appendChild($this->createTextElement($doc, 'DatabaseName', $this->sanitizeString($database->name)));
		$meta->appendChild($this->createTextElement($doc, 'DatabaseNameChanged', $now));
		$meta->appendChild($doc->createElement('DefaultUserName'));
		$meta->appendChild($this->createTextElement($doc, 'DefaultUserNameChanged', $now));
		$meta->appendChild($this->createTextElement($doc, 'MaintenanceHistoryDays', '365'));
		$meta->appendChild($doc->createElement('Color'));
		$meta->appendChild($this->createTextElement($doc, 'MasterKeyChanged', $now));
		$meta->appendChild($this->createTextElement($doc, 'MasterKeyChangeRec', '-1'));
		$meta->appendChild($this->createTextElement($doc, 'MasterKeyChangeForce', '-1'));

		// MemoryProtection
		$mp = $doc->createElement('MemoryProtection');
		$meta->appendChild($mp);
		$mp->appendChild($this->createTextElement($doc, 'ProtectTitle', 'False'));
		$mp->appendChild($this->createTextElement($doc, 'ProtectUserName', 'False'));
		$mp->appendChild($this->createTextElement($doc, 'ProtectPassword', 'True'));
		$mp->appendChild($this->createTextElement($doc, 'ProtectURL', 'False'));
		$mp->appendChild($this->createTextElement($doc, 'ProtectNotes', 'False'));

		$meta->appendChild($this->createTextElement($doc, 'RecycleBinEnabled', 'True'));
		$meta->appendChild($this->createTextElement($doc, 'RecycleBinUUID', 'AAAAAAAAAAAAAAAAAAAAAA=='));
		$meta->appendChild($this->createTextElement($doc, 'RecycleBinChanged', $now));
		$meta->appendChild($this->createTextElement($doc, 'HistoryMaxItems', '10'));
		$meta->appendChild($this->createTextElement($doc, 'HistoryMaxSize', '6291456'));

		// Binaries
		$binaries = $doc->createElement('Binaries');
		$meta->appendChild($binaries);

		foreach ($database->binaries as $id => $binaryData)
		{
			$compressed = gzcompress($binaryData);
			$encoded    = base64_encode($compressed);

			$binaryEl = $this->createTextElement($doc, 'Binary', $encoded);
			$binaryEl->setAttribute('ID', (string) $id);
			$binaryEl->setAttribute('Compressed', 'True');
			$binaries->appendChild($binaryEl);
		}
	}

	// ------------------------------------------------------------------
	//  Pass 1 helpers – Root
	// ------------------------------------------------------------------

	private function buildRoot(DOMDocument $doc, DOMElement $parent, Database $database): void
	{
		$rootEl = $doc->createElement('Root');
		$parent->appendChild($rootEl);

		$this->addGroup($doc, $rootEl, $database->rootGroup);

		$rootEl->appendChild($doc->createElement('DeletedObjects'));
	}

	private function addGroup(DOMDocument $doc, DOMElement $parent, Group $group): void
	{
		$groupEl = $doc->createElement('Group');
		$parent->appendChild($groupEl);

		$groupEl->appendChild($this->createTextElement($doc, 'UUID', base64_encode($group->uuid)));
		$groupEl->appendChild($this->createTextElement($doc, 'Name', $this->sanitizeString($group->name)));
		$groupEl->appendChild($this->createTextElement($doc, 'IconID', (string) $group->iconId));

		$this->addTimes($doc, $groupEl, $group->times);

		$groupEl->appendChild($this->createTextElement($doc, 'IsExpanded', 'True'));
		$groupEl->appendChild($doc->createElement('DefaultAutoTypeSequence'));
		$groupEl->appendChild($this->createTextElement($doc, 'EnableAutoType', 'null'));
		$groupEl->appendChild($this->createTextElement($doc, 'EnableSearching', 'null'));
		$groupEl->appendChild($this->createTextElement($doc, 'LastTopVisibleEntry', 'AAAAAAAAAAAAAAAAAAAAAA=='));

		foreach ($group->entries as $entry)
		{
			$this->addEntry($doc, $groupEl, $entry);
		}

		foreach ($group->groups as $subGroup)
		{
			$this->addGroup($doc, $groupEl, $subGroup);
		}
	}

	private function addEntry(DOMDocument $doc, DOMElement $parent, Entry $entry): void
	{
		$entryEl = $doc->createElement('Entry');
		$parent->appendChild($entryEl);

		$entryEl->appendChild($this->createTextElement($doc, 'UUID', base64_encode($entry->uuid)));
		$entryEl->appendChild($this->createTextElement($doc, 'IconID', (string) $entry->iconId));
		$entryEl->appendChild($doc->createElement('ForegroundColor'));
		$entryEl->appendChild($doc->createElement('BackgroundColor'));
		$entryEl->appendChild($doc->createElement('OverrideURL'));
		$entryEl->appendChild($this->createTextElement($doc, 'Tags', $this->sanitizeString($entry->tags)));

		$this->addTimes($doc, $entryEl, $entry->times);

		// Standard String fields
		$this->addStringField($doc, $entryEl, 'Title', $entry->title, false);
		$this->addStringField($doc, $entryEl, 'UserName', $entry->username, false);
		$this->addStringField($doc, $entryEl, 'Password', $entry->password, true);
		$this->addStringField($doc, $entryEl, 'URL', $entry->url, false);
		$this->addStringField($doc, $entryEl, 'Notes', $entry->notes, false);

		// Custom fields
		foreach ($entry->customFields as $fieldName => $fieldDef)
		{
			$this->addStringField($doc, $entryEl, $fieldName, $fieldDef['value'], $fieldDef['protected']);
		}

		// Binary references
		foreach ($entry->binaries as $binary)
		{
			$binEl = $doc->createElement('Binary');
			$entryEl->appendChild($binEl);

			$binEl->appendChild($this->createTextElement($doc, 'Key', $this->sanitizeString($binary->key)));

			$valueEl = $doc->createElement('Value');
			$valueEl->setAttribute('Ref', (string) $binary->id);
			$binEl->appendChild($valueEl);
		}

		// AutoType
		$autoType = $doc->createElement('AutoType');
		$entryEl->appendChild($autoType);
		$autoType->appendChild($this->createTextElement($doc, 'Enabled', 'True'));
		$autoType->appendChild($this->createTextElement($doc, 'DataTransferObfuscation', '0'));
	}

	private function addStringField(DOMDocument $doc, DOMElement $parent, string $key, string $value, bool $protected
	): void
	{
		$stringEl = $doc->createElement('String');
		$parent->appendChild($stringEl);

		$stringEl->appendChild($this->createTextElement($doc, 'Key', $key));

		$valueEl = $doc->createElement('Value');
		if ($value !== '')
		{
			$valueEl->appendChild($doc->createTextNode($this->sanitizeString($value)));
		}

		if ($protected)
		{
			$valueEl->setAttribute('Protected', 'True');
		}

		$stringEl->appendChild($valueEl);
	}

	private function addTimes(DOMDocument $doc, DOMElement $parent, ?TimeInfo $times): void
	{
		$timesEl = $doc->createElement('Times');
		$parent->appendChild($timesEl);

		if ($times !== null)
		{
			$creation     = $this->formatDateTime($times->creationTime);
			$modification = $this->formatDateTime($times->lastModificationTime);
			$access       = $this->formatDateTime($times->lastAccessTime);
			$expiry       = $times->expiryTime !== null
				? $this->formatDateTime($times->expiryTime)
				: $this->nowIso8601();
			$expires      = $times->expires ? 'True' : 'False';
		}
		else
		{
			$now          = $this->nowIso8601();
			$creation     = $now;
			$modification = $now;
			$access       = $now;
			$expiry       = $now;
			$expires      = 'False';
		}

		$timesEl->appendChild($this->createTextElement($doc, 'CreationTime', $creation));
		$timesEl->appendChild($this->createTextElement($doc, 'LastModificationTime', $modification));
		$timesEl->appendChild($this->createTextElement($doc, 'LastAccessTime', $access));
		$timesEl->appendChild($this->createTextElement($doc, 'ExpiryTime', $expiry));
		$timesEl->appendChild($this->createTextElement($doc, 'Expires', $expires));
		$timesEl->appendChild($this->createTextElement($doc, 'UsageCount', '0'));
		$timesEl->appendChild($this->createTextElement($doc, 'LocationChanged', $creation));
	}

	// ------------------------------------------------------------------
	//  Pass 2 – encrypt protected values
	// ------------------------------------------------------------------

	private function encryptProtectedValues(DOMDocument $doc, string $randomStreamKey): void
	{
		$key   = hash('sha256', $randomStreamKey, true);
		$salsa = new Salsa20($key, self::SALSA20_NONCE);

		$xpath = new DOMXPath($doc);
		$nodes = $xpath->query("//Value[@Protected='True']");

		foreach ($nodes as $node)
		{
			/** @var DOMElement $node */
			$plaintext = $node->textContent;
			$encrypted = $salsa->encrypt($plaintext);
			$encoded   = base64_encode($encrypted);

			// Replace text content
			while ($node->firstChild)
			{
				$node->removeChild($node->firstChild);
			}

			$node->appendChild($doc->createTextNode($encoded));
		}
	}

	// ------------------------------------------------------------------
	//  Utility helpers
	// ------------------------------------------------------------------

	private function createTextElement(DOMDocument $doc, string $name, string $value): DOMElement
	{
		$element = $doc->createElement($name);
		$element->appendChild($doc->createTextNode($value));

		return $element;
	}

	private function sanitizeString(string $value): string
	{
		// Strip null bytes
		$value = str_replace("\0", '', $value);

		// Ensure valid UTF-8; replace invalid sequences with the Unicode replacement character
		if (!mb_check_encoding($value, 'UTF-8'))
		{
			$value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
		}

		return $value;
	}

	private function nowIso8601(): string
	{
		return gmdate('Y-m-d\TH:i:s\Z');
	}

	private function formatDateTime(DateTimeImmutable $dt): string
	{
		return $dt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
	}
}
