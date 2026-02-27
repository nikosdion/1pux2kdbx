<?php
/*
 * @package   1pux2kdbx
 * @copyright Copyright (c) 2026 Nicholas K. Dionysopoulos
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GNU General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Dionysopoulos\PuxToKdbx\Converter;

final class TotpMapper
{
	/**
	 * Map an otpauth:// URI to KeePass TimeOtp custom fields.
	 *
	 * @return array<string, array{value: string, protected: bool}>
	 */
	public static function mapTotp(string $otpauthUri): array
	{
		$parsed = parse_url($otpauthUri);

		if ($parsed === false || !isset($parsed['scheme']) || $parsed['scheme'] !== 'otpauth')
		{
			return ['otp' => ['value' => $otpauthUri, 'protected' => true]];
		}

		$query = $parsed['query'] ?? '';
		parse_str($query, $params);

		$secret = $params['secret'] ?? null;

		if ($secret === null || $secret === '')
		{
			return ['otp' => ['value' => $otpauthUri, 'protected' => true]];
		}

		$algorithm = strtoupper((string) ($params['algorithm'] ?? 'SHA1'));
		$digits    = (string) ($params['digits'] ?? '6');
		$period    = (string) ($params['period'] ?? '30');

		return [
			'TimeOtp-Secret-Base32' => ['value' => (string) $secret, 'protected' => true],
			'TimeOtp-Algorithm'     => ['value' => $algorithm, 'protected' => false],
			'TimeOtp-Length'        => ['value' => $digits, 'protected' => false],
			'TimeOtp-Period'        => ['value' => $period, 'protected' => false],
		];
	}
}
