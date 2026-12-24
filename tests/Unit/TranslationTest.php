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

final class TranslationTest extends TestCase
{
    /**
     * Every text in the code has a German translation with the same placeholders, and nothing is left over.
     */
    public function testGermanIsComplete(): void
    {
        $root = dirname(__DIR__, 2);
        $used = [];
        $files = array_merge(glob($root . '/src/*/*.php') ?: [], glob($root . '/views/*/*.php') ?: [], [$root . '/Lti1p3Tool.php']);
        foreach ($files as $file) {
            if (str_contains($file, '/src/Protocol/') || str_contains($file, '/src/Survey/')) {
                continue;
            }
            preg_match_all("/(?:\\\$t|->t\\)|->gT|this->text)\\('((?:[^'\\\\]|\\\\.)*)'/", (string) file_get_contents($file), $matches);
            foreach ($matches[1] as $text) {
                $used[stripslashes($text)] = true;
            }
        }
        self::assertGreaterThan(100, count($used));
        $german = self::read($root . '/locale/de/de.po');
        self::assertSame([], array_keys(array_diff_key($used, $german)), 'Missing in German');
        self::assertSame([], array_keys(array_diff_key($german, $used)), 'No longer used');
        foreach ($german as $english => $text) {
            self::assertNotSame('', $text, $english);
            self::assertSame(substr_count($english, '%d'), substr_count($text, '%d'), $english);
        }
        self::assertFileExists($root . '/locale/de/de.mo');
    }

    /**
     * @return array<string, string>
     */
    private static function read(string $file): array
    {
        preg_match_all('/^msgid "(.+)"\nmsgstr "(.*)"$/m', (string) file_get_contents($file), $matches);
        return array_combine(array_map('stripcslashes', $matches[1]), array_map('stripcslashes', $matches[2]));
    }
}
