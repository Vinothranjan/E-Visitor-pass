<?php
declare(strict_types=1);

/**
 * Phase 4 Automated Authentication, RBAC & Approval Workflow Test Suite.
 * Tests all 5 roles independently: SUPER_ADMIN, ADMIN, POLICE, EMPLOYEE, PUBLIC_VISITOR.
 *
 * Execution:
 *   C:\xampp\php\php.exe tests/Phase4AuthRoleTest.php
 */

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'bootstrap.php';

use Cvms\Auth\AuthException;
use Cvms\Auth\AuthService;
use Cvms\Auth\RbacService;
use Cvms\Core\Csrf;
use Cvms\Core\Database;
use Cvms\Core\Security;

final class Phase4TestRunner
{
    private int $passed = 0;
    private int $failed = 0;
    private array $results = [];
    private array $tempFiles = [];

    public function assertTrue(bool $cond, string $name, string $detail = ''): void
    {
        if ($cond) {
            $this->passed++;
            $this->results[] = "[PASS] {$name}" . ($detail !== '' ? " — {$detail}" : '');
        } else {
            $this->failed++;
            $this->results[] = "[FAIL] {$name}" . ($detail !== '' ? " — {$detail}" : '');
        }
    }

    public function assertEquals(mixed $expected, mixed $actual, string $name): void
    {
        $ok = $expected === $actual;
        $detail = $ok ? '' : ('expected=' . var_export($expected, true) . ' actual=' . var_export($actual, true));
        $this->assertTrue($ok, $name, $detail);
    }

    public function expectException(callable $fn, string $exceptionClass, string $name, ?int $expectedCode = null): void
    {
        try {
            $fn();
            $this->assertTrue(false, $name, "Expected {$exceptionClass} was not thrown");
        } catch (Throwable $e) {
            $classOk = is_a($e, $exceptionClass);
            $codeOk = $expectedCode === null || $e->getCode() === $expectedCode;
            $this->assertTrue(
                $classOk && $codeOk,
                $name,
                $classOk && $codeOk ? $e->getMessage() : ('Caught ' . get_class($e) . ' (' . $e->getCode() . '): ' . $e->getMessage())
            );
        }
    }

    public function createTempValidPng(): string
    {
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cvms_test_' . bin2hex(random_bytes(6)) . '.png';
        // Minimal valid 1x1 PNG
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        file_put_contents($path, $png);
        $this->tempFiles[] = $path;
        return $path;
    }

    public function createTempSpoofedExe(): string
    {
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cvms_bad_' . bin2hex(random_bytes(6)) . '.jpg';
        file_put_contents($path, "MZ\x90\x00This is not a real JPG image");
        $this->tempFiles[] = $path;
        return $path;
    }

    public function cleanup(): void
    {
        foreach ($this->tempFiles as $f) {
            if (is_file($f)) {
                @unlink($f);
            }
        }
    }

    public function summary(string $driverUsed): int
    {
        echo "=== CVMS Phase 4 Authentication & RBAC Role Test Results ===\n";
        echo "Driver: {$driverUsed}\n";
        foreach ($this->results as $line) {
            echo $line . "\n";
        }
        echo "------------------------------------------------------------\n";
        echo "Passed: {$this->passed} | Failed: {$this->failed}\n";
        return $this->failed === 0 ? 0 : 1;
    }
}

function buildTestDatabase(): array
{
    $driverEnv = getenv('CVMS_TEST_DRIVER') ?: 'auto';
    if ($driverEnv === 'pgsql') {
        $config = require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'app.php';
        return [Database::connect($config['db']), 'PostgreSQL (pdo_pgsql)'];
    }

    // Isolated in-memory SQLite mirror of Phase 3/4 Auth/RBAC/Staff/Document/Audit schema
    $pdo = new PDO('sqlite::memory:', null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');

    $pdo->exec("
        CREATE TABLE roles (
            role_id INTEGER PRIMARY KEY AUTOINCREMENT,
            role_code TEXT NOT NULL UNIQUE,
            role_name TEXT NOT NULL,
            description TEXT,
            is_system_locked INTEGER NOT NULL DEFAULT 0,
            is_active INTEGER NOT NULL DEFAULT 1,
            created_at TEXT DEFAULT CURRENT_TIMESTAMP
        );
        CREATE TABLE permissions (
            permission_id INTEGER PRIMARY KEY AUTOINCREMENT,
            permission_code TEXT NOT NULL UNIQUE,
            module_code TEXT NOT NULL,
            description TEXT NOT NULL,
            created_at TEXT DEFAULT CURRENT_TIMESTAMP
        );
        CREATE TABLE role_permissions (
            role_id INTEGER NOT NULL REFERENCES roles(role_id) ON DELETE CASCADE,
            permission_id INTEGER NOT NULL REFERENCES permissions(permission_id) ON DELETE CASCADE,
            granted_at TEXT DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (role_id, permission_id)
        );
        CREATE TABLE users (
            user_id TEXT PRIMARY KEY,
            email TEXT NOT NULL UNIQUE,
            login_identifier TEXT NOT NULL UNIQUE,
            password_hash TEXT NOT NULL,
            full_name TEXT NOT NULL,
            mobile_number TEXT,
            account_status TEXT NOT NULL DEFAULT 'PENDING_VERIFICATION',
            failed_login_attempts INTEGER NOT NULL DEFAULT 0,
            locked_until TEXT,
            session_version INTEGER NOT NULL DEFAULT 1,
            password_changed_at TEXT,
            last_login_at TEXT,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        );
        CREATE TABLE user_roles (
            user_id TEXT NOT NULL REFERENCES users(user_id) ON DELETE CASCADE,
            role_id INTEGER NOT NULL REFERENCES roles(role_id) ON DELETE RESTRICT,
            is_primary INTEGER NOT NULL DEFAULT 1,
            assigned_by_user_id TEXT REFERENCES users(user_id),
            assigned_at TEXT NOT NULL,
            PRIMARY KEY (user_id, role_id)
        );
        CREATE TABLE campus_gates (
            gate_id INTEGER PRIMARY KEY AUTOINCREMENT,
            gate_code TEXT NOT NULL UNIQUE,
            gate_name TEXT NOT NULL,
            location_description TEXT,
            is_active INTEGER NOT NULL DEFAULT 1
        );
        CREATE TABLE user_sessions (
            session_id TEXT PRIMARY KEY,
            session_token_hash TEXT NOT NULL UNIQUE,
            user_id TEXT NOT NULL REFERENCES users(user_id) ON DELETE CASCADE,
            active_gate_id INTEGER REFERENCES campus_gates(gate_id),
            ip_address TEXT,
            user_agent_hash TEXT,
            created_at TEXT NOT NULL,
            last_activity_at TEXT NOT NULL,
            expires_at TEXT NOT NULL,
            revoked_at TEXT,
            revocation_reason TEXT
        );
        CREATE TABLE account_verifications (
            verification_id TEXT PRIMARY KEY,
            target_user_id TEXT NOT NULL REFERENCES users(user_id) ON DELETE CASCADE,
            account_type TEXT NOT NULL,
            decision_status TEXT NOT NULL,
            reviewed_by_admin_id TEXT REFERENCES users(user_id),
            original_doc_verified INTEGER NOT NULL DEFAULT 0,
            decision_reason TEXT,
            internal_notes TEXT,
            decided_at TEXT NOT NULL
        );
        CREATE TABLE document_types (
            doc_type_id INTEGER PRIMARY KEY AUTOINCREMENT,
            doc_type_code TEXT NOT NULL UNIQUE,
            display_name TEXT NOT NULL,
            doc_scope TEXT NOT NULL,
            supports_ocr INTEGER NOT NULL DEFAULT 0,
            aadhaar_masking_required INTEGER NOT NULL DEFAULT 0,
            is_active INTEGER NOT NULL DEFAULT 1
        );
        CREATE TABLE documents (
            document_id TEXT PRIMARY KEY,
            application_id TEXT,
            person_id TEXT,
            uploaded_by_user_id TEXT REFERENCES users(user_id),
            doc_type_id INTEGER NOT NULL REFERENCES document_types(doc_type_id),
            original_filename_sanitized TEXT NOT NULL,
            storage_relative_path TEXT NOT NULL UNIQUE,
            mime_type TEXT NOT NULL,
            file_size_bytes INTEGER NOT NULL,
            sha256_checksum TEXT NOT NULL,
            verification_status TEXT NOT NULL DEFAULT 'PENDING',
            verified_by_admin_id TEXT REFERENCES users(user_id),
            verified_at TEXT,
            verification_notes TEXT,
            is_purged INTEGER NOT NULL DEFAULT 0,
            purged_at TEXT,
            uploaded_at TEXT NOT NULL
        );
        CREATE TABLE police_profiles (
            police_profile_id TEXT PRIMARY KEY,
            user_id TEXT NOT NULL UNIQUE REFERENCES users(user_id) ON DELETE CASCADE,
            service_badge_number TEXT NOT NULL UNIQUE,
            rank_title TEXT NOT NULL,
            station_or_unit TEXT NOT NULL,
            assigned_gate_id INTEGER REFERENCES campus_gates(gate_id),
            service_doc_id TEXT REFERENCES documents(document_id),
            verification_status TEXT NOT NULL DEFAULT 'PENDING_VERIFICATION',
            verified_by_admin_id TEXT REFERENCES users(user_id),
            verified_at TEXT,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        );
        CREATE TABLE employee_profiles (
            employee_profile_id TEXT PRIMARY KEY,
            user_id TEXT NOT NULL UNIQUE REFERENCES users(user_id) ON DELETE CASCADE,
            employee_code TEXT NOT NULL UNIQUE,
            designation TEXT NOT NULL,
            department_unit TEXT NOT NULL,
            auth_doc_ref_number TEXT NOT NULL,
            auth_document_id TEXT NOT NULL REFERENCES documents(document_id),
            original_doc_verified INTEGER NOT NULL DEFAULT 0,
            verification_status TEXT NOT NULL DEFAULT 'PENDING_VERIFICATION',
            verified_by_admin_id TEXT REFERENCES users(user_id),
            verified_at TEXT,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        );
        CREATE TABLE document_access_logs (
            access_id TEXT PRIMARY KEY,
            document_id TEXT NOT NULL REFERENCES documents(document_id),
            accessed_by_user_id TEXT NOT NULL REFERENCES users(user_id),
            access_action TEXT NOT NULL,
            ip_address TEXT,
            accessed_at TEXT NOT NULL
        );
        CREATE TABLE system_settings (
            setting_key TEXT PRIMARY KEY,
            setting_group TEXT NOT NULL,
            setting_value TEXT NOT NULL,
            value_type TEXT NOT NULL,
            is_public_safe INTEGER NOT NULL DEFAULT 0,
            is_sensitive INTEGER NOT NULL DEFAULT 0,
            is_locked_finalized INTEGER NOT NULL DEFAULT 0,
            description TEXT NOT NULL
        );
        CREATE TABLE audit_logs (
            audit_id INTEGER PRIMARY KEY AUTOINCREMENT,
            event_uuid TEXT NOT NULL UNIQUE,
            occurred_at TEXT NOT NULL,
            actor_user_id TEXT REFERENCES users(user_id),
            actor_role_code TEXT NOT NULL,
            actor_identifier_snapshot TEXT,
            event_category TEXT NOT NULL,
            action_type TEXT NOT NULL,
            target_entity_type TEXT NOT NULL,
            target_entity_id TEXT NOT NULL,
            outcome TEXT NOT NULL,
            reason TEXT,
            old_state_jsonb TEXT,
            new_state_jsonb TEXT,
            ip_address TEXT,
            user_agent_summary TEXT,
            request_id TEXT
        );
        CREATE TRIGGER trg_audit_no_update BEFORE UPDATE ON audit_logs BEGIN
            SELECT RAISE(ABORT, 'audit_logs is append-only');
        END;
        CREATE TRIGGER trg_audit_no_delete BEFORE DELETE ON audit_logs BEGIN
            SELECT RAISE(ABORT, 'audit_logs is append-only');
        END;
        CREATE TABLE security_rate_limits (
            bucket_key TEXT PRIMARY KEY,
            scope_type TEXT NOT NULL,
            hit_count INTEGER NOT NULL DEFAULT 1,
            window_started_at TEXT NOT NULL,
            window_expires_at TEXT NOT NULL,
            blocked_until TEXT
        );
        CREATE TABLE password_reset_tokens (
            token_id TEXT PRIMARY KEY,
            user_id TEXT NOT NULL REFERENCES users(user_id) ON DELETE CASCADE,
            token_hash TEXT NOT NULL UNIQUE,
            expires_at TEXT NOT NULL,
            used_at TEXT,
            requested_ip TEXT,
            created_at TEXT NOT NULL
        );
    ");

    $pdo->exec("
        INSERT INTO roles (role_code, role_name, is_system_locked) VALUES
            ('SUPER_ADMIN', 'Super Administrator', 1),
            ('ADMIN', 'Court System Administrator', 1),
            ('POLICE', 'Gate Security Police Officer', 1),
            ('EMPLOYEE', 'Court Employee', 1),
            ('PUBLIC_VISITOR', 'Public Visitor', 1);
        INSERT INTO permissions (permission_code, module_code, description) VALUES
            ('public.portal.access',   'M-1',  'Public portal'),
            ('employee.portal.access', 'M-18', 'Employee portal'),
            ('employee.profile.view',  'M-18', 'Employee profile'),
            ('gate.scan.execute',      'M-9',  'QR scan'),
            ('gate.entry.confirm',     'M-10', 'Confirm IN'),
            ('gate.exit.confirm',      'M-11', 'Confirm OUT'),
            ('gate.history.view_self', 'M-12', 'Self scan history'),
            ('admin.dashboard.view',   'M-13', 'Admin dashboard'),
            ('admin.document.manage',  'M-17', 'Manage documents'),
            ('admin.employee.manage',  'M-18', 'Manage employees'),
            ('admin.police.manage',    'M-19', 'Manage police'),
            ('admin.audit.view',       'M-21', 'View audit logs'),
            ('admin.accounts.manage',  'M-23', 'Super Admin manages Admin accounts');
        INSERT INTO role_permissions (role_id, permission_id)
            SELECT r.role_id, p.permission_id FROM roles r CROSS JOIN permissions p WHERE r.role_code = 'SUPER_ADMIN';
        INSERT INTO role_permissions (role_id, permission_id)
            SELECT r.role_id, p.permission_id FROM roles r JOIN permissions p
            ON p.permission_code IN ('admin.dashboard.view','admin.document.manage','admin.employee.manage','admin.police.manage','admin.audit.view')
            WHERE r.role_code = 'ADMIN';
        INSERT INTO role_permissions (role_id, permission_id)
            SELECT r.role_id, p.permission_id FROM roles r JOIN permissions p
            ON p.permission_code IN ('gate.scan.execute','gate.entry.confirm','gate.exit.confirm','gate.history.view_self')
            WHERE r.role_code = 'POLICE';
        INSERT INTO role_permissions (role_id, permission_id)
            SELECT r.role_id, p.permission_id FROM roles r JOIN permissions p
            ON p.permission_code IN ('employee.portal.access','employee.profile.view')
            WHERE r.role_code = 'EMPLOYEE';
        INSERT INTO role_permissions (role_id, permission_id)
            SELECT r.role_id, p.permission_id FROM roles r JOIN permissions p
            ON p.permission_code IN ('public.portal.access')
            WHERE r.role_code = 'PUBLIC_VISITOR';
        INSERT INTO document_types (doc_type_code, display_name, doc_scope, is_active) VALUES
            ('ORG_AUTHORIZATION_DOC', 'Original Org Auth Doc', 'EMPLOYEE', 1),
            ('POLICE_SERVICE_ID', 'Police Service ID', 'POLICE', 1);
        INSERT INTO campus_gates (gate_code, gate_name, is_active) VALUES
            ('GATE_MAIN_1', 'Main Gate 1', 1);
        INSERT INTO system_settings (setting_key, setting_group, setting_value, value_type, is_public_safe, description) VALUES
            ('auth.max_failed_logins', 'SECURITY_AUTH', '5', 'INTEGER', 0, 'Max failed logins'),
            ('auth.lockout_minutes', 'SECURITY_AUTH', '15', 'INTEGER', 0, 'Lockout mins'),
            ('auth.session_idle_minutes', 'SECURITY_AUTH', '30', 'INTEGER', 0, 'Idle mins'),
            ('auth.password_reset_ttl_minutes', 'SECURITY_AUTH', '30', 'INTEGER', 0, 'Reset TTL'),
            ('campus.court_name', 'CAMPUS_OPS', 'Test Court Campus', 'STRING', 1, 'Court name');
    ");

    return [new Database($pdo, 'sqlite'), 'SQLite PDO Mirror (PostgreSQL Server Not Present Locally)'];
}

$t = new Phase4TestRunner();
$testVaultDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cvms_test_vault_' . bin2hex(random_bytes(4));
putenv('VAULT_ROOT_PATH=' . $testVaultDir);
[$db, $driverLabel] = buildTestDatabase();
$c = cvms_container($db, true);

try {
    // -------------------------------------------------------------------------
    // 1. Password Hashing & Complexity Tests
    // -------------------------------------------------------------------------
    $t->expectException(
        fn () => $c['hasher']->hash('weak123'),
        InvalidArgumentException::class,
        'PasswordHasher rejects weak passwords'
    );
    $strongHash = $c['hasher']->hash('Court@2026!Sec');
    $t->assertTrue(str_starts_with($strongHash, '$argon2id$'), 'PasswordHasher uses Argon2id algorithm');
    $t->assertTrue($c['hasher']->verify('Court@2026!Sec', $strongHash), 'PasswordHasher verifies valid password');
    $t->assertTrue(!$c['hasher']->verify('WrongPass@1', $strongHash), 'PasswordHasher rejects wrong password');

    // -------------------------------------------------------------------------
    // 2. Role 1: PUBLIC_VISITOR Isolation Tests
    // -------------------------------------------------------------------------
    $_SESSION = [];
    $pubCtx = $c['middleware']->resolveContext();
    $t->assertEquals(false, $pubCtx['is_authenticated'], 'Public visitor context is unauthenticated');
    $t->assertEquals([RbacService::ROLE_PUBLIC_VISITOR], $pubCtx['roles'], 'Public visitor receives PUBLIC_VISITOR role');
    $t->assertTrue($c['rbac']->hasPermission($pubCtx, 'public.portal.access'), 'Public visitor holds public.portal.access');
    $t->assertTrue(!$c['rbac']->hasPermission($pubCtx, 'admin.dashboard.view'), 'Public visitor lacks admin permissions');
    $t->expectException(
        fn () => $c['middleware']->requireAccess([RbacService::ROLE_ADMIN]),
        AuthException::class,
        'Public visitor blocked (401) from Admin protected page',
        401
    );
    $t->expectException(
        fn () => $c['middleware']->requireAccess([RbacService::ROLE_POLICE]),
        AuthException::class,
        'Public visitor blocked (401) from Police protected page',
        401
    );

    // -------------------------------------------------------------------------
    // 3. Role 2: SUPER_ADMIN Seed & Exclusive Account Management
    // -------------------------------------------------------------------------
    $saId = Security::uuidV4();
    $now = Security::utcNow();
    $db->pdo()->prepare(
        "INSERT INTO users (user_id, email, login_identifier, password_hash, full_name, account_status, created_at, updated_at)
         VALUES (:uid, 'super@court.gov.in', 'SADM-001', :h, 'Chief Super Admin', 'ACTIVE', :c, :u)"
    )->execute([':uid' => $saId, ':h' => $c['hasher']->hash('Super@2026!Pass'), ':c' => $now, ':u' => $now]);
    $saRoleId = (int) $db->pdo()->query("SELECT role_id FROM roles WHERE role_code = 'SUPER_ADMIN'")->fetchColumn();
    $db->pdo()->prepare("INSERT INTO user_roles (user_id, role_id, is_primary, assigned_at) VALUES (:u, :r, 1, :a)")
        ->execute([':u' => $saId, ':r' => $saRoleId, ':a' => $now]);

    $saLogin = $c['auth']->login(AuthService::PORTAL_ADMIN, 'SADM-001', 'Super@2026!Pass');
    $t->assertTrue($saLogin['ok'] === true, 'SUPER_ADMIN logs in via Admin portal');
    $saCtx = $c['middleware']->requireAccess([RbacService::ROLE_SUPER_ADMIN], 'admin.accounts.manage');
    $t->assertTrue($c['rbac']->hasPermission($saCtx, 'admin.accounts.manage'), 'SUPER_ADMIN holds admin.accounts.manage');

    // Create operational ADMIN via SuperAdminService
    $adminUserId = $c['superAdmin']->createAdminAccount(
        $saCtx,
        'Operational Admin',
        'admin1@court.gov.in',
        'ADM-001',
        'Admin@2026!Pass',
        RbacService::ROLE_ADMIN
    );
    $t->assertTrue($adminUserId !== '', 'SUPER_ADMIN creates operational ADMIN account');
    $c['auth']->logout();
    $t->assertEquals(null, $c['sessions']->getAuthenticatedUserContext(), 'Session cleared cleanly on Super Admin logout');

    // -------------------------------------------------------------------------
    // 4. Role 3: ADMIN (Operational Admin) Tests & Super Admin Route Boundary
    // -------------------------------------------------------------------------
    // Cross-portal attempt: Admin trying Police portal must fail
    $crossLogin = $c['auth']->login(AuthService::PORTAL_POLICE, 'ADM-001', 'Admin@2026!Pass');
    $t->assertTrue($crossLogin['ok'] === false && $crossLogin['status_code'] === 403, 'ADMIN blocked from logging into POLICE portal');

    $admLogin = $c['auth']->login(AuthService::PORTAL_ADMIN, 'ADM-001', 'Admin@2026!Pass');
    $t->assertTrue($admLogin['ok'] === true, 'Operational ADMIN logs into Admin portal');
    $admCtx = $c['middleware']->requireAccess([RbacService::ROLE_SUPER_ADMIN, RbacService::ROLE_ADMIN], 'admin.dashboard.view');
    $t->assertTrue(!$c['rbac']->hasPermission($admCtx, 'admin.accounts.manage'), 'Operational ADMIN does NOT hold Super Admin permission');
    $t->expectException(
        fn () => $c['middleware']->requireAccess([RbacService::ROLE_SUPER_ADMIN], 'admin.accounts.manage'),
        AuthException::class,
        'Operational ADMIN blocked (403) from Super Admin protected page',
        403
    );

    // -------------------------------------------------------------------------
    // 5. Role 4: POLICE Registration -> Pending Block -> Admin Approval/Reject/Suspend
    // -------------------------------------------------------------------------
    $polReg1 = $c['policeReg']->register([
        'full_name'            => 'SI Vikram Verma',
        'service_badge_number' => 'POL-4108',
        'rank_title'           => 'Sub-Inspector',
        'station_or_unit'      => 'Court Security Unit',
        'email'                => 'verma@police.gov.in',
        'mobile_number'        => '9876500001',
        'password'             => 'Police@2026!Pass',
        'confirm_password'     => 'Police@2026!Pass',
    ]);
    $t->assertEquals('PENDING_VERIFICATION', $polReg1['status'], 'Police registration starts in PENDING_VERIFICATION (no auto-activation)');

    // Pending Police cannot log in
    $c['auth']->logout();
    $polPendingLogin = $c['auth']->login(AuthService::PORTAL_POLICE, 'POL-4108', 'Police@2026!Pass');
    $t->assertTrue($polPendingLogin['ok'] === false && $polPendingLogin['status_code'] === 403, 'Pending Police login blocked before Admin approval');

    // Second Police registration -> Admin Rejects
    $polReg2 = $c['policeReg']->register([
        'full_name'            => 'Rejected Applicant',
        'service_badge_number' => 'POL-9999',
        'rank_title'           => 'Constable',
        'station_or_unit'      => 'Unknown',
        'email'                => 'bad@police.gov.in',
        'mobile_number'        => '9876500002',
        'password'             => 'Police@2026!Pass',
        'confirm_password'     => 'Police@2026!Pass',
    ]);

    // Admin logs in to approve POL-4108 and reject POL-9999
    $c['auth']->login(AuthService::PORTAL_ADMIN, 'ADM-001', 'Admin@2026!Pass');
    $admCtx = $c['middleware']->requireAccess([RbacService::ROLE_ADMIN], 'admin.police.manage');
    $c['staffApprovals']->reviewPoliceAccount($admCtx, $polReg1['user_id'], 'APPROVE', 'Verified against court security roster', 1);
    $c['staffApprovals']->reviewPoliceAccount($admCtx, $polReg2['user_id'], 'REJECT', 'Badge number not found on roster');
    $c['auth']->logout();

    // Rejected Police remains blocked
    $polRejLogin = $c['auth']->login(AuthService::PORTAL_POLICE, 'POL-9999', 'Police@2026!Pass');
    $t->assertTrue($polRejLogin['ok'] === false && $polRejLogin['status_code'] === 403, 'Rejected Police remains permanently inactive and blocked');

    // Approved Police logs in & checks permissions
    $polActiveLogin = $c['auth']->login(AuthService::PORTAL_POLICE, 'POL-4108', 'Police@2026!Pass');
    $t->assertTrue($polActiveLogin['ok'] === true, 'Approved Police logs in cleanly');
    $polCtx = $c['middleware']->requireAccess([RbacService::ROLE_POLICE], 'gate.scan.execute');
    $t->assertTrue($c['rbac']->hasPermission($polCtx, 'gate.history.view_self'), 'Active Police holds gate.history.view_self');
    $t->expectException(
        fn () => $c['middleware']->requireAccess([RbacService::ROLE_ADMIN], 'admin.dashboard.view'),
        AuthException::class,
        'Active Police blocked (403) from Admin Dashboard',
        403
    );

    // Mid-shift suspension immediately invalidates active Police session!
    $policeSessTokenBeforeSuspend = $_SESSION;
    $c['staffApprovals']->reviewPoliceAccount($admCtx, $polReg1['user_id'], 'SUSPEND', 'Shift duty violation');
    $_SESSION = $policeSessTokenBeforeSuspend;
    $t->assertEquals(null, $c['sessions']->getAuthenticatedUserContext(), 'Mid-shift suspended Police session is immediately invalidated');

    // -------------------------------------------------------------------------
    // 6. Role 5: EMPLOYEE Registration w/ Compulsory Doc -> Manual Verification Gate
    // -------------------------------------------------------------------------
    // Missing org authorization doc fails
    $t->expectException(
        fn () => $c['empReg']->register([
            'full_name' => 'No Doc Emp', 'employee_code' => 'EMP-001', 'designation' => 'Clerk',
            'department_unit' => 'Registry', 'email' => 'nodoc@court.gov.in', 'mobile_number' => '9876511111',
            'auth_doc_ref_number' => 'REF-01', 'password' => 'Emp@2026!Pass', 'confirm_password' => 'Emp@2026!Pass',
        ], null, false),
        InvalidArgumentException::class,
        'Employee registration rejects missing original organizational authorization document'
    );

    // Spoofed executable disguised as .jpg fails magic-byte check
    $badFile = $t->createTempSpoofedExe();
    $t->expectException(
        fn () => $c['empReg']->register([
            'full_name' => 'Spoof Emp', 'employee_code' => 'EMP-002', 'designation' => 'Clerk',
            'department_unit' => 'Registry', 'email' => 'spoof@court.gov.in', 'mobile_number' => '9876511112',
            'auth_doc_ref_number' => 'REF-02', 'password' => 'Emp@2026!Pass', 'confirm_password' => 'Emp@2026!Pass',
        ], ['name' => 'fake.jpg', 'tmp_name' => $badFile, 'error' => UPLOAD_ERR_OK, 'size' => filesize($badFile)], false),
        InvalidArgumentException::class,
        'DocumentVault rejects spoofed/non-image file magic bytes'
    );

    // Valid org authorization doc upload succeeds -> PENDING_VERIFICATION
    $validPng = $t->createTempValidPng();
    $empReg = $c['empReg']->register([
        'full_name' => 'Prakash Joshi', 'employee_code' => 'EMP-402', 'designation' => 'Judicial Clerk',
        'department_unit' => 'Filing Registry', 'email' => 'joshi@court.gov.in', 'mobile_number' => '9876511113',
        'auth_doc_ref_number' => 'AUTH/2026/88', 'password' => 'Emp@2026!Pass', 'confirm_password' => 'Emp@2026!Pass',
    ], ['name' => 'org_auth.png', 'tmp_name' => $validPng, 'error' => UPLOAD_ERR_OK, 'size' => filesize($validPng)], false);
    $t->assertEquals('PENDING_VERIFICATION', $empReg['status'], 'Employee registration starts in PENDING_VERIFICATION with vaulted doc');

    // Pending Employee blocked from login
    $empPendingLogin = $c['auth']->login(AuthService::PORTAL_EMPLOYEE, 'EMP-402', 'Emp@2026!Pass');
    $t->assertTrue($empPendingLogin['ok'] === false && $empPendingLogin['status_code'] === 403, 'Pending Employee login blocked before Admin doc review');

    // Admin cannot approve Employee without confirming originalDocVerified = true
    $t->expectException(
        fn () => $c['staffApprovals']->reviewEmployeeAccount($admCtx, $empReg['user_id'], 'APPROVE', false, 'Forgot check'),
        InvalidArgumentException::class,
        'Admin cannot approve Employee without checking original organizational authorization document verified'
    );

    // Admin streams document cleanly (writes document_access_logs) then manually approves
    $streamInfo = $c['vault']->prepareAuthorizedStream($empReg['auth_document_id'], $admCtx['user_id'], 'VIEW_STREAM');
    $t->assertTrue(is_file($streamInfo['absolute_path']), 'Admin secure stream resolves vaulted doc outside webroot');
    $c['staffApprovals']->reviewEmployeeAccount($admCtx, $empReg['user_id'], 'APPROVE', true, 'Original registry letter verified');

    // Active Employee logs in and accesses strictly approved functions
    $empLogin = $c['auth']->login(AuthService::PORTAL_EMPLOYEE, 'EMP-402', 'Emp@2026!Pass');
    $t->assertTrue($empLogin['ok'] === true, 'Approved Employee logs in cleanly');
    $empCtx = $c['middleware']->requireAccess([RbacService::ROLE_EMPLOYEE], 'employee.portal.access');
    $t->assertTrue($c['rbac']->hasPermission($empCtx, 'employee.profile.view'), 'Employee holds approved employee.profile.view');
    $t->expectException(
        fn () => $c['middleware']->requireAccess([RbacService::ROLE_POLICE], 'gate.scan.execute'),
        AuthException::class,
        'Employee blocked (403) from Police QR scanner',
        403
    );
    $t->expectException(
        fn () => $c['middleware']->requireAccess([RbacService::ROLE_ADMIN], 'admin.dashboard.view'),
        AuthException::class,
        'Employee blocked (403) from Admin Dashboard',
        403
    );

    // -------------------------------------------------------------------------
    // 7. CSRF, Brute-Force Lockout, Password Reset & Immutable Audit Log Tests
    // -------------------------------------------------------------------------
    $_SESSION = [];
    $tok = Csrf::token();
    $t->assertTrue(Csrf::verify($tok), 'CSRF verifies valid session-bound token');
    $t->expectException(
        fn () => $c['middleware']->requireCsrf('invalid-token'),
        AuthException::class,
        'CSRF middleware rejects forged/missing token (403)',
        403
    );

    // Password reset ignores inactive accounts, works once for active accounts
    $ignoredReset = $c['passwordReset']->requestReset('bad@police.gov.in');
    $t->assertTrue(empty($ignoredReset['dev_token']), 'PasswordReset does NOT issue token for REJECTED account');
    $activeReset = $c['passwordReset']->requestReset('joshi@court.gov.in');
    $t->assertTrue(!empty($activeReset['dev_token']), 'PasswordReset issues single-use token for ACTIVE Employee');
    $resetOk = $c['passwordReset']->resetWithToken($activeReset['dev_token'], 'EmpNew@2026!Pass', 'EmpNew@2026!Pass');
    $t->assertTrue($resetOk['ok'] === true, 'PasswordReset updates password cleanly');
    $reuseFail = $c['passwordReset']->resetWithToken($activeReset['dev_token'], 'EmpNew2@2026!Pass', 'EmpNew2@2026!Pass');
    $t->assertTrue($reuseFail['ok'] === false, 'PasswordReset blocks reusing single-use token');
    $c['auth']->logout();
    $newPwLogin = $c['auth']->login(AuthService::PORTAL_EMPLOYEE, 'EMP-402', 'EmpNew@2026!Pass');
    $t->assertTrue($newPwLogin['ok'] === true, 'Employee logs in with newly reset password');

    // Idle session timeout check (simulate 45 minutes inactivity > 30 min policy)
    $empCtxActive = $c['sessions']->getAuthenticatedUserContext();
    $t->assertTrue($empCtxActive !== null, 'Employee session valid prior to idle timeout');
    $db->pdo()->prepare("UPDATE user_sessions SET last_activity_at = :old WHERE session_id = :sid")
        ->execute([':old' => gmdate('Y-m-d H:i:sP', time() - 2700), ':sid' => $empCtxActive['session_id']]);
    $t->assertEquals(null, $c['sessions']->getAuthenticatedUserContext(), 'Expired idle session (>30m) is automatically destroyed');

    // Brute-force lockout after 5 wrong attempts
    for ($i = 0; $i < 5; $i++) {
        $c['auth']->login(AuthService::PORTAL_ADMIN, 'ADM-001', 'WrongPass@123');
    }
    $lockedRes = $c['auth']->login(AuthService::PORTAL_ADMIN, 'ADM-001', 'Admin@2026!Pass');
    $t->assertTrue($lockedRes['ok'] === false && $lockedRes['status_code'] === 423, 'Brute-force lockout (423) triggers after 5 failed logins');

    // Append-only audit logs immutability check
    $auditCount = (int) $db->pdo()->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();
    $t->assertTrue($auditCount >= 10, 'Audit logs captured auth, registrations, approvals, denials, and resets', "count={$auditCount}");
    $t->expectException(
        fn () => $db->pdo()->exec('DELETE FROM audit_logs'),
        PDOException::class,
        'audit_logs rejects DELETE at database trigger level'
    );
} finally {
    $t->cleanup();
    if (is_dir($testVaultDir)) {
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($testVaultDir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($testVaultDir);
    }
}

exit($t->summary($driverLabel));
