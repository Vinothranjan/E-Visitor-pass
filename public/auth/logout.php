<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use Cvms\Core\Security;
use Cvms\Core\View;

try {
    $c = cvms_container();
    $base = Security::baseUrl($c['config']);

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        http_response_code(405);
        exit('Method Not Allowed. Logout requires POST with valid CSRF token.');
    }

    $c['middleware']->requireCsrf($_POST['csrf_token'] ?? null);
    $redirect = (string) ($_POST['redirect_to'] ?? ($base . '/index.php'));
    if (!str_starts_with($redirect, '/')) {
        $redirect = $base . '/index.php';
    }

    $c['auth']->logout();
    View::redirect($redirect);
} catch (Throwable $e) {
    $config = $config ?? ['app' => ['debug' => false]];
    View::renderFatalError($e, (bool) ($config['app']['debug'] ?? false), '../index.php');
}
