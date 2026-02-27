<?php
/*
 * @package   1pux2kdbx
 * @copyright Copyright (c) 2026 Nicholas K. Dionysopoulos
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GNU General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Dionysopoulos\PuxToKdbx\Kdbx\Model;

final class Entry
{
	public string $uuid;

	public string $title = '';

	public string $username = '';

	public string $password = '';

	public string $url = '';

	public string $notes = '';

	public string $tags = '';

	/** @var array<string, array{value: string, protected: bool}> */
	public array $customFields = [];

	/** @var EntryBinary[] */
	public array $binaries = [];

	public ?TimeInfo $times = null;

	public int $iconId = 0;

	public function __construct()
	{
		$this->uuid = random_bytes(16);
	}
}
