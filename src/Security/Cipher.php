<?php

/**
 * This file is part of the LTI 1.3 tool for LimeSurvey.
 *
 * @author    Nexterday <https://github.com/nexterday>
 * @copyright 2026 Nexterday
 * @license   GPL-3.0-or-later, see the file LICENSE
 */

declare(strict_types=1);

namespace Nexterday\LimeSurvey\Lti1p3\Security;

interface Cipher
{
    public function encrypt(string $plain): string;

    /**
     * Null if the text cannot be read, for example because the encryption key of LimeSurvey changed.
     */
    public function decrypt(string $encrypted): ?string;

    /**
     * Same input, same result, but only with the key. Account numbers of platforms are short, so a plain hash of them
     * could be reversed by trying all numbers.
     */
    public function fingerprint(string|int ...$parts): string;
}
