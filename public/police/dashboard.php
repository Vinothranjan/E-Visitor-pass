<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use Cvms\Auth\AuthException;
use Cvms\Auth\RbacService;
use Cvms\Core\Csrf;
use Cvms\Core\Layout;
use Cvms\Core\Security;
use Cvms\Core\View;

try {
    $c = cvms_container();
    $base = Security::baseUrl($c['config']);

    $user = $c['middleware']->requireAccess([RbacService::ROLE_POLICE], 'gate.scan.execute');

    $gateUpdated = false;
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['action'] ?? '') === 'set_gate') {
        $c['middleware']->requireCsrf($_POST['csrf_token'] ?? null);
        $gid = (int) ($_POST['gate_id'] ?? 0);
        $chk = $c['db']->pdo()->prepare('SELECT gate_id FROM campus_gates WHERE gate_id = :gid AND is_active = TRUE');
        $chk->execute([':gid' => $gid]);
        if ($chk->fetchColumn() !== false) {
            $c['sessions']->setActiveGate((string) $user['session_id'], $gid);
            $user = $c['middleware']->requireAccess([RbacService::ROLE_POLICE], 'gate.scan.execute');
            $gateUpdated = true;
        }
    }

    $gates = $c['scanHistory']->listActiveGates();
    $stats = $c['scanHistory']->getGateDashboardStats((string) $user['user_id']);
    $recentOwnScans = $c['scanHistory']->getOfficerScanHistory($user, ['limit' => 5]);

    Layout::renderHead('Police Dashboard (M-8)', $base . '/assets');
    Layout::renderPoliceHeader($user, $base, 'dashboard', Csrf::inputField());
?>
<main class="police-main">
  <?php if ($gateUpdated): ?>
    <div class="cvms-alert cvms-alert--success" style="margin-bottom: var(--space-4);">Active gate updated cleanly for this shift session.</div>
  <?php endif; ?>

  <section class="cvms-card cvms-card--status-info" style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:var(--space-4); margin-bottom: var(--space-5);">
    <div>
      <h1 style="margin:0; font-size: var(--text-h1);">Gate Duty Workstation</h1>
      <p style="margin:4px 0 0; color:var(--color-slate-600);">Confirm your active checkpoint and launch QR Verification (M-9 / M-10 / M-11).</p>
    </div>
    <div style="display:flex; align-items:flex-end; gap:var(--space-3); flex-wrap:wrap;">
      <form method="post" action="" style="display:flex; gap:8px; align-items:flex-end; flex-wrap:wrap;">
        <?= Csrf::inputField() ?>
        <input type="hidden" name="action" value="set_gate">
        <div class="cvms-field" style="min-width:220px;">
          <label class="cvms-label" for="gate_id">Active Campus Gate</label>
          <select class="cvms-select" id="gate_id" name="gate_id">
            <?php foreach ($gates as $g): ?>
              <option value="<?= (int) $g['gate_id'] ?>" <?= ((int) ($user['active_gate_id'] ?? 0) === (int) $g['gate_id']) ? 'selected' : '' ?>>
                <?= Security::escape($g['gate_name'] . ' (' . $g['gate_code'] . ')') ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <button type="submit" class="cvms-btn cvms-btn--secondary">Update Gate</button>
      </form>
      <a href="<?= Security::escape($base . '/police/scanner.php') ?>" class="cvms-btn cvms-btn--primary cvms-btn--gate">Open QR Gate Scanner (M-9)</a>
    </div>
  </section>

  <div class="grid-4" style="margin-bottom: var(--space-5);">
    <div class="kpi-card">
      <div class="meta-label">My Total Scans</div>
      <div class="kpi-card__value"><?= $stats['total_scans'] ?></div>
      <span class="cvms-badge cvms-badge--neutral">Own Account Only</span>
    </div>
    <div class="kpi-card">
      <div class="meta-label">Entries Confirmed (IN)</div>
      <div class="kpi-card__value" style="color:var(--status-success-fg);"><?= $stats['total_in'] ?></div>
      <span class="cvms-badge cvms-badge--success">M-10 Verified</span>
    </div>
    <div class="kpi-card">
      <div class="meta-label">Exits Confirmed (OUT)</div>
      <div class="kpi-card__value" style="color:var(--status-info-fg);"><?= $stats['total_out'] ?></div>
      <span class="cvms-badge cvms-badge--info">M-11 Verified</span>
    </div>
    <div class="kpi-card">
      <div class="meta-label">Failed / Rejected Scans</div>
      <div class="kpi-card__value" style="color:var(--status-danger-fg);"><?= $stats['total_failed'] ?></div>
      <span class="cvms-badge cvms-badge--danger">Recorded</span>
    </div>
  </div>

  <section class="cvms-card">
    <div class="cvms-card__header">
      <div>
        <h2 class="cvms-card__title">My Recent Gate Scans (M-12)</h2>
        <p class="cvms-card__subtitle">Showing only scan records recorded under your Police account.</p>
      </div>
      <a href="<?= Security::escape($base . '/police/scan-history.php') ?>" class="cvms-btn cvms-btn--secondary cvms-btn--sm">View Full Personal History</a>
    </div>

    <?php if ($recentOwnScans === []): ?>
      <div class="cvms-empty">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M7 7h3v3H7z"/><path d="M14 7h3v3h-3z"/><path d="M7 14h3v3H7z"/></svg>
        <h4>No Scans Recorded Yet</h4>
        <p style="margin-bottom:var(--space-4);">Open the QR Scanner to begin verifying visitors entering and exiting campus.</p>
        <a href="<?= Security::escape($base . '/police/scanner.php') ?>" class="cvms-btn cvms-btn--primary">Launch QR Scanner</a>
      </div>
    <?php else: ?>
      <div class="cvms-table-wrap">
        <table class="cvms-table">
          <thead><tr><th>Timestamp (UTC)</th><th>Pass No</th><th>Visitor</th><th>Action</th><th>Outcome</th><th>Gate</th></tr></thead>
          <tbody>
            <?php foreach ($recentOwnScans as $sc): ?>
              <?php
                $isOk = ($sc['scan_outcome'] === 'SUCCESS');
                $badgeCls = $isOk
                    ? ($sc['attempted_action'] === 'EXIT_OUT' ? 'cvms-badge--info' : 'cvms-badge--success')
                    : 'cvms-badge--danger';
              ?>
              <tr>
                <td class="mono"><?= Security::escape((string) $sc['scanned_at']) ?></td>
                <td class="mono"><?= Security::escape((string) ($sc['pass_number'] ?? 'INVALID_QR')) ?></td>
                <td><?= Security::escape((string) ($sc['visitor_name'] ?? '—')) ?></td>
                <td class="mono"><?= Security::escape((string) $sc['attempted_action']) ?></td>
                <td>
                  <span class="cvms-badge <?= $badgeCls ?>">
                    <?= Security::escape((string) $sc['scan_outcome']) ?>
                    <?= !$isOk && !empty($sc['failure_reason_code']) ? (' · ' . Security::escape((string) $sc['failure_reason_code'])) : '' ?>
                  </span>
                </td>
                <td><?= Security::escape((string) $sc['gate_name']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
</main>
<?php
    Layout::renderFooter($base . '/assets');
} catch (AuthException $ae) {
    $base = isset($c['config']) ? Security::baseUrl($c['config']) : '..';
    View::renderAccessDenied($ae, $base . '/police/login.php', $base . '/index.php');
} catch (Throwable $e) {
    $debug = isset($c['config']['app']['debug']) ? (bool) $c['config']['app']['debug'] : false;
    View::renderFatalError($e, $debug, '../index.php');
}
