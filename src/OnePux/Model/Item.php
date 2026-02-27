<?php
/*
 * @package   1pux2kdbx
 * @copyright Copyright (c) 2026 Nicholas K. Dionysopoulos
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GNU General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Dionysopoulos\PuxToKdbx\OnePux\Model;

final class Item
{
	public string $uuid = '';

	public int $favIndex = 0;

	public int $createdAt = 0;

	public int $updatedAt = 0;

	public string $state = '';

	public string $categoryUuid = '';

	public Overview $overview;

	public Details $details;

	public function __construct()
	{
		$this->overview = new Overview();
		$this->details  = new Details();
	}

	public static function fromArray(array $data): self
	{
		$item = new self();

		$item->uuid         = (string) ($data['uuid'] ?? '');
		$item->favIndex     = (int) ($data['favIndex'] ?? 0);
		$item->createdAt    = (int) ($data['createdAt'] ?? 0);
		$item->updatedAt    = (int) ($data['updatedAt'] ?? 0);
		$item->state        = (string) ($data['state'] ?? '');
		$item->categoryUuid = (string) ($data['categoryUuid'] ?? '');

		if (isset($data['overview']) && is_array($data['overview']))
		{
			$item->overview = Overview::fromArray($data['overview']);
		}

		if (isset($data['details']) && is_array($data['details']))
		{
			$item->details = Details::fromArray($data['details']);
		}

		return $item;
	}
}
