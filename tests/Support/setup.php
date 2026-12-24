<?php

/**
 * This file is part of the LTI 1.3 tool for LimeSurvey.
 *
 * @author    Nexterday <https://github.com/nexterday>
 * @copyright 2026 Nexterday
 * @license   GPL-3.0-or-later, see the file LICENSE
 */

/**
 * Prepares a test LimeSurvey: remote control on, plugin active, two surveys (one anonymous). Safe to run again.
 */

declare(strict_types=1);

require __DIR__ . '/PageResult.php';
require __DIR__ . '/Browser.php';
require __DIR__ . '/LimeSurvey.php';

$ls = new Nexterday\LimeSurvey\Lti1p3\Tests\Support\LimeSurvey();
$ls->execute("DELETE FROM lime_settings_global WHERE stg_name IN ('RPCInterface', 'force_ssl')");
$ls->execute("INSERT INTO lime_settings_global (stg_name, stg_value) VALUES ('RPCInterface', 'json')");
$ls->activatePlugin();
foreach (['open' => 'N', 'anonymous' => 'Y'] as $name => $anonymous) {
    echo $name, ' ', $ls->createSurvey('LTI test ' . $name, $anonymous === 'Y'), PHP_EOL;
}
