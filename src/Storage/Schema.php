<?php

/**
 * This file is part of the LTI 1.3 tool for LimeSurvey.
 *
 * @author    Nexterday <https://github.com/nexterday>
 * @copyright 2026 Nexterday
 * @license   GPL-3.0-or-later, see the file LICENSE
 */

declare(strict_types=1);

namespace Nexterday\LimeSurvey\Lti1p3\Storage;

use CDbConnection;

/**
 * Creates and upgrades the tables of the plugin.
 */
final class Schema
{
    public const VERSION = 1;

    /** @var list<string> */
    public const TABLES = ['platforms', 'deployments', 'keys', 'login_states', 'tickets', 'cache', 'participants', 'outbox'];

    public function __construct(private CDbConnection $db)
    {
    }

    public static function table(string $name): string
    {
        return '{{lti1p3_' . $name . '}}';
    }

    public function isInstalled(): bool
    {
        foreach (self::TABLES as $name) {
            if ($this->db->schema->getTable(self::table($name), true) === null) {
                return false;
            }
        }
        return true;
    }

    public function install(): void
    {
        foreach ($this->definitions() as $name => [$columns, $indexes]) {
            if ($this->db->schema->getTable(self::table($name), true) !== null) {
                continue;
            }
            $this->db->createCommand()->createTable(self::table($name), $columns, $this->tableOptions());
            foreach ($indexes as $suffix => [$column, $unique]) {
                $this->db->createCommand()->createIndex('{{lti1p3_' . $suffix . '}}', self::table($name), $column, $unique);
            }
        }
        $this->db->schema->refresh();
    }

    public function uninstall(): void
    {
        foreach (array_reverse(self::TABLES) as $name) {
            if ($this->db->schema->getTable(self::table($name), true) !== null) {
                $this->db->createCommand()->dropTable(self::table($name));
            }
        }
        $this->db->schema->refresh();
    }

    private function tableOptions(): string
    {
        return $this->db->driverName === 'mysql' ? 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    }

    /**
     * Hashes are SHA-256 in hexadecimal form. They keep unique indexes short and lookups case sensitive on every database.
     *
     * @return array<string, array{array<string, string>, array<string, array{string, bool}>}>
     */
    private function definitions(): array
    {
        return [
            'platforms' => [[
                'id' => 'pk',
                'name' => 'string(191) NOT NULL',
                'issuer' => 'text NOT NULL',
                'client_id' => 'text NOT NULL',
                'lookup_hash' => 'string(64) NOT NULL',
                'auth_login_url' => 'text NOT NULL',
                'auth_token_url' => 'text NOT NULL',
                'jwks_url' => 'text NOT NULL',
                'auth_audience' => 'text',
                'enabled' => 'integer NOT NULL DEFAULT 1',
                'created_at' => 'integer NOT NULL',
            ], ['platform_lookup' => ['lookup_hash', true]]],
            'deployments' => [[
                'id' => 'pk',
                'platform_id' => 'integer NOT NULL',
                'deployment_id' => 'text NOT NULL',
                'lookup_hash' => 'string(64) NOT NULL',
                'enabled' => 'integer NOT NULL DEFAULT 0',
                'created_at' => 'integer NOT NULL',
            ], ['deployment_lookup' => ['lookup_hash', true], 'deployment_platform' => ['platform_id', false]]],
            'keys' => [[
                'id' => 'pk',
                'kid' => 'string(64) NOT NULL',
                'private_key' => 'text NOT NULL',
                'created_at' => 'integer NOT NULL',
                'retired_at' => 'integer NOT NULL DEFAULT 0',
            ], ['key_kid' => ['kid', true]]],
            'login_states' => [[
                'id' => 'pk',
                'state_hash' => 'string(64) NOT NULL',
                'nonce_hash' => 'string(64) NOT NULL',
                'browser_hash' => 'string(64) NOT NULL',
                'platform_id' => 'integer NOT NULL',
                'storage_target' => 'string(191)',
                'used' => 'integer NOT NULL DEFAULT 0',
                'expires_at' => 'integer NOT NULL',
            ], ['state_hash' => ['state_hash', true], 'state_expiry' => ['expires_at', false]]],
            'tickets' => [[
                'id' => 'pk',
                'ticket_hash' => 'string(64) NOT NULL',
                'purpose' => 'string(32) NOT NULL',
                'payload' => 'mediumtext NOT NULL',
                'used' => 'integer NOT NULL DEFAULT 0',
                'expires_at' => 'integer NOT NULL',
            ], ['ticket_hash' => ['ticket_hash', true], 'ticket_expiry' => ['expires_at', false]]],
            'cache' => [[
                'id' => 'pk',
                'cache_hash' => 'string(64) NOT NULL',
                'value' => 'mediumtext NOT NULL',
                'created_at' => 'integer NOT NULL',
                'expires_at' => 'integer NOT NULL',
            ], ['cache_hash' => ['cache_hash', true], 'cache_expiry' => ['expires_at', false]]],
            // Random identifiers instead of a sequence: the order of rows must not reveal who took part when.
            'participants' => [[
                'id' => 'string(32) NOT NULL PRIMARY KEY',
                'platform_id' => 'integer NOT NULL',
                'survey_id' => 'integer NOT NULL',
                'person_hash' => 'string(64) NOT NULL',
                'link_hash' => 'string(64) NOT NULL',
                'attempt' => 'integer NOT NULL DEFAULT 1',
                'teacher' => 'integer NOT NULL DEFAULT 0',
                'attempt_hash' => 'string(64) NOT NULL',
                'token_hash' => 'string(64) NOT NULL',
                'token' => 'string(64) NOT NULL',
                'launch_data' => 'mediumtext NOT NULL',
            ], [
                'participant_attempt' => ['attempt_hash', true],
                'participant_token' => ['token_hash', true],
                'participant_person' => ['person_hash', false],
                'participant_link' => ['link_hash', false],
                'participant_survey' => ['survey_id', false],
                'participant_platform' => ['platform_id', false],
            ]],
            'outbox' => [[
                'id' => 'string(32) NOT NULL PRIMARY KEY',
                'participant_id' => 'string(32) NOT NULL',
                'platform_id' => 'integer NOT NULL',
                'survey_id' => 'integer NOT NULL',
                'person_hash' => 'string(64) NOT NULL',
                'payload' => 'mediumtext NOT NULL',
                'held' => 'integer NOT NULL DEFAULT 0',
                'attempts' => 'integer NOT NULL DEFAULT 0',
                'next_attempt_at' => 'integer NOT NULL DEFAULT 0',
                'failed' => 'integer NOT NULL DEFAULT 0',
                'last_error' => 'string(255)',
            ], [
                'outbox_participant' => ['participant_id', true],
                'outbox_due' => ['next_attempt_at', false],
                'outbox_survey' => ['survey_id', false],
            ]],
        ];
    }
}
