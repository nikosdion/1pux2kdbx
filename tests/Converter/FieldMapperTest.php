<?php
/*
 * @package   1pux2kdbx
 * @copyright Copyright (c) 2026 Nicholas K. Dionysopoulos
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GNU General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Dionysopoulos\PuxToKdbx\Tests\Converter;

use Dionysopoulos\PuxToKdbx\Converter\FieldMapper;
use Dionysopoulos\PuxToKdbx\OnePux\Model\SectionField;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(FieldMapper::class)]
final class FieldMapperTest extends TestCase
{
	// ------------------------------------------------------------------
	//  mapFieldValue tests
	// ------------------------------------------------------------------

	#[DataProvider('simpleStringTypeProvider')]
	public function testSimpleStringTypes(string $valueType, mixed $value, string $expected): void
	{
		$field = self::createField($valueType, $value);
		self::assertSame($expected, FieldMapper::mapFieldValue($field));
	}

	/**
	 * @return iterable<string, array{string, mixed, string}>
	 */
	public static function simpleStringTypeProvider(): iterable
	{
		yield 'string' => ['string', 'hello world', 'hello world'];
		yield 'url' => ['url', 'https://example.com', 'https://example.com'];
		yield 'menu' => ['menu', 'option_a', 'option_a'];
		yield 'gender' => ['gender', 'male', 'male'];
		yield 'creditCardType' => ['creditCardType', 'visa', 'visa'];
		yield 'creditCardNumber' => ['creditCardNumber', '4111111111111111', '4111111111111111'];
		yield 'reference' => ['reference', 'ref-123', 'ref-123'];
		yield 'concealed' => ['concealed', 'my-secret', 'my-secret'];
		yield 'phone' => ['phone', '+1-555-0100', '+1-555-0100'];
		yield 'totp' => ['totp', 'otpauth://totp/Test?secret=ABC', 'otpauth://totp/Test?secret=ABC'];
	}

	public function testDateWithIntTimestamp(): void
	{
		$field = self::createField('date', 1609459200); // 2021-01-01
		self::assertSame('2021-01-01', FieldMapper::mapFieldValue($field));
	}

	public function testDateWithStringValue(): void
	{
		$field = self::createField('date', '2021-01-01');
		self::assertSame('2021-01-01', FieldMapper::mapFieldValue($field));
	}

	public function testMonthYearWithIntValue(): void
	{
		// 202103 means year 2021, month 03
		$field = self::createField('monthYear', 202103);
		self::assertSame('03/2021', FieldMapper::mapFieldValue($field));
	}

	public function testMonthYearWithStringValue(): void
	{
		$field = self::createField('monthYear', '03/2021');
		self::assertSame('03/2021', FieldMapper::mapFieldValue($field));
	}

	public function testEmailWithArrayValue(): void
	{
		$field = self::createField(
			'email', [
			'email_address' => 'user@example.com',
			'provider'      => 'gmail.com',
		]
		);
		self::assertSame('user@example.com', FieldMapper::mapFieldValue($field));
	}

	public function testEmailWithStringValue(): void
	{
		$field = self::createField('email', 'user@example.com');
		self::assertSame('user@example.com', FieldMapper::mapFieldValue($field));
	}

	public function testAddressWithArrayValue(): void
	{
		$field = self::createField(
			'address', [
			'street'  => '123 Main St',
			'city'    => 'Springfield',
			'state'   => 'IL',
			'zip'     => '62701',
			'country' => 'US',
		]
		);
		self::assertSame("123 Main St\nSpringfield\nIL\n62701\nUS", FieldMapper::mapFieldValue($field));
	}

	public function testAddressWithPartialArraySkipsEmpty(): void
	{
		$field = self::createField(
			'address', [
			'street'  => '123 Main St',
			'city'    => '',
			'state'   => 'IL',
			'zip'     => '',
			'country' => 'US',
		]
		);
		self::assertSame("123 Main St\nIL\nUS", FieldMapper::mapFieldValue($field));
	}

	public function testAddressWithStringValue(): void
	{
		$field = self::createField('address', '123 Main St, Springfield');
		self::assertSame('123 Main St, Springfield', FieldMapper::mapFieldValue($field));
	}

	public function testSshKeyWithArrayValue(): void
	{
		$field = self::createField(
			'sshKey', [
			'privateKey' => '-----BEGIN RSA PRIVATE KEY-----',
			'metadata'   => [
				'publicKey'   => 'ssh-rsa AAAA...',
				'fingerprint' => 'SHA256:abc123',
				'keyType'     => 'RSA',
			],
		]
		);
		self::assertSame('-----BEGIN RSA PRIVATE KEY-----', FieldMapper::mapFieldValue($field));
	}

	public function testSshKeyWithStringValue(): void
	{
		$field = self::createField('sshKey', 'some-key-data');
		self::assertSame('some-key-data', FieldMapper::mapFieldValue($field));
	}

	public function testUnknownTypeReturnsStringCast(): void
	{
		$field = self::createField('unknownType', 'some value');
		self::assertSame('some value', FieldMapper::mapFieldValue($field));
	}

	public function testUnknownTypeWithNullReturnsEmpty(): void
	{
		$field = self::createField('unknownType', null);
		self::assertSame('', FieldMapper::mapFieldValue($field));
	}

	// ------------------------------------------------------------------
	//  getExtraFields tests
	// ------------------------------------------------------------------

	public function testEmailExtraFieldsWithProvider(): void
	{
		$field        = self::createField(
			'email', [
			'email_address' => 'user@example.com',
			'provider'      => 'gmail.com',
		]
		);
		$field->title = 'Work Email';

		$extra = FieldMapper::getExtraFields($field);

		self::assertArrayHasKey('Work Email (provider)', $extra);
		self::assertSame('gmail.com', $extra['Work Email (provider)']['value']);
		self::assertFalse($extra['Work Email (provider)']['protected']);
	}

	public function testEmailExtraFieldsWithoutProvider(): void
	{
		$field = self::createField(
			'email', [
			'email_address' => 'user@example.com',
		]
		);

		self::assertSame([], FieldMapper::getExtraFields($field));
	}

	public function testEmailExtraFieldsWithEmptyProvider(): void
	{
		$field = self::createField(
			'email', [
			'email_address' => 'user@example.com',
			'provider'      => '',
		]
		);

		self::assertSame([], FieldMapper::getExtraFields($field));
	}

	public function testSshKeyExtraFieldsWithMetadata(): void
	{
		$field        = self::createField(
			'sshKey', [
			'privateKey' => '-----BEGIN RSA PRIVATE KEY-----',
			'metadata'   => [
				'publicKey'   => 'ssh-rsa AAAA...',
				'fingerprint' => 'SHA256:abc123',
				'keyType'     => 'RSA',
			],
		]
		);
		$field->title = 'Deploy Key';

		$extra = FieldMapper::getExtraFields($field);

		self::assertCount(3, $extra);
		self::assertSame('ssh-rsa AAAA...', $extra['Deploy Key (publicKey)']['value']);
		self::assertSame('SHA256:abc123', $extra['Deploy Key (fingerprint)']['value']);
		self::assertSame('RSA', $extra['Deploy Key (keyType)']['value']);

		foreach ($extra as $fieldDef)
		{
			self::assertFalse($fieldDef['protected']);
		}
	}

	public function testSshKeyExtraFieldsWithoutMetadata(): void
	{
		$field = self::createField(
			'sshKey', [
			'privateKey' => '-----BEGIN RSA PRIVATE KEY-----',
		]
		);

		self::assertSame([], FieldMapper::getExtraFields($field));
	}

	public function testOtherTypesReturnNoExtraFields(): void
	{
		self::assertSame([], FieldMapper::getExtraFields(self::createField('string', 'hello')));
		self::assertSame([], FieldMapper::getExtraFields(self::createField('concealed', 'secret')));
		self::assertSame([], FieldMapper::getExtraFields(self::createField('url', 'https://example.com')));
		self::assertSame([], FieldMapper::getExtraFields(self::createField('date', 1609459200)));
	}

	// ------------------------------------------------------------------
	//  Helper
	// ------------------------------------------------------------------

	private static function createField(string $valueType, mixed $value, string $title = ''): SectionField
	{
		$field            = new SectionField();
		$field->valueType = $valueType;
		$field->value     = $value;
		$field->title     = $title;
		$field->id        = 'test_field';

		return $field;
	}
}
