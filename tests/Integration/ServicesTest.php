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

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Nexterday\LimeSurvey\Lti1p3\Security\Hash;
use Nexterday\LimeSurvey\Lti1p3\Tests\Support\Browser;
use Nexterday\LimeSurvey\Lti1p3\Tests\Support\PageResult;
use Nexterday\LimeSurvey\Lti1p3\Tests\Support\TestPlatform;

final class ServicesTest extends IntegrationTestCase
{
    private const LTI = TestPlatform::LTI;
    private const NRPS = ['https://purl.imsglobal.org/spec/lti-nrps/claim/namesroleservice' => ['context_memberships_url' => TestPlatform::URL . '/api/members', 'service_versions' => ['2.0']]];
    private const DL = 'https://purl.imsglobal.org/spec/lti-dl/claim/';

    /**
     * @return list<array<string, mixed>>
     */
    private static function members(int $count): array
    {
        $members = [['user_id' => 'teacher', 'roles' => ['Instructor'], 'status' => 'Active'], ['user_id' => 'gone', 'roles' => ['Learner'], 'status' => 'Inactive']];
        for ($i = 1; $i <= $count; $i++) {
            $members[] = ['user_id' => 'm' . $i, 'roles' => ['http://purl.imsglobal.org/vocab/lis/v2/membership#Learner'], 'status' => 'Active', 'given_name' => 'First' . $i, 'family_name' => 'Last' . $i, 'email' => 'm' . $i . '@example.com', 'group_enrollments' => [['group_id' => 'g1']]];
        }
        return $members;
    }

    /**
     * @param array<string, string> $extra
     */
    private function act(Browser $browser, PageResult $page, string $action, array $extra = []): PageResult
    {
        return $browser->post($this->platform->endpoint('teacher'), $extra + ['ticket' => $page->hidden('ticket')['ticket'] ?? '', 'action' => $action], [], false);
    }

    public function testPointsComeFromTheExpression(): void
    {
        $survey = $this->survey(['grade' => 'score', 'score_expression' => '{POINTS * 2}', 'score_maximum' => '20']);
        foreach (['u1' => ['7', 14], 'u2' => ['50', 20], 'u3' => ['-5', 0]] as $user => [$answer, $points]) {
            $browser = new Browser();
            $this->complete($browser, $this->platform->launch($browser, $survey, $user), $answer);
            $scores = $this->scores();
            self::assertEquals([$user, $points, 20], [end($scores)['userId'], end($scores)['scoreGiven'], end($scores)['scoreMaximum']]);
        }
    }

    public function testNothingIsSentWithoutGradingOrNumber(): void
    {
        foreach ([['grade' => 'none'], ['grade' => 'score', 'score_expression' => 'no number']] as $options) {
            $browser = new Browser();
            $this->complete($browser, $this->platform->launch($browser, $this->survey($options), 'u1'));
        }
        self::assertSame([], $this->scores());
    }

    public function testResultIsRepeatedAfterAnOutage(): void
    {
        $survey = $this->survey();
        $this->platform->configure(['down' => true]);
        $browser = new Browser();
        $this->complete($browser, $this->platform->launch($browser, $survey, 'u1'));
        $row = $this->ls->rows('SELECT * FROM lime_lti1p3_outbox WHERE survey_id = ?', [$survey])[0];
        self::assertSame([1, 0], [(int) $row['attempts'], (int) $row['failed']]);
        // Quotation marks never appear in encrypted text, short names can appear by chance.
        self::assertStringNotContainsString('"', (string) $row['payload'], 'The result must be stored encrypted');
        $this->platform->configure(['down' => false]);
        $this->ls->execute('UPDATE lime_lti1p3_outbox SET next_attempt_at = 0');
        $before = count($this->platform->received('/scores'));
        $this->cron();
        self::assertCount($before + 1, $this->platform->received('/scores'));
        self::assertSame([], $this->ls->rows('SELECT id FROM lime_lti1p3_outbox WHERE survey_id = ?', [$survey]));
    }

    public function testRefusedResultStopsAndTeacherCanRepeat(): void
    {
        $survey = $this->survey();
        $this->platform->configure(['score_status' => 422]);
        $browser = new Browser();
        $this->complete($browser, $this->platform->launch($browser, $survey, 'u1'));
        self::assertSame(1, (int) $this->ls->rows('SELECT failed FROM lime_lti1p3_outbox WHERE survey_id = ?', [$survey])[0]['failed']);
        $this->platform->configure(['score_status' => 200]);
        $foreign = $this->platform->launch(new Browser(), $survey, 't', self::TEACHER + [self::LTI . 'resource_link' => ['id' => 'link2']]);
        $this->act(new Browser(), $foreign, 'retry');
        self::assertCount(1, $this->ls->rows('SELECT id FROM lime_lti1p3_outbox WHERE survey_id = ?', [$survey]), 'Another activity must not change these results');
        $page = $this->platform->launch($browser, $survey, 't', self::TEACHER);
        self::assertStringContainsString('not accepted', $page->text());
        $this->act($browser, $page, 'retry');
        self::assertSame([], $this->ls->rows('SELECT id FROM lime_lti1p3_outbox WHERE survey_id = ?', [$survey]));
    }

    public function testGradeItemIsCreatedOnce(): void
    {
        $survey = $this->survey();
        $endpoint = ['scope' => ['https://purl.imsglobal.org/spec/lti-ags/scope/score', 'https://purl.imsglobal.org/spec/lti-ags/scope/lineitem'], 'lineitems' => TestPlatform::URL . '/api/lineitems'];
        foreach (['u1', 'u2'] as $user) {
            $browser = new Browser();
            $this->complete($browser, $this->platform->launch($browser, $survey, $user, ['https://purl.imsglobal.org/spec/lti-ags/claim/endpoint' => $endpoint]));
        }
        $created = array_filter($this->platform->received('/api/lineitems'), static fn (array $entry): bool => $entry['method'] === 'POST');
        self::assertCount(1, $created);
        self::assertCount(2, $this->scores());
    }

    public function testTeacherPageAndCourseList(): void
    {
        $survey = $this->survey(['identity' => '1', 'attributes' => "attribute_1=course_title\nattribute_2=groups\nattribute_3=evil"], false, true, 3);
        $this->platform->configure(['members' => self::members(5)]);
        $claims = self::TEACHER + self::NRPS + ['https://purl.imsglobal.org/spec/lti-gs/claim/groupsservice' => ['context_groups_url' => TestPlatform::URL . '/api/groups']];
        $browser = new Browser();
        $page = $this->platform->launch($browser, $survey, 't', $claims);
        self::assertSame(200, $page->status);
        self::assertStringContainsString('Results in the grade book 1', $page->text());
        self::assertCount(0, $this->participants($survey), 'Looking at the page must not make the teacher a participant');
        self::assertStringContainsString('New participants: 5', $this->act($browser, $page, 'load')->text());
        self::assertStringContainsString('New participants: 0', $this->act($browser, $page, 'load')->text());
        $rows = array_column($this->participants($survey), null, 'lastname');
        self::assertSame(['First3', 'm3@example.com', 'Biology', 'Group One'], [$rows['Last3']['firstname'], $rows['Last3']['email'], $rows['Last3']['attribute_1'], $rows['Last3']['attribute_2']]);
        self::assertSame($rows['Last3']['token'], $this->tokenOf($this->platform->launch(new Browser(), $survey, 'm3')));
        self::assertSame(200, $this->act($browser, $page, 'participate')->status);
        self::assertStringContainsString('expired_page', $this->act($browser, new PageResult(200, '', [], ''), 'load')->text());
    }

    public function testCourseListWithoutActivityFilterAndWithForeignPage(): void
    {
        $this->platform->configure(['members' => self::members(3), 'reject_rlid' => true]);
        $survey = $this->survey();
        $browser = new Browser();
        $page = $this->platform->launch($browser, $survey, 't', self::TEACHER + self::NRPS);
        self::assertStringContainsString('New participants: 3', $this->act($browser, $page, 'load')->text());
        $this->platform->configure(['reject_rlid' => false, 'evil_next' => $this->ls->url . '/steal']);
        self::assertSame(200, $this->act($browser, $page, 'load')->status);
        $this->platform->configure(['evil_next' => TestPlatform::URL . '/api/members?rlid=link1']);
        self::assertSame(200, $this->act($browser, $page, 'load')->status);
    }

    public function testCourseListIsNotLoadedForAnonymousSurveys(): void
    {
        $this->platform->configure(['members' => self::members(3)]);
        $survey = $this->survey([], true);
        $browser = new Browser();
        $page = $this->platform->launch($browser, $survey, 't', self::TEACHER + self::NRPS);
        self::assertStringNotContainsString('Load participants', $page->text());
        self::assertStringContainsString('no_permission', $this->act($browser, $page, 'load')->text());
        self::assertSame([], $this->participants($survey));
    }

    public function testTeacherPageHidesTheFirstAnonymousCompletion(): void
    {
        $survey = $this->survey(['anonymous_group' => '5'], true);
        $learner = new Browser();
        $launch = $this->platform->launch($learner, $survey, 'u1');
        $before = $this->platform->launch(new Browser(), $survey, 't', self::TEACHER)->text();
        $this->complete($learner, $launch);
        self::assertSame($before, $this->platform->launch(new Browser(), $survey, 't', self::TEACHER)->text());
    }

    public function testAccountDoesNotComeBackAfterAnonymousCompletion(): void
    {
        $survey = $this->survey(['anonymous_group' => '1'], true);
        $browser = new Browser();
        $this->complete($browser, $this->platform->launch($browser, $survey, 'u1'));
        $this->cron();
        $this->ls->execute("UPDATE lime_surveys SET alloweditaftercompletion = 'Y' WHERE sid = ?", [$survey]);
        self::assertSame(303, $this->platform->launch(new Browser(), $survey, 'u1')->status);
        self::assertSame('', $this->ls->rows('SELECT launch_data FROM lime_lti1p3_participants WHERE survey_id = ?', [$survey])[0]['launch_data']);
    }

    public function testCopiedSurveyIsClosed(): void
    {
        $survey = $this->survey(['teacher_answers' => '1', 'legacy_key' => 'old']);
        $copy = $this->ls->call('copy_survey', $survey, 'Copy');
        $copy = (int) (is_array($copy) ? ($copy['newsid'] ?? 0) : $copy);
        self::assertGreaterThan(0, $copy);
        $this->ls->call('activate_survey', $copy);
        $this->ls->call('activate_tokens', $copy);
        self::assertNotSame([], $this->ls->rows('SELECT id FROM lime_plugin_settings WHERE model_id = ?', [$copy]), 'LimeSurvey copies the settings');
        self::assertStringContainsString('survey_not_available', $this->platform->launch(new Browser(), $copy, 'u1')->text());
        self::assertSame(303, $this->platform->launch(new Browser(), $survey, 'u1')->status);
        // Saving the copy must not bring back what only the original was allowed to do.
        $admin = $this->ls->admin();
        $token = $admin->get($this->ls->url . '/index.php/admin/pluginhelper/sa/fullpagewrapper/plugin/Lti1p3Tool/method/manage')->hidden('YII_CSRF_TOKEN')['YII_CSRF_TOKEN'];
        $admin->post($this->ls->url . '/index.php/admin/database/index/updatesurveylocalesettings', ['YII_CSRF_TOKEN' => $token, 'sid' => $copy, 'surveyid' => $copy, 'action' => 'updatesurveylocalesettings', 'plugin' => ['Lti1p3Tool' => ['enabled' => '1']]]);
        self::assertSame(303, $this->platform->launch(new Browser(), $copy, 'u1')->status);
        $key = $this->ls->quote('key');
        self::assertSame(['""', '"0"'], array_column($this->ls->rows("SELECT value FROM lime_plugin_settings WHERE model_id = ? AND $key IN ('legacy_key', 'teacher_answers') ORDER BY $key", [$copy]), 'value'));
    }

    public function testTicketHoldsNoNames(): void
    {
        $page = $this->platform->launch(new Browser(), $this->survey(), 't', self::TEACHER + ['name' => 'Secret Person', 'email' => 'secret@example.com']);
        $ticket = Hash::of('teacher', $page->hidden('ticket')['ticket']);
        exec('php /plugin/tests/Support/decrypt.php ' . escapeshellarg((string) $this->ls->rows('SELECT payload FROM lime_lti1p3_tickets WHERE ticket_hash = ?', [$ticket])[0]['payload']), $output);
        self::assertStringContainsString('"claims"', implode('', $output));
        self::assertStringNotContainsStringIgnoringCase('secret', implode('', $output));
    }

    public function testUnreachablePlatformIsNotAskedAgainAndAgain(): void
    {
        $address = TestPlatform::URL . '/redirect?' . bin2hex(random_bytes(4));
        $this->ls->execute('UPDATE lime_lti1p3_platforms SET jwks_url = ? WHERE id = ?', [$address, $this->platform->id()]);
        $survey = $this->survey();
        for ($i = 0; $i < 4; $i++) {
            self::assertStringContainsString('keyset_unreachable', $this->platform->launch(new Browser(), $survey, 'u1')->text());
        }
        self::assertCount(1, $this->platform->received('/redirect'));
    }

    public function testAnonymousGroupIsSentTogetherWithoutCron(): void
    {
        $survey = $this->survey(['anonymous_group' => '3'], true);
        foreach (['a1', 'a2'] as $user) {
            $browser = new Browser();
            $this->complete($browser, $this->platform->launch($browser, $survey, $user));
            self::assertSame([], $this->scores(), 'Nothing may be sent before the group is complete');
        }
        $browser = new Browser();
        $this->complete($browser, $this->platform->launch($browser, $survey, 'a3'));
        $users = array_column($this->scores(), 'userId');
        sort($users);
        self::assertSame(['a1', 'a2', 'a3'], $users, 'A single result would show who finished last');
        self::assertSame([], $this->ls->rows('SELECT id FROM lime_lti1p3_outbox WHERE survey_id = ?', [$survey]));
    }

    public function testAnonymousSurveyKeepsPersonAndAnswerApart(): void
    {
        $this->platform->configure(['members' => self::members(12)]);
        $survey = $this->survey(['grade' => 'score', 'score_expression' => '{POINTS}', 'identity' => '1', 'anonymous_group' => '3', 'teacher_answers' => '1'], true);
        foreach (['m1', 'm2', 'm3'] as $i => $user) {
            $browser = new Browser();
            $this->complete($browser, $this->platform->launch($browser, $survey, $user, self::NRPS), (string) (40 + $i));
            if ($i < 2) {
                self::assertSame([], $this->scores(), 'Too few people: nothing may be sent yet');
            }
        }
        $this->cron();
        $scores = $this->scores();
        self::assertCount(3, $scores);
        self::assertSame([100], array_values(array_unique(array_column($scores, 'scoreGiven'))), 'Only participation, never points');
        $people = $this->participants($survey);
        self::assertCount(3, $people);
        self::assertGreaterThanOrEqual(1000000, min(array_map('intval', array_column($people, 'tid'))), 'Numbers must be random, not in the order of the starts');
        self::assertSame([''], array_values(array_unique(array_map(static fn (array $row): string => $row['firstname'] . $row['email'], $people))));
        self::assertContains('Y', array_column($people, 'completed'));
        $response = $this->ls->rows('SELECT * FROM lime_' . ($this->ls->rows('SELECT 1 AS x WHERE EXISTS (SELECT 1 FROM information_schema.tables WHERE table_name = ?)', ['lime_responses_' . $survey]) !== [] ? 'responses_' : 'survey_') . $survey);
        self::assertCount(3, $response);
        self::assertArrayNotHasKey('token', $response[0]);
        $mine = $this->ls->rows('SELECT * FROM lime_lti1p3_participants WHERE survey_id = ?', [$survey]);
        self::assertStringNotContainsString('response', implode(' ', array_keys($mine[0])));
        self::assertSame([], $this->ls->rows('SELECT id FROM lime_lti1p3_outbox WHERE survey_id = ?', [$survey]));
        $review = $this->platform->launch(new Browser(), $survey, 't', self::TEACHER + [self::LTI . 'message_type' => 'LtiSubmissionReviewRequest', self::LTI . 'for_user' => ['user_id' => 'm1']]);
        self::assertStringNotContainsString('completed', $review->text(), 'Not even the state may be shown for one person');
        self::assertStringNotContainsString('How many points', $review->text());
        self::assertSame([''], array_values(array_unique(array_column($this->ls->rows('SELECT launch_data FROM lime_lti1p3_participants WHERE survey_id = ?', [$survey]), 'launch_data'))), 'The account is forgotten');
    }

    public function testAnonymousGroupCountsPeopleAndNotAttempts(): void
    {
        $survey = $this->survey(['anonymous_group' => '3', 'repeat' => '1'], true);
        $finish = function (string $user, array $claims = []) use ($survey): void {
            $browser = new Browser();
            $page = $this->platform->launch($browser, $survey, $user, $claims);
            $this->complete($browser, $page->status === 200 ? $this->act($browser, $page, 'participate', ['x' => '1']) : $page);
        };
        for ($i = 0; $i < 3; $i++) {
            $finish('a1');
            $finish('a1', [self::LTI . 'resource_link' => ['id' => 'other' . $i]]);
        }
        self::assertSame([], $this->scores(), 'One person is not a group');
        $finish('a2');
        self::assertSame([], $this->scores());
        $finish('a3');
        self::assertCount(8, $this->scores());
    }

    public function testTeacherCannotLookIntoAnAnonymousGroup(): void
    {
        $survey = $this->survey(['anonymous_group' => '3'], true);
        $teacher = new Browser();
        $page = $this->platform->launch($teacher, $survey, 't', self::TEACHER);
        $own = $teacher->post($this->platform->endpoint('teacher'), ['ticket' => $page->hidden('ticket')['ticket'], 'action' => 'participate'], ['Sec-Fetch-Dest' => 'document'], false);
        $this->complete($teacher, $own);
        foreach (['a1', 'a2'] as $user) {
            $browser = new Browser();
            $this->complete($browser, $this->platform->launch($browser, $survey, $user));
        }
        self::assertSame([], $this->scores(), 'The teacher does not count');
        $page = $this->act($teacher, $page, 'release');
        self::assertSame([], $this->scores(), 'Nobody can end the waiting time on the platform');
        self::assertStringNotContainsString('value="release"', $page->body);
        self::assertStringContainsString('Participants 2 Completed fewer than 3', $page->text(), 'The own entry must not help to find out when a learner finishes');
        $other = $this->survey(['anonymous_group' => '3'], true);
        $browser = new Browser();
        $this->complete($browser, $this->platform->launch($browser, $other, 'a1'));
        self::assertStringContainsString('Completed fewer than 3', $this->platform->launch(new Browser(), $other, 't', self::TEACHER)->text());
        foreach (['a2', 'a3', 'a4'] as $user) {
            $browser = new Browser();
            $this->complete($browser, $this->platform->launch($browser, $other, $user));
        }
        self::assertStringContainsString('Completed at least 3', $this->platform->launch(new Browser(), $other, 't', self::TEACHER)->text());
    }

    public function testAccountIsForgottenWithoutAResult(): void
    {
        $data = fn (int $survey): array => array_column($this->ls->rows('SELECT launch_data FROM lime_lti1p3_participants WHERE survey_id = ?', [$survey]), 'launch_data');
        $survey = $this->survey(['grade' => 'none'], true);
        $browser = new Browser();
        $this->complete($browser, $this->platform->launch($browser, $survey, 'u1'));
        self::assertSame([''], $data($survey));
        $this->platform->launch(new Browser(), $survey, 'u2');
        self::assertNotSame(['', ''], $data($survey));
        $this->ls->execute("UPDATE lime_surveys SET expires = '2020-01-01 00:00:00' WHERE sid = ?", [$survey]);
        $this->cron();
        self::assertSame(['', ''], $data($survey), 'After the survey has closed, nobody can finish any more');
    }

    public function testFullQuotaIsNotACompletion(): void
    {
        $survey = $this->survey();
        $this->platform->launch(new Browser(), $survey, 'u1');
        $this->ls->execute("UPDATE lime_tokens_$survey SET completed = 'Q'");
        $review = [self::LTI . 'message_type' => 'LtiSubmissionReviewRequest', self::LTI . 'for_user' => ['user_id' => 'u1']];
        self::assertStringContainsString('has not completed', $this->platform->launch(new Browser(), $survey, 't', self::TEACHER + $review)->text());
        self::assertStringContainsString('Completed 0', $this->platform->launch(new Browser(), $survey, 't', self::TEACHER)->text());
        self::assertSame(200, $this->platform->launch(new Browser(), $survey, 'u1')->status, 'LimeSurvey would refuse the access code');
    }

    public function testHeldResultsAreSentWhenTheSurveyCloses(): void
    {
        $survey = $this->survey([], true);
        $browser = new Browser();
        $this->complete($browser, $this->platform->launch($browser, $survey, 'u1'));
        $this->cron();
        self::assertSame([], $this->scores());
        $this->ls->execute('UPDATE lime_surveys SET expires = ? WHERE sid = ?', [gmdate('Y-m-d H:i:s', time() + 7200), $survey]);
        $this->cron();
        self::assertSame([], $this->scores(), 'The survey is still open');
        $this->ls->execute("UPDATE lime_surveys SET expires = '2020-01-01 00:00:00' WHERE sid = ?", [$survey]);
        $this->cron();
        self::assertCount(1, $this->scores());
    }

    public function testReviewShowsAnswersOnlyWhenAllowed(): void
    {
        $survey = $this->survey(['teacher_answers' => '0']);
        $browser = new Browser();
        $this->complete($browser, $this->platform->launch($browser, $survey, 'u1'), '4711');
        $review = [self::LTI . 'message_type' => 'LtiSubmissionReviewRequest', self::LTI . 'for_user' => ['user_id' => 'u1']];
        self::assertStringNotContainsString('4711', $this->platform->launch(new Browser(), $survey, 't', self::TEACHER + $review)->text());
        $this->ls->setOptions($survey, ['teacher_answers' => '1']);
        $page = $this->platform->launch(new Browser(), $survey, 't', self::TEACHER + $review);
        self::assertStringContainsString('How many points?', $page->text());
        self::assertStringContainsString('4711', $page->text());
        self::assertStringContainsString('4711', $this->platform->launch(new Browser(), $survey, 'u1', $review)->text());
        self::assertStringContainsString('no_permission', $this->platform->launch(new Browser(), $survey, 'u2', $review)->text());
        $elsewhere = $this->platform->launch(new Browser(), $survey, 't', self::TEACHER + $review + [self::LTI . 'resource_link' => ['id' => 'link2']]);
        self::assertStringNotContainsString('4711', $elsewhere->text());
        $this->ls->setOptions($survey, ['scope' => 'survey']);
        $browser = new Browser();
        $this->complete($browser, $this->platform->launch($browser, $survey, 'u1'), '4712');
        $elsewhere = $this->platform->launch(new Browser(), $survey, 't', self::TEACHER + $review + [self::LTI . 'resource_link' => ['id' => 'link2']]);
        self::assertStringNotContainsString('4712', $elsewhere->text());
    }

    public function testDeepLinking(): void
    {
        $survey = $this->survey(['score_maximum' => '50']);
        $hidden = $this->survey(['listed' => '0']);
        $settings = ['deep_link_return_url' => TestPlatform::URL . '/return', 'accept_types' => ['ltiResourceLink'], 'accept_presentation_document_targets' => ['iframe', 'window'], 'accept_multiple' => false, 'data' => 'opaque' . str_repeat('x', 70000)];
        $claims = [self::LTI . 'message_type' => 'LtiDeepLinkingRequest', self::LTI . 'resource_link' => null, self::DL . 'deep_linking_settings' => $settings];
        self::assertStringContainsString('no_permission', $this->platform->launch(new Browser(), 0, 'u1', $claims)->text());
        $browser = new Browser();
        $page = $this->platform->launch($browser, 0, 't', self::TEACHER + $claims);
        self::assertStringContainsString('value="' . $survey . '"', $page->body);
        self::assertStringNotContainsString('value="' . $hidden . '"', $page->body);
        self::assertStringNotContainsString('<b>', $page->body);
        $data = ['ticket' => $page->hidden('ticket')['ticket'], 'survey' => [(string) $hidden, (string) $survey]];
        $wrong = $browser->post($this->platform->endpoint('teacher'), $data + ['action' => 'load']);
        self::assertStringContainsString('expired_page', $wrong->text(), 'A ticket is valid for one purpose only');
        $answer = $browser->post($this->platform->endpoint('select'), ['survey' => [(string) $survey]] + $data);
        self::assertStringContainsString('action="https://platform.test/return"', $answer->body);
        $keys = JWK::parseKeySet(json_decode($browser->get($this->platform->endpoint('keys'))->body, true));
        $jwt = json_decode((string) json_encode(JWT::decode($answer->hidden('JWT')['JWT'], $keys)), true);
        self::assertSame([$this->platform->clientId, $this->platform->issuer, 'd1', 'LtiDeepLinkingResponse', $settings['data']], [$jwt['iss'], $jwt['aud'], $jwt[self::LTI . 'deployment_id'], $jwt[self::LTI . 'message_type'], $jwt[self::DL . 'data']]);
        $item = $jwt[self::DL . 'content_items'][0];
        self::assertSame(['ltiResourceLink', (string) $survey, 50], [$item['type'], $item['custom']['survey'], $item['lineItem']['scoreMaximum']]);
        self::assertStringContainsString('expired_page', $browser->post($this->platform->endpoint('select'), $data)->text(), 'A ticket works once');
        $byAddress = $this->platform->launch(new Browser(), 0, 'u1', [self::LTI . 'custom' => null, self::LTI . 'target_link_uri' => $item['url']]);
        self::assertSame(303, $byAddress->status, 'The survey must also be found by its address');
        $ticket = $this->platform->launch($browser, 0, 't', self::TEACHER + $claims)->hidden('ticket')['ticket'];
        $refused = $browser->post($this->platform->endpoint('select'), ['ticket' => $ticket, 'survey' => [(string) $hidden]]);
        $jwt = json_decode((string) json_encode(JWT::decode($refused->hidden('JWT')['JWT'], $keys)), true);
        self::assertSame([], $jwt[self::DL . 'content_items'], 'Unlisted surveys cannot be chosen by number');
    }

    public function testAutomaticRegistration(): void
    {
        $ticket = bin2hex(random_bytes(16));
        $configuration = TestPlatform::URL . '/openid-configuration';
        $refused = (new Browser())->get($this->platform->endpoint('register') . '?' . http_build_query(['ticket' => $ticket, 'openid_configuration' => $configuration]));
        self::assertStringContainsString('expired_registration', $refused->text());
        self::assertSame([], $this->platform->received('/openid-configuration'), 'No request without a valid ticket');
        $admin = $this->ls->admin();
        $manage = $this->ls->url . '/index.php/admin/pluginhelper/sa/fullpagewrapper/plugin/Lti1p3Tool/method/manage';
        $created = $admin->post($manage, ['action' => 'registration'] + $admin->get($manage)->hidden('action'));
        self::assertSame(1, preg_match('#/function/register/ticket/([\w-]+)#', $created->body, $match));
        $ticket = $match[1];
        $browser = new Browser();
        $page = $browser->get($this->platform->endpoint('register') . '?' . http_build_query(['ticket' => $ticket, 'openid_configuration' => $configuration, 'registration_token' => 'secret']));
        self::assertStringContainsString('https://platform.test/dynamic', $page->text());
        self::assertSame([], $this->platform->received('/register'), 'Opening the address alone changes nothing');
        $done = $browser->post($this->platform->endpoint('register'), $page->hidden('ticket'));
        self::assertStringContainsString('The platform is connected', $done->text());
        $request = $this->platform->received('/register')[0];
        $body = json_decode((string) $request['body'], true);
        self::assertSame('Bearer secret', $request['authorization']);
        self::assertSame([$this->platform->endpoint('launch')], $body['redirect_uris']);
        self::assertSame('https://purl.imsglobal.org/spec/lti-ags/scope/score', $body['scope']);
        self::assertCount(1, $this->ls->rows("SELECT id FROM lime_lti1p3_platforms WHERE issuer = 'https://platform.test/dynamic' AND created_at > ?", [time() - 60]));
        self::assertStringContainsString('expired_registration', $browser->post($this->platform->endpoint('register'), $page->hidden('ticket'))->text());
        $this->ls->execute("DELETE FROM lime_lti1p3_platforms WHERE issuer = 'https://platform.test/dynamic'");
        // A server that calls itself like a known platform is not switched on.
        $this->platform->configure(['dynamic_issuer' => 'https://known-lms.example']);
        $created = $admin->post($manage, ['action' => 'registration'] + $admin->get($manage)->hidden('action'));
        preg_match('#/function/register/ticket/([\w-]+)#', $created->body, $match);
        $page = $browser->get($this->platform->endpoint('register') . '?' . http_build_query(['ticket' => $match[1], 'openid_configuration' => $configuration]));
        self::assertStringContainsString('stays switched off', $browser->post($this->platform->endpoint('register'), $page->hidden('ticket'))->text());
        self::assertSame([0], array_map('intval', array_column($this->ls->rows("SELECT enabled FROM lime_lti1p3_platforms WHERE issuer = 'https://known-lms.example'"), 'enabled')));
        $this->ls->execute("DELETE FROM lime_lti1p3_platforms WHERE issuer = 'https://known-lms.example'");
    }

    public function testNotices(): void
    {
        $claims = $this->platform->claims(0, 'x', 'n' . bin2hex(random_bytes(8)), ['https://purl.imsglobal.org/spec/lti/claim/notice' => ['id' => '1', 'type' => 'LtiContextCopyNotice']]);
        $send = fn (string $jwt): int => (new Browser())->post($this->platform->endpoint('notice'), (string) json_encode(['notices' => [['jwt' => $jwt]]]), ['Content-Type' => 'application/json'])->status;
        self::assertSame(200, $send($this->platform->sign($claims)));
        self::assertSame(400, $send($this->platform->sign($claims) . 'x'));
        self::assertSame(400, $send($this->platform->sign(['aud' => 'x'] + $claims)));
        self::assertSame(400, (new Browser())->post($this->platform->endpoint('notice'), '[]')->status);
        self::assertSame(405, (new Browser())->get($this->platform->endpoint('notice'))->status);
        $service = ['https://purl.imsglobal.org/spec/lti/claim/platformnotificationservice' => ['platform_notification_service_url' => TestPlatform::URL . '/api/notices', 'notice_types_supported' => ['LtiContextCopyNotice']]];
        $survey = $this->survey();
        $this->platform->launch(new Browser(), $survey, 't', self::TEACHER + $service);
        $this->platform->launch(new Browser(), $survey, 't', self::TEACHER + $service);
        self::assertCount(1, $this->platform->received('/api/notices'));
    }

    public function testInternalAddressesAreBlockedByDefault(): void
    {
        $this->ls->setGlobal('private_networks', '0');
        $page = $this->platform->launch(new Browser(), $this->survey(), 'u1');
        self::assertStringContainsString('keyset_unreachable', $page->text());
        self::assertSame([], $this->platform->received('/jwks'));
    }

    public function testRedirectOfThePlatformIsNotFollowed(): void
    {
        $this->ls->execute('UPDATE lime_lti1p3_platforms SET jwks_url = ? WHERE id = ?', [TestPlatform::URL . '/redirect', $this->platform->id()]);
        self::assertStringContainsString('keyset_unreachable', $this->platform->launch(new Browser(), $this->survey(), 'u1')->text());
    }

    public function testDeletedSurveyLeavesNoData(): void
    {
        $survey = $this->survey();
        $this->platform->launch(new Browser(), $survey, 'u1');
        self::assertCount(1, $this->ls->rows('SELECT id FROM lime_lti1p3_participants WHERE survey_id = ?', [$survey]));
        $this->ls->call('delete_survey', $survey);
        self::assertCount(0, $this->ls->rows('SELECT id FROM lime_lti1p3_participants WHERE survey_id = ?', [$survey]));
    }

    public function testLostEncryptionKeyIsRepaired(): void
    {
        $this->ls->execute("UPDATE lime_lti1p3_keys SET private_key = 'unreadable'");
        $keys = json_decode((new Browser())->get($this->platform->endpoint('keys'))->body, true);
        self::assertCount(1, $keys['keys']);
        $survey = $this->survey();
        $browser = new Browser();
        $this->complete($browser, $this->platform->launch($browser, $survey, 'u1'));
        self::assertCount(1, $this->scores());
    }
}
