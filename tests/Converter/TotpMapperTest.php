<?php
/*
 * @package   1pux2kdbx
 * @copyright Copyright (c) 2026 Nicholas K. Dionysopoulos
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GNU General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Dionysopoulos\PuxToKdbx\Tests\Converter;

use Dionysopoulos\PuxToKdbx\Converter\TotpMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TotpMapper::class)]
final class TotpMapperTest extends TestCase
{
	public function testValidOtpauthUriWithAllParams(): void
	{
		$uri = 'otpauth://totp/MyApp:user@example.com?secret=JBSWY3DPEHPK3PXP&algorithm=SHA256&digits=8&period=60';

		$result = TotpMapper::mapTotp($uri);

		self::assertArrayHasKey('TimeOtp-Secret-Base32', $result);
		self::assertSame('JBSWY3DPEHPK3PXP', $result['TimeOtp-Secret-Base32']['value']);
		self::assertTrue($result['TimeOtp-Secret-Base32']['protected']);

		self::assertArrayHasKey('TimeOtp-Algorithm', $result);
		self::assertSame('SHA256', $result['TimeOtp-Algorithm']['value']);
		self::assertFalse($result['TimeOtp-Algorithm']['protected']);

		self::assertArrayHasKey('TimeOtp-Length', $result);
		self::assertSame('8', $result['TimeOtp-Length']['value']);
		self::assertFalse($result['TimeOtp-Length']['protected']);

		self::assertArrayHasKey('TimeOtp-Period', $result);
		self::assertSame('60', $result['TimeOtp-Period']['value']);
		self::assertFalse($result['TimeOtp-Period']['protected']);
	}

	public function testValidOtpauthUriWithDefaults(): void
	{
		$uri = 'otpauth://totp/MyApp?secret=JBSWY3DPEHPK3PXP';

		$result = TotpMapper::mapTotp($uri);

		self::assertSame('JBSWY3DPEHPK3PXP', $result['TimeOtp-Secret-Base32']['value']);
		self::assertSame('SHA1', $result['TimeOtp-Algorithm']['value']);
		self::assertSame('6', $result['TimeOtp-Length']['value']);
		self::assertSame('30', $result['TimeOtp-Period']['value']);
	}

	public function testInvalidUriFallsBackToOtpField(): void
	{
		$uri = 'not-a-valid-otpauth-uri';

		$result = TotpMapper::mapTotp($uri);

		self::assertCount(1, $result);
		self::assertArrayHasKey('otp', $result);
		self::assertSame('not-a-valid-otpauth-uri', $result['otp']['value']);
		self::assertTrue($result['otp']['protected']);
	}

	public function testNonOtpauthSchemeFallsBack(): void
	{
		$uri = 'https://example.com/?secret=ABC';

		$result = TotpMapper::mapTotp($uri);

		self::assertArrayHasKey('otp', $result);
		self::assertSame($uri, $result['otp']['value']);
		self::assertTrue($result['otp']['protected']);
	}

	public function testOtpauthUriWithNonStandardAlgorithm(): void
	{
		$uri = 'otpauth://totp/Test?secret=AAAA&algorithm=sha512';

		$result = TotpMapper::mapTotp($uri);

		self::assertSame('SHA512', $result['TimeOtp-Algorithm']['value']);
		self::assertSame('AAAA', $result['TimeOtp-Secret-Base32']['value']);
	}

	public function testOtpauthUriWithMissingSecretFallsBack(): void
	{
		$uri = 'otpauth://totp/Test?algorithm=SHA1&digits=6';

		$result = TotpMapper::mapTotp($uri);

		self::assertArrayHasKey('otp', $result);
		self::assertSame($uri, $result['otp']['value']);
		self::assertTrue($result['otp']['protected']);
	}
}
