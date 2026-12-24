<?php

/**
 * This file is part of the LTI 1.3 tool for LimeSurvey.
 *
 * @author    Nexterday <https://github.com/nexterday>
 * @copyright 2026 Nexterday
 * @license   GPL-3.0-or-later, see the file LICENSE
 */

declare(strict_types=1);

namespace Nexterday\LimeSurvey\Lti1p3\Platform;

use CDbConnection;
use CDbException;
use Nexterday\LimeSurvey\Lti1p3\Security\Hash;
use Nexterday\LimeSurvey\Lti1p3\Storage\Schema;

final class PlatformRepository
{
    private const MAX_PENDING_DEPLOYMENTS = 50;

    public function __construct(private CDbConnection $db)
    {
    }

    /**
     * @return list<Platform>
     */
    public function all(): array
    {
        $rows = $this->db->createCommand()->select('*')->from(Schema::table('platforms'))->order('name, id')->queryAll();
        return array_map([Platform::class, 'fromRow'], $rows);
    }

    public function find(int $id): ?Platform
    {
        $row = $this->db->createCommand()->select('*')->from(Schema::table('platforms'))->where('id = :id', [':id' => $id])->queryRow();
        return $row === false ? null : Platform::fromRow($row);
    }

    /**
     * Without a client ID the issuer must belong to exactly one platform; guessing between several would be unsafe.
     */
    public function findEnabled(string $issuer, ?string $clientId): ?Platform
    {
        if ($clientId !== null && $clientId !== '') {
            $row = $this->db->createCommand()->select('*')->from(Schema::table('platforms'))
                ->where('lookup_hash = :hash AND enabled = 1', [':hash' => Platform::lookupHash($issuer, $clientId)])->queryRow();
            return $row === false ? null : Platform::fromRow($row);
        }
        $matches = array_values(array_filter($this->all(), static fn (Platform $p): bool => $p->enabled && $p->issuer === $issuer));
        return count($matches) === 1 ? $matches[0] : null;
    }

    public function exists(string $issuer, string $clientId, ?int $exceptId = null): bool
    {
        $id = $this->db->createCommand()->select('id')->from(Schema::table('platforms'))
            ->where('lookup_hash = :hash', [':hash' => Platform::lookupHash($issuer, $clientId)])->queryScalar();
        return $id !== false && (int) $id !== $exceptId;
    }

    public function save(Platform $platform): int
    {
        if ($platform->id !== null) {
            $this->db->createCommand()->update(Schema::table('platforms'), $platform->toRow(), 'id = :id', [':id' => $platform->id]);
            return $platform->id;
        }
        $this->db->createCommand()->insert(Schema::table('platforms'), $platform->toRow() + ['created_at' => time()]);
        return (int) $this->db->createCommand()->select('id')->from(Schema::table('platforms'))
            ->where('lookup_hash = :hash', [':hash' => Platform::lookupHash($platform->issuer, $platform->clientId)])->queryScalar();
    }

    public function delete(int $id): void
    {
        foreach (['outbox', 'participants', 'login_states', 'deployments'] as $table) {
            $this->db->createCommand()->delete(Schema::table($table), 'platform_id = :id', [':id' => $id]);
        }
        $this->db->createCommand()->delete(Schema::table('platforms'), 'id = :id', [':id' => $id]);
    }

    /**
     * @return list<array{id: int, deployment_id: string, enabled: bool}>
     */
    public function deployments(int $platformId): array
    {
        $rows = $this->db->createCommand()->select('id, deployment_id, enabled')->from(Schema::table('deployments'))
            ->where('platform_id = :id', [':id' => $platformId])->order('enabled, id')->queryAll();
        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'deployment_id' => (string) $row['deployment_id'],
            'enabled' => (bool) (int) $row['enabled'],
        ], $rows);
    }

    public function isDeploymentEnabled(int $platformId, string $deploymentId): bool
    {
        return (int) $this->db->createCommand()->select('enabled')->from(Schema::table('deployments'))
            ->where('lookup_hash = :hash', [':hash' => Hash::of($platformId, $deploymentId)])->queryScalar() === 1;
    }

    public function addDeployment(int $platformId, string $deploymentId, bool $enabled): void
    {
        if ($deploymentId === '' || strlen($deploymentId) > 255) {
            return;
        }
        $hash = Hash::of($platformId, $deploymentId);
        $known = $this->db->createCommand()->select('id')->from(Schema::table('deployments'))->where('lookup_hash = :hash', [':hash' => $hash])->queryScalar();
        if ($known !== false) {
            if ($enabled) {
                $this->db->createCommand()->update(Schema::table('deployments'), ['enabled' => 1], 'id = :id', [':id' => (int) $known]);
            }
            return;
        }
        if (!$enabled) {
            $pending = (int) $this->db->createCommand()->select('COUNT(*)')->from(Schema::table('deployments'))
                ->where('platform_id = :id AND enabled = 0', [':id' => $platformId])->queryScalar();
            if ($pending >= self::MAX_PENDING_DEPLOYMENTS) {
                return;
            }
        }
        try {
            $this->db->createCommand()->insert(Schema::table('deployments'), [
                'platform_id' => $platformId,
                'deployment_id' => $deploymentId,
                'lookup_hash' => $hash,
                'enabled' => $enabled ? 1 : 0,
                'created_at' => time(),
            ]);
        } catch (CDbException $e) {
            // A parallel request stored the same deployment first.
            if (!$this->db->createCommand()->select('id')->from(Schema::table('deployments'))->where('lookup_hash = :hash', [':hash' => $hash])->queryScalar()) {
                throw $e;
            }
        }
    }

    public function setDeploymentEnabled(int $platformId, int $id, bool $enabled): void
    {
        $this->db->createCommand()->update(
            Schema::table('deployments'),
            ['enabled' => $enabled ? 1 : 0],
            'id = :id AND platform_id = :platform',
            [':id' => $id, ':platform' => $platformId]
        );
    }

    public function deleteDeployment(int $platformId, int $id): void
    {
        $this->db->createCommand()->delete(Schema::table('deployments'), 'id = :id AND platform_id = :platform', [':id' => $id, ':platform' => $platformId]);
    }
}
