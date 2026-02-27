<?php
/*
 * @package   1pux2kdbx
 * @copyright Copyright (c) 2026 Nicholas K. Dionysopoulos
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GNU General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Dionysopoulos\PuxToKdbx\Converter;

use Dionysopoulos\PuxToKdbx\Kdbx\Model\Database;
use Dionysopoulos\PuxToKdbx\Kdbx\Model\Entry;
use Dionysopoulos\PuxToKdbx\Kdbx\Model\TimeInfo;
use Dionysopoulos\PuxToKdbx\OnePux\Model\Item;
use Dionysopoulos\PuxToKdbx\OnePux\Model\Section;
use Dionysopoulos\PuxToKdbx\OnePux\Model\SectionField;

final class ItemMapper
{
	// -- Category UUID constants --

	private const CATEGORY_LOGIN = '001';

	private const CATEGORY_CREDIT_CARD = '002';

	private const CATEGORY_SECURE_NOTE = '003';

	private const CATEGORY_IDENTITY = '004';

	private const CATEGORY_PASSWORD = '005';

	private const CATEGORY_DOCUMENT = '006';

	/** @var array<string, string> */
	private const CATEGORY_NAMES = [
		'001' => 'Login',
		'002' => 'Credit Card',
		'003' => 'Secure Note',
		'004' => 'Identity',
		'005' => 'Password',
		'006' => 'Document',
		'100' => 'Software License',
		'101' => 'Bank Account',
		'102' => 'Database',
		'103' => 'Driver License',
		'104' => 'Outdoor License',
		'105' => 'Membership',
		'106' => 'Passport',
		'107' => 'Rewards Program',
		'108' => 'Social Security Number',
		'109' => 'Wireless Router',
		'110' => 'Server',
		'111' => 'Email Account',
		'112' => 'API Credential',
		'113' => 'Medical Record',
	];

	/** @var string[] */
	private array $warnings = [];

	public function __construct(
		private readonly ?AttachmentMapper $attachmentMapper = null,
	) {}

	/**
	 * Map a 1PUX Item to a KDBX Entry.
	 */
	public function mapItem(Item $item, Database $database): Entry
	{
		$entry = new Entry();

		// Basic fields
		$entry->title = $item->overview->title;
		$entry->url   = $item->overview->url;
		$entry->notes = $item->details->notesPlain;
		$entry->tags  = implode(';', $item->overview->tags);
		$entry->times = TimeInfo::fromTimestamps($item->createdAt, $item->updatedAt);

		// Category-specific handling
		match ($item->categoryUuid)
		{
			self::CATEGORY_LOGIN => $this->mapLoginItem($item, $entry),
			self::CATEGORY_PASSWORD => $this->mapPasswordItem($item, $entry),
			default => $this->mapGenericItem($item, $entry),
		};

		// Additional URLs (common for all)
		$this->mapAdditionalUrls($item, $entry);

		// Section fields (common for all)
		$this->mapSectionFields($item, $entry);

		// Attachment (common for all)
		$this->mapDocumentAttachment($item, $entry, $database);

		return $entry;
	}

	/**
	 * @return string[]
	 */
	public function getWarnings(): array
	{
		return $this->warnings;
	}

	/**
	 * Map login-specific fields: extract username and password from loginFields.
	 */
	private function mapLoginItem(Item $item, Entry $entry): void
	{
		foreach ($item->details->loginFields as $index => $field)
		{
			if ($field->designation === 'username')
			{
				$entry->username = $field->value;
			}
			elseif ($field->designation === 'password')
			{
				$entry->password = $field->value;
			}
			elseif ($field->value !== '')
			{
				$key                       = $field->name !== '' ? $field->name : $field->fieldType . '_' . $index;
				$protected                 = $field->fieldType === 'P';
				$entry->customFields[$key] = ['value' => $field->value, 'protected' => $protected];
			}
		}
	}

	/**
	 * Map password-specific fields: password from details.password or loginFields.
	 */
	private function mapPasswordItem(Item $item, Entry $entry): void
	{
		if ($item->details->password !== '')
		{
			$entry->password = $item->details->password;
		}

		// Fallback to loginFields
		foreach ($item->details->loginFields as $index => $field)
		{
			if ($field->designation === 'password' && $entry->password === '')
			{
				$entry->password = $field->value;
			}
			elseif ($field->designation === 'username')
			{
				$entry->username = $field->value;
			}
			elseif ($field->designation === '' && $field->value !== '')
			{
				$key                       = $field->name !== '' ? $field->name : $field->fieldType . '_' . $index;
				$protected                 = $field->fieldType === 'P';
				$entry->customFields[$key] = ['value' => $field->value, 'protected' => $protected];
			}
		}
	}

	/**
	 * Map generic items: store category name as custom field.
	 */
	private function mapGenericItem(Item $item, Entry $entry): void
	{
		$categoryName                              = self::CATEGORY_NAMES[$item->categoryUuid] ?? 'Unknown';
		$entry->customFields['1Password Category'] = ['value' => $categoryName, 'protected' => false];
	}

	/**
	 * Map additional URLs beyond the primary URL as KP2A_URL_N custom fields.
	 */
	private function mapAdditionalUrls(Item $item, Entry $entry): void
	{
		$urlIndex = 1;

		foreach ($item->overview->urls as $urlEntry)
		{
			$url = $urlEntry['url'] ?? '';

			if ($url === '' || $url === $item->overview->url)
			{
				continue;
			}

			$entry->customFields['KP2A_URL_' . $urlIndex] = ['value' => $url, 'protected' => false];
			$urlIndex++;
		}
	}

	/**
	 * Map all section fields to KDBX custom fields.
	 */
	private function mapSectionFields(Item $item, Entry $entry): void
	{
		foreach ($item->details->sections as $section)
		{
			foreach ($section->fields as $field)
			{
				$this->mapSingleSectionField($section, $field, $entry);
			}
		}
	}

	/**
	 * Map a single section field to one or more KDBX custom fields.
	 */
	private function mapSingleSectionField(Section $section, SectionField $field, Entry $entry): void
	{
		// Determine the custom field key
		$key = $this->getSectionFieldKey($section, $field);

		// Handle TOTP fields specially
		if ($field->valueType === 'totp')
		{
			$totpValue = (string) $field->value;

			if ($totpValue !== '')
			{
				$totpFields          = TotpMapper::mapTotp($totpValue);
				$entry->customFields = array_merge($entry->customFields, $totpFields);
			}

			return;
		}

		// Map the value
		$value = FieldMapper::mapFieldValue($field);

		// Skip fields with empty value and empty title
		if ($value === '' && $field->title === '')
		{
			return;
		}

		$entry->customFields[$key] = ['value' => $value, 'protected' => $field->guarded];

		// Add extra fields for complex types
		$extraFields = FieldMapper::getExtraFields($field);

		if ($extraFields !== [])
		{
			$entry->customFields = array_merge($entry->customFields, $extraFields);
		}
	}

	/**
	 * Determine the custom field key for a section field.
	 */
	private function getSectionFieldKey(Section $section, SectionField $field): string
	{
		if ($field->title !== '')
		{
			return $field->title;
		}

		if ($section->title !== '')
		{
			return $section->title . '_' . $field->id;
		}

		return 'field_' . $field->id;
	}

	/**
	 * Map a document attachment if present.
	 */
	private function mapDocumentAttachment(Item $item, Entry $entry, Database $database): void
	{
		if ($item->details->documentAttributes === null)
		{
			return;
		}

		if ($this->attachmentMapper === null)
		{
			return;
		}

		$binary = $this->attachmentMapper->mapAttachment($item->details->documentAttributes, $database);

		if ($binary !== null)
		{
			$entry->binaries[] = $binary;
		}
	}
}
