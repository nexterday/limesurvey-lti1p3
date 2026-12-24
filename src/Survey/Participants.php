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

use CDbConnection;
use CDbException;
use Nexterday\LimeSurvey\Lti1p3\Platform\Platform;
use Nexterday\LimeSurvey\Lti1p3\Protocol\Launch;
use Nexterday\LimeSurvey\Lti1p3\Protocol\Lti;
use Nexterday\LimeSurvey\Lti1p3\Security\Cipher;
use Nexterday\LimeSurvey\Lti1p3\Security\Hash;
use Nexterday\LimeSurvey\Lti1p3\Service\Members;
use Nexterday\LimeSurvey\Lti1p3\Storage\Schema;
use RuntimeException;

/**
 * Connects people of a platform with entries in the participant list of a survey.
 *
 * Nothing here refers to a response. For anonymous surveys LimeSurvey itself keeps answers and participants apart.
 */
final class Participants
{
    public const MANUAL_LIMIT = 20000;

    public function __construct(private CDbConnection $db, private Cipher $cipher, private SurveyGateway $surveys, private Members $members)
    {
    }

    /**
     * Finds or creates the participant for a launch.
     *
     * @return string|null the access code, or null if the person has finished and may not take part again
     */
    public function enter(Launch $launch, SurveyInfo $survey): ?string
    {
        if ($launch->userId() === '') {
            throw new RuntimeException('A participant needs a user ID.');
        }
        $person = $this->personHash($launch->platformId(), $launch->deploymentId(), $launch->resourceLinkId(), $launch->userId(), $survey);
        $latest = $this->latest($person);
        $attempt = 1;
        if ($latest !== null) {
            $completed = $this->surveys->isCompleted($survey->id, (string) $latest['token']);
            if ($completed === null) {
                $this->remove((string) $latest['id']);
            } elseif (!$completed || $survey->canContinue) {
                $this->refresh((string) $latest['id'], $launch, $survey, $survey->anonymous && $completed);
                return (string) $latest['token'];
            } elseif (!$survey->options->repeat) {
                return null;
            } else {
                $attempt = (int) $latest['attempt'] + 1;
            }
        } elseif (!$survey->anonymous) {
            $legacy = $this->legacyParticipant($launch, $survey);
            if ($legacy !== '') {
                $token = $this->store($launch->platformId(), $survey, $person, $this->linkHashFor($launch, $survey), 1, $legacy, $launch->serviceData());
                return $this->surveys->isCompleted($survey->id, $token) === true && !$survey->canContinue ? null : $token;
            }
        }
        $token = $this->surveys->createParticipant($survey->id, $this->participantData($launch, $survey), $survey->anonymous);
        return $this->store($launch->platformId(), $survey, $person, $this->linkHashFor($launch, $survey), $attempt, $token, $launch->serviceData());
    }

    /**
     * Adds everybody from the course list who is not a participant yet, in random order.
     *
     * @param array{user: string, teacher: bool, link: string, lineitem: string, lineitems: string, scopes: list<string>, members: string, groups: string, return: string} $service
     * @param array<string, string> $context values for attributes that are the same for the whole course
     * @return int number of new participants
     */
    public function load(Platform $platform, string $deploymentId, array $service, array $context, SurveyInfo $survey, int $limit): int
    {
        if ($service['members'] === '') {
            return 0;
        }
        $learners = $this->members->learners($platform, $service, $limit);
        for ($i = count($learners) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$learners[$i], $learners[$j]] = [$learners[$j], $learners[$i]];
        }
        $added = 0;
        foreach ($learners as $learner) {
            $person = $this->personHash((int) $platform->id, $deploymentId, $service['link'], $learner['user'], $survey);
            $latest = $this->latest($person);
            if ($latest !== null) {
                if ($this->surveys->isCompleted($survey->id, (string) $latest['token']) !== null) {
                    continue;
                }
                $this->remove((string) $latest['id']);
            }
            $values = ['user_id' => $learner['user'], 'groups' => $learner['groups'], 'role' => 'learner'] + $context;
            $data = $this->mapped($values, $survey) + $this->identity($learner['firstname'], $learner['lastname'], $learner['email'], $survey);
            $token = $this->surveys->createParticipant($survey->id, $data, $survey->anonymous);
            $link = self::linkHash((int) $platform->id, $deploymentId, $service['link'], $survey->id);
            $this->store((int) $platform->id, $survey, $person, $link, 1, $token, ['user' => $learner['user'], 'teacher' => false] + $service);
            $added++;
        }
        return $added;
    }

    /**
     * @return array{id: string, platform_id: int, survey_id: int, service: array<string, mixed>}|null
     */
    public function findByToken(int $surveyId, string $token): ?array
    {
        if ($token === '') {
            return null;
        }
        $row = $this->db->createCommand()->select('id, platform_id, survey_id, launch_data')->from(Schema::table('participants'))
            ->where('token_hash = :hash', [':hash' => Hash::of($surveyId, $token)])->queryRow();
        if ($row === false) {
            return null;
        }
        $service = json_decode((string) $this->cipher->decrypt((string) $row['launch_data']), true);
        return [
            'id' => (string) $row['id'],
            'platform_id' => (int) $row['platform_id'],
            'survey_id' => (int) $row['survey_id'],
            'service' => is_array($service) ? $service : [],
        ];
    }

    /**
     * Counts learners only. With the own entry of a teacher in it, the number would change as soon as one learner has finished.
     *
     * @return array{total: int, completed: int}
     */
    public function progress(string $linkHash, int $surveyId): array
    {
        $tokens = $this->db->createCommand()->select('p.person_hash, MAX(CASE WHEN t.completed NOT IN (\'N\', \'Q\') THEN 1 ELSE 0 END) AS done')
            ->from(Schema::table('participants') . ' p')->join('{{tokens_' . $surveyId . '}} t', 't.token = p.token')
            ->where('p.link_hash = :link', [':link' => $linkHash])->group('p.person_hash')->having('MAX(p.teacher) = 0')->queryAll();
        return ['total' => count($tokens), 'completed' => (int) array_sum(array_column($tokens, 'done'))];
    }

    /**
     * Access codes of a person for a submission review, newest first.
     *
     * @return list<string>
     */
    public function tokensOf(Launch $launch, string $userId, SurveyInfo $survey): array
    {
        $person = $this->personHash($launch->platformId(), $launch->deploymentId(), $launch->resourceLinkId(), $userId, $survey);
        $tokens = $this->db->createCommand()->select('token')->from(Schema::table('participants'))
            ->where('person_hash = :person AND link_hash = :link', [':person' => $person, ':link' => $this->linkHashFor($launch, $survey)])->order('attempt DESC')->queryColumn();
        return array_map('strval', $tokens);
    }

    /**
     * After an anonymous completion was reported, or if there is nothing to report, the account on the platform is no longer needed.
     */
    public function forgetLaunchData(string $id): void
    {
        $this->db->createCommand()->update(Schema::table('participants'), ['launch_data' => ''], 'id = :id', [':id' => $id]);
    }

    /**
     * For people who opened an anonymous survey but did not finish it before it closed.
     */
    public function forgetUnfinished(int $surveyId): void
    {
        $this->db->createCommand()->update(
            Schema::table('participants'),
            ['launch_data' => ''],
            "survey_id = :id AND launch_data <> '' AND id NOT IN (SELECT participant_id FROM " . Schema::table('outbox') . ')',
            [':id' => $surveyId]
        );
    }

    public function deleteForSurvey(int $surveyId): void
    {
        foreach (['outbox', 'participants'] as $table) {
            $this->db->createCommand()->delete(Schema::table($table), 'survey_id = :id', [':id' => $surveyId]);
        }
    }

    public static function linkHash(int $platformId, string $deploymentId, string $resourceLinkId, int $surveyId): string
    {
        return Hash::of('link', $platformId, $deploymentId, $resourceLinkId, $surveyId);
    }

    /**
     * @return array<string, string>
     */
    public static function contextValues(Launch $launch): array
    {
        $context = $launch->object(Lti::CONTEXT);
        $values = [
            'course_id' => Launch::string($context, 'id'),
            'course_label' => Launch::string($context, 'label'),
            'course_title' => Launch::string($context, 'title'),
            'activity_title' => Launch::string($launch->object(Lti::RESOURCE_LINK), 'title'),
            'platform' => $launch->platform->name,
        ];
        $custom = $launch->object(Lti::CUSTOM);
        foreach (array_keys($custom) as $name) {
            $values['custom.' . $name] = Launch::string($custom, (string) $name);
        }
        return $values;
    }

    private function personHash(int $platformId, string $deploymentId, string $resourceLinkId, string $userId, SurveyInfo $survey): string
    {
        return $survey->options->scope === SurveyOptions::SCOPE_SURVEY
            ? $this->cipher->fingerprint('person', $platformId, $survey->id, $userId)
            : $this->cipher->fingerprint('person', $platformId, $survey->id, $userId, $deploymentId, $resourceLinkId);
    }

    private function linkHashFor(Launch $launch, SurveyInfo $survey): string
    {
        return self::linkHash($launch->platformId(), $launch->deploymentId(), $launch->resourceLinkId(), $survey->id);
    }

    /**
     * @return array<string, string>
     */
    private function participantData(Launch $launch, SurveyInfo $survey): array
    {
        $values = ['user_id' => $launch->userId(), 'groups' => '', 'role' => $launch->isTeacher() ? 'teacher' : 'learner'] + self::contextValues($launch);
        $lastname = $launch->text('family_name') ?: $launch->text('name');
        $data = $this->mapped($values, $survey) + $this->identity($launch->text('given_name'), $lastname, $launch->text('email'), $survey);
        return $data + ['language' => $survey->languageFor($launch->locale())];
    }

    /**
     * @param array<string, string> $values
     * @return array<string, string>
     */
    private function mapped(array $values, SurveyInfo $survey): array
    {
        $data = [];
        foreach ($survey->anonymous ? [] : $survey->options->attributes as $column => $source) {
            $data[$column] = mb_substr($values[$source] ?? '', 0, 255);
        }
        return $data;
    }

    /**
     * @return array<string, string>
     */
    private function identity(string $firstname, string $lastname, string $email, SurveyInfo $survey): array
    {
        if ($survey->anonymous || !$survey->options->identity) {
            return [];
        }
        return ['firstname' => mb_substr($firstname, 0, 150), 'lastname' => mb_substr($lastname, 0, 150), 'email' => $email, 'emailstatus' => 'OK'];
    }

    /**
     * People who already took part with LTI 1.1 keep their participant entry. The platform proves the old account
     * with a signature made with the old shared secret.
     */
    private function legacyParticipant(Launch $launch, SurveyInfo $survey): string
    {
        $claim = $launch->object(Lti::LTI1P1);
        $key = Launch::string($claim, 'oauth_consumer_key');
        $signature = Launch::string($claim, 'oauth_consumer_key_sign');
        $options = $survey->options;
        if ($signature === '' || $options->legacyKey === '' || $options->legacySecret === '' || !hash_equals($options->legacyKey, $key)) {
            return '';
        }
        $base = implode('&', [
            $key,
            $launch->deploymentId(),
            $launch->platform->issuer,
            $launch->platform->clientId,
            $launch->text('exp'),
            $launch->text('nonce'),
        ]);
        if (!hash_equals(base64_encode(hash_hmac('sha256', $base, $options->legacySecret, true)), $signature)) {
            return '';
        }
        $token = $this->surveys->findLegacyParticipant(
            $survey->id,
            Launch::string($claim, 'resource_link_id') ?: $launch->resourceLinkId(),
            Launch::string($claim, 'user_id') ?: $launch->userId()
        );
        return $token !== '' && $this->findByToken($survey->id, $token) === null ? $token : '';
    }

    /**
     * @param array<string, mixed> $service
     */
    private function store(int $platformId, SurveyInfo $survey, string $person, string $link, int $attempt, string $token, array $service): string
    {
        $attemptHash = Hash::of($person, $attempt);
        try {
            $this->db->createCommand()->insert(Schema::table('participants'), [
                'id' => bin2hex(random_bytes(16)),
                'platform_id' => $platformId,
                'survey_id' => $survey->id,
                'person_hash' => $person,
                'link_hash' => $link,
                'attempt' => $attempt,
                'teacher' => ($service['teacher'] ?? false) === true ? 1 : 0,
                'attempt_hash' => $attemptHash,
                'token_hash' => Hash::of($survey->id, $token),
                'token' => $token,
                'launch_data' => $this->cipher->encrypt(json_encode($service, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)),
            ]);
            return $token;
        } catch (CDbException $e) {
            // A double click started two launches. The first one wins, the surplus participant is removed.
            $existing = $this->db->createCommand()->select('token')->from(Schema::table('participants'))
                ->where('attempt_hash = :hash', [':hash' => $attemptHash])->queryScalar();
            if (!is_string($existing) || $existing === '') {
                throw $e;
            }
            if ($existing !== $token) {
                $this->surveys->deleteParticipant($survey->id, $token);
            }
            return $existing;
        }
    }

    /**
     * Addresses of services can change, for example after a course was moved.
     */
    private function refresh(string $id, Launch $launch, SurveyInfo $survey, bool $forgotten): void
    {
        $values = ['link_hash' => $this->linkHashFor($launch, $survey)];
        // After an anonymous completion the account must not come back when the person opens the survey again.
        if (!$forgotten) {
            $values['launch_data'] = $this->cipher->encrypt(json_encode($launch->serviceData(), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
        }
        $this->db->createCommand()->update(Schema::table('participants'), $values, 'id = :id', [':id' => $id]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function latest(string $person): ?array
    {
        $row = $this->db->createCommand()->select('id, attempt, token')->from(Schema::table('participants'))
            ->where('person_hash = :person', [':person' => $person])->order('attempt DESC')->limit(1)->queryRow();
        return $row === false ? null : $row;
    }

    private function remove(string $id): void
    {
        $this->db->createCommand()->delete(Schema::table('outbox'), 'participant_id = :id', [':id' => $id]);
        $this->db->createCommand()->delete(Schema::table('participants'), 'id = :id', [':id' => $id]);
    }
}
