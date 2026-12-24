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

/**
 * The incoming request, always as strings.
 */
final class Input
{
    /**
     * @param array<array-key, mixed> $query
     * @param array<array-key, mixed> $post
     * @param array<array-key, mixed> $cookies
     * @param array<array-key, mixed> $server
     */
    public function __construct(private string $method, private array $query, private array $post, private array $cookies, private array $server, private string $body = '')
    {
    }

    public static function fromGlobals(): self
    {
        return new self((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'), $_GET, $_POST, $_COOKIE, $_SERVER, (string) file_get_contents('php://input', false, null, 0, 1048576));
    }

    public function isPost(): bool
    {
        return $this->method === 'POST';
    }

    /**
     * @return array<array-key, mixed>
     */
    public function parameters(): array
    {
        return $this->isPost() ? $this->post + $this->query : $this->query;
    }

    public function post(string $name): string
    {
        return is_string($this->post[$name] ?? null) ? $this->post[$name] : '';
    }

    public function any(string $name): string
    {
        $value = $this->parameters()[$name] ?? '';
        return is_string($value) ? $value : '';
    }

    /**
     * @return list<string>
     */
    public function postList(string $name): array
    {
        $value = $this->post[$name] ?? [];
        return array_values(array_filter(is_array($value) ? $value : [$value], 'is_string'));
    }

    public function cookie(string $name): string
    {
        return is_string($this->cookies[$name] ?? null) ? $this->cookies[$name] : '';
    }

    public function header(string $name): string
    {
        $value = $this->server['HTTP_' . strtoupper(str_replace('-', '_', $name))] ?? '';
        return is_string($value) ? $value : '';
    }

    public function body(): string
    {
        return $this->body;
    }
}
