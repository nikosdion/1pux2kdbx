<?php
/*
 * @package   1pux2kdbx
 * @copyright Copyright (c) 2026 Nicholas K. Dionysopoulos
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GNU General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Dionysopoulos\PuxToKdbx\OnePux\Model;

final class SectionField
{
	public string $title = '';

	public string $id = '';

	public mixed $value = null;

	public string $valueType = '';

	public int $indexAtSource = 0;

	public bool $guarded = false;

	public static function fromArray(array $data): self
	{
		$field = new self();

		$field->title         = (string) ($data['title'] ?? '');
		$field->id            = (string) ($data['id'] ?? '');
		$field->indexAtSource = (int) ($data['indexAtSource'] ?? 0);
		$field->guarded       = (bool) ($data['guarded'] ?? false);

		$rawValue = $data['value'] ?? null;

		if (is_array($rawValue) && $rawValue !== [])
		{
			$firstKey         = array_key_first($rawValue);
			$field->valueType = (string) $firstKey;
			$field->value     = $rawValue[$firstKey];

			if ($field->valueType === 'concealed')
			{
				$field->guarded = true;
			}
		}

		return $field;
	}
}
