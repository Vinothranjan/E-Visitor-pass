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

    $user = $c['middleware']->requireAccess(
        [RbacService::ROLE_SUPER_ADMIN, RbacService::ROLE_ADMIN],
        'admin.records.view_all'
    );

    $tab = ($_GET['tab'] ?? 'scans') === 'movements' ? 'movements' : 'scans';
    $filters = [
        'officer_user_id' => trim((string) ($_GET['officer_user_id'] ?? '')),
        'gate_id'         => (int) ($_GET['gate_id'] ?? 0),
        'outcome'         => strtoupper(trim((string) ($_GET['outcome'] ?? ''))),
        'movement_status' => strtoupper(trim((string) ($_GET['movement_status'] ?? ''))),
        'date_from'       => trim((string) ($_GET['date_from'] ?? '')),
        'date_to'         => trim((string) ($_GET['date_to'] ?? '')),
        'q'               => trim((string) ($_GET['q'] ?? '')),
    ];

    $errorMsg = null;
    $scans = [];
    $movements = [];
    try {
        if ($tab === 'movements') {
            $movements = $c['scanHistory']->getMovementLedger($filters);
        } else {
            $scans = $c['scanHistory']->getAdminAllScanHistories($filters);
        }
    } catch (InvalidArgumentException $ie) {
        $errorMsg = $ie->getMessage();
    }

    $officers = $c['scanHistory']->listPoliceOfficersForFilter();
    $gates = $c['scanHistory']->listActiveGates();

    Layout::renderHead('Movements & All Police Scans (M-16)', $base . '/assets');
    Layout::renderAdminShellStart($user, $base, 'scans', Csrf::inputField());
?>
<div style="margin-bottom: var(--space-5);">
  <h1 style="margin:0; font-size: var(--text-h1);">Entry/Exit Movements &amp; All Police Scan History (M-16)</h1>
  <p style="margin:4px 0 0; color:var(--color-slate-600); font-size:var(--text-sm);">
    Administrators have full cross-officer visibility across all campus scan logs (valid and failed) and completed/open movements.
  </p>
</div>

<div class="cvms-tabs" role="tablist">
  <a href="?tab=scans" class="cvms-tab <?= $tab === 'scans' ? 'is-active' : '' ?>" style="text-decoration:none;">All Police Officers Scan History (M-12 / M-16)</a>
  <a href="?tab=movements" class="cvms-tab <?= $tab === 'movements' ? 'is-active' : '' ?>" style="text-decoration:none;">Campus Entry &amp; Exit Movement Ledger</a>
</div>

<?php if ($errorMsg !== null): ?>
  <div class="cvms-alert cvms-alert--danger" style="margin-bottom: var(--space-4);"><?= Security::escape($errorMsg) ?></div>
<?php endif; ?>

<section class="cvms-card" style="margin-bottom: var(--space-5);">
  <form method="get" action="" class="grid-4" style="align-items:flex-end;">
    <input type="hidden" name="tab" value="<?= Security::escape($tab) ?>">
    <?php if ($tab === 'scans'): ?>
      <div class="cvms-field">
        <label class="cvms-label" for="officer_user_id">Police Officer</label>
        <select class="cvms-select" id="officer_user_id" name="officer_user_id">
          <option value="">All Police Officers</option>
          <?php foreach ($officers as $of): ?>
            <option value="<?= Security::escape((string) $of['user_id']) ?>" <?= $filters['officer_user_id'] === $of['user_id'] ? 'selected' : '' ?>>
              <?= Security::escape($of['full_name'] . ' (' . $of['service_badge_number'] . ')') ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="cvms-field">
        <label class="cvms-label" for="outcome">Outcome</label>
        <select class="cvms-select" id="outcome" name="outcome">
          <option value="">All Outcomes</option>
          <option value="SUCCESS" <?= $filters['outcome'] === 'SUCCESS' ? 'selected' : '' ?>>Success Only</option>
          <option value="FAILED" <?= $filters['outcome'] === 'FAILED' ? 'selected' : '' ?>>Failed / Rejected</option>
        </select>
      </div>
    <?php else: ?>
      <div class="cvms-field">
        <label class="cvms-label" for="movement_status">Movement Status</label>
        <select class="cvms-select" id="movement_status" name="movement_status">
          <option value="">All Statuses</option>
          <option value="INSIDE" <?= $filters['movement_status'] === 'INSIDE' ? 'selected' : '' ?>>INSIDE (Open Entry)</option>
          <option value="EXITED" <?= $filters['movement_status'] === 'EXITED' ? 'selected' : '' ?>>EXITED (Normal Gate OUT)</option>
          <option value="MANUALLY_CLOSED" <?= $filters['movement_status'] === 'MANUALLY_CLOSED' ? 'selected' : '' ?>>MANUALLY_CLOSED (Admin Corrected)</option>
        </select>
      </div>
    <?php endif; ?>
    <div class="cvms-field">
      <label class="cvms-label" for="date_from">Date From</label>
      <input class="cvms-input" type="date" id="date_from" name="date_from" value="<?= Security::escape($filters['date_from']) ?>">
    </div>
    <div class="cvms-field">
      <label class="cvms-label" for="date_to">Date To</label>
      <input class="cvms-input" type="date" id="date_to" name="date_to" value="<?= Security::escape($filters['date_to']) ?>">
    </div>
    <div class="cvms-field" style="grid-column: 1 / span 3;">
      <label class="cvms-label" for="q">Search Pass Number, Visitor Name, or Failure Code</label>
      <input class="cvms-input" type="search" id="q" name="q" value="<?= Security::escape($filters['q']) ?>">
    </div>
    <div style="display:flex; gap:8px;">
      <button type="submit" class="cvms-btn cvms-btn--primary">Filter</button>
      <a href="?tab=<?= Security::escape($tab) ?>" class="cvms-btn cvms-btn--secondary">Reset</a>
    </div>
  </form>
</section>

<section class="cvms-card">
  <?php if ($tab === 'scans'): ?>
    <div class="cvms-card__header"><h2 class="cvms-card__title">Police Officers Scan Audit</h2><span class="cvms-badge cvms-badge--neutral"><?= count($scans) ?> Records</span></div>
    <div class="cvms-table-wrap">
      <table class="cvms-table">
        <thead><tr><th>Timestamp</th><th>Officer (Badge)</th><th>Pass / Mode</th><th>Visitor</th><th>Action</th><th>Outcome</th><th>Gate</th></tr></thead>
        <tbody>
          <?php if ($scans === []): ?>
            <tr><td colspan="7" style="text-align:center; color:var(--color-slate-600);">No scan records found.</td></tr>
          <?php endif; ?>
          <?php foreach ($scans as $sc): ?>
            <tr>
              <td class="mono"><?= Security::escape((string) $sc['scanned_at']) ?></td>
              <td><strong><?= Security::escape((string) $sc['officer_name']) ?></strong> <span class="mono cvms-hint">(<?= Security::escape((string) $sc['officer_badge']) ?>)</span></td>
              <td class="mono"><?= Security::escape((string) ($sc['pass_number'] ?? 'INVALID_QR')) ?><br><span class="cvms-hint"><?= Security::escape((string) $sc['scan_input_mode']) ?></span></td>
              <td><?= Security::escape((string) ($sc['visitor_name'] ?? '—')) ?></td>
              <td class="mono"><?= Security::escape((string) $sc['attempted_action']) ?></td>
              <td>
                <span class="cvms-badge <?= $sc['scan_outcome'] === 'SUCCESS' ? 'cvms-badge--success' : 'cvms-badge--danger' ?>">
                  <?= Security::escape((string) $sc['scan_outcome']) ?>
                </span>
                <?php if (!empty($sc['failure_reason_code'])): ?>
                  <div class="cvms-hint"><?= Security::escape((string) $sc['failure_reason_code'] . ': ' . ($sc['failure_detail'] ?? '')) ?></div>
                <?php endif; ?>
              </td>
              <td><?= Security::escape((string) $sc['gate_name']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php else: ?>
    <div class="cvms-card__header"><h2 class="cvms-card__title">Campus Entry / Exit Movement Pairs</h2><span class="cvms-badge cvms-badge--neutral"><?= count($movements) ?> Records</span></div>
    <div class="cvms-table-wrap">
      <table class="cvms-table">
        <thead><tr><th>Pass No</th><th>Visitor</th><th>Status</th><th>Entry (Gate / Officer)</th><th>Exit / Correction</th></tr></thead>
        <tbody>
          <?php if ($movements === []): ?>
            <tr><td colspan="5" style="text-align:center; color:var(--color-slate-600);">No movement records found.</td></tr>
          <?php endif; ?>
          <?php foreach ($movements as $m): ?>
            <?php
              $mStat = (string) $m['movement_status'];
              $mBadge = match ($mStat) {
                  'INSIDE'          => 'cvms-badge--success',
                  'MANUALLY_CLOSED' => 'cvms-badge--warn',
                  default           => 'cvms-badge--info',
              };
            ?>
            <tr>
              <td class="mono"><strong><?= Security::escape((string) $m['pass_number']) ?></strong></td>
              <td><?= Security::escape((string) $m['visitor_name']) ?></td>
              <td><span class="cvms-badge <?= $mBadge ?>"><?= Security::escape($mStat) ?></span></td>
              <td>
                <div class="mono"><?= Security::escape((string) $m['entry_at']) ?></div>
                <span class="cvms-hint"><?= Security::escape((string) $m['entry_gate_name'] . ' · ' . $m['entry_officer_name']) ?></span>
              </td>
              <td>
                <?php if (!empty($m['exit_at'])): ?>
                  <div class="mono"><?= Security::escape((string) $m['exit_at']) ?></div>
                  <span class="cvms-hint">
                    <?= $mStat === 'MANUALLY_CLOSED'
                        ? ('Admin Corrected: ' . Security::escape((string) ($m['correction_reason_code'] ?? '')))
                        : Security::escape((string) (($m['exit_gate_name'] ?? '') . ' · ' . ($m['exit_officer_name'] ?? ''))) ?>
                  </span>
                <?php else: ?>
                  <span class="cvms-hint">No exit recorded yet (Inside Campus)</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
<?php
    Layout::renderAdminShellEnd($base . '/assets');
} catch (AuthException $ae) {
    $base = isset($c['config']) ? Security::baseUrl($c['config']) : '..';
    View::renderAccessDenied($ae, $base . '/admin/login.php', $base . '/index.php');
} catch (Throwable $e) {
    $debug = isset($c['config']['app']['debug']) ? (bool) $c['config']['app']['debug'] : false;
    View::renderFatalError($e, $debug, '../index.php');
}
