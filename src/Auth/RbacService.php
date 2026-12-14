<?php
declare(strict_types=1);

namespace Cvms\Auth;

use Cvms\Core\Database;
use PDO;

/**
 * Role-Based Access Control resolution across all 5 approved roles:
 * SUPER_ADMIN, ADMIN, POLICE, EMPLOYEE, PUBLIC_VISITOR (M-23).
 */
final class RbacService
{
    public const ROLE_SUPER_ADMIN    = 'SUPER_ADMIN';
    public const ROLE_ADMIN          = 'ADMIN';
    public const ROLE_POLICE         = 'POLICE';
    public const ROLE_EMPLOYEE       = 'EMPLOYEE';
    public const ROLE_PUBLIC_VISITOR = 'PUBLIC_VISITOR';

    public function __construct(private Database $db)
    {
    }

    public function getUserRoles(string $userId): array
    {
        $sql = sprintf(
            'SELECT r.role_code
             FROM user_roles ur
             JOIN roles r ON r.role_id = ur.role_id
             WHERE ur.user_id = %s AND r.is_active = TRUE
             ORDER BY ur.is_primary DESC, r.role_code ASC',
            $this->db->castUuid(':uid')
        );
        $stmt = $this->db->pdo()->prepare($sql);
        $stmt->execute([':uid' => $userId]);
        $roles = $stmt->fetchAll(PDO::FETCH_COLUMN);
        return is_array($roles) ? $roles : [];
    }

    public function getUserPermissions(string $userId): array
    {
        $sql = sprintf(
            'SELECT DISTINCT p.permission_code
             FROM user_roles ur
             JOIN roles r ON r.role_id = ur.role_id
             JOIN role_permissions rp ON rp.role_id = r.role_id
             JOIN permissions p ON p.permission_id = rp.permission_id
             WHERE ur.user_id = %s AND r.is_active = TRUE
             ORDER BY p.permission_code ASC',
            $this->db->castUuid(':uid')
        );
        $stmt = $this->db->pdo()->prepare($sql);
        $stmt->execute([':uid' => $userId]);
        $perms = $stmt->fetchAll(PDO::FETCH_COLUMN);
        return is_array($perms) ? $perms : [];
    }

    public function getPublicVisitorContext(): array
    {
        $stmt = $this->db->pdo()->prepare(
            "SELECT DISTINCT p.permission_code
             FROM roles r
             JOIN role_permissions rp ON rp.role_id = r.role_id
             JOIN permissions p ON p.permission_id = rp.permission_id
             WHERE r.role_code = 'PUBLIC_VISITOR' AND r.is_active = TRUE"
        );
        $stmt->execute();
        $perms = $stmt->fetchAll(PDO::FETCH_COLUMN);

        return [
            'is_authenticated' => false,
            'user_id'          => null,
            'full_name'        => 'Public Visitor',
            'roles'            => [self::ROLE_PUBLIC_VISITOR],
            'permissions'      => is_array($perms) ? $perms : ['public.portal.access'],
        ];
    }

    public function enrichAuthenticatedContext(array $sessionUser): array
    {
        $userId = (string) $sessionUser['user_id'];
        $sessionUser['roles'] = $this->getUserRoles($userId);
        $sessionUser['permissions'] = $this->getUserPermissions($userId);
        return $sessionUser;
    }

    public function hasAnyRole(array $context, array $allowedRoles): bool
    {
        $userRoles = $context['roles'] ?? [];
        foreach ($allowedRoles as $role) {
            if (in_array($role, $userRoles, true)) {
                return true;
            }
        }
        return false;
    }

    public function hasPermission(array $context, string $permissionCode): bool
    {
        $perms = $context['permissions'] ?? [];
        return in_array($permissionCode, $perms, true);
    }
}
