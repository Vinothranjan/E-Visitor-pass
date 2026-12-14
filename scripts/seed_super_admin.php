<?php
declare(strict_types=1);

/**
 * CLI-Only Initial Super Admin Bootstrap Script (Q-045).
 * Usage:
 *   php scripts/seed_super_admin.php --name="Chief System Admin" --id="SADM-001" --email="superadmin@court.gov.in"
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI execution only.');
}

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'bootstrap.php';

use Cvms\Auth\RbacService;
use Cvms\Core\PasswordHasher;
use Cvms\Core\Security;

$options = getopt('', ['name:', 'id:', 'email:', 'password::']);
$name = trim((string) ($options['name'] ?? ''));
$loginId = Security::normalizeIdentifier((string) ($options['id'] ?? ''));
$email = Security::normalizeEmail((string) ($options['email'] ?? ''));
$password = (string) ($options['password'] ?? '');

if ($name === '' || $loginId === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Usage: php scripts/seed_super_admin.php --name=\"Full Name\" --id=\"SADM-001\" --email=\"admin@court.gov.in\"\n");
    exit(1);
}

if ($password === '') {
    fwrite(STDOUT, "Enter strong password (min 8 chars, upper, lower, digit, symbol): ");
    $password = rtrim((string) fgets(STDIN), "\r\n");
}

$c = cvms_container(null, true);
$db = $c['db'];
/** @var PasswordHasher $hasher */
$hasher = $c['hasher'];
$audit = $c['audit'];

$pwHash = $hasher->hash($password);

$exists = $db->pdo()->prepare('SELECT 1 FROM users WHERE lower(email) = :e OR upper(login_identifier) = :l');
$exists->execute([':e' => $email, ':l' => $loginId]);
if ($exists->fetchColumn() !== false) {
    fwrite(STDERR, "Error: A user with that email or login identifier already exists.\n");
    exit(1);
}

$userId = $db->transaction(function ($db) use ($name, $email, $loginId, $pwHash, $audit): string {
    $uid = Security::uuidV4();
    $now = Security::utcNow();

    $uSql = sprintf(
        'INSERT INTO users (user_id, email, login_identifier, password_hash, full_name, account_status, created_at, updated_at)
         VALUES (%s, :e, :l, :h, :n, \'ACTIVE\', :c, :u)',
        $db->castUuid(':uid')
    );
    $db->pdo()->prepare($uSql)->execute([
        ':uid' => $uid, ':e' => $email, ':l' => $loginId, ':h' => $pwHash, ':n' => $name, ':c' => $now, ':u' => $now
    ]);

    $rid = (int) $db->pdo()->query("SELECT role_id FROM roles WHERE role_code = 'SUPER_ADMIN'")->fetchColumn();
    $urSql = sprintf(
        'INSERT INTO user_roles (user_id, role_id, is_primary, assigned_at) VALUES (%s, :rid, TRUE, :a)',
        $db->castUuid(':uid')
    );
    $db->pdo()->prepare($urSql)->execute([':uid' => $uid, ':rid' => $rid, ':a' => $now]);

    $audit->logTransactional(
        $uid,
        RbacService::ROLE_SUPER_ADMIN,
        $email,
        'ACCOUNT_GOVERNANCE',
        'SUPER_ADMIN_BOOTSTRAP_SEEDED',
        'users',
        $uid,
        'SUCCESS',
        'Initial Super Admin seeded via CLI bootstrap'
    );

    return $uid;
});

fwrite(STDOUT, "Super Admin created successfully.\nUser ID: {$userId}\nLogin Identifier: {$loginId}\n");
