# Phase 6: Database Integration & Migration Details

**Document ID:** `CVMS-P6-06`  
**Schema:** [database/schema.sql](../../database/schema.sql)  
**Migration:** [database/migrations/003_phase6_passes_tracking.sql](../../database/migrations/003_phase6_passes_tracking.sql)

---

## 1. Existing Phase 3 Schema Verification

The Phase 3 normalized schema (`evisitor_db`) already provided core structures for Phase 6:
- `visitor_applications` (`reference_number`, `requires_admin_approval`, `workflow_status`, `reviewed_by_admin_id`, `reviewed_at`, `public_rejection_reason`, `internal_admin_notes`)
- `application_status_history` (`SUBMITTED`, `UNDER_VERIFICATION`, `APPROVED`, `REJECTED`, `PASS_GENERATED`)
- `case_records` (`lookup_outcome`, `is_officially_verified`, `official_hearing_date`, `official_snapshot_jsonb`, `manual_*`)
- `visitor_passes` (`pass_id`, `application_id`, `pass_holder_person_id`, `pass_number`, `qr_token_id`, `qr_token_hash`, `qr_key_version`, `issuance_mode`, `valid_from_date`, `valid_until_date`, `valid_from_time`, `valid_until_time`, `allow_reentry`, `validity_metadata_jsonb`, `pass_status`, `revoked_by_admin_id`, `revoked_at`, `revocation_reason`)
- Partial unique index `uq_active_pass_per_application` (`ON visitor_passes (application_id) WHERE pass_status = 'ACTIVE'`)
- `pass_status_history`, `pass_downloads`, `notifications`, `notification_attempts`, `audit_logs`, `system_settings`

---

## 2. Safe Additive Changes (`Migration 003`)

Three non-destructive schema extensions were added safely in `database/migrations/003_phase6_passes_tracking.sql` and synchronized in `database/schema.sql`:

1. **`daily_counters` Table:**
   ```sql
   CREATE TABLE IF NOT EXISTS daily_counters (
       counter_key VARCHAR(40) PRIMARY KEY,
       last_val    BIGINT      NOT NULL DEFAULT 0 CHECK (last_val >= 0)
   );
   ```
   Enables collision-free atomic generation of daily sequential pass numbers (`CVP-YYYYMMDD-000001`, `-000002`, ...) across concurrent PostgreSQL transactions without dropping or altering existing pass data.

2. **`COMPLETED` Status Alignment:**
   - Widened `visitor_passes.pass_status` and `pass_status_history.to_status` CHECK constraints to allow `'COMPLETED'` alongside existing `'ACTIVE'`, `'USED'`, `'EXPIRED'`, `'REVOKED'`, and `'CANCELLED'`.
   - Zero existing data affected.

3. **CNR Recheck Audit Columns & Index:**
   - Added nullable `cnr_recheck_outcome VARCHAR(30)` and `cnr_last_rechecked_at TIMESTAMPTZ` to `case_records` so Admin-triggered `M-24` re-checks preserve attempt outcomes without modifying `is_officially_verified` unless `FOUND_VERIFIED` succeeds.
   - Added `idx_visitor_passes_app_status ON visitor_passes (application_id, pass_status, issued_at DESC)` to accelerate `M-7` & `M-14` lookups.

> [!NOTE]
> Per Phase 3/6 boundaries, `Migration 003` and `schema.sql` have NOT been executed against a live local database because PostgreSQL Server is not running on port `5432` in the development host yet.
