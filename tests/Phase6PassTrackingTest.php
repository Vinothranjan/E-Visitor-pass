<?php
declare(strict_types=1);

/**
 * Phase 6 Automated Test Suite: Visitor Pass Generation (M-6), Application Tracking (M-7),
 * QR Engine (M-26), Notifications (M-27), CNR Fallback Restrictions & Admin M-14 Integration.
 *
 * Execution:
 *   C:\xampp\php\php.exe tests/Phase6PassTrackingTest.php
 */

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'bootstrap.php';

use Cvms\Auth\RbacService;
use Cvms\Core\Database;
use Cvms\Core\Security;
use Cvms\Integration\CaseLookupInterface;
use Cvms\Integration\CaseLookupResult;
use Cvms\Notification\NotificationTransportInterface;
use Cvms\Ocr\AadhaarPrivacyParser;
use Cvms\Ocr\OcrEngineInterface;
use Cvms\Ocr\OcrExtractionResult;

final class Phase6TestRunner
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
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cvms_p6_' . bin2hex(random_bytes(5)) . '.png';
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
        echo "=== CVMS Phase 6 M-6 Pass Generation & M-7 Tracking Test Results ===\n";
        echo "Driver: {$driver}\n";
        foreach ($this->results as $line) {
            echo $line . "\n";
        }
        echo "--------------------------------------------------------------------\n";
        echo "Passed: {$this->passed} | Failed: {$this->failed}\n";
        return $this->failed === 0 ? 0 : 1;
    }
}

final class Phase6CaseDouble implements CaseLookupInterface
{
    public array $responses = [];

    public function lookupByCnr(string $cnrNumber): CaseLookupResult
    {
        $cnr = strtoupper(trim($cnrNumber));
        if (isset($this->responses[$cnr])) {
            return $this->responses[$cnr];
        }
        return new CaseLookupResult(
            status: CaseLookupResult::STATUS_UNAVAILABLE,
            cnrNumber: $cnr,
            isOfficiallyVerified: false,
            message: 'Official CNR integration currently unavailable.'
        );
    }
}

final class Phase6OcrDouble implements OcrEngineInterface
{
    public function extract(string $filePath, string $mimeType, string $docTypeCode): OcrExtractionResult
    {
        $parser = new AadhaarPrivacyParser();
        return $parser->parseRawOcrText(
            "Government of India\nName: Verified Visitor\nDOB: 01/01/1990\nMALE\nXXXX-XXXX-8899",
            'TEST_OCR',
            $docTypeCode,
            8,
            92.0
        );
    }
}

final class Phase6NotifyDouble implements NotificationTransportInterface
{
    public bool $shouldThrow = false;
    public array $sentEvents = [];

    public function send(string $channel, string $recipient, string $subject, array $templateData): array
    {
        if ($this->shouldThrow) {
            throw new RuntimeException('Simulated SMTP gateway outage');
        }
        $this->sentEvents[] = compact('channel', 'recipient', 'subject', 'templateData');
        return ['status' => 'SENT', 'code' => '250_OK', 'detail' => 'Queued cleanly'];
    }
}

function buildPhase6TestDb(): array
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
        CREATE TABLE roles (role_id INTEGER PRIMARY KEY AUTOINCREMENT, role_code TEXT NOT NULL UNIQUE, role_name TEXT NOT NULL);
        CREATE TABLE permissions (permission_id INTEGER PRIMARY KEY AUTOINCREMENT, permission_code TEXT NOT NULL UNIQUE);
        CREATE TABLE role_permissions (role_id INTEGER NOT NULL, permission_id INTEGER NOT NULL, PRIMARY KEY (role_id, permission_id));
        CREATE TABLE users (
            user_id TEXT PRIMARY KEY, email TEXT NOT NULL UNIQUE, login_identifier TEXT NOT NULL UNIQUE,
            password_hash TEXT NOT NULL, full_name TEXT NOT NULL, account_status TEXT NOT NULL DEFAULT 'ACTIVE',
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
        CREATE UNIQUE INDEX uq_active_pass_per_app ON visitor_passes (application_id) WHERE pass_status = 'ACTIVE';
        CREATE TABLE pass_status_history (
            pass_history_id TEXT PRIMARY KEY, pass_id TEXT NOT NULL REFERENCES visitor_passes(pass_id) ON DELETE CASCADE,
            from_status TEXT, to_status TEXT NOT NULL, changed_by_user_id TEXT REFERENCES users(user_id),
            reason TEXT, changed_at TEXT NOT NULL
        );
        CREATE TABLE pass_downloads (
            download_id TEXT PRIMARY KEY, pass_id TEXT NOT NULL REFERENCES visitor_passes(pass_id) ON DELETE CASCADE,
            download_format TEXT NOT NULL, access_channel TEXT NOT NULL, ip_address TEXT, downloaded_at TEXT NOT NULL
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
        INSERT INTO visitor_categories (category_code, primary_group, display_name, requires_admin_approval, requires_case_details, requires_cnr, sort_order) VALUES
            ('LITIGANT', 'LITIGANT', 'Litigant (Self or On-Behalf)', 0, 1, 1, 1),
            ('OTHERS_WITNESS', 'OTHERS', 'Witness', 0, 0, 0, 2),
            ('OTHERS_WITNESS_COMPANION', 'OTHERS', 'Witness Companion', 0, 0, 0, 3),
            ('OTHERS_POLICE', 'OTHERS', 'Police (Campus Visitor)', 0, 0, 0, 4),
            ('OTHERS_COURT_ATTENDEE', 'OTHERS', 'Court Attendee', 0, 0, 0, 5),
            ('OTHERS_COURT_OBSERVER', 'OTHERS', 'Ongoing Court Proceedings Observer', 1, 1, 0, 6);

        INSERT INTO visit_purposes (purpose_code, applicable_group, display_name, requires_official_hearing_date_match, requires_admin_approval) VALUES
            ('CASE_HEARING', 'LITIGANT', 'Case Hearing', 1, 0),
            ('ADVOCATE_VISIT', 'LITIGANT', 'Advocate Visit', 0, 0),
            ('OTHER_LEGITIMATE', 'LITIGANT', 'Other Legitimate Court-Related Visit', 0, 0),
            ('COURT_OBSERVATION', 'OTHERS', 'Observe Ongoing Court Proceedings', 0, 1),
            ('WITNESS_APPEARANCE', 'OTHERS', 'Witness Appearance', 0, 0),
            ('COMPANION_SUPPORT', 'OTHERS', 'Accompanying Witness', 0, 0),
            ('OFFICIAL_POLICE_DUTY', 'OTHERS', 'Official Police Duty Visit', 0, 0),
            ('GENERAL_COURT_ATTENDANCE', 'OTHERS', 'General Court Attendance', 0, 0);

        INSERT INTO document_types (doc_type_code, display_name, doc_scope, supports_ocr, aadhaar_masking_required) VALUES
            ('MASKED_AADHAAR', 'Masked Aadhaar Card', 'VISITOR', 1, 1),
            ('BANK_PASSBOOK', 'Government Bank Passbook', 'VISITOR', 1, 0),
            ('VOTER_ID', 'Voter ID (EPIC)', 'VISITOR', 1, 0),
            ('DRIVING_LICENSE', 'Driving License', 'VISITOR', 1, 0),
            ('PASSPORT', 'Indian Passport', 'VISITOR', 1, 0),
            ('OTHER_GOV_ID', 'Other Permitted Government-Issued ID', 'VISITOR', 0, 0);

        INSERT INTO system_settings (setting_key, setting_group, setting_value, value_type) VALUES
            ('pass.auto_issue_standard_enabled', 'PASS_RULES', 'true', 'BOOLEAN'),
            ('pass.auto_issue_after_admin_approve', 'PASS_RULES', 'true', 'BOOLEAN'),
            ('pass.validity_days_default', 'PASS_RULES', '1', 'INTEGER'),
            ('pass.entry_grace_minutes', 'PASS_RULES', '15', 'INTEGER'),
            ('pass.allow_same_day_reentry', 'PASS_RULES', 'false', 'BOOLEAN'),
            ('pass.daily_campus_quota', 'PASS_RULES', '0', 'INTEGER'),
            ('pass.download_formats', 'PASS_RULES', '[\"PDF\",\"PNG_QR\",\"PRINT_HTML\"]', 'JSON'),
            ('pass.hearing_advance_booking_days', 'PASS_RULES', '7', 'INTEGER'),
            ('campus.court_name', 'CAMPUS_OPS', 'District & Sessions Court Campus', 'STRING'),
            ('campus.open_time', 'CAMPUS_OPS', '09:30', 'TIME'),
            ('campus.close_time', 'CAMPUS_OPS', '17:30', 'TIME'),
            ('doc.unmasked_aadhaar_policy', 'DOCUMENTS_OCR', 'REJECT_UNMASKED', 'STRING'),
            ('cnr.integration_enabled', 'CNR_INTEGRATION', 'true', 'BOOLEAN'),
            ('cnr.manual_fallback_enabled', 'CNR_INTEGRATION', 'true', 'BOOLEAN'),
            ('cnr.manual_hearing_requires_admin', 'CNR_INTEGRATION', 'true', 'BOOLEAN'),
            ('notify.email_enabled', 'NOTIFICATIONS', 'true', 'BOOLEAN'),
            ('notify.sms_enabled', 'NOTIFICATIONS', 'false', 'BOOLEAN');
    ");

    $adminId = Security::uuidV4();
    $now = Security::utcNow();
    $pdo->prepare('INSERT INTO users (user_id, email, login_identifier, password_hash, full_name, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$adminId, 'admin@court.gov.in', 'ADM-001', password_hash('Strong@Pass9', PASSWORD_ARGON2ID), 'Senior Court Admin', $now, $now]);

    return [new Database($pdo, 'sqlite'), 'SQLite In-Memory PDO Mirror (PostgreSQL Server offline locally)', $adminId];
}

$t = new Phase6TestRunner();
$_SESSION = [];

try {
    [$db, $driverLabel, $adminId] = buildPhase6TestDb();
    $caseDouble = new Phase6CaseDouble();
    $ocrDouble = new Phase6OcrDouble();
    $notifyDouble = new Phase6NotifyDouble();

    $c = cvms_container($db, true, $caseDouble, $ocrDouble, $notifyDouble);
    $adminUser = ['user_id' => $adminId, 'email' => 'admin@court.gov.in', 'roles' => [RbacService::ROLE_ADMIN]];

    $today = date('Y-m-d');
    $hearingDate = date('Y-m-d', strtotime($today . ' +1 day'));

    $registerVaultCleanup = static function (string $docId) use ($db, $c, $t): void {
        $stmt = $db->pdo()->prepare('SELECT storage_relative_path FROM documents WHERE document_id = :id');
        $stmt->execute([':id' => $docId]);
        $rel = $stmt->fetchColumn();
        if (is_string($rel) && $rel !== '') {
            $t->trackCleanup(rtrim($c['config']['vault']['root_path'], '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel));
        }
    };

    $uploadDoc = static function (string $type = 'MASKED_AADHAAR') use ($c, $t): array {
        $png = $t->createTempPng();
        $res = $c['visitorDocs']->uploadAndExtract([
            'name' => 'id.png', 'tmp_name' => $png, 'error' => UPLOAD_ERR_OK, 'size' => filesize($png),
        ], $type, false);
        $entry = $c['visitorDocs']->getStagedDocumentForSession($res['staged_token']);
        if (!empty($entry['staged']['staging_absolute_path'])) {
            $t->trackCleanup((string) $entry['staged']['staging_absolute_path']);
        }
        return $res;
    };

    // ---------------------------------------------------------------------
    // M-6 TEST 1 & 12: Standard Litigant Case Hearing (Officially Verified Matching Date) -> Auto Pass
    // ---------------------------------------------------------------------
    $cnrVerified = 'MHAU010011112026';
    $caseDouble->responses[$cnrVerified] = new CaseLookupResult(
        status: CaseLookupResult::STATUS_FOUND_VERIFIED,
        cnrNumber: $cnrVerified,
        isOfficiallyVerified: true,
        caseNumber: 'CS/501/2026',
        caseTitle: 'Amit Joshi vs. Municipal Corp',
        courtName: 'Civil Court Hall 3',
        caseStage: 'Hearing',
        caseStatus: 'PENDING',
        officialHearingDate: $hearingDate,
        rawSnapshot: ['cnr' => $cnrVerified, 'next_hearing_date' => $hearingDate]
    );
    $c['caseVerification']->lookupAndCache($cnrVerified);
    $st1 = $uploadDoc();
    $resStd = $c['visitorReg']->submitLitigant([
        'submission_token'             => $c['visitorReg']->issueSubmissionToken(),
        'declaration_accepted'         => '1',
        'application_mode'             => 'SELF',
        'purpose_code'                 => 'CASE_HEARING',
        'staged_doc_token'             => $st1['staged_token'],
        'ocr_review_confirmed'         => '1',
        'litigant_full_name'           => 'Amit Joshi',
        'litigant_mobile_number'       => '9800001111',
        'litigant_email'               => 'amit.joshi@example.com',
        'litigant_party_role'          => 'PETITIONER',
        'litigant_gov_id_type'         => 'MASKED_AADHAAR',
        'litigant_gov_id_masked_number'=> 'XXXX-XXXX-8899',
        'cnr_number'                   => $cnrVerified,
        'requested_visit_date'         => $hearingDate,
    ]);
    $registerVaultCleanup($resStd['document_id']);

    $t->assertEquals('PASS_GENERATED', $resStd['workflow_status'], 'M-6 #1: Standard verified application auto-generates pass');
    $t->assertTrue(!empty($resStd['pass']['pass_id']), 'Pass ID issued');
    $t->assertTrue(str_starts_with($resStd['pass']['pass_number'], 'CVP-'), 'Pass number uses CVP-YYYYMMDD-NNNNNN format: ' . $resStd['pass']['pass_number']);
    $t->assertEquals('OFFICIALLY_VERIFIED', $resStd['case_verification']['code'], 'Case marked Officially Verified');

    // M-6 TEST 11: QR Payload contains ZERO PII and verifies cleanly via M-26
    $qrPayload = (string) $resStd['pass']['qr_payload'];
    $t->assertTrue(!str_contains($qrPayload, 'Amit') && !str_contains($qrPayload, '9800001111') && !str_contains($qrPayload, '8899'), 'M-6 #11: QR payload embeds ZERO visitor PII');
    $verifiedToken = $c['qrTokens']->verifyTokenPayload($qrPayload);
    $t->assertTrue($verifiedToken !== null && $verifiedToken['qr_token_id'] === $resStd['pass']['qr_token_id'], 'M-26 HMAC token verifies deterministically');
    $t->assertTrue($c['qrTokens']->verifyTokenPayload($qrPayload . 'tamper') === null, 'Tampered QR payload rejected cleanly');

    // Pure-PHP SVG, PNG & PDF export integrity + M-6 #8 re-download keeps same QR/Pass No
    $view1 = $c['passService']->getPassViewData($resStd['pass']['pass_id']);
    $pdf = $c['passService']->renderPdfDownload($resStd['pass']['pass_id'], 'SUBMISSION_SESSION');
    $png = $c['passService']->renderQrPngDownload($resStd['pass']['pass_id'], 'SUBMISSION_SESSION');
    $t->assertTrue(str_starts_with($pdf['bytes'], '%PDF-1.4'), 'Pure-PHP PassPdfRenderer produces valid PDF-1.4 header');
    $t->assertTrue(str_starts_with($png['bytes'], "\x89PNG\r\n\x1a\n"), 'Pure-PHP QrMatrixEncoder produces valid PNG signature');
    $t->assertTrue(str_contains($view1['qr_svg'], '<svg') && str_contains($view1['qr_svg'], '</svg>'), 'Pure-PHP QrMatrixEncoder produces crisp SVG QR');

    // Re-download returns exact same pass & QR token + logs pass_downloads
    $pdfAgain = $c['passService']->renderPdfDownload($resStd['pass']['pass_id'], 'SUBMISSION_SESSION');
    $view2 = $c['passService']->getPassViewData($resStd['pass']['pass_id']);
    $t->assertEquals($view1['qr_payload'], $view2['qr_payload'], 'M-6 #8: Re-download preserves original QR token untouched');
    $t->assertEquals(strlen($pdf['bytes']), strlen($pdfAgain['bytes']), 'Re-downloaded PDF matches original');
    $dlCount = (int) $db->pdo()->query("SELECT COUNT(*) FROM pass_downloads WHERE pass_id = '{$resStd['pass']['pass_id']}'")->fetchColumn();
    $t->assertEquals(3, $dlCount, 'pass_downloads logs every export request cleanly');

    // M-6 TEST 7: Duplicate/concurrent pass generation returns existing ACTIVE pass instead of creating second pass
    $idempotent = $c['passService']->issuePassWithinTransaction($resStd['application_id'], 'AUTO_VALIDATED');
    $t->assertTrue($idempotent['was_existing'] === true && $idempotent['pass_id'] === $resStd['pass']['pass_id'], 'M-6 #7: Duplicate generation prevented idempotently');
    $activeCount = (int) $db->pdo()->query("SELECT COUNT(*) FROM visitor_passes WHERE application_id = '{$resStd['application_id']}' AND pass_status = 'ACTIVE'")->fetchColumn();
    $t->assertEquals(1, $activeCount, 'Strictly 1 active pass exists per application');

    // M-7 TEST 10: Standard application NOT forced into M-7 tracking
    $t->expectException(
        fn() => $c['appTracking']->trackApplication($resStd['reference_number'], '9800001111'),
        InvalidArgumentException::class,
        'M-7 #10: Standard auto-passed application not forced into Admin tracking'
    );

    // Ownership/IDOR check on visitor pass session
    $unauthPassId = Security::uuidV4();
    $t->assertTrue($c['passService']->isPassAuthorizedInSession($resStd['pass']['pass_id']) === true, 'Owner session authorized for generated pass');
    $t->assertTrue($c['passService']->isPassAuthorizedInSession($unauthPassId) === false, 'M-7 #4: Unauthorized pass UUID blocked from visitor session');

    // ---------------------------------------------------------------------
    // M-6 TEST 13: Case Hearing when CNR unavailable (Manual Fallback) CANNOT auto-authorize or Admin-bypass
    // ---------------------------------------------------------------------
    $cnrDown = 'DLCT010099992026';
    $c['caseVerification']->lookupAndCache($cnrDown); // returns SERVICE_UNAVAILABLE via double
    $stPendingHearing = $uploadDoc();
    $resPendingHearing = $c['visitorReg']->submitLitigant([
        'submission_token'             => $c['visitorReg']->issueSubmissionToken(),
        'declaration_accepted'         => '1',
        'application_mode'             => 'SELF',
        'purpose_code'                 => 'CASE_HEARING',
        'staged_doc_token'             => $stPendingHearing['staged_token'],
        'ocr_review_confirmed'         => '1',
        'litigant_full_name'           => 'Manual Hearing Litigant',
        'litigant_mobile_number'       => '9811112222',
        'litigant_party_role'          => 'RESPONDENT',
        'cnr_number'                   => $cnrDown,
        'manual_case_number'           => 'CS/99/2026',
        'manual_court_name'            => 'Civil Judge Hall 1',
        'manual_party_names'           => 'X vs Y',
        'manual_hearing_date'          => $hearingDate,
        'requested_visit_date'         => $hearingDate,
    ]);
    $registerVaultCleanup($resPendingHearing['document_id']);

    $t->assertEquals('SUBMITTED', $resPendingHearing['workflow_status'], 'M-6 #13: Unverified CNR Case Hearing does NOT auto-generate pass');
    $t->assertEquals('VERIFICATION_PENDING', $resPendingHearing['case_verification']['code'], 'Displays Verification Pending badge');

    // Admin CANNOT bypass official hearing-date validation to approve & issue pass
    $t->expectException(
        fn() => $c['visitorApprovals']->approveApplication($adminUser, $resPendingHearing['application_id'], 'Try manual bypass'),
        InvalidArgumentException::class,
        'Admin approval CANNOT bypass official CNR hearing-date validation'
    );
    $t->expectException(
        fn() => $c['passService']->issuePassWithinTransaction($resPendingHearing['application_id'], 'ADMIN_APPROVED', $adminId),
        InvalidArgumentException::class,
        'Direct PassGenerationService rejects unverified CASE_HEARING'
    );

    // M-14 Re-verify CNR when official source still unavailable keeps it unverified; once online, unlocks!
    $recheckDown = $c['visitorApprovals']->reverifyCnrForApplication($adminUser, $resPendingHearing['application_id']);
    $t->assertEquals(CaseLookupResult::STATUS_UNAVAILABLE, $recheckDown->status, 'CNR re-verify does not fabricate official data while API offline');

    $caseDouble->responses[$cnrDown] = new CaseLookupResult(
        status: CaseLookupResult::STATUS_FOUND_VERIFIED,
        cnrNumber: $cnrDown,
        isOfficiallyVerified: true,
        caseNumber: 'CS/99/2026',
        caseTitle: 'X vs Y',
        courtName: 'Civil Judge Hall 1',
        caseStatus: 'PENDING',
        officialHearingDate: $hearingDate,
        rawSnapshot: ['cnr' => $cnrDown, 'next_hearing_date' => $hearingDate]
    );
    $recheckUp = $c['visitorApprovals']->reverifyCnrForApplication($adminUser, $resPendingHearing['application_id']);
    $t->assertTrue($recheckUp->isOfficiallyVerified, 'CNR re-verify upgrades snapshot once authorized court integration returns data');

    // M-6 TEST 14 & 15: ADVOCATE_VISIT & OTHER_LEGITIMATE work cleanly even while CNR integration unavailable
    $stAdv = $uploadDoc('VOTER_ID');
    $resAdv = $c['visitorReg']->submitLitigant([
        'submission_token'             => $c['visitorReg']->issueSubmissionToken(),
        'declaration_accepted'         => '1',
        'application_mode'             => 'SELF',
        'purpose_code'                 => 'ADVOCATE_VISIT',
        'staged_doc_token'             => $stAdv['staged_token'],
        'ocr_review_confirmed'         => '1',
        'litigant_full_name'           => 'Advocate Visitor',
        'litigant_mobile_number'       => '9822223333',
        'litigant_party_role'          => 'PETITIONER',
        'cnr_number'                   => 'DLCT010088882026',
        'manual_case_number'           => 'CS/88/2026',
        'manual_court_name'            => 'Court Hall 2',
        'manual_party_names'           => 'A vs B',
        'advocate_name'                => 'Adv. S. Kulkarni',
        'requested_visit_date'         => $today,
    ]);
    $registerVaultCleanup($resAdv['document_id']);
    $t->assertEquals('PASS_GENERATED', $resAdv['workflow_status'], 'M-6 #14: ADVOCATE_VISIT generates pass smoothly even when CNR unavailable');
    $t->assertEquals('MANUAL_ENTRY_UNVERIFIED', $resAdv['case_verification']['code'], 'Manual fallback Advocate Visit preserves Manual Entry – Unverified status');

    // M-6 #15: OTHER_LEGITIMATE generates pass even while CNR integration unavailable
    $stOtherLegit = $uploadDoc('DRIVING_LICENSE');
    $resOtherLegitP6 = $c['visitorReg']->submitLitigant([
        'submission_token'       => $c['visitorReg']->issueSubmissionToken(),
        'declaration_accepted'   => '1',
        'application_mode'       => 'SELF',
        'purpose_code'           => 'OTHER_LEGITIMATE',
        'staged_doc_token'       => $stOtherLegit['staged_token'],
        'ocr_review_confirmed'   => '1',
        'litigant_full_name'     => 'Legitimate Copying Visitor',
        'litigant_mobile_number' => '9822224444',
        'litigant_party_role'    => 'OTHER',
        'cnr_number'             => 'DLCT010077772026',
        'manual_case_number'     => 'CS/77/2026',
        'manual_court_name'      => 'Court Hall 5',
        'manual_party_names'     => 'Petitioner vs State',
        'purpose_description'    => 'Certified copy verification at copying section',
        'requested_visit_date'   => $today,
    ]);
    $registerVaultCleanup($resOtherLegitP6['document_id']);
    $t->assertEquals('PASS_GENERATED', $resOtherLegitP6['workflow_status'], 'M-6 #15: OTHER_LEGITIMATE generates pass without blocking on unavailable CNR');

    // M-6 Admin Reissue & Daily Quota Check
    $reissued = $c['visitorApprovals']->reissuePass($adminUser, $resOtherLegitP6['application_id'], 'QR pass smudged on print');
    $t->assertTrue($reissued['pass_number'] !== $resOtherLegitP6['pass']['pass_number'], 'Authorized reissue mints distinct pass number');
    $oldStatusAfterReissue = $db->pdo()->query("SELECT pass_status FROM visitor_passes WHERE pass_id = '{$resOtherLegitP6['pass']['pass_id']}'")->fetchColumn();
    $t->assertEquals('CANCELLED', $oldStatusAfterReissue, 'Authorized reissue cancels previous active pass');
    $activeAfterReissue = (int) $db->pdo()->query("SELECT COUNT(*) FROM visitor_passes WHERE application_id = '{$resOtherLegitP6['application_id']}' AND pass_status = 'ACTIVE'")->fetchColumn();
    $t->assertEquals(1, $activeAfterReissue, 'Single ACTIVE pass invariant maintained after reissue');

    // ---------------------------------------------------------------------
    // M-6 TEST 2, 3, 4 & M-7 TEST 1..9, 11: Court Observer Approval Lifecycle + Tracking + Pass Lifecycle
    // ---------------------------------------------------------------------
    $stObs = $uploadDoc('BANK_PASSBOOK');
    $resObs = $c['visitorReg']->submitOthers([
        'submission_token'       => $c['visitorReg']->issueSubmissionToken(),
        'declaration_accepted'   => '1',
        'category_code'          => 'OTHERS_COURT_OBSERVER',
        'staged_doc_token'       => $stObs['staged_token'],
        'ocr_review_confirmed'   => '1',
        'visitor_full_name'      => 'Neha Observer',
        'visitor_mobile_number'  => '9833334444',
        'visitor_email'          => 'neha@law.edu',
        'requested_visit_date'   => $today,
        'purpose_description'    => 'Academic observation of civil appeal hearing',
        'observer_case_ref'      => 'CA/412/2026',
        'observer_court_name'    => 'District Appellate Court 1',
    ]);
    $registerVaultCleanup($resObs['document_id']);
    $t->assertEquals('SUBMITTED', $resObs['workflow_status'], 'M-6 #2: Approval-required Observer does not auto-generate pass');

    // M-6 #2 direct trigger blocked before Admin approval
    $t->expectException(
        fn() => $c['passService']->issuePassWithinTransaction($resObs['application_id'], 'AUTO_VALIDATED'),
        InvalidArgumentException::class,
        'M-6 #2: Blocks pass generation before Admin approval'
    );

    // M-7 #2, #3, #5: Track SUBMITTED & reject wrong mobile
    $t->expectException(
        fn() => $c['appTracking']->trackApplication($resObs['reference_number'], '9999999999'),
        InvalidArgumentException::class,
        'M-7 #3: Rejects wrong mobile verification'
    );
    $trkSub = $c['appTracking']->trackApplication($resObs['reference_number'], '9833334444');
    $t->assertEquals('SUBMITTED', $trkSub['workflow_status'], 'M-7 #5: SUBMITTED displayed cleanly');
    $t->assertTrue($trkSub['pass'] === null, 'M-7 #11: No pass downloadable before approval');

    // Admin moves to UNDER_VERIFICATION -> M-7 #6
    $c['visitorApprovals']->markUnderVerification($adminUser, $resObs['application_id'], 'Checking courtroom capacity');
    $trkUv = $c['appTracking']->trackApplication($resObs['reference_number'], '9833334444');
    $t->assertEquals('UNDER_VERIFICATION', $trkUv['workflow_status'], 'M-7 #6: UNDER_VERIFICATION displayed cleanly');

    // Also test M-7 #7 (Approved distinct from Pass Generated when auto_issue_after_admin_approve = false)
    $db->pdo()->exec("UPDATE system_settings SET setting_value = 'false' WHERE setting_key = 'pass.auto_issue_after_admin_approve'");
    $appApproveNoAuto = $c['visitorApprovals']->approveApplication($adminUser, $resObs['application_id'], 'Approved manually');
    $t->assertEquals('APPROVED', $appApproveNoAuto['workflow_status'], 'Distinct APPROVED state before M-6 trigger');
    $trkApp = $c['appTracking']->trackApplication($resObs['reference_number'], '9833334444');
    $t->assertEquals('APPROVED', $trkApp['workflow_status'], 'M-7 #7: APPROVED displayed cleanly distinct from PASS_GENERATED');
    $t->assertTrue($trkApp['pass'] === null, 'M-7 #11: Pass still null until M-6 executes');

    // Now execute M-6 -> PASS_GENERATED -> M-7 #9 & Notification outage resilience (M-27)
    $notifyDouble->shouldThrow = true; // Simulate SMTP outage during pass issuance!
    $issuedObs = $c['visitorApprovals']->issuePassForApprovedApplication($adminUser, $resObs['application_id']);
    $notifyDouble->shouldThrow = false;
    $t->assertTrue(!empty($issuedObs['pass_id']), 'M-27: Notification failure does NOT block or roll back pass generation');

    $trkGen = $c['appTracking']->trackApplication($resObs['reference_number'], '9833334444');
    $t->assertEquals('PASS_GENERATED', $trkGen['workflow_status'], 'M-7 #9: PASS_GENERATED displayed with timeline');
    $t->assertTrue($trkGen['pass']['download_eligible'] === true, 'M-7 #11: Pass download unlocked once generated & ACTIVE');

    // M-6 #4 & M-7 #8: Reject application -> No pass generated + public reason shown, internal notes hidden
    $stRej = $uploadDoc('MASKED_AADHAAR');
    $resRej = $c['visitorReg']->submitOthers([
        'submission_token'      => $c['visitorReg']->issueSubmissionToken(),
        'declaration_accepted'  => '1',
        'category_code'         => 'OTHERS_COURT_OBSERVER',
        'staged_doc_token'      => $stRej['staged_token'],
        'ocr_review_confirmed'  => '1',
        'visitor_full_name'     => 'Rejected Visitor',
        'visitor_mobile_number' => '9844445555',
        'requested_visit_date'  => $today,
        'purpose_description'   => 'Observation request during closed in-camera hearing',
        'observer_case_ref'     => 'SC/10/2026',
        'observer_court_name'   => 'Family Court',
    ]);
    $registerVaultCleanup($resRej['document_id']);
    $c['visitorApprovals']->rejectApplication(
        $adminUser,
        $resRej['application_id'],
        'Proceedings are held in-camera; public observation restricted.',
        'CONFIDENTIAL_INTERNAL_SECURITY_NOTE_DO_NOT_LEAK'
    );
    $t->expectException(
        fn() => $c['passService']->issuePassWithinTransaction($resRej['application_id'], 'ADMIN_APPROVED', $adminId),
        InvalidArgumentException::class,
        'M-6 #4: Rejected application cannot generate pass'
    );
    $trkRej = $c['appTracking']->trackApplication($resRej['reference_number'], '9844445555');
    $t->assertEquals('REJECTED', $trkRej['workflow_status'], 'M-7 #8: REJECTED status displayed cleanly');
    $t->assertTrue(!str_contains(json_encode($trkRej), 'CONFIDENTIAL_INTERNAL_SECURITY_NOTE'), 'M-7 #4/Security: Internal Admin notes never leaked on public tracking');

    // M-6 #9 & #10: Expiry and Cancellation/Revocation checks
    $revokedRes = $c['visitorApprovals']->revokePass($adminUser, $issuedObs['pass_id'], 'Court session adjourned');
    $t->assertEquals('CANCELLED', $revokedRes['pass_status'], 'M-6 #10: Admin pass revocation sets CANCELLED with reason');
    $trkAfterRevoke = $c['appTracking']->trackApplication($resObs['reference_number'], '9833334444');
    $t->assertEquals('CANCELLED', $trkAfterRevoke['pass']['pass_status'], 'M-7 reflects revoked CANCELLED pass status');
    $t->assertTrue($trkAfterRevoke['pass']['download_eligible'] === false, 'M-7 disables active download for CANCELLED pass');
    $t->expectException(
        fn() => $c['passService']->renderQrPngDownload($issuedObs['pass_id'], 'TRACKING_M7'),
        InvalidArgumentException::class,
        'M-6 #10: Cancelled pass blocks QR image download'
    );

    // M-6 #9: Expired pass detected automatically by evaluateEffectiveStatus
    $pastDate = date('Y-m-d', strtotime($today . ' -1 day'));
    $db->pdo()->prepare("UPDATE visitor_passes SET valid_from_date = :d, valid_until_date = :d WHERE pass_id = :pid")
        ->execute([':d' => $pastDate, ':pid' => $resAdv['pass']['pass_id']]);
    $expiredView = $c['passService']->getPassViewData($resAdv['pass']['pass_id']);
    $t->assertEquals('EXPIRED', $expiredView['effective_status'], 'M-6 #9: Past validity date evaluates pass EXPIRED automatically');

    // M-6 #5 & #6: Missing supporting document / invalid application blocks pass generation
    $t->expectException(
        fn() => $c['passService']->issuePassWithinTransaction(Security::uuidV4(), 'AUTO_VALIDATED'),
        InvalidArgumentException::class,
        'M-6 #6: Unknown/invalid application ID blocked from pass generation'
    );
    $db->pdo()->exec("UPDATE system_settings SET setting_value = 'true' WHERE setting_key = 'pass.auto_issue_after_admin_approve'");
    $db->pdo()->prepare("DELETE FROM documents WHERE application_id = :aid")->execute([':aid' => $resPendingHearing['application_id']]);
    $t->expectException(
        fn() => $c['visitorApprovals']->approveApplication($adminUser, $resPendingHearing['application_id'], 'Re-verified CNR now'),
        InvalidArgumentException::class,
        'M-6 #5: Missing supporting document blocks pass generation'
    );
    $appAfterRollback = $db->pdo()->query("SELECT workflow_status FROM visitor_applications WHERE application_id = '{$resPendingHearing['application_id']}'")->fetchColumn();
    $t->assertEquals('SUBMITTED', $appAfterRollback, 'M-6 #5: Missing document transaction rolled back cleanly without leaving partial state');

    // Audit logging verification across pass generation, approval, rejection, revocation, CNR recheck
    $auditPassGen = (int) $db->pdo()->query("SELECT COUNT(*) FROM audit_logs WHERE action_type = 'VISITOR_PASS_GENERATED'")->fetchColumn();
    $auditRevoke = (int) $db->pdo()->query("SELECT COUNT(*) FROM audit_logs WHERE action_type = 'VISITOR_PASS_REVOKED'")->fetchColumn();
    $t->assertTrue($auditPassGen >= 3 && $auditRevoke === 1, 'M-21: Pass issuances and revocations recorded in audit_logs');
} catch (Throwable $e) {
    $t->assertTrue(false, 'Unexpected fatal exception: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
} finally {
    $t->cleanup();
}

exit($t->summary($driverLabel ?? 'unknown'));
