<?php
/*
 * @package   1pux2kdbx
 * @copyright Copyright (c) 2026 Nicholas K. Dionysopoulos
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GNU General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Dionysopoulos\PuxToKdbx\Kdbx\Model;

final class Group
{
	public string $uuid;

	public string $name;

	/** @var Entry[] */
	public array $entries = [];

	/** @var Group[] */
	public array $groups = [];

	public ?TimeInfo $times = null;

	public int $iconId = 48;

	public function __construct(string $name, ?string $uuid = null)
	{
		$this->name = $name;
		$this->uuid = $uuid ?? random_bytes(16);
	}
}
