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

use RuntimeException;

/**
 * Encrypts with keys derived from the key of the LimeSurvey installation (application/config/security.php).
 *
 * The encryption of LimeSurvey itself uses the same nonce for every value. Whoever knows one text could then read
 * others from a copy of the database, so every value gets its own nonce here.
 */
final class SodiumCipher implements Cipher
{
    private string $encryptionKey;

    private string $fingerprintKey;

    public function __construct(string $secret)
    {
        if (strlen($secret) < 32) {
            throw new RuntimeException('LimeSurvey has no encryption key. See application/config/security.php.');
        }
        $this->encryptionKey = hash_hmac('sha256', 'Lti1p3Tool encryption', $secret, true);
        $this->fingerprintKey = hash_hmac('sha256', 'Lti1p3Tool fingerprint', $secret, true);
    }

    public function encrypt(string $plain): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, $this->encryptionKey));
    }

    public function decrypt(string $encrypted): ?string
    {
        $binary = base64_decode($encrypted, true);
        if ($binary === false || strlen($binary) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            return null;
        }
        $nonce = substr($binary, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $plain = sodium_crypto_secretbox_open(substr($binary, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $nonce, $this->encryptionKey);
        return $plain === false ? null : $plain;
    }

    public function fingerprint(string|int ...$parts): string
    {
        return hash_hmac('sha256', Hash::of(...$parts), $this->fingerprintKey);
    }
}
