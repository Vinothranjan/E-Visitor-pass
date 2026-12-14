<?php
declare(strict_types=1);

namespace Cvms\Staff;

use Cvms\Auth\RbacService;
use Cvms\Core\AuditLogger;
use Cvms\Core\Database;
use Cvms\Core\DocumentVault;
use Cvms\Core\PasswordHasher;
use Cvms\Core\Security;
use InvalidArgumentException;
use PDO;

/**
 * Police officer registration workflow (M-8).
 * Never auto-activates: creates account in PENDING_VERIFICATION for Admin review (M-19).
 */
final class PoliceRegistrationService
{
    public function __construct(
        private Database $db,
        private PasswordHasher $hasher,
        private DocumentVault $vault,
        private AuditLogger $audit
    ) {
    }

    /**
     * @return array{user_id: string, police_profile_id: string, status: string}
     */
    public function register(array $input, ?array $serviceDocFile = null, bool $isUploadedPhpFile = true): array
    {
        $fullName = trim((string) ($input['full_name'] ?? ''));
        $badgeNo  = Security::normalizeIdentifier((string) ($input['service_badge_number'] ?? ''));
        $rank     = trim((string) ($input['rank_title'] ?? ''));
        $unit     = trim((string) ($input['station_or_unit'] ?? ''));
        $email    = Security::normalizeEmail((string) ($input['email'] ?? ''));
        $mobile   = trim((string) ($input['mobile_number'] ?? ''));
        $pass     = (string) ($input['password'] ?? '');
        $confirm  = (string) ($input['confirm_password'] ?? '');

        if ($fullName === '' || $badgeNo === '' || $rank === '' || $unit === '' || $mobile === '') {
            throw new InvalidArgumentException('All required police officer fields must be completed.');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Please provide a valid official email address.');
        }
        if (!preg_match('/^[0-9+\-\s]{7,20}$/', $mobile)) {
            throw new InvalidArgumentException('Please provide a valid mobile number.');
        }
        if ($pass !== $confirm) {
            throw new InvalidArgumentException('Password and confirmation password do not match.');
        }

        $passwordHash = $this->hasher->hash($pass);

        $this->assertUniqueCredentials($email, $badgeNo);

        return $this->db->transaction(function (Database $db) use (
            $fullName,
            $badgeNo,
            $rank,
            $unit,
            $email,
            $mobile,
            $passwordHash,
            $serviceDocFile,
            $isUploadedPhpFile
        ): array {
            $userId = Security::uuidV4();
            $profileId = Security::uuidV4();
            $now = Security::utcNow();

            $userSql = sprintf(
                'INSERT INTO users (
                    user_id, email, login_identifier, password_hash, full_name, mobile_number,
                    account_status, created_at, updated_at
                ) VALUES (%s, :email, :login_id, :pwhash, :fname, :mob, \'PENDING_VERIFICATION\', :cat, :uat)',
                $db->castUuid(':uid')
            );
            $db->pdo()->prepare($userSql)->execute([
                ':uid'      => $userId,
                ':email'    => $email,
                ':login_id' => $badgeNo,
                ':pwhash'   => $passwordHash,
                ':fname'    => $fullName,
                ':mob'      => $mobile,
                ':cat'      => $now,
                ':uat'      => $now,
            ]);

            $roleId = $this->resolveRoleId(RbacService::ROLE_POLICE);
            $roleSql = sprintf(
                'INSERT INTO user_roles (user_id, role_id, is_primary, assigned_at) VALUES (%s, :rid, TRUE, :at)',
                $db->castUuid(':uid')
            );
            $db->pdo()->prepare($roleSql)->execute([
                ':uid' => $userId,
                ':rid' => $roleId,
                ':at'  => $now,
            ]);

            $serviceDocId = null;
            if ($serviceDocFile !== null && ($serviceDocFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $serviceDocId = $this->vault->storeUploadedStaffDocument(
                    $serviceDocFile,
                    'POLICE_SERVICE_ID',
                    $userId,
                    $isUploadedPhpFile
                );
            }

            $profSql = sprintf(
                'INSERT INTO police_profiles (
                    police_profile_id, user_id, service_badge_number, rank_title, station_or_unit,
                    service_doc_id, verification_status, created_at, updated_at
                ) VALUES (%s, %s, :badge, :rank, :unit, %s, \'PENDING_VERIFICATION\', :cat, :uat)',
                $db->castUuid(':pid'),
                $db->castUuid(':uid'),
                $db->castUuid(':sdoc')
            );
            $db->pdo()->prepare($profSql)->execute([
                ':pid'   => $profileId,
                ':uid'   => $userId,
                ':badge' => $badgeNo,
                ':rank'  => $rank,
                ':unit'  => $unit,
                ':sdoc'  => $serviceDocId,
                ':cat'   => $now,
                ':uat'   => $now,
            ]);

            $verSql = sprintf(
                'INSERT INTO account_verifications (
                    verification_id, target_user_id, account_type, decision_status, decision_reason, decided_at
                ) VALUES (%s, %s, \'POLICE\', \'SUBMITTED\', :reason, :dat)',
                $db->castUuid(':vid'),
                $db->castUuid(':uid')
            );
            $db->pdo()->prepare($verSql)->execute([
                ':vid'    => Security::uuidV4(),
                ':uid'    => $userId,
                ':reason' => 'Police self-registration submitted for Admin verification',
                ':dat'    => $now,
            ]);

            $this->audit->logTransactional(
                $userId,
                RbacService::ROLE_POLICE,
                $email,
                'ACCOUNT_GOVERNANCE',
                'POLICE_REGISTRATION_SUBMITTED',
                'police_profiles',
                $profileId,
                'SUCCESS',
                'Awaiting Admin verification (M-19)',
                null,
                ['badge_number' => $badgeNo, 'account_status' => 'PENDING_VERIFICATION']
            );

            return [
                'user_id'           => $userId,
                'police_profile_id' => $profileId,
                'status'            => 'PENDING_VERIFICATION',
            ];
        });
    }

    private function assertUniqueCredentials(string $email, string $badgeNo): void
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT 1 FROM users WHERE lower(email) = :email OR upper(login_identifier) = :badge'
        );
        $stmt->execute([':email' => $email, ':badge' => $badgeNo]);
        if ($stmt->fetchColumn() !== false) {
            throw new InvalidArgumentException('An account with this email or Service Badge Number already exists.');
        }
    }

    private function resolveRoleId(string $roleCode): int
    {
        $stmt = $this->db->pdo()->prepare('SELECT role_id FROM roles WHERE role_code = :code');
        $stmt->execute([':code' => $roleCode]);
        $id = $stmt->fetchColumn();
        if ($id === false) {
            throw new \RuntimeException('Role configuration missing: ' . $roleCode);
        }
        return (int) $id;
    }
}
