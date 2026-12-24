<?php

/**
 * This file is part of the LTI 1.3 tool for LimeSurvey.
 *
 * @author    Nexterday <https://github.com/nexterday>
 * @copyright 2026 Nexterday
 * @license   GPL-3.0-or-later, see the file LICENSE
 */

declare(strict_types=1);

namespace Nexterday\LimeSurvey\Lti1p3\Survey;

final class SurveyInfo
{
    /**
     * @param list<string> $languages
     */
    public function __construct(
        public readonly int $id,
        public readonly string $title,
        public readonly string $description,
        public readonly bool $active,
        public readonly bool $anonymous,
        public readonly bool $hasParticipants,
        public readonly bool $canContinue,
        public readonly array $languages,
        public readonly string $opens,
        public readonly string $closes,
        public readonly bool $hasClosed,
        public readonly SurveyOptions $options
    ) {
    }

    public function isReady(): bool
    {
        return $this->active && $this->hasParticipants;
    }

    public function languageFor(string $locale): string
    {
        $locale = str_replace('_', '-', $locale);
        foreach ([$locale, explode('-', $locale)[0]] as $wanted) {
            foreach ($this->languages as $language) {
                if ($wanted !== '' && strcasecmp($language, $wanted) === 0) {
                    return $language;
                }
            }
        }
        return $this->languages[0] ?? '';
    }
}
