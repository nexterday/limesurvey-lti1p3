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

/**
 * LTI settings of one survey.
 */
final class SurveyOptions
{
    public const GRADE_NONE = 'none';
    public const GRADE_COMPLETED = 'completed';
    public const GRADE_SCORE = 'score';
    public const SCOPE_ACTIVITY = 'activity';
    public const SCOPE_SURVEY = 'survey';

    public const DEFAULTS = [
        'enabled' => '0',
        'platforms' => [],
        'listed' => '1',
        'grade' => self::GRADE_COMPLETED,
        'score_expression' => '{ASSESSMENT_CURRENT_TOTAL}',
        'score_maximum' => '100',
        'scope' => self::SCOPE_ACTIVITY,
        'repeat' => '0',
        'identity' => '0',
        'attributes' => '',
        'teacher_answers' => '0',
        'anonymous_group' => '5',
        'legacy_key' => '',
        'legacy_secret' => '',
    ];

    public const ATTRIBUTE_SOURCES = ['course_id', 'course_label', 'course_title', 'activity_title', 'platform', 'role', 'user_id', 'groups'];

    /**
     * @param list<int> $platforms empty means every platform
     * @param array<string, string> $attributes column => source
     */
    public function __construct(
        public readonly bool $enabled,
        public readonly array $platforms,
        public readonly bool $listed,
        public readonly string $grade,
        public readonly string $scoreExpression,
        public readonly float $scoreMaximum,
        public readonly string $scope,
        public readonly bool $repeat,
        public readonly bool $identity,
        public readonly array $attributes,
        public readonly bool $teacherAnswers,
        public readonly int $anonymousGroup,
        public readonly string $legacyKey,
        public readonly string $legacySecret
    ) {
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function fromArray(array $raw): self
    {
        $text = static fn (string $key): string => is_scalar($raw[$key] ?? null) ? trim((string) $raw[$key]) : (string) (is_array(self::DEFAULTS[$key]) ? '' : self::DEFAULTS[$key]);
        $platforms = is_array($raw['platforms'] ?? null) ? $raw['platforms'] : array_filter(explode(',', $text('platforms')));
        $grade = in_array($text('grade'), [self::GRADE_NONE, self::GRADE_COMPLETED, self::GRADE_SCORE], true) ? $text('grade') : self::GRADE_NONE;
        $maximum = (float) str_replace(',', '.', $text('score_maximum'));
        return new self(
            $text('enabled') === '1',
            array_values(array_filter(array_map('intval', array_filter($platforms, 'is_scalar')))),
            $text('listed') === '1',
            $grade,
            $text('score_expression'),
            is_finite($maximum) && $maximum > 0 ? $maximum : 100.0,
            $text('scope') === self::SCOPE_SURVEY ? self::SCOPE_SURVEY : self::SCOPE_ACTIVITY,
            $text('repeat') === '1',
            $text('identity') === '1',
            self::parseAttributes($text('attributes')),
            $text('teacher_answers') === '1',
            max(1, min(50, (int) $text('anonymous_group'))),
            $text('legacy_key'),
            $text('legacy_secret')
        );
    }

    public function allows(int $platformId): bool
    {
        return $this->enabled && ($this->platforms === [] || in_array($platformId, $this->platforms, true));
    }

    /**
     * Anonymous surveys report only that somebody took part, never a score.
     */
    public function gradeFor(bool $anonymous): string
    {
        return $anonymous && $this->grade === self::GRADE_SCORE ? self::GRADE_COMPLETED : $this->grade;
    }

    /**
     * @return array<string, string>
     */
    private static function parseAttributes(string $text): array
    {
        $attributes = [];
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            if (
                preg_match('/^\s*(attribute_\d{1,3})\s*=\s*([a-z_]+|custom\.[A-Za-z0-9_-]{1,64})\s*$/', $line, $match) === 1
                && (in_array($match[2], self::ATTRIBUTE_SOURCES, true) || str_starts_with($match[2], 'custom.'))
            ) {
                $attributes[$match[1]] = $match[2];
            }
        }
        return $attributes;
    }
}
