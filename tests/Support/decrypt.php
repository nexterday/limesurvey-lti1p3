<?php

/**
 * This file is part of the LTI 1.3 tool for LimeSurvey.
 *
 * @author    Nexterday <https://github.com/nexterday>
 * @copyright 2026 Nexterday
 * @license   GPL-3.0-or-later, see the file LICENSE
 */

declare(strict_types=1);

// Shows a stored value of the plugin, for tests: php decrypt.php <value>
require '/plugin/vendor/autoload.php';
define('BASEPATH', '.');
$config = [];
require '/var/www/html/application/config/security.php';
echo (new Nexterday\LimeSurvey\Lti1p3\Security\SodiumCipher((string) $config['encryptionsecretboxkey']))->decrypt($argv[1]);
