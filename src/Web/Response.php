<?php

/**
 * This file is part of the LTI 1.3 tool for LimeSurvey.
 *
 * @author    Nexterday <https://github.com/nexterday>
 * @copyright 2026 Nexterday
 * @license   GPL-3.0-or-later, see the file LICENSE
 */

declare(strict_types=1);

namespace Nexterday\LimeSurvey\Lti1p3\Web;

final class Response
{
    /**
     * @param array<string, string> $headers
     * @param list<string> $cookies complete Set-Cookie values
     */
    public function __construct(
        public readonly int $status,
        public readonly string $body = '',
        public readonly array $headers = [],
        public readonly array $cookies = []
    ) {
    }

    public static function redirect(string $url): self
    {
        return new self(303, '', ['Location' => $url]);
    }

    /**
     * @param array<array-key, mixed> $data
     * @param array<string, string> $headers
     */
    public static function json(array $data, int $status = 200, array $headers = []): self
    {
        return new self($status, json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), $headers + ['Content-Type' => 'application/json; charset=utf-8']);
    }

    public function withCookie(string $name, string $value, int $lifetime): self
    {
        // Partitioned lets the cookie work inside a frame of the platform. PHP 8.4 and older cannot set it with setcookie().
        $cookie = $name . '=' . $value . '; Path=/; Max-Age=' . $lifetime . '; Secure; HttpOnly; SameSite=None; Partitioned';
        return new self($this->status, $this->body, $this->headers, [...$this->cookies, $cookie]);
    }

    public function send(): void
    {
        http_response_code($this->status);
        header_remove('X-Frame-Options');
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        header('X-Content-Type-Options: nosniff');
        foreach ($this->headers as $name => $value) {
            header($name . ': ' . str_replace(["\r", "\n"], '', $value));
        }
        foreach ($this->cookies as $cookie) {
            header('Set-Cookie: ' . $cookie, false);
        }
        echo $this->body;
    }
}
