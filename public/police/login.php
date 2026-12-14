<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use Cvms\Auth\AuthService;
use Cvms\Auth\RbacService;
use Cvms\Core\Csrf;
use Cvms\Core\Layout;
use Cvms\Core\Security;
use Cvms\Core\View;

try {
    $c = cvms_container();
    $base = Security::baseUrl($c['config']);
    $ctx = $c['middleware']->resolveContext();

    if (!empty($ctx['is_authenticated']) && $c['rbac']->hasAnyRole($ctx, [RbacService::ROLE_POLICE])) {
        View::redirect($base . '/police/dashboard.php');
    }

    $error = null;
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $c['middleware']->requireCsrf($_POST['csrf_token'] ?? null);
        $res = $c['auth']->login(
            AuthService::PORTAL_POLICE,
            (string) ($_POST['identifier'] ?? ''),
            (string) ($_POST['password'] ?? '')
        );
        if (!empty($res['ok'])) {
            View::redirect($base . '/police/dashboard.php');
        }
        http_response_code((int) ($res['status_code'] ?? 401));
        $error = (string) ($res['error'] ?? 'Authentication failed.');
    }

    Layout::renderHead('Police Login', $base . '/assets');
    Layout::renderPublicHeader($base . '/index.php', 'Police Gate Portal (M-8)', [
        ['href' => $base . '/police/register.php', 'label' => 'Register Officer', 'class' => 'cvms-btn cvms-btn--secondary cvms-btn--sm'],
        ['href' => $base . '/index.php', 'label' => 'Home', 'class' => 'cvms-btn cvms-btn--secondary cvms-btn--sm'],
    ]);
?>
<main class="police-main" style="max-width:460px; margin-top:3rem;">
  <div class="cvms-card">
    <div class="cvms-card__header">
      <div>
        <h1 class="cvms-card__title" style="font-size: var(--text-h2);">Police Gate Terminal Sign In</h1>
        <p class="cvms-card__subtitle">Requires an Admin-verified ACTIVE Police officer account.</p>
      </div>
      <span class="cvms-badge cvms-badge--info">M-8</span>
    </div>
    <?php if ($error !== null): ?>
      <div class="cvms-alert cvms-alert--danger" style="margin-bottom: var(--space-4);"><?= Security::escape($error) ?></div>
    <?php endif; ?>
    <form method="post" action="">
      <?= Csrf::inputField() ?>
      <div class="cvms-field" style="margin-bottom: var(--space-3);">
        <label class="cvms-label" for="identifier">Service Badge Number or Email <span class="cvms-required">*</span></label>
        <input class="cvms-input mono" id="identifier" name="identifier" type="text" required autocomplete="username">
      </div>
      <div class="cvms-field" style="margin-bottom: var(--space-4);">
        <label class="cvms-label" for="pol_pass">Password <span class="cvms-required">*</span></label>
        <div style="display:flex; gap:8px;">
          <input class="cvms-input" id="pol_pass" name="password" type="password" required autocomplete="current-password">
          <button type="button" class="cvms-btn cvms-btn--secondary cvms-btn--sm" data-toggle-password="pol_pass">Show</button>
        </div>
      </div>
      <button type="submit" class="cvms-btn cvms-btn--primary" style="width:100%; margin-bottom: var(--space-3);">Sign In to Police Portal</button>
      <div style="display:flex; justify-content:space-between; font-size: var(--text-sm);">
        <a href="<?= Security::escape($base . '/police/register.php') ?>">Submit Officer Registration</a>
        <a href="<?= Security::escape($base . '/auth/forgot-password.php') ?>">Forgot Password?</a>
      </div>
    </form>
  </div>
</main>
<?php
    Layout::renderFooter($base . '/assets');
} catch (Throwable $e) {
    $debug = isset($c['config']['app']['debug']) ? (bool) $c['config']['app']['debug'] : false;
    View::renderFatalError($e, $debug, '../index.php');
}
