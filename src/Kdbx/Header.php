<?php
/*
 * @package   1pux2kdbx
 * @copyright Copyright (c) 2026 Nicholas K. Dionysopoulos
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GNU General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Dionysopoulos\PuxToKdbx\Kdbx;

/**
 * KDBX 3.1 header builder.
 *
 * Generates all random values needed for the header and serialises them
 * into the binary TLV format expected by KeePass.
 */
final class Header
{
	// -- KDBX signatures and version ------------------------------------------

	private const SIGNATURE_1 = 0x9AA2D903;

	private const SIGNATURE_2 = 0xB54BFB67;

	private const VERSION = 0x00030001;

	// -- Header field IDs -----------------------------------------------------

	public const END_OF_HEADER = 0;

	public const CIPHER_ID = 2;

	public const COMPRESSION_FLAGS = 3;

	public const MASTER_SEED = 4;

	public const TRANSFORM_SEED = 5;

	public const TRANSFORM_ROUNDS = 6;

	public const ENCRYPTION_IV = 7;

	public const PROTECTED_STREAM_KEY = 8;

	public const STREAM_START_BYTES = 9;

	public const INNER_RANDOM_STREAM_ID = 10;

	// -- AES cipher UUID ------------------------------------------------------

	private const AES_CIPHER_UUID = "\x31\xC1\xF2\xE6\xBF\x71\x43\x50\xBE\x58\x05\x21\x6A\xFC\x5A\xFF";

	// -- Random values --------------------------------------------------------

	private readonly string $masterSeed;

	private readonly string $transformSeed;

	private readonly string $encryptionIV;

	private readonly string $randomStreamKey;

	private readonly string $streamStartBytes;

	private int $kdfRounds;

	public function __construct(int $kdfRounds = 60000)
	{
		$this->masterSeed       = random_bytes(32);
		$this->transformSeed    = random_bytes(32);
		$this->encryptionIV     = random_bytes(16);
		$this->randomStreamKey  = random_bytes(32);
		$this->streamStartBytes = random_bytes(32);
		$this->kdfRounds        = $kdfRounds;
	}

	// -- Getters --------------------------------------------------------------

	public function getMasterSeed(): string
	{
		return $this->masterSeed;
	}

	public function getTransformSeed(): string
	{
		return $this->transformSeed;
	}

	public function getEncryptionIV(): string
	{
		return $this->encryptionIV;
	}

	public function getRandomStreamKey(): string
	{
		return $this->randomStreamKey;
	}

	public function getStreamStartBytes(): string
	{
		return $this->streamStartBytes;
	}

	public function getKdfRounds(): int
	{
		return $this->kdfRounds;
	}

	public function setKdfRounds(int $kdfRounds): void
	{
		$this->kdfRounds = $kdfRounds;
	}

	// -- Serialisation --------------------------------------------------------

	/**
	 * Serialise the header to its binary representation.
	 *
	 * Layout: signatures + version + TLV fields + END_OF_HEADER.
	 */
	public function toBinary(): string
	{
		$bin = '';

		// Signatures (2 x uint32 LE)
		$bin .= pack('V', self::SIGNATURE_1);
		$bin .= pack('V', self::SIGNATURE_2);

		// File version (uint32 LE)
		$bin .= pack('V', self::VERSION);

		// TLV fields
		$bin .= self::tlv(self::CIPHER_ID, self::AES_CIPHER_UUID);
		$bin .= self::tlv(self::COMPRESSION_FLAGS, pack('V', 1)); // gzip
		$bin .= self::tlv(self::MASTER_SEED, $this->masterSeed);
		$bin .= self::tlv(self::TRANSFORM_SEED, $this->transformSeed);
		$bin .= self::tlv(self::TRANSFORM_ROUNDS, pack('P', $this->kdfRounds)); // uint64 LE
		$bin .= self::tlv(self::ENCRYPTION_IV, $this->encryptionIV);
		$bin .= self::tlv(self::PROTECTED_STREAM_KEY, $this->randomStreamKey);
		$bin .= self::tlv(self::STREAM_START_BYTES, $this->streamStartBytes);
		$bin .= self::tlv(self::INNER_RANDOM_STREAM_ID, pack('V', 2)); // Salsa20

		// End of header
		$bin .= self::tlv(self::END_OF_HEADER, "\r\n\r\n");

		return $bin;
	}

	/**
	 * Encode a single TLV (Type-Length-Value) field.
	 *
	 * Format: uint8 type + uint16 LE length + value bytes.
	 */
	private static function tlv(int $type, string $data): string
	{
		return pack('C', $type) . pack('v', strlen($data)) . $data;
	}
}
