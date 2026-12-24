<?php

/**
 * This file is part of the LTI 1.3 tool for LimeSurvey.
 *
 * @author    Nexterday <https://github.com/nexterday>
 * @copyright 2026 Nexterday
 * @license   GPL-3.0-or-later, see the file LICENSE
 */

declare(strict_types=1);

namespace Nexterday\LimeSurvey\Lti1p3\Storage;

/**
 * The latest problems for the administration page. LimeSurvey 7 writes no log file for plugins unless it is configured.
 *
 * Entries of the same kind are counted together, so strangers cannot fill the list or the database.
 */
final class ProblemLog
{
    private const KEY = 'problems';
    private const LIFETIME = 14 * 86400;
    private const MAXIMUM = 30;

    public function __construct(private CacheStore $cache)
    {
    }

    public function add(string $kind, string $message): void
    {
        $entries = $this->read();
        $entries[$kind] = ['time' => time(), 'amount' => ($entries[$kind]['amount'] ?? 0) + 1, 'message' => mb_substr($message, 0, 300)];
        uasort($entries, static fn (array $a, array $b): int => $b['time'] <=> $a['time']);
        $this->cache->set(self::KEY, json_encode(array_slice($entries, 0, self::MAXIMUM, true), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE), self::LIFETIME);
    }

    /**
     * @return list<array{time: int, amount: int, message: string}> newest first
     */
    public function recent(): array
    {
        return array_values($this->read());
    }

    public function clear(): void
    {
        $this->cache->delete(self::KEY);
    }

    /**
     * @return array<array-key, array{time: int, amount: int, message: string}>
     */
    private function read(): array
    {
        $entries = json_decode((string) $this->cache->get(self::KEY), true);
        $result = [];
        foreach (is_array($entries) ? $entries : [] as $kind => $entry) {
            if (is_array($entry) && isset($entry['time'], $entry['amount'], $entry['message']) && (int) $entry['time'] > time() - self::LIFETIME) {
                $result[$kind] = ['time' => (int) $entry['time'], 'amount' => (int) $entry['amount'], 'message' => (string) $entry['message']];
            }
        }
        return $result;
    }
}
