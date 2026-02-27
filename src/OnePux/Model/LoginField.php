<?php
/*
 * @package   1pux2kdbx
 * @copyright Copyright (c) 2026 Nicholas K. Dionysopoulos
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GNU General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Dionysopoulos\PuxToKdbx\OnePux\Model;

final class LoginField
{
	public string $value = '';

	public string $name = '';

	public string $fieldType = '';

	public string $designation = '';

	public string $id = '';

	public static function fromArray(array $data): self
	{
		$field = new self();

		$field->value       = (string) ($data['value'] ?? '');
		$field->name        = (string) ($data['name'] ?? '');
		$field->fieldType   = (string) ($data['fieldType'] ?? '');
		$field->designation = (string) ($data['designation'] ?? '');
		$field->id          = (string) ($data['id'] ?? '');

		return $field;
	}
}
