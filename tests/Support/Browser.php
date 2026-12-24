<?php

/**
 * This file is part of the LTI 1.3 tool for LimeSurvey.
 *
 * @author    Nexterday <https://github.com/nexterday>
 * @copyright 2026 Nexterday
 * @license   GPL-3.0-or-later, see the file LICENSE
 */

declare(strict_types=1);

namespace Nexterday\LimeSurvey\Lti1p3\Tests\Support;

/**
 * Minimal browser with cookies.
 */
final class Browser
{
    /** @var array<string, array<string, string>> */
    private array $cookies = [];

    /**
     * @param array<string, string> $headers
     */
    public function get(string $url, array $headers = [], bool $follow = true): PageResult
    {
        return $this->send($url, null, $headers, $follow);
    }

    /**
     * @param array<array-key, mixed>|string $data
     * @param array<string, string> $headers
     */
    public function post(string $url, array|string $data, array $headers = [], bool $follow = true): PageResult
    {
        return $this->send($url, is_array($data) ? http_build_query($data) : $data, $headers, $follow);
    }

    public function cookie(string $name): string
    {
        foreach ($this->cookies as $jar) {
            if (isset($jar[$name])) {
                return $jar[$name];
            }
        }
        return '';
    }

    public function forgetCookies(): void
    {
        $this->cookies = [];
    }

    /**
     * @param array<string, string> $headers
     */
    private function send(string $url, ?string $body, array $headers, bool $follow): PageResult
    {
        for ($i = 0; $i < 10; $i++) {
            $host = (string) parse_url($url, PHP_URL_HOST);
            $lines = array_map(static fn (string $k, string $v): string => $k . ': ' . $v, array_keys($headers), $headers);
            $jar = $this->cookies[$host] ?? [];
            if ($jar !== []) {
                $lines[] = 'Cookie: ' . implode('; ', array_map(static fn (string $k, string $v): string => $k . '=' . $v, array_keys($jar), $jar));
            }
            $received = [];
            $curl = curl_init($url);
            curl_setopt_array($curl, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 60,
                CURLOPT_HTTPHEADER => $lines,
                CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$received): int {
                    $received[] = trim($line);
                    return strlen($line);
                },
            ]);
            if ($body !== null) {
                curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
            }
            $html = (string) curl_exec($curl);
            $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            foreach ($received as $line) {
                if (preg_match('/^set-cookie:\s*([^=]+)=([^;]*)(.*)$/i', $line, $m) === 1) {
                    if (stripos($m[3], 'max-age=0') !== false || $m[2] === 'deleted') {
                        unset($this->cookies[$host][$m[1]]);
                    } else {
                        $this->cookies[$host][$m[1]] = $m[2];
                    }
                }
            }
            $page = new PageResult($status, $html, $received, $url);
            $location = $page->header('Location');
            if (!$follow || $location === '') {
                return $page;
            }
            $url = str_starts_with($location, '/') ? 'https://' . $host . $location : $location;
            $body = null;
        }
        return $page;
    }
}
