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

    $passId = trim((string) ($_GET['pass_id'] ?? ''));
    if ($passId === '') {
        $last = $_SESSION['_cvms_last_submission'] ?? null;
        if (is_array($last) && !empty($last['pass']['pass_id'])) {
            $passId = (string) $last['pass']['pass_id'];
        }
    }

    if ($passId === '') {
        Layout::renderHead('Visitor Pass View (M-6)', $base . '/assets');
        Layout::renderPublicHeader($base . '/index.php', 'Visitor Portal · Campus Entry Pass (M-6)', [
            ['href' => $base . '/visitor/select-category.php', 'label' => 'New Registration', 'class' => 'cvms-btn cvms-btn--primary cvms-btn--sm'],
            ['href' => $base . '/visitor/track.php', 'label' => 'Track Approval (M-7)', 'class' => 'cvms-btn cvms-btn--secondary cvms-btn--sm'],
        ]);
        ?>
        <main class="visitor-main">
          <section class="cvms-card">
            <div class="cvms-empty">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M7 8h10"/><path d="M7 12h6"/></svg>
              <h4>No Active Pass Selected in Session</h4>
              <p style="margin-bottom: var(--space-4);">Submit a standard visitor registration or verify an approved application via M-7 Tracking to view your pass.</p>
              <div style="display:flex; justify-content:center; gap:var(--space-3); flex-wrap:wrap;">
                <a href="<?= Security::escape($base . '/visitor/select-category.php') ?>" class="cvms-btn cvms-btn--primary">Start Registration</a>
                <a href="<?= Security::escape($base . '/visitor/track.php') ?>" class="cvms-btn cvms-btn--secondary">Track Application (M-7)</a>
              </div>
            </div>
          </section>
        </main>
        <?php
        Layout::renderFooter($base . '/assets');
        exit;
    }

    $isAdmin = $c['rbac']->hasPermission($ctx, 'admin.visitor.manage');
    $isOwnerSession = $c['passService']->isPassAuthorizedInSession($passId);

    if (!$isAdmin && !$isOwnerSession) {
        http_response_code(403);
        Layout::renderHead('Pass Access Denied', $base . '/assets');
        Layout::renderPublicHeader($base . '/index.php', 'Visitor Portal · Security Check', [
            ['href' => $base . '/visitor/track.php', 'label' => 'Verify via Tracking (M-7)', 'class' => 'cvms-btn cvms-btn--primary cvms-btn--sm'],
        ]);
        ?>
        <main class="visitor-main">
          <div class="cvms-alert cvms-alert--danger">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
            <div>
              <span class="cvms-alert__title">Access Denied — Ownership Verification Required</span>
              To protect visitor privacy, visitor passes cannot be viewed from an unverified session. If your application was approved via Admin verification, track and verify with your Reference Number and registered mobile number on M-7 first.
            </div>
          </div>
        </main>
        <?php
        Layout::renderFooter($base . '/assets');
        exit;
    }

    $pass = $c['passService']->getPassViewData($passId);
    $eff = $pass['effective_status'];
    $statusBadgeClass = match ($eff) {
        'ACTIVE'                 => 'cvms-badge--success',
        'REVOKED', 'CANCELLED'   => 'cvms-badge--danger',
        'USED', 'COMPLETED', 'EXPIRED' => 'cvms-badge--neutral',
        default                  => 'cvms-badge--warn',
    };
    $statusLabel = match ($eff) {
        'ACTIVE'                 => 'ACTIVE · VALID FOR CAMPUS ENTRY',
        'REVOKED', 'CANCELLED'   => $eff . ' · NOT VALID FOR ENTRY',
        'EXPIRED'                => 'EXPIRED · VALIDITY WINDOW LAPSED',
        'USED', 'COMPLETED'      => $eff . ' · VISIT COMPLETED',
        default                  => $eff,
    };
    $issuanceLabel = $pass['issuance_mode'] === 'ADMIN_APPROVED'
        ? 'Admin Approved'
        : ($pass['issuance_mode'] === 'ADMIN_REISSUED' ? 'Admin Reissued' : 'Auto-Validated');

    $dateDisplay = ($pass['valid_from_date'] === $pass['valid_until_date'])
        ? $pass['valid_from_date']
        : ($pass['valid_from_date'] . ' to ' . $pass['valid_until_date']);
    $timeDisplay = substr($pass['valid_from_time'], 0, 5) . ' – ' . substr($pass['valid_until_time'], 0, 5);
    $channelParam = $isAdmin ? 'ADMIN_PORTAL' : ($pass['issuance_mode'] === 'ADMIN_APPROVED' ? 'TRACKING_M7' : 'SUBMISSION_SESSION');

    Layout::renderHead('Visitor Pass ' . $pass['pass_number'] . ' (M-6)', $base . '/assets');
    Layout::renderPublicHeader($base . '/index.php', 'Visitor Portal · Official Campus Pass (M-6)', [
        ['href' => $base . '/visitor/select-category.php', 'label' => 'New Registration', 'class' => 'cvms-btn cvms-btn--secondary cvms-btn--sm'],
        ['href' => $base . '/visitor/track.php', 'label' => 'Track Approval (M-7)', 'class' => 'cvms-btn cvms-btn--secondary cvms-btn--sm'],
    ]);
?>
<main class="visitor-main">
  <div class="cvms-alert cvms-alert--info no-print" style="margin-bottom: var(--space-5);">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
    <div>
      <span class="cvms-alert__title">Campus Entry &amp; Exit Gate Instructions</span>
      This pass monitors campus perimeter entry and exit only (same QR scanned for IN and OUT). Re-downloading or printing preserves this exact pass number and QR token.
    </div>
  </div>

  <?php if (in_array($eff, ['CANCELLED', 'REVOKED'], true)): ?>
    <div class="cvms-alert cvms-alert--danger no-print" style="margin-bottom: var(--space-5);">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
      <div>
        <span class="cvms-alert__title">Pass <?= Security::escape($eff) ?> — Invalid for Campus Entry</span>
        <?= !empty($pass['revocation_reason']) ? 'Reason: ' . Security::escape((string) $pass['revocation_reason']) : 'This visitor pass has been deactivated by Administration.' ?>
      </div>
    </div>
  <?php elseif ($eff === 'EXPIRED'): ?>
    <div class="cvms-alert cvms-alert--warn no-print" style="margin-bottom: var(--space-5);">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
      <div>
        <span class="cvms-alert__title">Pass Validity Expired</span>
        The configured campus visit window for this pass has ended.
      </div>
    </div>
  <?php endif; ?>

  <article class="pass-sheet">
    <div class="pass-sheet__banner">
      <div>
        <div style="font-size: var(--text-xs); letter-spacing: 0.08em; text-transform: uppercase; color: #f9d999;"><?= Security::escape($pass['court_name']) ?></div>
        <h1 style="margin: 2px 0 0; font-size: var(--text-h2);">CAMPUS VISITOR ENTRY PASS</h1>
        <div style="font-size: var(--text-xs); color: #cbd5e1; margin-top: 2px;">App Ref: <span class="mono"><?= Security::escape($pass['reference_number']) ?></span></div>
      </div>
      <div style="text-align: right;">
        <div class="mono" style="font-weight: 700; font-size: 1.05rem;"><?= Security::escape($pass['pass_number']) ?></div>
        <span class="cvms-badge <?= Security::escape($statusBadgeClass) ?>" style="margin-top: 4px;"><?= Security::escape($statusLabel) ?></span>
      </div>
    </div>

    <div class="pass-sheet__body">
      <div class="pass-meta-grid">
        <div>
          <div class="meta-label">Pass Holder Name</div>
          <div class="meta-val"><?= Security::escape($pass['pass_holder_name']) ?></div>
        </div>
        <div>
          <div class="meta-label">Visitor Category</div>
          <div class="meta-val"><?= Security::escape($pass['category_name']) ?></div>
        </div>
        <div>
          <div class="meta-label">Visit Purpose</div>
          <div class="meta-val"><?= Security::escape($pass['purpose_name']) ?></div>
        </div>
        <div>
          <div class="meta-label">Masked Gov ID (<?= Security::escape($pass['gov_id_type_name']) ?>)</div>
          <div class="meta-val mono"><?= Security::escape($pass['masked_gov_id']) ?></div>
        </div>
        <div>
          <div class="meta-label">Valid Date(s)</div>
          <div class="meta-val mono"><?= Security::escape($dateDisplay) ?></div>
        </div>
        <div>
          <div class="meta-label">Campus Validity Window</div>
          <div class="meta-val mono"><?= Security::escape($timeDisplay) ?></div>
        </div>
        <div>
          <div class="meta-label">Issuance Workflow</div>
          <div class="meta-val"><?= Security::escape($issuanceLabel) ?> · <?= $pass['allow_reentry'] ? 'Same-Day Re-Entry Permitted' : 'Single Entry/Exit Cycle' ?></div>
        </div>
        <div>
          <div class="meta-label">Case / Reference Info</div>
          <div class="meta-val"><?= Security::escape($pass['case_summary_line']) ?></div>
          <?php if (($pass['case_verification']['code'] ?? 'NOT_APPLICABLE') !== 'NOT_APPLICABLE'): ?>
            <span class="cvms-badge <?= Security::escape($pass['case_verification']['badge']) ?>" style="margin-top: 4px;">
              <?= Security::escape($pass['case_verification']['label']) ?>
            </span>
          <?php endif; ?>
        </div>
      </div>

      <div class="pass-qr-box">
        <?php if ($eff === 'ACTIVE' && $pass['qr_svg'] !== ''): ?>
          <?= $pass['qr_svg'] ?>
          <div style="font-size: var(--text-xs); font-weight: 700; color: var(--color-navy-900); margin-top: 8px;">SINGLE QR FOR CAMPUS IN &amp; OUT</div>
          <div style="font-size: 11px; color: var(--color-slate-600); margin-top: 2px;">Opaque Cryptographic Token (Zero PII Embedded)</div>
        <?php else: ?>
          <div style="padding: var(--space-8) var(--space-4);">
            <span class="cvms-badge <?= Security::escape($statusBadgeClass) ?>" style="margin-bottom: var(--space-2);">QR DISABLED (<?= Security::escape($eff) ?>)</span>
            <p style="font-size: var(--text-xs); color: var(--color-slate-600); margin: 0;">This pass is not active and cannot be scanned for campus entry.</p>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <div style="padding: var(--space-3) var(--space-6); background: var(--bg-surface-subtle); border-top: 1px solid var(--border-subtle); font-size: var(--text-xs); color: var(--color-slate-600);">
      <strong>Mandatory Gate Instructions:</strong> Carry the original government-issued photo ID shown during registration. Court Police will verify your physical identity before confirming IN and OUT movements at campus gates.
    </div>
  </article>

  <div class="no-print" style="display:flex; flex-wrap:wrap; justify-content:space-between; gap: var(--space-3); margin-top: var(--space-5);">
    <a href="<?= Security::escape($base . '/index.php') ?>" class="cvms-btn cvms-btn--secondary">Return Home</a>
    <div style="display:flex; flex-wrap:wrap; gap: var(--space-2);">
      <?php if (in_array('PRINT_HTML', $pass['allowed_formats'], true)): ?>
        <button type="button" class="cvms-btn cvms-btn--secondary" data-print-pass="1">Print Pass Card</button>
      <?php endif; ?>
      <?php if ($eff === 'ACTIVE' && in_array('PNG_QR', $pass['allowed_formats'], true)): ?>
        <a href="<?= Security::escape($base . '/visitor/pass-download.php?pass_id=' . rawurlencode($passId) . '&format=png_qr&channel=' . rawurlencode($channelParam)) ?>" class="cvms-btn cvms-btn--secondary">Download QR Image (PNG)</a>
      <?php endif; ?>
      <?php if (in_array('PDF', $pass['allowed_formats'], true)): ?>
        <a href="<?= Security::escape($base . '/visitor/pass-download.php?pass_id=' . rawurlencode($passId) . '&format=pdf&channel=' . rawurlencode($channelParam)) ?>" class="cvms-btn cvms-btn--primary">Download Visitor Pass (PDF)</a>
      <?php endif; ?>
    </div>
  </div>
</main>
<?php
    Layout::renderFooter($base . '/assets', ['js/visitor.js']);
} catch (Throwable $e) {
    $config = $config ?? ['app' => ['debug' => false]];
    View::renderFatalError($e, (bool) ($config['app']['debug'] ?? false), '../index.php');
}
