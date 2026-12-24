<?php

/**
 * This file is part of the LTI 1.3 tool for LimeSurvey.
 *
 * @author    Nexterday <https://github.com/nexterday>
 * @copyright 2026 Nexterday
 * @license   GPL-3.0-or-later, see the file LICENSE
 */

declare(strict_types=1);

namespace Nexterday\LimeSurvey\Lti1p3\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class DirectAccessTest extends TestCase
{
    public function testPagesDoNothingOutsideLimeSurvey(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (array_merge([$root . '/Lti1p3Tool.php'], glob($root . '/views/*/*.php') ?: []) as $file) {
            exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $output, $code);
            self::assertSame([0, ''], [$code, trim(implode('', $output))], $file);
        }
    }
}
