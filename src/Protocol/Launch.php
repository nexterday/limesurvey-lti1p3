<?php

/**
 * This file is part of the LTI 1.3 tool for LimeSurvey.
 *
 * @author    Nexterday <https://github.com/nexterday>
 * @copyright 2026 Nexterday
 * @license   GPL-3.0-or-later, see the file LICENSE
 */

declare(strict_types=1);

namespace Nexterday\LimeSurvey\Lti1p3\Protocol;

use Nexterday\LimeSurvey\Lti1p3\Platform\Platform;
use Nexterday\LimeSurvey\Lti1p3\Security\UrlGuard;

/**
 * A message whose signature and claims were checked.
 */
final class Launch
{
    private const ROLE_CONTEXT = 'http://purl.imsglobal.org/vocab/lis/v2/membership';

    /**
     * @param array<string, mixed> $claims
     */
    public function __construct(public readonly Platform $platform, private array $claims)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function claims(): array
    {
        return $this->claims;
    }

    public function platformId(): int
    {
        return (int) $this->platform->id;
    }

    public function messageType(): string
    {
        return $this->text(Lti::MESSAGE_TYPE);
    }

    public function deploymentId(): string
    {
        return $this->text(Lti::DEPLOYMENT_ID);
    }

    public function userId(): string
    {
        return $this->text('sub');
    }

    public function resourceLinkId(): string
    {
        return self::string($this->object(Lti::RESOURCE_LINK), 'id');
    }

    /**
     * @return array<string, mixed>
     */
    public function object(string $claim): array
    {
        $value = $this->claims[$claim] ?? null;
        return is_array($value) ? $value : [];
    }

    public function text(string $claim): string
    {
        return self::string($this->claims, $claim);
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function string(array $data, string $key): string
    {
        $value = $data[$key] ?? '';
        return is_string($value) || is_int($value) || is_float($value) ? (string) $value : '';
    }

    /**
     * @param array<array-key, mixed> $data
     * @return list<string>
     */
    public static function strings(array $data, string $key): array
    {
        $value = $data[$key] ?? [];
        return is_array($value) ? array_values(array_filter($value, 'is_string')) : [];
    }

    /**
     * The survey comes from the custom parameter, or from the address of the link.
     */
    public function surveyId(): int
    {
        $id = self::string($this->object(Lti::CUSTOM), 'survey');
        if ($id === '') {
            $target = $this->text(Lti::TARGET_LINK_URI);
            parse_str((string) parse_url($target, PHP_URL_QUERY), $query);
            $id = isset($query['survey']) && is_string($query['survey']) ? $query['survey'] : '';
            if ($id === '' && preg_match('~/survey/(\d{1,10})(?:/|$)~', (string) parse_url($target, PHP_URL_PATH), $match) === 1) {
                $id = $match[1];
            }
        }
        return preg_match('/^[1-9]\d{0,9}$/', $id) === 1 ? (int) $id : 0;
    }

    /**
     * Roles in the course decide. A role in the institution alone gives no rights here.
     */
    public function isTeacher(): bool
    {
        foreach (self::strings($this->claims, Lti::ROLES) as $role) {
            if (in_array($role, ['Instructor', 'ContentDeveloper', 'Administrator'], true)) {
                return true;
            }
            if (preg_match('~^' . preg_quote(self::ROLE_CONTEXT, '~') . '(#|/)(Instructor|ContentDeveloper|Administrator)(#|$)~', $role) === 1) {
                return true;
            }
        }
        return false;
    }

    /**
     * Administrators of the platform may choose surveys even if they have no role in the course.
     */
    public function isAdministrator(): bool
    {
        foreach (self::strings($this->claims, Lti::ROLES) as $role) {
            if (preg_match('~^http://purl\.imsglobal\.org/vocab/lis/v2/(institution|system)/person#(Administrator|SysAdmin)$~', $role) === 1) {
                return true;
            }
        }
        return false;
    }

    /**
     * Mentors (for example parents) see a course for somebody else and must not answer in their own name.
     */
    public function isMentorOnly(): bool
    {
        $roles = array_filter(
            self::strings($this->claims, Lti::ROLES),
            static fn (string $role): bool => str_starts_with($role, self::ROLE_CONTEXT) || !str_contains($role, '/')
        );
        if ($roles === []) {
            return false;
        }
        foreach ($roles as $role) {
            if (preg_match('~(^|#|/)Mentor(#|$)~', $role) !== 1) {
                return false;
            }
        }
        return true;
    }

    public function returnUrl(): string
    {
        $url = self::string($this->object(Lti::PRESENTATION), 'return_url');
        return UrlGuard::isHttpsUrl($url) ? $url : '';
    }

    public function locale(): string
    {
        $locale = self::string($this->object(Lti::PRESENTATION), 'locale') ?: $this->text('locale');
        return preg_match('/^[A-Za-z]{2,3}([_-][A-Za-z0-9]{2,8})*$/', $locale) === 1 ? $locale : '';
    }

    /**
     * What is needed later to report a result or to load the list of participants.
     *
     * @return array{user: string, teacher: bool, link: string, lineitem: string, lineitems: string, scopes: list<string>, members: string, groups: string, return: string}
     */
    public function serviceData(): array
    {
        $ags = $this->object(Lti::AGS);
        $groups = $this->object(Lti::GROUPS);
        return [
            'user' => $this->userId(),
            'teacher' => $this->isTeacher(),
            'link' => $this->resourceLinkId(),
            'lineitem' => self::string($ags, 'lineitem'),
            'lineitems' => self::string($ags, 'lineitems'),
            'scopes' => array_values(array_intersect(self::strings($ags, 'scope'), Lti::SCOPES)),
            'members' => self::string($this->object(Lti::NRPS), 'context_memberships_url'),
            'groups' => self::string($groups, 'context_groups_url'),
            'return' => $this->returnUrl(),
        ];
    }
}
