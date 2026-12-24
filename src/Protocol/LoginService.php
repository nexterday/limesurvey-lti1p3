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

use CDbConnection;
use Nexterday\LimeSurvey\Lti1p3\Platform\Platform;
use Nexterday\LimeSurvey\Lti1p3\Platform\PlatformRepository;
use Nexterday\LimeSurvey\Lti1p3\Security\Hash;
use Nexterday\LimeSurvey\Lti1p3\Security\UrlGuard;
use Nexterday\LimeSurvey\Lti1p3\Storage\Schema;

/**
 * Sign-in with OpenID Connect: starts at the platform, returns with a signed message.
 */
final class LoginService
{
    public const LIFETIME = 600;

    public function __construct(
        private CDbConnection $db,
        private PlatformRepository $platforms,
        private TokenVerifier $verifier,
        private string $launchUrl
    ) {
    }

    /**
     * @param array<array-key, mixed> $request
     * @return array{redirect: string, state: string, secret: string, storageTarget: string, platformOrigin: string}
     */
    public function start(array $request): array
    {
        $issuer = Launch::string($request, 'iss');
        $loginHint = Launch::string($request, 'login_hint');
        $target = Launch::string($request, 'target_link_uri');
        if ($issuer === '' || $loginHint === '' || $target === '') {
            throw new LtiException('invalid_login', 'missing parameter');
        }
        $platform = $this->platforms->findEnabled($issuer, Launch::string($request, 'client_id'));
        if ($platform === null) {
            throw new LtiException('unknown_platform', $issuer);
        }
        $state = Hash::randomToken();
        $nonce = Hash::randomToken();
        $secret = Hash::randomToken();
        $storageTarget = Launch::string($request, 'lti_storage_target');
        if (preg_match('/^[A-Za-z0-9_.:-]{1,191}$/', $storageTarget) !== 1) {
            $storageTarget = '';
        }
        $this->db->createCommand()->insert(Schema::table('login_states'), [
            'state_hash' => Hash::of($state),
            'nonce_hash' => Hash::of($nonce),
            'browser_hash' => Hash::of($secret),
            'platform_id' => (int) $platform->id,
            'storage_target' => $storageTarget,
            'used' => 0,
            'expires_at' => time() + self::LIFETIME,
        ]);
        $parameters = [
            'scope' => 'openid',
            'response_type' => 'id_token',
            'response_mode' => 'form_post',
            'prompt' => 'none',
            'client_id' => $platform->clientId,
            'redirect_uri' => $this->launchUrl,
            'login_hint' => $loginHint,
            'state' => $state,
            'nonce' => $nonce,
        ];
        $messageHint = Launch::string($request, 'lti_message_hint');
        if ($messageHint !== '') {
            $parameters['lti_message_hint'] = $messageHint;
        }
        return [
            'redirect' => $platform->authLoginUrl . (str_contains($platform->authLoginUrl, '?') ? '&' : '?') . http_build_query($parameters, '', '&', PHP_QUERY_RFC3986),
            'state' => $state,
            'secret' => $secret,
            'storageTarget' => $storageTarget,
            'platformOrigin' => UrlGuard::origin($platform->authLoginUrl),
        ];
    }

    /**
     * Where the browser kept the secret if its cookie did not arrive.
     *
     * @return array{storageTarget: string, platformOrigin: string}|null
     */
    public function storageFor(string $state): ?array
    {
        $row = $this->pendingState($state);
        $platform = $row === null ? null : $this->platforms->find((int) $row['platform_id']);
        if ($row === null || $platform === null || (string) $row['storage_target'] === '') {
            return null;
        }
        return [
            'storageTarget' => (string) $row['storage_target'],
            'platformOrigin' => UrlGuard::origin($platform->authLoginUrl),
        ];
    }

    /**
     * @param string $secret value from the cookie or the storage of the platform; proves that the same browser started the sign-in
     */
    public function finish(string $state, string $secret, string $jwt): Launch
    {
        $row = $this->pendingState($state);
        if ($row === null) {
            throw new LtiException('expired_login');
        }
        if ($secret === '' || !hash_equals((string) $row['browser_hash'], Hash::of($secret))) {
            throw new LtiException('browser_mismatch');
        }
        $platform = $this->platforms->find((int) $row['platform_id']);
        if ($platform === null || !$platform->enabled) {
            throw new LtiException('unknown_platform');
        }
        $claims = $this->verifier->verify($jwt, $platform);
        if (!hash_equals((string) $row['nonce_hash'], Hash::of((string) $claims['nonce']))) {
            throw new LtiException('wrong_nonce');
        }
        $consumed = $this->db->createCommand()->update(Schema::table('login_states'), ['used' => 1], 'id = :id AND used = 0', [':id' => (int) $row['id']]);
        if ($consumed !== 1) {
            throw new LtiException('expired_login');
        }
        $launch = new Launch($platform, $claims);
        $this->checkMessage($launch);
        return $launch;
    }

    private function checkMessage(Launch $launch): void
    {
        $type = $launch->messageType();
        if (!in_array($type, [Lti::MSG_RESOURCE_LINK, Lti::MSG_DEEP_LINK, Lti::MSG_SUBMISSION_REVIEW], true)) {
            throw new LtiException('unsupported_message', mb_substr($type, 0, 60));
        }
        if (strlen($launch->userId()) > 255) {
            throw new LtiException('invalid_token', 'user ID too long');
        }
        if ($type !== Lti::MSG_DEEP_LINK && $launch->resourceLinkId() === '') {
            throw new LtiException('invalid_token', 'missing resource link');
        }
        if ($type === Lti::MSG_SUBMISSION_REVIEW && Launch::string($launch->object(Lti::FOR_USER), 'user_id') === '') {
            throw new LtiException('invalid_token', 'missing user for review');
        }
        if ($type === Lti::MSG_DEEP_LINK) {
            $return = Launch::string($launch->object(Lti::DL_SETTINGS), 'deep_link_return_url');
            if (!UrlGuard::isHttpsUrl($return)) {
                throw new LtiException('invalid_token', 'missing return address');
            }
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function pendingState(string $state): ?array
    {
        if ($state === '' || strlen($state) > 100) {
            return null;
        }
        $row = $this->db->createCommand()->select('*')->from(Schema::table('login_states'))
            ->where('state_hash = :hash AND used = 0 AND expires_at > :now', [':hash' => Hash::of($state), ':now' => time()])->queryRow();
        return $row === false ? null : $row;
    }
}
