<?php
/*
 * @package   1pux2kdbx
 * @copyright Copyright (c) 2026 Nicholas K. Dionysopoulos
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GNU General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Dionysopoulos\PuxToKdbx\OnePux\Model;

final class Account
{
	public string $name = '';

	public string $email = '';

	public string $uuid = '';

	/** @var Vault[] */
	public array $vaults = [];

	public static function fromArray(array $data): self
	{
		$account = new self();

		$attrs          = $data['attrs'] ?? [];
		$account->name  = (string) ($attrs['name'] ?? '');
		$account->email = (string) ($attrs['email'] ?? '');
		$account->uuid  = (string) ($attrs['uuid'] ?? '');

		$account->vaults = array_map(
			static fn(array $vaultData): Vault => Vault::fromArray($vaultData),
			$data['vaults'] ?? [],
		);

		return $account;
	}
}
