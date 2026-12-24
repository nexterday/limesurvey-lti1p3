<?php

/**
 * This file is part of the LTI 1.3 tool for LimeSurvey.
 *
 * @author    Nexterday <https://github.com/nexterday>
 * @copyright 2026 Nexterday
 * @license   GPL-3.0-or-later, see the file LICENSE
 */

declare(strict_types=1);

namespace Nexterday\LimeSurvey\Lti1p3\Survey;

use Closure;
use LimeExpressionManager;
use LimeSurvey\Models\Services\SurveySessionState;
use SettingGlobal;
use Survey;
use SurveyDynamic;
use SurveyLanguageSetting;
use Token;
use Yii;

/**
 * The only place that touches surveys, participants and answers of LimeSurvey.
 */
final class SurveyGateway
{
    private const TOKEN_LENGTH = 24;

    /**
     * @param Closure(int): SurveyOptions $options
     */
    public function __construct(private Closure $options)
    {
    }

    public function find(int $surveyId, string $locale = ''): ?SurveyInfo
    {
        $survey = $surveyId > 0 ? Survey::model()->findByPk($surveyId) : null;
        return $survey === null ? null : $this->describe($survey, $locale);
    }

    /**
     * Surveys that teachers of a platform may choose.
     *
     * @return list<SurveyInfo>
     */
    public function selectable(int $platformId, string $locale): array
    {
        $found = [];
        foreach (Survey::model()->findAll(['condition' => "active = 'Y'", 'order' => 'sid']) as $survey) {
            $options = ($this->options)((int) $survey->sid);
            if ($options->allows($platformId) && $options->listed) {
                $info = $this->describe($survey, $locale);
                if ($info->isReady() && !$info->hasClosed) {
                    $found[] = $info;
                }
            }
        }
        usort($found, static fn (SurveyInfo $a, SurveyInfo $b): int => strnatcasecmp($a->title, $b->title));
        return $found;
    }

    public function createParticipantTable(int $surveyId): bool
    {
        $survey = Survey::model()->findByPk($surveyId);
        if ($survey === null) {
            return false;
        }
        if ($survey->hasTokensTable) {
            return true;
        }
        $created = (bool) Token::createTable($surveyId);
        Yii::app()->db->schema->getTable('{{tokens_' . $surveyId . '}}', true);
        return $created;
    }

    /**
     * Participants of anonymous surveys get random numbers. A sequence could be compared with the sequence of the answers.
     *
     * @param array<string, string> $data columns of the participant list
     */
    public function createParticipant(int $surveyId, array $data, bool $randomNumber): string
    {
        $token = Token::create($surveyId);
        if ($randomNumber) {
            do {
                $number = random_int(1000000, 1000000000);
            } while (Token::model($surveyId)->findByPk($number) !== null);
            $token->tid = $number;
        }
        foreach ($data as $column => $value) {
            if ($value !== '' && $token->hasAttribute($column)) {
                $token->setAttribute($column, $value);
            }
        }
        $token->generateToken(self::TOKEN_LENGTH);
        if (!$token->validate()) {
            // Names and addresses come from outside. An unusual one must not keep somebody from taking part.
            foreach (array_keys($token->getErrors()) as $column) {
                if ($column !== 'token') {
                    $token->setAttribute($column, null);
                }
            }
        }
        if (!$token->encryptSave(true)) {
            throw new \RuntimeException('The participant could not be saved.');
        }
        return (string) $token->token;
    }

    public function deleteParticipant(int $surveyId, string $token): void
    {
        Token::model($surveyId)->deleteAllByAttributes(['token' => $token]);
    }

    /**
     * Null if the participant no longer exists, for example because the survey was closed and opened again.
     */
    public function isCompleted(int $surveyId, string $token): ?bool
    {
        $record = Token::model($surveyId)->findByAttributes(['token' => $token]);
        return $record === null ? null : !in_array($record->completed, ['N', '', null], true);
    }

    /**
     * False for somebody whose participation ended because a quota was full.
     */
    public function hasFinished(int $surveyId, string $token): bool
    {
        $record = Token::model($surveyId)->findByAttributes(['token' => $token]);
        return $record !== null && !in_array($record->completed, ['N', 'Q', '', null], true);
    }

    /**
     * Participant that the plugin for LTI 1.1 created for the same person and link.
     */
    public function findLegacyParticipant(int $surveyId, string $resourceLinkId, string $userId): string
    {
        $model = Token::model($surveyId);
        if (!$model->hasAttribute('attribute_3') || !$model->hasAttribute('attribute_4')) {
            return '';
        }
        $record = $model->findByAttributes(['attribute_3' => $resourceLinkId, 'attribute_4' => $userId]);
        return $record === null ? '' : (string) $record->token;
    }

    public function startUrl(int $surveyId, string $token, string $language): string
    {
        return Yii::app()->createPublicUrl('survey/index', array_filter([
            'sid' => (string) $surveyId,
            'token' => $token,
            'lang' => $language,
            'newtest' => 'Y',
        ]));
    }

    /**
     * Token of the person who is answering right now.
     */
    public function currentToken(int $surveyId): string
    {
        if (class_exists(SurveySessionState::class)) {
            return (string) SurveySessionState::forSurvey($surveyId)->getToken();
        }
        $session = Yii::app()->session['survey_' . $surveyId] ?? [];
        return is_array($session) && is_scalar($session['token'] ?? null) ? (string) $session['token'] : '';
    }

    /**
     * Only valid while LimeSurvey finishes a survey, because the expression uses the answers of the current session.
     */
    public function currentScore(string $expression): ?float
    {
        $value = str_replace(',', '.', trim(strip_tags((string) LimeExpressionManager::ProcessStepString($expression, [], 3, true))));
        return is_numeric($value) && is_finite((float) $value) ? (float) $value : null;
    }

    /**
     * Answers of a person, only for surveys that are not anonymous.
     *
     * @return list<array{question: string, answer: string}>
     */
    public function answers(SurveyInfo $survey, string $token, string $language): array
    {
        if ($survey->anonymous || !$survey->active || $token === '') {
            return [];
        }
        $response = SurveyDynamic::model($survey->id)->find([
            'condition' => 'token = :token AND submitdate IS NOT NULL',
            'params' => [':token' => $token],
            'order' => 'id DESC',
        ]);
        if ($response === null) {
            return [];
        }
        Yii::app()->loadHelper('common');
        $answers = [];
        foreach (getFullResponseTable($survey->id, (int) $response->id, $language, false) as $key => $row) {
            // Technical columns such as the IP address or the token are not answers.
            if (preg_match('/^(Q\d|\d+X)/', (string) $key) !== 1) {
                continue;
            }
            $answers[] = [
                'question' => self::plain(trim(($row[0] ?? '') . ' ' . ($row[1] ?? ''))),
                'answer' => self::plain((string) ($row[2] ?? '')),
            ];
        }
        return $answers;
    }

    private static function hasClosed(Survey $survey): bool
    {
        if ($survey->active !== 'Y') {
            return true;
        }
        if ((int) Yii::app()->getConfig('versionnumber') >= 7) {
            return $survey->getState() === 'expired';
        }
        // LimeSurvey 6 can shift its clock with a setting, but scheduled tasks do not load it.
        $shift = SettingGlobal::model()->findByPk('timeadjust')->stg_value ?? '';
        $now = strtotime(trim($shift)) ?: time();
        return (string) $survey->expires !== '' && strtotime((string) $survey->expires) < $now;
    }

    private static function plain(string $html): string
    {
        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private function describe(Survey $survey, string $locale): SurveyInfo
    {
        $id = (int) $survey->sid;
        $languages = array_values(array_map('strval', array_filter($survey->getAllLanguages())));
        $language = $languages[0] ?? 'en';
        foreach ($languages as $candidate) {
            if (strcasecmp($candidate, str_replace('_', '-', $locale)) === 0 || strcasecmp($candidate, (string) strtok($locale, '-_')) === 0) {
                $language = $candidate;
                break;
            }
        }
        $texts = SurveyLanguageSetting::model()->findByPk(['surveyls_survey_id' => $id, 'surveyls_language' => $language]);
        $title = $texts === null ? '' : self::plain((string) $texts->surveyls_title);
        return new SurveyInfo(
            $id,
            $title !== '' ? $title : (string) $id,
            $texts === null ? '' : mb_substr(self::plain((string) $texts->surveyls_description), 0, 500),
            $survey->active === 'Y',
            $survey->anonymized === 'Y',
            (bool) $survey->hasTokensTable,
            $survey->alloweditaftercompletion === 'Y',
            $languages,
            (string) $survey->startdate,
            (string) $survey->expires,
            self::hasClosed($survey),
            ($this->options)($id)
        );
    }
}
