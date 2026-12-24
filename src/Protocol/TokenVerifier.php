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

use Firebase\JWT\JWT;
use Nexterday\LimeSurvey\Lti1p3\Platform\Platform;
use Nexterday\LimeSurvey\Lti1p3\Platform\PlatformRepository;
use Throwable;

/**
 * Checks messages that a platform signed.
 */
final class TokenVerifier
{
    private const LEEWAY = 60;
    private const MAX_AGE = 3600;
    private const MAX_LENGTH = 262144;

    public function __construct(private KeySets $keySets, private PlatformRepository $platforms)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function verify(string $jwt, Platform $platform): array
    {
        [$header, ] = self::unverified($jwt);
        $kid = $header['kid'] ?? null;
        $algorithm = $header['alg'] ?? null;
        if (!is_string($kid) || $kid === '' || !is_string($algorithm)) {
            throw new LtiException('invalid_token', 'missing key ID or algorithm');
        }
        $key = $this->keySets->find($platform, $kid, $algorithm);
        $previous = JWT::$leeway;
        JWT::$leeway = self::LEEWAY;
        try {
            $claims = json_decode((string) json_encode(JWT::decode($jwt, $key), JSON_THROW_ON_ERROR), true, 64, JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            throw new LtiException('invalid_token', $e->getMessage());
        } finally {
            JWT::$leeway = $previous;
        }
        if (!is_array($claims)) {
            throw new LtiException('invalid_token', 'no claims');
        }
        $this->checkStandardClaims($claims, $platform);
        return $claims;
    }

    /**
     * Reads a token without trusting it, only to find out which platform to ask for the key.
     *
     * @return array{array<string, mixed>, array<string, mixed>}
     */
    public static function unverified(string $jwt): array
    {
        $parts = explode('.', $jwt);
        if (strlen($jwt) > self::MAX_LENGTH || count($parts) !== 3) {
            throw new LtiException('invalid_token', 'wrong format');
        }
        $decoded = [];
        foreach ([$parts[0], $parts[1]] as $part) {
            $data = json_decode((string) base64_decode(strtr($part, '-_', '+/'), false), true, 64);
            if (!is_array($data)) {
                throw new LtiException('invalid_token', 'wrong format');
            }
            $decoded[] = $data;
        }
        return [$decoded[0], $decoded[1]];
    }

    /**
     * @param array<string, mixed> $claims
     */
    private function checkStandardClaims(array $claims, Platform $platform): void
    {
        if (($claims['iss'] ?? null) !== $platform->issuer) {
            throw new LtiException('wrong_issuer');
        }
        $audience = $claims['aud'] ?? null;
        $audiences = is_array($audience) ? $audience : [$audience];
        if (!in_array($platform->clientId, $audiences, true)) {
            throw new LtiException('wrong_audience');
        }
        $authorized = $claims['azp'] ?? null;
        if (($authorized !== null && $authorized !== $platform->clientId) || ($authorized === null && count($audiences) > 1)) {
            throw new LtiException('wrong_audience', 'azp');
        }
        if (!is_numeric($claims['exp'] ?? null) || !is_numeric($claims['iat'] ?? null)) {
            throw new LtiException('invalid_token', 'missing time');
        }
        if ((int) $claims['iat'] < time() - self::MAX_AGE - self::LEEWAY) {
            throw new LtiException('expired_token');
        }
        if (!is_string($claims['nonce'] ?? null) || $claims['nonce'] === '') {
            throw new LtiException('invalid_token', 'missing nonce');
        }
        if (($claims[Lti::CLAIM_VERSION] ?? null) !== Lti::VERSION) {
            throw new LtiException('wrong_version');
        }
        $deployment = $claims[Lti::DEPLOYMENT_ID] ?? null;
        if (!is_string($deployment) || $deployment === '' || strlen($deployment) > 255) {
            throw new LtiException('invalid_token', 'missing deployment');
        }
        if (!$this->platforms->isDeploymentEnabled((int) $platform->id, $deployment)) {
            $this->platforms->addDeployment((int) $platform->id, $deployment, false);
            throw new LtiException('deployment_not_approved', $deployment);
        }
    }
}
