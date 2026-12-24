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

final class CopyrightTest extends TestCase
{
    public function testEverySourceFileNamesItsAuthor(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (array_merge([$root . '/Lti1p3Tool.php'], glob($root . '/{src,src/*,views/*,tests/*}/*.php', GLOB_BRACE) ?: []) as $file) {
            self::assertStringContainsString('@copyright 2026 Nexterday', (string) file_get_contents($file, false, null, 0, 1500), $file);
        }
    }
}
