<?php
declare(strict_types=1);

namespace Cvms\Core;

use InvalidArgumentException;

/**
 * Password complexity validator and Argon2id hashing service (M-23).
 */
final class PasswordHasher
{
    private const DUMMY_HASH = '$argon2id$v=19$m=65536,t=4,p=1$bXlzYWx0cGxhY2Vob2xkZXI$m2M5YzI0OGFhNzY4YjBmM2YwYTViNmM3ZDhjOWQwZTE';

    public function hash(string $plainPassword): string
    {
        $this->assertComplexity($plainPassword);
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
        return password_hash($plainPassword, $algo);
    }

    public function verify(string $plainPassword, string $storedHash): bool
    {
        if ($plainPassword === '' || $storedHash === '') {
            return false;
        }
        return password_verify($plainPassword, $storedHash);
    }

    /**
     * Constant-time dummy check when login identifier does not exist (prevents user enumeration).
     */
    public function verifyDummy(string $plainPassword): void
    {
        password_verify($plainPassword, self::DUMMY_HASH);
    }

    public function needsRehash(string $storedHash): bool
    {
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
        return password_needs_rehash($storedHash, $algo);
    }

    public function assertComplexity(string $password): void
    {
        $errors = [];
        if (mb_strlen($password) < 8) {
            $errors[] = 'at least 8 characters';
        }
        if (!preg_match('/[A-Z]/', $password)) {
            $errors[] = 'one uppercase letter';
        }
        if (!preg_match('/[a-z]/', $password)) {
            $errors[] = 'one lowercase letter';
        }
        if (!preg_match('/[0-9]/', $password)) {
            $errors[] = 'one number';
        }
        if (!preg_match('/[^A-Za-z0-9]/', $password)) {
            $errors[] = 'one special character';
        }
        if ($errors !== []) {
            throw new InvalidArgumentException('Password must contain ' . implode(', ', $errors) . '.');
        }
    }
}
