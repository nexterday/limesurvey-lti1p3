<?php

/**
 * This file is part of the LTI 1.3 tool for LimeSurvey.
 *
 * @author    Nexterday <https://github.com/nexterday>
 * @copyright 2026 Nexterday
 * @license   GPL-3.0-or-later, see the file LICENSE
 */

declare(strict_types=1);

namespace Nexterday\LimeSurvey\Lti1p3\Platform;

use Nexterday\LimeSurvey\Lti1p3\Security\Hash;
use Nexterday\LimeSurvey\Lti1p3\Security\UrlGuard;

/**
 * A learning platform that may open surveys.
 */
final class Platform
{
    public function __construct(
        public readonly ?int $id,
        public readonly string $name,
        public readonly string $issuer,
        public readonly string $clientId,
        public readonly string $authLoginUrl,
        public readonly string $authTokenUrl,
        public readonly string $jwksUrl,
        public readonly string $authAudience = '',
        public readonly bool $enabled = true
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            isset($row['id']) ? (int) $row['id'] : null,
            (string) $row['name'],
            (string) $row['issuer'],
            (string) $row['client_id'],
            (string) $row['auth_login_url'],
            (string) $row['auth_token_url'],
            (string) $row['jwks_url'],
            (string) ($row['auth_audience'] ?? ''),
            (bool) (int) ($row['enabled'] ?? 1)
        );
    }

    /**
     * @return array<string, string|int>
     */
    public function toRow(): array
    {
        return [
            'name' => $this->name,
            'issuer' => $this->issuer,
            'client_id' => $this->clientId,
            'lookup_hash' => self::lookupHash($this->issuer, $this->clientId),
            'auth_login_url' => $this->authLoginUrl,
            'auth_token_url' => $this->authTokenUrl,
            'jwks_url' => $this->jwksUrl,
            'auth_audience' => $this->authAudience,
            'enabled' => $this->enabled ? 1 : 0,
        ];
    }

    public static function lookupHash(string $issuer, string $clientId): string
    {
        return Hash::of($issuer, $clientId);
    }

    /**
     * @return list<string> names of the fields that are missing or invalid
     */
    public function invalidFields(): array
    {
        $invalid = [];
        if (trim($this->name) === '' || mb_strlen($this->name) > 191) {
            $invalid[] = 'name';
        }
        if (trim($this->issuer) === '' || strlen($this->issuer) > 1000) {
            $invalid[] = 'issuer';
        }
        if (trim($this->clientId) === '' || strlen($this->clientId) > 255) {
            $invalid[] = 'client_id';
        }
        foreach (['auth_login_url' => $this->authLoginUrl, 'auth_token_url' => $this->authTokenUrl, 'jwks_url' => $this->jwksUrl] as $field => $url) {
            if (strlen($url) > 2000 || !UrlGuard::isHttpsUrl($url)) {
                $invalid[] = $field;
            }
        }
        return $invalid;
    }
}
