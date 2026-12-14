# Deliverable 2: Complete Entity-Relationship Diagram (`evisitor_db`)

**Document ID:** `CVMS-P3-DEL-02`  
**Notation:** Mermaid `erDiagram` (Compatible with GitHub Flavored Markdown, Antigravity Markdown Preview, and Mermaid v10+/v11+)  
**Scope:** All **36 normalized tables**, Primary Keys (`PK`), Foreign Keys (`FK`), Unique Keys (`UK`), and explicit `1:1`, `1:0..1`, `1:N`, and `M:N` (bridge-table) cardinalities.

---

## 1. Master System ER Diagram

> [!NOTE]
> Due to the breadth of a 36-table enterprise schema, **Diagram 1A** depicts the complete Core Identity, Visitor Registration, Documents, Passes & Gate Operations relationships end-to-end, and **Diagram 1B** depicts the Staff Governance, Administration, Audit & Core Services relationships anchored to `users` and `documents`. Together they show every table and every foreign key in `database/schema.sql`.

### 1A. Visitor Registration, Case Data, Documents, Passes & Gate Operations

```mermaid
erDiagram
    visitor_categories {
        smallint category_id PK
        varchar category_code UK
        varchar primary_group
        boolean requires_admin_approval
        boolean requires_cnr
    }

    visit_purposes {
        smallint purpose_id PK
        varchar purpose_code UK
        varchar applicable_group
        boolean requires_official_hearing_date_match
        boolean requires_admin_approval
    }

    document_types {
        smallint doc_type_id PK
        varchar doc_type_code UK
        varchar doc_scope
        boolean supports_ocr
        boolean aadhaar_masking_required
    }

    visitor_persons {
        uuid person_id PK
        varchar full_name
        varchar mobile_number
        smallint doc_type_id FK
        varchar gov_id_masked_number
    }

    visitor_applications {
        uuid application_id PK
        varchar reference_number UK
        smallint category_id FK
        smallint purpose_id FK
        varchar application_mode
        uuid applicant_person_id FK
        uuid actual_visitor_person_id FK
        uuid pass_holder_person_id FK
        date requested_visit_date
        boolean requires_admin_approval
        varchar workflow_status
        uuid reviewed_by_admin_id FK
    }

    litigant_application_details {
        uuid application_id PK,FK
        varchar relationship_to_litigant
        varchar on_behalf_reason
        boolean is_litigant_in_custody
        varchar litigant_party_role
        varchar advocate_name
    }

    others_application_details {
        uuid application_id PK,FK
        varchar observer_case_ref
        varchar observer_court_name
        varchar witness_summons_ref
        varchar primary_witness_name
        varchar visiting_police_badge_no
    }

    application_status_history {
        uuid status_history_id PK
        uuid application_id FK
        varchar from_status
        varchar to_status
        uuid changed_by_user_id FK
        timestamptz changed_at
    }

    case_records {
        uuid case_record_id PK
        uuid application_id FK,UK
        varchar cnr_number
        varchar lookup_outcome
        boolean is_officially_verified
        date official_hearing_date
        jsonb official_snapshot_jsonb
        date manual_hearing_date
    }

    documents {
        uuid document_id PK
        uuid application_id FK
        uuid person_id FK
        smallint doc_type_id FK
        varchar storage_relative_path UK
        char sha256_checksum
        varchar verification_status
        uuid verified_by_admin_id FK
    }

    document_access_logs {
        uuid access_id PK
        uuid document_id FK
        uuid accessed_by_user_id FK
        varchar access_action
        timestamptz accessed_at
    }

    ocr_jobs {
        uuid ocr_job_id PK
        uuid document_id FK
        varchar ocr_status
        numeric confidence_score
        boolean unmasked_aadhaar_detected
        boolean is_authenticity_proof
        varchar extracted_masked_id
    }

    ocr_reviews {
        uuid ocr_review_id PK
        uuid ocr_job_id FK,UK
        uuid application_id FK
        boolean was_manually_corrected
        jsonb final_confirmed_values_jsonb
    }

    visitor_passes {
        uuid pass_id PK
        uuid application_id FK
        uuid pass_holder_person_id FK
        varchar pass_number UK
        uuid qr_token_id UK
        char qr_token_hash UK
        date valid_from_date
        date valid_until_date
        varchar pass_status
        uuid issued_by_user_id FK
        uuid revoked_by_admin_id FK
    }

    pass_status_history {
        uuid pass_history_id PK
        uuid pass_id FK
        varchar from_status
        varchar to_status
        uuid changed_by_user_id FK
    }

    pass_downloads {
        uuid download_id PK
        uuid pass_id FK
        varchar download_format
        varchar access_channel
        timestamptz downloaded_at
    }

    campus_gates {
        integer gate_id PK
        varchar gate_code UK
        varchar gate_name
        boolean is_active
        uuid created_by_admin_id FK
    }

    campus_movements {
        uuid movement_id PK
        uuid pass_id FK
        uuid application_id FK
        uuid pass_holder_person_id FK
        varchar movement_status
        timestamptz entry_at
        integer entry_gate_id FK
        uuid entry_officer_user_id FK
        timestamptz exit_at
        integer exit_gate_id FK
        uuid exit_officer_user_id FK
    }

    scan_logs {
        uuid scan_id PK
        uuid pass_id FK
        uuid movement_id FK
        uuid officer_user_id FK
        integer gate_id FK
        varchar attempted_action
        varchar scan_outcome
        varchar failure_reason_code
        timestamptz scanned_at
    }

    occupancy_corrections {
        uuid correction_id PK
        uuid movement_id FK,UK
        uuid corrected_by_admin_id FK
        varchar reason_code
        text justification_notes
        timestamptz corrected_exit_at
    }

    document_types ||--o{ visitor_persons : "identifies"
    visitor_categories ||--o{ visitor_applications : "classifies"
    visit_purposes ||--o{ visitor_applications : "specifies"
    visitor_persons ||--o{ visitor_applications : "applicant"
    visitor_persons ||--o{ visitor_applications : "actual_visitor"
    visitor_persons ||--o{ visitor_applications : "pass_holder"
    visitor_applications ||--o| litigant_application_details : "extends_litigant"
    visitor_applications ||--o| others_application_details : "extends_others"
    visitor_applications ||--o{ application_status_history : "tracks_status"
    visitor_applications ||--o| case_records : "verifies_case"
    visitor_applications ||--o{ documents : "attaches"
    visitor_persons ||--o{ documents : "belongs_to"
    document_types ||--o{ documents : "typed_as"
    documents ||--o{ document_access_logs : "logs_access"
    documents ||--o{ ocr_jobs : "processes_ocr"
    ocr_jobs ||--o| ocr_reviews : "reviewed_by_user"
    visitor_applications ||--o{ ocr_reviews : "records_review"
    visitor_applications ||--o{ visitor_passes : "issues_pass_unique_active"
    visitor_persons ||--o{ visitor_passes : "issued_to"
    visitor_passes ||--o{ pass_status_history : "tracks_lifecycle"
    visitor_passes ||--o{ pass_downloads : "logs_downloads"
    visitor_passes ||--o{ campus_movements : "records_visit_unique_open"
    visitor_applications ||--o{ campus_movements : "links_application"
    visitor_persons ||--o{ campus_movements : "tracks_person_unique_open"
    campus_gates ||--o{ campus_movements : "entry_and_exit_gate"
    visitor_passes ||--o{ scan_logs : "scanned_at_gate"
    campus_movements ||--o{ scan_logs : "confirms_movement"
    campus_gates ||--o{ scan_logs : "scanned_through"
    campus_movements ||--o| occupancy_corrections : "manually_closed_by"
```

### 1B. Identity, RBAC, Staff Governance, Settings, Audit & Supporting Services

```mermaid
erDiagram
    roles {
        integer role_id PK
        varchar role_code UK
        varchar role_name
        boolean is_active
    }

    permissions {
        integer permission_id PK
        varchar permission_code UK
        varchar module_code
    }

    role_permissions {
        integer role_id PK,FK
        integer permission_id PK,FK
    }

    users {
        uuid user_id PK
        varchar email UK
        varchar login_identifier UK
        varchar password_hash
        varchar full_name
        varchar account_status
        integer session_version
    }

    user_roles {
        uuid user_id PK,FK
        integer role_id PK,FK
        boolean is_primary
        uuid assigned_by_user_id FK
    }

    user_sessions {
        uuid session_id PK
        char session_token_hash UK
        uuid user_id FK
        integer active_gate_id FK
        timestamptz expires_at
        timestamptz revoked_at
    }

    account_verifications {
        uuid verification_id PK
        uuid target_user_id FK
        varchar account_type
        varchar decision_status
        uuid reviewed_by_admin_id FK
        boolean original_doc_verified
        timestamptz decided_at
    }

    police_profiles {
        uuid police_profile_id PK
        uuid user_id FK,UK
        varchar service_badge_number UK
        varchar rank_title
        varchar station_or_unit
        integer assigned_gate_id FK
        uuid service_doc_id FK
        varchar verification_status
        uuid verified_by_admin_id FK
    }

    employee_profiles {
        uuid employee_profile_id PK
        uuid user_id FK,UK
        varchar employee_code UK
        varchar designation
        varchar department_unit
        uuid auth_document_id FK
        boolean original_doc_verified
        varchar verification_status
        uuid verified_by_admin_id FK
    }

    documents {
        uuid document_id PK
        varchar storage_relative_path UK
    }

    campus_gates {
        integer gate_id PK
        varchar gate_code UK
    }

    system_settings {
        varchar setting_key PK
        varchar setting_group
        text setting_value
        boolean is_locked_finalized
        uuid updated_by_admin_id FK
    }

    system_setting_history {
        uuid setting_history_id PK
        varchar setting_key FK
        text old_value
        text new_value
        uuid changed_by_admin_id FK
    }

    audit_logs {
        bigserial audit_id PK
        uuid event_uuid UK
        timestamptz occurred_at
        uuid actor_user_id FK
        varchar event_category
        varchar action_type
        varchar target_entity_type
        varchar target_entity_id
        jsonb old_state_jsonb
        jsonb new_state_jsonb
    }

    notifications {
        uuid notification_id PK
        varchar event_type
        varchar channel
        uuid recipient_user_id FK
        varchar current_status
    }

    notification_attempts {
        uuid attempt_id PK
        uuid notification_id FK
        smallint attempt_number
        varchar attempt_status
    }

    integration_logs {
        uuid integration_log_id PK
        varchar service_name
        varchar outcome_status
        integer latency_ms
    }

    security_rate_limits {
        varchar bucket_key PK
        varchar scope_type
        integer hit_count
        timestamptz window_expires_at
    }

    roles ||--o{ role_permissions : "grants"
    permissions ||--o{ role_permissions : "assigned_to"
    users ||--o{ user_roles : "holds"
    roles ||--o{ user_roles : "assigned_via"
    users ||--o{ user_sessions : "authenticates"
    campus_gates ||--o{ user_sessions : "active_shift_gate"
    users ||--o{ account_verifications : "subject_of"
    users ||--o{ account_verifications : "reviewed_by_admin"
    users ||--o| police_profiles : "extends_police"
    campus_gates ||--o{ police_profiles : "assigned_gate"
    documents ||--o{ police_profiles : "optional_service_doc"
    users ||--o| employee_profiles : "extends_employee"
    documents ||--o{ employee_profiles : "mandatory_org_auth_doc"
    users ||--o{ system_settings : "updates"
    system_settings ||--o{ system_setting_history : "logs_change"
    users ||--o{ system_setting_history : "changed_by"
    users ||--o{ audit_logs : "actor"
    users ||--o{ notifications : "notifies"
    notifications ||--o{ notification_attempts : "delivers"
```

---

## 2. Key Relationship & Cardinality Summary

- **Many-to-Many (`M:N`) via Associative Tables:**
  - `roles` <-> `permissions` via `role_permissions`
  - `users` <-> `roles` via `user_roles`
- **One-to-One / Optional (`1:1` / `1:0..1`):**
  - `users` -> `police_profiles` (`user_id` UNIQUE FK)
  - `users` -> `employee_profiles` (`user_id` UNIQUE FK)
  - `visitor_applications` -> `litigant_application_details` (`application_id` PK+FK)
  - `visitor_applications` -> `others_application_details` (`application_id` PK+FK)
  - `visitor_applications` -> `case_records` (`application_id` UNIQUE FK)
  - `ocr_jobs` -> `ocr_reviews` (`ocr_job_id` UNIQUE FK)
  - `campus_movements` -> `occupancy_corrections` (`movement_id` UNIQUE FK)
- **Conditional `1:0..1` Enforced by Partial Unique Indexes:**
  - `visitor_applications` -> `visitor_passes`: Multiple historical/revoked passes permitted across re-issuance, **at most 1 `ACTIVE` pass** per application (`WHERE pass_status = 'ACTIVE'`).
  - `visitor_passes` -> `campus_movements`: Supports multiple same-day re-entry cycles if `PM-003` enables re-entry, **at most 1 unclosed `IN` (`exit_at IS NULL`)** per pass and per physical person at any instant.
- **Cross-Diagram User FKs (Admin & Police Actors):**
  - `users` is also referenced by `visitor_applications.reviewed_by_admin_id`, `application_status_history.changed_by_user_id`, `documents.verified_by_admin_id`, `document_access_logs.accessed_by_user_id`, `visitor_passes.issued_by_user_id` & `revoked_by_admin_id`, `pass_status_history.changed_by_user_id`, `campus_gates.created_by_admin_id`, `campus_movements.entry_officer_user_id` & `exit_officer_user_id`, `scan_logs.officer_user_id`, and `occupancy_corrections.corrected_by_admin_id`.
