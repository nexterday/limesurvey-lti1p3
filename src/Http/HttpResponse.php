<?php

/**
 * This file is part of the LTI 1.3 tool for LimeSurvey.
 *
 * @author    Nexterday <https://github.com/nexterday>
 * @copyright 2026 Nexterday
 * @license   GPL-3.0-or-later, see the file LICENSE
 */

declare(strict_types=1);

namespace Nexterday\LimeSurvey\Lti1p3\Http;

final class HttpResponse
{
    /**
     * @param array<string, string> $headers names in lower case
     */
    public function __construct(public readonly int $status, public readonly string $body, public readonly array $headers = [])
    {
    }

    public function isSuccess(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function json(): array
    {
        $data = json_decode($this->body, true, 64);
        if (!is_array($data)) {
            throw new HttpException('The answer is not valid JSON.', $this->status);
        }
        return $data;
    }
}
