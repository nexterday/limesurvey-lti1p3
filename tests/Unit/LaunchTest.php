<?php

/**
 * This file is part of the LTI 1.3 tool for LimeSurvey.
 *
 * @author    Nexterday <https://github.com/nexterday>
 * @copyright 2026 Nexterday
 * @license   GPL-3.0-or-later, see the file LICENSE
 */

declare(strict_types=1);

namespace Nexterday\LimeSurvey\Lti1p3\Tests\Unit;

use Nexterday\LimeSurvey\Lti1p3\Platform\Platform;
use Nexterday\LimeSurvey\Lti1p3\Protocol\Launch;
use Nexterday\LimeSurvey\Lti1p3\Protocol\Lti;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LaunchTest extends TestCase
{
    private const M = 'http://purl.imsglobal.org/vocab/lis/v2/membership';
    private const I = 'http://purl.imsglobal.org/vocab/lis/v2/institution/person';

    /**
     * @param array<string, mixed> $claims
     */
    private static function launch(array $claims): Launch
    {
        return new Launch(new Platform(1, 'P', 'https://p', 'c', 'https://p/a', 'https://p/t', 'https://p/k'), $claims);
    }

    /**
     * @param list<string> $roles
     */
    #[DataProvider('roles')]
    public function testRoles(array $roles, bool $teacher, bool $mentor): void
    {
        $launch = self::launch([Lti::ROLES => $roles]);
        self::assertSame([$teacher, $mentor], [$launch->isTeacher(), $launch->isMentorOnly()]);
    }

    /**
     * @return array<string, array{list<string>, bool, bool}>
     */
    public static function roles(): array
    {
        return [
            'none' => [[], false, false],
            'learner' => [[self::M . '#Learner'], false, false],
            'instructor' => [[self::M . '#Instructor'], true, false],
            'short name' => [['Instructor'], true, false],
            'teaching assistant' => [[self::M . '/Instructor#TeachingAssistant'], true, false],
            'teacher elsewhere in the institution' => [[self::I . '#Instructor', self::M . '#Learner'], false, false],
            'similar name' => [['https://evil.example/membership#Instructor', self::M . '#InstructorX'], false, false],
            'mentor' => [[self::M . '#Mentor', self::I . '#Other'], false, true],
            'mentor and learner' => [[self::M . '#Mentor', self::M . '#Learner'], false, false],
        ];
    }

    public function testSurveyNumber(): void
    {
        $cases = [
            [[Lti::CUSTOM => ['survey' => '123']], 123],
            [[Lti::CUSTOM => ['survey' => 123]], 123],
            [[Lti::CUSTOM => ['survey' => '123abc']], 0],
            [[Lti::CUSTOM => ['survey' => ['1']]], 0],
            [[Lti::TARGET_LINK_URI => 'https://s/launch?survey=55'], 55],
            [[Lti::TARGET_LINK_URI => 'https://s/function/launch/survey/56'], 56],
            [[Lti::TARGET_LINK_URI => 'https://s/survey/index/sid/9'], 0],
            [[Lti::CUSTOM => 'text'], 0],
        ];
        foreach ($cases as [$claims, $expected]) {
            self::assertSame($expected, self::launch($claims)->surveyId());
        }
    }

    public function testUnsafeReturnAddressIsIgnored(): void
    {
        foreach (['javascript:alert(1)', 'http://a.example', ['x']] as $url) {
            self::assertSame('', self::launch([Lti::PRESENTATION => ['return_url' => $url]])->returnUrl());
        }
        self::assertSame('https://a.example/x', self::launch([Lti::PRESENTATION => ['return_url' => 'https://a.example/x']])->returnUrl());
    }
}
