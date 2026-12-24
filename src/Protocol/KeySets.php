<?php

/**
 * This file is part of the LTI 1.3 tool for LimeSurvey.
 *
 * @author    Nexterday <https://github.com/nexterday>
 * @copyright 2026 Nexterday
 * @license   GPL-3.0-or-later, see the file LICENSE
 */

declare(strict_types=1);

namespace Nexterday\LimeSurvey\Lti1p3\Protocol;

use Firebase\JWT\JWK;
use Firebase\JWT\Key;
use Nexterday\LimeSurvey\Lti1p3\Http\HttpClient;
use Nexterday\LimeSurvey\Lti1p3\Http\HttpException;
use Nexterday\LimeSurvey\Lti1p3\Platform\Platform;
use Nexterday\LimeSurvey\Lti1p3\Storage\CacheStore;
use Throwable;

/**
 * Public keys of the platforms.
 */
final class KeySets
{
    private const LIFETIME = 3600;
    private const MAX_SIZE = 262144;
    private const MIN_REFRESH_INTERVAL = 60;
    private const PAUSE_AFTER_FAILURE = 10;
    private const EC_ALGORITHMS = ['P-256' => 'ES256', 'P-384' => 'ES384'];

    public function __construct(private HttpClient $http, private CacheStore $cache)
    {
    }

    /**
     * Finds the key for a signature. An unknown key ID reloads the set, but not more than once a minute.
     */
    public function find(Platform $platform, string $kid, string $algorithm): Key
    {
        $cacheKey = 'jwks ' . $platform->jwksUrl;
        $cached = $this->cache->get($cacheKey);
        if ($cached !== null) {
            $key = $this->select($cached, $kid, $algorithm);
            if ($key !== null) {
                return $key;
            }
            if ((int) $this->cache->age($cacheKey) < self::MIN_REFRESH_INTERVAL) {
                throw new LtiException('unknown_key');
            }
        }
        // Without this pause, anybody could make LimeSurvey ask an unreachable platform again and again.
        $pause = 'jwks pause ' . $platform->jwksUrl;
        $failure = $this->cache->get($pause);
        if ($failure !== null) {
            throw new LtiException('keyset_unreachable', $failure);
        }
        try {
            $set = $this->load($platform);
        } catch (LtiException $e) {
            $this->cache->set($pause, $e->getMessage(), self::PAUSE_AFTER_FAILURE);
            throw $e;
        }
        if (self::countUsable($set) === 0) {
            $this->cache->set($pause, 'no key', self::PAUSE_AFTER_FAILURE);
        }
        return $this->select($set, $kid, $algorithm) ?? throw new LtiException('unknown_key');
    }

    /**
     * Number of keys the platform publishes right now.
     */
    public function count(Platform $platform): int
    {
        return self::countUsable($this->load($platform));
    }

    private static function countUsable(string $json): int
    {
        $set = json_decode($json, true);
        $keys = is_array($set) && is_array($set['keys'] ?? null) ? $set['keys'] : [];
        return count(array_filter($keys, static fn (mixed $key): bool => is_array($key) && in_array($key['kty'] ?? '', ['RSA', 'EC'], true)));
    }

    private function load(Platform $platform): string
    {
        try {
            $response = $this->http->request('GET', $platform->jwksUrl, ['Accept' => 'application/json']);
        } catch (HttpException $e) {
            throw new LtiException('keyset_unreachable', $e->getMessage());
        }
        if (!$response->isSuccess()) {
            throw new LtiException('keyset_unreachable', 'HTTP ' . $response->status);
        }
        if (strlen($response->body) > self::MAX_SIZE) {
            throw new LtiException('keyset_unreachable', 'too large');
        }
        // Some platforms create their key at the first launch. An empty set must not block that launch.
        if (self::countUsable($response->body) > 0) {
            $this->cache->set('jwks ' . $platform->jwksUrl, $response->body, self::LIFETIME);
        }
        return $response->body;
    }

    private function select(string $json, string $kid, string $algorithm): ?Key
    {
        $set = json_decode($json, true);
        $keys = is_array($set) && is_array($set['keys'] ?? null) ? $set['keys'] : [];
        foreach ($keys as $jwk) {
            if (!is_array($jwk) || ($jwk['kid'] ?? null) !== $kid || !in_array($jwk['use'] ?? 'sig', ['sig', null], true)) {
                continue;
            }
            $type = $jwk['kty'] ?? '';
            $allowed = match ($type) {
                'RSA' => ['RS256', 'RS384', 'RS512'],
                'EC' => array_filter([self::EC_ALGORITHMS[is_string($jwk['crv'] ?? null) ? $jwk['crv'] : ''] ?? '']),
                default => [],
            };
            // The key decides which algorithms are possible, never the token alone.
            if (!in_array($algorithm, $allowed, true) || (isset($jwk['alg']) && $jwk['alg'] !== $algorithm)) {
                continue;
            }
            unset($jwk['d']);
            try {
                return JWK::parseKey(['alg' => $algorithm] + $jwk);
            } catch (Throwable) {
                return null;
            }
        }
        return null;
    }
}
