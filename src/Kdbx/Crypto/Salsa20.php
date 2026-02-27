<?php
/*
 * @package   1pux2kdbx
 * @copyright Copyright (c) 2026 Nicholas K. Dionysopoulos
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GNU General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Dionysopoulos\PuxToKdbx\Kdbx\Crypto;

/**
 * Pure PHP implementation of the Salsa20 stream cipher.
 *
 * Uses 32-bit integer arithmetic with bitwise operations. Generates 64-byte
 * keystream blocks and XORs them with the plaintext/ciphertext.
 */
final class Salsa20
{
	/**
	 * The Salsa20 "expand 32-byte k" constant split into four 32-bit LE words.
	 */
	private const SIGMA = [0x61707865, 0x3320646E, 0x79622D32, 0x6B206574];

	/**
	 * Internal state: 16 uint32 words.
	 *
	 * @var int[]
	 */
	private array $state;

	/**
	 * 64-byte block counter, incremented after each block is generated.
	 */
	private int $counter = 0;

	/**
	 * Buffer holding unused keystream bytes from the current block.
	 */
	private string $keystreamBuffer = '';

	/**
	 * @param   string  $key    32-byte key
	 * @param   string  $nonce  8-byte nonce
	 */
	public function __construct(string $key, string $nonce)
	{
		if (strlen($key) !== 32)
		{
			throw new \InvalidArgumentException('Key must be exactly 32 bytes.');
		}

		if (strlen($nonce) !== 8)
		{
			throw new \InvalidArgumentException('Nonce must be exactly 8 bytes.');
		}

		// Unpack key as 8 little-endian uint32 words
		$k = array_values(unpack('V8', $key));

		// Unpack nonce as 2 little-endian uint32 words
		$n = array_values(unpack('V2', $nonce));

		// Build the initial state matrix (Salsa20 "expand 32-byte k" layout):
		//  0  1  2  3
		//  4  5  6  7
		//  8  9 10 11
		// 12 13 14 15
		$this->state = [
			self::SIGMA[0],
			$k[0],
			$k[1],
			$k[2],
			$k[3],
			self::SIGMA[1],
			$n[0],
			$n[1],
			0,
			0,
			self::SIGMA[2],
			$k[4],
			$k[5],
			$k[6],
			$k[7],
			self::SIGMA[3],
		];
	}

	/**
	 * Encrypt (or decrypt) data by XORing with the Salsa20 keystream.
	 */
	public function encrypt(string $data): string
	{
		$dataLen = strlen($data);

		if ($dataLen === 0)
		{
			return '';
		}

		$result = '';
		$offset = 0;

		// Use any remaining keystream from a previous call
		if ($this->keystreamBuffer !== '')
		{
			$bufLen = strlen($this->keystreamBuffer);
			$use    = min($bufLen, $dataLen);

			for ($i = 0; $i < $use; $i++)
			{
				$result .= $data[$i] ^ $this->keystreamBuffer[$i];
			}

			$offset = $use;

			if ($use < $bufLen)
			{
				$this->keystreamBuffer = substr($this->keystreamBuffer, $use);
			}
			else
			{
				$this->keystreamBuffer = '';
			}
		}

		// Generate new keystream blocks as needed
		while ($offset < $dataLen)
		{
			$block     = $this->generateBlock();
			$remaining = $dataLen - $offset;

			if ($remaining >= 64)
			{
				for ($i = 0; $i < 64; $i++)
				{
					$result .= $data[$offset + $i] ^ $block[$i];
				}
				$offset += 64;
			}
			else
			{
				for ($i = 0; $i < $remaining; $i++)
				{
					$result .= $data[$offset + $i] ^ $block[$i];
				}
				$this->keystreamBuffer = substr($block, $remaining);
				$offset                += $remaining;
			}
		}

		return $result;
	}

	/**
	 * Generate a 64-byte keystream block.
	 */
	private function generateBlock(): string
	{
		// Set the counter in state words 8 and 9
		$this->state[8] = $this->counter & 0xFFFFFFFF;
		$this->state[9] = ($this->counter >> 32) & 0xFFFFFFFF;

		// Copy state to working array
		$x = $this->state;

		// 20 rounds = 10 double-rounds
		for ($i = 0; $i < 10; $i++)
		{
			// Column rounds
			self::quarterRound($x, 0, 4, 8, 12);
			self::quarterRound($x, 5, 9, 13, 1);
			self::quarterRound($x, 10, 14, 2, 6);
			self::quarterRound($x, 15, 3, 7, 11);

			// Row rounds
			self::quarterRound($x, 0, 1, 2, 3);
			self::quarterRound($x, 5, 6, 7, 4);
			self::quarterRound($x, 10, 11, 8, 9);
			self::quarterRound($x, 15, 12, 13, 14);
		}

		// Add the original state to the working state and pack as LE uint32
		$output = '';

		for ($i = 0; $i < 16; $i++)
		{
			$output .= pack('V', ($x[$i] + $this->state[$i]) & 0xFFFFFFFF);
		}

		$this->counter++;

		return $output;
	}

	/**
	 * Salsa20 quarter round operating on four elements of the state array.
	 *
	 * @param   int[]  $x  State array (modified in place)
	 */
	private static function quarterRound(array &$x, int $a, int $b, int $c, int $d): void
	{
		$x[$b] ^= self::rotl32(($x[$a] + $x[$d]) & 0xFFFFFFFF, 7);
		$x[$c] ^= self::rotl32(($x[$b] + $x[$a]) & 0xFFFFFFFF, 9);
		$x[$d] ^= self::rotl32(($x[$c] + $x[$b]) & 0xFFFFFFFF, 13);
		$x[$a] ^= self::rotl32(($x[$d] + $x[$c]) & 0xFFFFFFFF, 18);
	}

	/**
	 * 32-bit left rotation.
	 */
	private static function rotl32(int $v, int $n): int
	{
		return (($v << $n) | ($v >> (32 - $n))) & 0xFFFFFFFF;
	}
}
