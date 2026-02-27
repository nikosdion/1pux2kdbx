<?php
/*
 * @package   1pux2kdbx
 * @copyright Copyright (c) 2026 Nicholas K. Dionysopoulos
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GNU General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Dionysopoulos\PuxToKdbx\Kdbx\Crypto;

/**
 * AES key derivation function as used by KDBX3.
 *
 * Repeatedly encrypts two 16-byte halves of the composite key hash
 * using AES-256-ECB, then hashes the result with SHA-256.
 */
final class AesKdf
{
	/**
	 * Transform a 32-byte composite key hash using AES-KDF.
	 *
	 * @param   string  $compositeKeyHash  32-byte composite key hash
	 * @param   string  $transformSeed     32-byte AES key used for transformation
	 * @param   int     $rounds            Number of AES encryption rounds
	 *
	 * @return string 32-byte SHA-256 hash of the transformed key
	 */
	public static function transform(string $compositeKeyHash, string $transformSeed, int $rounds): string
	{
		// Split into two 16-byte halves
		$left  = substr($compositeKeyHash, 0, 16);
		$right = substr($compositeKeyHash, 16, 16);

		// Encrypt each half $rounds times with AES-256-ECB
		for ($i = 0; $i < $rounds; $i++)
		{
			$left  = openssl_encrypt(
				$left,
				'aes-256-ecb',
				$transformSeed,
				OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING,
			);
			$right = openssl_encrypt(
				$right,
				'aes-256-ecb',
				$transformSeed,
				OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING,
			);
		}

		// Concatenate and hash
		return hash('sha256', $left . $right, true);
	}
}
