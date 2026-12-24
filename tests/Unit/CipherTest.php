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

use Nexterday\LimeSurvey\Lti1p3\Security\SodiumCipher;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CipherTest extends TestCase
{
    public function testEveryValueLooksDifferent(): void
    {
        $cipher = new SodiumCipher(str_repeat('a', 64));
        [$first, $second] = [$cipher->encrypt('same text'), $cipher->encrypt('same text')];
        self::assertNotSame($first, $second);
        self::assertSame(['same text', 'same text', ''], [$cipher->decrypt($first), $cipher->decrypt($second), $cipher->decrypt($cipher->encrypt(''))]);
    }

    public function testChangedTextOrKeyIsUnreadable(): void
    {
        $cipher = new SodiumCipher(str_repeat('a', 64));
        $text = $cipher->encrypt('text');
        $binary = (string) base64_decode($text);
        $binary[30] = chr(ord($binary[30]) ^ 1);
        self::assertSame([null, null, null, null], [
            $cipher->decrypt(base64_encode($binary)), $cipher->decrypt('unreadable!'), $cipher->decrypt(''), (new SodiumCipher(str_repeat('b', 64)))->decrypt($text),
        ]);
    }

    public function testFingerprintNeedsTheKey(): void
    {
        $cipher = new SodiumCipher(str_repeat('a', 64));
        self::assertSame($cipher->fingerprint('person', 5), $cipher->fingerprint('person', '5'));
        self::assertNotSame($cipher->fingerprint('person', 5), $cipher->fingerprint('person', 6));
        self::assertNotSame($cipher->fingerprint('person', 5), (new SodiumCipher(str_repeat('b', 64)))->fingerprint('person', 5));
    }

    public function testMissingKeyIsRefused(): void
    {
        $this->expectException(RuntimeException::class);
        new SodiumCipher('');
    }
}
