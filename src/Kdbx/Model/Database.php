<?php
/*
 * @package   1pux2kdbx
 * @copyright Copyright (c) 2026 Nicholas K. Dionysopoulos
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GNU General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Dionysopoulos\PuxToKdbx\Kdbx\Model;

final class Database
{
	public readonly string $name;

	public readonly Group $rootGroup;

	/** @var string[] */
	public array $binaries = [];

	public function __construct(string $name)
	{
		$this->name      = $name;
		$this->rootGroup = new Group($name);
	}
}
