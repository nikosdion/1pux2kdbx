<?php
/*
 * @package   1pux2kdbx
 * @copyright Copyright (c) 2026 Nicholas K. Dionysopoulos
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GNU General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Dionysopoulos\PuxToKdbx\OnePux\Model;

final class Vault
{
	public string $uuid = '';

	public string $name = '';

	/** @var Item[] */
	public array $items = [];

	public static function fromArray(array $data): self
	{
		$vault = new self();

		$attrs       = $data['attrs'] ?? [];
		$vault->uuid = (string) ($attrs['uuid'] ?? '');
		$vault->name = (string) ($attrs['name'] ?? '');

		$vault->items = array_map(
			static fn(array $itemData): Item => Item::fromArray($itemData),
			$data['items'] ?? [],
		);

		return $vault;
	}
}
