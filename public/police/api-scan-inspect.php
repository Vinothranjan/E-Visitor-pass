<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use Cvms\Auth\AuthException;
use Cvms\Auth\RbacService;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');

try {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        http_response_code(405);
        echo json_encode(['ok' => false, 'status' => 'ERROR', 'reason' => 'Method not allowed. Use POST.'], JSON_THROW_ON_ERROR);
        exit;
    }

    $c = cvms_container();
    $user = $c['middleware']->requireAccess([RbacService::ROLE_POLICE], 'gate.scan.execute');
    $csrfToken = (string) ($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    $c['middleware']->requireCsrf($csrfToken);

    $rawToken = (string) ($_POST['qr_payload'] ?? '');
    $inputMode = strtoupper(trim((string) ($_POST['input_mode'] ?? 'CAMERA')));

    $result = $c['gateScan']->inspectScan($user, $rawToken, $inputMode);
    http_response_code(200);
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (AuthException $ae) {
    http_response_code($ae->getCode() >= 400 ? $ae->getCode() : 403);
    echo json_encode(['ok' => false, 'status' => 'AUTH_ERROR', 'reason' => $ae->getMessage()], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'status' => 'SERVER_ERROR', 'reason' => 'Gate validation encountered an internal error.'], JSON_THROW_ON_ERROR);
}
