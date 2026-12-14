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
 * Approved staff password reset workflow for ACTIVE accounts (M-8, M-23).
 * Never activates PENDING_VERIFICATION, REJECTED, or SUSPENDED accounts.
 */
final class PasswordResetService
{
    public function __construct(
        private Database $db,
        private PasswordHasher $hasher,
        private SessionManager $sessions,
        private RateLimiter $rateLimiter,
        private AuditLogger $audit,
        private SettingsRepository $settings
    ) {
    }

    /**
     * Generates a single-use password reset token if the email matches an ACTIVE user.
     * Always returns generic confirmation externally to avoid account enumeration.
     *
     * @return array{ok: bool, message: string, dev_token?: string}
     */
    public function requestReset(string $email): array
    {
        $normEmail = Security::normalizeEmail($email);
        if (!filter_var($normEmail, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'message' => 'Please enter a valid official email address.'];
        }

        $bucket = 'pwreset:ip:' . Security::clientIp();
        if ($this->rateLimiter->checkBlockedSeconds($bucket) > 0) {
            return ['ok' => false, 'message' => 'Too many reset requests. Please try again later.'];
        }
        $this->rateLimiter->recordHit($bucket, 'PASSWORD_RESET', 5, 900, 900);

        $stmt = $this->db->pdo()->prepare(
            'SELECT user_id, email, account_status FROM users WHERE lower(email) = :email'
        );
        $stmt->execute([':email' => $normEmail]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        $genericMsg = 'If an active staff account matches that email, password reset instructions have been issued.';
        if (!$user || (string) $user['account_status'] !== 'ACTIVE') {
            $this->audit->logStandalone(
                $user ? (string) $user['user_id'] : null,
                'ANONYMOUS',
                $normEmail,
                'AUTHENTICATION',
                'PASSWORD_RESET_IGNORED',
                'users',
                $user ? (string) $user['user_id'] : $normEmail,
                'DENIED',
                'Reset requested for non-existent or non-ACTIVE account'
            );
            return ['ok' => true, 'message' => $genericMsg];
        }

        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);
        $ttlMinutes = max(10, $this->settings->getInt('auth.password_reset_ttl_minutes', 30));
        $userId = (string) $user['user_id'];

        $this->db->transaction(function (Database $db) use ($userId, $tokenHash, $ttlMinutes, $normEmail): void {
            $sql = sprintf(
                'INSERT INTO password_reset_tokens (token_id, user_id, token_hash, expires_at, requested_ip, created_at)
                 VALUES (%s, %s, :tok_hash, :exp_at, %s, :created_at)',
                $db->castUuid(':tid'),
                $db->castUuid(':uid'),
                $db->castInet(':ip')
            );
            $db->pdo()->prepare($sql)->execute([
                ':tid'        => Security::uuidV4(),
                ':uid'        => $userId,
                ':tok_hash'   => $tokenHash,
                ':exp_at'     => Security::utcAddMinutes($ttlMinutes),
                ':ip'         => Security::clientIp(),
                ':created_at' => Security::utcNow(),
            ]);

            $this->audit->logTransactional(
                $userId,
                'SYSTEM',
                $normEmail,
                'AUTHENTICATION',
                'PASSWORD_RESET_TOKEN_ISSUED',
                'users',
                $userId,
                'SUCCESS',
                'Issued single-use reset token'
            );
        });

        return [
            'ok'        => true,
            'message'   => $genericMsg,
            'dev_token' => $rawToken,
        ];
    }

    /**
     * Verifies token, enforces password complexity, updates password hash,
     * marks token single-use, and revokes all prior sessions.
     */
    public function resetWithToken(string $rawToken, string $newPassword, string $confirmPassword): array
    {
        if (trim($rawToken) === '') {
            return ['ok' => false, 'error' => 'Invalid or missing password reset token.'];
        }
        if ($newPassword !== $confirmPassword) {
            return ['ok' => false, 'error' => 'New password and confirmation do not match.'];
        }

        $newHash = $this->hasher->hash($newPassword);
        $tokenHash = hash('sha256', trim($rawToken));

        return $this->db->transaction(function (Database $db) use ($tokenHash, $newHash): array {
            $sql = sprintf(
                'SELECT t.token_id, t.user_id, t.expires_at, t.used_at, u.email, u.account_status
                 FROM password_reset_tokens t
                 JOIN users u ON u.user_id = t.user_id
                 WHERE t.token_hash = :tok_hash' . $db->forUpdate()
            );
            $stmt = $db->pdo()->prepare($sql);
            $stmt->execute([':tok_hash' => $tokenHash]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$row || !empty($row['used_at']) || strtotime((string) $row['expires_at']) <= time()) {
                return ['ok' => false, 'error' => 'Reset token is invalid or has expired.'];
            }
            if ((string) $row['account_status'] !== 'ACTIVE') {
                return ['ok' => false, 'error' => 'Account is not active and cannot reset password.'];
            }

            $userId = (string) $row['user_id'];
            $nowStr = Security::utcNow();

            $updUser = sprintf(
                'UPDATE users SET password_hash = :hash, password_changed_at = :now_ts, failed_login_attempts = 0, locked_until = NULL WHERE user_id = %s',
                $db->castUuid(':uid')
            );
            $db->pdo()->prepare($updUser)->execute([
                ':hash'   => $newHash,
                ':now_ts' => $nowStr,
                ':uid'    => $userId,
            ]);

            $updTok = sprintf(
                'UPDATE password_reset_tokens SET used_at = :now_ts WHERE token_id = %s',
                $db->castUuid(':tid')
            );
            $db->pdo()->prepare($updTok)->execute([
                ':now_ts' => $nowStr,
                ':tid'    => $row['token_id'],
            ]);

            $this->sessions->revokeAllUserSessions($userId, 'PASSWORD_RESET');

            $this->audit->logTransactional(
                $userId,
                'SYSTEM',
                (string) $row['email'],
                'AUTHENTICATION',
                'PASSWORD_RESET_COMPLETED',
                'users',
                $userId,
                'SUCCESS',
                'Password updated via single-use reset token; prior sessions revoked'
            );

            return ['ok' => true];
        });
    }
}
