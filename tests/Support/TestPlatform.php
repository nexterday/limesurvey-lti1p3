<?php

/**
 * This file is part of the LTI 1.3 tool for LimeSurvey.
 *
 * @author    Nexterday <https://github.com/nexterday>
 * @copyright 2026 Nexterday
 * @license   GPL-3.0-or-later, see the file LICENSE
 */

declare(strict_types=1);

namespace Nexterday\LimeSurvey\Lti1p3\Tests\Support;

use Firebase\JWT\JWT;
use RuntimeException;

/**
 * Plays the learning platform: signs messages and controls the simulated services.
 */
final class TestPlatform
{
    public const URL = 'https://platform.test';
    public const LTI = 'https://purl.imsglobal.org/spec/lti/claim/';

    public readonly string $issuer;
    public readonly string $clientId;
    public string $key;
    public string $kid;
    private int $id = 0;

    public function __construct(private LimeSurvey $ls)
    {
        $this->issuer = 'https://platform.test/' . bin2hex(random_bytes(4));
        $this->clientId = 'client-' . bin2hex(random_bytes(4));
        $this->control('reset');
        $this->newKey();
        $ls->setGlobal('private_networks', '1');
        $ls->execute('DELETE FROM lime_lti1p3_cache');
        $ls->execute('DELETE FROM lime_lti1p3_outbox');
        $ls->execute(
            'INSERT INTO lime_lti1p3_platforms (name, issuer, client_id, lookup_hash, auth_login_url, auth_token_url, jwks_url, auth_audience, enabled, created_at) VALUES (?,?,?,?,?,?,?,?,1,?)',
            ['Test', $this->issuer, $this->clientId, self::hash($this->issuer, $this->clientId), self::URL . '/auth', self::URL . '/token', self::URL . '/jwks', '', time()]
        );
        $this->id = (int) $ls->rows('SELECT id FROM lime_lti1p3_platforms WHERE client_id = ?', [$this->clientId])[0]['id'];
        $this->allowDeployment('d1');
    }

    public function id(): int
    {
        return $this->id;
    }

    public static function hash(string|int ...$parts): string
    {
        return hash('sha256', (string) json_encode(array_map('strval', $parts)));
    }

    public function allowDeployment(string $deployment): void
    {
        $this->ls->execute(
            'INSERT INTO lime_lti1p3_deployments (platform_id, deployment_id, lookup_hash, enabled, created_at) VALUES (?,?,?,1,?)',
            [$this->id, $deployment, self::hash($this->id, $deployment), time()]
        );
    }

    public function newKey(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]) ?: throw new RuntimeException('key');
        openssl_pkey_export($key, $pem);
        $this->key = $pem;
        $this->kid = bin2hex(random_bytes(8));
        $rsa = openssl_pkey_get_details($key)['rsa'];
        $this->configure(['jwks' => [['kty' => 'RSA', 'alg' => 'RS256', 'use' => 'sig', 'kid' => $this->kid, 'n' => JWT::urlsafeB64Encode($rsa['n']), 'e' => JWT::urlsafeB64Encode($rsa['e'])]]]);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function configure(array $data): void
    {
        $this->control('config', $data);
    }

    /**
     * Requests that the platform received.
     *
     * @return list<array<string, mixed>>
     */
    public function received(string $pathEnd): array
    {
        $log = json_decode($this->control('log'), true) ?: [];
        return array_values(array_filter($log, static fn (array $entry): bool => str_ends_with((string) $entry['path'], $pathEnd)));
    }

    public function endpoint(string $function): string
    {
        return $this->ls->url . '/index.php/plugins/unsecure/plugin/Lti1p3Tool/function/' . $function;
    }

    /**
     * Starts the sign-in and returns the parameters that LimeSurvey sent to the platform.
     *
     * @param array<string, string> $extra
     * @return array<string, string>
     */
    public function login(Browser $browser, array $extra = []): array
    {
        $page = $browser->post($this->endpoint('login'), $extra + [
            'iss' => $this->issuer, 'client_id' => $this->clientId, 'login_hint' => 'hint', 'target_link_uri' => $this->endpoint('launch'), 'lti_message_hint' => 'mh',
        ], [], false);
        $url = $page->header('Location');
        if ($url === '' && preg_match('/id="go" href="([^"]+)"/', $page->body, $match) === 1) {
            $url = html_entity_decode($match[1]);
        }
        if (!str_starts_with($url, self::URL . '/auth?')) {
            throw new RuntimeException('Login refused: ' . $page->text());
        }
        parse_str((string) parse_url($url, PHP_URL_QUERY), $parameters);
        return array_map('strval', $parameters);
    }

    /**
     * @param array<string, mixed> $claims null removes a claim
     * @return array<string, mixed>
     */
    public function claims(int $surveyId, string $user, string $nonce, array $claims = []): array
    {
        $all = $claims + [
            'iss' => $this->issuer, 'aud' => $this->clientId, 'sub' => $user, 'iat' => time(), 'exp' => time() + 300, 'nonce' => $nonce,
            'given_name' => 'Ada', 'family_name' => 'Muster', 'email' => 'ada@example.com',
            self::LTI . 'version' => '1.3.0', self::LTI . 'message_type' => 'LtiResourceLinkRequest', self::LTI . 'deployment_id' => 'd1',
            self::LTI . 'target_link_uri' => $this->endpoint('launch'),
            self::LTI . 'resource_link' => ['id' => 'link1', 'title' => 'Activity'],
            self::LTI . 'context' => ['id' => 'c1', 'label' => 'BIO', 'title' => 'Biology'],
            self::LTI . 'roles' => ['http://purl.imsglobal.org/vocab/lis/v2/membership#Learner'],
            self::LTI . 'custom' => ['survey' => (string) $surveyId],
            self::LTI . 'launch_presentation' => ['return_url' => self::URL . '/course', 'document_target' => 'window', 'locale' => 'en'],
            'https://purl.imsglobal.org/spec/lti-ags/claim/endpoint' => [
                'scope' => ['https://purl.imsglobal.org/spec/lti-ags/scope/score', 'https://purl.imsglobal.org/spec/lti-ags/scope/lineitem', 'https://purl.imsglobal.org/spec/lti-ags/scope/result.readonly'],
                'lineitems' => self::URL . '/api/lineitems', 'lineitem' => self::URL . '/api/lineitems/1/item?type=7',
            ],
        ];
        return array_filter($all, static fn (mixed $value): bool => $value !== null);
    }

    /**
     * @param array<string, mixed> $claims
     */
    public function sign(array $claims, string $algorithm = 'RS256'): string
    {
        return JWT::encode($claims, $this->key, $algorithm, $this->kid);
    }

    /**
     * Complete launch as a browser would do it.
     *
     * @param array<string, mixed> $claims
     */
    public function launch(Browser $browser, int $surveyId, string $user, array $claims = [], string $destination = 'document', bool $follow = false): PageResult
    {
        $login = $this->login($browser);
        $jwt = $this->sign($this->claims($surveyId, $user, $login['nonce'], $claims));
        return $browser->post($this->endpoint('launch'), ['state' => $login['state'], 'id_token' => $jwt], ['Sec-Fetch-Dest' => $destination], $follow);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function control(string $what, array $data = []): string
    {
        return (new Browser())->post(self::URL . '/control/' . $what, (string) json_encode($data), ['Content-Type' => 'application/json'])->body;
    }
}
