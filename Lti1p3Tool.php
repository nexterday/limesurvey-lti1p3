<?php

/**
 * LTI 1.3 tool for LimeSurvey.
 *
 * Copyright (C) 2026 Nexterday
 *
 * This program is free software: you can redistribute it and/or modify it under the terms of the GNU General Public
 * License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later
 * version. It is distributed WITHOUT ANY WARRANTY. See the file LICENSE for details.
 *
 * @author    Nexterday <https://github.com/nexterday>
 * @copyright 2026 Nexterday
 * @license   GPL-3.0-or-later
 */

use LimeSurvey\Menu\Menu;
use Nexterday\LimeSurvey\Lti1p3\Container;
use Nexterday\LimeSurvey\Lti1p3\Http\CurlHttpClient;
use Nexterday\LimeSurvey\Lti1p3\Security\Hash;
use Nexterday\LimeSurvey\Lti1p3\Security\SodiumCipher;
use Nexterday\LimeSurvey\Lti1p3\Security\UrlGuard;
use Nexterday\LimeSurvey\Lti1p3\Storage\Schema;
use Nexterday\LimeSurvey\Lti1p3\Survey\SurveyGateway;
use Nexterday\LimeSurvey\Lti1p3\Survey\SurveyOptions;
use Nexterday\LimeSurvey\Lti1p3\Web\AdminController;
use Nexterday\LimeSurvey\Lti1p3\Web\Controller;
use Nexterday\LimeSurvey\Lti1p3\Web\Input;
use Nexterday\LimeSurvey\Lti1p3\Web\Page;

defined('BASEPATH') || exit;

require_once __DIR__ . '/vendor/autoload.php';

class Lti1p3Tool extends PluginBase
{
    protected static $description = 'Opens surveys from learning platforms with LTI 1.3';
    protected static $name = 'Lti1p3Tool';

    protected $storage = 'DbStorage';

    /** @var string[] methods that LimeSurvey may call through its administration address */
    public $allowedPublicMethods = ['manage'];

    protected $encryptedSettings = ['legacy_secret'];

    protected $settings = [
        'tool_name' => [
            'type' => 'string',
            'default' => 'LimeSurvey',
        ],
        'private_networks' => [
            'type' => 'boolean',
            'default' => '0',
        ],
    ];

    private ?Container $container = null;

    public function init()
    {
        $this->subscribe('beforeActivate');
        $this->subscribe('newUnsecureRequest');
        $this->subscribe('afterSurveyComplete');
        $this->subscribe('beforeSurveySettings');
        $this->subscribe('newSurveySettings');
        $this->subscribe('beforeAdminMenuRender');
        $this->subscribe('afterSurveyDelete');
        $this->subscribe('cron');
        $this->subscribe('direct');
    }

    /**
     * @param bool $getValues
     * @return array<string, array<string, mixed>>
     */
    public function getPluginSettings($getValues = true)
    {
        $settings = parent::getPluginSettings($getValues);
        $settings['tool_name']['label'] = $this->text('Name shown on learning platforms');
        $settings['private_networks']['label'] = $this->text('Allow learning platforms in the internal network');
        $settings['private_networks']['help'] = $this->text('Switch this on only if a platform has an internal address (for example 10.x or 192.168.x). LimeSurvey may then send requests into your internal network. Loopback addresses and cloud metadata services stay blocked.');
        return $settings;
    }

    public function beforeActivate()
    {
        $missing = array_filter(['curl', 'json', 'openssl', 'mbstring', 'sodium'], static fn (string $name): bool => !extension_loaded($name));
        if (PHP_VERSION_ID < 80100 || $missing !== []) {
            $this->getEvent()->set('success', false);
            $this->getEvent()->set('message', 'This plugin needs PHP 8.1 or later. Missing PHP extensions: ' . ($missing === [] ? 'none' : implode(', ', $missing)));
            return;
        }
        (new Schema(App()->db))->install();
    }

    /**
     * Requests of learning platforms and their users.
     */
    public function newUnsecureRequest()
    {
        if ($this->getEvent()->get('target') !== self::$name) {
            return;
        }
        $page = new Page(__DIR__ . '/views/public', $this->text(...));
        $log = $this->report(...);
        $controller = new Controller($this->container(), $page, $this->text(...), $log);
        $controller->handle((string) $this->getEvent()->get('function'), Input::fromGlobals())->send();
        App()->end();
    }

    public function afterSurveyComplete()
    {
        $event = $this->getEvent();
        $surveyId = (int) $event->get('surveyId');
        // Without a response this was only a preview.
        if ($event->get('responseId') === null) {
            return;
        }
        try {
            $services = $this->container();
            $participant = $services->participants()->findByToken($surveyId, $services->surveys()->currentToken($surveyId));
            $survey = $participant === null ? null : $services->surveys()->find($surveyId);
            if ($participant === null || $survey === null) {
                return;
            }
            $waits = false;
            $grade = $survey->options->gradeFor($survey->anonymous);
            if ($grade !== SurveyOptions::GRADE_NONE) {
                $score = $survey->options->scoreMaximum;
                if ($grade === SurveyOptions::GRADE_SCORE) {
                    $score = $services->surveys()->currentScore($survey->options->scoreExpression);
                }
                if ($score === null) {
                    $this->report('The score expression of survey ' . $surveyId . ' gave no number. No result was sent.', CLogger::LEVEL_ERROR);
                } else {
                    $waits = $services->outbox()->add($participant, $survey, max(0.0, min($survey->options->scoreMaximum, $score)));
                    $services->outbox()->processAfterCompletion($survey, $participant['id']);
                }
            }
            if ($survey->anonymous && !$waits) {
                $services->participants()->forgetLaunchData($participant['id']);
            }
            $return = $participant['service']['return'] ?? '';
            if (is_string($return) && UrlGuard::isHttpsUrl($return)) {
                $link = CHtml::link($this->gT('Back to the course'), $return, ['class' => 'btn btn-primary', 'rel' => 'noreferrer']);
                $event->setContent($this, '<p>' . $link . '</p>');
            }
        } catch (Throwable $e) {
            // The answers are already stored. A problem with the result must not disturb the person.
            $this->report('Result of survey ' . $surveyId . ' not prepared. ' . get_class($e) . ': ' . $e->getMessage(), CLogger::LEVEL_ERROR);
        }
    }

    public function beforeSurveySettings()
    {
        $surveyId = (int) $this->getEvent()->get('survey');
        $survey = $this->container()->surveys()->find($surveyId);
        if ($survey === null) {
            return;
        }
        $platforms = [];
        foreach ($this->container()->platforms()->all() as $platform) {
            $platforms[(int) $platform->id] = $platform->name;
        }
        $form = new Nexterday\LimeSurvey\Lti1p3\Web\SurveyForm($this->text(...));
        $this->getEvent()->set('surveysettings.' . $this->id, [
            'name' => get_class($this),
            'settings' => $form->fields($survey, $this->surveyValues($surveyId), $platforms, $this->container()->launchUrl($surveyId)),
        ]);
    }

    public function newSurveySettings()
    {
        $surveyId = (int) $this->getEvent()->get('survey');
        $submitted = (array) $this->getEvent()->get('settings');
        if (!Permission::model()->hasSurveyPermission($surveyId, 'surveysettings', 'update')) {
            return;
        }
        $current = $this->surveyValues($surveyId) + SurveyOptions::DEFAULTS;
        if ($this->get('saved_for', 'Survey', $surveyId) !== $this->surveyMark($surveyId)) {
            // First save of a copied or imported survey: settings that were not accepted here must not come back.
            foreach (['enabled', 'teacher_answers', 'identity', 'legacy_key', 'legacy_secret'] as $key) {
                $this->set($key, $current[$key], 'Survey', $surveyId);
            }
        }
        $refused = false;
        foreach (SurveyOptions::DEFAULTS as $key => $default) {
            if (isset($submitted[$key]) && is_scalar($submitted[$key]) && !$this->mayChange($surveyId, $key, trim((string) $submitted[$key]), $current[$key])) {
                $refused = true;
            } elseif ($key === 'platforms') {
                // A list without a selection is not part of the submitted form.
                $chosen = array_filter((array) ($submitted[$key] ?? []), 'is_scalar');
                $this->set($key, implode(',', array_filter(array_map('intval', $chosen))), 'Survey', $surveyId);
            } elseif ($key === 'legacy_secret' && ($submitted[$key] ?? '') === '') {
                // The form never shows the stored secret, so an empty field means no change. It goes away with the key.
                if (($submitted['legacy_key'] ?? null) === '') {
                    $this->set($key, '', 'Survey', $surveyId);
                }
            } elseif (isset($submitted[$key]) && is_scalar($submitted[$key])) {
                $this->set($key, mb_substr(trim((string) $submitted[$key]), 0, 4000), 'Survey', $surveyId);
            }
        }
        $this->set('saved_for', $this->surveyMark($surveyId), 'Survey', $surveyId);
        if ($refused) {
            App()->setFlashMessage($this->gT('Some LTI settings were not changed. They need the permission to read responses or to update participants.'), 'warning');
        }
        if (($submitted['enabled'] ?? '0') === '1' && Permission::model()->hasSurveyPermission($surveyId, 'tokens', 'create')) {
            $this->container()->surveys()->createParticipantTable($surveyId);
        }
    }

    public function beforeAdminMenuRender()
    {
        if (!$this->mayManage()) {
            return;
        }
        $this->getEvent()->append('extraMenus', [new Menu([
            'isDropDown' => false,
            'label' => 'LTI 1.3',
            'href' => $this->adminUrl(),
            'iconClass' => 'ri-links-line',
        ])]);
    }

    /**
     * Administration page. LimeSurvey checks the login and, for every changing request, the CSRF token.
     */
    public function manage()
    {
        if (!$this->mayManage()) {
            throw new CHttpException(403, gT('You do not have permission to access this page.'));
        }
        $controller = new AdminController($this->container(), $this->text(...), $this->adminUrl(...));
        $request = App()->request;
        if ($request->getIsPostRequest()) {
            $request->validateCsrfToken(new CEvent($this));
            $result = $controller->change(Input::fromGlobals());
            App()->user->setFlash($result['type'], CHtml::encode($result['message']));
            if ($result['register'] !== '') {
                App()->user->setState('lti1p3_registration', $result['register']);
            }
            $request->redirect($result['url']);
        }
        $registration = (string) App()->user->getState('lti1p3_registration', '');
        App()->user->setState('lti1p3_registration', null);
        return $this->renderPartial('admin.manage', $controller->show(Input::fromGlobals()) + ['registration' => $registration], true);
    }

    /**
     * php application/commands/console.php plugin cron --interval=5
     */
    public function cron()
    {
        $services = $this->container();
        $services->finishClosedSurveys();
        $services->outbox()->process();
        $services->cleanup();
    }

    /**
     * php application/commands/console.php plugin index --target=Lti1p3Tool --function=status
     */
    public function direct()
    {
        if ($this->getEvent()->get('target') !== self::$name) {
            return;
        }
        $function = (string) $this->getEvent()->get('function');
        if ($function === 'send') {
            $result = $this->container()->outbox()->process();
            echo 'sent: ', $result['sent'], ', failed: ', $result['failed'], PHP_EOL;
        } elseif ($function === 'uninstall') {
            // Separate on purpose: deactivating the plugin keeps all data.
            if ($this->getEvent()->get('option') !== 'confirm') {
                echo 'This deletes all platforms, waiting results and settings of the plugin. Add --option=confirm to continue.', PHP_EOL;
                return;
            }
            (new Schema(App()->db))->uninstall();
            PluginSetting::model()->deleteAllByAttributes(['plugin_id' => $this->id]);
            echo 'The tables and settings of the plugin were deleted.', PHP_EOL;
        } else {
            foreach ($this->container()->outbox()->status() as $name => $amount) {
                echo $name, ': ', $amount, PHP_EOL;
            }
        }
    }

    public function afterSurveyDelete()
    {
        $model = $this->getEvent()->get('model');
        if ($model instanceof Survey) {
            $this->container()->participants()->deleteForSurvey((int) $model->sid);
        }
    }

    /**
     * Some settings pass on answers or personal data, so the right to change settings is not enough. Switching them off always works.
     */
    private function mayChange(int $surveyId, string $key, string $new, mixed $current): bool
    {
        $harmless = match ($key) {
            'teacher_answers', 'identity' => $new !== '1',
            'grade' => $new !== SurveyOptions::GRADE_SCORE,
            'attributes' => $new === '',
            'score_expression' => false,
            default => true,
        };
        if ($harmless || $new === $current) {
            return true;
        }
        return in_array($key, ['identity', 'attributes'], true)
            ? Permission::model()->hasSurveyPermission($surveyId, 'tokens', 'update')
            : Permission::model()->hasSurveyPermission($surveyId, 'responses', 'read');
    }

    /**
     * Writes to the log of LimeSurvey and to the list on the page LTI 1.3.
     */
    private function report(string $message, string $level): void
    {
        $this->log($message, $level);
        if ($level === CLogger::LEVEL_WARNING || $level === CLogger::LEVEL_ERROR) {
            try {
                $this->container()->problems()->add((string) strtok($message, ':'), $message);
            } catch (Throwable) {
                // The list is only a convenience.
            }
        }
    }

    private function mayManage(): bool
    {
        return Permission::model()->hasGlobalPermission('settings', 'update');
    }

    /**
     * @param array<string, string> $parameters
     */
    private function adminUrl(array $parameters = []): string
    {
        return App()->createUrl('admin/pluginhelper', ['sa' => 'fullpagewrapper', 'plugin' => self::$name, 'method' => 'manage'] + $parameters);
    }

    private function text(string $english): string
    {
        return $this->gT($english, 'unescaped');
    }

    /**
     * Some platforms drop the query string of an address, so the parameters become part of the path where LimeSurvey allows it.
     *
     * @param array<string, string> $parameters
     */
    private static function publicUrl(array $parameters): string
    {
        $route = 'plugins/unsecure';
        if (App()->getUrlManager()->getUrlFormat() !== 'path') {
            return App()->createPublicUrl($route, $parameters);
        }
        foreach ($parameters as $name => $value) {
            $route .= '/' . $name . '/' . rawurlencode($value);
        }
        return App()->createPublicUrl($route);
    }

    /**
     * @return array<string, mixed>
     */
    private function surveyValues(int $surveyId): array
    {
        $values = [];
        foreach (array_keys(SurveyOptions::DEFAULTS) as $key) {
            $value = $this->get($key, 'Survey', $surveyId);
            if ($value !== null) {
                $values[$key] = $value;
            }
        }
        if ($this->get('saved_for', 'Survey', $surveyId) !== $this->surveyMark($surveyId)) {
            // LimeSurvey copies plugin settings with a survey. The owner has to open the copy again.
            $values = ['enabled' => '0', 'teacher_answers' => '0', 'identity' => '0', 'legacy_key' => '', 'legacy_secret' => ''] + $values;
        }
        return $values;
    }

    /**
     * Belongs to one survey on this installation. Survey numbers alone are not enough, an import can keep them.
     */
    private function surveyMark(int $surveyId): string
    {
        $installation = (string) $this->get('installation_id', null, null, '');
        if ($installation === '') {
            $installation = Hash::randomToken();
            $this->set('installation_id', $installation);
        }
        return Hash::of('survey', $installation, $surveyId);
    }

    /**
     * Loading the component makes LimeSurvey create its keys if the installation has none yet.
     */
    private function installationKey(): string
    {
        App()->getComponent('sodium');
        return (string) App()->getConfig('encryptionsecretboxkey');
    }

    private function container(): Container
    {
        if ($this->container === null) {
            $proxyHost = (string) App()->getConfig('proxy_host_name');
            $proxy = $proxyHost !== '' ? $proxyHost . ':' . (int) App()->getConfig('proxy_host_port') : '';
            $this->container = new Container(
                App()->db,
                new SodiumCipher($this->installationKey()),
                new CurlHttpClient(new UrlGuard((string) $this->get('private_networks', null, null, '0') === '1'), $proxy),
                new SurveyGateway(fn (int $surveyId): SurveyOptions => SurveyOptions::fromArray($this->surveyValues($surveyId))),
                static fn (string $function, array $parameters): string => self::publicUrl(['plugin' => self::$name, 'function' => $function] + $parameters),
                static function (string $locale): string {
                    App()->loadHelper('surveytranslator');
                    $wanted = str_replace('_', '-', $locale);
                    $known = getLanguageData(false, 'en');
                    foreach ([$wanted, explode('-', $wanted)[0], (string) App()->getConfig('defaultlang')] as $code) {
                        foreach (array_keys($known) as $language) {
                            if (strcasecmp((string) $language, $code) === 0) {
                                App()->setLanguage((string) $language);
                                return (string) $language;
                            }
                        }
                    }
                    return 'en';
                },
                mb_substr((string) $this->get('tool_name', null, null, 'LimeSurvey'), 0, 100) ?: 'LimeSurvey'
            );
        }
        return $this->container;
    }
}
