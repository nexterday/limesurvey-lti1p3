<?php

/**
 * This file is part of the LTI 1.3 tool for LimeSurvey.
 *
 * @author    Nexterday <https://github.com/nexterday>
 * @copyright 2026 Nexterday
 * @license   GPL-3.0-or-later, see the file LICENSE
 */

declare(strict_types=1);

namespace Nexterday\LimeSurvey\Lti1p3\Tests\Integration;

use Nexterday\LimeSurvey\Lti1p3\Tests\Support\Browser;
use Nexterday\LimeSurvey\Lti1p3\Tests\Support\PageResult;

final class AdminTest extends IntegrationTestCase
{
    /**
     * @param array<string, string> $query
     */
    private function open(Browser $browser, array $query = []): PageResult
    {
        return $browser->get($this->ls->url . '/index.php/admin/pluginhelper/sa/fullpagewrapper/plugin/Lti1p3Tool/method/manage' . ($query === [] ? '' : '?' . http_build_query($query)));
    }

    /**
     * @param array<string, string> $data
     */
    private function change(Browser $browser, array $data, bool $token = true): PageResult
    {
        $csrf = $token ? $this->open($browser)->hidden('action') : [];
        unset($csrf['action']);
        return $browser->post($this->ls->url . '/index.php/admin/pluginhelper/sa/fullpagewrapper/plugin/Lti1p3Tool/method/manage', $data + $csrf);
    }

    public function testMenuAndPage(): void
    {
        $browser = $this->ls->admin();
        $home = $browser->get($this->ls->url . '/index.php/admin/index');
        self::assertSame(200, $home->status);
        self::assertStringContainsString('LTI 1.3', $home->text());
        $page = $this->open($browser);
        self::assertSame(200, $page->status);
        foreach (['launch', 'login', 'keys'] as $function) {
            self::assertStringContainsString($this->platform->endpoint($function), $page->body);
        }
    }

    public function testPlatformFromCreationToDeletion(): void
    {
        $browser = $this->ls->admin();
        $data = ['action' => 'save', 'name' => '<img src=x onerror=alert(1)>', 'issuer' => 'https://lms.example/' . bin2hex(random_bytes(4)), 'client_id' => 'abc', 'auth_login_url' => 'https://platform.test/auth',
            'auth_token_url' => 'https://platform.test/token', 'jwks_url' => 'https://platform.test/jwks', 'enabled' => '1', 'deployments' => "1\n2"];
        $saved = $this->change($browser, $data);
        self::assertStringContainsString('Saved.', $saved->text());
        self::assertStringNotContainsString('<img src=x', $saved->body);
        $id = (string) $this->ls->rows('SELECT id FROM lime_lti1p3_platforms WHERE issuer = ?', [$data['issuer']])[0]['id'];
        self::assertCount(2, $this->ls->rows('SELECT id FROM lime_lti1p3_deployments WHERE platform_id = ? AND enabled = 1', [$id]));
        self::assertStringContainsString('already exists', $this->change($browser, $data)->text());
        self::assertStringContainsString('must start with https', $this->change($browser, ['issuer' => 'x', 'jwks_url' => 'http://a'] + $data)->text());
        self::assertStringContainsString('The connection works', $this->change($browser, ['action' => 'test', 'platform' => $id])->text());
        $this->ls->setGlobal('private_networks', '0');
        self::assertStringContainsString('not allowed', $this->change($browser, ['action' => 'test', 'platform' => $id])->text());
        $deployment = (string) $this->ls->rows('SELECT id FROM lime_lti1p3_deployments WHERE platform_id = ? AND deployment_id = ?', [$id, '1'])[0]['id'];
        $this->change($browser, ['action' => 'disable_deployment', 'platform' => $id, 'deployment' => $deployment]);
        self::assertSame(0, (int) $this->ls->rows('SELECT enabled FROM lime_lti1p3_deployments WHERE id = ?', [$deployment])[0]['enabled']);
        $this->change($browser, ['action' => 'delete', 'platform' => $id]);
        self::assertSame([], $this->ls->rows('SELECT id FROM lime_lti1p3_deployments WHERE platform_id = ?', [$id]));
        self::assertSame([], $this->ls->rows('SELECT id FROM lime_lti1p3_platforms WHERE id = ?', [$id]));
    }

    public function testWaitingResultsAreSentAtOnce(): void
    {
        $survey = $this->survey();
        $this->platform->configure(['down' => true]);
        $browser = new Browser();
        $this->complete($browser, $this->platform->launch($browser, $survey, 'u1'));
        self::assertGreaterThan(time(), (int) $this->ls->rows('SELECT next_attempt_at FROM lime_lti1p3_outbox WHERE survey_id = ?', [$survey])[0]['next_attempt_at']);
        $this->platform->configure(['down' => false]);
        self::assertStringContainsString('Sent: 1, failed: 0', $this->change($this->ls->admin(), ['action' => 'send'])->text());
        self::assertSame([], $this->ls->rows('SELECT id FROM lime_lti1p3_outbox WHERE survey_id = ?', [$survey]));
    }

    public function testFirstLaunchWorksAfterTestWithoutKeys(): void
    {
        $this->platform->configure(['jwks' => []]);
        $browser = $this->ls->admin();
        self::assertStringContainsString('no usable key yet', $this->change($browser, ['action' => 'test', 'platform' => (string) $this->platform->id()])->text());
        $this->platform->newKey();
        self::assertSame(303, $this->platform->launch(new Browser(), $this->survey(), 'u1')->status);
    }

    public function testRegistrationAddressAndKeyChange(): void
    {
        $browser = $this->ls->admin();
        self::assertStringContainsString('/function/register/ticket/', $this->change($browser, ['action' => 'registration'])->body);
        self::assertStringNotContainsString('/function/register/ticket/', $this->open($browser)->body, 'The address is shown once');
        $this->change($browser, ['action' => 'rotate']);
        $keys = json_decode((new Browser())->get($this->platform->endpoint('keys'))->body, true)['keys'];
        self::assertGreaterThanOrEqual(2, count($keys));
        self::assertCount(count($keys), array_unique(array_column($keys, 'kid')));
        $this->change($browser, ['action' => 'withdraw']);
        $after = json_decode((new Browser())->get($this->platform->endpoint('keys'))->body, true)['keys'];
        self::assertCount(1, $after, 'A key that others know must not stay public');
        self::assertNotContains($after[0]['kid'], array_column($keys, 'kid'));
    }

    public function testOnlyAdministratorsWithTokenMayChangeAnything(): void
    {
        $count = count($this->ls->rows('SELECT id FROM lime_lti1p3_keys'));
        $admin = $this->ls->admin();
        self::assertSame(400, $this->change($admin, ['action' => 'rotate'], false)->status);
        $guest = $this->open(new Browser());
        self::assertStringNotContainsString('Signing key', $guest->text());
        $name = 'user' . bin2hex(random_bytes(3));
        $this->ls->execute('INSERT INTO lime_users (users_name, password, full_name, parent_id, lang, email, htmleditormode, templateeditormode, questionselectormode, dateformat) VALUES (?, ?, ?, 1, ?, ?, ?, ?, ?, 1)', [$name, password_hash('Test-user-1', PASSWORD_DEFAULT), 'User', 'en', 'u@example.com', 'default', 'default', 'default']);
        $uid = $this->ls->rows('SELECT uid FROM lime_users WHERE users_name = ?', [$name])[0]['uid'];
        $this->ls->execute("INSERT INTO lime_permissions (entity, entity_id, uid, permission, create_p, read_p, update_p, delete_p, import_p, export_p) VALUES ('global', 0, ?, 'auth_db', 0, 1, 0, 0, 0, 0)", [$uid]);
        $user = $this->ls->admin($name, 'Test-user-1');
        self::assertStringContainsString($name, $user->get($this->ls->url . '/index.php/admin/index')->body, 'The user must be signed in');
        $page = $this->open($user);
        self::assertSame(403, $page->status);
        self::assertStringNotContainsString('Signing key', $page->text());
        self::assertCount($count, $this->ls->rows('SELECT id FROM lime_lti1p3_keys'));
    }

    public function testProblemsAreListed(): void
    {
        $this->platform->launch(new Browser(), 999999999, 'u1');
        $browser = $this->ls->admin();
        self::assertStringContainsString('survey_not_available: 999999999', $this->open($browser)->text());
        $this->change($browser, ['action' => 'forget_problems']);
        self::assertStringContainsString('No problems were recorded', $this->open($browser)->text());
    }

    /**
     * Whoever may only change settings must not get to answers or personal data through the platform.
     */
    public function testSettingsThatPassOnDataNeedMoreRights(): void
    {
        $survey = $this->survey(['identity' => '1']);
        $name = 'user' . bin2hex(random_bytes(3));
        $this->ls->execute('INSERT INTO lime_users (users_name, password, full_name, parent_id, lang, email, htmleditormode, templateeditormode, questionselectormode, dateformat) VALUES (?, ?, ?, 1, ?, ?, ?, ?, ?, 1)', [$name, password_hash('Test-user-1', PASSWORD_DEFAULT), 'User', 'en', 'u@example.com', 'default', 'default', 'default']);
        $uid = $this->ls->rows('SELECT uid FROM lime_users WHERE users_name = ?', [$name])[0]['uid'];
        $grant = fn (string $entity, int $id, string $permission) => $this->ls->execute('INSERT INTO lime_permissions (entity, entity_id, uid, permission, create_p, read_p, update_p, delete_p, import_p, export_p) VALUES (?, ?, ?, ?, 0, 1, 1, 0, 0, 0)', [$entity, $id, $uid, $permission]);
        $grant('global', 0, 'auth_db');
        foreach (['survey', 'surveysettings', 'surveylocale'] as $permission) {
            $grant('survey', $survey, $permission);
        }
        $user = $this->ls->admin($name, 'Test-user-1');
        $save = function (array $values) use ($user, $survey): void {
            $token = $user->get($this->ls->url . '/index.php/surveyAdministration/rendersidemenulink/subaction/plugins?surveyid=' . $survey)->hidden('YII_CSRF_TOKEN')['YII_CSRF_TOKEN'];
            $user->post($this->ls->url . '/index.php/admin/database/index/updatesurveylocalesettings', ['YII_CSRF_TOKEN' => $token, 'sid' => $survey, 'surveyid' => $survey, 'action' => 'updatesurveylocalesettings', 'plugin' => ['Lti1p3Tool' => $values]]);
        };
        $stored = function () use ($survey): array {
            $rows = $this->ls->rows('SELECT ' . $this->ls->quote('key') . ' AS name, value FROM lime_plugin_settings WHERE model_id = ?', [$survey]);
            return array_map(static fn (string $value): mixed => json_decode($value, true), array_column($rows, 'value', 'name'));
        };
        $dangerous = ['teacher_answers' => '1', 'grade' => 'score', 'score_expression' => '{Q1}', 'attributes' => 'attribute_1=user_id'];
        $save($dangerous + ['score_maximum' => '50']);
        $values = $stored();
        self::assertSame('50', $values['score_maximum'], 'Other settings are saved');
        self::assertSame([], array_intersect_assoc($dangerous, array_filter($values, 'is_string')));
        $save(['identity' => '0']);
        self::assertSame('0', $stored()['identity'], 'Switching off always works');
        $save(['identity' => '1']);
        self::assertSame('0', $stored()['identity']);
        $grant('survey', $survey, 'responses');
        $grant('survey', $survey, 'tokens');
        $save($dangerous);
        self::assertEquals($dangerous, array_intersect_key($stored(), $dangerous));
    }

    public function testSurveySettingsAreShownAndSaved(): void
    {
        $survey = $this->survey(['enabled' => '0', 'legacy_secret' => ''], false, false);
        $browser = $this->ls->admin();
        $page = $browser->get($this->ls->url . '/index.php/surveyAdministration/rendersidemenulink/subaction/plugins?surveyid=' . $survey);
        self::assertStringContainsString('Open this survey from learning platforms', $page->text());
        $fields = $page->hidden('YII_CSRF_TOKEN');
        $data = ['plugin[Lti1p3Tool][enabled]' => '1', 'plugin[Lti1p3Tool][platforms][]' => (string) $this->platform->id(), 'plugin[Lti1p3Tool][grade]' => 'score', 'plugin[Lti1p3Tool][legacy_secret]' => 'very-secret'];
        $flat = [];
        parse_str(http_build_query(['YII_CSRF_TOKEN' => $fields['YII_CSRF_TOKEN'], 'sid' => $survey, 'surveyid' => $survey, 'action' => 'updatesurveylocalesettings']) . '&' . implode('&', array_map(static fn (string $k, string $v): string => rawurlencode($k) . '=' . rawurlencode($v), array_keys($data), $data)), $flat);
        $browser->post($this->ls->url . '/index.php/admin/database/index/updatesurveylocalesettings', $flat);
        self::assertSame(200, $this->platform->launch(new Browser(), $survey, 't', self::TEACHER)->status);
        $stored = json_encode($this->ls->rows('SELECT * FROM lime_plugin_settings WHERE model_id = ?', [$survey]));
        self::assertStringContainsString('score', (string) $stored);
        self::assertStringNotContainsString('very-secret', (string) $stored, 'The old secret must be stored encrypted');
        self::assertSame([], $this->participants($survey), 'The participant list exists now');
        $address = $this->ls->url . '/index.php/surveyAdministration/rendersidemenulink/subaction/plugins?surveyid=' . $survey;
        $page = $browser->get($address);
        self::assertStringNotContainsString('very-secret', $page->body);
        self::assertStringContainsString('A secret is stored', $page->text());
        $secret = fn (): string => (string) ($this->ls->rows("SELECT value FROM lime_plugin_settings WHERE model_id = ? AND " . $this->ls->quote('key') . " = 'legacy_secret'", [$survey])[0]['value'] ?? '');
        $before = $secret();
        $common = array_filter($flat, static fn (string $key): bool => $key !== 'plugin', ARRAY_FILTER_USE_KEY);
        $browser->post($this->ls->url . '/index.php/admin/database/index/updatesurveylocalesettings', $common + ['plugin' => ['Lti1p3Tool' => ['legacy_key' => 'old', 'legacy_secret' => '']]]);
        self::assertSame($before, $secret(), 'An empty field keeps the secret');
        $browser->post($this->ls->url . '/index.php/admin/database/index/updatesurveylocalesettings', $common + ['plugin' => ['Lti1p3Tool' => ['legacy_key' => '', 'legacy_secret' => '']]]);
        self::assertNotSame($before, $secret());
        $this->ls->setOptions($survey, ['platforms' => '999999']);
        self::assertMatchesRegularExpression('/<option value="999999" selected[^>]*>Deleted platform 999999/', $browser->get($address)->body, 'The limit must survive saving the form');
    }
}
