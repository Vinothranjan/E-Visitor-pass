<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use Cvms\Auth\RbacService;
use Cvms\Core\Layout;
use Cvms\Core\Security;
use Cvms\Core\View;

try {
    $c = cvms_container();
    $config = $c['config'];
    $base = Security::baseUrl($config);
    $ctx = $c['middleware']->resolveContext();
    $hasPublicPerm = $c['rbac']->hasPermission($ctx, 'public.portal.access');
    $hasAdminPerm = $c['rbac']->hasAnyRole($ctx, [RbacService::ROLE_ADMIN, RbacService::ROLE_SUPER_ADMIN]);

    Layout::renderHead('Public Visitor Portal', $base . '/assets');
    Layout::renderPublicHeader($base . '/index.php', 'Public Visitor Portal (' . ($hasPublicPerm ? 'PUBLIC_VISITOR' : 'Visitor Access') . ')', [
        ['href' => $base . '/index.php', 'label' => 'Home (M-1)', 'class' => 'cvms-btn cvms-btn--secondary cvms-btn--sm'],
        ['href' => $base . '/visitor/select-category.php', 'label' => 'Start Registration (M-2)', 'class' => 'cvms-btn cvms-btn--primary cvms-btn--sm'],
        ['href' => $base . '/visitor/track.php', 'label' => 'Track Approval Status (M-7)', 'class' => 'cvms-btn cvms-btn--secondary cvms-btn--sm'],
    ]);
?>
<main class="visitor-main visitor-main--wide">
  <div class="grid-2" style="margin-bottom: var(--space-6);">
    <section class="cvms-card cvms-card--status-info">
      <div class="cvms-card__header">
        <div>
          <h1 class="cvms-card__title" style="font-size: var(--text-h1);">Court Campus Visitor Registration</h1>
          <p class="cvms-card__subtitle">Register prior to campus entry. One pass covers one individual visitor.</p>
        </div>
        <span class="cvms-badge cvms-badge--info">M-2 to M-5</span>
      </div>
      <p style="color: var(--color-slate-600); margin: 0 0 var(--space-4);">
        Choose <strong>Litigant</strong> (self or on-behalf application with CNR lookup) or <strong>Others</strong> (Witness, Witness Companion, Police Visitor, Court Attendee, or Ongoing Court Proceedings Observer). Compulsory government-issued supporting document image upload is required for all registrations.
      </p>
      <div style="display:flex; flex-wrap:wrap; gap: var(--space-3);">
        <a href="<?= Security::escape($base . '/visitor/select-category.php') ?>" class="cvms-btn cvms-btn--primary">Select Visitor Category</a>
        <a href="<?= Security::escape($base . '/visitor/litigant-register.php') ?>" class="cvms-btn cvms-btn--secondary">Direct: Litigant Form (M-3)</a>
        <a href="<?= Security::escape($base . '/visitor/others-register.php') ?>" class="cvms-btn cvms-btn--secondary">Direct: Others Form (M-4)</a>
      </div>
    </section>

    <section class="cvms-card">
      <div class="cvms-card__header">
        <div>
          <h2 class="cvms-card__title">Application Tracking (M-7)</h2>
          <p class="cvms-card__subtitle">Applies only to applications requiring Admin verification/approval.</p>
        </div>
        <span class="cvms-badge cvms-badge--brass">M-7</span>
      </div>
      <p style="color: var(--color-slate-600); margin: 0 0 var(--space-4);">
        Standard validated applications do not enter the Admin approval queue and proceed directly to Visitor Pass Generation (M-6, pending mentor finalization). Use M-7 tracking only for Ongoing Court Proceeding Observers or escalated manual-hearing requests.
      </p>
      <a href="<?= Security::escape($base . '/visitor/track.php') ?>" class="cvms-btn cvms-btn--secondary">Track Approval Application</a>
    </section>
  </div>

  <div class="cvms-alert cvms-alert--info">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
    <div>
      <span class="cvms-alert__title">Session &amp; Privacy Notice</span>
      Active Role: <strong><?= Security::escape(implode(', ', $ctx['roles'])) ?></strong> (Admin access: <?= $hasAdminPerm ? 'Authenticated Staff' : 'Strictly Denied for Public Visitors' ?>). Do not upload unmasked 12-digit Aadhaar numbers — mask the first 8 digits before uploading.
    </div>
  </div>
</main>
<?php
    Layout::renderFooter($base . '/assets');
} catch (Throwable $e) {
    $config = $config ?? ['app' => ['debug' => false]];
    View::renderFatalError($e, (bool) ($config['app']['debug'] ?? false), '../index.php');
}
