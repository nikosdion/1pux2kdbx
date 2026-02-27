<?php
/*
 * @package   1pux2kdbx
 * @copyright Copyright (c) 2026 Nicholas K. Dionysopoulos
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GNU General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Dionysopoulos\PuxToKdbx\OnePux\Model;

final class Overview
{
	public string $title = '';

	public string $subtitle = '';

	public string $url = '';

	/** @var array<int, array{label: string, url: string}> */
	public array $urls = [];

	/** @var string[] */
	public array $tags = [];

	public string $ainfo = '';

	public float $pbe = 0.0;

	public bool $pgrng = false;

	public static function fromArray(array $data): self
	{
		$overview = new self();

		$overview->title    = (string) ($data['title'] ?? '');
		$overview->subtitle = (string) ($data['subtitle'] ?? '');
		$overview->url      = (string) ($data['url'] ?? '');
		$overview->urls     = $data['urls'] ?? [];
		$overview->tags     = $data['tags'] ?? [];
		$overview->ainfo    = (string) ($data['ainfo'] ?? '');
		$overview->pbe      = (float) ($data['pbe'] ?? 0.0);
		$overview->pgrng    = (bool) ($data['pgrng'] ?? false);

		return $overview;
	}
}
