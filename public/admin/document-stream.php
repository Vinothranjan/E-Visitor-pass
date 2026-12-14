<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use Cvms\Auth\AuthException;
use Cvms\Auth\RbacService;
use Cvms\Core\Security;
use Cvms\Core\View;

try {
    $c = cvms_container();
    $base = Security::baseUrl($c['config']);

    $user = $c['middleware']->requireAccess(
        [RbacService::ROLE_SUPER_ADMIN, RbacService::ROLE_ADMIN],
        'admin.document.manage'
    );

    $docId = trim((string) ($_GET['doc_id'] ?? ''));
    if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $docId)) {
        http_response_code(400);
        exit('Invalid document identifier.');
    }

    $doc = $c['vault']->prepareAuthorizedStream($docId, (string) $user['user_id'], 'VIEW_STREAM');

    $c['audit']->logStandalone(
        (string) $user['user_id'],
        (string) ($user['roles'][0] ?? 'ADMIN'),
        (string) ($user['email'] ?? ''),
        'DOCUMENT_ACCESS',
        'DOCUMENT_STREAM_VIEWED',
        'documents',
        $docId,
        'SUCCESS',
        'Admin inspected document via RBAC stream'
    );

    header('Content-Type: ' . $doc['mime_type']);
    header('Content-Length: ' . (string) filesize($doc['absolute_path']));
    header('Content-Disposition: inline; filename="' . $doc['original_filename_sanitized'] . '"');
    header('X-Content-Type-Options: nosniff');
    readfile($doc['absolute_path']);
    exit;
} catch (AuthException $ae) {
    $base = isset($c['config']) ? Security::baseUrl($c['config']) : '..';
    View::renderAccessDenied($ae, $base . '/admin/login.php', $base . '/index.php');
} catch (Throwable $e) {
    $debug = isset($c['config']['app']['debug']) ? (bool) $c['config']['app']['debug'] : false;
    View::renderFatalError($e, $debug, '../index.php');
}
