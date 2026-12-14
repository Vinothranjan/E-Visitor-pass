-- ============================================================================
-- Court Visitor Management System (CVMS)
-- Complete PostgreSQL Schema (Phase 3 Deliverable 4)
-- Target Database: evisitor_db (PostgreSQL 13+)
--
-- EXECUTION NOTE:
--   1. Create database in pgAdmin/psql if not yet created:
--        CREATE DATABASE evisitor_db ENCODING 'UTF8';
--   2. Connect to evisitor_db and execute this script inside a transaction.
--   3. No fake visitor or admin user credentials are seeded here.
--      Only configurable system lookup tables & default settings are populated.
-- ============================================================================

BEGIN;

SET client_encoding = 'UTF8';
SET standard_conforming_strings = on;
SET TIME ZONE 'UTC';

-- ============================================================================
-- SECTION 1: IDENTITY, RBAC & SESSION MANAGEMENT (M-8, M-18, M-19, M-23)
-- ============================================================================

CREATE TABLE roles (
    role_id          SMALLSERIAL  PRIMARY KEY,
    role_code        VARCHAR(40)  NOT NULL UNIQUE,
    role_name        VARCHAR(100) NOT NULL,
    description      TEXT,
    is_system_locked BOOLEAN      NOT NULL DEFAULT FALSE,
    is_active        BOOLEAN      NOT NULL DEFAULT TRUE,
    created_at       TIMESTAMPTZ  NOT NULL DEFAULT NOW()
);

CREATE TABLE permissions (
    permission_id   SERIAL      PRIMARY KEY,
    permission_code VARCHAR(80) NOT NULL UNIQUE,
    module_code     VARCHAR(10) NOT NULL,
    description     TEXT        NOT NULL,
    created_at      TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE role_permissions (
    role_id       SMALLINT    NOT NULL REFERENCES roles(role_id) ON DELETE CASCADE,
    permission_id INTEGER     NOT NULL REFERENCES permissions(permission_id) ON DELETE CASCADE,
    granted_at    TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    PRIMARY KEY (role_id, permission_id)
);

CREATE TABLE users (
    user_id               UUID         PRIMARY KEY DEFAULT gen_random_uuid(),
    email                 VARCHAR(255) NOT NULL UNIQUE,
    login_identifier      VARCHAR(100) NOT NULL UNIQUE,
    password_hash         VARCHAR(255) NOT NULL CHECK (length(password_hash) >= 40),
    full_name             VARCHAR(150) NOT NULL,
    mobile_number         VARCHAR(20),
    account_status        VARCHAR(30)  NOT NULL DEFAULT 'PENDING_VERIFICATION'
        CHECK (account_status IN ('PENDING_VERIFICATION', 'ACTIVE', 'REJECTED', 'SUSPENDED', 'DEACTIVATED')),
    failed_login_attempts SMALLINT     NOT NULL DEFAULT 0 CHECK (failed_login_attempts >= 0),
    locked_until          TIMESTAMPTZ,
    session_version       INTEGER      NOT NULL DEFAULT 1 CHECK (session_version >= 1),
    password_changed_at   TIMESTAMPTZ,
    last_login_at         TIMESTAMPTZ,
    created_at            TIMESTAMPTZ  NOT NULL DEFAULT NOW(),
    updated_at            TIMESTAMPTZ  NOT NULL DEFAULT NOW()
);

CREATE TABLE user_roles (
    user_id             UUID        NOT NULL REFERENCES users(user_id) ON DELETE CASCADE,
    role_id             SMALLINT    NOT NULL REFERENCES roles(role_id) ON DELETE RESTRICT,
    is_primary          BOOLEAN     NOT NULL DEFAULT TRUE,
    assigned_by_user_id UUID        REFERENCES users(user_id) ON DELETE SET NULL,
    assigned_at         TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    PRIMARY KEY (user_id, role_id)
);

CREATE TABLE campus_gates (
    gate_id              SERIAL       PRIMARY KEY,
    gate_code            VARCHAR(30)  NOT NULL UNIQUE,
    gate_name            VARCHAR(100) NOT NULL,
    location_description VARCHAR(255),
    is_active            BOOLEAN      NOT NULL DEFAULT TRUE,
    created_by_admin_id  UUID         REFERENCES users(user_id) ON DELETE SET NULL,
    created_at           TIMESTAMPTZ  NOT NULL DEFAULT NOW(),
    updated_at           TIMESTAMPTZ  NOT NULL DEFAULT NOW()
);

CREATE TABLE user_sessions (
    session_id         UUID         PRIMARY KEY DEFAULT gen_random_uuid(),
    session_token_hash CHAR(64)     NOT NULL UNIQUE,
    user_id            UUID         NOT NULL REFERENCES users(user_id) ON DELETE CASCADE,
    active_gate_id     INTEGER      REFERENCES campus_gates(gate_id) ON DELETE SET NULL,
    ip_address         INET,
    user_agent_hash    CHAR(64),
    created_at         TIMESTAMPTZ  NOT NULL DEFAULT NOW(),
    last_activity_at   TIMESTAMPTZ  NOT NULL DEFAULT NOW(),
    expires_at         TIMESTAMPTZ  NOT NULL,
    revoked_at         TIMESTAMPTZ,
    revocation_reason  VARCHAR(100),
    CONSTRAINT chk_user_sessions_expiry CHECK (expires_at > created_at)
);

CREATE TABLE account_verifications (
    verification_id       UUID        PRIMARY KEY DEFAULT gen_random_uuid(),
    target_user_id        UUID        NOT NULL REFERENCES users(user_id) ON DELETE CASCADE,
    account_type          VARCHAR(20) NOT NULL CHECK (account_type IN ('POLICE', 'EMPLOYEE')),
    decision_status       VARCHAR(30) NOT NULL
        CHECK (decision_status IN ('SUBMITTED', 'UNDER_VERIFICATION', 'APPROVED', 'REJECTED', 'SUSPENDED', 'REACTIVATED', 'DEACTIVATED')),
    reviewed_by_admin_id  UUID        REFERENCES users(user_id) ON DELETE RESTRICT,
    original_doc_verified BOOLEAN     NOT NULL DEFAULT FALSE,
    decision_reason       TEXT,
    internal_notes        TEXT,
    decided_at            TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- ============================================================================
-- SECTION 2: CONFIGURABLE LOOKUP TABLES (M-2, M-3, M-4, M-5, M-22)
-- ============================================================================

CREATE TABLE visitor_categories (
    category_id             SMALLSERIAL  PRIMARY KEY,
    category_code           VARCHAR(40)  NOT NULL UNIQUE,
    primary_group           VARCHAR(20)  NOT NULL CHECK (primary_group IN ('LITIGANT', 'OTHERS')),
    display_name            VARCHAR(120) NOT NULL,
    requires_admin_approval BOOLEAN      NOT NULL DEFAULT FALSE,
    requires_case_details   BOOLEAN      NOT NULL DEFAULT FALSE,
    requires_cnr            BOOLEAN      NOT NULL DEFAULT FALSE,
    is_active               BOOLEAN      NOT NULL DEFAULT TRUE,
    sort_order              SMALLINT     NOT NULL DEFAULT 0
);

CREATE TABLE visit_purposes (
    purpose_id                           SMALLSERIAL  PRIMARY KEY,
    purpose_code                         VARCHAR(40)  NOT NULL UNIQUE,
    applicable_group                     VARCHAR(20)  NOT NULL CHECK (applicable_group IN ('LITIGANT', 'OTHERS', 'BOTH')),
    display_name                         VARCHAR(120) NOT NULL,
    requires_official_hearing_date_match BOOLEAN      NOT NULL DEFAULT FALSE,
    requires_admin_approval              BOOLEAN      NOT NULL DEFAULT FALSE,
    is_active                            BOOLEAN      NOT NULL DEFAULT TRUE
);

CREATE TABLE document_types (
    doc_type_id              SMALLSERIAL  PRIMARY KEY,
    doc_type_code            VARCHAR(40)  NOT NULL UNIQUE,
    display_name             VARCHAR(120) NOT NULL,
    doc_scope                VARCHAR(20)  NOT NULL CHECK (doc_scope IN ('VISITOR', 'EMPLOYEE', 'POLICE', 'ANY')),
    supports_ocr             BOOLEAN      NOT NULL DEFAULT FALSE,
    aadhaar_masking_required BOOLEAN      NOT NULL DEFAULT FALSE,
    is_active                BOOLEAN      NOT NULL DEFAULT TRUE
);

-- ============================================================================
-- SECTION 3: VISITOR PERSONS, APPLICATIONS & CASE DATA (M-3, M-4, M-7, M-24)
-- ============================================================================

CREATE TABLE visitor_persons (
    person_id            UUID         PRIMARY KEY DEFAULT gen_random_uuid(),
    full_name            VARCHAR(150) NOT NULL,
    mobile_number        VARCHAR(20),
    email                VARCHAR(255),
    gender               VARCHAR(30),
    date_of_birth        DATE,
    age_years            SMALLINT     CHECK (age_years IS NULL OR (age_years >= 0 AND age_years <= 125)),
    address_text         TEXT,
    doc_type_id          SMALLINT     REFERENCES document_types(doc_type_id) ON DELETE RESTRICT,
    gov_id_masked_number VARCHAR(40),
    created_at           TIMESTAMPTZ  NOT NULL DEFAULT NOW()
);

CREATE TABLE visitor_applications (
    application_id           UUID        PRIMARY KEY DEFAULT gen_random_uuid(),
    reference_number         VARCHAR(40) NOT NULL UNIQUE,
    category_id              SMALLINT    NOT NULL REFERENCES visitor_categories(category_id) ON DELETE RESTRICT,
    purpose_id               SMALLINT    NOT NULL REFERENCES visit_purposes(purpose_id) ON DELETE RESTRICT,
    application_mode         VARCHAR(20) NOT NULL DEFAULT 'SELF' CHECK (application_mode IN ('SELF', 'ON_BEHALF')),
    applicant_person_id      UUID        NOT NULL REFERENCES visitor_persons(person_id) ON DELETE RESTRICT,
    actual_visitor_person_id UUID        NOT NULL REFERENCES visitor_persons(person_id) ON DELETE RESTRICT,
    pass_holder_person_id    UUID        NOT NULL REFERENCES visitor_persons(person_id) ON DELETE RESTRICT,
    requested_visit_date     DATE        NOT NULL,
    purpose_description      TEXT,
    requires_admin_approval  BOOLEAN     NOT NULL DEFAULT FALSE,
    workflow_status          VARCHAR(30) NOT NULL DEFAULT 'SUBMITTED'
        CHECK (workflow_status IN ('SUBMITTED', 'UNDER_VERIFICATION', 'APPROVED', 'REJECTED', 'PASS_GENERATED')),
    declaration_accepted     BOOLEAN     NOT NULL DEFAULT FALSE CHECK (declaration_accepted = TRUE),
    reviewed_by_admin_id     UUID        REFERENCES users(user_id) ON DELETE RESTRICT,
    reviewed_at              TIMESTAMPTZ,
    public_rejection_reason  TEXT,
    internal_admin_notes     TEXT,
    submitted_at             TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at               TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    CONSTRAINT chk_application_mode_person_separation CHECK (
        (application_mode = 'SELF' AND applicant_person_id = actual_visitor_person_id)
        OR
        (application_mode = 'ON_BEHALF' AND applicant_person_id <> actual_visitor_person_id)
    ),
    CONSTRAINT chk_pass_holder_is_party CHECK (
        pass_holder_person_id = applicant_person_id OR pass_holder_person_id = actual_visitor_person_id
    )
);

CREATE TABLE litigant_application_details (
    application_id           UUID         PRIMARY KEY REFERENCES visitor_applications(application_id) ON DELETE CASCADE,
    relationship_to_litigant VARCHAR(80),
    on_behalf_reason         VARCHAR(50)
        CHECK (on_behalf_reason IS NULL OR on_behalf_reason IN ('ARRESTED_IN_CUSTODY', 'HOSPITALIZED_INCAPACITATED', 'ELDERLY_MINOR_UNABLE', 'OTHER')),
    on_behalf_notes          TEXT,
    is_litigant_in_custody   BOOLEAN      NOT NULL DEFAULT FALSE,
    litigant_party_role      VARCHAR(40)  NOT NULL
        CHECK (litigant_party_role IN ('PETITIONER', 'RESPONDENT', 'COMPLAINANT', 'ACCUSED', 'OTHER')),
    advocate_name            VARCHAR(150),
    advocate_bar_id          VARCHAR(60),
    meeting_purpose_notes    TEXT
);

CREATE TABLE others_application_details (
    application_id           UUID         PRIMARY KEY REFERENCES visitor_applications(application_id) ON DELETE CASCADE,
    observer_case_ref        VARCHAR(100),
    observer_court_name      VARCHAR(150),
    observer_party_context   TEXT,
    witness_summons_ref      VARCHAR(100),
    witness_court_name       VARCHAR(150),
    primary_witness_name     VARCHAR(150),
    primary_witness_ref      VARCHAR(80),
    companion_relationship   VARCHAR(80),
    visiting_police_badge_no VARCHAR(60),
    visiting_police_unit     VARCHAR(150),
    visiting_police_duty_ref VARCHAR(100)
);

CREATE TABLE application_status_history (
    status_history_id  UUID        PRIMARY KEY DEFAULT gen_random_uuid(),
    application_id     UUID        NOT NULL REFERENCES visitor_applications(application_id) ON DELETE CASCADE,
    from_status        VARCHAR(30),
    to_status          VARCHAR(30) NOT NULL
        CHECK (to_status IN ('SUBMITTED', 'UNDER_VERIFICATION', 'APPROVED', 'REJECTED', 'PASS_GENERATED')),
    changed_by_user_id UUID        REFERENCES users(user_id) ON DELETE RESTRICT,
    change_note        TEXT,
    changed_at         TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE case_records (
    case_record_id          UUID         PRIMARY KEY DEFAULT gen_random_uuid(),
    application_id          UUID         NOT NULL UNIQUE REFERENCES visitor_applications(application_id) ON DELETE CASCADE,
    cnr_number              VARCHAR(20),
    lookup_outcome          VARCHAR(30)  NOT NULL
        CHECK (lookup_outcome IN ('FOUND_VERIFIED', 'MANUAL_FALLBACK_UNAVAILABLE', 'OBSERVER_MANUAL')),
    is_officially_verified  BOOLEAN      NOT NULL DEFAULT FALSE,
    official_case_number    VARCHAR(100),
    official_case_title     VARCHAR(255),
    official_court_name     VARCHAR(200),
    official_petitioner     TEXT,
    official_respondent     TEXT,
    official_case_stage     VARCHAR(120),
    official_case_status    VARCHAR(60),
    official_hearing_date   DATE,
    official_snapshot_jsonb JSONB,
    official_fetched_at     TIMESTAMPTZ,
    manual_case_number      VARCHAR(100),
    manual_court_name       VARCHAR(200),
    manual_party_names      TEXT,
    manual_case_stage       VARCHAR(120),
    manual_hearing_date     DATE,
    cnr_recheck_outcome     VARCHAR(30),
    cnr_last_rechecked_at   TIMESTAMPTZ,
    created_at              TIMESTAMPTZ  NOT NULL DEFAULT NOW(),
    CONSTRAINT chk_case_official_verification_integrity CHECK (
        (lookup_outcome = 'FOUND_VERIFIED' AND is_officially_verified = TRUE AND official_snapshot_jsonb IS NOT NULL)
        OR
        (lookup_outcome <> 'FOUND_VERIFIED' AND is_officially_verified = FALSE)
    )
);

-- ============================================================================
-- SECTION 4: DOCUMENTS, STAFF PROFILES & OCR (M-5, M-8, M-17, M-18, M-19, M-25)
-- ============================================================================

CREATE TABLE documents (
    document_id                 UUID         PRIMARY KEY DEFAULT gen_random_uuid(),
    application_id              UUID         REFERENCES visitor_applications(application_id) ON DELETE CASCADE,
    person_id                   UUID         REFERENCES visitor_persons(person_id) ON DELETE RESTRICT,
    uploaded_by_user_id         UUID         REFERENCES users(user_id) ON DELETE SET NULL,
    doc_type_id                 SMALLINT     NOT NULL REFERENCES document_types(doc_type_id) ON DELETE RESTRICT,
    original_filename_sanitized VARCHAR(255) NOT NULL,
    storage_relative_path       VARCHAR(500) NOT NULL UNIQUE,
    mime_type                   VARCHAR(100) NOT NULL,
    file_size_bytes             INTEGER      NOT NULL CHECK (file_size_bytes > 0),
    sha256_checksum             CHAR(64)     NOT NULL,
    verification_status         VARCHAR(30)  NOT NULL DEFAULT 'PENDING'
        CHECK (verification_status IN ('PENDING', 'VERIFIED', 'REJECTED_UNCLEAR')),
    verified_by_admin_id        UUID         REFERENCES users(user_id) ON DELETE SET NULL,
    verified_at                 TIMESTAMPTZ,
    verification_notes          TEXT,
    is_purged                   BOOLEAN      NOT NULL DEFAULT FALSE,
    purged_at                   TIMESTAMPTZ,
    uploaded_at                 TIMESTAMPTZ  NOT NULL DEFAULT NOW()
);

CREATE TABLE police_profiles (
    police_profile_id    UUID         PRIMARY KEY DEFAULT gen_random_uuid(),
    user_id              UUID         NOT NULL UNIQUE REFERENCES users(user_id) ON DELETE CASCADE,
    service_badge_number VARCHAR(60)  NOT NULL UNIQUE,
    rank_title           VARCHAR(80)  NOT NULL,
    station_or_unit      VARCHAR(150) NOT NULL,
    assigned_gate_id     INTEGER      REFERENCES campus_gates(gate_id) ON DELETE SET NULL,
    service_doc_id       UUID         REFERENCES documents(document_id) ON DELETE SET NULL,
    verification_status  VARCHAR(30)  NOT NULL DEFAULT 'PENDING_VERIFICATION'
        CHECK (verification_status IN ('PENDING_VERIFICATION', 'APPROVED', 'REJECTED')),
    verified_by_admin_id UUID         REFERENCES users(user_id) ON DELETE SET NULL,
    verified_at          TIMESTAMPTZ,
    created_at           TIMESTAMPTZ  NOT NULL DEFAULT NOW(),
    updated_at           TIMESTAMPTZ  NOT NULL DEFAULT NOW()
);

CREATE TABLE employee_profiles (
    employee_profile_id   UUID         PRIMARY KEY DEFAULT gen_random_uuid(),
    user_id               UUID         NOT NULL UNIQUE REFERENCES users(user_id) ON DELETE CASCADE,
    employee_code         VARCHAR(60)  NOT NULL UNIQUE,
    designation           VARCHAR(100) NOT NULL,
    department_unit       VARCHAR(150) NOT NULL,
    auth_doc_ref_number   VARCHAR(100) NOT NULL,
    auth_document_id      UUID         NOT NULL REFERENCES documents(document_id) ON DELETE RESTRICT,
    original_doc_verified BOOLEAN      NOT NULL DEFAULT FALSE,
    verification_status   VARCHAR(30)  NOT NULL DEFAULT 'PENDING_VERIFICATION'
        CHECK (verification_status IN ('PENDING_VERIFICATION', 'APPROVED', 'REJECTED')),
    verified_by_admin_id  UUID         REFERENCES users(user_id) ON DELETE SET NULL,
    verified_at           TIMESTAMPTZ,
    created_at            TIMESTAMPTZ  NOT NULL DEFAULT NOW(),
    updated_at            TIMESTAMPTZ  NOT NULL DEFAULT NOW()
);

CREATE TABLE document_access_logs (
    access_id           UUID        PRIMARY KEY DEFAULT gen_random_uuid(),
    document_id         UUID        NOT NULL REFERENCES documents(document_id) ON DELETE RESTRICT,
    accessed_by_user_id UUID        NOT NULL REFERENCES users(user_id) ON DELETE RESTRICT,
    access_action       VARCHAR(30) NOT NULL
        CHECK (access_action IN ('VIEW_STREAM', 'DOWNLOAD_STREAM', 'VERIFY', 'REJECT_UNCLEAR', 'PURGE')),
    ip_address          INET,
    accessed_at         TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE ocr_jobs (
    ocr_job_id                UUID          PRIMARY KEY DEFAULT gen_random_uuid(),
    document_id               UUID          NOT NULL REFERENCES documents(document_id) ON DELETE CASCADE,
    engine_name               VARCHAR(60)   NOT NULL,
    ocr_status                VARCHAR(20)   NOT NULL CHECK (ocr_status IN ('QUEUED', 'SUCCESS', 'PARTIAL', 'FAILED', 'SKIPPED')),
    confidence_score          NUMERIC(5, 2) CHECK (confidence_score IS NULL OR (confidence_score >= 0 AND confidence_score <= 100)),
    unmasked_aadhaar_detected BOOLEAN       NOT NULL DEFAULT FALSE,
    is_authenticity_proof     BOOLEAN       NOT NULL DEFAULT FALSE CHECK (is_authenticity_proof = FALSE),
    extracted_name            VARCHAR(150),
    extracted_masked_id       VARCHAR(40),
    extracted_dob_or_yob      VARCHAR(30),
    extracted_gender          VARCHAR(30),
    extracted_address         TEXT,
    extracted_payload_jsonb   JSONB,
    processing_duration_ms    INTEGER       CHECK (processing_duration_ms IS NULL OR processing_duration_ms >= 0),
    error_message             TEXT,
    processed_at              TIMESTAMPTZ   NOT NULL DEFAULT NOW()
);

CREATE TABLE ocr_reviews (
    ocr_review_id                UUID        PRIMARY KEY DEFAULT gen_random_uuid(),
    ocr_job_id                   UUID        UNIQUE REFERENCES ocr_jobs(ocr_job_id) ON DELETE SET NULL,
    application_id               UUID        NOT NULL REFERENCES visitor_applications(application_id) ON DELETE CASCADE,
    reviewed_by_visitor          BOOLEAN     NOT NULL DEFAULT TRUE CHECK (reviewed_by_visitor = TRUE),
    was_manually_corrected       BOOLEAN     NOT NULL DEFAULT FALSE,
    corrected_fields_jsonb       JSONB,
    final_confirmed_values_jsonb JSONB       NOT NULL,
    reviewed_at                  TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- ============================================================================
-- SECTION 5: VISITOR PASSES & QR ENGINE (M-6, M-14, M-26)
-- ============================================================================

CREATE TABLE visitor_passes (
    pass_id                 UUID        PRIMARY KEY DEFAULT gen_random_uuid(),
    application_id          UUID        NOT NULL REFERENCES visitor_applications(application_id) ON DELETE RESTRICT,
    pass_holder_person_id   UUID        NOT NULL REFERENCES visitor_persons(person_id) ON DELETE RESTRICT,
    pass_number             VARCHAR(40) NOT NULL UNIQUE,
    qr_token_id             UUID        NOT NULL UNIQUE DEFAULT gen_random_uuid(),
    qr_token_hash           CHAR(64)    NOT NULL UNIQUE,
    qr_key_version          VARCHAR(16) NOT NULL DEFAULT 'CVMS1',
    issuance_mode           VARCHAR(30) NOT NULL CHECK (issuance_mode IN ('AUTO_VALIDATED', 'ADMIN_APPROVED', 'ADMIN_REISSUED')),
    valid_from_date         DATE        NOT NULL,
    valid_until_date        DATE        NOT NULL,
    valid_from_time         TIME        NOT NULL,
    valid_until_time        TIME        NOT NULL,
    allow_reentry           BOOLEAN     NOT NULL DEFAULT FALSE,
    validity_metadata_jsonb JSONB,
    pass_status             VARCHAR(20) NOT NULL DEFAULT 'ACTIVE'
        CHECK (pass_status IN ('ACTIVE', 'USED', 'COMPLETED', 'EXPIRED', 'REVOKED', 'CANCELLED')),
    issued_by_user_id       UUID        REFERENCES users(user_id) ON DELETE RESTRICT,
    issued_at               TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    revoked_by_admin_id     UUID        REFERENCES users(user_id) ON DELETE RESTRICT,
    revoked_at              TIMESTAMPTZ,
    revocation_reason       TEXT,
    CONSTRAINT chk_pass_dates CHECK (valid_until_date >= valid_from_date),
    CONSTRAINT chk_pass_times CHECK (valid_until_time > valid_from_time)
);

CREATE TABLE pass_status_history (
    pass_history_id    UUID        PRIMARY KEY DEFAULT gen_random_uuid(),
    pass_id            UUID        NOT NULL REFERENCES visitor_passes(pass_id) ON DELETE CASCADE,
    from_status        VARCHAR(20),
    to_status          VARCHAR(20) NOT NULL CHECK (to_status IN ('ACTIVE', 'USED', 'COMPLETED', 'EXPIRED', 'REVOKED', 'CANCELLED')),
    changed_by_user_id UUID        REFERENCES users(user_id) ON DELETE RESTRICT,
    reason             TEXT,
    changed_at         TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE daily_counters (
    counter_key VARCHAR(40) PRIMARY KEY,
    last_val    BIGINT      NOT NULL DEFAULT 0 CHECK (last_val >= 0)
);

CREATE TABLE pass_downloads (
    download_id     UUID        PRIMARY KEY DEFAULT gen_random_uuid(),
    pass_id         UUID        NOT NULL REFERENCES visitor_passes(pass_id) ON DELETE CASCADE,
    download_format VARCHAR(20) NOT NULL CHECK (download_format IN ('PDF', 'PNG_QR', 'PRINT_HTML')),
    access_channel  VARCHAR(30) NOT NULL CHECK (access_channel IN ('SUBMISSION_SESSION', 'TRACKING_M7', 'ADMIN_PORTAL', 'EMAIL_LINK')),
    ip_address      INET,
    downloaded_at   TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- ============================================================================
-- SECTION 6: GATE OPERATIONS, OCCUPANCY & CORRECTIONS (M-9..M-12, M-15, M-16)
-- ============================================================================

CREATE TABLE campus_movements (
    movement_id             UUID        PRIMARY KEY DEFAULT gen_random_uuid(),
    pass_id                 UUID        NOT NULL REFERENCES visitor_passes(pass_id) ON DELETE RESTRICT,
    application_id          UUID        NOT NULL REFERENCES visitor_applications(application_id) ON DELETE RESTRICT,
    pass_holder_person_id   UUID        NOT NULL REFERENCES visitor_persons(person_id) ON DELETE RESTRICT,
    movement_status         VARCHAR(25) NOT NULL DEFAULT 'INSIDE'
        CHECK (movement_status IN ('INSIDE', 'EXITED', 'MANUALLY_CLOSED')),
    entry_at                TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    entry_gate_id           INTEGER     NOT NULL REFERENCES campus_gates(gate_id) ON DELETE RESTRICT,
    entry_officer_user_id   UUID        NOT NULL REFERENCES users(user_id) ON DELETE RESTRICT,
    entry_identity_verified BOOLEAN     NOT NULL CHECK (entry_identity_verified = TRUE),
    entry_remarks           TEXT,
    exit_at                 TIMESTAMPTZ,
    exit_gate_id            INTEGER     REFERENCES campus_gates(gate_id) ON DELETE RESTRICT,
    exit_officer_user_id    UUID        REFERENCES users(user_id) ON DELETE RESTRICT,
    exit_identity_verified  BOOLEAN,
    exit_remarks            TEXT,
    is_late_exit            BOOLEAN     NOT NULL DEFAULT FALSE,
    created_at              TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at              TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    CONSTRAINT chk_movement_exit_order CHECK (exit_at IS NULL OR exit_at >= entry_at),
    CONSTRAINT chk_movement_status_consistency CHECK (
        (movement_status = 'INSIDE' AND exit_at IS NULL)
        OR
        (movement_status IN ('EXITED', 'MANUALLY_CLOSED') AND exit_at IS NOT NULL)
    ),
    CONSTRAINT chk_normal_exit_officer CHECK (
        movement_status <> 'EXITED'
        OR (exit_gate_id IS NOT NULL AND exit_officer_user_id IS NOT NULL AND exit_identity_verified = TRUE)
    )
);

CREATE TABLE scan_logs (
    scan_id              UUID        PRIMARY KEY DEFAULT gen_random_uuid(),
    pass_id              UUID        REFERENCES visitor_passes(pass_id) ON DELETE RESTRICT,
    movement_id          UUID        REFERENCES campus_movements(movement_id) ON DELETE RESTRICT,
    officer_user_id      UUID        NOT NULL REFERENCES users(user_id) ON DELETE RESTRICT,
    gate_id              INTEGER     NOT NULL REFERENCES campus_gates(gate_id) ON DELETE RESTRICT,
    scan_input_mode      VARCHAR(20) NOT NULL CHECK (scan_input_mode IN ('CAMERA', 'USB_SCANNER', 'MANUAL_PASS_NO')),
    scanned_token_digest CHAR(64)    NOT NULL,
    attempted_action     VARCHAR(25) NOT NULL
        CHECK (attempted_action IN ('INSPECT', 'ENTRY_IN', 'EXIT_OUT', 'IDENTITY_REJECT', 'EXIT_DISCREPANCY')),
    scan_outcome         VARCHAR(20) NOT NULL CHECK (scan_outcome IN ('SUCCESS', 'FAILED')),
    failure_reason_code  VARCHAR(50),
    failure_detail       TEXT,
    scanned_at           TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    CONSTRAINT chk_scan_failure_reason CHECK (scan_outcome = 'SUCCESS' OR failure_reason_code IS NOT NULL)
);

CREATE TABLE occupancy_corrections (
    correction_id            UUID        PRIMARY KEY DEFAULT gen_random_uuid(),
    movement_id              UUID        NOT NULL UNIQUE REFERENCES campus_movements(movement_id) ON DELETE RESTRICT,
    corrected_by_admin_id    UUID        NOT NULL REFERENCES users(user_id) ON DELETE RESTRICT,
    reason_code              VARCHAR(50) NOT NULL
        CHECK (reason_code IN ('VISITOR_LEFT_WITHOUT_SCAN', 'GATE_POWER_OUTAGE', 'SCANNER_MALFUNCTION', 'EMERGENCY_EVACUATION', 'OTHER')),
    justification_notes      TEXT        NOT NULL CHECK (length(trim(justification_notes)) > 0),
    corrected_exit_at        TIMESTAMPTZ NOT NULL,
    previous_movement_status VARCHAR(25) NOT NULL,
    corrected_at             TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- ============================================================================
-- SECTION 7: GOVERNANCE, SETTINGS & IMMUTABLE AUDIT LOGS (M-21, M-22)
-- ============================================================================

CREATE TABLE system_settings (
    setting_key         VARCHAR(80) PRIMARY KEY,
    setting_group       VARCHAR(40) NOT NULL
        CHECK (setting_group IN ('PASS_RULES', 'CAMPUS_OPS', 'DOCUMENTS_OCR', 'CNR_INTEGRATION', 'SECURITY_AUTH', 'NOTIFICATIONS')),
    setting_value       TEXT        NOT NULL,
    value_type          VARCHAR(20) NOT NULL CHECK (value_type IN ('STRING', 'INTEGER', 'BOOLEAN', 'TIME', 'JSON')),
    is_public_safe      BOOLEAN     NOT NULL DEFAULT FALSE,
    is_sensitive        BOOLEAN     NOT NULL DEFAULT FALSE,
    is_locked_finalized BOOLEAN     NOT NULL DEFAULT FALSE,
    description         TEXT        NOT NULL,
    updated_by_admin_id UUID        REFERENCES users(user_id) ON DELETE SET NULL,
    updated_at          TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE system_setting_history (
    setting_history_id  UUID        PRIMARY KEY DEFAULT gen_random_uuid(),
    setting_key         VARCHAR(80) NOT NULL REFERENCES system_settings(setting_key) ON DELETE RESTRICT,
    old_value           TEXT,
    new_value           TEXT        NOT NULL,
    change_reason       TEXT,
    changed_by_admin_id UUID        NOT NULL REFERENCES users(user_id) ON DELETE RESTRICT,
    changed_at          TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE audit_logs (
    audit_id                  BIGSERIAL    PRIMARY KEY,
    event_uuid                UUID         NOT NULL UNIQUE DEFAULT gen_random_uuid(),
    occurred_at               TIMESTAMPTZ  NOT NULL DEFAULT NOW(),
    actor_user_id             UUID         REFERENCES users(user_id) ON DELETE RESTRICT,
    actor_role_code           VARCHAR(40)  NOT NULL,
    actor_identifier_snapshot VARCHAR(150),
    event_category            VARCHAR(40)  NOT NULL
        CHECK (event_category IN ('AUTHENTICATION', 'ACCOUNT_GOVERNANCE', 'VISITOR_APPLICATION', 'PASS_LIFECYCLE', 'OCCUPANCY_CORRECTION', 'DOCUMENT_ACCESS', 'SYSTEM_SETTINGS', 'SECURITY_EVENT', 'REPORT_EXPORT')),
    action_type               VARCHAR(60)  NOT NULL,
    target_entity_type        VARCHAR(50)  NOT NULL,
    target_entity_id          VARCHAR(100) NOT NULL,
    outcome                   VARCHAR(20)  NOT NULL CHECK (outcome IN ('SUCCESS', 'FAILURE', 'DENIED')),
    reason                    TEXT,
    old_state_jsonb           JSONB,
    new_state_jsonb           JSONB,
    ip_address                INET,
    user_agent_summary        VARCHAR(255),
    request_id                VARCHAR(64)
);

-- ============================================================================
-- SECTION 8: SUPPORTING SERVICES (M-23, M-24, M-27, M-28)
-- ============================================================================

CREATE TABLE notifications (
    notification_id          UUID         PRIMARY KEY DEFAULT gen_random_uuid(),
    event_type               VARCHAR(60)  NOT NULL,
    channel                  VARCHAR(20)  NOT NULL CHECK (channel IN ('EMAIL', 'SMS', 'IN_PORTAL')),
    recipient_user_id        UUID         REFERENCES users(user_id) ON DELETE SET NULL,
    recipient_contact_masked VARCHAR(150) NOT NULL,
    subject_summary          VARCHAR(255) NOT NULL,
    template_data_jsonb      JSONB,
    related_entity_type      VARCHAR(50),
    related_entity_id        UUID,
    current_status           VARCHAR(25)  NOT NULL DEFAULT 'QUEUED'
        CHECK (current_status IN ('QUEUED', 'SENT', 'FAILED', 'SKIPPED_DISABLED')),
    attempt_count            SMALLINT     NOT NULL DEFAULT 0 CHECK (attempt_count >= 0),
    next_retry_at            TIMESTAMPTZ,
    created_at               TIMESTAMPTZ  NOT NULL DEFAULT NOW(),
    sent_at                  TIMESTAMPTZ
);

CREATE TABLE notification_attempts (
    attempt_id            UUID        PRIMARY KEY DEFAULT gen_random_uuid(),
    notification_id       UUID        NOT NULL REFERENCES notifications(notification_id) ON DELETE CASCADE,
    attempt_number        SMALLINT    NOT NULL CHECK (attempt_number >= 1),
    attempt_status        VARCHAR(25) NOT NULL CHECK (attempt_status IN ('SENT', 'FAILED', 'SKIPPED_DISABLED')),
    gateway_response_code VARCHAR(50),
    error_detail          TEXT,
    attempted_at          TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE integration_logs (
    integration_log_id UUID         PRIMARY KEY DEFAULT gen_random_uuid(),
    service_name       VARCHAR(40)  NOT NULL CHECK (service_name IN ('CNR_CASE_API', 'OCR_ENGINE', 'NOTIFICATION_GATEWAY')),
    operation_name     VARCHAR(60)  NOT NULL,
    request_reference  VARCHAR(100),
    outcome_status     VARCHAR(30)  NOT NULL CHECK (outcome_status IN ('SUCCESS', 'NOT_FOUND', 'TIMEOUT', 'UNAVAILABLE', 'ERROR')),
    http_status_code   SMALLINT,
    latency_ms         INTEGER      CHECK (latency_ms IS NULL OR latency_ms >= 0),
    error_summary      TEXT,
    logged_at          TIMESTAMPTZ  NOT NULL DEFAULT NOW()
);

CREATE TABLE security_rate_limits (
    bucket_key        VARCHAR(128) PRIMARY KEY,
    scope_type        VARCHAR(40)  NOT NULL,
    hit_count         INTEGER      NOT NULL DEFAULT 1 CHECK (hit_count >= 0),
    window_started_at TIMESTAMPTZ  NOT NULL DEFAULT NOW(),
    window_expires_at TIMESTAMPTZ  NOT NULL,
    blocked_until     TIMESTAMPTZ
);

CREATE TABLE password_reset_tokens (
    token_id     UUID        PRIMARY KEY DEFAULT gen_random_uuid(),
    user_id      UUID        NOT NULL REFERENCES users(user_id) ON DELETE CASCADE,
    token_hash   CHAR(64)    NOT NULL UNIQUE,
    expires_at   TIMESTAMPTZ NOT NULL,
    used_at      TIMESTAMPTZ,
    requested_ip INET,
    created_at   TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    CONSTRAINT chk_password_reset_expiry CHECK (expires_at > created_at)
);

-- ============================================================================
-- SECTION 9: INDEXES & CONCURRENCY PARTIAL UNIQUE CONSTRAINTS
-- ============================================================================

-- Critical Business & Concurrency Partial Unique Indexes
CREATE UNIQUE INDEX uq_active_pass_per_application
    ON visitor_passes (application_id)
    WHERE pass_status = 'ACTIVE';

CREATE UNIQUE INDEX uq_open_campus_movement_per_pass
    ON campus_movements (pass_id)
    WHERE exit_at IS NULL;

CREATE UNIQUE INDEX uq_open_campus_movement_per_person
    ON campus_movements (pass_holder_person_id)
    WHERE exit_at IS NULL;

-- Identity, Sessions & Staff Queues
CREATE INDEX idx_users_account_status ON users (account_status);
CREATE INDEX idx_user_sessions_active ON user_sessions (user_id, expires_at) WHERE revoked_at IS NULL;
CREATE INDEX idx_password_reset_active ON password_reset_tokens (user_id, expires_at) WHERE used_at IS NULL;
CREATE INDEX idx_account_verifications_target ON account_verifications (target_user_id, decided_at DESC);
CREATE INDEX idx_police_profiles_pending ON police_profiles (verification_status) WHERE verification_status = 'PENDING_VERIFICATION';
CREATE INDEX idx_employee_profiles_pending ON employee_profiles (verification_status) WHERE verification_status = 'PENDING_VERIFICATION';

-- Visitor Applications, Tracking (M-7) & Admin Queues (M-14)
CREATE INDEX idx_visitor_persons_mobile ON visitor_persons (mobile_number) WHERE mobile_number IS NOT NULL;
CREATE INDEX idx_visitor_persons_name ON visitor_persons (lower(full_name));
CREATE INDEX idx_visitor_apps_approval_queue ON visitor_applications (workflow_status, submitted_at)
    WHERE requires_admin_approval = TRUE AND workflow_status IN ('SUBMITTED', 'UNDER_VERIFICATION');
CREATE INDEX idx_visitor_apps_visit_date_status ON visitor_applications (requested_visit_date, workflow_status);
CREATE INDEX idx_app_status_history_app ON application_status_history (application_id, changed_at ASC);

-- CNR & Case Records (M-3, M-24)
CREATE INDEX idx_case_records_cnr ON case_records (cnr_number) WHERE cnr_number IS NOT NULL;
CREATE INDEX idx_case_records_unverified ON case_records (created_at DESC) WHERE is_officially_verified = FALSE;

-- Documents & OCR (M-5, M-17, M-25)
CREATE INDEX idx_documents_application ON documents (application_id) WHERE application_id IS NOT NULL;
CREATE INDEX idx_documents_pending_verify ON documents (verification_status, uploaded_at) WHERE verification_status = 'PENDING' AND is_purged = FALSE;
CREATE INDEX idx_doc_access_logs_doc ON document_access_logs (document_id, accessed_at DESC);
CREATE INDEX idx_ocr_jobs_doc ON ocr_jobs (document_id, processed_at DESC);

-- Passes & Downloads (M-6, M-9, M-26)
CREATE INDEX idx_visitor_passes_valid_dates ON visitor_passes (valid_from_date, valid_until_date, pass_status);
CREATE INDEX idx_visitor_passes_app_status ON visitor_passes (application_id, pass_status, issued_at DESC);
CREATE INDEX idx_visitor_passes_holder ON visitor_passes (pass_holder_person_id);
CREATE INDEX idx_pass_downloads_pass ON pass_downloads (pass_id, downloaded_at DESC);

-- Live Campus Occupancy (M-13, M-15) & Entry/Exit History (M-16, M-20)
CREATE INDEX idx_campus_movements_live_inside ON campus_movements (entry_at ASC, entry_gate_id) WHERE exit_at IS NULL;
CREATE INDEX idx_campus_movements_entry_at ON campus_movements (entry_at DESC);
CREATE INDEX idx_campus_movements_exit_at ON campus_movements (exit_at DESC) WHERE exit_at IS NOT NULL;

-- Police Scan History (M-12) & Admin All-Officer Scan Oversight (M-16)
CREATE INDEX idx_scan_logs_officer_time ON scan_logs (officer_user_id, scanned_at DESC);
CREATE INDEX idx_scan_logs_time_outcome ON scan_logs (scanned_at DESC, scan_outcome);
CREATE INDEX idx_scan_logs_pass ON scan_logs (pass_id) WHERE pass_id IS NOT NULL;

-- Audit Logs (M-21) & Supporting Services (M-23, M-24, M-27)
CREATE INDEX idx_audit_logs_occurred_at ON audit_logs (occurred_at DESC);
CREATE INDEX idx_audit_logs_category_time ON audit_logs (event_category, occurred_at DESC);
CREATE INDEX idx_audit_logs_actor_time ON audit_logs (actor_user_id, occurred_at DESC) WHERE actor_user_id IS NOT NULL;
CREATE INDEX idx_audit_logs_target ON audit_logs (target_entity_type, target_entity_id);
CREATE INDEX idx_notifications_retry ON notifications (current_status, next_retry_at) WHERE current_status IN ('QUEUED', 'FAILED');
CREATE INDEX idx_integration_logs_service_time ON integration_logs (service_name, logged_at DESC);

-- ============================================================================
-- SECTION 10: JUSTIFIED DATA-INTEGRITY & SECURITY TRIGGERS
-- ============================================================================

-- 1. Automatic updated_at maintenance
CREATE OR REPLACE FUNCTION fn_touch_updated_at()
RETURNS TRIGGER AS $$
BEGIN
    NEW.updated_at := NOW();
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER trg_users_touch_updated_at
    BEFORE UPDATE ON users FOR EACH ROW EXECUTE FUNCTION fn_touch_updated_at();
CREATE TRIGGER trg_campus_gates_touch_updated_at
    BEFORE UPDATE ON campus_gates FOR EACH ROW EXECUTE FUNCTION fn_touch_updated_at();
CREATE TRIGGER trg_visitor_applications_touch_updated_at
    BEFORE UPDATE ON visitor_applications FOR EACH ROW EXECUTE FUNCTION fn_touch_updated_at();
CREATE TRIGGER trg_police_profiles_touch_updated_at
    BEFORE UPDATE ON police_profiles FOR EACH ROW EXECUTE FUNCTION fn_touch_updated_at();
CREATE TRIGGER trg_employee_profiles_touch_updated_at
    BEFORE UPDATE ON employee_profiles FOR EACH ROW EXECUTE FUNCTION fn_touch_updated_at();
CREATE TRIGGER trg_campus_movements_touch_updated_at
    BEFORE UPDATE ON campus_movements FOR EACH ROW EXECUTE FUNCTION fn_touch_updated_at();
CREATE TRIGGER trg_system_settings_touch_updated_at
    BEFORE UPDATE ON system_settings FOR EACH ROW EXECUTE FUNCTION fn_touch_updated_at();

-- 2. Append-only immutability enforcement for audit & scan history tables
CREATE OR REPLACE FUNCTION fn_prevent_immutable_mutation()
RETURNS TRIGGER AS $$
BEGIN
    RAISE EXCEPTION 'Table "%" is append-only; UPDATE and DELETE operations are prohibited.', TG_TABLE_NAME;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER trg_audit_logs_immutable
    BEFORE UPDATE OR DELETE ON audit_logs FOR EACH ROW EXECUTE FUNCTION fn_prevent_immutable_mutation();
CREATE TRIGGER trg_scan_logs_immutable
    BEFORE UPDATE OR DELETE ON scan_logs FOR EACH ROW EXECUTE FUNCTION fn_prevent_immutable_mutation();
CREATE TRIGGER trg_occupancy_corrections_immutable
    BEFORE UPDATE OR DELETE ON occupancy_corrections FOR EACH ROW EXECUTE FUNCTION fn_prevent_immutable_mutation();
CREATE TRIGGER trg_document_access_logs_immutable
    BEFORE UPDATE OR DELETE ON document_access_logs FOR EACH ROW EXECUTE FUNCTION fn_prevent_immutable_mutation();

-- 3. Prevent storing full 12-digit unmasked Aadhaar strings in masked identity / OCR fields
CREATE OR REPLACE FUNCTION fn_enforce_aadhaar_masking()
RETURNS TRIGGER AS $$
DECLARE
    v_requires_mask BOOLEAN := FALSE;
    v_candidate     TEXT;
BEGIN
    IF TG_TABLE_NAME = 'visitor_persons' THEN
        IF NEW.gov_id_masked_number IS NOT NULL AND NEW.doc_type_id IS NOT NULL THEN
            SELECT aadhaar_masking_required INTO v_requires_mask
            FROM document_types WHERE doc_type_id = NEW.doc_type_id;
            IF COALESCE(v_requires_mask, FALSE) AND NEW.gov_id_masked_number ~ '[0-9]{4}[[:space:]-]?[0-9]{4}[[:space:]-]?[0-9]{4}' THEN
                RAISE EXCEPTION 'Full 12-digit unmasked Aadhaar numbers cannot be persisted in visitor_persons.gov_id_masked_number.';
            END IF;
        END IF;
    ELSIF TG_TABLE_NAME = 'ocr_jobs' THEN
        v_candidate := COALESCE(NEW.extracted_masked_id, '');
        IF v_candidate ~ '[0-9]{4}[[:space:]-]?[0-9]{4}[[:space:]-]?[0-9]{4}' THEN
            RAISE EXCEPTION 'Full 12-digit unmasked Aadhaar numbers cannot be persisted in ocr_jobs.extracted_masked_id.';
        END IF;
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER trg_visitor_persons_aadhaar_mask
    BEFORE INSERT OR UPDATE ON visitor_persons FOR EACH ROW EXECUTE FUNCTION fn_enforce_aadhaar_masking();
CREATE TRIGGER trg_ocr_jobs_aadhaar_mask
    BEFORE INSERT OR UPDATE ON ocr_jobs FOR EACH ROW EXECUTE FUNCTION fn_enforce_aadhaar_masking();

-- 4. Protect finalized system_settings invariants from runtime toggling
CREATE OR REPLACE FUNCTION fn_protect_locked_system_settings()
RETURNS TRIGGER AS $$
BEGIN
    IF OLD.is_locked_finalized = TRUE AND NEW.setting_value IS DISTINCT FROM OLD.setting_value THEN
        RAISE EXCEPTION 'System setting "%" is locked by finalized system policy and cannot be altered.', OLD.setting_key;
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER trg_system_settings_lock_guard
    BEFORE UPDATE ON system_settings FOR EACH ROW EXECUTE FUNCTION fn_protect_locked_system_settings();

-- ============================================================================
-- SECTION 11: INITIAL REFERENCE & CONFIGURATION DATA (NO FAKE USER/VISITOR DATA)
-- ============================================================================

INSERT INTO roles (role_code, role_name, description, is_system_locked) VALUES
    ('SUPER_ADMIN',    'Super Administrator',          'Unrestricted platform governance including Admin account management and critical security settings', TRUE),
    ('ADMIN',          'Court System Administrator',   'Operational administrative, verification, occupancy, audit, and approved settings governance', TRUE),
    ('POLICE',         'Gate Security Police Officer', 'Campus perimeter QR scanning, identity verification, and own scan history', TRUE),
    ('EMPLOYEE',       'Court Employee',               'Verified staff member accessing approved employee functions only', TRUE),
    ('PUBLIC_VISITOR', 'Public Visitor',               'Public registration, applicable application tracking, and visitor pass viewing', TRUE);

INSERT INTO permissions (permission_code, module_code, description) VALUES
    ('public.portal.access',    'M-1',  'Access public visitor registration, tracking, and pass pages'),
    ('employee.portal.access',  'M-18', 'Access approved Employee portal workspace'),
    ('employee.profile.view',   'M-18', 'View own verified employee profile and authorization record'),
    ('gate.scan.execute',       'M-9',  'Scan QR passes and inspect visitor gate details'),
    ('gate.entry.confirm',      'M-10', 'Confirm physical identity and record campus IN movement'),
    ('gate.exit.confirm',       'M-11', 'Confirm physical identity and record campus OUT movement'),
    ('gate.history.view_self',  'M-12', 'View own personal QR scan history'),
    ('admin.dashboard.view',    'M-13', 'View Admin operational dashboard'),
    ('admin.visitor.manage',    'M-14', 'Review, approve, reject visitor applications and revoke passes'),
    ('admin.occupancy.monitor', 'M-15', 'View live campus occupancy and overstays'),
    ('admin.occupancy.correct', 'M-15', 'Execute audited manual exit/occupancy corrections'),
    ('admin.records.view_all',  'M-16', 'View all entry/exit movements and all police scan histories'),
    ('admin.document.manage',   'M-17', 'Inspect, verify, and manage stored supporting documents'),
    ('admin.employee.manage',   'M-18', 'Manually verify original authorization docs and manage employees'),
    ('admin.police.manage',     'M-19', 'Verify, activate, suspend, and manage police accounts'),
    ('admin.reports.export',    'M-20', 'View analytics and export operational reports'),
    ('admin.audit.view',        'M-21', 'Inspect immutable system audit logs'),
    ('admin.settings.manage',   'M-22', 'Configure approved system policies, gates, and provisional pass rules'),
    ('admin.accounts.manage',   'M-23', 'Create, approve, and manage Admin accounts (Super Admin only)');

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.role_id, p.permission_id
FROM roles r
CROSS JOIN permissions p
WHERE r.role_code = 'SUPER_ADMIN';

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.role_id, p.permission_id
FROM roles r
JOIN permissions p ON p.permission_code IN (
    'admin.dashboard.view', 'admin.visitor.manage', 'admin.occupancy.monitor',
    'admin.occupancy.correct', 'admin.records.view_all', 'admin.document.manage',
    'admin.employee.manage', 'admin.police.manage', 'admin.reports.export',
    'admin.audit.view', 'admin.settings.manage'
)
WHERE r.role_code = 'ADMIN';

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.role_id, p.permission_id
FROM roles r
JOIN permissions p ON p.permission_code IN (
    'gate.scan.execute', 'gate.entry.confirm', 'gate.exit.confirm', 'gate.history.view_self'
)
WHERE r.role_code = 'POLICE';

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.role_id, p.permission_id
FROM roles r
JOIN permissions p ON p.permission_code IN (
    'employee.portal.access', 'employee.profile.view'
)
WHERE r.role_code = 'EMPLOYEE';

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.role_id, p.permission_id
FROM roles r
JOIN permissions p ON p.permission_code IN ('public.portal.access')
WHERE r.role_code = 'PUBLIC_VISITOR';

INSERT INTO visitor_categories (category_code, primary_group, display_name, requires_admin_approval, requires_case_details, requires_cnr, sort_order) VALUES
    ('LITIGANT',                 'LITIGANT', 'Litigant (Self or On-Behalf)', FALSE, TRUE,  TRUE,  1),
    ('OTHERS_WITNESS',           'OTHERS',   'Witness',                      FALSE, FALSE, FALSE, 2),
    ('OTHERS_WITNESS_COMPANION', 'OTHERS',   'Witness Companion',            FALSE, FALSE, FALSE, 3),
    ('OTHERS_POLICE',            'OTHERS',   'Police (Campus Visitor)',      FALSE, FALSE, FALSE, 4),
    ('OTHERS_COURT_ATTENDEE',    'OTHERS',   'Court Attendee',               FALSE, FALSE, FALSE, 5),
    ('OTHERS_COURT_OBSERVER',    'OTHERS',   'Ongoing Court Proceedings Observer', TRUE, TRUE, FALSE, 6);

INSERT INTO visit_purposes (purpose_code, applicable_group, display_name, requires_official_hearing_date_match, requires_admin_approval) VALUES
    ('CASE_HEARING',             'LITIGANT', 'Case Hearing',                        TRUE,  FALSE),
    ('ADVOCATE_VISIT',           'LITIGANT', 'Advocate Visit',                      FALSE, FALSE),
    ('OTHER_LEGITIMATE',         'LITIGANT', 'Other Legitimate Court-Related Visit', FALSE, FALSE),
    ('COURT_OBSERVATION',        'OTHERS',   'Observe Ongoing Court Proceedings',   FALSE, TRUE),
    ('WITNESS_APPEARANCE',       'OTHERS',   'Witness Appearance',                  FALSE, FALSE),
    ('COMPANION_SUPPORT',        'OTHERS',   'Accompanying Witness',                FALSE, FALSE),
    ('OFFICIAL_POLICE_DUTY',     'OTHERS',   'Official Police Duty Visit',          FALSE, FALSE),
    ('GENERAL_COURT_ATTENDANCE', 'OTHERS',   'General Court Attendance',            FALSE, FALSE);

INSERT INTO document_types (doc_type_code, display_name, doc_scope, supports_ocr, aadhaar_masking_required) VALUES
    ('MASKED_AADHAAR',        'Masked Aadhaar Card',                      'VISITOR',  TRUE,  TRUE),
    ('BANK_PASSBOOK',         'Government Bank Passbook',                 'VISITOR',  TRUE,  FALSE),
    ('VOTER_ID',              'Voter ID (EPIC)',                          'VISITOR',  TRUE,  FALSE),
    ('DRIVING_LICENSE',       'Driving License',                          'VISITOR',  TRUE,  FALSE),
    ('PASSPORT',              'Indian Passport',                          'VISITOR',  TRUE,  FALSE),
    ('OTHER_GOV_ID',          'Other Permitted Government-Issued ID',     'VISITOR',  FALSE, FALSE),
    ('ORG_AUTHORIZATION_DOC', 'Original Organizational Authorization Doc',  'EMPLOYEE', FALSE, FALSE),
    ('POLICE_SERVICE_ID',     'Police Department Service Identification', 'POLICE',   FALSE, FALSE);

INSERT INTO campus_gates (gate_code, gate_name, location_description, is_active) VALUES
    ('GATE_MAIN_1', 'Main Gate 1', 'Primary public campus entry and exit gate', TRUE);

INSERT INTO system_settings (setting_key, setting_group, setting_value, value_type, is_public_safe, is_sensitive, is_locked_finalized, description) VALUES
    -- Configurable M-6 Pass Rules
    ('pass.auto_issue_standard_enabled',   'PASS_RULES', 'true',  'BOOLEAN', FALSE, FALSE, FALSE, 'Automatically generate QR pass after validation for non-approval applications (M-6)'),
    ('pass.auto_issue_after_admin_approve','PASS_RULES', 'true',  'BOOLEAN', FALSE, FALSE, FALSE, 'Automatically generate QR pass immediately upon Admin approval (M-6)'),
    ('pass.validity_days_default',         'PASS_RULES', '1',     'INTEGER', FALSE, FALSE, FALSE, 'Default pass duration in calendar days (configurable pending PM-002)'),
    ('pass.entry_grace_minutes',           'PASS_RULES', '15',    'INTEGER', FALSE, FALSE, FALSE, 'Configurable entry grace buffer minutes (PM-002)'),
    ('pass.allow_same_day_reentry',        'PASS_RULES', 'false', 'BOOLEAN', FALSE, FALSE, FALSE, 'Allow multiple IN/OUT visits on valid date vs single 1 IN + 1 OUT (PM-003)'),
    ('pass.daily_campus_quota',            'PASS_RULES', '0',     'INTEGER', FALSE, FALSE, FALSE, '0 = unlimited; positive integer enforces daily campus pass cap (PM-004)'),
    ('pass.download_formats',              'PASS_RULES', '["PDF","PNG_QR","PRINT_HTML"]', 'JSON', FALSE, FALSE, FALSE, 'Permitted pass export formats (PM-005)'),
    ('pass.hearing_advance_booking_days',  'PASS_RULES', '7',     'INTEGER', FALSE, FALSE, FALSE, 'Days in advance a litigant can register for an official hearing date (Q-011)'),

    -- Campus Operations & Locked Compliance Invariants
    ('campus.court_name',                  'CAMPUS_OPS', 'District & Sessions Court Campus', 'STRING', TRUE, FALSE, FALSE, 'Court campus name displayed on Home & Passes'),
    ('campus.open_time',                   'CAMPUS_OPS', '09:30', 'TIME',    TRUE,  FALSE, FALSE, 'Campus daily opening time'),
    ('campus.close_time',                  'CAMPUS_OPS', '17:30', 'TIME',    TRUE,  FALSE, FALSE, 'Campus daily closing time'),
    ('campus.overstay_alert_minutes',      'CAMPUS_OPS', '30',    'INTEGER', FALSE, FALSE, FALSE, 'Minutes past closing time before flagging unclosed IN overstay (M-15)'),
    ('campus.maintenance_mode',            'CAMPUS_OPS', 'false', 'BOOLEAN', TRUE,  FALSE, FALSE, 'Displays maintenance banner on public portal'),
    ('campus.never_auto_close_missing_out','CAMPUS_OPS', 'true',  'BOOLEAN', FALSE, FALSE, TRUE,  'LOCKED: System never assumes exit or auto-closes missing OUT records'),
    ('campus.court_observer_admin_gate',   'CAMPUS_OPS', 'true',  'BOOLEAN', FALSE, FALSE, TRUE,  'LOCKED: Court proceedings observers always require Admin approval'),

    -- Documents & OCR
    ('doc.max_upload_size_mb',             'DOCUMENTS_OCR', '5',    'INTEGER', TRUE,  FALSE, FALSE, 'Maximum upload file size in megabytes'),
    ('doc.allowed_mime_types',             'DOCUMENTS_OCR', '["image/jpeg","image/png","application/pdf"]', 'JSON', TRUE, FALSE, FALSE, 'Allowed server magic-byte MIME types'),
    ('doc.unmasked_aadhaar_policy',        'DOCUMENTS_OCR', 'REJECT_UNMASKED', 'STRING', FALSE, FALSE, FALSE, 'Policy: REJECT_UNMASKED or AUTO_MASK (Q-018)'),
    ('doc.visitor_retention_days',         'DOCUMENTS_OCR', '90',   'INTEGER', FALSE, FALSE, FALSE, 'Days before visitor ID binary retention purge (Q-039)'),
    ('ocr.timeout_seconds',                'DOCUMENTS_OCR', '15',   'INTEGER', FALSE, FALSE, FALSE, 'Max OCR worker timeout seconds (NFR-PERF-04)'),

    -- CNR Case Integration (M-24)
    ('cnr.integration_enabled',            'CNR_INTEGRATION', 'true', 'BOOLEAN', FALSE, FALSE, FALSE, 'Enable official court CNR lookup (M-24)'),
    ('cnr.timeout_seconds',                'CNR_INTEGRATION', '5',    'INTEGER', FALSE, FALSE, FALSE, 'CNR external call timeout seconds (NFR-PERF-04)'),
    ('cnr.manual_fallback_enabled',        'CNR_INTEGRATION', 'true', 'BOOLEAN', FALSE, FALSE, FALSE, 'Permit unverified manual case entry when M-24 is unavailable'),
    ('cnr.manual_hearing_requires_admin',  'CNR_INTEGRATION', 'true', 'BOOLEAN', FALSE, FALSE, FALSE, 'Escalate unverified manual Case Hearing fallback to Admin approval (Q-013)'),

    -- Security & Sessions (M-23)
    ('auth.max_failed_logins',             'SECURITY_AUTH', '5',  'INTEGER', FALSE, FALSE, FALSE, 'Failed logins before account lockout'),
    ('auth.lockout_minutes',               'SECURITY_AUTH', '15', 'INTEGER', FALSE, FALSE, FALSE, 'Lockout duration in minutes'),
    ('auth.session_idle_minutes',          'SECURITY_AUTH', '30', 'INTEGER', FALSE, FALSE, FALSE, 'Idle timeout before session revocation'),
    ('auth.password_reset_ttl_minutes',    'SECURITY_AUTH', '30', 'INTEGER', FALSE, FALSE, FALSE, 'Password reset token expiry minutes'),

    -- Notifications (M-27)
    ('notify.email_enabled',               'NOTIFICATIONS', 'true',  'BOOLEAN', FALSE, FALSE, FALSE, 'Enable SMTP email notifications'),
    ('notify.sms_enabled',                 'NOTIFICATIONS', 'false', 'BOOLEAN', FALSE, FALSE, FALSE, 'Enable SMS gateway notifications');

COMMIT;
