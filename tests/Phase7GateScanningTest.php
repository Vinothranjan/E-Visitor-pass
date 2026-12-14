<?php
declare(strict_types=1);

/**
 * Phase 7 Automated Test Suite: Police QR Scanning (M-9), Entry Verification (M-10),
 * Exit Verification (M-11), Scan History Isolation (M-12), Concurrent Duplicate Scan
 * Prevention, Live Campus Occupancy (M-13/M-15), and Admin Oversight (M-16).
 *
 * Execution:
 *   C:\xampp\php\php.exe tests/Phase7GateScanningTest.php
 */

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'bootstrap.php';

use Cvms\Auth\AuthException;
use Cvms\Auth\AuthService;
use Cvms\Auth\RbacService;
use Cvms\Core\Database;
use Cvms\Core\Security;
use Cvms\Integration\CaseLookupInterface;
use Cvms\Integration\CaseLookupResult;
use Cvms\Notification\NotificationTransportInterface;
use Cvms\Ocr\AadhaarPrivacyParser;
use Cvms\Ocr\OcrEngineInterface;
use Cvms\Ocr\OcrExtractionResult;

final class Phase7TestRunner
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

    public function expectException(callable $fn, string $exceptionClass, string $name): void
    {
        try {
            $fn();
            $this->assertTrue(false, $name, "Expected {$exceptionClass} was not thrown");
        } catch (Throwable $e) {
            $ok = is_a($e, $exceptionClass);
            $this->assertTrue($ok, $name, $e->getMessage());
        }
    }

    public function createTempPng(): string
    {
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cvms_p7_' . bin2hex(random_bytes(5)) . '.png';
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        file_put_contents($path, $png);
        $this->tempFiles[] = $path;
        return $path;
    }

    public function trackCleanup(string $path): void
    {
        $this->tempFiles[] = $path;
    }

    public function cleanup(): void
    {
        foreach ($this->tempFiles as $f) {
            if (is_file($f)) {
                @unlink($f);
            }
        }
    }

    public function summary(string $driver): int
    {
        echo "=== CVMS Phase 7 Police QR Scanning & Entry/Exit Test Results ===\n";
        echo "Driver: {$driver}\n";
        foreach ($this->results as $line) {
            echo $line . "\n";
        }
        echo "-----------------------------------------------------------------\n";
        echo "Passed: {$this->passed} | Failed: {$this->failed}\n";
        return $this->failed === 0 ? 0 : 1;
    }
}

final class Phase7CaseDouble implements CaseLookupInterface
{
    public function lookupByCnr(string $cnrNumber): CaseLookupResult
    {
        return new CaseLookupResult(
            status: CaseLookupResult::STATUS_UNAVAILABLE,
            cnrNumber: $cnrNumber,
            isOfficiallyVerified: false
        );
    }
}

final class Phase7OcrDouble implements OcrEngineInterface
{
    public function extract(string $filePath, string $mimeType, string $docTypeCode): OcrExtractionResult
    {
        return (new AadhaarPrivacyParser())->parseRawOcrText(
            "Government of India\nName: Gate Visitor\nDOB: 05/05/1992\nMALE\nXXXX-XXXX-7744",
            'TEST_OCR',
            $docTypeCode,
            6,
            90.0
        );
    }
}

final class Phase7NotifyDouble implements NotificationTransportInterface
{
    public function send(string $channel, string $recipient, string $subject, array $templateData): array
    {
        return ['status' => 'SENT', 'code' => '250_OK', 'detail' => 'OK'];
    }
}

function buildPhase7TestDb(): array
{
    $driverEnv = getenv('CVMS_TEST_DRIVER') ?: 'auto';
    if ($driverEnv === 'pgsql') {
        $config = require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'app.php';
        return [Database::connect($config['db']), 'PostgreSQL (pdo_pgsql)'];
    }

    $pdo = new PDO('sqlite::memory:', null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');

    $pdo->exec("
        CREATE TABLE roles (role_id INTEGER PRIMARY KEY AUTOINCREMENT, role_code TEXT NOT NULL UNIQUE, role_name TEXT NOT NULL, description TEXT, is_system_locked INTEGER NOT NULL DEFAULT 0, is_active INTEGER NOT NULL DEFAULT 1);
        CREATE TABLE permissions (permission_id INTEGER PRIMARY KEY AUTOINCREMENT, permission_code TEXT NOT NULL UNIQUE, module_code TEXT NOT NULL, description TEXT NOT NULL);
        CREATE TABLE role_permissions (role_id INTEGER NOT NULL, permission_id INTEGER NOT NULL, PRIMARY KEY (role_id, permission_id));
        CREATE TABLE users (
            user_id TEXT PRIMARY KEY, email TEXT NOT NULL UNIQUE, login_identifier TEXT NOT NULL UNIQUE,
            password_hash TEXT NOT NULL, full_name TEXT NOT NULL, mobile_number TEXT,
            account_status TEXT NOT NULL DEFAULT 'PENDING_VERIFICATION', failed_login_attempts INTEGER NOT NULL DEFAULT 0,
            locked_until TEXT, session_version INTEGER NOT NULL DEFAULT 1, password_changed_at TEXT, last_login_at TEXT,
            created_at TEXT NOT NULL, updated_at TEXT NOT NULL
        );
        CREATE TABLE user_roles (user_id TEXT NOT NULL, role_id INTEGER NOT NULL, is_primary INTEGER NOT NULL DEFAULT 1, assigned_by_user_id TEXT, assigned_at TEXT NOT NULL, PRIMARY KEY (user_id, role_id));
        CREATE TABLE campus_gates (gate_id INTEGER PRIMARY KEY AUTOINCREMENT, gate_code TEXT NOT NULL UNIQUE, gate_name TEXT NOT NULL, location_description TEXT, is_active INTEGER NOT NULL DEFAULT 1);
        CREATE TABLE user_sessions (
            session_id TEXT PRIMARY KEY, session_token_hash TEXT NOT NULL UNIQUE, user_id TEXT NOT NULL REFERENCES users(user_id) ON DELETE CASCADE,
            active_gate_id INTEGER REFERENCES campus_gates(gate_id), ip_address TEXT, user_agent_hash TEXT,
            created_at TEXT NOT NULL, last_activity_at TEXT NOT NULL, expires_at TEXT NOT NULL, revoked_at TEXT, revocation_reason TEXT
        );
        CREATE TABLE account_verifications (
            verification_id TEXT PRIMARY KEY, target_user_id TEXT NOT NULL, account_type TEXT NOT NULL,
            decision_status TEXT NOT NULL, reviewed_by_admin_id TEXT, original_doc_verified INTEGER NOT NULL DEFAULT 0,
            decision_reason TEXT, internal_notes TEXT, decided_at TEXT NOT NULL
        );
        CREATE TABLE police_profiles (
            police_profile_id TEXT PRIMARY KEY, user_id TEXT NOT NULL UNIQUE REFERENCES users(user_id),
            service_badge_number TEXT NOT NULL UNIQUE, rank_title TEXT NOT NULL, station_or_unit TEXT NOT NULL,
            assigned_gate_id INTEGER REFERENCES campus_gates(gate_id), service_doc_id TEXT,
            verification_status TEXT NOT NULL DEFAULT 'PENDING_VERIFICATION', verified_by_admin_id TEXT, verified_at TEXT,
            created_at TEXT NOT NULL, updated_at TEXT NOT NULL
        );
        CREATE TABLE visitor_categories (
            category_id INTEGER PRIMARY KEY AUTOINCREMENT, category_code TEXT NOT NULL UNIQUE, primary_group TEXT NOT NULL,
            display_name TEXT NOT NULL, requires_admin_approval INTEGER NOT NULL DEFAULT 0, requires_case_details INTEGER NOT NULL DEFAULT 0,
            requires_cnr INTEGER NOT NULL DEFAULT 0, is_active INTEGER NOT NULL DEFAULT 1, sort_order INTEGER NOT NULL DEFAULT 0
        );
        CREATE TABLE visit_purposes (
            purpose_id INTEGER PRIMARY KEY AUTOINCREMENT, purpose_code TEXT NOT NULL UNIQUE, applicable_group TEXT NOT NULL,
            display_name TEXT NOT NULL, requires_official_hearing_date_match INTEGER NOT NULL DEFAULT 0,
            requires_admin_approval INTEGER NOT NULL DEFAULT 0, is_active INTEGER NOT NULL DEFAULT 1
        );
        CREATE TABLE document_types (
            doc_type_id INTEGER PRIMARY KEY AUTOINCREMENT, doc_type_code TEXT NOT NULL UNIQUE, display_name TEXT NOT NULL,
            doc_scope TEXT NOT NULL, supports_ocr INTEGER NOT NULL DEFAULT 0, aadhaar_masking_required INTEGER NOT NULL DEFAULT 0,
            is_active INTEGER NOT NULL DEFAULT 1
        );
        CREATE TABLE visitor_persons (
            person_id TEXT PRIMARY KEY, full_name TEXT NOT NULL, mobile_number TEXT, email TEXT, gender TEXT,
            date_of_birth TEXT, age_years INTEGER, address_text TEXT, doc_type_id INTEGER REFERENCES document_types(doc_type_id),
            gov_id_masked_number TEXT, created_at TEXT NOT NULL
        );
        CREATE TABLE visitor_applications (
            application_id TEXT PRIMARY KEY, reference_number TEXT NOT NULL UNIQUE,
            category_id INTEGER NOT NULL REFERENCES visitor_categories(category_id),
            purpose_id INTEGER NOT NULL REFERENCES visit_purposes(purpose_id),
            application_mode TEXT NOT NULL, applicant_person_id TEXT NOT NULL REFERENCES visitor_persons(person_id),
            actual_visitor_person_id TEXT NOT NULL REFERENCES visitor_persons(person_id),
            pass_holder_person_id TEXT NOT NULL REFERENCES visitor_persons(person_id),
            requested_visit_date TEXT NOT NULL, purpose_description TEXT,
            requires_admin_approval INTEGER NOT NULL DEFAULT 0, workflow_status TEXT NOT NULL DEFAULT 'SUBMITTED',
            declaration_accepted INTEGER NOT NULL DEFAULT 0, reviewed_by_admin_id TEXT REFERENCES users(user_id),
            reviewed_at TEXT, public_rejection_reason TEXT, internal_admin_notes TEXT,
            submitted_at TEXT NOT NULL, updated_at TEXT NOT NULL
        );
        CREATE TABLE litigant_application_details (
            application_id TEXT PRIMARY KEY REFERENCES visitor_applications(application_id) ON DELETE CASCADE,
            relationship_to_litigant TEXT, on_behalf_reason TEXT, on_behalf_notes TEXT,
            is_litigant_in_custody INTEGER NOT NULL DEFAULT 0, litigant_party_role TEXT NOT NULL,
            advocate_name TEXT, advocate_bar_id TEXT, meeting_purpose_notes TEXT
        );
        CREATE TABLE others_application_details (
            application_id TEXT PRIMARY KEY REFERENCES visitor_applications(application_id) ON DELETE CASCADE,
            observer_case_ref TEXT, observer_court_name TEXT, observer_party_context TEXT,
            witness_summons_ref TEXT, witness_court_name TEXT, primary_witness_name TEXT, primary_witness_ref TEXT,
            companion_relationship TEXT, visiting_police_badge_no TEXT, visiting_police_unit TEXT, visiting_police_duty_ref TEXT
        );
        CREATE TABLE application_status_history (
            status_history_id TEXT PRIMARY KEY, application_id TEXT NOT NULL REFERENCES visitor_applications(application_id) ON DELETE CASCADE,
            from_status TEXT, to_status TEXT NOT NULL, changed_by_user_id TEXT REFERENCES users(user_id),
            change_note TEXT, changed_at TEXT NOT NULL
        );
        CREATE TABLE case_records (
            case_record_id TEXT PRIMARY KEY, application_id TEXT NOT NULL UNIQUE REFERENCES visitor_applications(application_id) ON DELETE CASCADE,
            cnr_number TEXT, lookup_outcome TEXT NOT NULL, is_officially_verified INTEGER NOT NULL DEFAULT 0,
            official_case_number TEXT, official_case_title TEXT, official_court_name TEXT,
            official_petitioner TEXT, official_respondent TEXT, official_case_stage TEXT, official_case_status TEXT,
            official_hearing_date TEXT, official_snapshot_jsonb TEXT, official_fetched_at TEXT,
            manual_case_number TEXT, manual_court_name TEXT, manual_party_names TEXT, manual_case_stage TEXT, manual_hearing_date TEXT,
            cnr_recheck_outcome TEXT, cnr_last_rechecked_at TEXT, created_at TEXT NOT NULL
        );
        CREATE TABLE documents (
            document_id TEXT PRIMARY KEY, application_id TEXT REFERENCES visitor_applications(application_id) ON DELETE CASCADE,
            person_id TEXT REFERENCES visitor_persons(person_id), uploaded_by_user_id TEXT REFERENCES users(user_id),
            doc_type_id INTEGER NOT NULL REFERENCES document_types(doc_type_id), original_filename_sanitized TEXT NOT NULL,
            storage_relative_path TEXT NOT NULL UNIQUE, mime_type TEXT NOT NULL, file_size_bytes INTEGER NOT NULL,
            sha256_checksum TEXT NOT NULL, verification_status TEXT NOT NULL DEFAULT 'PENDING',
            verified_by_admin_id TEXT REFERENCES users(user_id), verified_at TEXT, verification_notes TEXT,
            is_purged INTEGER NOT NULL DEFAULT 0, purged_at TEXT, uploaded_at TEXT NOT NULL
        );
        CREATE TABLE ocr_jobs (
            ocr_job_id TEXT PRIMARY KEY, document_id TEXT NOT NULL REFERENCES documents(document_id) ON DELETE CASCADE,
            engine_name TEXT NOT NULL, ocr_status TEXT NOT NULL, confidence_score REAL,
            unmasked_aadhaar_detected INTEGER NOT NULL DEFAULT 0,
            is_authenticity_proof INTEGER NOT NULL DEFAULT 0 CHECK (is_authenticity_proof = 0),
            extracted_name TEXT, extracted_masked_id TEXT, extracted_dob_or_yob TEXT, extracted_gender TEXT,
            extracted_address TEXT, extracted_payload_jsonb TEXT, processing_duration_ms INTEGER,
            error_message TEXT, processed_at TEXT NOT NULL
        );
        CREATE TABLE ocr_reviews (
            ocr_review_id TEXT PRIMARY KEY, ocr_job_id TEXT UNIQUE REFERENCES ocr_jobs(ocr_job_id) ON DELETE SET NULL,
            application_id TEXT NOT NULL REFERENCES visitor_applications(application_id) ON DELETE CASCADE,
            reviewed_by_visitor INTEGER NOT NULL DEFAULT 1, was_manually_corrected INTEGER NOT NULL DEFAULT 0,
            corrected_fields_jsonb TEXT, final_confirmed_values_jsonb TEXT NOT NULL, reviewed_at TEXT NOT NULL
        );
        CREATE TABLE visitor_passes (
            pass_id TEXT PRIMARY KEY, application_id TEXT NOT NULL REFERENCES visitor_applications(application_id),
            pass_holder_person_id TEXT NOT NULL REFERENCES visitor_persons(person_id),
            pass_number TEXT NOT NULL UNIQUE, qr_token_id TEXT NOT NULL UNIQUE, qr_token_hash TEXT NOT NULL UNIQUE,
            qr_key_version TEXT NOT NULL DEFAULT 'CVMS1', issuance_mode TEXT NOT NULL,
            valid_from_date TEXT NOT NULL, valid_until_date TEXT NOT NULL, valid_from_time TEXT NOT NULL, valid_until_time TEXT NOT NULL,
            allow_reentry INTEGER NOT NULL DEFAULT 0, validity_metadata_jsonb TEXT, pass_status TEXT NOT NULL DEFAULT 'ACTIVE',
            issued_by_user_id TEXT REFERENCES users(user_id), issued_at TEXT NOT NULL,
            revoked_by_admin_id TEXT REFERENCES users(user_id), revoked_at TEXT, revocation_reason TEXT
        );
        CREATE TABLE pass_status_history (
            pass_history_id TEXT PRIMARY KEY, pass_id TEXT NOT NULL REFERENCES visitor_passes(pass_id) ON DELETE CASCADE,
            from_status TEXT, to_status TEXT NOT NULL, changed_by_user_id TEXT REFERENCES users(user_id),
            reason TEXT, changed_at TEXT NOT NULL
        );
        CREATE TABLE campus_movements (
            movement_id TEXT PRIMARY KEY, pass_id TEXT NOT NULL REFERENCES visitor_passes(pass_id),
            application_id TEXT NOT NULL REFERENCES visitor_applications(application_id),
            pass_holder_person_id TEXT NOT NULL REFERENCES visitor_persons(person_id),
            movement_status TEXT NOT NULL DEFAULT 'INSIDE', entry_at TEXT NOT NULL,
            entry_gate_id INTEGER NOT NULL REFERENCES campus_gates(gate_id),
            entry_officer_user_id TEXT NOT NULL REFERENCES users(user_id),
            entry_identity_verified INTEGER NOT NULL, entry_remarks TEXT,
            exit_at TEXT, exit_gate_id INTEGER REFERENCES campus_gates(gate_id),
            exit_officer_user_id TEXT REFERENCES users(user_id), exit_identity_verified INTEGER, exit_remarks TEXT,
            is_late_exit INTEGER NOT NULL DEFAULT 0, created_at TEXT NOT NULL, updated_at TEXT NOT NULL
        );
        CREATE UNIQUE INDEX uq_open_mov_pass ON campus_movements (pass_id) WHERE exit_at IS NULL;
        CREATE UNIQUE INDEX uq_open_mov_person ON campus_movements (pass_holder_person_id) WHERE exit_at IS NULL;
        CREATE TABLE scan_logs (
            scan_id TEXT PRIMARY KEY, pass_id TEXT REFERENCES visitor_passes(pass_id),
            movement_id TEXT REFERENCES campus_movements(movement_id),
            officer_user_id TEXT NOT NULL REFERENCES users(user_id),
            gate_id INTEGER NOT NULL REFERENCES campus_gates(gate_id),
            scan_input_mode TEXT NOT NULL, scanned_token_digest TEXT NOT NULL,
            attempted_action TEXT NOT NULL, scan_outcome TEXT NOT NULL,
            failure_reason_code TEXT, failure_detail TEXT, scanned_at TEXT NOT NULL
        );
        CREATE TABLE occupancy_corrections (
            correction_id TEXT PRIMARY KEY, movement_id TEXT NOT NULL UNIQUE REFERENCES campus_movements(movement_id),
            corrected_by_admin_id TEXT NOT NULL REFERENCES users(user_id),
            reason_code TEXT NOT NULL, justification_notes TEXT NOT NULL,
            corrected_exit_at TEXT NOT NULL, previous_movement_status TEXT NOT NULL, corrected_at TEXT NOT NULL
        );
        CREATE TABLE daily_counters (counter_key TEXT PRIMARY KEY, last_val INTEGER NOT NULL DEFAULT 0);
        CREATE TABLE notifications (
            notification_id TEXT PRIMARY KEY, event_type TEXT NOT NULL, channel TEXT NOT NULL,
            recipient_user_id TEXT, recipient_contact_masked TEXT NOT NULL, subject_summary TEXT NOT NULL,
            template_data_jsonb TEXT, related_entity_type TEXT, related_entity_id TEXT,
            current_status TEXT NOT NULL DEFAULT 'QUEUED', attempt_count INTEGER NOT NULL DEFAULT 0,
            next_retry_at TEXT, created_at TEXT NOT NULL, sent_at TEXT
        );
        CREATE TABLE notification_attempts (
            attempt_id TEXT PRIMARY KEY, notification_id TEXT NOT NULL REFERENCES notifications(notification_id) ON DELETE CASCADE,
            attempt_number INTEGER NOT NULL, attempt_status TEXT NOT NULL, gateway_response_code TEXT,
            error_detail TEXT, attempted_at TEXT NOT NULL
        );
        CREATE TABLE integration_logs (
            integration_log_id TEXT PRIMARY KEY, service_name TEXT NOT NULL, operation_name TEXT NOT NULL,
            request_reference TEXT, outcome_status TEXT NOT NULL, http_status_code INTEGER, latency_ms INTEGER,
            error_summary TEXT, logged_at TEXT NOT NULL
        );
        CREATE TABLE system_settings (
            setting_key TEXT PRIMARY KEY, setting_group TEXT NOT NULL, setting_value TEXT NOT NULL,
            value_type TEXT NOT NULL, is_public_safe INTEGER NOT NULL DEFAULT 0, is_sensitive INTEGER NOT NULL DEFAULT 0,
            is_locked_finalized INTEGER NOT NULL DEFAULT 0
        );
        CREATE TABLE audit_logs (
            audit_id INTEGER PRIMARY KEY AUTOINCREMENT, event_uuid TEXT NOT NULL UNIQUE, occurred_at TEXT NOT NULL,
            actor_user_id TEXT, actor_role_code TEXT NOT NULL, actor_identifier_snapshot TEXT,
            event_category TEXT NOT NULL, action_type TEXT NOT NULL, target_entity_type TEXT NOT NULL,
            target_entity_id TEXT NOT NULL, outcome TEXT NOT NULL, reason TEXT, old_state_jsonb TEXT,
            new_state_jsonb TEXT, ip_address TEXT, user_agent_summary TEXT, request_id TEXT
        );
        CREATE TABLE security_rate_limits (
            bucket_key TEXT PRIMARY KEY, scope_type TEXT NOT NULL, hit_count INTEGER NOT NULL DEFAULT 1,
            window_started_at TEXT NOT NULL, window_expires_at TEXT NOT NULL, blocked_until TEXT
        );
    ");

    $pdo->exec("
        INSERT INTO roles (role_code, role_name) VALUES ('ADMIN', 'Admin'), ('POLICE', 'Police');
        INSERT INTO permissions (permission_code, module_code, description) VALUES
            ('gate.scan.execute', 'M-9', 'Scan QR'),
            ('gate.entry.confirm', 'M-10', 'Confirm IN'),
            ('gate.exit.confirm', 'M-11', 'Confirm OUT'),
            ('gate.history.view_self', 'M-12', 'Own Scans'),
            ('admin.police.manage', 'M-19', 'Approve Police Accounts'),
            ('admin.occupancy.monitor', 'M-15', 'Monitor Occupancy'),
            ('admin.occupancy.correct', 'M-15', 'Correct Occupancy'),
            ('admin.records.view_all', 'M-16', 'View All Police Scans');

        INSERT INTO role_permissions (role_id, permission_id)
        SELECT r.role_id, p.permission_id FROM roles r JOIN permissions p ON p.permission_code LIKE 'gate.%' WHERE r.role_code = 'POLICE';
        INSERT INTO role_permissions (role_id, permission_id)
        SELECT r.role_id, p.permission_id FROM roles r JOIN permissions p ON p.permission_code LIKE 'admin.%' WHERE r.role_code = 'ADMIN';

        INSERT INTO campus_gates (gate_code, gate_name) VALUES
            ('GATE_MAIN_1', 'Main Gate 1'),
            ('GATE_EAST_2', 'East Gate 2');

        INSERT INTO visitor_categories (category_code, primary_group, display_name, requires_admin_approval, requires_case_details, requires_cnr, sort_order) VALUES
            ('OTHERS_WITNESS', 'OTHERS', 'Witness', 0, 0, 0, 1);
        INSERT INTO visit_purposes (purpose_code, applicable_group, display_name) VALUES
            ('WITNESS_APPEARANCE', 'OTHERS', 'Witness Appearance');
        INSERT INTO document_types (doc_type_code, display_name, doc_scope, supports_ocr, aadhaar_masking_required) VALUES
            ('MASKED_AADHAAR', 'Masked Aadhaar Card', 'VISITOR', 1, 1);

        INSERT INTO system_settings (setting_key, setting_group, setting_value, value_type) VALUES
            ('pass.auto_issue_standard_enabled', 'PASS_RULES', 'true', 'BOOLEAN'),
            ('pass.validity_days_default', 'PASS_RULES', '1', 'INTEGER'),
            ('pass.entry_grace_minutes', 'PASS_RULES', '15', 'INTEGER'),
            ('pass.allow_same_day_reentry', 'PASS_RULES', 'false', 'BOOLEAN'),
            ('pass.daily_campus_quota', 'PASS_RULES', '0', 'INTEGER'),
            ('campus.open_time', 'CAMPUS_OPS', '00:00', 'TIME'),
            ('campus.close_time', 'CAMPUS_OPS', '23:59', 'TIME'),
            ('campus.overstay_alert_minutes', 'CAMPUS_OPS', '30', 'INTEGER'),
            ('doc.unmasked_aadhaar_policy', 'DOCUMENTS_OCR', 'REJECT_UNMASKED', 'STRING'),
            ('auth.max_failed_logins', 'SECURITY_AUTH', '5', 'INTEGER'),
            ('auth.lockout_minutes', 'SECURITY_AUTH', '15', 'INTEGER'),
            ('auth.session_idle_minutes', 'SECURITY_AUTH', '30', 'INTEGER');
    ");

    return [new Database($pdo, 'sqlite'), 'SQLite In-Memory PDO Mirror (PostgreSQL Server offline locally)'];
}

$t = new Phase7TestRunner();
$_SESSION = [];

try {
    [$db, $driverLabel] = buildPhase7TestDb();
    $c = cvms_container($db, true, new Phase7CaseDouble(), new Phase7OcrDouble(), new Phase7NotifyDouble());
    $pdo = $db->pdo();

    $now = Security::utcNow();
    $adminId = Security::uuidV4();
    $pdo->prepare("INSERT INTO users (user_id, email, login_identifier, password_hash, full_name, account_status, created_at, updated_at) VALUES (?, 'admin@court.gov.in', 'ADM-7', ?, 'Gate Admin', 'ACTIVE', ?, ?)")
        ->execute([$adminId, password_hash('Admin@789', PASSWORD_ARGON2ID), $now, $now]);
    $pdo->prepare("INSERT INTO user_roles (user_id, role_id, is_primary, assigned_at) VALUES (?, (SELECT role_id FROM roles WHERE role_code='ADMIN'), 1, ?)")
        ->execute([$adminId, $now]);
    $adminUser = $c['rbac']->enrichAuthenticatedContext([
        'is_authenticated' => true,
        'user_id'          => $adminId,
        'email'            => 'admin@court.gov.in',
    ]);

    // M-8 Police Registration: unapproved officer denied, active approved officers succeed
    $polRegA = $c['policeReg']->register([
        'full_name'            => 'Inspector Vikram Verma',
        'service_badge_number' => 'POL-701',
        'rank_title'           => 'Inspector',
        'station_or_unit'      => 'Main Gate Detail',
        'email'                => 'vikram.pol@police.gov.in',
        'mobile_number'        => '9870000701',
        'password'             => 'Police@701',
        'confirm_password'     => 'Police@701',
    ]);
    $polRegB = $c['policeReg']->register([
        'full_name'            => 'Sub-Inspector Meena Nair',
        'service_badge_number' => 'POL-702',
        'rank_title'           => 'Sub-Inspector',
        'station_or_unit'      => 'East Gate Detail',
        'email'                => 'meena.pol@police.gov.in',
        'mobile_number'        => '9870000702',
        'password'             => 'Police@702',
        'confirm_password'     => 'Police@702',
    ]);

    $loginPending = $c['auth']->login(AuthService::PORTAL_POLICE, 'POL-701', 'Police@701');
    $t->assertEquals(false, $loginPending['ok'], 'M-8: Unverified pending Police account cannot log in');

    $c['staffApprovals']->reviewPoliceAccount($adminUser, $polRegA['user_id'], 'APPROVE', 'Verified active duty', 1);
    $c['staffApprovals']->reviewPoliceAccount($adminUser, $polRegB['user_id'], 'APPROVE', 'Verified active duty', 2);

    $loginA = $c['auth']->login(AuthService::PORTAL_POLICE, 'POL-701', 'Police@701');
    $t->assertTrue($loginA['ok'] === true, 'M-8: Approved Police A logs in cleanly');
    $officerA = $loginA['user'];
    $officerB = $c['rbac']->enrichAuthenticatedContext([
        'is_authenticated' => true,
        'user_id'          => $polRegB['user_id'],
        'login_identifier' => 'POL-702',
        'active_gate_id'   => 2,
    ]);

    // Verify Police cannot access Admin endpoints (permissions check)
    $t->assertTrue($c['rbac']->hasPermission($officerA, 'admin.occupancy.monitor') === false, 'RBAC: Police denied Admin occupancy permission');
    $t->assertTrue($c['rbac']->hasPermission($officerA, 'admin.records.view_all') === false, 'RBAC: Police denied Admin all-officer scan view');

    // Helper to issue a fresh Visitor Pass
    $issuePass = static function (string $name, string $mob, ?string $overrideDate = null) use ($c, $pdo, $t): array {
        $png = $t->createTempPng();
        $st = $c['visitorDocs']->uploadAndExtract(['name' => 'id.png', 'tmp_name' => $png, 'error' => UPLOAD_ERR_OK, 'size' => filesize($png)], 'MASKED_AADHAAR', false);
        $entry = $c['visitorDocs']->getStagedDocumentForSession($st['staged_token']);
        if (!empty($entry['staged']['staging_absolute_path'])) {
            $t->trackCleanup((string) $entry['staged']['staging_absolute_path']);
        }
        $res = $c['visitorReg']->submitOthers([
            'submission_token'      => $c['visitorReg']->issueSubmissionToken(),
            'declaration_accepted'  => '1',
            'category_code'         => 'OTHERS_WITNESS',
            'staged_doc_token'      => $st['staged_token'],
            'ocr_review_confirmed'  => '1',
            'visitor_full_name'     => $name,
            'visitor_mobile_number' => $mob,
            'requested_visit_date'  => date('Y-m-d'),
            'purpose_description'   => 'Court witness attendance',
        ]);
        $stmtDoc = $pdo->prepare('SELECT storage_relative_path FROM documents WHERE document_id = :d');
        $stmtDoc->execute([':d' => $res['document_id']]);
        $rel = $stmtDoc->fetchColumn();
        if (is_string($rel) && $rel !== '') {
            $t->trackCleanup(rtrim($c['config']['vault']['root_path'], '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel));
        }
        if ($overrideDate !== null) {
            $pdo->prepare('UPDATE visitor_passes SET valid_from_date = :d, valid_until_date = :d WHERE pass_id = :pid')
                ->execute([':d' => $overrideDate, ':pid' => $res['pass']['pass_id']]);
        }
        return $res['pass'];
    };

    $today = date('Y-m-d');
    $yesterday = date('Y-m-d', strtotime($today . ' -1 day'));
    $tomorrow = date('Y-m-d', strtotime($today . ' +1 day'));

    // ---------------------------------------------------------------------
    // TEST GROUP 1: Invalid, Tampered, Future-Date, Expired & Cancelled Scans
    // ---------------------------------------------------------------------
    $scanBadQr = $c['gateScan']->inspectScan($officerA, 'CVMS1.forged.token123', 'CAMERA');
    $t->assertEquals('REJECTED', $scanBadQr['status'], 'M-9: Tampered QR rejected');
    $t->assertEquals('INVALID_QR_SIGNATURE', $scanBadQr['rejection_code'], 'Failure reason INVALID_QR_SIGNATURE');

    $scanBadManual = $c['gateScan']->inspectScan($officerA, 'CVP-20261214-999999', 'MANUAL_PASS_NO');
    $t->assertEquals('PASS_NOT_FOUND', $scanBadManual['rejection_code'], 'M-9: Unknown manual Pass No rejected cleanly');

    $passFuture = $issuePass('Future Visitor', '9800000001', $tomorrow);
    $scanFuture = $c['gateScan']->inspectScan($officerA, $passFuture['qr_payload'], 'CAMERA');
    $t->assertEquals('INVALID_VISIT_DATE', $scanFuture['rejection_code'], 'M-9: Future date pass blocked prior to visit date');

    $passExpired = $issuePass('Expired Visitor', '9800000002', $yesterday);
    $scanExpired = $c['gateScan']->inspectScan($officerA, $passExpired['qr_payload'], 'CAMERA');
    $t->assertEquals('PASS_EXPIRED', $scanExpired['rejection_code'], 'M-9: Expired pass rejected and logged');

    $passCancelled = $issuePass('Cancelled Visitor', '9800000003');
    $c['visitorApprovals']->revokePass($adminUser, $passCancelled['pass_id'], 'Revoked prior to arrival');
    $scanCancelled = $c['gateScan']->inspectScan($officerA, $passCancelled['qr_payload'], 'CAMERA');
    $t->assertEquals('PASS_CANCELLED', $scanCancelled['rejection_code'], 'M-9: Cancelled pass rejected and logged');

    // ---------------------------------------------------------------------
    // TEST GROUP 2: M-10 Identity Verification Gating & Identity Rejection
    // ---------------------------------------------------------------------
    $passValid = $issuePass('Ramesh Witness', '9800000010');
    $inspValidIn = $c['gateScan']->inspectScan($officerA, $passValid['qr_payload'], 'CAMERA');
    $t->assertEquals('ELIGIBLE_FOR_IN', $inspValidIn['status'], 'M-9/M-10: Valid outside visitor resolves ELIGIBLE_FOR_IN');
    $t->assertEquals('Ramesh Witness', $inspValidIn['pass']['visitor_name'], 'Returns verified visitor details');

    // Must not admit without identityVerified = true
    $t->expectException(
        fn() => $c['gateScan']->confirmEntry($officerA, $inspValidIn['inspection_nonce'], false),
        InvalidArgumentException::class,
        'M-10: Blocks entry confirmation without explicit physical ID check'
    );

    // Reject identity mismatch keeps visitor outside (0 occupancy)
    $rejIdRes = $c['gateScan']->rejectEntryIdentityMismatch($officerA, $inspValidIn['inspection_nonce'], 'Bearer does not match photo on ID');
    $t->assertEquals('ENTRY_REJECTED_IDENTITY', $rejIdRes['action'], 'M-10: Records identity mismatch rejection');
    $t->assertEquals(0, $c['scanHistory']->getGateDashboardStats(null)['live_campus_occupancy'], 'Identity denial leaves occupancy at 0');

    // ---------------------------------------------------------------------
    // TEST GROUP 3: Concurrent Two-Officer Double Scan Race & Replay Protection
    // ---------------------------------------------------------------------
    $inspOfficerA = $c['gateScan']->inspectScan($officerA, $passValid['qr_payload'], 'CAMERA');
    $inspOfficerB = $c['gateScan']->inspectScan($officerB, $passValid['qr_payload'], 'USB_SCANNER');
    $t->assertEquals('IN', $inspOfficerA['direction'], 'Officer A sees IN');
    $t->assertEquals('IN', $inspOfficerB['direction'], 'Concurrent Officer B sees IN prior to commit');

    // Officer A confirms IN
    $confirmedIn = $c['gateScan']->confirmEntry($officerA, $inspOfficerA['inspection_nonce'], true, 'Main Gate verified');
    $t->assertEquals('ENTRY_CONFIRMED', $confirmedIn['action'], 'M-10: Officer A confirms IN cleanly');
    $t->assertEquals(1, $c['scanHistory']->getGateDashboardStats(null)['live_campus_occupancy'], 'M-13: Live occupancy updates immediately to 1');

    // Replay of already-used nonce blocked
    $t->expectException(
        fn() => $c['gateScan']->confirmEntry($officerA, $inspOfficerA['inspection_nonce'], true),
        RuntimeException::class,
        'Security: Replay of consumed inspection nonce blocked (409)'
    );

    // Concurrent Officer B attempts to confirm IN after Officer A already committed -> MUST reject & log FAILED scan!
    $t->expectException(
        fn() => $c['gateScan']->confirmEntry($officerB, $inspOfficerB['inspection_nonce'], true),
        RuntimeException::class,
        'Concurrency M-10: Second simultaneous officer IN rejected with 409'
    );
    $openCount = (int) $pdo->query("SELECT COUNT(*) FROM campus_movements WHERE pass_id = '{$passValid['pass_id']}' AND exit_at IS NULL")->fetchColumn();
    $t->assertEquals(1, $openCount, 'Strictly 1 open IN record exists under concurrent conflict');

    // ---------------------------------------------------------------------
    // TEST GROUP 4: M-11 Exit Verification Using Same QR + Concurrent Duplicate OUT
    // ---------------------------------------------------------------------
    $inspOutA = $c['gateScan']->inspectScan($officerA, $passValid['qr_payload'], 'CAMERA');
    $inspOutB = $c['gateScan']->inspectScan($officerB, $passValid['qr_payload'], 'USB_SCANNER');
    $t->assertEquals('ELIGIBLE_FOR_OUT', $inspOutA['status'], 'M-11: Same QR automatically detects INSIDE -> ELIGIBLE_FOR_OUT');
    $t->assertTrue($inspOutA['open_movement'] !== null, 'Open entry timestamp retrieved cleanly');

    // Flag exit discrepancy keeps visitor INSIDE
    $discRes = $c['gateScan']->flagExitDiscrepancy($officerA, $inspOutA['inspection_nonce'], 'Initial person discrepancy check');
    $t->assertEquals('EXIT_DISCREPANCY_LOGGED', $discRes['action'], 'M-11: Discrepancy logs failure without premature exit');
    $t->assertEquals(1, $c['scanHistory']->getGateDashboardStats(null)['live_campus_occupancy'], 'Discrepancy keeps occupancy inside');

    // Officer A scans again & confirms OUT
    $inspOutReal = $c['gateScan']->inspectScan($officerA, $passValid['qr_payload'], 'CAMERA');
    $confirmedOut = $c['gateScan']->confirmExit($officerA, $inspOutReal['inspection_nonce'], true, 'Exited cleanly');
    $t->assertEquals('EXIT_CONFIRMED', $confirmedOut['action'], 'M-11: Officer A confirms OUT cleanly');
    $t->assertEquals('COMPLETED', $confirmedOut['next_pass_status'], 'Single-visit pass marks COMPLETED upon OUT');
    $t->assertEquals(0, $c['scanHistory']->getGateDashboardStats(null)['live_campus_occupancy'], 'Live occupancy decrements to 0 on OUT');

    // Concurrent Officer B attempts duplicate OUT -> blocked & recorded FAILED
    $t->expectException(
        fn() => $c['gateScan']->confirmExit($officerB, $inspOutB['inspection_nonce'], true),
        RuntimeException::class,
        'Concurrency M-11: Simultaneous duplicate OUT rejected cleanly'
    );

    // Post-exit re-scan of completed single-visit pass rejected
    $scanAfterComplete = $c['gateScan']->inspectScan($officerA, $passValid['qr_payload'], 'CAMERA');
    $t->assertEquals('ALREADY_EXITED', $scanAfterComplete['rejection_code'], 'M-8: Completed single-visit pass cannot re-enter');

    // Test Configurable Re-entry Policy (allow_same_day_reentry = true)
    $pdo->exec("UPDATE system_settings SET setting_value = 'true' WHERE setting_key = 'pass.allow_same_day_reentry'");
    $passReentry = $issuePass('Reentry Visitor', '9800000020');
    $reIn1 = $c['gateScan']->inspectScan($officerA, $passReentry['qr_payload'], 'CAMERA');
    $c['gateScan']->confirmEntry($officerA, $reIn1['inspection_nonce'], true);
    $reOut1 = $c['gateScan']->inspectScan($officerA, $passReentry['qr_payload'], 'CAMERA');
    $reOut1Conf = $c['gateScan']->confirmExit($officerA, $reOut1['inspection_nonce'], true);
    $t->assertEquals('ACTIVE', $reOut1Conf['next_pass_status'], 'Configurable re-entry keeps pass ACTIVE after first OUT');
    $reIn2 = $c['gateScan']->inspectScan($officerB, $passReentry['pass_number'], 'MANUAL_PASS_NO');
    $t->assertEquals('ELIGIBLE_FOR_IN', $reIn2['status'], 'Re-entry pass allows second IN scan via manual Pass Number');
    $c['gateScan']->confirmEntry($officerB, $reIn2['inspection_nonce'], true);

    // ---------------------------------------------------------------------
    // TEST GROUP 5: M-12 Own Scan History Isolation & M-16 Admin Cross-View
    // ---------------------------------------------------------------------
    $histA = $c['scanHistory']->getOfficerScanHistory($officerA);
    $histB = $c['scanHistory']->getOfficerScanHistory($officerB);
    $allAdminHist = $c['scanHistory']->getAdminAllScanHistories();

    $onlyA = true;
    foreach ($histA as $row) {
        if ($row['officer_user_id'] !== $officerA['user_id']) {
            $onlyA = false;
        }
    }
    $t->assertTrue($onlyA && count($histA) > 0, 'M-12: Police Officer A sees strictly own scan records');
    $t->assertTrue(count($histB) === 3, 'M-12: Police Officer B sees strictly own scans (2 failed conflicts + 1 manual IN)');
    $t->assertEquals(count($histA) + count($histB), count($allAdminHist), 'M-16: Admin views union of all officers scan histories');

    // Horizontal IDOR attempt by Officer A requesting Officer B scans blocked (403)
    $t->expectException(
        fn() => $c['scanHistory']->getOfficerScanHistory($officerA, ['officer_id' => $officerB['user_id']]),
        AuthException::class,
        'M-12 IDOR: Police Officer A blocked (403) from viewing Officer B scans'
    );

    // ---------------------------------------------------------------------
    // TEST GROUP 6: M-15 Live Occupancy Missing-OUT Never Auto-Closes + Audited Correction
    // ---------------------------------------------------------------------
    $liveInside = $c['scanHistory']->getLiveCampusOccupancy();
    $t->assertEquals(1, count($liveInside), 'M-15: Live occupancy detects Reentry Visitor currently inside');
    $openMovId = (string) $liveInside[0]['movement_id'];

    $t->expectException(
        fn() => $c['scanHistory']->recordAuthorizedExitCorrection($adminUser, $openMovId, 'VISITOR_LEFT_WITHOUT_SCAN', 'bad', Security::utcNow()),
        InvalidArgumentException::class,
        'M-15: Rejects short justification on occupancy correction'
    );

    $corrRes = $c['scanHistory']->recordAuthorizedExitCorrection(
        $adminUser,
        $openMovId,
        'VISITOR_LEFT_WITHOUT_SCAN',
        'Verified via gate CCTV supervisor checklist after visitor departed.',
        Security::utcNow()
    );
    $t->assertEquals('MANUALLY_CLOSED', $corrRes['movement_status'], 'M-15: Authorized exit correction sets MANUALLY_CLOSED cleanly');
    $t->assertEquals(0, $c['scanHistory']->getGateDashboardStats(null)['live_campus_occupancy'], 'Live occupancy returns cleanly to 0 after correction');

    $auditGate = (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE event_category IN ('GATE_MOVEMENT', 'GATE_SECURITY', 'OCCUPANCY_CORRECTION')")->fetchColumn();
    $t->assertTrue($auditGate >= 5, 'M-21: Gate entries, exits, identity denials, and occupancy corrections audit logged');
} catch (Throwable $e) {
    $t->assertTrue(false, 'Unexpected fatal test error: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
} finally {
    $t->cleanup();
}

exit($t->summary($driverLabel ?? 'unknown'));
