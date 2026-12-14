<?php
declare(strict_types=1);

namespace Cvms\Core;

use PDO;

/**
 * Persistent sliding-window rate limiter backed by security_rate_limits (M-23, M-28).
 */
final class RateLimiter
{
    public function __construct(private Database $db)
    {
    }

    public function checkBlockedSeconds(string $bucketKey): int
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT blocked_until FROM security_rate_limits WHERE bucket_key = :key'
        );
        $stmt->execute([':key' => $bucketKey]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row || empty($row['blocked_until'])) {
            return 0;
        }
        $blockedTs = strtotime((string) $row['blocked_until']);
        $remaining = $blockedTs - time();
        return $remaining > 0 ? $remaining : 0;
    }

    public function recordHit(
        string $bucketKey,
        string $scopeType,
        int $maxHits,
        int $windowSeconds,
        int $blockSeconds
    ): int {
        $now = time();
        $nowStr = gmdate('Y-m-d H:i:sP', $now);
        $expStr = gmdate('Y-m-d H:i:sP', $now + $windowSeconds);

        return $this->db->transaction(function (Database $db) use (
            $bucketKey,
            $scopeType,
            $maxHits,
            $now,
            $nowStr,
            $expStr,
            $blockSeconds
        ): int {
            $pdo = $db->pdo();
            $stmt = $pdo->prepare(
                'SELECT hit_count, window_expires_at, blocked_until FROM security_rate_limits WHERE bucket_key = :key' . $db->forUpdate()
            );
            $stmt->execute([':key' => $bucketKey]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$row) {
                $blockedUntil = $maxHits <= 1 ? gmdate('Y-m-d H:i:sP', $now + $blockSeconds) : null;
                $ins = $pdo->prepare(
                    'INSERT INTO security_rate_limits (bucket_key, scope_type, hit_count, window_started_at, window_expires_at, blocked_until)
                     VALUES (:key, :scope, 1, :wstart, :wexp, :blocked)'
                );
                $ins->execute([
                    ':key'     => $bucketKey,
                    ':scope'   => $scopeType,
                    ':wstart'  => $nowStr,
                    ':wexp'    => $expStr,
                    ':blocked' => $blockedUntil,
                ]);
                return $blockedUntil !== null ? $blockSeconds : 0;
            }

            if (!empty($row['blocked_until']) && strtotime((string) $row['blocked_until']) > $now) {
                return strtotime((string) $row['blocked_until']) - $now;
            }

            $windowExpired = strtotime((string) $row['window_expires_at']) <= $now;
            $newHits = $windowExpired ? 1 : ((int) $row['hit_count'] + 1);
            $newStart = $windowExpired ? $nowStr : null;
            $newExp = $windowExpired ? $expStr : (string) $row['window_expires_at'];
            $blockedUntil = $newHits >= $maxHits ? gmdate('Y-m-d H:i:sP', $now + $blockSeconds) : null;

            $upd = $pdo->prepare(
                'UPDATE security_rate_limits
                 SET hit_count = :hits,
                     window_started_at = COALESCE(:wstart, window_started_at),
                     window_expires_at = :wexp,
                     blocked_until = :blocked
                 WHERE bucket_key = :key'
            );
            $upd->execute([
                ':hits'    => $newHits,
                ':wstart'  => $newStart,
                ':wexp'    => $newExp,
                ':blocked' => $blockedUntil,
                ':key'     => $bucketKey,
            ]);

            return $blockedUntil !== null ? $blockSeconds : 0;
        });
    }

    public function reset(string $bucketKey): void
    {
        $stmt = $this->db->pdo()->prepare('DELETE FROM security_rate_limits WHERE bucket_key = :key');
        $stmt->execute([':key' => $bucketKey]);
    }
}
