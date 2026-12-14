<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use Cvms\Core\Csrf;
use Cvms\Integration\CaseLookupResult;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');

try {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        http_response_code(405);
        echo json_encode(['ok' => false, 'error' => 'Method not allowed. Use POST.'], JSON_THROW_ON_ERROR);
        exit;
    }

    $c = cvms_container();
    $c['middleware']->resolveContext();

    $csrfToken = (string) ($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!Csrf::verify($csrfToken)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Security token expired or invalid. Please reload the page.'], JSON_THROW_ON_ERROR);
        exit;
    }

    $cnrRaw = (string) ($_POST['cnr_number'] ?? '');
    $result = $c['caseVerification']->lookupAndCache($cnrRaw);

    $statusCode = 200;
    if ($result->status === CaseLookupResult::STATUS_INVALID_FORMAT) {
        $statusCode = 400;
    } elseif ($result->message !== null && str_contains($result->message, 'Too many CNR')) {
        $statusCode = 429;
    }
    http_response_code($statusCode);

    echo json_encode([
        'ok'                      => $statusCode === 200,
        'result'                  => $result->toPublicArray(),
        'manual_fallback_allowed' => $c['caseVerification']->isManualFallbackAllowed(),
    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'ok'    => false,
        'error' => 'Unable to process CNR lookup right now.',
    ], JSON_THROW_ON_ERROR);
}
