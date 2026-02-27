<?php
/*
 * @package   1pux2kdbx
 * @copyright Copyright (c) 2026 Nicholas K. Dionysopoulos
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GNU General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Dionysopoulos\PuxToKdbx\OnePux\Model;

final class Section
{
	public string $title = '';

	public string $name = '';

	/** @var SectionField[] */
	public array $fields = [];

	public static function fromArray(array $data): self
	{
		$section = new self();

		$section->title  = (string) ($data['title'] ?? '');
		$section->name   = (string) ($data['name'] ?? '');
		$section->fields = array_map(
			static fn(array $fieldData): SectionField => SectionField::fromArray($fieldData),
			$data['fields'] ?? [],
		);

		return $section;
	}
}
