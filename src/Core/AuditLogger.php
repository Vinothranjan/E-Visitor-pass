<?php
declare(strict_types=1);

namespace Cvms\Core;

use Throwable;

/**
 * Append-only audit logger writing to immutable audit_logs (M-21).
 */
final class AuditLogger
{
    public function __construct(private Database $db)
    {
    }

    /**
     * Records an audit event inside the caller's active DB transaction.
     * Any failure throws so transactional operations never commit unaudited.
     */
    public function logTransactional(
        ?string $actorUserId,
        string $actorRoleCode,
        ?string $actorIdentifierSnapshot,
        string $eventCategory,
        string $actionType,
        string $targetEntityType,
        string $targetEntityId,
        string $outcome,
        ?string $reason = null,
        ?array $oldState = null,
        ?array $newState = null
    ): string {
        $eventUuid = Security::uuidV4();
        $oldJson = $oldState !== null ? json_encode($oldState, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null;
        $newJson = $newState !== null ? json_encode($newState, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null;

        $sql = sprintf(
            'INSERT INTO audit_logs (
                event_uuid, occurred_at, actor_user_id, actor_role_code, actor_identifier_snapshot,
                event_category, action_type, target_entity_type, target_entity_id,
                outcome, reason, old_state_jsonb, new_state_jsonb, ip_address, user_agent_summary, request_id
            ) VALUES (
                %s, :occurred_at, %s, :actor_role, :actor_snap,
                :event_cat, :action_type, :target_type, :target_id,
                :outcome, :reason, %s, %s, %s, :ua, :req_id
            )',
            $this->db->castUuid(':event_uuid'),
            $this->db->castUuid(':actor_uid'),
            $this->db->castJsonb(':old_json'),
            $this->db->castJsonb(':new_json'),
            $this->db->castInet(':ip')
        );

        $stmt = $this->db->pdo()->prepare($sql);
        $stmt->execute([
            ':event_uuid'  => $eventUuid,
            ':occurred_at' => Security::utcNow(),
            ':actor_uid'   => $actorUserId,
            ':actor_role'  => $actorRoleCode,
            ':actor_snap'  => $actorIdentifierSnapshot,
            ':event_cat'   => $eventCategory,
            ':action_type' => $actionType,
            ':target_type' => $targetEntityType,
            ':target_id'   => $targetEntityId,
            ':outcome'     => $outcome,
            ':reason'      => $reason,
            ':old_json'    => $oldJson,
            ':new_json'    => $newJson,
            ':ip'          => Security::clientIp(),
            ':ua'          => Security::userAgentSummary(),
            ':req_id'      => bin2hex(random_bytes(8)),
        ]);

        return $eventUuid;
    }

    /**
     * Records standalone security/auth failure events safely without crashing parent error handling.
     */
    public function logStandalone(
        ?string $actorUserId,
        string $actorRoleCode,
        ?string $actorIdentifierSnapshot,
        string $eventCategory,
        string $actionType,
        string $targetEntityType,
        string $targetEntityId,
        string $outcome,
        ?string $reason = null,
        ?array $oldState = null,
        ?array $newState = null
    ): void {
        try {
            $this->logTransactional(
                $actorUserId,
                $actorRoleCode,
                $actorIdentifierSnapshot,
                $eventCategory,
                $actionType,
                $targetEntityType,
                $targetEntityId,
                $outcome,
                $reason,
                $oldState,
                $newState
            );
        } catch (Throwable $e) {
            error_log('[CVMS AuditLogger Standalone Error] ' . $e->getMessage());
        }
    }
}
