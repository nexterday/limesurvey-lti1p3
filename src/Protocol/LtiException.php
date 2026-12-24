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

use RuntimeException;

/**
 * A launch or request that must be refused. The reason is shown to the person as a short code and written to the log.
 */
final class LtiException extends RuntimeException
{
    public function __construct(public readonly string $reason, string $detail = '')
    {
        // The detail can contain text from outside. It must not add lines to the log or fill it.
        $detail = mb_substr(trim((string) preg_replace('/[\x00-\x1f\x7f]+/', ' ', mb_scrub($detail, 'UTF-8'))), 0, 300);
        parent::__construct($detail === '' ? $reason : $reason . ': ' . $detail);
    }
}
