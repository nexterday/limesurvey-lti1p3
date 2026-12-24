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

use Nexterday\LimeSurvey\Lti1p3\Security\UnsafeUrlException;
use Nexterday\LimeSurvey\Lti1p3\Security\UrlGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UrlGuardTest extends TestCase
{
    /**
     * @param list<string> $addresses
     */
    #[DataProvider('targets')]
    public function testTargets(string $url, array $addresses, bool $public, bool $private): void
    {
        foreach ([[false, $public], [true, $private]] as [$allowPrivate, $expected]) {
            $guard = new UrlGuard($allowPrivate, static fn (): array => $addresses);
            try {
                $guard->resolve($url);
                $allowed = true;
            } catch (UnsafeUrlException) {
                $allowed = false;
            }
            self::assertSame($expected, $allowed, $url . ' ' . implode(',', $addresses) . ($allowPrivate ? ' with' : ' without') . ' internal network');
        }
    }

    /**
     * @return array<string, array{string, list<string>, bool, bool}>
     */
    public static function targets(): array
    {
        $url = 'https://lms.example.org/x';
        return [
            'public' => [$url, ['93.184.216.34'], true, true],
            'public IPv6' => [$url, ['2606:2800:220:1::1'], true, true],
            'internal' => [$url, ['10.1.2.3'], false, true],
            'internal 172' => [$url, ['172.20.0.1'], false, true],
            'internal IPv6' => [$url, ['fd00::1'], false, true],
            'carrier network' => [$url, ['100.64.0.1'], false, true],
            'loopback' => [$url, ['127.0.0.1'], false, false],
            'loopback IPv6' => [$url, ['::1'], false, false],
            'cloud metadata' => [$url, ['169.254.169.254'], false, false],
            'cloud metadata as IPv6' => [$url, ['::ffff:169.254.169.254'], false, false],
            'cloud metadata through NAT64' => [$url, ['64:ff9b::a9fe:a9fe'], false, false],
            'link local IPv6' => [$url, ['fe80::1'], false, false],
            'any address' => [$url, ['0.0.0.0'], false, false],
            'multicast' => [$url, ['224.0.0.1'], false, false],
            'one bad address of two' => [$url, ['93.184.216.34', '127.0.0.1'], false, false],
            'unknown host' => [$url, [], false, false],
            '6to4' => [$url, ['2002:7f00:1::'], false, false],
            'Teredo' => [$url, ['2001:0:7f00:1::'], false, false],
            'local NAT64' => [$url, ['64:ff9b:1::7f00:1'], false, false],
            'old site local IPv6' => [$url, ['fec0::1'], false, false],
            'test network' => [$url, ['198.18.0.1'], false, false],
            'metadata service, Alibaba' => [$url, ['100.100.100.200'], false, false],
            'metadata service, AWS over IPv6' => [$url, ['fd00:ec2::254'], false, false],
            'protocol range' => [$url, ['192.0.0.1'], false, false],
            'percent sign in host' => ['https://a%2db.example/', ['93.184.216.34'], false, false],
            'international host' => ['https://bücher.example/', ['93.184.216.34'], false, false],
            'http' => ['http://lms.example.org', ['93.184.216.34'], false, false],
            'file' => ['file:///etc/passwd', ['93.184.216.34'], false, false],
            'user name' => ['https://a:b@lms.example.org', ['93.184.216.34'], false, false],
            'backslash' => ['https://lms.example.org\\@evil.test', ['93.184.216.34'], false, false],
            'line break' => ["https://lms.example.org/\r\nX: y", ['93.184.216.34'], false, false],
            'literal loopback' => ['https://127.0.0.1/', ['93.184.216.34'], false, false],
            'literal IPv6 loopback' => ['https://[::1]/', ['93.184.216.34'], false, false],
        ];
    }

    public function testOrigin(): void
    {
        self::assertSame('https://a.example', UrlGuard::origin('https://A.example:443/x?y'));
        self::assertSame('https://a.example:8443', UrlGuard::origin('https://a.example:8443/x'));
        self::assertSame('', UrlGuard::origin('no address'));
    }
}
