<?php

declare(strict_types=1);

namespace Nexterday\LimeSurvey\Lti1p3\Http;

use RuntimeException;

final class HttpException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 0)
    {
        parent::__construct($message);
    }

    /**
     * Errors that another attempt cannot repair.
     */
    public function isPermanent(): bool
    {
        return $this->status >= 400 && $this->status < 500 && !in_array($this->status, [401, 403, 408, 425, 429], true);
    }
}
