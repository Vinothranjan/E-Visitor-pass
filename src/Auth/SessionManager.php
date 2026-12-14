<?php
declare(strict_types=1);

namespace Cvms\Auth;

use Cvms\Core\Csrf;
use Cvms\Core\Database;
use Cvms\Core\Security;
use Cvms\Core\SettingsRepository;
use PDO;

/**
 * Hardened PHP session lifecycle & PostgreSQL user_sessions validation (M-23).
 */
final class SessionManager
{
    private const KEY_USER_ID         = '_cvms_user_id';
    private const KEY_DB_TOKEN        = '_cvms_db_session_token';
    private const KEY_SESSION_VERSION = '_cvms_session_version';
    private const KEY_PORTAL_SCOPE    = '_cvms_portal_scope';

    public function __construct(
        private Database $db,
        private SettingsRepository $settings,
        private array $sessionConfig,
        private bool $cliMode = false
    ) {
    }

    public function startPhpSession(): void
    {
        if ($this->cliMode || session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $secureCookie = (bool) ($this->sessionConfig['secure_cookie'] ?? false) || Security::isHttpsRequest();
        $sessionName = (string) ($this->sessionConfig['name'] ?? 'CVMS_SESSID');

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');

        session_name($sessionName);
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $secureCookie,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    /**
     * Regenerates session ID after login and records a hashed session token in user_sessions.
     */
    public function createAuthenticatedSession(
        string $userId,
        int $sessionVersion,
        string $portalScope,
        ?int $activeGateId = null
    ): string {
        $this->startPhpSession();
        if (!$this->cliMode && session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }

        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);
        $sessionId = Security::uuidV4();
        $absMinutes = max(30, (int) ($this->sessionConfig['absolute_minutes'] ?? 480));
        $nowStr = Security::utcNow();
        $expStr = Security::utcAddMinutes($absMinutes);

        $sql = sprintf(
            'INSERT INTO user_sessions (
                session_id, session_token_hash, user_id, active_gate_id,
                ip_address, user_agent_hash, created_at, last_activity_at, expires_at
            ) VALUES (%s, :tok_hash, %s, :gate_id, %s, :ua_hash, :created_at, :last_act, :exp_at)',
            $this->db->castUuid(':sid'),
            $this->db->castUuid(':uid'),
            $this->db->castInet(':ip')
        );

        $stmt = $this->db->pdo()->prepare($sql);
        $stmt->execute([
            ':sid'        => $sessionId,
            ':tok_hash'   => $tokenHash,
            ':uid'        => $userId,
            ':gate_id'    => $activeGateId,
            ':ip'         => Security::clientIp(),
            ':ua_hash'    => hash('sha256', Security::userAgentSummary()),
            ':created_at' => $nowStr,
            ':last_act'   => $nowStr,
            ':exp_at'     => $expStr,
        ]);

        $_SESSION[self::KEY_USER_ID] = $userId;
        $_SESSION[self::KEY_DB_TOKEN] = $rawToken;
        $_SESSION[self::KEY_SESSION_VERSION] = $sessionVersion;
        $_SESSION[self::KEY_PORTAL_SCOPE] = $portalScope;

        if (!$this->cliMode && session_status() === PHP_SESSION_ACTIVE) {
            Csrf::rotate();
        }

        return $rawToken;
    }

    /**
     * Validates active session against DB user_sessions, idle/absolute timeouts,
     * live account_status ('ACTIVE'), and session_version.
     */
    public function getAuthenticatedUserContext(): ?array
    {
        $this->startPhpSession();
        $rawToken = $_SESSION[self::KEY_DB_TOKEN] ?? null;
        $userId = $_SESSION[self::KEY_USER_ID] ?? null;
        $expectedVersion = $_SESSION[self::KEY_SESSION_VERSION] ?? null;

        if (!is_string($rawToken) || $rawToken === '' || !is_string($userId) || $userId === '') {
            return null;
        }

        $tokenHash = hash('sha256', $rawToken);
        $sql = sprintf(
            'SELECT s.session_id, s.user_id, s.active_gate_id, s.last_activity_at, s.expires_at, s.revoked_at,
                    u.email, u.login_identifier, u.full_name, u.account_status, u.session_version,
                    g.gate_code, g.gate_name
             FROM user_sessions s
             JOIN users u ON u.user_id = s.user_id
             LEFT JOIN campus_gates g ON g.gate_id = s.active_gate_id
             WHERE s.session_token_hash = :tok_hash AND s.user_id = %s',
            $this->db->castUuid(':uid')
        );

        $stmt = $this->db->pdo()->prepare($sql);
        $stmt->execute([
            ':tok_hash' => $tokenHash,
            ':uid'      => $userId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            $this->destroySession('SESSION_NOT_FOUND');
            return null;
        }

        if (!empty($row['revoked_at'])) {
            $this->destroySession('SESSION_REVOKED');
            return null;
        }

        if ((string) $row['account_status'] !== 'ACTIVE') {
            $this->destroySession('ACCOUNT_NOT_ACTIVE');
            return null;
        }

        if ((int) $row['session_version'] !== (int) $expectedVersion) {
            $this->destroySession('SESSION_VERSION_MISMATCH');
            return null;
        }

        $nowTs = time();
        if (strtotime((string) $row['expires_at']) <= $nowTs) {
            $this->destroySession('ABSOLUTE_TIMEOUT');
            return null;
        }

        $idleMinutes = $this->settings->getInt('auth.session_idle_minutes', (int) ($this->sessionConfig['idle_minutes'] ?? 30));
        $lastActTs = strtotime((string) $row['last_activity_at']);
        if (($nowTs - $lastActTs) > ($idleMinutes * 60)) {
            $this->destroySession('IDLE_TIMEOUT');
            return null;
        }

        $updSql = sprintf(
            'UPDATE user_sessions SET last_activity_at = :now_ts WHERE session_id = %s',
            $this->db->castUuid(':sid')
        );
        $this->db->pdo()->prepare($updSql)->execute([
            ':now_ts' => Security::utcNow(),
            ':sid'    => $row['session_id'],
        ]);

        return [
            'is_authenticated' => true,
            'session_id'       => (string) $row['session_id'],
            'user_id'          => (string) $row['user_id'],
            'email'            => (string) $row['email'],
            'login_identifier' => (string) $row['login_identifier'],
            'full_name'        => (string) $row['full_name'],
            'account_status'   => (string) $row['account_status'],
            'portal_scope'     => (string) ($_SESSION[self::KEY_PORTAL_SCOPE] ?? ''),
            'active_gate_id'   => $row['active_gate_id'] !== null ? (int) $row['active_gate_id'] : null,
            'active_gate_name' => $row['gate_name'] !== null ? (string) $row['gate_name'] : null,
        ];
    }

    public function setActiveGate(string $sessionId, int $gateId): void
    {
        $sql = sprintf(
            'UPDATE user_sessions SET active_gate_id = :gid WHERE session_id = %s AND revoked_at IS NULL',
            $this->db->castUuid(':sid')
        );
        $this->db->pdo()->prepare($sql)->execute([
            ':gid' => $gateId,
            ':sid' => $sessionId,
        ]);
    }

    public function destroySession(string $reason = 'USER_LOGOUT'): void
    {
        $rawToken = $_SESSION[self::KEY_DB_TOKEN] ?? null;
        if (is_string($rawToken) && $rawToken !== '') {
            $tokenHash = hash('sha256', $rawToken);
            $stmt = $this->db->pdo()->prepare(
                'UPDATE user_sessions
                 SET revoked_at = :rev_at, revocation_reason = :reason
                 WHERE session_token_hash = :tok_hash AND revoked_at IS NULL'
            );
            $stmt->execute([
                ':rev_at'   => Security::utcNow(),
                ':reason'   => $reason,
                ':tok_hash' => $tokenHash,
            ]);
        }

        $_SESSION = [];

        if (!$this->cliMode && session_status() === PHP_SESSION_ACTIVE) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                [
                    'expires'  => time() - 42000,
                    'path'     => $params['path'] ?? '/',
                    'domain'   => $params['domain'] ?? '',
                    'secure'   => (bool) ($params['secure'] ?? false),
                    'httponly' => true,
                    'samesite' => $params['samesite'] ?? 'Lax',
                ]
            );
            session_destroy();
        }
    }

    public function revokeAllUserSessions(string $userId, string $reason): void
    {
        $sqlSess = sprintf(
            'UPDATE user_sessions
             SET revoked_at = :rev_at, revocation_reason = :reason
             WHERE user_id = %s AND revoked_at IS NULL',
            $this->db->castUuid(':uid')
        );
        $this->db->pdo()->prepare($sqlSess)->execute([
            ':rev_at' => Security::utcNow(),
            ':reason' => $reason,
            ':uid'    => $userId,
        ]);

        $sqlUser = sprintf(
            'UPDATE users SET session_version = session_version + 1 WHERE user_id = %s',
            $this->db->castUuid(':uid')
        );
        $this->db->pdo()->prepare($sqlUser)->execute([':uid' => $userId]);
    }
}
