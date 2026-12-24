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

use Nexterday\LimeSurvey\Lti1p3\Http\HttpClient;
use Nexterday\LimeSurvey\Lti1p3\Http\HttpException;
use Nexterday\LimeSurvey\Lti1p3\Platform\Platform;
use Nexterday\LimeSurvey\Lti1p3\Platform\PlatformRepository;
use Nexterday\LimeSurvey\Lti1p3\Security\UrlGuard;

/**
 * Dynamic Registration 1.0: platform and plugin exchange their settings without copying them by hand.
 */
final class Registration
{
    private const CONFIGURATION = 'https://purl.imsglobal.org/spec/lti-platform-configuration';
    private const TOOL = 'https://purl.imsglobal.org/spec/lti-tool-configuration';

    /**
     * @param array{login: string, launch: string, jwks: string, notice: string} $urls
     */
    public function __construct(private HttpClient $http, private PlatformRepository $platforms, private array $urls)
    {
    }

    /**
     * @return array{issuer: string, name: string, configuration: array<string, mixed>}
     */
    public function read(string $configurationUrl): array
    {
        try {
            $response = $this->http->request('GET', $configurationUrl, ['Accept' => 'application/json']);
            $configuration = $response->isSuccess() ? $response->json() : throw new HttpException('HTTP ' . $response->status);
        } catch (HttpException $e) {
            throw new LtiException('registration_failed', $e->getMessage());
        }
        foreach (['issuer', 'authorization_endpoint', 'token_endpoint', 'jwks_uri', 'registration_endpoint'] as $field) {
            if (Launch::string($configuration, $field) === '' || ($field !== 'issuer' && !UrlGuard::isHttpsUrl(Launch::string($configuration, $field)))) {
                throw new LtiException('registration_failed', 'missing ' . $field);
            }
        }
        $details = is_array($configuration[self::CONFIGURATION] ?? null) ? $configuration[self::CONFIGURATION] : [];
        return [
            'issuer' => Launch::string($configuration, 'issuer'),
            'name' => Launch::string($details, 'product_family_code'),
            'configuration' => $configuration,
        ];
    }

    /**
     * @return array{id: int, deployment: bool, enabled: bool}
     */
    public function complete(string $configurationUrl, string $token, string $toolName): array
    {
        $read = $this->read($configurationUrl);
        $configuration = $read['configuration'];
        try {
            $response = $this->http->request('POST', Launch::string($configuration, 'registration_endpoint'), [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ] + ($token !== '' ? ['Authorization' => 'Bearer ' . $token] : []), json_encode($this->toolConfiguration($configuration, $toolName), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), 20);
            $answer = $response->isSuccess() ? $response->json() : throw new HttpException('HTTP ' . $response->status);
        } catch (HttpException $e) {
            throw new LtiException('registration_failed', $e->getMessage());
        }
        $host = (string) parse_url($read['issuer'], PHP_URL_HOST);
        $platform = new Platform(
            null,
            mb_substr($host !== '' ? $host : $read['issuer'], 0, 191),
            $read['issuer'],
            Launch::string($answer, 'client_id'),
            Launch::string($configuration, 'authorization_endpoint'),
            Launch::string($configuration, 'token_endpoint'),
            Launch::string($configuration, 'jwks_uri'),
            Launch::string($configuration, 'authorization_server'),
            // Otherwise anybody with a registration address could connect a server under the name of a known platform.
            $host !== '' && strcasecmp($host, (string) parse_url($configurationUrl, PHP_URL_HOST)) === 0
        );
        if ($platform->invalidFields() !== []) {
            throw new LtiException('registration_failed', implode(', ', $platform->invalidFields()));
        }
        if ($this->platforms->exists($platform->issuer, $platform->clientId)) {
            throw new LtiException('registration_failed', 'already registered');
        }
        $id = $this->platforms->save($platform);
        $tool = is_array($answer[self::TOOL] ?? null) ? $answer[self::TOOL] : [];
        $deployment = Launch::string($tool, 'deployment_id');
        $this->platforms->addDeployment($id, $deployment, true);
        return ['id' => $id, 'deployment' => $deployment !== '', 'enabled' => $platform->enabled];
    }

    /**
     * @param array<string, mixed> $configuration
     * @return array<string, mixed>
     */
    private function toolConfiguration(array $configuration, string $name): array
    {
        $supported = Launch::strings($configuration, 'scopes_supported');
        $scopes = $supported === [] ? Lti::SCOPES : array_values(array_intersect(Lti::SCOPES, $supported));
        $tool = [
            'domain' => (string) parse_url($this->urls['launch'], PHP_URL_HOST),
            'description' => 'LimeSurvey surveys as course activities',
            'target_link_uri' => $this->urls['launch'],
            // Names and addresses are requested here, but stored only for surveys whose owner switched that on.
            'claims' => ['iss', 'sub', 'name', 'given_name', 'family_name', 'email'],
            'messages' => [
                ['type' => Lti::MSG_RESOURCE_LINK],
                ['type' => Lti::MSG_DEEP_LINK, 'target_link_uri' => $this->urls['launch'], 'label' => $name],
                ['type' => Lti::MSG_SUBMISSION_REVIEW],
            ],
        ];
        $details = is_array($configuration[self::CONFIGURATION] ?? null) ? $configuration[self::CONFIGURATION] : [];
        $known = [];
        foreach (is_array($details['messages_supported'] ?? null) ? $details['messages_supported'] : [] as $message) {
            $known[] = is_array($message) ? Launch::string($message, 'type') : '';
        }
        if ($known !== []) {
            $tool['messages'] = array_values(array_filter($tool['messages'], static fn (array $message): bool => in_array($message['type'], $known, true)));
        }
        return [
            'application_type' => 'web',
            'response_types' => ['id_token'],
            'grant_types' => ['implicit', 'client_credentials'],
            'initiate_login_uri' => $this->urls['login'],
            'redirect_uris' => [$this->urls['launch']],
            'client_name' => $name,
            'jwks_uri' => $this->urls['jwks'],
            'token_endpoint_auth_method' => 'private_key_jwt',
            'id_token_signed_response_alg' => 'RS256',
            'scope' => implode(' ', $scopes),
            self::TOOL => $tool,
        ];
    }
}
