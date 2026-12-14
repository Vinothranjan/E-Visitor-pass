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

    $user = $c['middleware']->requireAccess([RbacService::ROLE_POLICE], 'gate.history.view_self');

    $filters = [
        'officer_id' => trim((string) ($_GET['officer_id'] ?? '')),
        'date_from'  => trim((string) ($_GET['date_from'] ?? '')),
        'date_to'    => trim((string) ($_GET['date_to'] ?? '')),
        'outcome'    => strtoupper(trim((string) ($_GET['outcome'] ?? ''))),
        'action'     => strtoupper(trim((string) ($_GET['action'] ?? ''))),
        'q'          => trim((string) ($_GET['q'] ?? '')),
    ];

    $filterError = null;
    $scans = [];
    try {
        $scans = $c['scanHistory']->getOfficerScanHistory($user, $filters);
    } catch (InvalidArgumentException $ie) {
        $filterError = $ie->getMessage();
    }

    $stats = $c['scanHistory']->getGateDashboardStats((string) $user['user_id']);

    Layout::renderHead('My Scan History (M-12)', $base . '/assets');
    Layout::renderPoliceHeader($user, $base, 'history', Csrf::inputField());
?>
<main class="police-main">
  <div class="cvms-alert cvms-alert--info" style="margin-bottom: var(--space-5);">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
    <div>
      <span class="cvms-alert__title">Personal Police Scan History Scope (M-12)</span>
      Showing scan history recorded strictly by <strong><?= Security::escape((string) $user['full_name']) ?> (<span class="mono"><?= Security::escape((string) $user['login_identifier']) ?></span>)</strong>. Cross-officer oversight is restricted to Administrators.
    </div>
  </div>

  <div class="grid-4" style="margin-bottom: var(--space-5);">
    <div class="kpi-card"><div class="meta-label">Total Own Scans</div><div class="kpi-card__value"><?= $stats['total_scans'] ?></div></div>
    <div class="kpi-card"><div class="meta-label">Confirmed IN</div><div class="kpi-card__value" style="color:var(--status-success-fg);"><?= $stats['total_in'] ?></div></div>
    <div class="kpi-card"><div class="meta-label">Confirmed OUT</div><div class="kpi-card__value" style="color:var(--status-info-fg);"><?= $stats['total_out'] ?></div></div>
    <div class="kpi-card"><div class="meta-label">Failed / Rejected</div><div class="kpi-card__value" style="color:var(--status-danger-fg);"><?= $stats['total_failed'] ?></div></div>
  </div>

  <?php if ($filterError !== null): ?>
    <div class="cvms-alert cvms-alert--danger" style="margin-bottom: var(--space-4);"><?= Security::escape($filterError) ?></div>
  <?php endif; ?>

  <section class="cvms-card" style="margin-bottom: var(--space-5);">
    <form method="get" action="" class="grid-4" style="align-items:flex-end;">
      <div class="cvms-field">
        <label class="cvms-label" for="date_from">Date From</label>
        <input class="cvms-input" type="date" id="date_from" name="date_from" value="<?= Security::escape($filters['date_from']) ?>">
      </div>
      <div class="cvms-field">
        <label class="cvms-label" for="date_to">Date To</label>
        <input class="cvms-input" type="date" id="date_to" name="date_to" value="<?= Security::escape($filters['date_to']) ?>">
      </div>
      <div class="cvms-field">
        <label class="cvms-label" for="outcome">Outcome</label>
        <select class="cvms-select" id="outcome" name="outcome">
          <option value="">All Outcomes</option>
          <option value="SUCCESS" <?= $filters['outcome'] === 'SUCCESS' ? 'selected' : '' ?>>Success Only</option>
          <option value="FAILED" <?= $filters['outcome'] === 'FAILED' ? 'selected' : '' ?>>Failed / Rejected</option>
        </select>
      </div>
      <div class="cvms-field">
        <label class="cvms-label" for="action">Action</label>
        <select class="cvms-select" id="action" name="action">
          <option value="">All Actions</option>
          <?php foreach (['ENTRY_IN', 'EXIT_OUT', 'INSPECT', 'IDENTITY_REJECT', 'EXIT_DISCREPANCY'] as $act): ?>
            <option value="<?= $act ?>" <?= $filters['action'] === $act ? 'selected' : '' ?>><?= $act ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="cvms-field" style="grid-column: 1 / span 3;">
        <label class="cvms-label" for="q">Search Pass Number, Visitor Name, or Reason</label>
        <input class="cvms-input" type="search" id="q" name="q" placeholder="CVP-..., visitor name, EXPIRED..." value="<?= Security::escape($filters['q']) ?>">
      </div>
      <div style="display:flex; gap:8px;">
        <button type="submit" class="cvms-btn cvms-btn--primary">Apply Filter</button>
        <a href="<?= Security::escape($base . '/police/scan-history.php') ?>" class="cvms-btn cvms-btn--secondary">Reset</a>
      </div>
    </form>
  </section>

  <section class="cvms-card">
    <div class="cvms-card__header">
      <h1 class="cvms-card__title">Own Scan Activity Log</h1>
      <span class="cvms-badge cvms-badge--neutral"><?= count($scans) ?> Records</span>
    </div>

    <?php if ($scans === []): ?>
      <div class="cvms-empty">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
        <h4>No Matching Scan Records</h4>
        <p style="margin:0;">Adjust your filters or scan a visitor pass in M-9.</p>
      </div>
    <?php else: ?>
      <div class="cvms-table-wrap">
        <table class="cvms-table">
          <thead>
            <tr>
              <th>Timestamp (UTC)</th>
              <th>Pass No / Mode</th>
              <th>Visitor Name</th>
              <th>Action</th>
              <th>Outcome &amp; Reason</th>
              <th>Gate</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($scans as $sc): ?>
              <?php
                $isOk = ($sc['scan_outcome'] === 'SUCCESS');
                $badgeCls = $isOk
                    ? ($sc['attempted_action'] === 'EXIT_OUT' ? 'cvms-badge--info' : 'cvms-badge--success')
                    : 'cvms-badge--danger';
              ?>
              <tr>
                <td class="mono"><?= Security::escape((string) $sc['scanned_at']) ?></td>
                <td>
                  <div class="mono"><?= Security::escape((string) ($sc['pass_number'] ?? 'INVALID_OR_UNRECOGNIZED')) ?></div>
                  <div class="cvms-hint"><?= Security::escape((string) $sc['scan_input_mode']) ?></div>
                </td>
                <td>
                  <?= Security::escape((string) ($sc['visitor_name'] ?? '—')) ?>
                  <?php if (!empty($sc['visitor_person_id'])): ?>
                    <div class="cvms-hint mono" style="font-size:11px;"><?= Security::escape(substr((string) $sc['visitor_person_id'], 0, 8)) ?>...</div>
                  <?php endif; ?>
                </td>
                <td class="mono"><?= Security::escape((string) $sc['attempted_action']) ?></td>
                <td>
                  <span class="cvms-badge <?= $badgeCls ?>"><?= Security::escape((string) $sc['scan_outcome']) ?></span>
                  <?php if (!empty($sc['failure_reason_code'])): ?>
                    <div class="cvms-hint" style="margin-top:3px;">
                      <strong><?= Security::escape((string) $sc['failure_reason_code']) ?>:</strong>
                      <?= Security::escape((string) ($sc['failure_detail'] ?? '')) ?>
                    </div>
                  <?php endif; ?>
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
