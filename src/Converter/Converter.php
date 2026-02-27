<?php
/*
 * @package   1pux2kdbx
 * @copyright Copyright (c) 2026 Nicholas K. Dionysopoulos
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GNU General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Dionysopoulos\PuxToKdbx\Converter;

use Dionysopoulos\PuxToKdbx\Kdbx\Header;
use Dionysopoulos\PuxToKdbx\Kdbx\Model\Database;
use Dionysopoulos\PuxToKdbx\Kdbx\Model\Group;
use Dionysopoulos\PuxToKdbx\Kdbx\Writer;
use Dionysopoulos\PuxToKdbx\Kdbx\Xml\KdbxXmlWriter;
use Dionysopoulos\PuxToKdbx\OnePux\Reader;

final class Converter
{
	private readonly int $kdfRounds;

	private readonly int $maxAttachmentSizeMb;

	private readonly ?string $databaseName;

	/**
	 * @param   array{kdfRounds?: int, maxAttachmentSizeMb?: int, databaseName?: ?string}  $options
	 */
	public function __construct(
		private readonly string $inputPath,
		private readonly string $outputPath,
		private readonly string $password,
		array $options = [],
	)
	{
		$this->kdfRounds           = $options['kdfRounds'] ?? 60000;
		$this->maxAttachmentSizeMb = $options['maxAttachmentSizeMb'] ?? 10;
		$this->databaseName        = $options['databaseName'] ?? null;
	}

	/**
	 * Perform the 1PUX to KDBX conversion.
	 *
	 * @return array{items: int, attachments: int, warnings: string[]}
	 */
	public function convert(): array
	{
		$reader = new Reader($this->inputPath);
		$export = $reader->read();

		// Check version, collect warnings
		$reader->getVersion();
		$allWarnings = $reader->getWarnings();

		// Create mappers
		$attachmentMapper = new AttachmentMapper($reader, $this->maxAttachmentSizeMb);
		$itemMapper       = new ItemMapper($attachmentMapper);

		// Determine database name
		$dbName = $this->databaseName;

		if ($dbName === null && $export->accounts !== [])
		{
			$dbName = $export->accounts[0]->name;
		}

		$dbName ??= '1Password Export';

		$database = new Database($dbName);

		$itemCount       = 0;
		$attachmentCount = 0;

		foreach ($export->accounts as $account)
		{
			foreach ($account->vaults as $vault)
			{
				$group = new Group($vault->name);

				foreach ($vault->items as $item)
				{
					$entry            = $itemMapper->mapItem($item, $database);
					$group->entries[] = $entry;
					$itemCount++;

					if ($entry->binaries !== [])
					{
						$attachmentCount += count($entry->binaries);
					}
				}

				$database->rootGroup->groups[] = $group;
			}
		}

		// Collect mapper warnings
		$allWarnings = array_merge($allWarnings, $attachmentMapper->getWarnings(), $itemMapper->getWarnings());

		// Generate XML
		$header     = new Header($this->kdfRounds);
		$xmlWriter  = new KdbxXmlWriter();
		$xmlContent = $xmlWriter->generate($database, $header->getRandomStreamKey());

		// Write KDBX file
		$writer = new Writer();
		$writer->write($xmlContent, $this->password, $this->outputPath, $header);

		return [
			'items'       => $itemCount,
			'attachments' => $attachmentCount,
			'warnings'    => $allWarnings,
		];
	}
}
