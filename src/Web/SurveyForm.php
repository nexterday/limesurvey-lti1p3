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
use Nexterday\LimeSurvey\Lti1p3\Survey\SurveyInfo;
use Nexterday\LimeSurvey\Lti1p3\Survey\SurveyOptions;

/**
 * Fields in the plugin settings of a survey.
 */
final class SurveyForm
{
    /**
     * @param Closure(string): string $t
     */
    public function __construct(private Closure $t)
    {
    }

    /**
     * @param array<string, mixed> $values
     * @param array<int, string> $platforms names by platform ID
     * @return array<string, array<string, mixed>>
     */
    public function fields(SurveyInfo $survey, array $values, array $platforms, string $link): array
    {
        $t = $this->t;
        $e = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $current = static fn (string $key): mixed => $values[$key] ?? SurveyOptions::DEFAULTS[$key];
        foreach ($survey->options->platforms as $id) {
            // Without this entry, saving the form would drop the last limit and open the survey to every platform.
            $platforms += [$id => sprintf($t('Deleted platform %d'), $id)];
        }
        $yesNo = ['1' => $t('Yes'), '0' => $t('No')];
        $fields = [
            'enabled' => [
                'type' => 'select',
                'label' => $t('Open this survey from learning platforms (LTI 1.3)'),
                'options' => $yesNo,
                'help' => $t('This creates a participant list. From then on only people with an access code can take part, not everybody with the address of the survey.'),
                'current' => $current('enabled'),
            ],
        ];
        if ($survey->options->enabled) {
            $state = $survey->isReady() ? $t('Ready.') : $t('Not ready yet: the survey must be active and needs a participant list.');
            $fields['link_info'] = [
                'type' => 'info',
                'content' => '<div class="alert alert-info">' . $e($state) . '<br>' . $e($t('Address for a manual link:')) . ' <code>' . $e($link) . '</code></div>',
            ];
        }
        if ($survey->anonymous) {
            $fields['anonymous_info'] = [
                'type' => 'info',
                'content' => '<div class="alert alert-warning"><strong>' . $e($t('Anonymous survey')) . '</strong><br>'
                    . $e($t('Answers are stored without a link to the person. The platform learns only that somebody has taken part. In small groups, answers can still point to a person through their content or the time.')) . ' '
                    . $e($t('Switch off the date stamp and the IP address in the survey settings.')) . '</div>',
            ];
        }
        return $fields + [
            'platforms' => [
                'type' => 'select',
                'label' => $t('Allowed learning platforms'),
                'options' => $platforms,
                'htmlOptions' => ['multiple' => true],
                'help' => $t('No selection means all connected platforms.'),
                'current' => array_map('strval', $survey->options->platforms),
            ],
            'listed' => [
                'type' => 'select',
                'label' => $t('Teachers can find this survey in the list on their platform'),
                'options' => $yesNo,
                'help' => $t('The title and description are then visible to teachers of the allowed platforms.'),
                'current' => $current('listed'),
            ],
            'grade' => [
                'type' => 'select',
                'label' => $t('Result sent to the platform'),
                'options' => [
                    SurveyOptions::GRADE_COMPLETED => $t('Full points for taking part'),
                    SurveyOptions::GRADE_SCORE => $t('Points from the survey (not for anonymous surveys)'),
                    SurveyOptions::GRADE_NONE => $t('Nothing'),
                ],
                'current' => $current('grade'),
            ],
            'score_expression' => [
                'type' => 'string',
                'label' => $t('Expression for the points'),
                'help' => $t('For example {ASSESSMENT_CURRENT_TOTAL} or {sum(Q1.value, Q2.value)}.'),
                'current' => $current('score_expression'),
            ],
            'score_maximum' => ['type' => 'float', 'label' => $t('Highest possible points'), 'current' => $current('score_maximum')],
            'scope' => [
                'type' => 'select',
                'label' => $t('A person can take part'),
                'options' => [
                    SurveyOptions::SCOPE_ACTIVITY => $t('once in every activity that uses this survey'),
                    SurveyOptions::SCOPE_SURVEY => $t('once on the whole platform'),
                ],
                'current' => $current('scope'),
            ],
            'repeat' => ['type' => 'select', 'label' => $t('Allow taking part again after completion'), 'options' => $yesNo, 'current' => $current('repeat')],
            'anonymous_group' => [
                'type' => 'int',
                'label' => $t('Anonymous surveys: send results only after this number of people have finished'),
                'help' => $t('Between 1 and 50. With 1, the time in the grade book can show who gave which answers. When the survey closes, the remaining results are sent, even if fewer people took part.'),
                'current' => $current('anonymous_group'),
            ],
            'identity' => [
                'type' => 'select',
                'label' => $t('Store name and email address from the platform in the participant list'),
                'options' => $yesNo,
                'help' => $t('Needed for invitations and reminders from LimeSurvey. Never done for anonymous surveys.'),
                'current' => $current('identity'),
            ],
            'attributes' => [
                'type' => 'text',
                'label' => $t('Store more details in participant attributes'),
                'help' => $t('One per line, for example attribute_1=course_title. Never done for anonymous surveys. Possible values:') . ' '
                    . implode(', ', SurveyOptions::ATTRIBUTE_SOURCES) . ', custom.NAME',
                'current' => $current('attributes'),
            ],
            'teacher_answers' => [
                'type' => 'select',
                'label' => $t('Show the answers of a person in the grade book of the platform'),
                'options' => $yesNo,
                'help' => $t('Teachers of the course and the person can then read the answers. Never done for anonymous surveys.'),
                'current' => $current('teacher_answers'),
            ],
            'legacy_key' => [
                'type' => 'string',
                'label' => $t('Move from LTI 1.1: old consumer key'),
                'help' => $t('Only needed if people have already taken part through an LTI 1.1 plugin and should keep their entry.'),
                'current' => $current('legacy_key'),
            ],
            'legacy_secret' => [
                'type' => 'password',
                'label' => $t('Move from LTI 1.1: old shared secret'),
                'help' => $current('legacy_secret') !== ''
                    ? $t('A secret is stored. Leave this empty to keep it. To delete it, empty the consumer key.')
                    : $t('The secret is stored encrypted and never shown again.'),
                'current' => '',
            ],
        ];
    }
}
