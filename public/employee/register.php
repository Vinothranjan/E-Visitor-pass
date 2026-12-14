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
            $authFile = $_FILES['auth_document'] ?? null;
            $created = $c['empReg']->register($_POST, $authFile, true);
        } catch (InvalidArgumentException $ie) {
            $error = $ie->getMessage();
        }
    }

    Layout::renderHead('Employee Registration', $base . '/assets');
    Layout::renderPublicHeader($base . '/index.php', 'Court Employee Registration (M-18)', [
        ['href' => $base . '/employee/login.php', 'label' => 'Employee Login', 'class' => 'cvms-btn cvms-btn--secondary cvms-btn--sm'],
    ]);
?>
<main class="visitor-main" style="max-width:740px;">
  <div class="cvms-card">
    <div class="cvms-card__header">
      <div>
        <h1 class="cvms-card__title" style="font-size: var(--text-h2);">Court Employee Registration</h1>
        <p class="cvms-card__subtitle">Compulsory upload of original organizational authorization document for manual Admin verification.</p>
      </div>
      <span class="cvms-badge cvms-badge--warn">Manual Doc Review</span>
    </div>

    <?php if ($error !== null): ?>
      <div class="cvms-alert cvms-alert--danger" style="margin-bottom: var(--space-4);"><?= Security::escape($error) ?></div>
    <?php endif; ?>

    <?php if ($created !== null): ?>
      <div class="cvms-alert cvms-alert--success" style="margin-bottom: var(--space-4);">
        <div>
          <span class="cvms-alert__title">Employee Registration &amp; Authorization Document Submitted</span>
          Status: <strong><?= Security::escape($created['status']) ?></strong>. An Administrator must manually inspect your uploaded organizational authorization document before activating your account.
        </div>
      </div>
      <a class="cvms-btn cvms-btn--primary" href="<?= Security::escape($base . '/employee/login.php') ?>">Go to Employee Login</a>
    <?php else: ?>
      <form method="post" action="" enctype="multipart/form-data">
        <?= Csrf::inputField() ?>
        <div class="grid-2" style="margin-bottom: var(--space-4);">
          <div class="cvms-field"><label class="cvms-label">Employee Full Name <span class="cvms-required">*</span></label><input class="cvms-input" name="full_name" type="text" required></div>
          <div class="cvms-field"><label class="cvms-label">Employee Code <span class="cvms-required">*</span></label><input class="cvms-input mono" name="employee_code" type="text" required></div>
          <div class="cvms-field"><label class="cvms-label">Designation <span class="cvms-required">*</span></label><input class="cvms-input" name="designation" type="text" required></div>
          <div class="cvms-field"><label class="cvms-label">Department / Court Section <span class="cvms-required">*</span></label><input class="cvms-input" name="department_unit" type="text" required></div>
          <div class="cvms-field"><label class="cvms-label">Official Email <span class="cvms-required">*</span></label><input class="cvms-input" name="email" type="email" required></div>
          <div class="cvms-field"><label class="cvms-label">Mobile Number <span class="cvms-required">*</span></label><input class="cvms-input mono" name="mobile_number" type="tel" required></div>
          <div class="cvms-field"><label class="cvms-label">Password <span class="cvms-required">*</span></label><input class="cvms-input" name="password" type="password" required></div>
          <div class="cvms-field"><label class="cvms-label">Confirm Password <span class="cvms-required">*</span></label><input class="cvms-input" name="confirm_password" type="password" required></div>
        </div>
        <div class="grid-2" style="margin-bottom: var(--space-5);">
          <div class="cvms-field"><label class="cvms-label">Original Authorization Doc Ref No. <span class="cvms-required">*</span></label><input class="cvms-input mono" name="auth_doc_ref_number" type="text" required></div>
          <div class="cvms-field"><label class="cvms-label">Original Organizational Authorization Document (JPG/PNG/PDF, max 5MB) <span class="cvms-required">*</span></label><input class="cvms-input" name="auth_document" type="file" accept=".jpg,.jpeg,.png,.pdf" required></div>
        </div>
        <button type="submit" class="cvms-btn cvms-btn--primary">Submit Registration for Manual Verification</button>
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
