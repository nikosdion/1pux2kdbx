<?php
/*
 * @package   1pux2kdbx
 * @copyright Copyright (c) 2026 Nicholas K. Dionysopoulos
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GNU General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Dionysopoulos\PuxToKdbx\Tests\Kdbx\Crypto;

use Dionysopoulos\PuxToKdbx\Kdbx\Crypto\Salsa20;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Salsa20::class)]
final class Salsa20Test extends TestCase
{
	/**
	 * Known first 64 bytes of Salsa20 keystream with an all-zero key and all-zero nonce.
	 *
	 * Verified against PyCryptodome's Salsa20 implementation.
	 */
	private const EXPECTED_KEYSTREAM_HEX =
		'9a97f65b9b4c721b960a672145fca8d4e32e67f9111ea979ce9c4826806aeee6'
		. '3de9c0da2bd7f91ebcb2639bf989c6251b29bf38d39a9bdce7c55f4b2ac12a39';

	public function testZeroKeyZeroNonceKeystream(): void
	{
		$key   = str_repeat("\0", 32);
		$nonce = str_repeat("\0", 8);

		$salsa = new Salsa20($key, $nonce);

		// Encrypt 64 zero bytes to extract the raw keystream
		$keystream = $salsa->encrypt(str_repeat("\0", 64));

		self::assertSame(
			self::EXPECTED_KEYSTREAM_HEX,
			bin2hex($keystream),
			'First 64 bytes of keystream should match the known Salsa20 test vector.',
		);
	}

	public function testEncryptDecryptXorProperty(): void
	{
		$key   = str_repeat("\0", 32);
		$nonce = str_repeat("\0", 8);

		$plaintext = 'The quick brown fox jumps over the lazy dog.';

		$encryptor  = new Salsa20($key, $nonce);
		$ciphertext = $encryptor->encrypt($plaintext);

		// Ciphertext should differ from plaintext
		self::assertNotSame($plaintext, $ciphertext);

		// Decrypting (same key/nonce) should recover the plaintext
		$decryptor = new Salsa20($key, $nonce);
		$recovered = $decryptor->encrypt($ciphertext);

		self::assertSame($plaintext, $recovered, 'encrypt(encrypt(data)) must equal data.');
	}

	public function testMultiCallKeystreamContinuity(): void
	{
		$key   = str_repeat("\0", 32);
		$nonce = str_repeat("\0", 8);

		// Encrypt 128 bytes in one call
		$salsaOnce = new Salsa20($key, $nonce);
		$combined  = $salsaOnce->encrypt(str_repeat("\0", 128));

		// Encrypt 128 bytes in two calls of 64
		$salsaTwice = new Salsa20($key, $nonce);
		$first      = $salsaTwice->encrypt(str_repeat("\0", 64));
		$second     = $salsaTwice->encrypt(str_repeat("\0", 64));

		self::assertSame(
			bin2hex($combined),
			bin2hex($first . $second),
			'Keystream must be continuous across multiple encrypt() calls.',
		);
	}

	public function testEmptyInput(): void
	{
		$key   = str_repeat("\0", 32);
		$nonce = str_repeat("\0", 8);

		$salsa = new Salsa20($key, $nonce);

		self::assertSame('', $salsa->encrypt(''));
	}

	public function testInvalidKeyLength(): void
	{
		$this->expectException(\InvalidArgumentException::class);
		new Salsa20('short', str_repeat("\0", 8));
	}

	public function testInvalidNonceLength(): void
	{
		$this->expectException(\InvalidArgumentException::class);
		new Salsa20(str_repeat("\0", 32), 'short');
	}
}
