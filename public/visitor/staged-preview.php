<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

try {
    $c = cvms_container();
    $c['middleware']->resolveContext();

    $token = trim((string) ($_GET['token'] ?? ''));
    if ($token === '') {
        http_response_code(400);
        exit('Missing preview token.');
    }

    $entry = $c['visitorDocs']->getStagedDocumentForSession($token);
    if ($entry === null) {
        http_response_code(404);
        exit('Staged document preview expired or not found for this session.');
    }

    $staged = $entry['staged'];
    $path = (string) ($staged['staging_absolute_path'] ?? '');
    $mime = (string) ($staged['mime_type'] ?? 'application/octet-stream');
    $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', (string) ($staged['original_filename_sanitized'] ?? 'document')) ?? 'document';

    if ($path === '' || !is_file($path) || !is_readable($path)) {
        http_response_code(404);
        exit('Staged file not available.');
    }

    header('Content-Type: ' . $mime);
    header('Content-Length: ' . (string) filesize($path));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store, private');
    header('Content-Disposition: inline; filename="' . $safeName . '"');

    readfile($path);
    exit;
} catch (Throwable $e) {
    http_response_code(500);
    exit('Unable to stream staged document preview.');
}
