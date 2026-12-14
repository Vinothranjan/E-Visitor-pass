# Deliverable 8: Database Test and Validation Plan (`evisitor_db`)

**Document ID:** `CVMS-P3-DEL-08`  
**Execution Safety Note:** All SQL validation scenarios below are wrapped in `BEGIN; ... ROLLBACK;` test transactions using synthetic placeholder identifiers (`TEST-*`) so zero real visitor records are persisted. Do not run against production without isolating a dedicated test schema/transaction.

---

## 1. Validation Coverage Matrix

| Test ID | Validation Objective | Schema Mechanism Tested | Expected Database Outcome |
| :--- | :--- | :--- | :--- |
| **`DBT-01`** | Foreign Key Integrity | `visitor_applications` -> `visitor_categories`, `visitor_persons` | Invalid FK UUID/ID fails with `SQLSTATE 23503` (`foreign_key_violation`). |
| **`DBT-02`** | Unique Constraints | `users.email`, `users.login_identifier`, `visitor_passes.pass_number`, `visitor_applications.reference_number` | Duplicate insert fails with `SQLSTATE 23505` (`unique_violation`). |
| **`DBT-03`** | Duplicate Active Pass Prevention | `uq_active_pass_per_application` partial unique index | Second `ACTIVE` pass for the same `application_id` fails (`23505`); re-issue succeeds ONLY after revoking/expiring prior pass. |
| **`DBT-04`** | Applicant vs. Litigant Separation | `chk_application_mode_person_separation` | `ON_BEHALF` application using the same `person_id` for Applicant and Actual Litigant fails (`23514` `check_violation`). |
| **`DBT-05`** | Unverified Manual Fallback Integrity | `chk_case_official_verification_integrity` | Setting `lookup_outcome = 'MANUAL_FALLBACK_UNAVAILABLE'` with `is_officially_verified = TRUE` fails (`23514`). |
| **`DBT-06`** | Full Aadhaar Storage Prevention | `trg_visitor_persons_aadhaar_mask`, `trg_ocr_jobs_aadhaar_mask` | Inserting `123456789012` or `1234-5678-9012` for `MASKED_AADHAAR` or OCR `extracted_masked_id` raises trigger exception (`P0001`). |
| **`DBT-07`** | Invalid Pass States & Dates | `chk_pass_dates`, `chk_pass_times`, `pass_status` check | `valid_until_date < valid_from_date` or unknown `pass_status` fails (`23514`). |
| **`DBT-08`** | Invalid Movement Transitions | `chk_movement_status_consistency`, `chk_movement_exit_order`, `chk_normal_exit_officer` | Setting `movement_status = 'EXITED'` with `exit_at < entry_at` or `exit_at IS NULL` or missing `exit_officer_user_id` fails (`23514`). |
| **`DBT-09`** | Duplicate `IN` / Concurrent Gate Scanning | `uq_open_campus_movement_per_pass` & `uq_open_campus_movement_per_person` + `FOR UPDATE` | Two concurrent transactions scanning the same pass for `IN` result in 1 commit and 1 `23505` / locked state rejection (`FAILED` scan logged). |
| **`DBT-10`** | Duplicate `OUT` Prevention & Failed Scan Isolation | `scan_logs` vs `campus_movements` | Scanning an already-exited pass records a `FAILED` row in `scan_logs` (`failure_reason_code` NOT NULL) with zero `campus_movements` change. |
| **`DBT-11`** | Police Scan-History Isolation (`M-12` vs `M-16`) | Application parameterized query + `idx_scan_logs_officer_time` | Officer A's query binds `WHERE officer_user_id = :officer_a` returning 0 rows belonging to Officer B; Admin query returns both. |
| **`DBT-12`** | Admin Audit Immutability & Privilege Separation (`M-21`) | `REVOKE UPDATE, DELETE` + `trg_audit_logs_immutable` | Any `UPDATE` or `DELETE` on `audit_logs`, `scan_logs`, `occupancy_corrections`, or `document_access_logs` fails cleanly. |
| **`DBT-13`** | Missing `OUT` Handling & Manual Correction (`M-15`) | `campus_movements` (`exit_at IS NULL`) + `occupancy_corrections` + `audit_logs` | Visitor stays counted inside across calendar dates; Admin manual closure preserves `entry_at`, sets `MANUALLY_CLOSED`, inserts `occupancy_corrections` and `audit_logs` atomically. |
| **`DBT-14`** | Pass Revocation & Application Approval Workflow | `visitor_applications` (`SUBMITTED` -> `UNDER_VERIFICATION` -> `APPROVED` -> `PASS_GENERATED`), `visitor_passes` (`ACTIVE` -> `REVOKED`) | State transitions recorded chronologically in `application_status_history` and `pass_status_history`; revoked pass blocks gate `IN`. |
| **`DBT-15`** | Document Privacy & Employee Mandatory Auth Doc | `employee_profiles.auth_document_id NOT NULL`, `documents.storage_relative_path`, `document_access_logs` | Employee profile cannot be created without valid `auth_document_id`; every document inspection writes `document_access_logs`. |

---

## 2. Sample PostgreSQL Validation Scripts (Safe Rollback Blocks)

### Scenario A — Applicant vs. Litigant Separation, Manual Fallback Guard & Aadhaar Masking (`DBT-04`, `DBT-05`, `DBT-06`)
```sql
BEGIN;

-- Test 1: Verify raw 12-digit Aadhaar is blocked by trigger for MASKED_AADHAAR
-- Expected: ERROR P0001 (Full 12-digit unmasked Aadhaar numbers cannot be persisted)
INSERT INTO visitor_persons (full_name, mobile_number, doc_type_id, gov_id_masked_number)
SELECT 'TEST PERSON', '9000000001', doc_type_id, '1234 5678 9012'
FROM document_types WHERE doc_type_code = 'MASKED_AADHAAR';

ROLLBACK;

BEGIN;

-- Test 2: Verify ON_BEHALF rejects identical Applicant and Actual Visitor person_id
WITH p AS (
    INSERT INTO visitor_persons (full_name, mobile_number, doc_type_id, gov_id_masked_number)
    SELECT 'TEST APPLICANT', '9000000002', doc_type_id, 'XXXX-XXXX-9012'
    FROM document_types WHERE doc_type_code = 'MASKED_AADHAAR'
    RETURNING person_id
)
INSERT INTO visitor_applications (
    reference_number, category_id, purpose_id, application_mode,
    applicant_person_id, actual_visitor_person_id, pass_holder_person_id,
    requested_visit_date, declaration_accepted
)
SELECT
    'TEST-REF-001',
    (SELECT category_id FROM visitor_categories WHERE category_code = 'LITIGANT'),
    (SELECT purpose_id FROM visit_purposes WHERE purpose_code = 'CASE_HEARING'),
    'ON_BEHALF',
    p.person_id, p.person_id, p.person_id,
    CURRENT_DATE, TRUE
FROM p;
-- Expected: ERROR 23514 violates check constraint "chk_application_mode_person_separation"

ROLLBACK;

BEGIN;

-- Test 3: Verify manual case fallback can never be marked officially verified
WITH p AS (
    INSERT INTO visitor_persons (full_name, mobile_number) VALUES ('TEST LITIGANT', '9000000003') RETURNING person_id
), app AS (
    INSERT INTO visitor_applications (
        reference_number, category_id, purpose_id, application_mode,
        applicant_person_id, actual_visitor_person_id, pass_holder_person_id,
        requested_visit_date, declaration_accepted
    )
    SELECT 'TEST-REF-002',
        (SELECT category_id FROM visitor_categories WHERE category_code = 'LITIGANT'),
        (SELECT purpose_id FROM visit_purposes WHERE purpose_code = 'CASE_HEARING'),
        'SELF', p.person_id, p.person_id, p.person_id, CURRENT_DATE, TRUE
    FROM p RETURNING application_id
)
INSERT INTO case_records (application_id, cnr_number, lookup_outcome, is_officially_verified)
SELECT application_id, 'TEST010000012026', 'MANUAL_FALLBACK_UNAVAILABLE', TRUE FROM app;
-- Expected: ERROR 23514 violates check constraint "chk_case_official_verification_integrity"

ROLLBACK;
```

### Scenario B — Concurrent Gate Scanning, Duplicate IN/OUT Prevention & Failed Scan Logging (`DBT-03`, `DBT-08`, `DBT-09`, `DBT-10`)
```sql
BEGIN;

-- Setup synthetic Police user, Visitor Person, Application, and Active Pass
INSERT INTO users (user_id, email, login_identifier, password_hash, full_name, account_status)
VALUES ('11111111-1111-1111-1111-111111111111', 'test.police@example.local', 'TEST-POL-01',
        '$argon2id$v=19$m=65536,t=4,p=1$syntheticplaceholderhashvalue0000000000', 'TEST OFFICER', 'ACTIVE');

INSERT INTO visitor_persons (person_id, full_name, mobile_number)
VALUES ('22222222-2222-2222-2222-222222222222', 'TEST VISITOR', '9000000099');

INSERT INTO visitor_applications (
    application_id, reference_number, category_id, purpose_id, application_mode,
    applicant_person_id, actual_visitor_person_id, pass_holder_person_id,
    requested_visit_date, workflow_status, declaration_accepted
) VALUES (
    '33333333-3333-3333-3333-333333333333', 'TEST-REF-PASS-01',
    (SELECT category_id FROM visitor_categories WHERE category_code = 'OTHERS_WITNESS'),
    (SELECT purpose_id FROM visit_purposes WHERE purpose_code = 'WITNESS_APPEARANCE'),
    'SELF', '22222222-2222-2222-2222-222222222222', '22222222-2222-2222-2222-222222222222',
    '22222222-2222-2222-2222-222222222222', CURRENT_DATE, 'PASS_GENERATED', TRUE
);

INSERT INTO visitor_passes (
    pass_id, application_id, pass_holder_person_id, pass_number, qr_token_hash,
    issuance_mode, valid_from_date, valid_until_date, valid_from_time, valid_until_time, pass_status
) VALUES (
    '44444444-4444-4444-4444-444444444444', '33333333-3333-3333-3333-333333333333',
    '22222222-2222-2222-2222-222222222222', 'CVP-TEST-0001',
    'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa',
    'AUTO_VALIDATED', CURRENT_DATE, CURRENT_DATE, '09:00:00', '18:00:00', 'ACTIVE'
);

-- Test 1: Second ACTIVE pass for same application must fail (DBT-03)
-- Expected if executed: ERROR 23505 on uq_active_pass_per_application

-- Test 2: First IN movement succeeds
INSERT INTO campus_movements (
    movement_id, pass_id, application_id, pass_holder_person_id,
    entry_gate_id, entry_officer_user_id, entry_identity_verified
) VALUES (
    '55555555-5555-5555-5555-555555555555', '44444444-4444-4444-4444-444444444444',
    '33333333-3333-3333-3333-333333333333', '22222222-2222-2222-2222-222222222222',
    (SELECT gate_id FROM campus_gates WHERE gate_code = 'GATE_MAIN_1'),
    '11111111-1111-1111-1111-111111111111', TRUE
);

-- Test 3: Duplicate IN attempt while exit_at IS NULL must fail (DBT-09)
-- Expected if executed: ERROR 23505 on uq_open_campus_movement_per_pass

-- Test 4: Verify live occupancy query detects visitor inside
SELECT COUNT(*) AS live_inside_count
FROM campus_movements
WHERE exit_at IS NULL AND pass_id = '44444444-4444-4444-4444-444444444444';
-- Expected: 1

-- Test 5: Failed scan logging requires failure_reason_code (DBT-10)
INSERT INTO scan_logs (
    pass_id, officer_user_id, gate_id, scan_input_mode,
    scanned_token_digest, attempted_action, scan_outcome, failure_reason_code
) VALUES (
    '44444444-4444-4444-4444-444444444444', '11111111-1111-1111-1111-111111111111',
    (SELECT gate_id FROM campus_gates WHERE gate_code = 'GATE_MAIN_1'), 'CAMERA',
    'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa',
    'ENTRY_IN', 'FAILED', 'DUPLICATE_IN_PREVENTED'
);

ROLLBACK;
```

### Scenario C — Audit Immutability & Missing-OUT Correction (`DBT-12`, `DBT-13`)
```sql
BEGIN;

INSERT INTO audit_logs (
    actor_role_code, event_category, action_type, target_entity_type, target_entity_id, outcome, reason
) VALUES (
    'ADMIN', 'OCCUPANCY_CORRECTION', 'OCCUPANCY_MANUAL_OUT', 'campus_movements', 'TEST-MOV-1', 'SUCCESS', 'Gate scanner failure'
);

-- Attempt prohibited UPDATE or DELETE
DELETE FROM audit_logs WHERE target_entity_id = 'TEST-MOV-1';
-- Expected: ERROR P0001 (Table "audit_logs" is append-only; UPDATE and DELETE operations are prohibited.)

ROLLBACK;
```

### Scenario D — Police Own Scan History vs. Admin Global Scan Oversight (`DBT-11`)
```sql
-- Police Portal query (M-12): parameter :auth_officer_id enforced from verified session
SELECT scan_id, pass_id, attempted_action, scan_outcome, failure_reason_code, scanned_at
FROM scan_logs
WHERE officer_user_id = :auth_officer_id
ORDER BY scanned_at DESC
LIMIT 50 OFFSET 0;

-- Admin Portal query (M-16): unfiltered or optional officer filter permitted only for ADMIN role
SELECT s.scan_id, u.full_name AS officer_name, pp.service_badge_number,
       g.gate_name, s.attempted_action, s.scan_outcome, s.failure_reason_code, s.scanned_at
FROM scan_logs s
JOIN users u ON u.user_id = s.officer_user_id
LEFT JOIN police_profiles pp ON pp.user_id = u.user_id
JOIN campus_gates g ON g.gate_id = s.gate_id
WHERE (:filter_officer_id::uuid IS NULL OR s.officer_user_id = :filter_officer_id::uuid)
ORDER BY s.scanned_at DESC
LIMIT 100 OFFSET 0;
```
