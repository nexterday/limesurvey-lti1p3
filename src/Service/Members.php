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

use Nexterday\LimeSurvey\Lti1p3\Http\HttpException;
use Nexterday\LimeSurvey\Lti1p3\Platform\Platform;
use Nexterday\LimeSurvey\Lti1p3\Protocol\Launch;
use Nexterday\LimeSurvey\Lti1p3\Protocol\Lti;

/**
 * Names and Role Provisioning Services 2.0 and the Course Groups Service.
 */
final class Members
{
    private const TYPE_MEMBERS = 'application/vnd.ims.lti-nrps.v2.membershipcontainer+json';
    private const TYPE_GROUPS = 'application/vnd.ims.lti-gs.v1.contextgroupcontainer+json';

    public function __construct(private ServiceClient $client)
    {
    }

    /**
     * Active learners of the course who can see the activity.
     *
     * @param array{link: string, members: string, groups: string} $service
     * @return list<array{user: string, firstname: string, lastname: string, email: string, groups: string}>
     */
    public function learners(Platform $platform, array $service, int $limit): array
    {
        $names = $this->groupNames($platform, $service['groups']);
        $parameters = ['rlid' => $service['link']] + ($names !== [] ? ['groups' => 'true'] : []);
        $url = $service['members'] . (str_contains($service['members'], '?') ? '&' : '?') . http_build_query($parameters);
        try {
            $members = $this->client->all($platform, Lti::SCOPE_NRPS, $url, self::TYPE_MEMBERS, 'members', $limit);
        } catch (HttpException $e) {
            // The filter by activity is optional in the standard. Without it the whole course is returned.
            if (!in_array($e->status, [400, 404, 422], true)) {
                throw $e;
            }
            $members = $this->client->all($platform, Lti::SCOPE_NRPS, $service['members'], self::TYPE_MEMBERS, 'members', $limit);
        }
        $learners = [];
        foreach ($members as $member) {
            $user = Launch::string($member, 'user_id');
            $status = Launch::string($member, 'status');
            if ($user === '' || strlen($user) > 255 || ($status !== '' && $status !== 'Active') || !self::isLearner(Launch::strings($member, 'roles'))) {
                continue;
            }
            $groups = [];
            foreach (is_array($member['group_enrollments'] ?? null) ? $member['group_enrollments'] : [] as $enrolment) {
                $id = is_array($enrolment) ? Launch::string($enrolment, 'group_id') : '';
                if (isset($names[$id])) {
                    $groups[] = $names[$id];
                }
            }
            $learners[$user] = [
                'user' => $user,
                'firstname' => Launch::string($member, 'given_name'),
                'lastname' => Launch::string($member, 'family_name') ?: Launch::string($member, 'name'),
                'email' => Launch::string($member, 'email'),
                'groups' => implode(', ', $groups),
            ];
        }
        return array_values($learners);
    }

    /**
     * @param list<string> $roles
     */
    private static function isLearner(array $roles): bool
    {
        foreach ($roles as $role) {
            if (preg_match('~(^|membership#|membership/)Learner(#|$)~', $role) === 1) {
                return true;
            }
        }
        return false;
    }

    /**
     * @return array<string, string>
     */
    private function groupNames(Platform $platform, string $url): array
    {
        if ($url === '') {
            return [];
        }
        try {
            $groups = $this->client->all($platform, Lti::SCOPE_GROUPS, $url, self::TYPE_GROUPS, 'groups', 5000);
        } catch (HttpException) {
            return [];
        }
        $names = [];
        foreach ($groups as $group) {
            $names[Launch::string($group, 'id')] = Launch::string($group, 'name');
        }
        unset($names['']);
        return $names;
    }
}
