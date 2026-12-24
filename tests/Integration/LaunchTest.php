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

use Firebase\JWT\JWT;
use Nexterday\LimeSurvey\Lti1p3\Tests\Support\Browser;
use Nexterday\LimeSurvey\Lti1p3\Tests\Support\TestPlatform;
use PHPUnit\Framework\Attributes\DataProvider;

final class LaunchTest extends IntegrationTestCase
{
    private const LTI = TestPlatform::LTI;

    public function testLearnerTakesPartAndResultArrives(): void
    {
        $survey = $this->survey();
        $browser = new Browser();
        $launch = $this->platform->launch($browser, $survey, 'u1');
        $done = $this->complete($browser, $launch);
        self::assertStringContainsString('Back to the course', $done->text());
        $scores = $this->scores();
        self::assertCount(1, $scores);
        self::assertSame(['u1', 100, 100, 'Completed', 'FullyGraded'], [$scores[0]['userId'], $scores[0]['scoreGiven'], $scores[0]['scoreMaximum'], $scores[0]['activityProgress'], $scores[0]['gradingProgress']]);
        self::assertSame('/api/lineitems/1/item/scores?type=7', $this->platform->received('/scores')[0]['uri']);
        $again = $this->platform->launch(new Browser(), $survey, 'u1');
        self::assertStringContainsString('already completed', $again->text());
        self::assertCount(1, $this->participants($survey));
    }

    public function testLoginRequestFollowsTheStandard(): void
    {
        $login = $this->platform->login(new Browser());
        self::assertSame(['openid', 'id_token', 'form_post', 'none', 'hint', 'mh'], [$login['scope'], $login['response_type'], $login['response_mode'], $login['prompt'], $login['login_hint'], $login['lti_message_hint']]);
        self::assertSame($this->platform->endpoint('launch'), $login['redirect_uri']);
        $get = (new Browser())->get($this->platform->endpoint('login') . '?' . http_build_query(['iss' => $this->platform->issuer, 'login_hint' => 'x', 'target_link_uri' => 'https://x']), [], false);
        self::assertSame(303, $get->status);
        self::assertStringContainsString('SameSite=None', $get->header('Set-Cookie') . implode(' ', $get->headers));
    }

    /**
     * @param array<string, mixed> $claims
     */
    #[DataProvider('invalidClaims')]
    public function testInvalidTokenIsRefused(array $claims, string $code): void
    {
        $survey = $this->survey();
        $page = $this->platform->launch(new Browser(), $survey, 'u1', $claims);
        self::assertSame(400, $page->status);
        self::assertStringContainsString($code, $page->text());
        self::assertCount(0, $this->participants($survey));
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidClaims(): array
    {
        return [
            'expired' => [['exp' => time() - 120], 'invalid_token'],
            'too old' => [['iat' => time() - 8000], 'expired_token'],
            'from the future' => [['iat' => time() + 900], 'invalid_token'],
            'without expiry' => [['exp' => null], 'invalid_token'],
            'without issue time' => [['iat' => null], 'invalid_token'],
            'other issuer' => [['iss' => 'https://evil.test'], 'wrong_issuer'],
            'other audience' => [['aud' => 'someone'], 'wrong_audience'],
            'audience as object' => [['aud' => ['x' => ['y']]], 'wrong_audience'],
            'other authorized party' => [['azp' => 'someone'], 'wrong_audience'],
            'other nonce' => [['nonce' => 'abc'], 'wrong_nonce'],
            'nonce as list' => [['nonce' => ['abc']], 'invalid_token'],
            'LTI 2' => [[self::LTI . 'version' => '2.0.0'], 'wrong_version'],
            'unknown deployment' => [[self::LTI . 'deployment_id' => 'other'], 'deployment_not_approved'],
            'deployment as list' => [[self::LTI . 'deployment_id' => ['d1']], 'invalid_token'],
            'unknown message' => [[self::LTI . 'message_type' => 'LtiStartProctoring'], 'unsupported_message'],
            'without link' => [[self::LTI . 'resource_link' => null], 'invalid_token'],
            'without user' => [['sub' => null], 'anonymous_launch'],
            'user as list' => [['sub' => ['a']], 'anonymous_launch'],
            'mentor' => [[self::LTI . 'roles' => ['http://purl.imsglobal.org/vocab/lis/v2/membership#Mentor']], 'mentor'],
            'survey missing' => [[self::LTI . 'custom' => ['survey' => '999999999']], 'survey_not_available'],
            'survey with SQL' => [[self::LTI . 'custom' => ['survey' => "1' OR '1'='1"]], 'no_survey_chosen'],
        ];
    }

    public function testUnknownDeploymentWaitsForApproval(): void
    {
        $survey = $this->survey();
        $this->platform->launch(new Browser(), $survey, 'u1', [self::LTI . 'deployment_id' => 'new']);
        $rows = $this->ls->rows('SELECT enabled FROM lime_lti1p3_deployments WHERE platform_id = ? AND deployment_id = ?', [$this->platform->id(), 'new']);
        self::assertSame(0, (int) $rows[0]['enabled']);
    }

    public function testForgedSignaturesAreRefused(): void
    {
        $survey = $this->survey();
        $browser = new Browser();
        $login = $this->platform->login($browser);
        $claims = $this->platform->claims($survey, 'u1', $login['nonce']);
        $good = $this->platform->sign($claims);
        [$header, $body, $signature] = explode('.', $good);
        $encode = static fn (array $data): string => JWT::urlsafeB64Encode((string) json_encode($data));
        $public = openssl_pkey_get_details(openssl_pkey_get_private($this->platform->key))['key'];
        $hmacHead = $encode(['alg' => 'HS256', 'kid' => $this->platform->kid]);
        $forged = [
            'none' => $encode(['alg' => 'none', 'kid' => $this->platform->kid]) . '.' . $body . '.',
            'public key as secret' => $hmacHead . '.' . $body . '.' . JWT::urlsafeB64Encode(hash_hmac('sha256', $hmacHead . '.' . $body, $public, true)),
            'changed content' => $header . '.' . $encode(['sub' => 'admin'] + $claims) . '.' . $signature,
            'other algorithm' => $this->platform->sign($claims, 'RS512'),
            'garbage' => 'a.b.c',
            'two parts' => 'a.b',
        ];
        foreach ($forged as $name => $jwt) {
            $page = $browser->post($this->platform->endpoint('launch'), ['state' => $login['state'], 'id_token' => $jwt], [], false);
            self::assertSame(400, $page->status, $name . ': ' . $page->text());
        }
        self::assertCount(0, $this->participants($survey));
        // The honest message still works afterwards, so forged ones cannot lock anybody out.
        self::assertSame(303, $browser->post($this->platform->endpoint('launch'), ['state' => $login['state'], 'id_token' => $good], ['Sec-Fetch-Dest' => 'document'], false)->status);
    }

    public function testMessageWorksOnlyOnceAndOnlyInTheSameBrowser(): void
    {
        $survey = $this->survey();
        $browser = new Browser();
        $login = $this->platform->login($browser);
        $data = ['state' => $login['state'], 'id_token' => $this->platform->sign($this->platform->claims($survey, 'u1', $login['nonce']))];
        $other = (new Browser())->post($this->platform->endpoint('launch'), $data, [], false);
        self::assertStringContainsString('browser_mismatch', $other->text());
        $guess = (new Browser())->post($this->platform->endpoint('launch'), $data + ['lti_storage_value' => 'guess'], ['Sec-Fetch-Site' => 'same-origin'], false);
        self::assertStringContainsString('browser_mismatch', $guess->text());
        foreach (['document', 'document'] as $i => $destination) {
            $copy = clone $browser;
            $page = $copy->post($this->platform->endpoint('launch'), $data, ['Sec-Fetch-Dest' => $destination], false);
            self::assertSame($i === 0 ? 303 : 400, $page->status);
        }
    }

    public function testStorageOfThePlatformReplacesTheCookie(): void
    {
        $survey = $this->survey();
        $browser = new Browser();
        $page = $browser->post($this->platform->endpoint('login'), ['iss' => $this->platform->issuer, 'client_id' => $this->platform->clientId, 'login_hint' => 'h', 'target_link_uri' => 'https://x', 'lti_storage_target' => '_parent'], [], false);
        self::assertSame(1, preg_match('/data-state="([^"]+)" data-secret="([^"]+)" data-target="_parent" data-origin="https:\/\/platform\.test"/', $page->body, $match));
        self::assertStringContainsString("frame-ancestors 'self' https://platform.test", $page->header('Content-Security-Policy'));
        self::assertSame(1, preg_match('/nonce=([^&"]+)/', html_entity_decode($page->body), $nonce) ?: preg_match('/[?&]nonce=([^&"]+)/', html_entity_decode($page->body), $nonce));
        preg_match('/id="go" href="([^"]+)"/', $page->body, $go);
        parse_str((string) parse_url(html_entity_decode($go[1]), PHP_URL_QUERY), $parameters);
        $data = ['state' => $match[1], 'id_token' => $this->platform->sign($this->platform->claims($survey, 'u1', (string) $parameters['nonce']))];
        $browser->forgetCookies();
        $ask = $browser->post($this->platform->endpoint('launch'), $data, [], false);
        self::assertStringContainsString('lti.get_data', $ask->body);
        $answer = $data + ['lti_storage_asked' => '1', 'lti_storage_value' => $match[2]];
        foreach ([[], ['Sec-Fetch-Site' => 'cross-site'], ['Sec-Fetch-Site' => 'same-site']] as $headers) {
            $foreign = $browser->post($this->platform->endpoint('launch'), $answer, $headers + ['Sec-Fetch-Dest' => 'document'], false);
            self::assertStringContainsString('browser_mismatch', $foreign->text());
        }
        $final = $browser->post($this->platform->endpoint('launch'), $answer, ['Sec-Fetch-Dest' => 'document', 'Sec-Fetch-Site' => 'same-origin'], false);
        self::assertSame(303, $final->status, $final->text());
    }

    public function testFrameShowsButtonForNewWindow(): void
    {
        $page = $this->platform->launch(new Browser(), $this->survey(), 'u1', [], 'iframe');
        self::assertSame(200, $page->status);
        self::assertStringContainsString('target="_blank"', $page->body);
        self::assertStringContainsString('https://platform.test', $page->header('Content-Security-Policy'));
        self::assertSame('', $page->header('X-Frame-Options'));
        self::assertStringNotContainsString('<b>', $page->body);
    }

    public function testSurveyMustBeOpenedForThePlatform(): void
    {
        $closed = $this->survey(['enabled' => '0']);
        self::assertStringContainsString('survey_not_available', $this->platform->launch(new Browser(), $closed, 'u1')->text());
        $other = $this->survey(['platforms' => (string) ($this->platform->id() + 1000)]);
        self::assertStringContainsString('survey_not_available', $this->platform->launch(new Browser(), $other, 'u1')->text());
        $allowed = $this->survey(['platforms' => (string) $this->platform->id()]);
        self::assertSame(303, $this->platform->launch(new Browser(), $allowed, 'u1')->status);
        $unready = $this->survey([], false, false);
        self::assertStringContainsString('survey_not_ready', $this->platform->launch(new Browser(), $unready, 'u1')->text());
    }

    public function testDisabledPlatformIsRefused(): void
    {
        $this->ls->execute('UPDATE lime_lti1p3_platforms SET enabled = 0 WHERE id = ?', [$this->platform->id()]);
        $page = (new Browser())->post($this->platform->endpoint('login'), ['iss' => $this->platform->issuer, 'client_id' => $this->platform->clientId, 'login_hint' => 'h', 'target_link_uri' => 'https://x'], [], false);
        self::assertStringContainsString('unknown_platform', $page->text());
    }

    public function testPeopleAndActivitiesStaySeparate(): void
    {
        $survey = $this->survey();
        $one = $this->tokenOf($this->platform->launch(new Browser(), $survey, 'u1'));
        self::assertSame($one, $this->tokenOf($this->platform->launch(new Browser(), $survey, 'u1')));
        self::assertNotSame($one, $this->tokenOf($this->platform->launch(new Browser(), $survey, 'u2')));
        self::assertNotSame($one, $this->tokenOf($this->platform->launch(new Browser(), $survey, 'u1', [self::LTI . 'resource_link' => ['id' => 'link2']])));
        $this->ls->setOptions($survey, ['scope' => 'survey']);
        $shared = $this->tokenOf($this->platform->launch(new Browser(), $survey, 'u1'));
        self::assertSame($shared, $this->tokenOf($this->platform->launch(new Browser(), $survey, 'u1', [self::LTI . 'resource_link' => ['id' => 'link2']])));
    }

    public function testTakingPartAgainWhenAllowed(): void
    {
        $survey = $this->survey(['repeat' => '1']);
        $browser = new Browser();
        $first = $this->platform->launch($browser, $survey, 'u1');
        $this->complete($browser, $first);
        self::assertNotSame($this->tokenOf($first), $this->tokenOf($this->platform->launch(new Browser(), $survey, 'u1')));
    }

    public function testDeletedParticipantIsCreatedAgain(): void
    {
        $survey = $this->survey();
        $first = $this->tokenOf($this->platform->launch(new Browser(), $survey, 'u1'));
        $this->ls->execute('DELETE FROM lime_tokens_' . $survey);
        self::assertNotSame($first, $this->tokenOf($this->platform->launch(new Browser(), $survey, 'u1')));
    }

    public function testNameIsStoredOnlyWhenAllowed(): void
    {
        $survey = $this->survey();
        $this->platform->launch(new Browser(), $survey, 'u1');
        self::assertSame(['', ''], [(string) $this->participants($survey)[0]['firstname'], (string) $this->participants($survey)[0]['email']]);
        $this->ls->setOptions($survey, ['identity' => '1']);
        $this->platform->launch(new Browser(), $survey, 'u2', ['email' => 'not an address', 'given_name' => '<script>alert(1)</script>Eve']);
        $row = $this->participants($survey)[1];
        self::assertStringNotContainsString('<script', (string) $row['firstname']);
        self::assertSame('Muster', $row['lastname']);
        self::assertSame('', (string) $row['email']);
    }

    public function testKeyChangeOfThePlatform(): void
    {
        $survey = $this->survey();
        self::assertSame(303, $this->platform->launch(new Browser(), $survey, 'u1')->status);
        $this->ls->execute('UPDATE lime_lti1p3_cache SET created_at = created_at - 100');
        $this->platform->newKey();
        self::assertSame(303, $this->platform->launch(new Browser(), $survey, 'u2')->status);
        $calls = count($this->platform->received('/jwks'));
        $this->platform->kid = 'unknown';
        self::assertStringContainsString('unknown_key', $this->platform->launch(new Browser(), $survey, 'u3')->text());
        self::assertCount($calls, $this->platform->received('/jwks'), 'Unknown keys must not cause a request each time');
    }

    public function testKeySetAndUnknownAddress(): void
    {
        $keys = json_decode((new Browser())->get($this->platform->endpoint('keys'))->body, true);
        self::assertSame(['RSA', 'RS256', 'sig'], [$keys['keys'][0]['kty'], $keys['keys'][0]['alg'], $keys['keys'][0]['use']]);
        self::assertArrayNotHasKey('d', $keys['keys'][0]);
        self::assertSame(404, (new Browser())->get($this->platform->endpoint('other'))->status);
        self::assertStringContainsString('open_from_course', (new Browser())->get($this->platform->endpoint('launch'))->text());
    }

    public function testMoveFromLti11KeepsTheParticipant(): void
    {
        $survey = $this->survey(['legacy_key' => 'oldkey', 'legacy_secret' => 'oldsecret'], false, true, 4);
        foreach (['good' => 'oldlink', 'bad' => 'otherlink'] as $token => $link) {
            $this->ls->execute("INSERT INTO lime_tokens_$survey (token, completed, usesleft, attribute_3, attribute_4) VALUES (?, 'N', 1, ?, 'olduser')", [$token . 'legacytoken', $link]);
        }
        foreach (['good' => 'oldsecret', 'bad' => 'wrong'] as $name => $secret) {
            $browser = new Browser();
            $login = $this->platform->login($browser);
            $claims = $this->platform->claims($survey, 'new-' . $name, $login['nonce']);
            $base = implode('&', ['oldkey', 'd1', $this->platform->issuer, $this->platform->clientId, $claims['exp'], $login['nonce']]);
            $claims[self::LTI . 'lti1p1'] = ['oauth_consumer_key' => 'oldkey', 'user_id' => 'olduser', 'resource_link_id' => $name === 'good' ? 'oldlink' : 'otherlink',
                'oauth_consumer_key_sign' => base64_encode(hash_hmac('sha256', $base, $secret, true))];
            $page = $browser->post($this->platform->endpoint('launch'), ['state' => $login['state'], 'id_token' => $this->platform->sign($claims)], ['Sec-Fetch-Dest' => 'document'], false);
            self::assertSame($name === 'good', $this->tokenOf($page) === $name . 'legacytoken');
        }
    }
}
