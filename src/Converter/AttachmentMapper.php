<?php
/*
 * @package   1pux2kdbx
 * @copyright Copyright (c) 2026 Nicholas K. Dionysopoulos
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GNU General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Dionysopoulos\PuxToKdbx\Converter;

use Dionysopoulos\PuxToKdbx\Kdbx\Model\Database;
use Dionysopoulos\PuxToKdbx\Kdbx\Model\EntryBinary;
use Dionysopoulos\PuxToKdbx\OnePux\Reader;

final class AttachmentMapper
{
	/** @var string[] */
	private array $warnings = [];

	public function __construct(
		private readonly Reader $reader,
		private readonly int $maxSizeMb = 10,
	) {}

	/**
	 * Map a 1PUX document attachment to a KDBX binary entry.
	 *
	 * @param   array{fileName: string, documentId: string, decryptedSize: int}  $docAttributes
	 */
	public function mapAttachment(array $docAttributes, Database $database): ?EntryBinary
	{
		$documentId = $docAttributes['documentId'];
		$fileName   = $docAttributes['fileName'];

		$data = $this->reader->getAttachment($documentId);

		if ($data === null)
		{
			$this->warnings[] = sprintf(
				'Attachment "%s" (document ID: %s) not found in archive.',
				$fileName,
				$documentId,
			);

			return null;
		}

		$maxBytes = $this->maxSizeMb * 1024 * 1024;

		if (strlen($data) > $maxBytes)
		{
			$this->warnings[] = sprintf(
				'Attachment "%s" (document ID: %s) exceeds maximum size of %d MB; skipped.',
				$fileName,
				$documentId,
				$this->maxSizeMb,
			);

			return null;
		}

		$database->binaries[] = $data;

		return new EntryBinary($fileName, count($database->binaries) - 1);
	}

	/**
	 * @return string[]
	 */
	public function getWarnings(): array
	{
		return $this->warnings;
	}
}
