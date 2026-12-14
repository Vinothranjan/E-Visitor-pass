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
    $c['middleware']->resolveContext();

    $refInput = trim((string) ($_POST['reference_number'] ?? $_GET['ref'] ?? ''));
    $mobInput = trim((string) ($_POST['mobile_number'] ?? ''));
    $result = null;
    $errorMsg = null;

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        if (!Csrf::verify($_POST['csrf_token'] ?? '')) {
            $errorMsg = 'Security token expired or invalid. Please reload the page.';
        } else {
            try {
                $result = $c['appTracking']->trackApplication($refInput, $mobInput);
            } catch (InvalidArgumentException $e) {
                $errorMsg = $e->getMessage();
            }
        }
    }

    Layout::renderHead('Application Tracking (M-7)', $base . '/assets');
    Layout::renderPublicHeader($base . '/index.php', 'Visitor Portal · Application Tracking (M-7)', [
        ['href' => $base . '/index.php', 'label' => 'Home (M-1)', 'class' => 'cvms-btn cvms-btn--secondary cvms-btn--sm'],
        ['href' => $base . '/visitor/select-category.php', 'label' => 'New Registration (M-2)', 'class' => 'cvms-btn cvms-btn--primary cvms-btn--sm'],
    ]);
?>
<main class="visitor-main">
  <div class="cvms-alert cvms-alert--info" style="margin-bottom: var(--space-5);">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
    <div>
      <span class="cvms-alert__title">Selective Application Tracking (M-7)</span>
      M-7 applies strictly to applications requiring Admin verification/approval (e.g., Ongoing Court Proceeding Observers or pending CNR Case Hearing verification). Standard applications receive passes immediately upon validation.
    </div>
  </div>

  <section class="cvms-card" style="margin-bottom: var(--space-6);">
    <div class="cvms-card__header">
      <div>
        <h1 class="cvms-card__title" style="font-size: var(--text-h1);">Track Application Status</h1>
        <p class="cvms-card__subtitle">Verify ownership with both your Application Reference Number and registered mobile number.</p>
      </div>
      <span class="cvms-badge cvms-badge--brass">M-7</span>
    </div>

    <?php if ($errorMsg !== null): ?>
      <div class="cvms-alert cvms-alert--danger" style="margin-bottom: var(--space-4);">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        <div><span class="cvms-alert__title">Lookup Notice</span><?= Security::escape($errorMsg) ?></div>
      </div>
    <?php endif; ?>

    <form method="post" action="<?= Security::escape($base . '/visitor/track.php') ?>">
      <?= Csrf::inputField() ?>
      <div class="grid-2" style="margin-bottom: var(--space-4);">
        <div class="cvms-field">
          <label class="cvms-label" for="reference_number">Application Reference Number <span class="cvms-required">*</span></label>
          <input class="cvms-input mono" type="text" id="reference_number" name="reference_number" required placeholder="CVMS-20261212-XXXXXXXX" value="<?= Security::escape($refInput) ?>">
        </div>
        <div class="cvms-field">
          <label class="cvms-label" for="mobile_number">Registered Mobile Number <span class="cvms-required">*</span></label>
          <input class="cvms-input mono" type="tel" id="mobile_number" name="mobile_number" required placeholder="10-digit registered mobile" value="<?= Security::escape($mobInput) ?>">
        </div>
      </div>
      <button type="submit" class="cvms-btn cvms-btn--primary">Track Application Status</button>
    </form>
  </section>

  <?php if (is_array($result)): ?>
    <?php
      $status = (string) $result['workflow_status'];
      $badgeClass = match ($status) {
          'APPROVED', 'PASS_GENERATED' => 'cvms-badge--success',
          'REJECTED'                   => 'cvms-badge--danger',
          'UNDER_VERIFICATION'         => 'cvms-badge--warn',
          default                      => 'cvms-badge--info',
      };
      $statusLabel = match ($status) {
          'SUBMITTED'          => 'Submitted',
          'UNDER_VERIFICATION' => 'Under Verification',
          'APPROVED'           => 'Approved (Pending Pass Issue)',
          'REJECTED'           => 'Rejected',
          'PASS_GENERATED'     => 'Pass Generated',
          default              => $status,
      };
      $cardModifier = match ($status) {
          'PASS_GENERATED', 'APPROVED' => 'cvms-card--status-success',
          'REJECTED'                   => 'cvms-card--status-danger',
          'UNDER_VERIFICATION'         => 'cvms-card--status-warn',
          default                      => 'cvms-card--status-info',
      };
      $passInfo = is_array($result['pass'] ?? null) ? $result['pass'] : null;
      $caseVer = is_array($result['case_verification'] ?? null) ? $result['case_verification'] : null;

      // Visual 5-state progression helper
      $stepStates = [
          'SUBMITTED'          => in_array($status, ['SUBMITTED', 'UNDER_VERIFICATION', 'APPROVED', 'REJECTED', 'PASS_GENERATED'], true),
          'UNDER_VERIFICATION' => in_array($status, ['UNDER_VERIFICATION', 'APPROVED', 'REJECTED', 'PASS_GENERATED'], true),
          'DECISION'           => in_array($status, ['APPROVED', 'REJECTED', 'PASS_GENERATED'], true),
          'PASS_GENERATED'     => ($status === 'PASS_GENERATED'),
      ];
    ?>
    <section class="cvms-card <?= Security::escape($cardModifier) ?>">
      <div class="cvms-card__header">
        <div>
          <h2 class="cvms-card__title mono"><?= Security::escape((string) $result['reference_number']) ?></h2>
          <p class="cvms-card__subtitle">Visitor: <?= Security::escape((string) $result['visitor_name']) ?> · <?= Security::escape((string) $result['category_name']) ?></p>
        </div>
        <span class="cvms-badge <?= Security::escape($badgeClass) ?>"><?= Security::escape($statusLabel) ?></span>
      </div>

      <!-- Visual Lifecycle Stepper (Submitted -> Under Verification -> Approved/Rejected -> Pass Generated) -->
      <div class="cvms-stepper" aria-label="Application Lifecycle Status" style="margin-bottom: var(--space-5);">
        <div class="cvms-step <?= $status === 'SUBMITTED' ? 'is-active' : 'is-done' ?>">
          <span class="cvms-step__num">1</span><span>Submitted</span>
        </div>
        <div class="cvms-step <?= $status === 'UNDER_VERIFICATION' ? 'is-active' : ($stepStates['UNDER_VERIFICATION'] ? 'is-done' : '') ?>">
          <span class="cvms-step__num">2</span><span>Under Verification</span>
        </div>
        <div class="cvms-step <?= ($status === 'APPROVED' || $status === 'REJECTED') ? 'is-active' : ($stepStates['PASS_GENERATED'] ? 'is-done' : '') ?>">
          <span class="cvms-step__num">3</span><span><?= $status === 'REJECTED' ? 'Rejected' : 'Approved' ?></span>
        </div>
        <div class="cvms-step <?= $status === 'PASS_GENERATED' ? 'is-done' : '' ?>">
          <span class="cvms-step__num">4</span><span>Pass Generated</span>
        </div>
      </div>

      <div class="pass-meta-grid" style="margin-bottom: var(--space-5);">
        <div>
          <div class="meta-label">Visit Purpose</div>
          <div class="meta-val"><?= Security::escape((string) $result['purpose_name']) ?></div>
        </div>
        <div>
          <div class="meta-label">Requested Visit Date</div>
          <div class="meta-val mono"><?= Security::escape((string) $result['requested_visit_date']) ?></div>
        </div>
        <div>
          <div class="meta-label">Submitted At (UTC)</div>
          <div class="meta-val mono"><?= Security::escape((string) $result['submitted_at']) ?></div>
        </div>
        <div>
          <div class="meta-label">Case Verification Status</div>
          <div class="meta-val">
            <?php if ($caseVer !== null && ($caseVer['code'] ?? 'NOT_APPLICABLE') !== 'NOT_APPLICABLE'): ?>
              <span class="cvms-badge <?= Security::escape((string) $caseVer['badge']) ?>">
                <?= Security::escape((string) $caseVer['label']) ?>
              </span>
            <?php else: ?>
              Not Applicable
            <?php endif; ?>
          </div>
        </div>
        <div>
          <div class="meta-label">Latest Status Update</div>
          <div class="meta-val"><?= Security::escape((string) ($result['latest_update_note'] ?? $statusLabel)) ?></div>
        </div>
        <div>
          <div class="meta-label">Pass Availability</div>
          <div class="meta-val">
            <?php if ($passInfo !== null): ?>
              <?php
                $pStat = (string) $passInfo['pass_status'];
                $pBadge = match ($pStat) {
                    'ACTIVE'               => 'cvms-badge--success',
                    'CANCELLED', 'REVOKED' => 'cvms-badge--danger',
                    default                => 'cvms-badge--neutral',
                };
              ?>
              <span class="cvms-badge <?= Security::escape($pBadge) ?>"><?= Security::escape($passInfo['pass_number'] . ' · ' . $pStat) ?></span>
            <?php else: ?>
              <span class="cvms-badge cvms-badge--neutral">Not Issued Yet</span>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <?php if (!empty($result['public_rejection_reason'])): ?>
        <div class="cvms-alert cvms-alert--danger" style="margin-bottom: var(--space-5);">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
          <div>
            <span class="cvms-alert__title">Admin Decision Remarks</span>
            <?= Security::escape((string) $result['public_rejection_reason']) ?>
          </div>
        </div>
      <?php endif; ?>

      <?php if ($passInfo !== null): ?>
        <?php if (!empty($passInfo['download_eligible'])): ?>
          <div class="cvms-alert cvms-alert--success" style="margin-bottom: var(--space-5);">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
            <div>
              <span class="cvms-alert__title">Pass Ready for Viewing &amp; Download</span>
              Pass <strong><?= Security::escape($passInfo['pass_number']) ?></strong> is ACTIVE. Present this QR pass along with your original government ID at the gate.
            </div>
          </div>
          <div style="display:flex; gap:var(--space-3); flex-wrap:wrap; margin-bottom: var(--space-5);">
            <a href="<?= Security::escape($base . '/visitor/pass-view.php?pass_id=' . rawurlencode($passInfo['pass_id'])) ?>" class="cvms-btn cvms-btn--primary">View &amp; Print Visitor Pass (M-6)</a>
            <a href="<?= Security::escape($base . '/visitor/pass-download.php?pass_id=' . rawurlencode($passInfo['pass_id']) . '&format=pdf&channel=TRACKING_M7') ?>" class="cvms-btn cvms-btn--secondary">Download Pass (PDF)</a>
          </div>
        <?php elseif (in_array($passInfo['pass_status'], ['CANCELLED', 'REVOKED'], true)): ?>
          <div class="cvms-alert cvms-alert--danger" style="margin-bottom: var(--space-5);">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
            <div>
              <span class="cvms-alert__title">Visitor Pass Cancelled / Revoked</span>
              Pass <strong><?= Security::escape($passInfo['pass_number']) ?></strong> was cancelled<?= !empty($passInfo['revocation_reason']) ? ': ' . Security::escape((string) $passInfo['revocation_reason']) : '.' ?> Active QR download is disabled.
            </div>
          </div>
        <?php else: ?>
          <div style="margin-bottom: var(--space-5);">
            <a href="<?= Security::escape($base . '/visitor/pass-view.php?pass_id=' . rawurlencode($passInfo['pass_id'])) ?>" class="cvms-btn cvms-btn--secondary">Inspect Pass Status Card (<?= Security::escape($passInfo['pass_status']) ?>)</a>
          </div>
        <?php endif; ?>
      <?php endif; ?>

      <h3 style="margin: 0 0 var(--space-3); font-size: var(--text-h3);">Status History Timeline</h3>
      <div class="cvms-table-wrap">
        <table class="cvms-table">
          <thead>
            <tr>
              <th>#</th>
              <th>Status Transition</th>
              <th>Public Update Note</th>
              <th>Timestamp (UTC)</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($result['timeline'] as $idx => $step): ?>
              <tr>
                <td><?= $idx + 1 ?></td>
                <td><strong><?= Security::escape((string) $step['to_status']) ?></strong></td>
                <td><?= Security::escape((string) ($step['change_note'] ?? '—')) ?></td>
                <td class="mono"><?= Security::escape((string) $step['changed_at']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
  <?php endif; ?>
</main>
<?php
    Layout::renderFooter($base . '/assets');
} catch (Throwable $e) {
    $config = $config ?? ['app' => ['debug' => false]];
    View::renderFatalError($e, (bool) ($config['app']['debug'] ?? false), '../index.php');
}
