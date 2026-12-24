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
use Nexterday\LimeSurvey\Lti1p3\Security\Cipher;
use Nexterday\LimeSurvey\Lti1p3\Security\Hash;

/**
 * Short-lived tickets that carry a checked launch from one page to the next without a session cookie.
 */
final class TicketStore
{
    public function __construct(private CDbConnection $db, private Cipher $cipher)
    {
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function issue(string $purpose, array $payload, int $lifetime): string
    {
        $ticket = Hash::randomToken();
        $this->db->createCommand()->insert(Schema::table('tickets'), [
            'ticket_hash' => Hash::of($purpose, $ticket),
            'purpose' => $purpose,
            'payload' => $this->cipher->encrypt(json_encode($payload, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)),
            'used' => 0,
            'expires_at' => time() + $lifetime,
        ]);
        return $ticket;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function peek(string $purpose, string $ticket): ?array
    {
        return $this->read(Hash::of($purpose, $ticket), 0);
    }

    /**
     * Redeems a ticket. The single UPDATE decides which of two parallel requests wins, on every database engine.
     *
     * @return array<string, mixed>|null
     */
    public function redeem(string $purpose, string $ticket): ?array
    {
        $hash = Hash::of($purpose, $ticket);
        $changed = $this->db->createCommand()->update(
            Schema::table('tickets'),
            ['used' => 1],
            'ticket_hash = :hash AND used = 0 AND expires_at > :now',
            [':hash' => $hash, ':now' => time()]
        );
        return $changed === 1 ? $this->read($hash, 1) : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function read(string $hash, int $used): ?array
    {
        $payload = $this->db->createCommand()->select('payload')->from(Schema::table('tickets'))
            ->where('ticket_hash = :hash AND used = :used AND expires_at > :now', [':hash' => $hash, ':used' => $used, ':now' => time() - $used * 60])->queryScalar();
        if (!is_string($payload) || $payload === '') {
            return null;
        }
        $data = json_decode((string) $this->cipher->decrypt($payload), true);
        return is_array($data) ? $data : null;
    }
}
