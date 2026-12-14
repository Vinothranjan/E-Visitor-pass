<?php
declare(strict_types=1);

namespace Cvms\Core;

use Cvms\Auth\AuthException;
use Throwable;

/**
 * Shared HTML view helpers adhering to the Phase 2 Design System (Zero inline JS).
 */
final class View
{
    public static function redirect(string $path): never
    {
        header('Location: ' . $path, true, 302);
        exit;
    }

    public static function renderAccessDenied(AuthException $e, string $loginUrl, string $homeUrl): never
    {
        http_response_code($e->httpCode());
        if ($e->httpCode() === 401) {
            self::redirect($loginUrl);
        }
        self::renderErrorPage(403, 'Access Denied', $e->getMessage(), $homeUrl);
    }

    public static function renderFatalError(Throwable $e, bool $debug, string $homeUrl): never
    {
        error_log('[CVMS Unhandled Error] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
        $code = $e->getCode() === 503 ? 503 : 500;
        http_response_code($code);
        $msg = $debug
            ? $e->getMessage()
            : ($code === 503
                ? 'Database service is temporarily unavailable. Ensure PostgreSQL is running and configured.'
                : 'An unexpected error occurred while processing your request.');
        self::renderErrorPage($code, $code === 503 ? 'Service Unavailable' : 'System Error', $msg, $homeUrl);
    }

    private static function renderErrorPage(int $statusCode, string $title, string $message, string $homeUrl): never
    {
        $escTitle = Security::escape($title);
        $escMsg = Security::escape($message);
        $escHome = Security::escape($homeUrl);
        $base = rtrim(dirname($homeUrl), '/');
        if ($base === '.' || $base === '\\') {
            $base = '';
        }
        $cssBase = Security::escape($base . '/assets/css');
        echo <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>{$statusCode} — {$escTitle}</title>
  <link rel="stylesheet" href="{$cssBase}/tokens.css">
  <link rel="stylesheet" href="{$cssBase}/components.css">
  <link rel="stylesheet" href="{$cssBase}/portals.css">
</head>
<body>
  <main class="visitor-main" style="margin-top:4rem;">
    <div class="cvms-card cvms-card--status-danger">
      <div class="cvms-card__header">
        <h1 class="cvms-card__title" style="font-size: var(--text-h1);">{$statusCode} — {$escTitle}</h1>
        <span class="cvms-badge cvms-badge--danger">Protected Route</span>
      </div>
      <p>{$escMsg}</p>
      <a class="cvms-btn cvms-btn--primary" href="{$escHome}">Return to Home</a>
    </div>
  </main>
</body>
</html>
HTML;
        exit;
    }
}
