<?php
/*
 * @package   1pux2kdbx
 * @copyright Copyright (c) 2026 Nicholas K. Dionysopoulos
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GNU General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Dionysopoulos\PuxToKdbx\OnePux\Model;

final class Export
{
	/** @var Account[] */
	public array $accounts = [];

	public static function fromArray(array $data): self
	{
		$export = new self();

		$export->accounts = array_map(
			static fn(array $accountData): Account => Account::fromArray($accountData),
			$data['accounts'] ?? [],
		);

		return $export;
	}
}
