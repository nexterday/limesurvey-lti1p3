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
use Nexterday\LimeSurvey\Lti1p3\Tests\Support\LimeSurvey;
use Nexterday\LimeSurvey\Lti1p3\Tests\Support\PageResult;
use Nexterday\LimeSurvey\Lti1p3\Tests\Support\TestPlatform;
use PHPUnit\Framework\TestCase;

abstract class IntegrationTestCase extends TestCase
{
    protected const TEACHER = ['https://purl.imsglobal.org/spec/lti/claim/roles' => ['http://purl.imsglobal.org/vocab/lis/v2/membership#Instructor']];

    protected LimeSurvey $ls;
    protected TestPlatform $platform;

    protected function setUp(): void
    {
        if (getenv('PUBLIC_URL') === false) {
            self::markTestSkipped('Needs the test environment: bin/test integration');
        }
        $this->ls = new LimeSurvey();
        $this->platform = new TestPlatform($this->ls);
    }

    protected function tearDown(): void
    {
        if (isset($this->platform)) {
            foreach (['outbox', 'participants', 'login_states', 'deployments'] as $table) {
                $this->ls->execute('DELETE FROM lime_lti1p3_' . $table . ' WHERE platform_id = ?', [$this->platform->id()]);
            }
            $this->ls->execute('DELETE FROM lime_lti1p3_platforms WHERE id = ?', [$this->platform->id()]);
        }
    }

    /**
     * @param array<string, string> $options
     */
    protected function survey(array $options = [], bool $anonymous = false, bool $participants = true, int $attributes = 0): int
    {
        $id = $this->ls->createSurvey('Survey <b>&amp; more', $anonymous, $participants, $attributes);
        $this->ls->setOptions($id, $options + ['enabled' => '1']);
        return $id;
    }

    protected function tokenOf(PageResult $page): string
    {
        self::assertSame(303, $page->status, $page->text());
        self::assertSame(1, preg_match('~token[/=]([A-Za-z0-9_-]+)~', $page->header('Location'), $match), $page->header('Location'));
        return $match[1];
    }

    /**
     * Opens the survey, answers its question and submits.
     */
    protected function complete(Browser $browser, PageResult $launch, string $answer = '7'): PageResult
    {
        self::assertSame(303, $launch->status, $launch->text());
        $page = $browser->get($launch->header('Location'));
        $fields = $page->hidden('sid');
        self::assertNotSame([], $fields, 'Survey form missing: ' . $page->text());
        self::assertSame(1, preg_match('/name="((?:Q\d+|\d+X\d+X\d+))"/', $page->body, $match), 'Question missing');
        $done = $browser->post($this->ls->url . '/index.php/' . $fields['sid'], [$match[1] => $answer, 'move' => 'movesubmit'] + $fields);
        self::assertStringContainsStringIgnoringCase('thank you', $done->text());
        return $done;
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function scores(): array
    {
        return array_map(static fn (array $entry): array => json_decode((string) $entry['body'], true), $this->platform->received('/scores'));
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function participants(int $surveyId): array
    {
        return $this->ls->rows('SELECT * FROM lime_tokens_' . $surveyId . ' ORDER BY tid');
    }

    protected function cron(): void
    {
        exec('php /var/www/html/application/commands/console.php plugin cron --interval=1 2>&1', $output, $code);
        self::assertSame(0, $code, implode("\n", $output));
    }
}
