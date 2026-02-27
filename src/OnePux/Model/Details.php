<?php
/*
 * @package   1pux2kdbx
 * @copyright Copyright (c) 2026 Nicholas K. Dionysopoulos
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GNU General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Dionysopoulos\PuxToKdbx\OnePux\Model;

final class Details
{
	/** @var LoginField[] */
	public array $loginFields = [];

	/** @var Section[] */
	public array $sections = [];

	public string $notesPlain = '';

	/** @var array<int, array{value: string, time: int}> */
	public array $passwordHistory = [];

	public string $password = '';

	/** @var array{fileName: string, documentId: string, decryptedSize: int}|null */
	public ?array $documentAttributes = null;

	public static function fromArray(array $data): self
	{
		$details = new self();

		$details->loginFields = array_map(
			static fn(array $fieldData): LoginField => LoginField::fromArray($fieldData),
			$data['loginFields'] ?? [],
		);

		$details->sections = array_map(
			static fn(array $sectionData): Section => Section::fromArray($sectionData),
			$data['sections'] ?? [],
		);

		$details->notesPlain         = (string) ($data['notesPlain'] ?? '');
		$details->passwordHistory    = $data['passwordHistory'] ?? [];
		$details->password           = (string) ($data['password'] ?? '');
		$details->documentAttributes = $data['documentAttributes'] ?? null;

		return $details;
	}
}
