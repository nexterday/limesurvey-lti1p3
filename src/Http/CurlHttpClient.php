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

use Nexterday\LimeSurvey\Lti1p3\Security\UnsafeUrlException;
use Nexterday\LimeSurvey\Lti1p3\Security\UrlGuard;

/**
 * Sends requests to platforms. The checked address is the one that gets connected, redirects are not followed
 * and the size of answers is limited.
 */
final class CurlHttpClient implements HttpClient
{
    private const MAX_BYTES = 5 * 1024 * 1024;

    public function __construct(private UrlGuard $guard, private string $proxy = '')
    {
    }

    public function request(string $method, string $url, array $headers = [], ?string $body = null, int $timeout = 10): HttpResponse
    {
        try {
            $target = $this->guard->resolve($url);
        } catch (UnsafeUrlException $e) {
            throw new HttpException($e->getMessage());
        }
        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . str_replace(["\r", "\n"], '', $value);
        }
        $received = '';
        $responseHeaders = [];
        $address = str_contains($target['address'], ':') ? '[' . $target['address'] . ']' : $target['address'];
        $curl = curl_init($url);
        if ($curl === false || $method === '') {
            throw new HttpException('The request could not be prepared.');
        }
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $lines,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT => min(5, $timeout),
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_USERAGENT => 'LimeSurvey LTI 1.3 plugin',
            CURLOPT_RESOLVE => [$target['host'] . ':' . $target['port'] . ':' . $address],
            CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$responseHeaders): int {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $name = strtolower(trim($parts[0]));
                    $value = trim($parts[1]);
                    $responseHeaders[$name] = isset($responseHeaders[$name]) ? $responseHeaders[$name] . ', ' . $value : $value;
                }
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$received): int {
                if (strlen($received) + strlen($chunk) > self::MAX_BYTES) {
                    return 0;
                }
                $received .= $chunk;
                return strlen($chunk);
            },
        ]);
        if ($this->proxy !== '') {
            curl_setopt($curl, CURLOPT_PROXY, $this->proxy);
        }
        if ($body !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
        }
        $ok = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);
        unset($curl);
        if ($ok === false) {
            throw new HttpException('The platform could not be reached: ' . $error);
        }
        return new HttpResponse($status, $received, $responseHeaders);
    }
}
