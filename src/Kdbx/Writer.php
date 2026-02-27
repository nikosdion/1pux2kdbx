<?php
/*
 * @package   1pux2kdbx
 * @copyright Copyright (c) 2026 Nicholas K. Dionysopoulos
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GNU General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Dionysopoulos\PuxToKdbx\Kdbx;

use Dionysopoulos\PuxToKdbx\Kdbx\Crypto\CompositeKey;

/**
 * Orchestrate the full KDBX3 write pipeline.
 *
 * Takes XML content (already built), a password, and an output path.
 * Produces a valid .kdbx file.
 */
final class Writer
{
	/**
	 * Write a KDBX3 file.
	 *
	 * Steps:
	 *  1. Derive a master key via CompositeKey
	 *  2. GZip-compress the XML content
	 *  3. Prepend stream start bytes to compressed data
	 *  4. Encode as a hashed block stream
	 *  5. AES-256-CBC encrypt with PKCS7 padding
	 *  6. Concatenate header binary and the encrypted payload
	 *  7. Write to the output file
	 *
	 * @param   string       $xmlContent  XML database content
	 * @param   string       $password    Database password
	 * @param   string       $outputPath  Path to write the .kdbx file
	 * @param   Header|null  $header      Optional pre-built header (generated if null)
	 */
	public function write(string $xmlContent, string $password, string $outputPath, ?Header $header = null): void
	{
		$header ??= new Header();

		// Derive the master key
		$compositeKey = new CompositeKey($password);
		$masterKey    = $compositeKey->getMasterKey(
			$header->getMasterSeed(),
			$header->getTransformSeed(),
			$header->getKdfRounds(),
		);

		// GZip compress the XML content
		$compressed = gzencode($xmlContent);

		// Encode the compressed data as a hashed block stream
		$hashedBlocks = HashedBlockEncoder::encode($compressed);

		// Prepend the stream start bytes (outside the hashed block stream)
		$payload = $header->getStreamStartBytes() . $hashedBlocks;

		// AES-256-CBC encrypt with PKCS7 padding
		$encrypted = openssl_encrypt(
			$payload,
			'aes-256-cbc',
			$masterKey,
			OPENSSL_RAW_DATA,
			$header->getEncryptionIV(),
		);

		// Concatenate the header and the encrypted payload
		$output = $header->toBinary() . $encrypted;

		// Write to the output file
		file_put_contents($outputPath, $output);
	}
}
