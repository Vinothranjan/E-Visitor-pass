<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use Cvms\Core\Csrf;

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

    if (empty($_FILES['supporting_document']) || !is_array($_FILES['supporting_document'])) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Please select a supporting government-issued document file to upload.'], JSON_THROW_ON_ERROR);
        exit;
    }

    $docTypeCode = strtoupper(trim((string) ($_POST['doc_type_code'] ?? 'MASKED_AADHAAR')));
    $result = $c['visitorDocs']->uploadAndExtract($_FILES['supporting_document'], $docTypeCode, true);

    http_response_code(200);
    echo json_encode([
        'ok'   => true,
        'data' => $result,
    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode([
        'ok'    => false,
        'error' => $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'ok'    => false,
        'error' => 'Unexpected error while staging uploaded document.',
    ], JSON_THROW_ON_ERROR);
}
