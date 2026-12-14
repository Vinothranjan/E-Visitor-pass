-- ============================================================================
-- Migration 002: Phase 4 Authentication, 5-Role RBAC & Password Reset Tokens
-- Apply ONLY if database/schema.sql v1 was previously executed on evisitor_db.
-- ============================================================================

BEGIN;

CREATE TABLE IF NOT EXISTS password_reset_tokens (
    token_id     UUID        PRIMARY KEY DEFAULT gen_random_uuid(),
    user_id      UUID        NOT NULL REFERENCES users(user_id) ON DELETE CASCADE,
    token_hash   CHAR(64)    NOT NULL UNIQUE,
    expires_at   TIMESTAMPTZ NOT NULL,
    used_at      TIMESTAMPTZ,
    requested_ip INET,
    created_at   TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    CONSTRAINT chk_password_reset_expiry CHECK (expires_at > created_at)
);

CREATE INDEX IF NOT EXISTS idx_password_reset_active
    ON password_reset_tokens (user_id, expires_at)
    WHERE used_at IS NULL;

INSERT INTO roles (role_code, role_name, description, is_system_locked) VALUES
    ('SUPER_ADMIN',    'Super Administrator', 'Unrestricted platform governance including Admin account management and critical security settings', TRUE),
    ('PUBLIC_VISITOR', 'Public Visitor',      'Public registration, applicable application tracking, and visitor pass viewing', TRUE)
ON CONFLICT (role_code) DO NOTHING;

INSERT INTO permissions (permission_code, module_code, description) VALUES
    ('public.portal.access',   'M-1',  'Access public visitor registration, tracking, and pass pages'),
    ('employee.portal.access', 'M-18', 'Access approved Employee portal workspace'),
    ('employee.profile.view',  'M-18', 'View own verified employee profile and authorization record'),
    ('admin.accounts.manage',  'M-23', 'Create, approve, and manage Admin accounts (Super Admin only)')
ON CONFLICT (permission_code) DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.role_id, p.permission_id
FROM roles r
CROSS JOIN permissions p
WHERE r.role_code = 'SUPER_ADMIN'
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.role_id, p.permission_id
FROM roles r
JOIN permissions p ON p.permission_code IN ('employee.portal.access', 'employee.profile.view')
WHERE r.role_code = 'EMPLOYEE'
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.role_id, p.permission_id
FROM roles r
JOIN permissions p ON p.permission_code IN ('public.portal.access')
WHERE r.role_code = 'PUBLIC_VISITOR'
ON CONFLICT DO NOTHING;

-- Ensure operational ADMIN does not hold Super Admin exclusive account management unless explicitly granted
DELETE FROM role_permissions rp
USING roles r, permissions p
WHERE rp.role_id = r.role_id
  AND rp.permission_id = p.permission_id
  AND r.role_code = 'ADMIN'
  AND p.permission_code = 'admin.accounts.manage';

INSERT INTO system_settings (setting_key, setting_group, setting_value, value_type, is_public_safe, is_sensitive, is_locked_finalized, description) VALUES
    ('auth.password_reset_ttl_minutes', 'SECURITY_AUTH', '30', 'INTEGER', FALSE, FALSE, FALSE, 'Password reset token expiry minutes')
ON CONFLICT (setting_key) DO NOTHING;

COMMIT;
