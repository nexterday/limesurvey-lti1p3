<?php

/**
 * This file is part of the LTI 1.3 tool for LimeSurvey.
 *
 * @author    Nexterday <https://github.com/nexterday>
 * @copyright 2026 Nexterday
 * @license   GPL-3.0-or-later, see the file LICENSE
 */

declare(strict_types=1);

namespace Nexterday\LimeSurvey\Lti1p3\Service;

use DateTimeImmutable;
use DateTimeZone;
use Nexterday\LimeSurvey\Lti1p3\Http\HttpException;
use Nexterday\LimeSurvey\Lti1p3\Platform\Platform;
use Nexterday\LimeSurvey\Lti1p3\Protocol\Launch;
use Nexterday\LimeSurvey\Lti1p3\Protocol\Lti;

/**
 * Assignment and Grade Services 2.0.
 */
final class Grades
{
    private const TYPE_ITEM = 'application/vnd.ims.lis.v2.lineitem+json';
    private const TYPE_ITEMS = 'application/vnd.ims.lis.v2.lineitemcontainer+json';
    private const TYPE_SCORE = 'application/vnd.ims.lis.v1.score+json';
    private const TYPE_RESULTS = 'application/vnd.ims.lis.v2.resultcontainer+json';

    public function __construct(private ServiceClient $client)
    {
    }

    /**
     * @param array{user: string, link: string, lineitem: string, lineitems: string, scopes: list<string>} $service
     */
    public static function isAvailable(array $service): bool
    {
        return in_array(Lti::SCOPE_SCORE, $service['scopes'], true)
            && ($service['lineitem'] !== '' || ($service['lineitems'] !== '' && in_array(Lti::SCOPE_LINEITEM, $service['scopes'], true)));
    }

    /**
     * @param array{user: string, link: string, lineitem: string, lineitems: string, scopes: list<string>} $service
     */
    public function send(Platform $platform, array $service, int $surveyId, string $title, float $score, float $maximum, int $timeout = 10): void
    {
        $url = $service['lineitem'] !== '' ? $service['lineitem'] : $this->findOrCreateItem($platform, $service, $surveyId, $title, $maximum, $timeout);
        $body = json_encode([
            'userId' => $service['user'],
            'scoreGiven' => $score,
            'scoreMaximum' => $maximum,
            'activityProgress' => 'Completed',
            'gradingProgress' => 'FullyGraded',
            'timestamp' => (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.vP'),
        ], JSON_THROW_ON_ERROR);
        $this->client->request($platform, Lti::SCOPE_SCORE, 'POST', self::subPath($url, 'scores'), ['Content-Type' => self::TYPE_SCORE], $body, $timeout);
    }

    /**
     * Number of people with a result in the grade book of the platform.
     *
     * @param array{user: string, link: string, lineitem: string, lineitems: string, scopes: list<string>} $service
     */
    public function countResults(Platform $platform, array $service): ?int
    {
        if ($service['lineitem'] === '' || !in_array(Lti::SCOPE_RESULT, $service['scopes'], true)) {
            return null;
        }
        $results = $this->client->all($platform, Lti::SCOPE_RESULT, self::subPath($service['lineitem'], 'results'), self::TYPE_RESULTS, null, 50000);
        return count(array_filter($results, static fn (array $result): bool => isset($result['resultScore'])));
    }

    /**
     * Line item addresses can have a query string; the sub-path belongs in front of it.
     */
    public static function subPath(string $url, string $path): string
    {
        [$base, $query] = array_pad(explode('?', $url, 2), 2, null);
        return rtrim((string) $base, '/') . '/' . $path . ($query !== null ? '?' . $query : '');
    }

    /**
     * @param array{user: string, link: string, lineitem: string, lineitems: string, scopes: list<string>} $service
     */
    private function findOrCreateItem(Platform $platform, array $service, int $surveyId, string $title, float $maximum, int $timeout): string
    {
        $tag = 'limesurvey';
        $filter = http_build_query(['resource_link_id' => $service['link'], 'resource_id' => (string) $surveyId, 'tag' => $tag]);
        $list = $service['lineitems'] . (str_contains($service['lineitems'], '?') ? '&' : '?') . $filter;
        foreach ($this->client->all($platform, Lti::SCOPE_LINEITEM, $list, self::TYPE_ITEMS, null, 1000) as $item) {
            // Some platforms ignore the filter, so every value is compared again.
            if (
                Launch::string($item, 'id') !== ''
                && Launch::string($item, 'tag') === $tag
                && Launch::string($item, 'resourceId') === (string) $surveyId
                && Launch::string($item, 'resourceLinkId') === $service['link']
            ) {
                return Launch::string($item, 'id');
            }
        }
        $created = $this->client->request($platform, Lti::SCOPE_LINEITEM, 'POST', $service['lineitems'], [
            'Content-Type' => self::TYPE_ITEM,
            'Accept' => self::TYPE_ITEM,
        ], json_encode([
            'scoreMaximum' => $maximum,
            'label' => mb_substr($title, 0, 200),
            'resourceId' => (string) $surveyId,
            'resourceLinkId' => $service['link'],
            'tag' => $tag,
        ], JSON_THROW_ON_ERROR), $timeout)->json();
        $id = Launch::string($created, 'id');
        if ($id === '') {
            throw new HttpException('The platform sent no address for the new grade item.');
        }
        return $id;
    }
}
