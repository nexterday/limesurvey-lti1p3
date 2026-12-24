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

use Closure;
use Nexterday\LimeSurvey\Lti1p3\Security\Hash;

/**
 * Renders the pages that people see on their way between platform and survey.
 */
final class Page
{
    /**
     * @param Closure(string): string $translate returns unescaped text
     */
    public function __construct(private string $directory, private Closure $translate)
    {
    }

    /**
     * @param array<string, mixed> $data
     * @param string $frameOrigin the platform that may show the page in a frame
     * @param string $formTarget another server that a form on the page sends data to
     */
    public function render(string $view, array $data, int $status = 200, string $frameOrigin = '', string $formTarget = '', string $language = 'en'): Response
    {
        $nonce = Hash::randomToken(16);
        $t = $this->translate;
        $e = static fn (string|int|float $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $title = $data['title'] ?? $t('Survey');
        $content = (function () use ($view, $data, $t, $e, $nonce): string {
            ob_start();
            require $this->directory . '/' . $view . '.php';
            return (string) ob_get_clean();
        })();
        ob_start();
        require $this->directory . '/layout.php';
        $html = (string) ob_get_clean();
        $policy = [
            "default-src 'none'",
            "style-src 'nonce-" . $nonce . "'",
            "script-src 'nonce-" . $nonce . "'",
            "base-uri 'none'",
            "form-action 'self'" . self::source($formTarget),
            'frame-ancestors ' . ($frameOrigin === '' ? "'self'" : "'self'" . self::source($frameOrigin)),
        ];
        return new Response($status, $html, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Content-Security-Policy' => implode('; ', $policy),
        ]);
    }

    private static function source(string $origin): string
    {
        return preg_match('~^https://[A-Za-z0-9.\-\[\]:]+$~', $origin) === 1 ? ' ' . $origin : '';
    }
}
