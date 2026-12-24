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

use CDbConnection;
use CDbException;
use Nexterday\LimeSurvey\Lti1p3\Security\Cipher;
use Nexterday\LimeSurvey\Lti1p3\Security\Hash;

/**
 * Encrypted cache for access tokens and public key sets, shared by all web servers of an installation.
 */
final class CacheStore
{
    public function __construct(private CDbConnection $db, private Cipher $cipher)
    {
    }

    public function get(string $key): ?string
    {
        $value = $this->db->createCommand()->select('value')->from(Schema::table('cache'))
            ->where('cache_hash = :hash AND expires_at > :now', [':hash' => Hash::of($key), ':now' => time()])->queryScalar();
        return is_string($value) && $value !== '' ? $this->cipher->decrypt($value) : null;
    }

    /**
     * Seconds since the entry was written, or null if there is none.
     */
    public function age(string $key): ?int
    {
        $created = $this->db->createCommand()->select('created_at')->from(Schema::table('cache'))
            ->where('cache_hash = :hash AND expires_at > :now', [':hash' => Hash::of($key), ':now' => time()])->queryScalar();
        return $created === false ? null : max(0, time() - (int) $created);
    }

    public function set(string $key, string $value, int $lifetime): void
    {
        $row = ['value' => $this->cipher->encrypt($value), 'created_at' => time(), 'expires_at' => time() + $lifetime];
        $hash = Hash::of($key);
        if ($this->db->createCommand()->update(Schema::table('cache'), $row, 'cache_hash = :hash', [':hash' => $hash]) > 0) {
            return;
        }
        try {
            $this->db->createCommand()->insert(Schema::table('cache'), $row + ['cache_hash' => $hash]);
        } catch (CDbException) {
            // A parallel request stored the entry first; either value is valid.
            $this->db->createCommand()->update(Schema::table('cache'), $row, 'cache_hash = :hash', [':hash' => $hash]);
        }
    }

    public function delete(string $key): void
    {
        $this->db->createCommand()->delete(Schema::table('cache'), 'cache_hash = :hash', [':hash' => Hash::of($key)]);
    }
}
