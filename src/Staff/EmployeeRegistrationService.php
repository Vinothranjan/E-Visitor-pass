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

/**
 * Court employee registration workflow (M-18).
 * Enforces compulsory upload of original organizational authorization document
 * and initializes account in PENDING_VERIFICATION for manual Admin review.
 */
final class EmployeeRegistrationService
{
    public function __construct(
        private Database $db,
        private PasswordHasher $hasher,
        private DocumentVault $vault,
        private AuditLogger $audit
    ) {
    }

    /**
     * @return array{user_id: string, employee_profile_id: string, auth_document_id: string, status: string}
     */
    public function register(array $input, ?array $authDocFile, bool $isUploadedPhpFile = true): array
    {
        $fullName    = trim((string) ($input['full_name'] ?? ''));
        $empCode     = Security::normalizeIdentifier((string) ($input['employee_code'] ?? ''));
        $designation = trim((string) ($input['designation'] ?? ''));
        $department  = trim((string) ($input['department_unit'] ?? ''));
        $email       = Security::normalizeEmail((string) ($input['email'] ?? ''));
        $mobile      = trim((string) ($input['mobile_number'] ?? ''));
        $authDocRef  = trim((string) ($input['auth_doc_ref_number'] ?? ''));
        $pass        = (string) ($input['password'] ?? '');
        $confirm     = (string) ($input['confirm_password'] ?? '');

        if ($fullName === '' || $empCode === '' || $designation === '' || $department === '' || $mobile === '' || $authDocRef === '') {
            throw new InvalidArgumentException('All required employee and authorization reference fields must be filled.');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Please enter a valid official email address.');
        }
        if (!preg_match('/^[0-9+\-\s]{7,20}$/', $mobile)) {
            throw new InvalidArgumentException('Please provide a valid mobile number.');
        }
        if ($pass !== $confirm) {
            throw new InvalidArgumentException('Password and confirmation password do not match.');
        }
        if ($authDocFile === null || (int) ($authDocFile['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            throw new InvalidArgumentException('The original organizational authorization document upload is compulsory.');
        }

        $passwordHash = $this->hasher->hash($pass);
        $this->assertUniqueCredentials($email, $empCode);

        return $this->db->transaction(function (Database $db) use (
            $fullName,
            $empCode,
            $designation,
            $department,
            $email,
            $mobile,
            $authDocRef,
            $passwordHash,
            $authDocFile,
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
                ':login_id' => $empCode,
                ':pwhash'   => $passwordHash,
                ':fname'    => $fullName,
                ':mob'      => $mobile,
                ':cat'      => $now,
                ':uat'      => $now,
            ]);

            $roleId = $this->resolveRoleId(RbacService::ROLE_EMPLOYEE);
            $roleSql = sprintf(
                'INSERT INTO user_roles (user_id, role_id, is_primary, assigned_at) VALUES (%s, :rid, TRUE, :at)',
                $db->castUuid(':uid')
            );
            $db->pdo()->prepare($roleSql)->execute([
                ':uid' => $userId,
                ':rid' => $roleId,
                ':at'  => $now,
            ]);

            $authDocumentId = $this->vault->storeUploadedStaffDocument(
                $authDocFile,
                'ORG_AUTHORIZATION_DOC',
                $userId,
                $isUploadedPhpFile
            );

            $profSql = sprintf(
                'INSERT INTO employee_profiles (
                    employee_profile_id, user_id, employee_code, designation, department_unit,
                    auth_doc_ref_number, auth_document_id, original_doc_verified, verification_status,
                    created_at, updated_at
                ) VALUES (%s, %s, :ecode, :desig, :dept, :docref, %s, FALSE, \'PENDING_VERIFICATION\', :cat, :uat)',
                $db->castUuid(':pid'),
                $db->castUuid(':uid'),
                $db->castUuid(':adoc')
            );
            $db->pdo()->prepare($profSql)->execute([
                ':pid'    => $profileId,
                ':uid'    => $userId,
                ':ecode'  => $empCode,
                ':desig'  => $designation,
                ':dept'   => $department,
                ':docref' => $authDocRef,
                ':adoc'   => $authDocumentId,
                ':cat'    => $now,
                ':uat'    => $now,
            ]);

            $verSql = sprintf(
                'INSERT INTO account_verifications (
                    verification_id, target_user_id, account_type, decision_status, original_doc_verified, decision_reason, decided_at
                ) VALUES (%s, %s, \'EMPLOYEE\', \'SUBMITTED\', FALSE, :reason, :dat)',
                $db->castUuid(':vid'),
                $db->castUuid(':uid')
            );
            $db->pdo()->prepare($verSql)->execute([
                ':vid'    => Security::uuidV4(),
                ':uid'    => $userId,
                ':reason' => 'Employee registration submitted with authorization doc ref ' . $authDocRef,
                ':dat'    => $now,
            ]);

            $this->audit->logTransactional(
                $userId,
                RbacService::ROLE_EMPLOYEE,
                $email,
                'ACCOUNT_GOVERNANCE',
                'EMPLOYEE_REGISTRATION_SUBMITTED',
                'employee_profiles',
                $profileId,
                'SUCCESS',
                'Awaiting manual Admin document review (M-18)',
                null,
                ['employee_code' => $empCode, 'auth_document_id' => $authDocumentId, 'account_status' => 'PENDING_VERIFICATION']
            );

            return [
                'user_id'             => $userId,
                'employee_profile_id' => $profileId,
                'auth_document_id'    => $authDocumentId,
                'status'              => 'PENDING_VERIFICATION',
            ];
        });
    }

    private function assertUniqueCredentials(string $email, string $empCode): void
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT 1 FROM users WHERE lower(email) = :email OR upper(login_identifier) = :code'
        );
        $stmt->execute([':email' => $email, ':code' => $empCode]);
        if ($stmt->fetchColumn() !== false) {
            throw new InvalidArgumentException('An account with this email or Employee Code already exists.');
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
