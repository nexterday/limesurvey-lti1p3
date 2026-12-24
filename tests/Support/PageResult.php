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

use DOMDocument;
use DOMElement;

final class PageResult
{
    /**
     * @param list<string> $headers
     */
    public function __construct(public readonly int $status, public readonly string $body, public readonly array $headers, public readonly string $url)
    {
    }

    public function header(string $name): string
    {
        foreach ($this->headers as $line) {
            if (stripos($line, $name . ':') === 0) {
                return trim(substr($line, strlen($name) + 1));
            }
        }
        return '';
    }

    public function text(): string
    {
        $html = (string) preg_replace('~<(script|style)\b.*?</\1>~si', '', $this->body);
        return trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $html)), ENT_QUOTES | ENT_HTML5)));
    }

    /**
     * Fields of the first form, or of the form that has the given field.
     *
     * @return array<string, string>
     */
    public function hidden(string $with = ''): array
    {
        $document = new DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">' . $this->body);
        foreach ($document->getElementsByTagName('form') as $form) {
            $fields = [];
            foreach ($form->getElementsByTagName('input') as $input) {
                if ($input instanceof DOMElement && $input->getAttribute('type') === 'hidden') {
                    $fields[$input->getAttribute('name')] = $input->getAttribute('value');
                }
            }
            if ($with === '' || isset($fields[$with])) {
                return $fields;
            }
        }
        return [];
    }
}
