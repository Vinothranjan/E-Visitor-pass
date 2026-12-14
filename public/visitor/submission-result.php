<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use Cvms\Core\Layout;
use Cvms\Core\Security;
use Cvms\Core\View;

try {
    $c = cvms_container();
    $config = $c['config'];
    $base = Security::baseUrl($config);
    $c['middleware']->resolveContext();

    $summary = $_SESSION['_cvms_last_submission'] ?? null;

    Layout::renderHead('Application Submission Confirmation', $base . '/assets');
    Layout::renderPublicHeader($base . '/index.php', 'Visitor Portal · Submission Result', [
        ['href' => $base . '/visitor/select-category.php', 'label' => 'New Registration', 'class' => 'cvms-btn cvms-btn--secondary cvms-btn--sm'],
        ['href' => $base . '/visitor/track.php', 'label' => 'Track Approval (M-7)', 'class' => 'cvms-btn cvms-btn--secondary cvms-btn--sm'],
    ]);
?>
<main class="visitor-main">
  <?php if (!is_array($summary) || empty($summary['reference_number'])): ?>
    <section class="cvms-card">
      <div class="cvms-empty">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
        <h4>No Active Submission Summary in Session</h4>
        <p style="margin-bottom: var(--space-4);">Submit a new registration or track an Admin-approval application using your Reference Number.</p>
        <div style="display:flex; justify-content:center; gap: var(--space-3); flex-wrap:wrap;">
          <a href="<?= Security::escape($base . '/visitor/select-category.php') ?>" class="cvms-btn cvms-btn--primary">Start New Registration</a>
          <a href="<?= Security::escape($base . '/visitor/track.php') ?>" class="cvms-btn cvms-btn--secondary">Track Approval Application (M-7)</a>
        </div>
      </div>
    </section>
  <?php else: ?>
    <?php
      $handoff = is_array($summary['m6_handoff'] ?? null) ? $summary['m6_handoff'] : [];
      $pass = is_array($summary['pass'] ?? null) ? $summary['pass'] : null;
      $caseBadge = is_array($summary['case_verification'] ?? null) ? $summary['case_verification'] : null;
      $requiresApproval = !empty($handoff['requires_admin_approval']);
      $workflowStatus = (string) ($summary['workflow_status'] ?? 'SUBMITTED');
      $ref = (string) $summary['reference_number'];
      $hasGeneratedPass = $pass !== null && !empty($pass['pass_id']) && $workflowStatus === 'PASS_GENERATED';
      $isPendingHearingCnr = (($handoff['purpose_code'] ?? '') === 'CASE_HEARING') && empty($handoff['is_case_officially_verified']);
    ?>
    <section class="cvms-card <?= $hasGeneratedPass ? 'cvms-card--status-success' : ($requiresApproval ? 'cvms-card--status-warn' : 'cvms-card--status-info') ?>">
      <div class="cvms-card__header">
        <div>
          <h1 class="cvms-card__title" style="font-size: var(--text-h1);">
            <?php if ($hasGeneratedPass): ?>
              Visitor Pass Generated Successfully
            <?php elseif ($isPendingHearingCnr): ?>
              Application Saved — Case Hearing Verification Pending
            <?php elseif ($requiresApproval): ?>
              Application Submitted for Admin Approval
            <?php else: ?>
              Registration Validated
            <?php endif; ?>
          </h1>
          <p class="cvms-card__subtitle">Recorded securely in CVMS with compulsory government ID metadata and audit trail.</p>
        </div>
        <span class="cvms-badge <?= $hasGeneratedPass ? 'cvms-badge--success' : ($requiresApproval ? 'cvms-badge--warn' : 'cvms-badge--info') ?>">
          <?= Security::escape($workflowStatus) ?>
        </span>
      </div>

      <div class="pass-meta-grid" style="margin-bottom: var(--space-5); padding: var(--space-4); background: var(--bg-surface-subtle); border-radius: var(--radius-md); border: 1px solid var(--border-subtle);">
        <div>
          <div class="meta-label">Application Reference Number</div>
          <div class="meta-val mono"><?= Security::escape($ref) ?></div>
        </div>
        <div>
          <div class="meta-label">Visitor Category &amp; Purpose</div>
          <div class="meta-val"><?= Security::escape((string) ($handoff['category_code'] ?? 'VISITOR')) ?> · <?= Security::escape((string) ($handoff['purpose_code'] ?? '')) ?></div>
        </div>
        <div>
          <div class="meta-label">Requested Visit Date</div>
          <div class="meta-val mono"><?= Security::escape((string) ($handoff['requested_visit_date'] ?? '')) ?></div>
        </div>
        <div>
          <div class="meta-label">Case Verification Status</div>
          <div class="meta-val">
            <?php if ($caseBadge !== null && ($caseBadge['code'] ?? 'NOT_APPLICABLE') !== 'NOT_APPLICABLE'): ?>
              <span class="cvms-badge <?= Security::escape((string) $caseBadge['badge']) ?>">
                <?= Security::escape((string) $caseBadge['label']) ?>
              </span>
            <?php else: ?>
              Not Applicable
            <?php endif; ?>
          </div>
        </div>
        <?php if ($hasGeneratedPass): ?>
          <div>
            <div class="meta-label">Generated Pass Number</div>
            <div class="meta-val mono"><?= Security::escape((string) $pass['pass_number']) ?></div>
          </div>
          <div>
            <div class="meta-label">Pass Status &amp; Window</div>
            <div class="meta-val">
              <span class="cvms-badge cvms-badge--success"><?= Security::escape((string) $pass['pass_status']) ?></span>
              <span class="mono" style="margin-left: 6px;"><?= Security::escape(substr((string) $pass['valid_from_time'], 0, 5) . ' – ' . substr((string) $pass['valid_until_time'], 0, 5)) ?></span>
            </div>
          </div>
        <?php endif; ?>
      </div>

      <?php if ($hasGeneratedPass): ?>
        <div class="cvms-alert cvms-alert--success" style="margin-bottom: var(--space-5);">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
          <div>
            <span class="cvms-alert__title">Your Campus Entry QR Pass Is Ready (M-6)</span>
            Standard applications receive passes immediately after validation (M-7 tracking is not required). Carry your original government ID to the court campus gates.
          </div>
        </div>
        <div style="display:flex; gap:var(--space-3); flex-wrap:wrap;">
          <a href="<?= Security::escape($base . '/visitor/pass-view.php?pass_id=' . rawurlencode((string) $pass['pass_id'])) ?>" class="cvms-btn cvms-btn--primary">View &amp; Print Visitor Pass</a>
          <a href="<?= Security::escape($base . '/visitor/pass-download.php?pass_id=' . rawurlencode((string) $pass['pass_id']) . '&format=pdf&channel=SUBMISSION_SESSION') ?>" class="cvms-btn cvms-btn--secondary">Download Pass (PDF)</a>
          <a href="<?= Security::escape($base . '/visitor/select-category.php') ?>" class="cvms-btn cvms-btn--secondary">Register Another Visitor</a>
        </div>
      <?php elseif ($isPendingHearingCnr): ?>
        <div class="cvms-alert cvms-alert--warn" style="margin-bottom: var(--space-5);">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
          <div>
            <span class="cvms-alert__title">Official Court Hearing Verification Pending — Pass Not Issued Yet</span>
            Official court CNR integration is currently unavailable, so your hearing date could not be verified from authorized court records. Because a Case Hearing pass cannot be authorized solely using manually entered data, your application (<strong><?= Security::escape($ref) ?></strong>) has been preserved for verification in M-7 Tracking.
          </div>
        </div>
        <div style="display:flex; gap:var(--space-3); flex-wrap:wrap;">
          <a href="<?= Security::escape($base . '/visitor/track.php?ref=' . rawurlencode($ref)) ?>" class="cvms-btn cvms-btn--primary">Track Application Status (M-7)</a>
          <a href="<?= Security::escape($base . '/visitor/select-category.php') ?>" class="cvms-btn cvms-btn--secondary">Register Another Visitor</a>
        </div>
      <?php elseif ($requiresApproval): ?>
        <div class="cvms-alert cvms-alert--warn" style="margin-bottom: var(--space-5);">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
          <div>
            <span class="cvms-alert__title">Admin Verification Compulsory Before Pass Generation</span>
            Save your Reference Number <strong><?= Security::escape($ref) ?></strong>. Monitor progress through Submitted, Under Verification, Approved/Rejected, and Pass Generated in M-7 Tracking.
          </div>
        </div>
        <div style="display:flex; gap:var(--space-3); flex-wrap:wrap;">
          <a href="<?= Security::escape($base . '/visitor/track.php?ref=' . rawurlencode($ref)) ?>" class="cvms-btn cvms-btn--primary">Track Application Status (M-7)</a>
          <a href="<?= Security::escape($base . '/visitor/select-category.php') ?>" class="cvms-btn cvms-btn--secondary">Register Another Visitor</a>
        </div>
      <?php else: ?>
        <div class="cvms-alert cvms-alert--info" style="margin-bottom: var(--space-5);">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
          <div>
            <span class="cvms-alert__title">Registration Saved</span>
            Automatic pass generation is currently disabled in System Settings (M-22). Your reference number is <strong><?= Security::escape($ref) ?></strong>.
          </div>
        </div>
        <a href="<?= Security::escape($base . '/index.php') ?>" class="cvms-btn cvms-btn--secondary">Return Home</a>
      <?php endif; ?>
    </section>
  <?php endif; ?>
</main>
<?php
    Layout::renderFooter($base . '/assets');
} catch (Throwable $e) {
    $config = $config ?? ['app' => ['debug' => false]];
    View::renderFatalError($e, (bool) ($config['app']['debug'] ?? false), '../index.php');
}
