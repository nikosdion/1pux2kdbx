<?php
/*
 * @package   1pux2kdbx
 * @copyright Copyright (c) 2026 Nicholas K. Dionysopoulos
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GNU General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Dionysopoulos\PuxToKdbx\Tests\Kdbx\Crypto;

use Dionysopoulos\PuxToKdbx\Kdbx\Crypto\AesKdf;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AesKdf::class)]
final class AesKdfTest extends TestCase
{
	public function testTransformSingleRound(): void
	{
		// Use deterministic, well-known inputs
		$compositeKeyHash = str_repeat("\x01", 32);
		$transformSeed    = str_repeat("\x02", 32);

		$result = AesKdf::transform($compositeKeyHash, $transformSeed, 1);

		// Result must be exactly 32 bytes (SHA-256 output)
		self::assertSame(32, strlen($result));

		// Manually compute the expected value:
		// left  = AES-256-ECB(key=transformSeed, data=first 16 bytes)
		// right = AES-256-ECB(key=transformSeed, data=last 16 bytes)
		// result = SHA256(left . right)
		$left     = openssl_encrypt(
			str_repeat("\x01", 16),
			'aes-256-ecb',
			str_repeat("\x02", 32),
			OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING,
		);
		$right    = openssl_encrypt(
			str_repeat("\x01", 16),
			'aes-256-ecb',
			str_repeat("\x02", 32),
			OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING,
		);
		$expected = hash('sha256', $left . $right, true);

		self::assertSame(bin2hex($expected), bin2hex($result));
	}

	public function testTransformMultipleRounds(): void
	{
		$compositeKeyHash = str_repeat("\xAA", 32);
		$transformSeed    = str_repeat("\xBB", 32);

		$result = AesKdf::transform($compositeKeyHash, $transformSeed, 5);

		self::assertSame(32, strlen($result));

		// Manually compute
		$left  = substr($compositeKeyHash, 0, 16);
		$right = substr($compositeKeyHash, 16, 16);

		for ($i = 0; $i < 5; $i++)
		{
			$left  = openssl_encrypt($left, 'aes-256-ecb', $transformSeed, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING);
			$right = openssl_encrypt($right, 'aes-256-ecb', $transformSeed, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING);
		}

		$expected = hash('sha256', $left . $right, true);

		self::assertSame(bin2hex($expected), bin2hex($result));
	}

	public function testTransformZeroRounds(): void
	{
		// Zero rounds: no AES encryption, just SHA-256 of the original key
		$compositeKeyHash = str_repeat("\x55", 32);
		$transformSeed    = str_repeat("\x66", 32);

		$result = AesKdf::transform($compositeKeyHash, $transformSeed, 0);

		$expected = hash('sha256', $compositeKeyHash, true);

		self::assertSame(bin2hex($expected), bin2hex($result));
	}

	public function testDifferentSeedsProduceDifferentResults(): void
	{
		$compositeKeyHash = str_repeat("\x01", 32);

		$result1 = AesKdf::transform($compositeKeyHash, str_repeat("\x02", 32), 1);
		$result2 = AesKdf::transform($compositeKeyHash, str_repeat("\x03", 32), 1);

		self::assertNotSame(bin2hex($result1), bin2hex($result2));
	}
}
