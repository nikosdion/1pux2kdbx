<?php
/*
 * @package   1pux2kdbx
 * @copyright Copyright (c) 2026 Nicholas K. Dionysopoulos
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GNU General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Dionysopoulos\PuxToKdbx\Converter;

use Dionysopoulos\PuxToKdbx\OnePux\Model\SectionField;

final class FieldMapper
{
	/**
	 * Map a polymorphic 1PUX section field value to a plain string for KDBX.
	 */
	public static function mapFieldValue(SectionField $field): string
	{
		return match ($field->valueType)
		{
			'string', 'url', 'menu', 'gender', 'creditCardType', 'creditCardNumber', 'reference'
			=> (string) $field->value,

			'concealed' => (string) $field->value,

			'date' => is_int($field->value)
				? date('Y-m-d', $field->value)
				: (string) $field->value,

			'monthYear' => is_int($field->value)
				? sprintf('%02d/%04d', $field->value % 100, intdiv($field->value, 100))
				: (string) $field->value,

			'email' => is_array($field->value) && array_key_exists('email_address', $field->value)
				? (string) $field->value['email_address']
				: self::stringify($field->value),

			'phone' => self::stringify($field->value),

			'address' => self::formatAddress($field->value),

			'totp' => (string) $field->value,

			'sshKey' => is_array($field->value) && array_key_exists('privateKey', $field->value)
				? (string) $field->value['privateKey']
				: self::stringify($field->value),

			default => self::stringify($field->value),
		};
	}

	/**
	 * Return additional custom fields for complex value types.
	 *
	 * @return array<string, array{value: string, protected: bool}>
	 */
	public static function getExtraFields(SectionField $field): array
	{
		return match ($field->valueType)
		{
			'email' => self::getEmailExtraFields($field),
			'sshKey' => self::getSshKeyExtraFields($field),
			default => [],
		};
	}

	/**
	 * Safely convert any value to a string without triggering array-to-string warnings.
	 */
	private static function stringify(mixed $value): string
	{
		if ($value === null)
		{
			return '';
		}

		if (is_array($value))
		{
			return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		}

		return (string) $value;
	}

	/**
	 * Format an address array as a multi-line string.
	 */
	private static function formatAddress(mixed $value): string
	{
		if (!is_array($value))
		{
			return (string) $value;
		}

		$parts = [];

		foreach (['street', 'city', 'state', 'zip', 'country'] as $key)
		{
			$part = (string) ($value[$key] ?? '');

			if ($part !== '')
			{
				$parts[] = $part;
			}
		}

		return implode("\n", $parts);
	}

	/**
	 * Extract extra fields from an email value (provider).
	 *
	 * @return array<string, array{value: string, protected: bool}>
	 */
	private static function getEmailExtraFields(SectionField $field): array
	{
		if (!is_array($field->value) || !array_key_exists('provider', $field->value))
		{
			return [];
		}

		$provider = (string) $field->value['provider'];

		if ($provider === '')
		{
			return [];
		}

		$title = $field->title !== '' ? $field->title : 'email';

		return [
			$title . ' (provider)' => ['value' => $provider, 'protected' => false],
		];
	}

	/**
	 * Extract extra fields from an SSH key value (metadata).
	 *
	 * @return array<string, array{value: string, protected: bool}>
	 */
	private static function getSshKeyExtraFields(SectionField $field): array
	{
		if (!is_array($field->value) || !array_key_exists('metadata', $field->value))
		{
			return [];
		}

		$metadata = $field->value['metadata'];

		if (!is_array($metadata))
		{
			return [];
		}

		$title = $field->title !== '' ? $field->title : 'sshKey';
		$extra = [];

		foreach (['publicKey', 'fingerprint', 'keyType'] as $key)
		{
			if (isset($metadata[$key]) && (string) $metadata[$key] !== '')
			{
				$extra[$title . ' (' . $key . ')'] = [
					'value'     => (string) $metadata[$key],
					'protected' => false,
				];
			}
		}

		return $extra;
	}
}
