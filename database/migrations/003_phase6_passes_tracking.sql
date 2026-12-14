-- ============================================================================
-- Migration 003: Phase 6 Visitor Pass Generation (M-6), Tracking (M-7), QR (M-26)
-- Safe additive migration for existing evisitor_db installations.
-- ============================================================================

BEGIN;

-- 1. Concurrency-safe daily counters for sequential pass numbers (e.g. CVP-20261212-000001)
CREATE TABLE IF NOT EXISTS daily_counters (
    counter_key VARCHAR(40) PRIMARY KEY,
    last_val    BIGINT      NOT NULL DEFAULT 0 CHECK (last_val >= 0)
);

-- 2. Support COMPLETED pass status alongside schema.sql's existing pass_status set
ALTER TABLE visitor_passes
    DROP CONSTRAINT IF EXISTS visitor_passes_pass_status_check;
ALTER TABLE visitor_passes
    ADD CONSTRAINT visitor_passes_pass_status_check
    CHECK (pass_status IN ('ACTIVE', 'USED', 'COMPLETED', 'EXPIRED', 'REVOKED', 'CANCELLED'));

ALTER TABLE pass_status_history
    DROP CONSTRAINT IF EXISTS pass_status_history_to_status_check;
ALTER TABLE pass_status_history
    ADD CONSTRAINT pass_status_history_to_status_check
    CHECK (to_status IN ('ACTIVE', 'USED', 'COMPLETED', 'EXPIRED', 'REVOKED', 'CANCELLED'));

-- 3. Track Admin-triggered M-24 CNR re-verification metadata cleanly on case_records
ALTER TABLE case_records
    ADD COLUMN IF NOT EXISTS cnr_recheck_outcome VARCHAR(30),
    ADD COLUMN IF NOT EXISTS cnr_last_rechecked_at TIMESTAMPTZ;

-- 4. Track pass status lookups on M-7 & Admin overview efficiently
CREATE INDEX IF NOT EXISTS idx_visitor_passes_app_status
    ON visitor_passes (application_id, pass_status, issued_at DESC);

COMMIT;
