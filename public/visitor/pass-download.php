<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use Cvms\Core\Security;

try {
    $c = cvms_container();
    $ctx = $c['middleware']->resolveContext();

    $passId = trim((string) ($_GET['pass_id'] ?? ''));
    $format = strtolower(trim((string) ($_GET['format'] ?? 'pdf')));
    $channel = strtoupper(trim((string) ($_GET['channel'] ?? 'SUBMISSION_SESSION')));

    if ($passId === '') {
        http_response_code(400);
        exit('Missing pass_id parameter.');
    }

    $isAdmin = $c['rbac']->hasPermission($ctx, 'admin.visitor.manage');
    $isOwnerSession = $c['passService']->isPassAuthorizedInSession($passId);

    if (!$isAdmin && !$isOwnerSession) {
        http_response_code(403);
        exit('Access denied. Please verify ownership via M-7 Tracking or Admin portal first.');
    }

    if ($format === 'png_qr' || $format === 'png') {
        $file = $c['passService']->renderQrPngDownload($passId, $channel);
    } else {
        $file = $c['passService']->renderPdfDownload($passId, $channel);
    }

    header('Content-Type: ' . $file['mime']);
    header('Content-Length: ' . (string) strlen($file['bytes']));
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $file['filename']) . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');

    echo $file['bytes'];
    exit;
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo $e->getMessage();
    exit;
} catch (Throwable $e) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Unable to generate requested pass download.';
    exit;
}
