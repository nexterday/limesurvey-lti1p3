<?php

/**
 * This file is part of the LTI 1.3 tool for LimeSurvey.
 *
 * @author    Nexterday <https://github.com/nexterday>
 * @copyright 2026 Nexterday
 * @license   GPL-3.0-or-later, see the file LICENSE
 */

declare(strict_types=1);

namespace Nexterday\LimeSurvey\Lti1p3\Service;

use Firebase\JWT\JWT;
use Nexterday\LimeSurvey\Lti1p3\Http\HttpClient;
use Nexterday\LimeSurvey\Lti1p3\Http\HttpException;
use Nexterday\LimeSurvey\Lti1p3\Http\HttpResponse;
use Nexterday\LimeSurvey\Lti1p3\Platform\Platform;
use Nexterday\LimeSurvey\Lti1p3\Security\Hash;
use Nexterday\LimeSurvey\Lti1p3\Security\Keys;
use Nexterday\LimeSurvey\Lti1p3\Security\UrlGuard;
use Nexterday\LimeSurvey\Lti1p3\Storage\CacheStore;

/**
 * Calls services of a platform with an access token.
 */
final class ServiceClient
{
    private const MAX_PAGES = 200;

    public function __construct(private HttpClient $http, private CacheStore $cache, private Keys $keys)
    {
    }

    /**
     * @param array<string, string> $headers
     */
    public function request(Platform $platform, string $scope, string $method, string $url, array $headers = [], ?string $body = null, int $timeout = 10): HttpResponse
    {
        $response = $this->http->request($method, $url, $headers + ['Authorization' => 'Bearer ' . $this->token($platform, $scope, $timeout)], $body, $timeout);
        if ($response->status === 401) {
            $this->cache->delete($this->cacheKey($platform, $scope));
            $response = $this->http->request($method, $url, $headers + ['Authorization' => 'Bearer ' . $this->token($platform, $scope, $timeout)], $body, $timeout);
        }
        if (!$response->isSuccess()) {
            throw new HttpException('The platform answered with HTTP ' . $response->status . '.', $response->status);
        }
        return $response;
    }

    /**
     * Reads all pages of a list. Further pages must be on the same server, because the access token goes with the request.
     *
     * @return list<array<string, mixed>>
     */
    public function all(Platform $platform, string $scope, string $url, string $accept, ?string $key, int $limit): array
    {
        $origin = UrlGuard::origin($url);
        $items = [];
        $seen = [];
        for ($page = 0; $url !== '' && $page < self::MAX_PAGES && !isset($seen[$url]) && UrlGuard::origin($url) === $origin; $page++) {
            $seen[$url] = true;
            $response = $this->request($platform, $scope, 'GET', $url, ['Accept' => $accept]);
            $data = $response->json();
            $list = $key === null ? $data : ($data[$key] ?? []);
            foreach (is_array($list) ? $list : [] as $item) {
                if (is_array($item)) {
                    $items[] = $item;
                }
                if (count($items) > $limit) {
                    throw new HttpException('The list has more than ' . $limit . ' entries.', 413);
                }
            }
            $url = preg_match('/<([^>]+)>\s*;[^,]*\brel="?next"?/i', $response->headers['link'] ?? '', $match) === 1 ? $match[1] : '';
        }
        return $items;
    }

    /**
     * Asks for an access token without using it, to test a connection.
     */
    public function authenticate(Platform $platform, string $scope): void
    {
        $this->cache->delete($this->cacheKey($platform, $scope));
        $this->token($platform, $scope, 10);
    }

    private function token(Platform $platform, string $scope, int $timeout): string
    {
        $cacheKey = $this->cacheKey($platform, $scope);
        $cached = $this->cache->get($cacheKey);
        if ($cached !== null) {
            return $cached;
        }
        $key = $this->keys->active();
        $assertion = JWT::encode([
            'iss' => $platform->clientId,
            'sub' => $platform->clientId,
            'aud' => $platform->authAudience !== '' ? $platform->authAudience : $platform->authTokenUrl,
            'iat' => time() - 5,
            'exp' => time() + 300,
            'jti' => Hash::randomToken(),
        ], $key['privateKey'], 'RS256', $key['kid']);
        $response = $this->http->request('POST', $platform->authTokenUrl, [
            'Content-Type' => 'application/x-www-form-urlencoded',
            'Accept' => 'application/json',
        ], http_build_query([
            'grant_type' => 'client_credentials',
            'client_assertion_type' => 'urn:ietf:params:oauth:client-assertion-type:jwt-bearer',
            'client_assertion' => $assertion,
            'scope' => $scope,
        ]), $timeout);
        if (!$response->isSuccess()) {
            // An outage or a setup mistake on the platform can be repaired, so this must stay repeatable.
            throw new HttpException('The platform refused the access token (HTTP ' . $response->status . ').', 401);
        }
        $data = $response->json();
        $token = $data['access_token'] ?? null;
        if (!is_string($token) || $token === '') {
            throw new HttpException('The platform sent no access token.', 401);
        }
        $lifetime = is_numeric($data['expires_in'] ?? null) ? (int) $data['expires_in'] : 300;
        if ($lifetime > 60) {
            $this->cache->set($cacheKey, $token, min($lifetime, 86400) - 30);
        }
        return $token;
    }

    private function cacheKey(Platform $platform, string $scope): string
    {
        return 'token ' . Hash::of((int) $platform->id, $platform->clientId, $platform->authTokenUrl, $scope);
    }
}
