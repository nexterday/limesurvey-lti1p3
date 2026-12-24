<?php

/**
 * This file is part of the LTI 1.3 tool for LimeSurvey.
 *
 * @author    Nexterday <https://github.com/nexterday>
 * @copyright 2026 Nexterday
 * @license   GPL-3.0-or-later, see the file LICENSE
 */

declare(strict_types=1);

namespace Nexterday\LimeSurvey\Lti1p3\Security;

use Closure;

/**
 * Decides which addresses LimeSurvey may contact for a platform.
 *
 * Platform addresses can arrive from outside during automatic registration, so a request must not
 * reach loopback addresses, cloud metadata services or, unless allowed, the internal network.
 */
final class UrlGuard
{
    /** Multicast, protocol and test ranges, metadata services of clouds, and IPv6 forms that carry an IPv4 address or belong to old site networks. */
    private const NEVER = [
        ['224.0.0.0', 4], ['192.0.0.0', 24], ['198.18.0.0', 15],
        ['ff00::', 8], ['2002::', 16], ['2001::', 32], ['64:ff9b:1::', 48], ['fec0::', 10],
        ['100.100.100.200', 32], ['fd00:ec2::254', 128],
    ];

    /** @var Closure(string): list<string> */
    private Closure $resolver;

    /**
     * @param (Closure(string): list<string>)|null $resolver
     */
    public function __construct(private bool $allowPrivateNetworks = false, ?Closure $resolver = null)
    {
        $this->resolver = $resolver ?? static function (string $host): array {
            $addresses = gethostbynamel($host) ?: [];
            foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $record) {
                if (isset($record['ipv6'])) {
                    $addresses[] = (string) $record['ipv6'];
                }
            }
            return $addresses;
        };
    }

    /**
     * Checks the form of an address without a network lookup.
     */
    public static function isHttpsUrl(string $url): bool
    {
        $parts = parse_url($url);
        return is_array($parts)
            && strtolower($parts['scheme'] ?? '') === 'https'
            // Other forms (percent signs, international letters) are changed by curl, which would then resolve the name again.
            && preg_match('/^(?:[A-Za-z0-9._-]+|\[[0-9A-Fa-f:.]+\])$/D', $parts['host'] ?? '') === 1
            && !isset($parts['user'])
            && !isset($parts['pass'])
            && preg_match('/[\x00-\x20\x7f\\\\]/', $url) !== 1;
    }

    /**
     * @return array{host: string, port: int, address: string} the address to connect to, checked and fixed
     */
    public function resolve(string $url): array
    {
        if (!self::isHttpsUrl($url)) {
            throw new UnsafeUrlException('Only https addresses without user name are allowed.');
        }
        $host = trim((string) parse_url($url, PHP_URL_HOST), '[]');
        $port = (int) (parse_url($url, PHP_URL_PORT) ?: 443);
        $addresses = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : ($this->resolver)($host);
        if ($addresses === []) {
            throw new UnsafeUrlException('The host name could not be resolved.');
        }
        foreach ($addresses as $address) {
            if (!$this->isAllowed($address)) {
                throw new UnsafeUrlException('The host points to an address that is not allowed.');
            }
        }
        return ['host' => $host, 'port' => $port, 'address' => $addresses[0]];
    }

    public static function origin(string $url): string
    {
        $parts = parse_url($url);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return '';
        }
        $scheme = strtolower($parts['scheme']);
        $port = $parts['port'] ?? null;
        $default = $scheme === 'https' ? 443 : 80;
        return $scheme . '://' . strtolower($parts['host']) . ($port !== null && $port !== $default ? ':' . $port : '');
    }

    private function isAllowed(string $address): bool
    {
        $binary = @inet_pton($address);
        if ($binary === false) {
            return false;
        }
        // IPv4 written as IPv6 (::ffff:a.b.c.d and 64:ff9b::a.b.c.d) is judged by its IPv4 part.
        if (strlen($binary) === 16) {
            $prefix = substr($binary, 0, 12);
            if ($prefix === str_repeat("\0", 10) . "\xff\xff" || $prefix === "\x00\x64\xff\x9b" . str_repeat("\0", 8)) {
                return $this->isAllowed((string) inet_ntop(substr($binary, 12)));
            }
        }
        foreach (self::NEVER as [$network, $bits]) {
            if (self::inRange($binary, $network, $bits)) {
                return false;
            }
        }
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false) {
            return $this->allowPrivateNetworks || !self::inRange($binary, '100.64.0.0', 10);
        }
        if (!$this->allowPrivateNetworks) {
            return false;
        }
        foreach ([['10.0.0.0', 8], ['172.16.0.0', 12], ['192.168.0.0', 16], ['fc00::', 7]] as [$network, $bits]) {
            if (self::inRange($binary, $network, $bits)) {
                return true;
            }
        }
        return false;
    }

    private static function inRange(string $binary, string $network, int $bits): bool
    {
        $base = (string) inet_pton($network);
        if (strlen($base) !== strlen($binary)) {
            return false;
        }
        $bytes = intdiv($bits, 8);
        if (substr($binary, 0, $bytes) !== substr($base, 0, $bytes)) {
            return false;
        }
        $rest = $bits % 8;
        if ($rest === 0) {
            return true;
        }
        $mask = (0xff << (8 - $rest)) & 0xff;
        return (ord($binary[$bytes]) & $mask) === (ord($base[$bytes]) & $mask);
    }
}
