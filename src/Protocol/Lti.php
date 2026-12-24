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

/**
 * Names defined by the LTI 1.3 and LTI Advantage specifications.
 */
final class Lti
{
    private const CLAIM = 'https://purl.imsglobal.org/spec/lti/claim/';

    public const VERSION = '1.3.0';

    public const MESSAGE_TYPE = self::CLAIM . 'message_type';
    public const CLAIM_VERSION = self::CLAIM . 'version';
    public const DEPLOYMENT_ID = self::CLAIM . 'deployment_id';
    public const TARGET_LINK_URI = self::CLAIM . 'target_link_uri';
    public const RESOURCE_LINK = self::CLAIM . 'resource_link';
    public const CONTEXT = self::CLAIM . 'context';
    public const ROLES = self::CLAIM . 'roles';
    public const CUSTOM = self::CLAIM . 'custom';
    public const PRESENTATION = self::CLAIM . 'launch_presentation';
    public const FOR_USER = self::CLAIM . 'for_user';
    public const LTI1P1 = self::CLAIM . 'lti1p1';
    public const NOTICE = self::CLAIM . 'notice';
    public const NOTIFICATION_SERVICE = self::CLAIM . 'platformnotificationservice';
    public const DL_SETTINGS = 'https://purl.imsglobal.org/spec/lti-dl/claim/deep_linking_settings';
    public const DL_ITEMS = 'https://purl.imsglobal.org/spec/lti-dl/claim/content_items';
    public const DL_DATA = 'https://purl.imsglobal.org/spec/lti-dl/claim/data';
    public const AGS = 'https://purl.imsglobal.org/spec/lti-ags/claim/endpoint';
    public const NRPS = 'https://purl.imsglobal.org/spec/lti-nrps/claim/namesroleservice';
    public const GROUPS = 'https://purl.imsglobal.org/spec/lti-gs/claim/groupsservice';

    public const MSG_RESOURCE_LINK = 'LtiResourceLinkRequest';
    public const MSG_DEEP_LINK = 'LtiDeepLinkingRequest';
    public const MSG_DEEP_LINK_RESPONSE = 'LtiDeepLinkingResponse';
    public const MSG_SUBMISSION_REVIEW = 'LtiSubmissionReviewRequest';

    public const SCOPE_LINEITEM = 'https://purl.imsglobal.org/spec/lti-ags/scope/lineitem';
    public const SCOPE_LINEITEM_READ = 'https://purl.imsglobal.org/spec/lti-ags/scope/lineitem.readonly';
    public const SCOPE_RESULT = 'https://purl.imsglobal.org/spec/lti-ags/scope/result.readonly';
    public const SCOPE_SCORE = 'https://purl.imsglobal.org/spec/lti-ags/scope/score';
    public const SCOPE_NRPS = 'https://purl.imsglobal.org/spec/lti-nrps/scope/contextmembership.readonly';
    public const SCOPE_GROUPS = 'https://purl.imsglobal.org/spec/lti-gs/scope/contextgroup.readonly';
    public const SCOPE_NOTICES = 'https://purl.imsglobal.org/spec/lti/scope/noticehandlers';

    public const NOTICE_CONTEXT_COPY = 'LtiContextCopyNotice';

    public const SCOPES = [
        self::SCOPE_LINEITEM,
        self::SCOPE_LINEITEM_READ,
        self::SCOPE_RESULT,
        self::SCOPE_SCORE,
        self::SCOPE_NRPS,
        self::SCOPE_GROUPS,
        self::SCOPE_NOTICES,
    ];
}
