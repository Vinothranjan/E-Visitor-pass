<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use Cvms\Core\Csrf;
use Cvms\Core\Layout;
use Cvms\Core\Security;
use Cvms\Core\View;

try {
    $c = cvms_container();
    $base = Security::baseUrl($c['config']);
    $c['sessions']->startPhpSession();

    $error = null;
    $created = null;

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $c['middleware']->requireCsrf($_POST['csrf_token'] ?? null);
        try {
            $serviceDoc = $_FILES['service_doc'] ?? null;
            $created = $c['policeReg']->register($_POST, $serviceDoc, true);
        } catch (InvalidArgumentException $ie) {
            $error = $ie->getMessage();
        }
    }

    Layout::renderHead('Police Registration', $base . '/assets');
    Layout::renderPublicHeader($base . '/index.php', 'Police Officer Registration (M-8)', [
        ['href' => $base . '/police/login.php', 'label' => 'Police Login', 'class' => 'cvms-btn cvms-btn--secondary cvms-btn--sm'],
    ]);
?>
<main class="police-main" style="max-width:720px;">
  <div class="cvms-card">
    <div class="cvms-card__header">
      <div>
        <h1 class="cvms-card__title" style="font-size: var(--text-h2);">Police Officer Account Request</h1>
        <p class="cvms-card__subtitle">Registration stays inactive (PENDING_VERIFICATION) until manually approved by an Admin (M-19).</p>
      </div>
      <span class="cvms-badge cvms-badge--warn">Admin Verification Required</span>
    </div>

    <?php if ($error !== null): ?>
      <div class="cvms-alert cvms-alert--danger" style="margin-bottom: var(--space-4);"><?= Security::escape($error) ?></div>
    <?php endif; ?>

    <?php if ($created !== null): ?>
      <div class="cvms-alert cvms-alert--success" style="margin-bottom: var(--space-4);">
        <div>
          <span class="cvms-alert__title">Police Registration Request Submitted</span>
          Your account status is <strong><?= Security::escape($created['status']) ?></strong>. Login remains disabled until an Administrator verifies and activates your account.
        </div>
      </div>
      <a class="cvms-btn cvms-btn--primary" href="<?= Security::escape($base . '/police/login.php') ?>">Go to Police Login</a>
    <?php else: ?>
      <form method="post" action="" enctype="multipart/form-data">
        <?= Csrf::inputField() ?>
        <div class="grid-2" style="margin-bottom: var(--space-4);">
          <div class="cvms-field"><label class="cvms-label">Full Name <span class="cvms-required">*</span></label><input class="cvms-input" name="full_name" type="text" required></div>
          <div class="cvms-field"><label class="cvms-label">Service / Badge Number <span class="cvms-required">*</span></label><input class="cvms-input mono" name="service_badge_number" type="text" required></div>
          <div class="cvms-field"><label class="cvms-label">Rank <span class="cvms-required">*</span></label><input class="cvms-input" name="rank_title" type="text" required></div>
          <div class="cvms-field"><label class="cvms-label">Police Station / Security Unit <span class="cvms-required">*</span></label><input class="cvms-input" name="station_or_unit" type="text" required></div>
          <div class="cvms-field"><label class="cvms-label">Official Email <span class="cvms-required">*</span></label><input class="cvms-input" name="email" type="email" required></div>
          <div class="cvms-field"><label class="cvms-label">Mobile Number <span class="cvms-required">*</span></label><input class="cvms-input mono" name="mobile_number" type="tel" required></div>
          <div class="cvms-field"><label class="cvms-label">Password <span class="cvms-required">*</span></label><input class="cvms-input" name="password" type="password" required></div>
          <div class="cvms-field"><label class="cvms-label">Confirm Password <span class="cvms-required">*</span></label><input class="cvms-input" name="confirm_password" type="password" required></div>
        </div>
        <div class="cvms-field" style="margin-bottom: var(--space-5);">
          <label class="cvms-label">Optional Service ID Document (JPG / PNG / PDF, max 5MB)</label>
          <input class="cvms-input" name="service_doc" type="file" accept=".jpg,.jpeg,.png,.pdf">
        </div>
        <button type="submit" class="cvms-btn cvms-btn--primary">Submit Registration for Admin Verification</button>
      </form>
    <?php endif; ?>
  </div>
</main>
<?php
    Layout::renderFooter($base . '/assets');
} catch (Throwable $e) {
    $debug = isset($c['config']['app']['debug']) ? (bool) $c['config']['app']['debug'] : false;
    View::renderFatalError($e, $debug, '../index.php');
}
