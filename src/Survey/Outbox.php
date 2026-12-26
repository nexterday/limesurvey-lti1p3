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
use Nexterday\LimeSurvey\Lti1p3\Http\HttpException;
use Nexterday\LimeSurvey\Lti1p3\Platform\PlatformRepository;
use Nexterday\LimeSurvey\Lti1p3\Security\Cipher;
use Nexterday\LimeSurvey\Lti1p3\Service\Grades;
use Nexterday\LimeSurvey\Lti1p3\Storage\Schema;
use Throwable;

/**
 * Results that wait for the platform. A result leaves the list only after the platform accepted it.
 */
final class Outbox
{
    private const RETRY_DELAYS = [60, 300, 900, 3600, 10800, 21600, 43200, 86400];
    private const MAX_ATTEMPTS = 15;

    public function __construct(
        private CDbConnection $db,
        private Cipher $cipher,
        private PlatformRepository $platforms,
        private Grades $grades,
        private Participants $participants
    ) {
    }

    /**
     * Results of anonymous surveys are held until enough people have finished. They are then sent together in random order,
     * so that the time in the grade book does not point to one set of answers.
     *
     * The group consists of different people. Teachers who try the survey do not count, and nobody counts twice in one group.
     *
     * @param array{id: string, platform_id: int, survey_id: int, service: array<string, mixed>} $participant
     * @return bool false if the activity takes no results
     */
    public function add(array $participant, SurveyInfo $survey, float $score): bool
    {
        $service = $participant['service'];
        if (!isset($service['user'], $service['lineitem'], $service['lineitems'], $service['scopes'], $service['link']) || !Grades::isAvailable($service)) {
            return false;
        }
        $held = $survey->anonymous && $survey->options->anonymousGroup > 1;
        $row = [
            'platform_id' => $participant['platform_id'],
            'survey_id' => $survey->id,
            'person_hash' => ($service['teacher'] ?? false) === true ? '' : $this->cipher->fingerprint('held', $participant['platform_id'], $survey->id, $service['user']),
            'payload' => $this->cipher->encrypt(json_encode([
                'service' => $service,
                'title' => $survey->title,
                'score' => $score,
                'maximum' => $survey->options->scoreMaximum,
                'anonymous' => $survey->anonymous,
            ], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)),
            'held' => $held ? 1 : 0,
            'attempts' => 0,
            'next_attempt_at' => 0,
            'failed' => 0,
            'last_error' => null,
        ];
        $table = Schema::table('outbox');
        try {
            $this->db->createCommand()->insert($table, $row + ['id' => bin2hex(random_bytes(16)), 'participant_id' => $participant['id']]);
        } catch (CDbException $e) {
            if ($this->db->createCommand()->update($table, $row, 'participant_id = :id', [':id' => $participant['id']]) === 0) {
                throw $e;
            }
        }
        if ($held) {
            $waiting = (int) $this->db->createCommand()->select('COUNT(DISTINCT person_hash)')->from($table)
                ->where("survey_id = :id AND held = 1 AND person_hash <> ''", [':id' => $survey->id])->queryScalar();
            if ($waiting >= $survey->options->anonymousGroup) {
                $this->release($survey->id);
            }
        }
        return true;
    }

    /**
     * Ends the waiting time, for example when a survey closes before the group is large enough.
     */
    public function release(int $surveyId): void
    {
        $this->db->createCommand()->update(Schema::table('outbox'), ['held' => 0], 'survey_id = :id', [':id' => $surveyId]);
    }

    /**
     * Teachers may only change results of their own activity.
     */
    public function retryLink(string $linkHash): void
    {
        $this->db->createCommand()->update(
            Schema::table('outbox'),
            ['failed' => 0, 'attempts' => 0, 'next_attempt_at' => 0],
            'held = 0 AND ' . self::ofLink(),
            [':link' => $linkHash]
        );
    }

    /**
     * Makes everything due that waits for its next attempt after an outage.
     */
    public function retryWaiting(): void
    {
        $this->db->createCommand()->update(Schema::table('outbox'), ['attempts' => 0, 'next_attempt_at' => 0], 'held = 0 AND failed = 0 AND attempts > 0');
    }

    private static function ofLink(): string
    {
        return 'participant_id IN (SELECT id FROM ' . Schema::table('participants') . ' WHERE link_hash = :link)';
    }

    /**
     * @return array{waiting: int, held: int, failed: int}
     */
    public function status(?string $linkHash = null): array
    {
        $command = $this->db->createCommand()->select('held, failed, COUNT(*) AS amount')->from(Schema::table('outbox'));
        if ($linkHash !== null) {
            $command->where(self::ofLink(), [':link' => $linkHash]);
        }
        $status = ['waiting' => 0, 'held' => 0, 'failed' => 0];
        foreach ($command->group('held, failed')->queryAll() as $row) {
            $status[(int) $row['failed'] === 1 ? 'failed' : ((int) $row['held'] === 1 ? 'held' : 'waiting')] += (int) $row['amount'];
        }
        return $status;
    }

    /**
     * Reasons why results could not be delivered, most frequent first.
     *
     * @return array<string, int>
     */
    public function errors(): array
    {
        $rows = $this->db->createCommand()->select('last_error, COUNT(*) AS amount')->from(Schema::table('outbox'))
            ->where('last_error IS NOT NULL')->group('last_error')->order('amount DESC')->limit(10)->queryAll();
        return array_map('intval', array_column($rows, 'amount', 'last_error'));
    }

    /**
     * Sends what a finished survey made ready.
     *
     * For anonymous surveys this is never the result of the person alone: it would show who finished last.
     */
    public function processAfterCompletion(SurveyInfo $survey, string $participantId): void
    {
        if ($survey->anonymous) {
            $this->process(50, 10, 5, null, $survey->id);
        } else {
            $this->process(1, 5, 5, $participantId);
        }
    }

    /**
     * Sends what is due.
     *
     * @return array{sent: int, failed: int}
     */
    public function process(int $limit = 200, int $seconds = 50, int $timeout = 10, ?string $participantId = null, ?int $surveyId = null): array
    {
        $table = Schema::table('outbox');
        $end = time() + $seconds;
        $result = ['sent' => 0, 'failed' => 0];
        $condition = 'held = 0 AND failed = 0 AND next_attempt_at <= :now' . ($participantId !== null ? ' AND participant_id = :participant' : '');
        $parameters = [':now' => time()] + ($participantId !== null ? [':participant' => $participantId] : []);
        if ($surveyId !== null) {
            $condition .= ' AND survey_id = :survey';
            $parameters[':survey'] = $surveyId;
        }
        // The identifiers are random, so this order says nothing about the order of completion.
        $rows = $this->db->createCommand()->select('*')->from($table)->where($condition, $parameters)->order('id')->limit($limit)->queryAll();
        foreach ($rows as $row) {
            if (time() >= $end) {
                break;
            }
            $attempts = (int) $row['attempts'] + 1;
            $delay = self::RETRY_DELAYS[min($attempts, count(self::RETRY_DELAYS)) - 1];
            // Reserves the entry: a second process sees a changed counter and leaves it alone.
            $reserved = $this->db->createCommand()->update(
                $table,
                ['attempts' => $attempts, 'next_attempt_at' => time() + $delay],
                'id = :id AND attempts = :previous AND payload = :content',
                [':id' => $row['id'], ':previous' => (int) $row['attempts'], ':content' => $row['payload']]
            );
            if ($reserved !== 1) {
                continue;
            }
            try {
                $anonymous = $this->deliver($row, $timeout);
                $removed = $this->db->createCommand()->delete($table, 'id = :id AND payload = :payload', [':id' => $row['id'], ':payload' => $row['payload']]);
                if ($anonymous && $removed === 1) {
                    $this->participants->forgetLaunchData((string) $row['participant_id']);
                }
                $result['sent']++;
            } catch (Throwable $e) {
                $permanent = $attempts >= self::MAX_ATTEMPTS || ($e instanceof HttpException && $e->isPermanent());
                $this->db->createCommand()->update(
                    $table,
                    ['last_error' => mb_substr($e->getMessage(), 0, 250), 'failed' => $permanent ? 1 : 0],
                    // A newer result of the same person may have replaced this one in the meantime.
                    'id = :id AND payload = :payload',
                    [':id' => $row['id'], ':payload' => $row['payload']]
                );
                $result['failed']++;
            }
        }
        return $result;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function deliver(array $row, int $timeout): bool
    {
        $payload = json_decode((string) $this->cipher->decrypt((string) $row['payload']), true, 64, JSON_THROW_ON_ERROR);
        $platform = $this->platforms->find((int) $row['platform_id']);
        if ($platform === null || !$platform->enabled) {
            throw new HttpException('The platform is switched off.');
        }
        $this->grades->send(
            $platform,
            $payload['service'],
            (int) $row['survey_id'],
            (string) $payload['title'],
            (float) $payload['score'],
            (float) $payload['maximum'],
            $timeout
        );
        return (bool) $payload['anonymous'];
    }
}
