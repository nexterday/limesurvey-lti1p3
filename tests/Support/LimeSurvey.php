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

use Nexterday\LimeSurvey\Lti1p3\Security\Hash;
use PDO;
use RuntimeException;

/**
 * Prepares and reads the LimeSurvey of the test environment from inside its container.
 */
final class LimeSurvey
{
    private PDO $db;

    private string $session = '';

    public readonly string $url;

    public function __construct()
    {
        $type = getenv('DB_TYPE') === 'pgsql' ? 'pgsql' : 'mysql';
        $this->db = new PDO($type . ':host=' . getenv('DB_HOST') . ';dbname=' . getenv('DB_NAME'), (string) getenv('DB_USERNAME'), (string) getenv('DB_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->url = (string) getenv('PUBLIC_URL');
    }

    /**
     * @param array<array-key, mixed> $parameters
     */
    public function execute(string $sql, array $parameters = []): int
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($parameters);
        return $statement->rowCount();
    }

    /**
     * @param array<array-key, mixed> $parameters
     * @return list<array<string, mixed>>
     */
    public function rows(string $sql, array $parameters = []): array
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($parameters);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function call(string $method, mixed ...$parameters): mixed
    {
        if ($this->session === '' && $method !== 'get_session_key') {
            $this->session = (string) $this->call('get_session_key', (string) getenv('ADMIN_USER'), (string) getenv('ADMIN_PASSWORD'));
        }
        if ($method !== 'get_session_key') {
            array_unshift($parameters, $this->session);
        }
        $curl = curl_init($this->url . '/index.php/admin/remotecontrol');
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode(['method' => $method, 'params' => $parameters, 'id' => 1])]);
        $answer = (string) curl_exec($curl);
        $data = json_decode($answer, true);
        if (!is_array($data) || ($data['error'] ?? null) !== null) {
            throw new RuntimeException($method . ': ' . substr($answer, 0, 1500));
        }
        return $data['result'];
    }

    public function createSurvey(string $title, bool $anonymous, bool $participants = true, int $attributes = 0): int
    {
        $id = $this->call('add_survey', random_int(100000, 999999), $title, 'en', 'A');
        $id = is_int($id) || is_string($id) ? (int) $id : throw new RuntimeException((string) json_encode($id));
        $group = (int) $this->call('add_group', $id, 'Group');
        $question = $this->call('import_question', $id, $group, base64_encode((string) file_get_contents(__DIR__ . '/survey.lsq')), 'lsq');
        if (!is_numeric($question)) {
            throw new RuntimeException((string) json_encode($question));
        }
        $this->call('set_survey_properties', $id, ['anonymized' => $anonymous ? 'Y' : 'N', 'showwelcome' => 'N', 'format' => 'A', 'datestamp' => 'N']);
        $this->call('activate_survey', $id);
        if ($participants) {
            $this->call('activate_tokens', $id, $attributes > 0 ? range(1, $attributes) : []);
        }
        return $id;
    }

    /**
     * @param array<string, string> $options
     */
    public function setOptions(int $surveyId, array $options): void
    {
        $plugin = $this->rows("SELECT id FROM lime_plugins WHERE name = 'Lti1p3Tool'")[0]['id'];
        $installation = fn (): array => $this->rows('SELECT value FROM lime_plugin_settings WHERE plugin_id = ? AND ' . $this->quote('key') . " = 'installation_id'", [$plugin]);
        if ($installation() === []) {
            $this->setGlobal('installation_id', bin2hex(random_bytes(16)));
        }
        $options += ['saved_for' => Hash::of('survey', (string) json_decode((string) $installation()[0]['value']), $surveyId)];
        foreach ($options as $key => $value) {
            $this->execute('DELETE FROM lime_plugin_settings WHERE plugin_id = ? AND model = ? AND model_id = ? AND ' . $this->quote('key') . ' = ?', [$plugin, 'Survey', $surveyId, $key]);
            $this->execute('INSERT INTO lime_plugin_settings (plugin_id, model, model_id, ' . $this->quote('key') . ', ' . $this->quote('value') . ') VALUES (?, ?, ?, ?, ?)', [$plugin, 'Survey', $surveyId, $key, json_encode($value)]);
        }
    }

    public function setGlobal(string $key, string $value): void
    {
        $plugin = $this->rows("SELECT id FROM lime_plugins WHERE name = 'Lti1p3Tool'")[0]['id'];
        $this->execute('DELETE FROM lime_plugin_settings WHERE plugin_id = ? AND model IS NULL AND ' . $this->quote('key') . ' = ?', [$plugin, $key]);
        $this->execute('INSERT INTO lime_plugin_settings (plugin_id, ' . $this->quote('key') . ', ' . $this->quote('value') . ') VALUES (?, ?, ?)', [$plugin, $key, json_encode($value)]);
    }

    /**
     * A browser with a signed-in user.
     */
    public function admin(string $user = '', string $password = ''): Browser
    {
        $browser = new Browser();
        $page = $browser->get($this->url . '/index.php/admin/authentication/sa/login');
        $browser->post($this->url . '/index.php/admin/authentication/sa/login', $page->hidden() + [
            'authMethod' => 'Authdb', 'user' => $user ?: (string) getenv('ADMIN_USER'), 'password' => $password ?: (string) getenv('ADMIN_PASSWORD'),
            'loginlang' => 'default', 'action' => 'login', 'login_submit' => 'login',
        ]);
        return $browser;
    }

    /**
     * Uses the plugin manager page, so that the real activation code runs.
     */
    public function activatePlugin(): void
    {
        $browser = $this->admin();
        $page = $browser->get($this->url . '/index.php/admin/pluginmanager/sa/index');
        $token = $page->hidden('YII_CSRF_TOKEN')['YII_CSRF_TOKEN'] ?? '';
        $browser->post($this->url . '/index.php/admin/pluginmanager/sa/scanFiles', ['YII_CSRF_TOKEN' => $token]);
        if ($this->rows("SELECT id FROM lime_plugins WHERE name = 'Lti1p3Tool'") === []) {
            $browser->post($this->url . '/index.php/admin/pluginmanager/sa/installPluginFromFile', ['YII_CSRF_TOKEN' => $token, 'pluginName' => 'Lti1p3Tool']);
        }
        $id = $this->rows("SELECT id FROM lime_plugins WHERE name = 'Lti1p3Tool'")[0]['id'] ?? throw new RuntimeException('Plugin not installed: ' . substr(strip_tags($page->body), 0, 300));
        $browser->post($this->url . '/index.php/admin/pluginmanager/sa/activate', ['YII_CSRF_TOKEN' => $token, 'pluginId' => $id]);
        if ((int) $this->rows("SELECT active FROM lime_plugins WHERE name = 'Lti1p3Tool'")[0]['active'] !== 1) {
            throw new RuntimeException('Plugin not active');
        }
    }

    public function quote(string $column): string
    {
        return $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? '`' . $column . '`' : '"' . $column . '"';
    }
}
