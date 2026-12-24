<?php

declare(strict_types=1);

namespace Nexterday\LimeSurvey\Lti1p3\Http;

interface HttpClient
{
    /**
     * @param array<string, string> $headers
     */
    public function request(string $method, string $url, array $headers = [], ?string $body = null, int $timeout = 10): HttpResponse;
}
