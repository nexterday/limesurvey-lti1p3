<?php

/**
 * This file is part of the LTI 1.3 tool for LimeSurvey.
 *
 * @author    Nexterday <https://github.com/nexterday>
 * @copyright 2026 Nexterday
 * @license   GPL-3.0-or-later, see the file LICENSE
 */

// Declarations of the LimeSurvey and Yii parts that the plugin uses, for static analysis only.

namespace {
    class CEvent { public function __construct(?object $sender = null) {} }
    class CDbException extends \Exception {}
    class CHttpException extends \Exception { public function __construct(int $status, ?string $message = null) {} }
    class CLogger { public const LEVEL_ERROR = 'error'; public const LEVEL_WARNING = 'warning'; }
    class CDbSchema { public function getTable(string $name, bool $refresh = false): ?object {} public function refresh(): void {} }
    /** @property CDbSchema $schema */
    class CDbConnection { public string $driverName; public function createCommand(): CDbCommand {} }
    class CDbCommand {
        public function select(string $columns = '*'): self {}
        public function selectDistinct(string $columns = '*'): self {}
        public function from(string $table): self {}
        public function join(string $table, string $on): self {}
        /** @param array<string, mixed> $params */
        public function where(string $conditions, array $params = []): self {}
        public function order(string $columns): self {}
        public function group(string $columns): self {} public function having(string $conditions): self {}
        public function limit(int $limit): self {}
        /** @return array<string, mixed>|false */
        public function queryRow() {}
        /** @return list<array<string, mixed>> */
        public function queryAll(): array {}
        /** @return list<mixed> */
        public function queryColumn(): array {}
        /** @return string|int|null|false */
        public function queryScalar() {}
        /** @param array<string, mixed> $columns */
        public function insert(string $table, array $columns): int {}
        /**
         * @param array<string, mixed> $columns
         * @param array<string, mixed> $params
         */
        public function update(string $table, array $columns, string $conditions = '', array $params = []): int {}
        /** @param array<string, mixed> $params */
        public function delete(string $table, string $conditions = '', array $params = []): int {}
        /** @param array<string, string> $columns */
        public function createTable(string $table, array $columns, string $options = ''): int {}
        public function dropTable(string $table): int {}
        public function createIndex(string $name, string $table, string $columns, bool $unique = false): int {}
    }
    class LSActiveRecord {
        /** @param array<string, mixed> $attributes */
        public function findByAttributes(array $attributes): ?static {}
        /** @param array<string, mixed> $attributes */
        public function deleteAllByAttributes(array $attributes): int {}
        public function findByPk(mixed $id): ?static {}
        /** @param array<string, mixed> $criteria */
        public function find(array $criteria): ?static {}
        /**
         * @param array<string, mixed> $criteria
         * @return list<static>
         */
        public function findAll(array $criteria): array {}
        public function hasAttribute(string $name): bool {}
        public function setAttribute(string $name, mixed $value): bool {}
        public function validate(): bool {}
        /** @return array<string, list<string>> */
        public function getErrors(): array {}
        public function encryptSave(bool $validate = false): bool {}
    }
    class Survey extends LSActiveRecord {
        public int $sid; public string $active; public string $anonymized; public bool $hasTokensTable; public string $alloweditaftercompletion; public ?string $startdate; public ?string $expires;
        public static function model(): self {}
        public function getState(): string {}
        /** @return list<string> */
        public function getAllLanguages(): array {}
    }
    class PluginSetting { public static function model(): self {} /** @param array<string, mixed> $values */ public function deleteAllByAttributes(array $values): int {} }
    class SettingGlobal extends LSActiveRecord { public ?string $stg_value; public static function model(): self {} }
    class SurveyLanguageSetting extends LSActiveRecord { public ?string $surveyls_title; public ?string $surveyls_description; public static function model(): self {} }
    class SurveyDynamic extends LSActiveRecord { public int $id; public static function model(int $id): self {} }
    class Token extends LSActiveRecord {
        public int $tid; public ?string $token; public ?string $completed;
        public static function model(int $id): self {}
        public static function create(int $id): self {}
        public static function createTable(int $id): mixed {}
        public function generateToken(?int $length = null): void {}
    }
    class Permission { public static function model(): self {} public function hasGlobalPermission(string $name, string $crud): bool {} public function hasSurveyPermission(int $id, string $name, string $crud): bool {} }
    class LimeExpressionManager { /** @param array<string, mixed> $fields */ public static function ProcessStepString(string $text, array $fields, int $levels, bool $static): string {} }
    class CHtml { /** @param array<string, string> $options */ public static function link(string $text, string $url, array $options = []): string {} public static function encode(string $text): string {} }
    class LsRequest { public function getIsPostRequest(): bool {} public function validateCsrfToken(CEvent $event): void {} public function redirect(string $url): never {} }
    class LsUser { public function setFlash(string $key, string $value): void {} public function getState(string $key, mixed $default = null): mixed {} public function setState(string $key, mixed $value): void {} }
    class LsUrlManager { public function getUrlFormat(): string {} }
    class LsApplication {
        public CDbConnection $db; public LsRequest $request; public LsUser $user;
        /** @var \ArrayAccess<string, mixed> */ public \ArrayAccess $session;
        /** @param array<string, string> $parameters */ public function createPublicUrl(string $route, array $parameters = []): string {}
        /** @param array<string, string> $parameters */ public function createUrl(string $route, array $parameters = []): string {}
        public function getConfig(string $name): mixed {} public function getComponent(string $id): ?object {} public function loadHelper(string $name): void {} public function setLanguage(string $code): void {} public function setFlashMessage(string $message, string $type = 'success'): void {} public function getUrlManager(): LsUrlManager {} public function end(): never {}
    }
    class Yii { public static function app(): LsApplication {} public static function log(string $message, string $level, string $category): void {} }
    function App(): LsApplication {}
    function gT(string $text): string {}
    /** @return array<string, mixed> */
    function getLanguageData(bool $order, string $language): array {}
    /** @return array<string, array<int, string|null>> */
    function getFullResponseTable(int $survey, int $response, string $language, bool $conditions): array {}
    class PluginEvent { public function get(?string $key = null, mixed $default = null): mixed {} public function set(string $key, mixed $value): void {} /** @param array<mixed> $value */ public function append(string $key, array $value): void {} public function setContent(object $plugin, string $content): void {} }
    abstract class PluginBase {
        /** @var int */ protected $id;
        /** @var string */ protected static $name;
        /** @var string */ protected static $description;
        /** @var string */ protected $storage;
        /** @var array<string, array<string, mixed>> */ protected $settings;
        /** @var list<string> */ protected $encryptedSettings;
        public function getEvent(): PluginEvent {} protected function subscribe(string $event): void {}
        protected function get(string $key, ?string $model = null, ?int $id = null, mixed $default = null): mixed {}
        protected function set(string $key, mixed $value, ?string $model = null, ?int $id = null): bool {}
        /**
         * @param bool $getValues
         * @return array<string, array<string, mixed>>
         */
        public function getPluginSettings($getValues = true) {}
        public function gT(string $text, string $escape = 'html'): string {} public function log(string $message, string $level = 'trace'): void {}
        /** @param array<string, mixed> $data */ public function renderPartial(string $view, array $data, bool $return = false): string {}
    }
}

namespace LimeSurvey\Menu {
    class Menu { /** @param array<string, mixed> $options */ public function __construct(array $options) {} }
}

namespace LimeSurvey\Models\Services {
    class SurveySessionState { public static function forSurvey(int $id): self {} public function getToken(): ?string {} }
}
