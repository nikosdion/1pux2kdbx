<?php
/*
 * @package   1pux2kdbx
 * @copyright Copyright (c) 2026 Nicholas K. Dionysopoulos
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GNU General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Dionysopoulos\PuxToKdbx\Kdbx;

/**
 * Hashed block stream encoder for KDBX3.
 *
 * Splits data into blocks, each preceded by an index, SHA-256 hash, and size.
 * A terminal block with a zero hash and zero size marks the end.
 */
final class HashedBlockEncoder
{
	/**
	 * Block size in bytes (1 MB).
	 */
	private const BLOCK_SIZE = 1_048_576;

	/**
	 * Encode data as a hashed block stream.
	 *
	 * Block format:
	 *   pack('V', index) . hash('sha256', blockData, true) . pack('V', len) . blockData
	 *
	 * Terminal block:
	 *   pack('V', lastIndex) . str_repeat("\0", 32) . pack('V', 0)
	 *
	 * @param   string  $data  Raw data to encode
	 *
	 * @return string Encoded hashed block stream
	 */
	public static function encode(string $data): string
	{
		$result  = '';
		$offset  = 0;
		$index   = 0;
		$dataLen = strlen($data);

		while ($offset < $dataLen)
		{
			$blockData = substr($data, $offset, self::BLOCK_SIZE);
			$blockLen  = strlen($blockData);

			$result .= pack('V', $index);
			$result .= hash('sha256', $blockData, true);
			$result .= pack('V', $blockLen);
			$result .= $blockData;

			$offset += $blockLen;
			$index++;
		}

		// Terminal block
		$result .= pack('V', $index);
		$result .= str_repeat("\0", 32);
		$result .= pack('V', 0);

		return $result;
	}
}
