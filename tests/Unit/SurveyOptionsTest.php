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

use Nexterday\LimeSurvey\Lti1p3\Http\HttpException;
use Nexterday\LimeSurvey\Lti1p3\Protocol\LtiException;
use Nexterday\LimeSurvey\Lti1p3\Security\Hash;
use Nexterday\LimeSurvey\Lti1p3\Service\Grades;
use Nexterday\LimeSurvey\Lti1p3\Survey\SurveyInfo;
use Nexterday\LimeSurvey\Lti1p3\Survey\SurveyOptions;
use PHPUnit\Framework\TestCase;

final class SurveyOptionsTest extends TestCase
{
    public function testDefaultsAreClosedAndSparing(): void
    {
        $options = SurveyOptions::fromArray([]);
        self::assertFalse($options->enabled);
        self::assertFalse($options->allows(1));
        self::assertFalse($options->identity);
        self::assertFalse($options->teacherAnswers);
        self::assertSame(5, $options->anonymousGroup);
    }

    public function testUnusualValues(): void
    {
        $options = SurveyOptions::fromArray(['enabled' => '1', 'platforms' => '2,x,3', 'grade' => 'evil', 'score_maximum' => '-1', 'anonymous_group' => '0', 'scope' => ['a'],
            'attributes' => "attribute_1 = course_title\nattribute_2=secret\nfirstname=user_id\nattribute_3=custom.my-key"]);
        self::assertSame([2, 3], $options->platforms);
        self::assertTrue($options->allows(3));
        self::assertFalse($options->allows(4));
        self::assertSame(['none', 100.0, 1, 'activity'], [$options->grade, $options->scoreMaximum, $options->anonymousGroup, $options->scope]);
        self::assertSame(['attribute_1' => 'course_title', 'attribute_3' => 'custom.my-key'], $options->attributes);
        self::assertSame(12.5, SurveyOptions::fromArray(['score_maximum' => '12,5'])->scoreMaximum);
    }

    public function testAnonymousSurveysNeverSendPoints(): void
    {
        $options = SurveyOptions::fromArray(['grade' => 'score']);
        self::assertSame(['completed', 'score'], [$options->gradeFor(true), $options->gradeFor(false)]);
    }

    public function testLanguage(): void
    {
        $survey = new SurveyInfo(1, 'T', '', true, false, true, false, ['en', 'de', 'pt-BR'], '', '', false, SurveyOptions::fromArray([]));
        self::assertSame(['de', 'pt-BR', 'en', 'en'], [$survey->languageFor('de_CH'), $survey->languageFor('pt_BR'), $survey->languageFor('fr'), $survey->languageFor('')]);
    }

    public function testAddressesAndErrors(): void
    {
        self::assertSame('https://p/item/scores?type=1&a=b', Grades::subPath('https://p/item?type=1&a=b', 'scores'));
        self::assertSame('https://p/item/scores', Grades::subPath('https://p/item/', 'scores'));
        self::assertNotSame(Hash::of('ab', 'c'), Hash::of('a', 'bc'));
        self::assertSame('unknown_platform: a b', (new LtiException('unknown_platform', "a\r\nb"))->getMessage());
        self::assertLessThan(400, mb_strlen((new LtiException('unknown_platform', str_repeat("\xff", 9000)))->getMessage()));
        self::assertSame([true, false, false, false], [(new HttpException('', 422))->isPermanent(), (new HttpException('', 503))->isPermanent(), (new HttpException('', 429))->isPermanent(), (new HttpException(''))->isPermanent()]);
    }
}
