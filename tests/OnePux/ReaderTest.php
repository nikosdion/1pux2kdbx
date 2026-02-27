<?php
/*
 * @package   1pux2kdbx
 * @copyright Copyright (c) 2026 Nicholas K. Dionysopoulos
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GNU General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Dionysopoulos\PuxToKdbx\Tests\OnePux;

use Dionysopoulos\PuxToKdbx\OnePux\Model\Account;
use Dionysopoulos\PuxToKdbx\OnePux\Model\Details;
use Dionysopoulos\PuxToKdbx\OnePux\Model\Export;
use Dionysopoulos\PuxToKdbx\OnePux\Model\Item;
use Dionysopoulos\PuxToKdbx\OnePux\Model\LoginField;
use Dionysopoulos\PuxToKdbx\OnePux\Model\Overview;
use Dionysopoulos\PuxToKdbx\OnePux\Model\Section;
use Dionysopoulos\PuxToKdbx\OnePux\Model\SectionField;
use Dionysopoulos\PuxToKdbx\OnePux\Model\Vault;
use Dionysopoulos\PuxToKdbx\OnePux\Reader;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use ZipArchive;

final class ReaderTest extends TestCase
{
	private string $fixturePath;

	private const string DUMMY_ATTACHMENT_CONTENT = 'This is a dummy attachment file content.';

	protected function setUp(): void
	{
		$this->fixturePath = dirname(__DIR__) . '/fixtures/1pux_test_fixture_' . uniqid() . '.1pux';

		$this->createFixture();
	}

	protected function tearDown(): void
	{
		if (file_exists($this->fixturePath))
		{
			unlink($this->fixturePath);
		}
	}

	#[Test]
	public function testReadBasicExport(): void
	{
		$reader = new Reader($this->fixturePath);
		$export = $reader->read();

		// Verify export structure
		self::assertInstanceOf(Export::class, $export);
		self::assertCount(1, $export->accounts);

		// Verify account
		$account = $export->accounts[0];
		self::assertInstanceOf(Account::class, $account);
		self::assertSame('Test User', $account->name);
		self::assertSame('test@example.com', $account->email);
		self::assertSame('account-uuid-1234', $account->uuid);
		self::assertCount(1, $account->vaults);

		// Verify vault
		$vault = $account->vaults[0];
		self::assertInstanceOf(Vault::class, $vault);
		self::assertSame('vault-uuid-5678', $vault->uuid);
		self::assertSame('Personal', $vault->name);
		self::assertCount(1, $vault->items);

		// Verify item
		$item = $vault->items[0];
		self::assertInstanceOf(Item::class, $item);
		self::assertSame('item-uuid-abcd', $item->uuid);
		self::assertSame(1, $item->favIndex);
		self::assertSame(1609459200, $item->createdAt);
		self::assertSame(1609545600, $item->updatedAt);
		self::assertSame('active', $item->state);
		self::assertSame('001', $item->categoryUuid);

		// Verify overview
		$overview = $item->overview;
		self::assertInstanceOf(Overview::class, $overview);
		self::assertSame('My Login', $overview->title);
		self::assertSame('user@example.com', $overview->subtitle);
		self::assertSame('https://example.com', $overview->url);
		self::assertCount(1, $overview->urls);
		self::assertSame('https://example.com/login', $overview->urls[0]['url']);
		self::assertSame('Login Page', $overview->urls[0]['label']);
		self::assertSame(['web', 'personal'], $overview->tags);
		self::assertSame('user@example.com', $overview->ainfo);
		self::assertSame(78.5, $overview->pbe);
		self::assertTrue($overview->pgrng);

		// Verify details
		$details = $item->details;
		self::assertInstanceOf(Details::class, $details);
		self::assertSame('This is a note for the login item.', $details->notesPlain);
		self::assertCount(2, $details->loginFields);

		// Verify login fields
		$usernameField = $details->loginFields[0];
		self::assertInstanceOf(LoginField::class, $usernameField);
		self::assertSame('user@example.com', $usernameField->value);
		self::assertSame('username', $usernameField->name);
		self::assertSame('T', $usernameField->fieldType);
		self::assertSame('username', $usernameField->designation);

		$passwordField = $details->loginFields[1];
		self::assertInstanceOf(LoginField::class, $passwordField);
		self::assertSame('s3cretP@ssw0rd!', $passwordField->value);
		self::assertSame('password', $passwordField->name);
		self::assertSame('P', $passwordField->fieldType);
		self::assertSame('password', $passwordField->designation);

		// Verify sections
		self::assertCount(1, $details->sections);
		$section = $details->sections[0];
		self::assertInstanceOf(Section::class, $section);
		self::assertSame('Custom Section', $section->title);
		self::assertSame('section_1', $section->name);
		self::assertCount(2, $section->fields);

		// Verify text section field
		$textField = $section->fields[0];
		self::assertInstanceOf(SectionField::class, $textField);
		self::assertSame('Custom Note', $textField->title);
		self::assertSame('field_1', $textField->id);
		self::assertSame('Some custom text', $textField->value);
		self::assertSame('string', $textField->valueType);
		self::assertSame(0, $textField->indexAtSource);
		self::assertFalse($textField->guarded);

		// Verify concealed section field
		$concealedField = $section->fields[1];
		self::assertInstanceOf(SectionField::class, $concealedField);
		self::assertSame('Secret Key', $concealedField->title);
		self::assertSame('field_2', $concealedField->id);
		self::assertSame('hidden-api-key-value', $concealedField->value);
		self::assertSame('concealed', $concealedField->valueType);
		self::assertSame(1, $concealedField->indexAtSource);
		self::assertTrue($concealedField->guarded);
	}

	#[Test]
	public function testGetVersion(): void
	{
		$reader  = new Reader($this->fixturePath);
		$version = $reader->getVersion();

		self::assertSame(3, $version['version']);
		self::assertEmpty($reader->getWarnings());
	}

	#[Test]
	public function testGetAttachment(): void
	{
		$reader = new Reader($this->fixturePath);

		$content = $reader->getAttachment('dummy-doc-id-1234');
		self::assertSame(self::DUMMY_ATTACHMENT_CONTENT, $content);

		// Non-existent attachment returns null
		$missing = $reader->getAttachment('nonexistent-id');
		self::assertNull($missing);
	}

	#[Test]
	public function testInvalidZip(): void
	{
		$invalidPath = dirname(__DIR__) . '/fixtures/invalid_test_' . uniqid() . '.1pux';
		file_put_contents($invalidPath, 'This is not a ZIP file.');

		try
		{
			$this->expectException(RuntimeException::class);
			new Reader($invalidPath);
		}
		finally
		{
			if (file_exists($invalidPath))
			{
				unlink($invalidPath);
			}
		}
	}

	private function createFixture(): void
	{
		$exportData = [
			'accounts' => [
				[
					'attrs'  => [
						'name'  => 'Test User',
						'email' => 'test@example.com',
						'uuid'  => 'account-uuid-1234',
					],
					'vaults' => [
						[
							'attrs' => [
								'uuid' => 'vault-uuid-5678',
								'name' => 'Personal',
							],
							'items' => [
								[
									'uuid'         => 'item-uuid-abcd',
									'favIndex'     => 1,
									'createdAt'    => 1609459200,
									'updatedAt'    => 1609545600,
									'state'        => 'active',
									'categoryUuid' => '001',
									'overview'     => [
										'title'    => 'My Login',
										'subtitle' => 'user@example.com',
										'url'      => 'https://example.com',
										'urls'     => [
											[
												'label' => 'Login Page',
												'url'   => 'https://example.com/login',
											],
										],
										'tags'     => ['web', 'personal'],
										'ainfo'    => 'user@example.com',
										'pbe'      => 78.5,
										'pgrng'    => true,
									],
									'details'      => [
										'loginFields'     => [
											[
												'value'       => 'user@example.com',
												'name'        => 'username',
												'fieldType'   => 'T',
												'designation' => 'username',
												'id'          => '',
											],
											[
												'value'       => 's3cretP@ssw0rd!',
												'name'        => 'password',
												'fieldType'   => 'P',
												'designation' => 'password',
												'id'          => '',
											],
										],
										'sections'        => [
											[
												'title'  => 'Custom Section',
												'name'   => 'section_1',
												'fields' => [
													[
														'title'         => 'Custom Note',
														'id'            => 'field_1',
														'value'         => [
															'string' => 'Some custom text',
														],
														'indexAtSource' => 0,
														'guarded'       => false,
													],
													[
														'title'         => 'Secret Key',
														'id'            => 'field_2',
														'value'         => [
															'concealed' => 'hidden-api-key-value',
														],
														'indexAtSource' => 1,
														'guarded'       => false,
													],
												],
											],
										],
										'notesPlain'      => 'This is a note for the login item.',
										'passwordHistory' => [],
									],
								],
							],
						],
					],
				],
			],
		];

		$exportAttributes = [
			'version' => 3,
		];

		$zip    = new ZipArchive();
		$result = $zip->open($this->fixturePath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

		if ($result !== true)
		{
			self::fail('Could not create test fixture ZIP file');
		}

		$zip->addFromString('export.data', json_encode($exportData, JSON_THROW_ON_ERROR));
		$zip->addFromString('export.attributes', json_encode($exportAttributes, JSON_THROW_ON_ERROR));
		$zip->addFromString('files/dummy-doc-id-1234', self::DUMMY_ATTACHMENT_CONTENT);
		$zip->close();
	}
}
