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

    $message = null;
    $error = null;
    $devToken = null;

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $c['middleware']->requireCsrf($_POST['csrf_token'] ?? null);
        $res = $c['passwordReset']->requestReset((string) ($_POST['email'] ?? ''));
        if (!empty($res['ok'])) {
            $message = (string) $res['message'];
            if (!empty($res['dev_token']) && ($config['app']['env'] ?? '') === 'development') {
                $devToken = (string) $res['dev_token'];
            }
        } else {
            $error = (string) ($res['message'] ?? 'Unable to process request.');
        }
    }

    Layout::renderHead('Forgot Password', $base . '/assets');
    Layout::renderPublicHeader($base . '/index.php', 'Staff Password Recovery (M-23)', [
        ['href' => $base . '/index.php', 'label' => 'Home', 'class' => 'cvms-btn cvms-btn--secondary cvms-btn--sm'],
    ]);
?>
<main class="visitor-main" style="max-width:480px;">
  <div class="cvms-card">
    <div class="cvms-card__header">
      <div>
        <h1 class="cvms-card__title" style="font-size: var(--text-h2);">Staff Password Reset Request</h1>
        <p class="cvms-card__subtitle">Applies only to ACTIVE verified staff accounts.</p>
      </div>
    </div>
    <?php if ($error !== null): ?>
      <div class="cvms-alert cvms-alert--danger" style="margin-bottom: var(--space-4);"><?= Security::escape($error) ?></div>
    <?php endif; ?>
    <?php if ($message !== null): ?>
      <div class="cvms-alert cvms-alert--success" style="margin-bottom: var(--space-4);">
        <div>
          <?= Security::escape($message) ?>
          <?php if ($devToken !== null): ?>
            <div style="margin-top:8px;"><strong>Dev Environment Reset Link:</strong><br>
              <a class="mono" href="<?= Security::escape($base . '/auth/reset-password.php?token=' . urlencode($devToken)) ?>">Open Reset Form</a>
            </div>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
    <form method="post" action="">
      <?= Csrf::inputField() ?>
      <div class="cvms-field" style="margin-bottom: var(--space-4);">
        <label class="cvms-label" for="email">Official Staff Email <span class="cvms-required">*</span></label>
        <input class="cvms-input" id="email" name="email" type="email" required autocomplete="email">
      </div>
      <button type="submit" class="cvms-btn cvms-btn--primary" style="width:100%;">Request Reset Token</button>
    </form>
  </div>
</main>
<?php
    Layout::renderFooter($base . '/assets');
} catch (Throwable $e) {
    $config = $config ?? ['app' => ['debug' => false]];
    View::renderFatalError($e, (bool) ($config['app']['debug'] ?? false), '../index.php');
}
