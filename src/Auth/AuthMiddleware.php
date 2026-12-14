<?php
declare(strict_types=1);

namespace Cvms\Auth;

use Cvms\Core\AuditLogger;
use Cvms\Core\Csrf;

/**
 * Server-side route protection & CSRF enforcement middleware (M-23).
 * Never trusts client-supplied roles or frontend checks.
 */
final class AuthMiddleware
{
    public function __construct(
        private SessionManager $sessions,
        private RbacService $rbac,
        private AuditLogger $audit
    ) {
    }

    /**
     * Resolves current identity (authenticated staff user OR Public Visitor).
     */
    public function resolveContext(): array
    {
        $sessionUser = $this->sessions->getAuthenticatedUserContext();
        if ($sessionUser === null) {
            return $this->rbac->getPublicVisitorContext();
        }
        return $this->rbac->enrichAuthenticatedContext($sessionUser);
    }

    /**
     * Enforces authentication + role + optional permission on protected routes.
     * Returns enriched user context on success; throws AuthException on HTTP 401/403.
     */
    public function requireAccess(array $allowedRoles, ?string $requiredPermission = null): array
    {
        $ctx = $this->resolveContext();

        if (empty($ctx['is_authenticated'])) {
            throw new AuthException('Authentication required.', 401);
        }

        if (!$this->rbac->hasAnyRole($ctx, $allowedRoles)) {
            $this->audit->logStandalone(
                (string) $ctx['user_id'],
                (string) ($ctx['roles'][0] ?? 'UNKNOWN'),
                (string) ($ctx['email'] ?? ''),
                'SECURITY_EVENT',
                'UNAUTHORIZED_ROLE_ACCESS',
                'route',
                (string) ($_SERVER['REQUEST_URI'] ?? 'CLI'),
                'DENIED',
                'Missing required role from [' . implode(',', $allowedRoles) . ']'
            );
            throw new AuthException('Access denied for your role.', 403);
        }

        if ($requiredPermission !== null && !$this->rbac->hasPermission($ctx, $requiredPermission)) {
            $this->audit->logStandalone(
                (string) $ctx['user_id'],
                (string) ($ctx['roles'][0] ?? 'UNKNOWN'),
                (string) ($ctx['email'] ?? ''),
                'SECURITY_EVENT',
                'UNAUTHORIZED_PERMISSION_ACCESS',
                'permission',
                $requiredPermission,
                'DENIED',
                'Missing required permission: ' . $requiredPermission
            );
            throw new AuthException('Insufficient permissions for this action.', 403);
        }

        return $ctx;
    }

    /**
     * Verifies CSRF token on state-changing requests.
     */
    public function requireCsrf(?string $submittedToken): void
    {
        $this->sessions->startPhpSession();
        if (!Csrf::verify($submittedToken)) {
            $ctx = $this->resolveContext();
            $this->audit->logStandalone(
                $ctx['user_id'] ?? null,
                (string) ($ctx['roles'][0] ?? 'PUBLIC_VISITOR'),
                $ctx['email'] ?? null,
                'SECURITY_EVENT',
                'CSRF_VALIDATION_FAILED',
                'route',
                (string) ($_SERVER['REQUEST_URI'] ?? 'CLI'),
                'DENIED',
                'Invalid or missing CSRF token'
            );
            throw new AuthException('Security token expired or invalid. Please refresh and try again.', 403);
        }
    }
}
