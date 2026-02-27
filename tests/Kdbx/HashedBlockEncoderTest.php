<?php
/*
 * @package   1pux2kdbx
 * @copyright Copyright (c) 2026 Nicholas K. Dionysopoulos
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GNU General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Dionysopoulos\PuxToKdbx\Tests\Kdbx;

use Dionysopoulos\PuxToKdbx\Kdbx\HashedBlockEncoder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(HashedBlockEncoder::class)]
final class HashedBlockEncoderTest extends TestCase
{
	public function testEmptyData(): void
	{
		$encoded = HashedBlockEncoder::encode('');

		// Should be just the terminal block:
		// 4 bytes index (0) + 32 bytes zero hash + 4 bytes zero length = 40 bytes
		self::assertSame(40, strlen($encoded));

		// Parse terminal block
		$index = unpack('V', substr($encoded, 0, 4))[1];
		$hash  = substr($encoded, 4, 32);
		$size  = unpack('V', substr($encoded, 36, 4))[1];

		self::assertSame(0, $index);
		self::assertSame(str_repeat("\0", 32), $hash);
		self::assertSame(0, $size);
	}

	public function testSmallData(): void
	{
		$data    = 'Hello, KDBX!';
		$encoded = HashedBlockEncoder::encode($data);

		// One data block + terminal block
		// Data block: 4 + 32 + 4 + strlen($data) = 52 bytes
		// Terminal:   4 + 32 + 4 = 40 bytes
		self::assertSame(52 + 40, strlen($encoded));

		// Parse the first block
		$offset = 0;

		$index  = unpack('V', substr($encoded, $offset, 4))[1];
		$offset += 4;
		self::assertSame(0, $index);

		$hash   = substr($encoded, $offset, 32);
		$offset += 32;
		self::assertSame(hash('sha256', $data, true), $hash);

		$size   = unpack('V', substr($encoded, $offset, 4))[1];
		$offset += 4;
		self::assertSame(strlen($data), $size);

		$blockData = substr($encoded, $offset, $size);
		$offset    += $size;
		self::assertSame($data, $blockData);

		// Parse terminal block
		$termIndex = unpack('V', substr($encoded, $offset, 4))[1];
		self::assertSame(1, $termIndex);

		$termHash = substr($encoded, $offset + 4, 32);
		self::assertSame(str_repeat("\0", 32), $termHash);

		$termSize = unpack('V', substr($encoded, $offset + 36, 4))[1];
		self::assertSame(0, $termSize);
	}

	public function testExactlyOneBlockSize(): void
	{
		$data    = str_repeat('X', 1_048_576); // exactly 1 MB
		$encoded = HashedBlockEncoder::encode($data);

		// One full block + terminal block
		$expectedLen = (4 + 32 + 4 + 1_048_576) + 40;
		self::assertSame($expectedLen, strlen($encoded));

		// Verify block hash
		$hash = substr($encoded, 4, 32);
		self::assertSame(hash('sha256', $data, true), $hash);
	}

	public function testMultipleBlocks(): void
	{
		// 2.5 MB of data => 3 blocks (1MB + 1MB + 0.5MB)
		$blockSize = 1_048_576;
		$data      = str_repeat('A', (int) ($blockSize * 2.5));
		$encoded   = HashedBlockEncoder::encode($data);

		// Parse all blocks
		$offset        = 0;
		$blockIndex    = 0;
		$reconstructed = '';

		while ($offset < strlen($encoded))
		{
			$index  = unpack('V', substr($encoded, $offset, 4))[1];
			$offset += 4;

			$hash   = substr($encoded, $offset, 32);
			$offset += 32;

			$size   = unpack('V', substr($encoded, $offset, 4))[1];
			$offset += 4;

			self::assertSame($blockIndex, $index, "Block index mismatch at block $blockIndex");

			if ($size === 0)
			{
				// Terminal block
				self::assertSame(str_repeat("\0", 32), $hash, 'Terminal block hash must be all zeros.');
				break;
			}

			$blockData = substr($encoded, $offset, $size);
			$offset    += $size;

			self::assertSame(hash('sha256', $blockData, true), $hash, "Hash mismatch at block $blockIndex");

			$reconstructed .= $blockData;
			$blockIndex++;
		}

		self::assertSame($data, $reconstructed);
		self::assertSame(3, $blockIndex, 'Expected 3 data blocks for 2.5 MB input.');
	}
}
