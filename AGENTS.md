# AGENTS.md

## Project Overview

CLI tool that converts 1Password `.1pux` exports to KeePass `.kdbx` files. Written in PHP 8.5 with Symfony Console 7. The KDBX 3.1 writer is implemented from scratch — there is no external KDBX library.

## Architecture

```
bin/convert              Entry point (Symfony Console single-command app)
src/
  Command/               Symfony Console command
  Converter/             Orchestrator, field/item/TOTP/attachment mappers
  Kdbx/
    Crypto/              Salsa20, AES KDF, CompositeKey (pure PHP + openssl)
    Model/               Database, Group, Entry, TimeInfo, Attachment
    Xml/                 KdbxXmlWriter (two-pass DOM: build tree, then encrypt)
    Writer.php           Full pipeline: compress → hashed blocks → AES encrypt → write
  OnePux/
    Model/               9 model classes matching 1PUX JSON structure
    Reader.php           ZipArchive-based reader
tests/
  Converter/             Converter and mapper tests
  Kdbx/                  Crypto and XML writer tests
  OnePux/                Reader and model tests
  fixtures/              Test data files
```

**Namespace**: `Dionysopoulos\PuxToKdbx\` → `src/`
**Test namespace**: `Dionysopoulos\PuxToKdbx\Tests\` → `tests/`

## Coding Conventions

- **PHP 8.5** — use modern language features freely.
- `declare(strict_types=1)` in every file.
- **All classes are `final`.**
- **Readonly properties and constructor promotion** for immutable state.
- All properties and parameters are fully typed. No `mixed` types. Use PHPDoc `@var`/`@param` for array item types (e.g., `/** @var string[] */`).
- PSR-12 style with **tabs for indentation**.
- Opening braces on the same line.

## Testing Conventions

- PHPUnit 12 with modern attributes (`#[CoversClass(...)]`).
- Test class naming: `FooTest` in namespace mirroring source.
- Test method naming: `testDescriptiveActionExpectation()`.
- Use `self::assertSame()`, `self::assertTrue()`, etc. — not `$this->assert*()`.
- Always provide a descriptive message as the last argument to assertions.
- Helper methods (e.g., `createItem()`) preferred over data providers for test fixture setup.
- Run tests: `composer test` or `vendor/bin/phpunit`.

## Critical Domain Knowledge

**Salsa20 stream cipher**: The encryption stream must be maintained across ALL `Protected="True"` values in XML document order. Resetting or reordering the stream will corrupt the output. Tests verify stream synchronisation — do not skip them.

**KDBX UUIDs**: 16 random bytes, base64-encoded. These are NOT RFC 4122 UUIDs.

**KeePass TOTP fields**: `TimeOtp-Secret-Base32`, `TimeOtp-Algorithm`, `TimeOtp-Length`, `TimeOtp-Period`.

**Extra URLs**: Stored as `KP2A_URL_1`, `KP2A_URL_2`, etc.

**Flat group mapping**: 1PUX vaults map to KDBX groups with no artificial sub-hierarchy.

## Dependencies

Runtime: PHP 8.5, ext-openssl, ext-zip, ext-json, ext-dom, ext-zlib, ext-mbstring, symfony/console ^7.0.
Dev: phpunit/phpunit ^12.0.

## Common Tasks

| Task | Command |
|------|---------|
| Install deps | `composer install` |
| Run tests | `composer test` |
| Run single test | `vendor/bin/phpunit --filter TestMethodName` |
| Convert a file | `bin/convert input.1pux output.kdbx` |
