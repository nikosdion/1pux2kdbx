<?php
/*
 * @package   1pux2kdbx
 * @copyright Copyright (c) 2026 Nicholas K. Dionysopoulos
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GNU General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Dionysopoulos\PuxToKdbx\Tests\Converter;

use Dionysopoulos\PuxToKdbx\Converter\FieldMapper;
use Dionysopoulos\PuxToKdbx\Converter\ItemMapper;
use Dionysopoulos\PuxToKdbx\Converter\TotpMapper;
use Dionysopoulos\PuxToKdbx\Kdbx\Model\Database;
use Dionysopoulos\PuxToKdbx\OnePux\Model\Details;
use Dionysopoulos\PuxToKdbx\OnePux\Model\Item;
use Dionysopoulos\PuxToKdbx\OnePux\Model\LoginField;
use Dionysopoulos\PuxToKdbx\OnePux\Model\Overview;
use Dionysopoulos\PuxToKdbx\OnePux\Model\Section;
use Dionysopoulos\PuxToKdbx\OnePux\Model\SectionField;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ItemMapper::class)]
#[CoversClass(FieldMapper::class)]
#[CoversClass(TotpMapper::class)]
final class ItemMapperTest extends TestCase
{
	private Database $database;

	private ItemMapper $mapper;

	protected function setUp(): void
	{
		$this->database = new Database('Test DB');
		$this->mapper   = new ItemMapper();
	}

	// ------------------------------------------------------------------
	//  Login item
	// ------------------------------------------------------------------

	public function testLoginItemMapping(): void
	{
		$item                       = self::createItem('001');
		$item->details->loginFields = [
			self::createLoginField('user@example.com', 'username', 'T', 'username'),
			self::createLoginField('s3cret!', 'password', 'P', 'password'),
		];

		$entry = $this->mapper->mapItem($item, $this->database);

		self::assertSame('Test Item', $entry->title);
		self::assertSame('https://example.com', $entry->url);
		self::assertSame('Some notes', $entry->notes);
		self::assertSame('tag1;tag2', $entry->tags);
		self::assertSame('user@example.com', $entry->username);
		self::assertSame('s3cret!', $entry->password);
		self::assertNotNull($entry->times);
	}

	public function testLoginItemWithExtraLoginFields(): void
	{
		$item                       = self::createItem('001');
		$item->details->loginFields = [
			self::createLoginField('user@example.com', 'username', 'T', 'username'),
			self::createLoginField('s3cret!', 'password', 'P', 'password'),
			self::createLoginField('extra-value', 'extra_field', 'T', ''),
		];

		$entry = $this->mapper->mapItem($item, $this->database);

		self::assertArrayHasKey('extra_field', $entry->customFields);
		self::assertSame('extra-value', $entry->customFields['extra_field']['value']);
		self::assertFalse($entry->customFields['extra_field']['protected']);
	}

	public function testLoginItemExtraLoginFieldWithPasswordType(): void
	{
		$item                       = self::createItem('001');
		$item->details->loginFields = [
			self::createLoginField('user@example.com', 'username', 'T', 'username'),
			self::createLoginField('s3cret!', 'password', 'P', 'password'),
			self::createLoginField('secondary-secret', '', 'P', ''),
		];

		$entry = $this->mapper->mapItem($item, $this->database);

		// The field has no name so key is fieldType_index
		self::assertArrayHasKey('P_2', $entry->customFields);
		self::assertTrue($entry->customFields['P_2']['protected']);
	}

	// ------------------------------------------------------------------
	//  Extra URLs
	// ------------------------------------------------------------------

	public function testLoginItemWithExtraUrls(): void
	{
		$item                       = self::createItem('001');
		$item->overview->urls       = [
			['label' => 'Main', 'url' => 'https://example.com'],  // Same as primary → skipped
			['label' => 'Alt 1', 'url' => 'https://alt1.example.com'],
			['label' => 'Alt 2', 'url' => 'https://alt2.example.com'],
		];
		$item->details->loginFields = [
			self::createLoginField('user', 'username', 'T', 'username'),
			self::createLoginField('pass', 'password', 'P', 'password'),
		];

		$entry = $this->mapper->mapItem($item, $this->database);

		self::assertArrayHasKey('KP2A_URL_1', $entry->customFields);
		self::assertSame('https://alt1.example.com', $entry->customFields['KP2A_URL_1']['value']);
		self::assertArrayHasKey('KP2A_URL_2', $entry->customFields);
		self::assertSame('https://alt2.example.com', $entry->customFields['KP2A_URL_2']['value']);
	}

	// ------------------------------------------------------------------
	//  Section fields / custom fields
	// ------------------------------------------------------------------

	public function testLoginItemWithSectionFields(): void
	{
		$item                       = self::createItem('001');
		$item->details->loginFields = [
			self::createLoginField('user', 'username', 'T', 'username'),
			self::createLoginField('pass', 'password', 'P', 'password'),
		];

		$section        = new Section();
		$section->title = 'Extra Info';
		$section->name  = 'section_1';

		$field             = new SectionField();
		$field->title      = 'Recovery Key';
		$field->id         = 'recovery';
		$field->valueType  = 'string';
		$field->value      = 'ABCD-1234';
		$field->guarded    = false;
		$section->fields[] = $field;

		$item->details->sections = [$section];

		$entry = $this->mapper->mapItem($item, $this->database);

		self::assertArrayHasKey('Recovery Key', $entry->customFields);
		self::assertSame('ABCD-1234', $entry->customFields['Recovery Key']['value']);
		self::assertFalse($entry->customFields['Recovery Key']['protected']);
	}

	public function testSectionFieldKeyFallbackToSectionTitle(): void
	{
		$item                       = self::createItem('001');
		$item->details->loginFields = [];

		$section        = new Section();
		$section->title = 'Details';
		$section->name  = 'section_1';

		$field             = new SectionField();
		$field->title      = ''; // empty title
		$field->id         = 'field_x';
		$field->valueType  = 'string';
		$field->value      = 'some value';
		$field->guarded    = false;
		$section->fields[] = $field;

		$item->details->sections = [$section];

		$entry = $this->mapper->mapItem($item, $this->database);

		self::assertArrayHasKey('Details_field_x', $entry->customFields);
	}

	public function testSectionFieldKeyFallbackToFieldId(): void
	{
		$item                       = self::createItem('001');
		$item->details->loginFields = [];

		$section        = new Section();
		$section->title = '';
		$section->name  = '';

		$field             = new SectionField();
		$field->title      = '';
		$field->id         = 'myfield';
		$field->valueType  = 'string';
		$field->value      = 'value123';
		$field->guarded    = false;
		$section->fields[] = $field;

		$item->details->sections = [$section];

		$entry = $this->mapper->mapItem($item, $this->database);

		self::assertArrayHasKey('field_myfield', $entry->customFields);
	}

	// ------------------------------------------------------------------
	//  Password item
	// ------------------------------------------------------------------

	public function testPasswordItemFromDetailsPassword(): void
	{
		$item                    = self::createItem('005');
		$item->details->password = 'my-stored-password';

		$entry = $this->mapper->mapItem($item, $this->database);

		self::assertSame('my-stored-password', $entry->password);
	}

	public function testPasswordItemFallbackToLoginFields(): void
	{
		$item                       = self::createItem('005');
		$item->details->password    = '';
		$item->details->loginFields = [
			self::createLoginField('fallback-pass', 'password', 'P', 'password'),
		];

		$entry = $this->mapper->mapItem($item, $this->database);

		self::assertSame('fallback-pass', $entry->password);
	}

	// ------------------------------------------------------------------
	//  Credit card (generic item with category)
	// ------------------------------------------------------------------

	public function testCreditCardItemHasCategoryCustomField(): void
	{
		$item = self::createItem('002');

		$entry = $this->mapper->mapItem($item, $this->database);

		self::assertArrayHasKey('1Password Category', $entry->customFields);
		self::assertSame('Credit Card', $entry->customFields['1Password Category']['value']);
		self::assertFalse($entry->customFields['1Password Category']['protected']);
	}

	// ------------------------------------------------------------------
	//  TOTP field
	// ------------------------------------------------------------------

	public function testItemWithTotpField(): void
	{
		$item                       = self::createItem('001');
		$item->details->loginFields = [
			self::createLoginField('user', 'username', 'T', 'username'),
			self::createLoginField('pass', 'password', 'P', 'password'),
		];

		$section        = new Section();
		$section->title = 'One-Time Password';
		$section->name  = 'totp_section';

		$field             = new SectionField();
		$field->title      = 'TOTP';
		$field->id         = 'totp_field';
		$field->valueType  = 'totp';
		$field->value      = 'otpauth://totp/MyApp?secret=JBSWY3DPEHPK3PXP&algorithm=SHA1&digits=6&period=30';
		$field->guarded    = false;
		$section->fields[] = $field;

		$item->details->sections = [$section];

		$entry = $this->mapper->mapItem($item, $this->database);

		self::assertArrayHasKey('TimeOtp-Secret-Base32', $entry->customFields);
		self::assertSame('JBSWY3DPEHPK3PXP', $entry->customFields['TimeOtp-Secret-Base32']['value']);
		self::assertTrue($entry->customFields['TimeOtp-Secret-Base32']['protected']);

		self::assertArrayHasKey('TimeOtp-Algorithm', $entry->customFields);
		self::assertSame('SHA1', $entry->customFields['TimeOtp-Algorithm']['value']);

		self::assertArrayHasKey('TimeOtp-Length', $entry->customFields);
		self::assertSame('6', $entry->customFields['TimeOtp-Length']['value']);

		self::assertArrayHasKey('TimeOtp-Period', $entry->customFields);
		self::assertSame('30', $entry->customFields['TimeOtp-Period']['value']);
	}

	// ------------------------------------------------------------------
	//  Concealed section field
	// ------------------------------------------------------------------

	public function testConcealedSectionFieldIsProtected(): void
	{
		$item                       = self::createItem('001');
		$item->details->loginFields = [
			self::createLoginField('user', 'username', 'T', 'username'),
			self::createLoginField('pass', 'password', 'P', 'password'),
		];

		$section        = new Section();
		$section->title = 'Secrets';
		$section->name  = 'secrets_section';

		$field             = new SectionField();
		$field->title      = 'API Key';
		$field->id         = 'api_key';
		$field->valueType  = 'concealed';
		$field->value      = 'super-secret-key';
		$field->guarded    = true;
		$section->fields[] = $field;

		$item->details->sections = [$section];

		$entry = $this->mapper->mapItem($item, $this->database);

		self::assertArrayHasKey('API Key', $entry->customFields);
		self::assertSame('super-secret-key', $entry->customFields['API Key']['value']);
		self::assertTrue($entry->customFields['API Key']['protected']);
	}

	// ------------------------------------------------------------------
	//  Empty section field skipped
	// ------------------------------------------------------------------

	public function testEmptyValueAndTitleFieldIsSkipped(): void
	{
		$item                       = self::createItem('001');
		$item->details->loginFields = [];

		$section        = new Section();
		$section->title = '';
		$section->name  = '';

		$field             = new SectionField();
		$field->title      = '';
		$field->id         = 'empty_field';
		$field->valueType  = 'string';
		$field->value      = '';
		$field->guarded    = false;
		$section->fields[] = $field;

		$item->details->sections = [$section];

		$entry = $this->mapper->mapItem($item, $this->database);

		// The empty field should be skipped
		self::assertArrayNotHasKey('field_empty_field', $entry->customFields);
	}

	// ------------------------------------------------------------------
	//  Helpers
	// ------------------------------------------------------------------

	private static function createItem(string $categoryUuid): Item
	{
		$item               = new Item();
		$item->uuid         = 'test-uuid-1234';
		$item->categoryUuid = $categoryUuid;
		$item->createdAt    = 1609459200;
		$item->updatedAt    = 1609545600;
		$item->state        = 'active';

		$item->overview        = new Overview();
		$item->overview->title = 'Test Item';
		$item->overview->url   = 'https://example.com';
		$item->overview->tags  = ['tag1', 'tag2'];

		$item->details             = new Details();
		$item->details->notesPlain = 'Some notes';

		return $item;
	}

	private static function createLoginField(
		string $value,
		string $name,
		string $fieldType,
		string $designation,
	): LoginField
	{
		$field              = new LoginField();
		$field->value       = $value;
		$field->name        = $name;
		$field->fieldType   = $fieldType;
		$field->designation = $designation;

		return $field;
	}
}
