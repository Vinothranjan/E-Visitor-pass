<?php
declare(strict_types=1);

namespace Cvms\Core;

/**
 * Security headers, XSS escaping, UUID generation, and input utilities (M-28).
 */
final class Security
{
    public static function sendSecurityHeaders(): void
    {
        if (headers_sent()) {
            return;
        }
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(self), microphone=(), geolocation=()');
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data: blob:; form-action 'self'; frame-ancestors 'none'; base-uri 'self'");
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
    }

    public static function escape(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);
        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12)
        );
    }

    public static function clientIp(): string
    {
        $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
        return filter_var($remote, FILTER_VALIDATE_IP) ? $remote : '127.0.0.1';
    }

    public static function userAgentSummary(): string
    {
        $ua = trim((string) ($_SERVER['HTTP_USER_AGENT'] ?? 'CLI'));
        return mb_substr(preg_replace('/[\r\n\t]+/', ' ', $ua) ?? 'CLI', 0, 240);
    }

    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    public static function normalizeIdentifier(string $identifier): string
    {
        return mb_strtoupper(trim($identifier));
    }

    public static function utcNow(): string
    {
        return gmdate('Y-m-d H:i:sP');
    }

    public static function utcAddMinutes(int $minutes): string
    {
        return gmdate('Y-m-d H:i:sP', time() + ($minutes * 60));
    }

    public static function maskEmail(string $email): string
    {
        $parts = explode('@', $email, 2);
        if (count($parts) !== 2) {
            return '***';
        }
        $local = $parts[0];
        $visible = mb_substr($local, 0, min(2, mb_strlen($local)));
        return $visible . str_repeat('*', max(3, mb_strlen($local) - mb_strlen($visible))) . '@' . $parts[1];
    }

    public static function isHttpsRequest(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        return isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443;
    }

    public static function baseUrl(array $config): string
    {
        $configured = rtrim((string) ($config['app']['base_url'] ?? ''), '/');
        if ($configured !== '') {
            return $configured;
        }
        $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        $pos = strpos($scriptName, '/public/');
        if ($pos !== false) {
            return substr($scriptName, 0, $pos + 7);
        }
        return '';
    }
}
