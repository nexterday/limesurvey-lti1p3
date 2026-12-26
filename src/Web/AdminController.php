<?php

/**
 * This file is part of the LTI 1.3 tool for LimeSurvey.
 *
 * @author    Nexterday <https://github.com/nexterday>
 * @copyright 2026 Nexterday
 * @license   GPL-3.0-or-later, see the file LICENSE
 */

declare(strict_types=1);

namespace Nexterday\LimeSurvey\Lti1p3\Web;

use Closure;
use Nexterday\LimeSurvey\Lti1p3\Container;
use Nexterday\LimeSurvey\Lti1p3\Http\HttpException;
use Nexterday\LimeSurvey\Lti1p3\Platform\Platform;
use Nexterday\LimeSurvey\Lti1p3\Protocol\Lti;
use RuntimeException;

/**
 * Connects and manages learning platforms.
 */
final class AdminController
{
    private const REGISTRATION_LIFETIME = 86400;

    /**
     * @param Closure(string): string $t
     * @param Closure(array<string, string>): string $adminUrl
     */
    public function __construct(private Container $services, private Closure $t, private Closure $adminUrl)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function show(Input $input): array
    {
        $id = (int) $input->any('platform');
        $platform = $id > 0 ? $this->services->platforms()->find($id) : null;
        $platforms = [];
        foreach ($this->services->platforms()->all() as $entry) {
            $deployments = $this->services->platforms()->deployments((int) $entry->id);
            $platforms[] = ['platform' => $entry, 'pending' => count(array_filter($deployments, static fn (array $d): bool => !$d['enabled'])), 'total' => count($deployments)];
        }
        return [
            'edit' => $platform ?? ($input->any('new') === '1' ? new Platform(null, '', '', '', '', '', '') : null),
            'deployments' => $platform === null ? [] : $this->services->platforms()->deployments((int) $platform->id),
            'platforms' => $platforms,
            'outbox' => $this->services->outbox()->status(),
            'errors' => $this->services->outbox()->errors(),
            'problems' => $this->services->problems()->recent(),
            'url' => $this->adminUrl,
            'addresses' => [
                ($this->t)('Launch and redirect address') => $this->services->url('launch'),
                ($this->t)('Login address (OpenID Connect)') => $this->services->url('login'),
                ($this->t)('Public key set') => $this->services->url('keys'),
                ($this->t)('Deep linking address') => $this->services->url('launch'),
            ],
        ];
    }

    /**
     * @return array{type: string, message: string, url: string, register: string}
     */
    public function change(Input $input): array
    {
        $t = $this->t;
        $platforms = $this->services->platforms();
        $id = (int) $input->post('platform');
        $platform = $id > 0 ? $platforms->find($id) : null;
        $here = ($this->adminUrl)($platform === null ? [] : ['platform' => (string) $id]);
        $action = $input->post('action');
        if (in_array($action, ['delete', 'test', 'add_deployment', 'enable_deployment', 'disable_deployment', 'delete_deployment'], true) && $platform === null) {
            return self::result('error', $t('This platform no longer exists.'), ($this->adminUrl)([]));
        }
        switch ($action) {
            case 'save':
                return $this->save($input, $platform);
            case 'delete':
                $platforms->delete($id);
                return self::result('success', $t('The platform was deleted.'), ($this->adminUrl)([]));
            case 'test':
                return $this->test($platform, $here);
            case 'add_deployment':
                $platforms->addDeployment($id, trim($input->post('deployment_id')), true);
                break;
            case 'enable_deployment':
            case 'disable_deployment':
                $platforms->setDeploymentEnabled($id, (int) $input->post('deployment'), $action === 'enable_deployment');
                break;
            case 'delete_deployment':
                $platforms->deleteDeployment($id, (int) $input->post('deployment'));
                break;
            case 'registration':
                $ticket = $this->services->tickets()->issue(Controller::TICKET_REGISTER, ['created' => time()], self::REGISTRATION_LIFETIME);
                return self::result('success', $t('The registration address was created.'), $here, $this->services->url('register', ['ticket' => $ticket]));
            case 'rotate':
                $this->services->keys()->rotate();
                return self::result('success', $t('A new key is in use. The old one stays public for seven days.'), $here);
            case 'withdraw':
                $this->services->keys()->rotate(true);
                return self::result('success', $t('A new key is in use and the old one was withdrawn. Platforms may accept the old key until they read the key set again.'), $here);
            case 'forget_problems':
                $this->services->problems()->clear();
                break;
            case 'send':
                $this->services->outbox()->retryWaiting();
                $result = $this->services->outbox()->process(100, 25);
                return self::result($result['failed'] > 0 ? 'error' : 'success', sprintf($t('Sent: %d, failed: %d'), $result['sent'], $result['failed']), $here);
            default:
                return self::result('error', $t('Unknown action.'), $here);
        }
        return self::result('success', $t('Saved.'), $here);
    }

    /**
     * @return array{type: string, message: string, url: string, register: string}
     */
    private function save(Input $input, ?Platform $existing): array
    {
        $t = $this->t;
        $platform = new Platform(
            $existing?->id,
            trim($input->post('name')),
            trim($input->post('issuer')),
            trim($input->post('client_id')),
            trim($input->post('auth_login_url')),
            trim($input->post('auth_token_url')),
            trim($input->post('jwks_url')),
            trim($input->post('auth_audience')),
            $input->post('enabled') === '1'
        );
        $here = ($this->adminUrl)($existing === null ? ['new' => '1'] : ['platform' => (string) $existing->id]);
        $invalid = $platform->invalidFields();
        if ($invalid !== []) {
            return self::result('error', $t('Please check these fields. Addresses must start with https://.') . ' ' . implode(', ', $invalid), $here);
        }
        if ($this->services->platforms()->exists($platform->issuer, $platform->clientId, $existing?->id)) {
            return self::result('error', $t('A platform with this issuer and client ID already exists.'), $here);
        }
        $id = $this->services->platforms()->save($platform);
        foreach (preg_split('/\R/', $input->post('deployments')) ?: [] as $deployment) {
            $this->services->platforms()->addDeployment($id, trim($deployment), true);
        }
        return self::result('success', $t('Saved.'), ($this->adminUrl)(['platform' => (string) $id]));
    }

    /**
     * @return array{type: string, message: string, url: string, register: string}
     */
    private function test(Platform $platform, string $here): array
    {
        $t = $this->t;
        try {
            $keys = $this->services->keySets()->count($platform);
        } catch (RuntimeException $e) {
            return self::result('error', $t('The public keys of the platform could not be read.') . ' ' . $e->getMessage(), $here);
        }
        if ($keys === 0) {
            return self::result('error', $t('The platform publishes no usable key yet. Some platforms create their key at the first launch: open an activity once, then test again.'), $here);
        }
        try {
            $this->services->client()->authenticate($platform, Lti::SCOPE_SCORE);
        } catch (HttpException $e) {
            return self::result('error', $t('Surveys can be opened, but results cannot be sent.') . ' ' . $e->getMessage(), $here);
        }
        return self::result('success', $t('The connection works: keys and access token were received.'), $here);
    }

    /**
     * @return array{type: string, message: string, url: string, register: string}
     */
    private static function result(string $type, string $message, string $url, string $register = ''): array
    {
        return ['type' => $type, 'message' => $message, 'url' => $url, 'register' => $register];
    }
}
