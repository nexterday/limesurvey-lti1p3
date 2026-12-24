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

use Nexterday\LimeSurvey\Lti1p3\Http\HttpException;
use Nexterday\LimeSurvey\Lti1p3\Platform\PlatformRepository;
use Nexterday\LimeSurvey\Lti1p3\Service\ServiceClient;
use Nexterday\LimeSurvey\Lti1p3\Storage\CacheStore;

/**
 * Platform Notification Service: the platform reports that a course was copied.
 *
 * Every link carries the number of its survey, so links in a copied course work without any change.
 * The notice is checked, confirmed and written to the log.
 */
final class Notices
{
    private const MAX_NOTICES = 50;

    public function __construct(
        private TokenVerifier $verifier,
        private PlatformRepository $platforms,
        private ServiceClient $client,
        private CacheStore $cache,
        private string $noticeUrl
    ) {
    }

    /**
     * @return list<string> types of the accepted notices
     */
    public function receive(string $body): array
    {
        $data = json_decode($body, true, 16);
        $notices = is_array($data) && is_array($data['notices'] ?? null) ? $data['notices'] : [];
        if ($notices === [] || count($notices) > self::MAX_NOTICES) {
            throw new LtiException('invalid_notice');
        }
        $accepted = [];
        foreach ($notices as $notice) {
            $jwt = is_array($notice) ? Launch::string($notice, 'jwt') : '';
            [, $claims] = TokenVerifier::unverified($jwt);
            $audience = $claims['aud'] ?? null;
            $clientId = is_array($audience) ? ($claims['azp'] ?? $audience[0] ?? '') : $audience;
            $platform = $this->platforms->findEnabled(Launch::string($claims, 'iss'), is_string($clientId) ? $clientId : '');
            if ($platform === null) {
                throw new LtiException('unknown_platform');
            }
            $claims = $this->verifier->verify($jwt, $platform);
            $once = 'notice ' . $platform->id . ' ' . Launch::string($claims, 'nonce');
            if ($this->cache->get($once) !== null) {
                continue;
            }
            $this->cache->set($once, '1', 7200);
            $detail = $claims[Lti::NOTICE] ?? null;
            $accepted[] = is_array($detail) ? Launch::string($detail, 'type') : '';
        }
        return $accepted;
    }

    /**
     * Subscribes once per deployment, when a teacher opens a survey and the platform offers the service.
     */
    public function subscribe(Launch $launch): void
    {
        $service = $launch->object(Lti::NOTIFICATION_SERVICE);
        $url = Launch::string($service, 'platform_notification_service_url');
        $key = 'subscription ' . $launch->platformId() . ' ' . $launch->deploymentId();
        if ($url === '' || !in_array(Lti::NOTICE_CONTEXT_COPY, Launch::strings($service, 'notice_types_supported'), true) || $this->cache->get($key) !== null) {
            return;
        }
        $lifetime = 30 * 86400;
        try {
            $this->client->request($launch->platform, Lti::SCOPE_NOTICES, 'PUT', $url, [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ], json_encode(['notice_type' => Lti::NOTICE_CONTEXT_COPY, 'handler' => $this->noticeUrl], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), 5);
        } catch (HttpException) {
            $lifetime = 86400;
        }
        $this->cache->set($key, '1', $lifetime);
    }
}
