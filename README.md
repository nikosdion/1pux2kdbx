# 1pux2kdbx

Convert 1Password `.1pux` exports to KeePass `.kdbx` files.

This utility reads 1Password `.1pux` exports and converts them to KeePass `.kdbx` files, preserving the structure and data integrity of the original 1Password vaults. The result is a KDBX 3.1 file with AES-256-CBC encryption, AES KDF, Salsa20 inner stream cipher, and gzip compression. Compatible with KeePass 2.x, KeePassXC, KeePassDX, Keepass2Android, and other KDBX-compatible applications.

## Requirements

- PHP 8.5+
- Requires the PHP versions openssl, zip, json, dom, zlib, and mbstring to be installed and enabled.

## Installation

Clone the repository and install dependencies:

```bash
git clone https://github.com/nikosdion/1pux2kdbx.git
cd 1pux2kdbx
composer install
```

## Usage

```bash
bin/convert input.1pux output.kdbx
```

You will be prompted for a password to protect the KDBX file.

### Options

| Option | Description | Default |
|--------|-------------|---------|
| `-p`, `--password` | KDBX password (prompted if omitted) | — |
| `--kdf-rounds` | AES KDF transformation rounds | 60000 |
| `--max-attachment-size` | Maximum attachment size in MB | 10 |
| `--database-name` | Database name (defaults to 1Password account name) | — |

### Examples

```bash
# Interactive password prompt
bin/convert export.1pux passwords.kdbx

# Password via option
bin/convert export.1pux passwords.kdbx -p 'my-secret'

# Custom KDF rounds and attachment limit
bin/convert export.1pux passwords.kdbx --kdf-rounds 120000 --max-attachment-size 25
```

## What Gets Converted

- Login credentials (username, password, URLs)
- TOTP / two-factor secrets
- Secure notes
- Custom fields and sections
- File attachments (up to the configured size limit)
- Vault structure (each 1Password vault becomes a KeePass group)

## Running Tests

This project comes with unit tests. The unit tests use PHPUnit. You can run the test suite through Composer:

```bash
composer test
```

## Why does this exist

I am fully aware that KeePass itself can import 1PUX files into a KDBX file. However, I only needed the KDBX file as an intermediate file to import to a non-KeePass password manager without having to install KeePass and its litany of dependencies on my Linux system.

## Generative AI code-assistance statement

This project makes use of generative AI code assistants under the strict supervision of an experienced human developer.

## Copyright statement and license

1pux2kdbx - Convert 1Password .1pux exports to KeePass .kdbx files.
Copyright (C) 2026  Nicholas K. Dionysopoulos

This program is free software: you can redistribute it and/or modify
it under the terms of the GNU General Public License as published by
the Free Software Foundation, either version 3 of the License, or
(at your option) any later version.

This program is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
GNU General Public License for more details.

You should have received [a copy of the GNU General Public License](LICENSE.txt)
along with this program.  If not, see <http://www.gnu.org/licenses/>.
