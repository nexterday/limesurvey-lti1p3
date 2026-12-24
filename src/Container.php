<?php

/**
 * This file is part of the LTI 1.3 tool for LimeSurvey.
 *
 * @author    Nexterday <https://github.com/nexterday>
 * @copyright 2026 Nexterday
 * @license   GPL-3.0-or-later, see the file LICENSE
 */

declare(strict_types=1);

namespace Nexterday\LimeSurvey\Lti1p3;

use CDbConnection;
use Closure;
use Nexterday\LimeSurvey\Lti1p3\Http\HttpClient;
use Nexterday\LimeSurvey\Lti1p3\Platform\PlatformRepository;
use Nexterday\LimeSurvey\Lti1p3\Protocol\DeepLinking;
use Nexterday\LimeSurvey\Lti1p3\Protocol\KeySets;
use Nexterday\LimeSurvey\Lti1p3\Protocol\LoginService;
use Nexterday\LimeSurvey\Lti1p3\Protocol\Notices;
use Nexterday\LimeSurvey\Lti1p3\Protocol\Registration;
use Nexterday\LimeSurvey\Lti1p3\Protocol\TokenVerifier;
use Nexterday\LimeSurvey\Lti1p3\Security\Cipher;
use Nexterday\LimeSurvey\Lti1p3\Security\Keys;
use Nexterday\LimeSurvey\Lti1p3\Service\Grades;
use Nexterday\LimeSurvey\Lti1p3\Service\Members;
use Nexterday\LimeSurvey\Lti1p3\Service\ServiceClient;
use Nexterday\LimeSurvey\Lti1p3\Storage\CacheStore;
use Nexterday\LimeSurvey\Lti1p3\Storage\ProblemLog;
use Nexterday\LimeSurvey\Lti1p3\Storage\Schema;
use Nexterday\LimeSurvey\Lti1p3\Storage\TicketStore;
use Nexterday\LimeSurvey\Lti1p3\Survey\Outbox;
use Nexterday\LimeSurvey\Lti1p3\Survey\Participants;
use Nexterday\LimeSurvey\Lti1p3\Survey\SurveyGateway;

/**
 * Creates the services of the plugin when they are needed.
 */
final class Container
{
    /** @var array<string, object> */
    private array $instances = [];

    /**
     * @param Closure(string, array<string, string>): string $url public address of an endpoint
     * @param Closure(string): string $useLanguage switches the language of the page and returns its code
     */
    public function __construct(
        private CDbConnection $db,
        private Cipher $cipher,
        private HttpClient $http,
        private SurveyGateway $surveys,
        private Closure $url,
        private Closure $useLanguage,
        private string $toolName
    ) {
    }

    /**
     * @param array<string, string> $parameters
     */
    public function url(string $function, array $parameters = []): string
    {
        return ($this->url)($function, $parameters);
    }

    public function launchUrl(int $surveyId): string
    {
        return $this->url('launch', ['survey' => (string) $surveyId]);
    }

    public function useLanguage(string $locale): string
    {
        return ($this->useLanguage)($locale);
    }

    public function toolName(): string
    {
        return $this->toolName;
    }

    public function surveys(): SurveyGateway
    {
        return $this->surveys;
    }

    public function platforms(): PlatformRepository
    {
        return $this->once(PlatformRepository::class, fn () => new PlatformRepository($this->db));
    }

    public function keys(): Keys
    {
        return $this->once(Keys::class, fn () => new Keys($this->db, $this->cipher));
    }

    public function cache(): CacheStore
    {
        return $this->once(CacheStore::class, fn () => new CacheStore($this->db, $this->cipher));
    }

    public function problems(): ProblemLog
    {
        return $this->once(ProblemLog::class, fn () => new ProblemLog($this->cache()));
    }

    public function tickets(): TicketStore
    {
        return $this->once(TicketStore::class, fn () => new TicketStore($this->db, $this->cipher));
    }

    public function keySets(): KeySets
    {
        return $this->once(KeySets::class, fn () => new KeySets($this->http, $this->cache()));
    }

    public function verifier(): TokenVerifier
    {
        return $this->once(TokenVerifier::class, fn () => new TokenVerifier($this->keySets(), $this->platforms()));
    }

    public function login(): LoginService
    {
        return $this->once(LoginService::class, fn () => new LoginService($this->db, $this->platforms(), $this->verifier(), $this->url('launch')));
    }

    public function client(): ServiceClient
    {
        return $this->once(ServiceClient::class, fn () => new ServiceClient($this->http, $this->cache(), $this->keys()));
    }

    public function grades(): Grades
    {
        return $this->once(Grades::class, fn () => new Grades($this->client()));
    }

    public function members(): Members
    {
        return $this->once(Members::class, fn () => new Members($this->client()));
    }

    public function participants(): Participants
    {
        return $this->once(Participants::class, fn () => new Participants($this->db, $this->cipher, $this->surveys, $this->members()));
    }

    public function outbox(): Outbox
    {
        return $this->once(Outbox::class, fn () => new Outbox($this->db, $this->cipher, $this->platforms(), $this->grades(), $this->participants()));
    }

    public function deepLinking(): DeepLinking
    {
        return $this->once(DeepLinking::class, fn () => new DeepLinking($this->keys()));
    }

    public function registration(): Registration
    {
        return $this->once(Registration::class, fn () => new Registration($this->http, $this->platforms(), [
            'login' => $this->url('login'),
            'launch' => $this->url('launch'),
            'jwks' => $this->url('keys'),
            'notice' => $this->url('notice'),
        ]));
    }

    public function notices(): Notices
    {
        return $this->once(Notices::class, fn () => new Notices($this->verifier(), $this->platforms(), $this->client(), $this->cache(), $this->url('notice')));
    }

    /**
     * Keeps the tables small on servers without a scheduled task.
     */
    public function occasionalCleanup(): void
    {
        if (random_int(1, 50) === 1) {
            $this->cleanup();
        }
    }

    public function cleanup(): void
    {
        foreach (['login_states', 'tickets', 'cache'] as $table) {
            $this->db->createCommand()->delete(Schema::table($table), 'expires_at < :limit', [':limit' => time() - 120]);
        }
        $this->keys()->deleteOldKeys();
    }

    /**
     * Releases held results of surveys that have closed and removes data of surveys that no longer exist.
     */
    public function finishClosedSurveys(): void
    {
        $ids = $this->db->createCommand()->selectDistinct('survey_id')->from(Schema::table('participants'))->queryColumn();
        foreach ($ids as $id) {
            $survey = $this->surveys->find((int) $id);
            if ($survey === null) {
                $this->participants()->deleteForSurvey((int) $id);
            } elseif ($survey->hasClosed) {
                $this->outbox()->release((int) $id);
                if ($survey->anonymous) {
                    $this->participants()->forgetUnfinished((int) $id);
                }
            }
        }
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @param Closure(): T $create
     * @return T
     */
    private function once(string $class, Closure $create): object
    {
        $instance = $this->instances[$class] ??= $create();
        assert($instance instanceof $class);
        return $instance;
    }
}
