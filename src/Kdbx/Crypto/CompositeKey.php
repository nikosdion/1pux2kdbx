<?php
/*
 * @package   1pux2kdbx
 * @copyright Copyright (c) 2026 Nicholas K. Dionysopoulos
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GNU General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Dionysopoulos\PuxToKdbx\Kdbx\Crypto;

/**
 * Composite key derivation from a password (and potentially key files).
 *
 * For KDBX, the composite key is SHA-256 of the concatenation of all
 * individual key component hashes. With password-only, that is
 * SHA-256(SHA-256(password)).
 */
final class CompositeKey
{
	/**
	 * SHA-256 hash of the raw UTF-8 password bytes.
	 */
	private readonly string $passwordHash;

	public function __construct(string $password)
	{
		$this->passwordHash = hash('sha256', $password, true);
	}

	/**
	 * Get the composite key: SHA-256 of the concatenated key component hashes.
	 *
	 * Since we only support password (no key file), this is SHA-256 of the
	 * single password hash.
	 *
	 * @return string 32-byte composite key
	 */
	public function getCompositeKey(): string
	{
		return hash('sha256', $this->passwordHash, true);
	}

	/**
	 * Derive the final master key used for AES-CBC encryption of the database.
	 *
	 * Process: AES-KDF transform the composite key, then
	 * SHA-256(masterSeed . transformedKey).
	 *
	 * @param   string  $masterSeed     32-byte master seed from the header
	 * @param   string  $transformSeed  32-byte transform seed from the header
	 * @param   int     $rounds         Number of KDF rounds
	 *
	 * @return string 32-byte master key
	 */
	public function getMasterKey(string $masterSeed, string $transformSeed, int $rounds): string
	{
		$transformedKey = AesKdf::transform($this->getCompositeKey(), $transformSeed, $rounds);

		return hash('sha256', $masterSeed . $transformedKey, true);
	}
}
