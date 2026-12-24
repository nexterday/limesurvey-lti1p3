<?php

/**
 * This file is part of the LTI 1.3 tool for LimeSurvey.
 *
 * @author    Nexterday <https://github.com/nexterday>
 * @copyright 2026 Nexterday
 * @license   GPL-3.0-or-later, see the file LICENSE
 */

declare(strict_types=1);

namespace Nexterday\LimeSurvey\Lti1p3\Protocol;

use Firebase\JWT\JWT;
use Nexterday\LimeSurvey\Lti1p3\Platform\Platform;
use Nexterday\LimeSurvey\Lti1p3\Security\Hash;
use Nexterday\LimeSurvey\Lti1p3\Security\Keys;
use Nexterday\LimeSurvey\Lti1p3\Survey\SurveyInfo;
use Nexterday\LimeSurvey\Lti1p3\Survey\SurveyOptions;

/**
 * Deep Linking 2.0: returns the chosen surveys to the platform.
 */
final class DeepLinking
{
    public function __construct(private Keys $keys)
    {
    }

    /**
     * @param array<string, mixed> $settings the settings the platform sent
     */
    public static function acceptsLinks(array $settings): bool
    {
        return in_array('ltiResourceLink', Launch::strings($settings, 'accept_types'), true);
    }

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    public static function item(SurveyInfo $survey, string $url, array $settings): array
    {
        $item = [
            'type' => 'ltiResourceLink',
            'title' => $survey->title,
            'url' => $url,
            'custom' => ['survey' => (string) $survey->id],
        ];
        if ($survey->description !== '') {
            $item['text'] = $survey->description;
        }
        $targets = Launch::strings($settings, 'accept_presentation_document_targets');
        if (in_array('window', $targets, true)) {
            $item['window'] = ['targetName' => '_blank'];
        }
        if ($survey->options->grade !== SurveyOptions::GRADE_NONE && ($settings['accept_lineitem'] ?? true) !== false) {
            $item['lineItem'] = [
                'label' => $survey->title,
                'scoreMaximum' => $survey->options->scoreMaximum,
                'resourceId' => (string) $survey->id,
                'tag' => 'limesurvey',
            ];
        }
        $period = array_filter(['startDateTime' => self::date($survey->opens), 'endDateTime' => self::date($survey->closes)]);
        if ($period !== []) {
            $item['available'] = $period;
        }
        return $item;
    }

    /**
     * @param array<string, mixed> $settings
     * @param list<array<string, mixed>> $items
     */
    public function response(Platform $platform, string $deploymentId, array $settings, array $items): string
    {
        $key = $this->keys->active();
        $claims = [
            'iss' => $platform->clientId,
            'aud' => $platform->issuer,
            'iat' => time() - 5,
            'exp' => time() + 300,
            'nonce' => Hash::randomToken(),
            Lti::DEPLOYMENT_ID => $deploymentId,
            Lti::MESSAGE_TYPE => Lti::MSG_DEEP_LINK_RESPONSE,
            Lti::CLAIM_VERSION => Lti::VERSION,
            Lti::DL_ITEMS => $items,
        ];
        if (isset($settings['data'])) {
            $claims[Lti::DL_DATA] = $settings['data'];
        }
        return JWT::encode($claims, $key['privateKey'], 'RS256', $key['kid']);
    }

    private static function date(string $value): string
    {
        $time = $value === '' ? false : strtotime($value);
        return $time === false ? '' : gmdate('Y-m-d\TH:i:s\Z', $time);
    }
}
