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
use Nexterday\LimeSurvey\Lti1p3\Container;
use Nexterday\LimeSurvey\Lti1p3\Http\HttpException;
use Nexterday\LimeSurvey\Lti1p3\Protocol\DeepLinking;
use Nexterday\LimeSurvey\Lti1p3\Protocol\Launch;
use Nexterday\LimeSurvey\Lti1p3\Protocol\Lti;
use Nexterday\LimeSurvey\Lti1p3\Protocol\LtiException;
use Nexterday\LimeSurvey\Lti1p3\Security\Hash;
use Nexterday\LimeSurvey\Lti1p3\Security\UrlGuard;
use Nexterday\LimeSurvey\Lti1p3\Service\Grades;
use Nexterday\LimeSurvey\Lti1p3\Survey\Participants;
use Nexterday\LimeSurvey\Lti1p3\Survey\SurveyInfo;
use Throwable;

/**
 * The addresses that platforms and their users call. None of them relies on a LimeSurvey login:
 * every request proves its right with a signature or with a ticket that followed a signed launch.
 */
final class Controller
{
    public const TICKET_TEACHER = 'teacher';
    public const TICKET_SELECT = 'select';
    public const TICKET_REGISTER = 'register';
    private const PAGE_LIFETIME = 3600;

    /** @var Closure(string): string */
    private Closure $t;

    private string $frameOrigin = '';

    private string $language = 'en';

    /**
     * @param Closure(string, string): void $log
     */
    public function __construct(private Container $services, private Page $page, Closure $translate, private Closure $log)
    {
        $this->t = $translate;
    }

    public function handle(string $function, Input $input): Response
    {
        $method = match ($function) {
            'login' => $this->login(...),
            'launch' => $this->launch(...),
            'keys' => $this->keys(...),
            'teacher' => $this->teacher(...),
            'select' => $this->select(...),
            'register' => $this->register(...),
            'notice' => $this->notice(...),
            default => null,
        };
        if ($method === null) {
            return $this->error('not_found', 404);
        }
        try {
            return $method($input);
        } catch (LtiException $e) {
            ($this->log)('Request "' . $function . '" refused. ' . $e->getMessage(), 'warning');
            return $function === 'notice' ? Response::json(['error' => $e->reason], 400) : $this->error($e->reason);
        } catch (Throwable $e) {
            ($this->log)('Request "' . $function . '" failed. ' . get_class($e) . ': ' . $e->getMessage() . ' in ' . basename($e->getFile()) . ':' . $e->getLine(), 'error');
            return $function === 'notice' ? Response::json(['error' => 'server_error'], 500) : $this->error('server_error', 500);
        }
    }

    private function login(Input $input): Response
    {
        $login = $this->services->login()->start($input->parameters());
        $this->services->occasionalCleanup();
        if ($login['storageTarget'] === '') {
            $response = Response::redirect($login['redirect']);
        } else {
            $response = $this->page->render('storage-put', [
                'title' => ($this->t)('Opening the survey'),
                'redirect' => $login['redirect'],
                'state' => $login['state'],
                'secret' => $login['secret'],
                'target' => $login['storageTarget'],
                'origin' => $login['platformOrigin'],
            ], 200, $login['platformOrigin']);
        }
        return $response->withCookie(self::cookieName($login['state']), $login['secret'], 600);
    }

    private function launch(Input $input): Response
    {
        if (!$input->isPost()) {
            throw new LtiException('open_from_course');
        }
        if ($input->post('error') !== '') {
            throw new LtiException('login_refused', mb_substr($input->post('error') . ' ' . $input->post('error_description'), 0, 300));
        }
        $state = $input->post('state');
        $jwt = $input->post('id_token');
        if ($state === '' || $jwt === '') {
            throw new LtiException('open_from_course');
        }
        $secret = $input->cookie(self::cookieName($state));
        // Only the page below may send the value. A form on another website could otherwise sign somebody in as a different person.
        if ($secret === '' && $input->header('Sec-Fetch-Site') === 'same-origin') {
            $secret = $input->post('lti_storage_value');
        }
        if ($secret === '') {
            $storage = $input->post('lti_storage_asked') === '' ? $this->services->login()->storageFor($state) : null;
            if ($storage === null) {
                throw new LtiException('browser_mismatch', 'no cookie');
            }
            return $this->page->render('storage-get', [
                'title' => ($this->t)('Opening the survey'),
                'action' => $this->services->url('launch'),
                'state' => $state,
                'jwt' => $jwt,
                'target' => $storage['storageTarget'],
                'origin' => $storage['platformOrigin'],
            ], 200, $storage['platformOrigin']);
        }
        $launch = $this->services->login()->finish($state, $secret, $jwt);
        $this->useLaunch($launch);
        $response = match ($launch->messageType()) {
            Lti::MSG_DEEP_LINK => $this->showPicker($launch),
            Lti::MSG_SUBMISSION_REVIEW => $this->showReview($launch),
            default => $this->openSurvey($launch, $input),
        };
        return $response->withCookie(self::cookieName($state), '', 0);
    }

    private function openSurvey(Launch $launch, Input $input): Response
    {
        $survey = $this->allowedSurvey($launch);
        if ($launch->isTeacher()) {
            $this->services->notices()->subscribe($launch);
            $ticket = $this->services->tickets()->issue(self::TICKET_TEACHER, $this->ticketPayload($launch, $survey->options->identity && !$survey->anonymous), self::PAGE_LIFETIME);
            return $this->showTeacherPage($launch, $survey, $ticket);
        }
        if ($launch->isMentorOnly()) {
            throw new LtiException('mentor');
        }
        return $this->startSurvey($launch, $survey, $input);
    }

    private function startSurvey(Launch $launch, SurveyInfo $survey, Input $input): Response
    {
        if (!$survey->isReady()) {
            throw new LtiException('survey_not_ready', (string) $survey->id);
        }
        if ($launch->userId() === '') {
            throw new LtiException('anonymous_launch');
        }
        $token = $this->services->participants()->enter($launch, $survey);
        if ($token === null) {
            return $this->render('message', [
                'title' => $survey->title,
                'text' => ($this->t)('You have already completed this survey. Thank you.'),
                'return' => $launch->returnUrl(),
            ]);
        }
        $url = $this->services->surveys()->startUrl($survey->id, $token, $survey->languageFor($launch->locale()));
        if ($input->header('Sec-Fetch-Dest') === 'document') {
            return Response::redirect($url);
        }
        return $this->render('start', ['title' => $survey->title, 'url' => $url, 'anonymous' => $survey->anonymous]);
    }

    private function teacher(Input $input): Response
    {
        $ticket = $input->post('ticket');
        $launch = $input->isPost() ? $this->launchFromTicket(self::TICKET_TEACHER, $ticket, false) : null;
        if ($launch === null) {
            throw new LtiException('expired_page');
        }
        $survey = $this->allowedSurvey($launch);
        $link = self::linkOf($launch, $survey);
        $notice = '';
        $problem = '';
        try {
            switch ($input->post('action')) {
                case 'participate':
                    return $this->startSurvey($launch, $survey, $input);
                case 'load':
                    if (!$survey->isReady()) {
                        throw new LtiException('survey_not_ready');
                    }
                    if ($survey->anonymous) {
                        // One new entry after a new enrolment would show whose access code it is.
                        throw new LtiException('no_permission');
                    }
                    if (function_exists('set_time_limit')) {
                        @set_time_limit(300);
                    }
                    $added = $this->services->participants()->load(
                        $launch->platform,
                        $launch->deploymentId(),
                        $launch->serviceData(),
                        Participants::contextValues($launch),
                        $survey,
                        Participants::MANUAL_LIMIT
                    );
                    $notice = sprintf(($this->t)('New participants: %d'), $added);
                    break;
                case 'retry':
                    $this->services->outbox()->retryLink($link);
                    $this->services->outbox()->process(50, 20);
                    $notice = ($this->t)('The results are being sent.');
                    break;
            }
        } catch (HttpException $e) {
            ($this->log)('Request to platform ' . $launch->platformId() . ' failed: ' . $e->getMessage(), 'warning');
            $problem = ($this->t)('The learning platform did not answer as expected. Please try again later or ask the administrator of LimeSurvey.');
        }
        return $this->showTeacherPage($launch, $survey, $ticket, $notice, $problem);
    }

    private function showTeacherPage(Launch $launch, SurveyInfo $survey, string $ticket, string $notice = '', string $problem = ''): Response
    {
        $service = $launch->serviceData();
        $progress = ['total' => 0, 'completed' => 0];
        $group = $survey->anonymous ? $survey->options->anonymousGroup : 1;
        $link = self::linkOf($launch, $survey);
        if ($survey->isReady()) {
            $progress = $this->services->participants()->progress($link, $survey->id);
            // An exact number would show who has just finished when the page is reloaded.
            $progress['completed'] -= $progress['completed'] % $group;
        }
        $recorded = null;
        try {
            $recorded = $this->services->grades()->countResults($launch->platform, $service);
        } catch (HttpException) {
            // Only extra information; the page is useful without it.
        }
        return $this->render('teacher', [
            'title' => $survey->title,
            'survey' => $survey,
            'action' => $this->services->url('teacher'),
            'ticket' => $ticket,
            'progress' => $progress,
            'group' => $group,
            'recorded' => $recorded,
            // Held results are left out: the first one would show that somebody has just finished.
            'outbox' => ['held' => 0] + $this->services->outbox()->status($link),
            'canLoad' => $service['members'] !== '' && $survey->isReady() && !$survey->anonymous,
            'canGrade' => Grades::isAvailable($service),
            'canParticipate' => $launch->userId() !== '' && $survey->isReady(),
            'notice' => $notice,
            'problem' => $problem,
        ]);
    }

    private function showReview(Launch $launch): Response
    {
        $survey = $this->allowedSurvey($launch);
        $person = Launch::string($launch->object(Lti::FOR_USER), 'user_id');
        if (!$launch->isTeacher() && ($launch->userId() === '' || $launch->userId() !== $person)) {
            throw new LtiException('no_permission');
        }
        // In an anonymous survey even "has completed" could connect a person with a new answer.
        $tokens = $survey->isReady() && !$survey->anonymous ? $this->services->participants()->tokensOf($launch, $person, $survey) : [];
        $completed = '';
        foreach ($tokens as $token) {
            if ($this->services->surveys()->hasFinished($survey->id, $token)) {
                $completed = $token;
                break;
            }
        }
        $show = $survey->options->teacherAnswers;
        $answers = $show && $completed !== '' ? $this->services->surveys()->answers($survey, $completed, $survey->languageFor($launch->locale())) : [];
        return $this->render('review', [
            'title' => $survey->title,
            'completed' => $completed !== '',
            'anonymous' => $survey->anonymous,
            'show' => $show,
            'answers' => $answers,
            'return' => $launch->returnUrl(),
        ]);
    }

    private function showPicker(Launch $launch): Response
    {
        if (!$launch->isTeacher() && !$launch->isAdministrator()) {
            throw new LtiException('no_permission');
        }
        $settings = $launch->object(Lti::DL_SETTINGS);
        if (!DeepLinking::acceptsLinks($settings)) {
            throw new LtiException('no_links_accepted');
        }
        return $this->render('picker', [
            'title' => ($this->t)('Choose a survey'),
            'surveys' => $this->services->surveys()->selectable($launch->platformId(), $launch->locale()),
            'multiple' => ($settings['accept_multiple'] ?? false) === true,
            'action' => $this->services->url('select'),
            'ticket' => $this->services->tickets()->issue(self::TICKET_SELECT, $this->ticketPayload($launch), self::PAGE_LIFETIME),
        ]);
    }

    private function select(Input $input): Response
    {
        $launch = $input->isPost() ? $this->launchFromTicket(self::TICKET_SELECT, $input->post('ticket'), true) : null;
        if ($launch === null) {
            throw new LtiException('expired_page');
        }
        $settings = $launch->object(Lti::DL_SETTINGS);
        $chosen = $input->post('cancel') !== '' ? [] : $input->postList('survey');
        if (($settings['accept_multiple'] ?? false) !== true) {
            $chosen = array_slice($chosen, 0, 1);
        }
        $items = [];
        foreach ($this->services->surveys()->selectable($launch->platformId(), $launch->locale()) as $survey) {
            if (in_array((string) $survey->id, $chosen, true)) {
                $items[] = DeepLinking::item($survey, $this->services->launchUrl($survey->id), $settings);
            }
        }
        $return = Launch::string($settings, 'deep_link_return_url');
        return $this->page->render('return', [
            'title' => ($this->t)('Back to the course'),
            'action' => $return,
            'jwt' => $this->services->deepLinking()->response($launch->platform, $launch->deploymentId(), $settings, $items),
        ], 200, $this->frameOrigin, UrlGuard::origin($return), $this->language);
    }

    private function register(Input $input): Response
    {
        $ticket = $input->any('ticket');
        $configuration = $input->any('openid_configuration');
        $token = $input->any('registration_token');
        $this->frameOrigin = UrlGuard::isHttpsUrl($configuration) ? UrlGuard::origin($configuration) : '';
        if ($this->services->tickets()->peek(self::TICKET_REGISTER, $ticket) === null) {
            throw new LtiException('expired_registration');
        }
        if ($configuration === '') {
            throw new LtiException('registration_failed', 'address opened without a platform');
        }
        if (!$input->isPost()) {
            $read = $this->services->registration()->read($configuration);
            return $this->render('register', [
                'title' => ($this->t)('Connect a learning platform'),
                'issuer' => $read['issuer'],
                'server' => UrlGuard::origin($configuration),
                'action' => $this->services->url('register'),
                'ticket' => $ticket,
                'configuration' => $configuration,
                'token' => $token,
            ]);
        }
        if ($this->services->tickets()->redeem(self::TICKET_REGISTER, $ticket) === null) {
            throw new LtiException('expired_registration');
        }
        $result = $this->services->registration()->complete($configuration, $token, $this->services->toolName());
        ($this->log)('Platform ' . $result['id'] . ' registered automatically.', 'info');
        return $this->render('registered', ['title' => ($this->t)('Connect a learning platform'), 'deployment' => $result['deployment'], 'enabled' => $result['enabled'], 'origin' => $this->frameOrigin]);
    }

    private function notice(Input $input): Response
    {
        if (!$input->isPost()) {
            return Response::json(['error' => 'method_not_allowed'], 405, ['Allow' => 'POST']);
        }
        foreach ($this->services->notices()->receive($input->body()) as $type) {
            ($this->log)('Notice received: ' . preg_replace('/[^A-Za-z]/', '', $type), 'info');
        }
        return Response::json(['status' => 'ok']);
    }

    private function keys(Input $input): Response
    {
        return Response::json($this->services->keys()->publicKeySet(), 200, ['Cache-Control' => 'public, max-age=3600']);
    }

    private function allowedSurvey(Launch $launch): SurveyInfo
    {
        $id = $launch->surveyId();
        if ($id === 0) {
            throw new LtiException('no_survey_chosen');
        }
        $survey = $this->services->surveys()->find($id, $launch->locale());
        // One answer for both cases, so that nobody can find out which survey numbers exist.
        if ($survey === null || !$survey->options->allows($launch->platformId())) {
            throw new LtiException('survey_not_available', (string) $id);
        }
        return $survey;
    }

    private function useLaunch(Launch $launch): void
    {
        $this->frameOrigin = UrlGuard::origin($launch->platform->authLoginUrl);
        $this->language = $this->services->useLanguage($launch->locale());
    }

    /**
     * @return array{platform: int, claims: array<string, mixed>}
     */
    private function ticketPayload(Launch $launch, bool $withName = false): array
    {
        $claims = $launch->claims();
        if (!$withName) {
            $claims = array_diff_key($claims, array_flip(['name', 'given_name', 'family_name', 'middle_name', 'nickname', 'email', 'picture']));
        }
        return ['platform' => $launch->platformId(), 'claims' => $claims];
    }

    private function launchFromTicket(string $purpose, string $ticket, bool $once): ?Launch
    {
        $payload = $once ? $this->services->tickets()->redeem($purpose, $ticket) : $this->services->tickets()->peek($purpose, $ticket);
        $platform = $payload === null ? null : $this->services->platforms()->find((int) ($payload['platform'] ?? 0));
        if ($payload === null || $platform === null || !$platform->enabled || !is_array($payload['claims'] ?? null)) {
            return null;
        }
        $launch = new Launch($platform, $payload['claims']);
        if (!$this->services->platforms()->isDeploymentEnabled((int) $platform->id, $launch->deploymentId())) {
            return null;
        }
        $this->useLaunch($launch);
        return $launch;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function render(string $view, array $data, int $status = 200): Response
    {
        return $this->page->render($view, $data, $status, $this->frameOrigin, '', $this->language);
    }

    private function error(string $reason, int $status = 400): Response
    {
        $t = $this->t;
        $text = match ($reason) {
            'browser_mismatch' => $t('Your browser blocked a cookie that is needed to open the survey. Please open the activity in a new window or allow cookies for this page.'),
            'expired_login', 'expired_token', 'expired_page', 'open_from_course' => $t('This page has expired. Please open the survey again from your course.'),
            'deployment_not_approved' => $t('This course system is known, but its deployment has not been approved yet. Please ask the administrator of LimeSurvey to approve it.'),
            'unknown_platform' => $t('This learning platform is not connected with LimeSurvey. Please ask the administrator of LimeSurvey.'),
            'survey_not_available' => $t('This survey is not available for your learning platform. Please ask your teacher.'),
            'survey_not_ready' => $t('This survey is not open at the moment. Please ask your teacher.'),
            'no_survey_chosen' => $t('No survey has been chosen for this activity yet. Please ask your teacher.'),
            'anonymous_launch' => $t('The learning platform did not say who you are. Please sign in there and open the survey again.'),
            'mentor' => $t('You see this course as a mentor. Only learners can answer the survey.'),
            'no_permission' => $t('You do not have permission to see this page.'),
            'no_links_accepted' => $t('The learning platform does not accept links to surveys at this place.'),
            'expired_registration' => $t('This registration address has been used or has expired. Please create a new one in LimeSurvey.'),
            'registration_failed' => $t('The learning platform could not be connected. The administrator of LimeSurvey can find details on the page LTI 1.3.'),
            'keyset_unreachable' => $t('LimeSurvey could not reach the learning platform. Please try again later.'),
            'not_found' => $t('This page does not exist.'),
            default => $t('The survey could not be opened. Please try again from your course.'),
        };
        return $this->render('message', ['title' => $t('The survey cannot be opened'), 'text' => $text, 'code' => $reason], $status);
    }

    private static function linkOf(Launch $launch, SurveyInfo $survey): string
    {
        return Participants::linkHash($launch->platformId(), $launch->deploymentId(), $launch->resourceLinkId(), $survey->id);
    }

    private static function cookieName(string $state): string
    {
        return 'lti1p3_' . substr(Hash::of($state), 0, 16);
    }
}
