<?php
/*
 * @package   1pux2kdbx
 * @copyright Copyright (c) 2026 Nicholas K. Dionysopoulos
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GNU General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Dionysopoulos\PuxToKdbx\Tests\Kdbx;

use Dionysopoulos\PuxToKdbx\Kdbx\Header;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Header::class)]
final class HeaderTest extends TestCase
{
	public function testToBinarySignaturesAndVersion(): void
	{
		$header = new Header();
		$bin    = $header->toBinary();

		// First 4 bytes: signature 1
		$sig1 = unpack('V', substr($bin, 0, 4))[1];
		self::assertSame(0x9AA2D903, $sig1);

		// Bytes 4-7: signature 2
		$sig2 = unpack('V', substr($bin, 4, 4))[1];
		self::assertSame(0xB54BFB67, $sig2);

		// Bytes 8-11: version
		$version = unpack('V', substr($bin, 8, 4))[1];
		self::assertSame(0x00030001, $version);
	}

	public function testToBinaryContainsAllFields(): void
	{
		$header = new Header(1000);
		$bin    = $header->toBinary();

		// Parse all TLV fields after the 12-byte preamble
		$fields = self::parseTlvFields($bin, 12);

		// Verify all expected field IDs are present
		self::assertArrayHasKey(Header::CIPHER_ID, $fields);
		self::assertArrayHasKey(Header::COMPRESSION_FLAGS, $fields);
		self::assertArrayHasKey(Header::MASTER_SEED, $fields);
		self::assertArrayHasKey(Header::TRANSFORM_SEED, $fields);
		self::assertArrayHasKey(Header::TRANSFORM_ROUNDS, $fields);
		self::assertArrayHasKey(Header::ENCRYPTION_IV, $fields);
		self::assertArrayHasKey(Header::PROTECTED_STREAM_KEY, $fields);
		self::assertArrayHasKey(Header::STREAM_START_BYTES, $fields);
		self::assertArrayHasKey(Header::INNER_RANDOM_STREAM_ID, $fields);
		self::assertArrayHasKey(Header::END_OF_HEADER, $fields);

		// Verify field values
		self::assertSame(
			"\x31\xC1\xF2\xE6\xBF\x71\x43\x50\xBE\x58\x05\x21\x6A\xFC\x5A\xFF",
			$fields[Header::CIPHER_ID],
			'Cipher ID must be the AES UUID.',
		);

		self::assertSame(1, unpack('V', $fields[Header::COMPRESSION_FLAGS])[1], 'Compression must be gzip (1).');
		self::assertSame(32, strlen($fields[Header::MASTER_SEED]));
		self::assertSame(32, strlen($fields[Header::TRANSFORM_SEED]));
		self::assertSame(16, strlen($fields[Header::ENCRYPTION_IV]));
		self::assertSame(32, strlen($fields[Header::PROTECTED_STREAM_KEY]));
		self::assertSame(32, strlen($fields[Header::STREAM_START_BYTES]));

		// Transform rounds: uint64 LE
		$rounds = unpack('P', $fields[Header::TRANSFORM_ROUNDS])[1];
		self::assertSame(1000, $rounds);

		// Inner random stream: Salsa20 = 2
		self::assertSame(2, unpack('V', $fields[Header::INNER_RANDOM_STREAM_ID])[1]);
	}

	public function testGettersReturnCorrectValues(): void
	{
		$header = new Header();
		$bin    = $header->toBinary();
		$fields = self::parseTlvFields($bin, 12);

		self::assertSame($header->getMasterSeed(), $fields[Header::MASTER_SEED]);
		self::assertSame($header->getTransformSeed(), $fields[Header::TRANSFORM_SEED]);
		self::assertSame($header->getEncryptionIV(), $fields[Header::ENCRYPTION_IV]);
		self::assertSame($header->getRandomStreamKey(), $fields[Header::PROTECTED_STREAM_KEY]);
		self::assertSame($header->getStreamStartBytes(), $fields[Header::STREAM_START_BYTES]);
	}

	public function testRandomValuesAreDifferentBetweenInstances(): void
	{
		$header1 = new Header();
		$header2 = new Header();

		// It is astronomically unlikely that any of these 32-byte random values
		// would be identical across two independently constructed headers.
		self::assertNotSame($header1->getMasterSeed(), $header2->getMasterSeed());
		self::assertNotSame($header1->getTransformSeed(), $header2->getTransformSeed());
		self::assertNotSame($header1->getRandomStreamKey(), $header2->getRandomStreamKey());
		self::assertNotSame($header1->getStreamStartBytes(), $header2->getStreamStartBytes());
	}

	public function testDefaultKdfRounds(): void
	{
		$header = new Header();
		self::assertSame(60000, $header->getKdfRounds());
	}

	public function testCustomKdfRounds(): void
	{
		$header = new Header(100_000);
		self::assertSame(100_000, $header->getKdfRounds());

		$header->setKdfRounds(200_000);
		self::assertSame(200_000, $header->getKdfRounds());
	}

	/**
	 * Parse TLV fields from a binary header.
	 *
	 * @return array<int, string> Map of field ID => field data
	 */
	private static function parseTlvFields(string $bin, int $offset): array
	{
		$fields = [];

		while ($offset < strlen($bin))
		{
			$type   = unpack('C', $bin[$offset])[1];
			$offset += 1;

			$length = unpack('v', substr($bin, $offset, 2))[1];
			$offset += 2;

			$data   = substr($bin, $offset, $length);
			$offset += $length;

			$fields[$type] = $data;

			if ($type === Header::END_OF_HEADER)
			{
				break;
			}
		}

		return $fields;
	}
}
