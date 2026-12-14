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
        echo json_encode(['ok' => false, 'reason' => 'Method not allowed. Use POST.'], JSON_THROW_ON_ERROR);
        exit;
    }

    $c = cvms_container();
    $decision = strtoupper(trim((string) ($_POST['decision'] ?? '')));
    $requiredPerm = in_array($decision, ['CONFIRM_OUT', 'FLAG_DISCREPANCY'], true)
        ? 'gate.exit.confirm'
        : 'gate.entry.confirm';

    $user = $c['middleware']->requireAccess([RbacService::ROLE_POLICE], $requiredPerm);
    $csrfToken = (string) ($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    $c['middleware']->requireCsrf($csrfToken);

    $nonce = (string) ($_POST['inspection_nonce'] ?? '');
    $identityVerified = !empty($_POST['identity_verified']) && $_POST['identity_verified'] !== '0';
    $remarks = (string) ($_POST['remarks'] ?? '');
    $reason = (string) ($_POST['reason'] ?? '');

    if ($decision === 'CONFIRM_IN') {
        $res = $c['gateScan']->confirmEntry($user, $nonce, $identityVerified, $remarks);
    } elseif ($decision === 'REJECT_ENTRY') {
        $res = $c['gateScan']->rejectEntryIdentityMismatch($user, $nonce, $reason);
    } elseif ($decision === 'CONFIRM_OUT') {
        $res = $c['gateScan']->confirmExit($user, $nonce, $identityVerified, $remarks);
    } elseif ($decision === 'FLAG_DISCREPANCY') {
        $res = $c['gateScan']->flagExitDiscrepancy($user, $nonce, $reason);
    } else {
        throw new InvalidArgumentException('Unsupported gate verification decision.');
    }

    http_response_code(200);
    echo json_encode($res, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (AuthException $ae) {
    http_response_code($ae->getCode() >= 400 ? $ae->getCode() : 403);
    echo json_encode(['ok' => false, 'reason' => $ae->getMessage()], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (InvalidArgumentException $ie) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'reason' => $ie->getMessage()], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (RuntimeException $re) {
    $code = ($re->getCode() >= 400 && $re->getCode() < 500) ? $re->getCode() : 409;
    http_response_code($code);
    echo json_encode(['ok' => false, 'conflict' => true, 'reason' => $re->getMessage()], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'reason' => 'Unexpected gate processing failure.'], JSON_THROW_ON_ERROR);
}
