<?php
/*
 * @package   1pux2kdbx
 * @copyright Copyright (c) 2026 Nicholas K. Dionysopoulos
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GNU General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Dionysopoulos\PuxToKdbx\OnePux;

use Dionysopoulos\PuxToKdbx\OnePux\Model\Export;
use RuntimeException;
use ZipArchive;

final class Reader
{
	private ZipArchive $zip;

	/** @var string[] */
	private array $warnings = [];

	public function __construct(string $filePath)
	{
		if (!file_exists($filePath))
		{
			throw new RuntimeException(
				sprintf('File not found: %s', $filePath),
			);
		}

		$this->zip = new ZipArchive();
		$result    = $this->zip->open($filePath, ZipArchive::RDONLY);

		if ($result !== true)
		{
			throw new RuntimeException(
				sprintf('Failed to open ZIP archive: %s (error code: %d)', $filePath, $result),
			);
		}
	}

	public function __destruct()
	{
		if (isset($this->zip) && $this->zip->count() >= 0)
		{
			$this->zip->close();
		}
	}

	public function read(): Export
	{
		$json = $this->zip->getFromName('export.data');

		if ($json === false)
		{
			throw new RuntimeException('The archive does not contain an export.data file');
		}

		$data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

		return Export::fromArray($data);
	}

	/**
	 * Read export.attributes JSON and return the version info array.
	 *
	 * @return array<string, mixed>
	 */
	public function getVersion(): array
	{
		$json = $this->zip->getFromName('export.attributes');

		if ($json === false)
		{
			$this->warnings[] = 'The archive does not contain an export.attributes file';

			return [];
		}

		$data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

		$version = (int) ($data['version'] ?? 0);

		if ($version > 3)
		{
			$this->warnings[] = sprintf(
				'Unknown 1PUX export version: %d. This tool supports up to version 3. Results may be unreliable.',
				$version,
			);
		}

		return $data;
	}

	/**
	 * Read a file attachment from the ZIP archive.
	 *
	 * @param   string  $documentId  The document ID (file name within files/ directory)
	 *
	 * @return string|null Raw file bytes, or null if not found
	 */
	public function getAttachment(string $documentId): ?string
	{
		$content = $this->zip->getFromName('files/' . $documentId);

		if ($content === false)
		{
			return null;
		}

		return $content;
	}

	/**
	 * @return string[]
	 */
	public function getWarnings(): array
	{
		return $this->warnings;
	}
}
