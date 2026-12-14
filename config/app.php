<?php
declare(strict_types=1);

/**
 * Loads environment variables from config/.env (outside public webroot)
 * and returns typed application configuration.
 */
return (static function (): array {
    $rootDir = dirname(__DIR__);
    $envPath = $rootDir . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . '.env';

    if (is_file($envPath) && is_readable($envPath)) {
        $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (is_array($lines)) {
            foreach ($lines as $line) {
                $trimmed = trim($line);
                if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                    continue;
                }
                $eqPos = strpos($trimmed, '=');
                if ($eqPos === false) {
                    continue;
                }
                $key = trim(substr($trimmed, 0, $eqPos));
                $val = trim(substr($trimmed, $eqPos + 1));
                if ((str_starts_with($val, '"') && str_ends_with($val, '"'))
                    || (str_starts_with($val, "'") && str_ends_with($val, "'"))) {
                    $val = substr($val, 1, -1);
                }
                if ($key !== '' && getenv($key) === false) {
                    putenv($key . '=' . $val);
                    $_ENV[$key] = $val;
                }
            }
        }
    }

    $env = static function (string $key, string $default = ''): string {
        $val = getenv($key);
        return $val === false ? $default : (string) $val;
    };

    $vaultRaw = $env('VAULT_ROOT_PATH', $rootDir . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'vault');
    if (!preg_match('/^([A-Za-z]:[\\\\\\/]|[\\\\\\/])/', $vaultRaw)) {
        $vaultRaw = $rootDir . DIRECTORY_SEPARATOR . ltrim($vaultRaw, './\\');
    }

    $stagingRaw = $env('STAGING_ROOT_PATH', $rootDir . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'staging');
    if (!preg_match('/^([A-Za-z]:[\\\\\\/]|[\\\\\\/])/', $stagingRaw)) {
        $stagingRaw = $rootDir . DIRECTORY_SEPARATOR . ltrim($stagingRaw, './\\');
    }

    // Resolve HMAC secret for M-26 QR tokens (env var preferred; persistent non-webroot secret key fallback in dev)
    $qrSecret = $env('QR_HMAC_SECRET', '');
    if ($qrSecret === '' || $qrSecret === 'CHANGE_ME_64_HEX_QR_SIGNING_SECRET') {
        $keyFile = $rootDir . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . '.qr_secret.key';
        if (is_file($keyFile) && is_readable($keyFile)) {
            $qrSecret = trim((string) file_get_contents($keyFile));
        }
        if ($qrSecret === '') {
            if (!is_dir(dirname($keyFile))) {
                @mkdir(dirname($keyFile), 0750, true);
            }
            $qrSecret = bin2hex(random_bytes(32));
            @file_put_contents($keyFile, $qrSecret);
        }
    }

    return [
        'app' => [
            'env'      => $env('APP_ENV', 'development'),
            'name'     => $env('APP_NAME', 'Court Visitor Management System'),
            'timezone' => $env('APP_TIMEZONE', 'Asia/Kolkata'),
            'base_url' => rtrim($env('APP_BASE_URL', ''), '/'),
            'debug'    => filter_var($env('APP_DEBUG', 'false'), FILTER_VALIDATE_BOOLEAN),
        ],
        'db' => [
            'driver' => $env('DB_DRIVER', 'pgsql'),
            'host'   => $env('DB_HOST', '127.0.0.1'),
            'port'   => (int) $env('DB_PORT', '5432'),
            'name'   => $env('DB_NAME', 'evisitor_db'),
            'user'   => $env('DB_USER', 'cvms_app'),
            'pass'   => $env('DB_PASS', ''),
        ],
        'session' => [
            'name'             => $env('SESSION_NAME', 'CVMS_SESSID'),
            'secure_cookie'    => filter_var($env('SESSION_SECURE_COOKIE', 'false'), FILTER_VALIDATE_BOOLEAN),
            'idle_minutes'     => max(5, (int) $env('SESSION_IDLE_MINUTES', '30')),
            'absolute_minutes' => max(30, (int) $env('SESSION_ABSOLUTE_MINUTES', '480')),
        ],
        'vault' => [
            'root_path'          => $vaultRaw,
            'staging_path'       => $stagingRaw,
            'max_auth_doc_bytes' => max(102400, (int) $env('MAX_AUTH_DOC_BYTES', '5242880')),
            'allowed_mimes'      => ['image/jpeg', 'image/png', 'application/pdf'],
        ],
        'cnr' => [
            'api_url'         => $env('CNR_API_URL', ''),
            'api_key'         => $env('CNR_API_KEY', ''),
            'timeout_seconds' => max(2, (int) $env('CNR_TIMEOUT_SECONDS', '5')),
            'verify_tls'      => filter_var($env('CNR_VERIFY_TLS', 'true'), FILTER_VALIDATE_BOOLEAN),
        ],
        'ocr' => [
            'engine'          => $env('OCR_ENGINE', 'tesseract'),
            'tesseract_path'  => $env('TESSERACT_PATH', ''),
            'language'        => $env('OCR_LANGUAGE', 'eng'),
            'timeout_seconds' => max(5, (int) $env('OCR_TIMEOUT_SECONDS', '15')),
        ],
        'qr' => [
            'key_version' => $env('QR_KEY_VERSION', 'CVMS1'),
            'hmac_secret' => $qrSecret,
        ],
        'notifications' => [
            'from_email' => $env('MAIL_FROM_ADDRESS', 'no-reply@courtcampus.local'),
            'from_name'  => $env('MAIL_FROM_NAME', 'Court Visitor Management System'),
        ],
    ];
})();
