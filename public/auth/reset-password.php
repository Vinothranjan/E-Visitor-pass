<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use Cvms\Core\Csrf;
use Cvms\Core\Layout;
use Cvms\Core\Security;
use Cvms\Core\View;

try {
    $c = cvms_container();
    $config = $c['config'];
    $base = Security::baseUrl($config);
    $c['sessions']->startPhpSession();

    $token = (string) ($_REQUEST['token'] ?? '');
    $error = null;
    $done = false;

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $c['middleware']->requireCsrf($_POST['csrf_token'] ?? null);
        try {
            $res = $c['passwordReset']->resetWithToken(
                $token,
                (string) ($_POST['new_password'] ?? ''),
                (string) ($_POST['confirm_password'] ?? '')
            );
            if (!empty($res['ok'])) {
                $done = true;
            } else {
                $error = (string) ($res['error'] ?? 'Password reset failed.');
            }
        } catch (InvalidArgumentException $ie) {
            $error = $ie->getMessage();
        }
    }

    Layout::renderHead('Reset Password', $base . '/assets');
    Layout::renderPublicHeader($base . '/index.php', 'Complete Password Reset (M-23)', [
        ['href' => $base . '/index.php', 'label' => 'Home', 'class' => 'cvms-btn cvms-btn--secondary cvms-btn--sm'],
    ]);
?>
<main class="visitor-main" style="max-width:480px;">
  <div class="cvms-card">
    <div class="cvms-card__header"><h1 class="cvms-card__title" style="font-size: var(--text-h2);">Set New Password</h1></div>
    <?php if ($error !== null): ?>
      <div class="cvms-alert cvms-alert--danger" style="margin-bottom: var(--space-4);"><?= Security::escape($error) ?></div>
    <?php endif; ?>
    <?php if ($done): ?>
      <div class="cvms-alert cvms-alert--success">Password updated cleanly and prior sessions revoked. You may now sign in to your portal.</div>
    <?php else: ?>
      <form method="post" action="">
        <?= Csrf::inputField() ?>
        <input type="hidden" name="token" value="<?= Security::escape($token) ?>">
        <div class="cvms-field" style="margin-bottom: var(--space-3);">
          <label class="cvms-label" for="new_password">New Password <span class="cvms-required">*</span></label>
          <input class="cvms-input" id="new_password" name="new_password" type="password" required>
          <span class="cvms-hint">Min 8 chars, upper, lower, number, and symbol.</span>
        </div>
        <div class="cvms-field" style="margin-bottom: var(--space-4);">
          <label class="cvms-label" for="confirm_password">Confirm New Password <span class="cvms-required">*</span></label>
          <input class="cvms-input" id="confirm_password" name="confirm_password" type="password" required>
        </div>
        <button type="submit" class="cvms-btn cvms-btn--primary" style="width:100%;">Update Password</button>
      </form>
    <?php endif; ?>
  </div>
</main>
<?php
    Layout::renderFooter($base . '/assets');
} catch (Throwable $e) {
    $config = $config ?? ['app' => ['debug' => false]];
    View::renderFatalError($e, (bool) ($config['app']['debug'] ?? false), '../index.php');
}
