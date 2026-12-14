<?php
declare(strict_types=1);

namespace Cvms\Core;

/**
 * Session-bound CSRF token management (M-23).
 */
final class Csrf
{
    private const SESSION_KEY = '_cvms_csrf_token';

    private static function sessionReady(): bool
    {
        return session_status() === PHP_SESSION_ACTIVE || PHP_SAPI === 'cli';
    }

    public static function token(): string
    {
        if (!self::sessionReady()) {
            throw new \RuntimeException('Active session required for CSRF token generation.');
        }
        if (empty($_SESSION[self::SESSION_KEY]) || !is_string($_SESSION[self::SESSION_KEY])) {
            $_SESSION[self::SESSION_KEY] = bin2hex(random_bytes(32));
        }
        return $_SESSION[self::SESSION_KEY];
    }

    public static function inputField(): string
    {
        return '<input type="hidden" name="csrf_token" value="' . Security::escape(self::token()) . '">';
    }

    public static function verify(?string $submittedToken): bool
    {
        if (!self::sessionReady() || empty($_SESSION[self::SESSION_KEY])) {
            return false;
        }
        if (!is_string($submittedToken) || $submittedToken === '') {
            return false;
        }
        return hash_equals($_SESSION[self::SESSION_KEY], $submittedToken);
    }

    public static function rotate(): void
    {
        if (self::sessionReady()) {
            $_SESSION[self::SESSION_KEY] = bin2hex(random_bytes(32));
        }
    }
}
