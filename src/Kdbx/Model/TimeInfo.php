<?php
/*
 * @package   1pux2kdbx
 * @copyright Copyright (c) 2026 Nicholas K. Dionysopoulos
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GNU General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Dionysopoulos\PuxToKdbx\Kdbx\Model;

use DateTimeImmutable;

final class TimeInfo
{
	public function __construct(
		public readonly DateTimeImmutable $creationTime,
		public readonly DateTimeImmutable $lastModificationTime,
		public readonly DateTimeImmutable $lastAccessTime,
		public readonly ?DateTimeImmutable $expiryTime = null,
		public readonly bool $expires = false,
	) {}

	public static function fromTimestamps(?int $createdAt, ?int $updatedAt): self
	{
		$now = new DateTimeImmutable();

		$creation = $createdAt !== null
			? (new DateTimeImmutable())->setTimestamp($createdAt)
			: $now;

		$modification = $updatedAt !== null
			? (new DateTimeImmutable())->setTimestamp($updatedAt)
			: $now;

		return new self(
			creationTime: $creation,
			lastModificationTime: $modification,
			lastAccessTime: $now,
		);
	}
}
