<?php
declare(strict_types=1);

namespace Cvms\Auth;

use Cvms\Core\AuditLogger;
use Cvms\Core\Database;
use Cvms\Core\PasswordHasher;
use Cvms\Core\RateLimiter;
use Cvms\Core\Security;
use Cvms\Core\SettingsRepository;
use PDO;

/**
 * Portal-aware authentication service enforcing account status, lockouts,
 * Argon2id verification, and audit logging (M-8, M-18, M-19, M-23).
 */
final class AuthService
{
    public const PORTAL_ADMIN    = 'ADMIN_PORTAL';
    public const PORTAL_POLICE   = 'POLICE_PORTAL';
    public const PORTAL_EMPLOYEE = 'EMPLOYEE_PORTAL';

    public function __construct(
        private Database $db,
        private PasswordHasher $hasher,
        private SessionManager $sessions,
        private RbacService $rbac,
        private RateLimiter $rateLimiter,
        private AuditLogger $audit,
        private SettingsRepository $settings
    ) {
    }

    /**
     * Authenticates a staff user for a specific portal scope.
     *
     * @return array{ok: bool, error?: string, status_code?: int, user?: array}
     */
    public function login(string $portalScope, string $identifier, string $password): array
    {
        $cleanId = trim($identifier);
        if ($cleanId === '' || $password === '') {
            return ['ok' => false, 'error' => 'Login identifier and password are required.', 'status_code' => 400];
        }

        $ipBucket = 'login:ip:' . Security::clientIp();
        $blockedSec = $this->rateLimiter->checkBlockedSeconds($ipBucket);
        if ($blockedSec > 0) {
            $this->audit->logStandalone(
                null,
                'ANONYMOUS',
                $cleanId,
                'SECURITY_EVENT',
                'LOGIN_RATE_LIMITED',
                'users',
                $cleanId,
                'DENIED',
                'IP login rate limit active'
            );
            return [
                'ok'          => false,
                'error'       => 'Too many failed login attempts. Please wait before trying again.',
                'status_code' => 429,
            ];
        }

        $emailNorm = Security::normalizeEmail($cleanId);
        $codeNorm = Security::normalizeIdentifier($cleanId);

        $stmt = $this->db->pdo()->prepare(
            'SELECT user_id, email, login_identifier, password_hash, full_name,
                    account_status, failed_login_attempts, locked_until, session_version
             FROM users
             WHERE lower(email) = :email_norm OR upper(login_identifier) = :code_norm'
        );
        $stmt->execute([
            ':email_norm' => $emailNorm,
            ':code_norm'  => $codeNorm,
        ]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            $this->hasher->verifyDummy($password);
            $this->recordIpFailure($ipBucket);
            $this->audit->logStandalone(
                null,
                'ANONYMOUS',
                $cleanId,
                'AUTHENTICATION',
                'LOGIN_FAILED',
                'users',
                $cleanId,
                'FAILURE',
                'Unknown login identifier'
            );
            return ['ok' => false, 'error' => 'Invalid credentials.', 'status_code' => 401];
        }

        $userId = (string) $user['user_id'];

        if (!empty($user['locked_until']) && strtotime((string) $user['locked_until']) > time()) {
            $this->audit->logStandalone(
                $userId,
                'UNKNOWN',
                (string) $user['email'],
                'AUTHENTICATION',
                'LOGIN_BLOCKED_LOCKED',
                'users',
                $userId,
                'DENIED',
                'Account temporarily locked due to failed logins'
            );
            return [
                'ok'          => false,
                'error'       => 'Account is temporarily locked due to repeated failed attempts. Please try later.',
                'status_code' => 423,
            ];
        }

        if (!$this->hasher->verify($password, (string) $user['password_hash'])) {
            $this->handleInvalidPassword($user, $ipBucket);
            return ['ok' => false, 'error' => 'Invalid credentials.', 'status_code' => 401];
        }

        $roles = $this->rbac->getUserRoles($userId);
        $allowedRoles = $this->portalAllowedRoles($portalScope);
        $roleAllowed = false;
        foreach ($roles as $r) {
            if (in_array($r, $allowedRoles, true)) {
                $roleAllowed = true;
                break;
            }
        }

        if (!$roleAllowed) {
            $this->recordIpFailure($ipBucket);
            $this->audit->logStandalone(
                $userId,
                $roles[0] ?? 'UNKNOWN',
                (string) $user['email'],
                'SECURITY_EVENT',
                'PORTAL_ROLE_MISMATCH',
                'users',
                $userId,
                'DENIED',
                'Attempted login on unauthorized portal: ' . $portalScope
            );
            return ['ok' => false, 'error' => 'Invalid credentials for this portal.', 'status_code' => 403];
        }

        $status = (string) $user['account_status'];
        if ($status !== 'ACTIVE') {
            $msg = match ($status) {
                'PENDING_VERIFICATION' => 'Your account is pending Administrator verification and cannot log in yet.',
                'REJECTED'             => 'Your registration request was rejected and cannot be activated.',
                'SUSPENDED', 'DEACTIVATED' => 'Your account is suspended or deactivated. Contact an Administrator.',
                default                => 'Account is not active.',
            };
            $this->audit->logStandalone(
                $userId,
                $roles[0] ?? 'UNKNOWN',
                (string) $user['email'],
                'AUTHENTICATION',
                'LOGIN_DENIED_STATUS_' . $status,
                'users',
                $userId,
                'DENIED',
                'Blocked login for account_status=' . $status
            );
            return ['ok' => false, 'error' => $msg, 'status_code' => 403];
        }

        $newHash = $this->hasher->needsRehash((string) $user['password_hash'])
            ? $this->hasher->hash($password)
            : null;

        $this->db->transaction(function (Database $db) use ($userId, $newHash, $roles, $user, $portalScope): void {
            $sql = sprintf(
                'UPDATE users
                 SET failed_login_attempts = 0,
                     locked_until = NULL,
                     last_login_at = :now_ts,
                     password_hash = COALESCE(:new_hash, password_hash)
                 WHERE user_id = %s',
                $db->castUuid(':uid')
            );
            $db->pdo()->prepare($sql)->execute([
                ':now_ts'   => Security::utcNow(),
                ':new_hash' => $newHash,
                ':uid'      => $userId,
            ]);

            $this->audit->logTransactional(
                $userId,
                $roles[0] ?? 'UNKNOWN',
                (string) $user['email'],
                'AUTHENTICATION',
                'LOGIN_SUCCESS',
                'users',
                $userId,
                'SUCCESS',
                'Authenticated via ' . $portalScope
            );
        });

        $this->rateLimiter->reset($ipBucket);

        $defaultGateId = $this->resolveDefaultPoliceGate($userId, $roles);
        $this->sessions->createAuthenticatedSession(
            $userId,
            (int) $user['session_version'],
            $portalScope,
            $defaultGateId
        );

        $ctx = $this->sessions->getAuthenticatedUserContext();
        return [
            'ok'   => true,
            'user' => $ctx !== null ? $this->rbac->enrichAuthenticatedContext($ctx) : null,
        ];
    }

    public function logout(): void
    {
        $ctx = $this->sessions->getAuthenticatedUserContext();
        if ($ctx !== null) {
            $roles = $this->rbac->getUserRoles((string) $ctx['user_id']);
            $this->audit->logStandalone(
                (string) $ctx['user_id'],
                $roles[0] ?? 'UNKNOWN',
                (string) $ctx['email'],
                'AUTHENTICATION',
                'LOGOUT_SUCCESS',
                'user_sessions',
                (string) $ctx['session_id'],
                'SUCCESS',
                'User logged out cleanly'
            );
        }
        $this->sessions->destroySession('USER_LOGOUT');
    }

    private function handleInvalidPassword(array $user, string $ipBucket): void
    {
        $maxAttempts = max(3, $this->settings->getInt('auth.max_failed_logins', 5));
        $lockMinutes = max(5, $this->settings->getInt('auth.lockout_minutes', 15));
        $newAttempts = (int) $user['failed_login_attempts'] + 1;
        $lockedUntil = $newAttempts >= $maxAttempts ? Security::utcAddMinutes($lockMinutes) : null;
        $userId = (string) $user['user_id'];

        $sql = sprintf(
            'UPDATE users SET failed_login_attempts = :att, locked_until = :locked WHERE user_id = %s',
            $this->db->castUuid(':uid')
        );
        $this->db->pdo()->prepare($sql)->execute([
            ':att'    => $newAttempts,
            ':locked' => $lockedUntil,
            ':uid'    => $userId,
        ]);

        $this->recordIpFailure($ipBucket);
        $this->audit->logStandalone(
            $userId,
            'UNKNOWN',
            (string) $user['email'],
            'AUTHENTICATION',
            $lockedUntil !== null ? 'ACCOUNT_LOCKED' : 'LOGIN_FAILED',
            'users',
            $userId,
            'FAILURE',
            'Invalid password attempt #' . $newAttempts
        );
    }

    private function recordIpFailure(string $ipBucket): void
    {
        $this->rateLimiter->recordHit($ipBucket, 'LOGIN', 20, 900, 900);
    }

    private function portalAllowedRoles(string $portalScope): array
    {
        return match ($portalScope) {
            self::PORTAL_ADMIN    => [RbacService::ROLE_SUPER_ADMIN, RbacService::ROLE_ADMIN],
            self::PORTAL_POLICE   => [RbacService::ROLE_POLICE],
            self::PORTAL_EMPLOYEE => [RbacService::ROLE_EMPLOYEE],
            default               => [],
        };
    }

    private function resolveDefaultPoliceGate(string $userId, array $roles): ?int
    {
        if (!in_array(RbacService::ROLE_POLICE, $roles, true)) {
            return null;
        }
        $sql = sprintf(
            'SELECT assigned_gate_id FROM police_profiles WHERE user_id = %s',
            $this->db->castUuid(':uid')
        );
        $stmt = $this->db->pdo()->prepare($sql);
        $stmt->execute([':uid' => $userId]);
        $gateId = $stmt->fetchColumn();
        return ($gateId !== false && $gateId !== null) ? (int) $gateId : null;
    }
}
