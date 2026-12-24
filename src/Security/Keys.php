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

use CDbConnection;
use Firebase\JWT\JWT;
use Nexterday\LimeSurvey\Lti1p3\Storage\Schema;
use RuntimeException;

/**
 * Signing keys of the tool. A replaced key stays public for a while so that platforms with a cached key set keep working.
 */
final class Keys
{
    private const RETIRED_KEYS_VISIBLE = 7 * 86400;

    public function __construct(private CDbConnection $db, private Cipher $cipher)
    {
    }

    /**
     * @return array{kid: string, privateKey: string}
     */
    public function active(): array
    {
        $row = $this->db->createCommand()->select('kid, private_key')->from(Schema::table('keys'))
            ->where('retired_at = 0')->order('id DESC')->limit(1)->queryRow();
        $privateKey = $row === false ? null : $this->cipher->decrypt((string) $row['private_key']);
        if ($row === false || $privateKey === null || $privateKey === '') {
            // No key yet, or the encryption key of LimeSurvey changed and the old one is lost.
            return $this->rotate();
        }
        return ['kid' => (string) $row['kid'], 'privateKey' => $privateKey];
    }

    /**
     * @param bool $withdraw removes the old keys at once, for the case that one became known to others
     * @return array{kid: string, privateKey: string}
     */
    public function rotate(bool $withdraw = false): array
    {
        $new = $this->create();
        if ($withdraw) {
            $this->db->createCommand()->delete(Schema::table('keys'), 'kid <> :kid', [':kid' => $new['kid']]);
            return $new;
        }
        $this->db->createCommand()->update(Schema::table('keys'), ['retired_at' => time()], 'retired_at = 0 AND kid <> :kid', [':kid' => $new['kid']]);
        return $new;
    }

    /**
     * @return array{keys: list<array<string, string>>}
     */
    public function publicKeySet(): array
    {
        $this->active();
        $rows = $this->db->createCommand()->select('kid, private_key')->from(Schema::table('keys'))
            ->where('retired_at = 0 OR retired_at > :limit', [':limit' => time() - self::RETIRED_KEYS_VISIBLE])->order('id DESC')->queryAll();
        $keys = [];
        foreach ($rows as $row) {
            $privateKey = $this->cipher->decrypt((string) $row['private_key']);
            if ($privateKey !== null && $privateKey !== '') {
                $keys[] = self::toJwk((string) $row['kid'], $privateKey);
            }
        }
        return ['keys' => $keys];
    }

    /**
     * @return array<string, string>
     */
    private static function toJwk(string $kid, string $pem): array
    {
        $key = openssl_pkey_get_private($pem);
        $details = $key === false ? false : openssl_pkey_get_details($key);
        if ($details === false || !isset($details['rsa']['n'], $details['rsa']['e'])) {
            throw new RuntimeException('A stored signing key is not a valid RSA key.');
        }
        return [
            'kty' => 'RSA',
            'alg' => 'RS256',
            'use' => 'sig',
            'kid' => $kid,
            'n' => JWT::urlsafeB64Encode($details['rsa']['n']),
            'e' => JWT::urlsafeB64Encode($details['rsa']['e']),
        ];
    }

    public function deleteOldKeys(): void
    {
        $this->db->createCommand()->delete(
            Schema::table('keys'),
            'retired_at > 0 AND retired_at <= :limit',
            [':limit' => time() - self::RETIRED_KEYS_VISIBLE]
        );
    }

    /**
     * @return array{kid: string, privateKey: string}
     */
    private function create(): array
    {
        $resource = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $pem = '';
        if ($resource === false || !openssl_pkey_export($resource, $pem)) {
            throw new RuntimeException('The signing key could not be created. Check the OpenSSL configuration of PHP.');
        }
        $kid = Hash::randomToken(16);
        $this->db->createCommand()->insert(Schema::table('keys'), [
            'kid' => $kid,
            'private_key' => $this->cipher->encrypt($pem),
            'created_at' => time(),
            'retired_at' => 0,
        ]);
        return ['kid' => $kid, 'privateKey' => $pem];
    }
}
