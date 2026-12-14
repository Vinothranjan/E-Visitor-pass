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
        'admin.occupancy.monitor'
    );

    $flash = null;
    $error = null;

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['action'] ?? '') === 'correct_exit') {
        $c['middleware']->requireCsrf($_POST['csrf_token'] ?? null);
        $user = $c['middleware']->requireAccess(
            [RbacService::ROLE_SUPER_ADMIN, RbacService::ROLE_ADMIN],
            'admin.occupancy.correct'
        );
        try {
            $res = $c['scanHistory']->recordAuthorizedExitCorrection(
                $user,
                (string) ($_POST['movement_id'] ?? ''),
                (string) ($_POST['reason_code'] ?? ''),
                (string) ($_POST['justification_notes'] ?? ''),
                (string) ($_POST['corrected_exit_at'] ?? '')
            );
            $flash = 'Audited manual exit recorded cleanly (' . $res['movement_status'] . ').';
        } catch (Throwable $ex) {
            $error = $ex->getMessage();
        }
    }

    $filters = [
        'gate_id' => (int) ($_GET['gate_id'] ?? 0),
        'q'       => trim((string) ($_GET['q'] ?? '')),
    ];
    $gates = $c['scanHistory']->listActiveGates();
    $insideList = $c['scanHistory']->getLiveCampusOccupancy($filters);

    Layout::renderHead('Live Campus Occupancy (M-15)', $base . '/assets');
    Layout::renderAdminShellStart($user, $base, 'occupancy', Csrf::inputField());
?>
<div style="display:flex; justify-content:space-between; align-items:flex-end; flex-wrap:wrap; gap:var(--space-4); margin-bottom: var(--space-5);">
  <div>
    <h1 style="margin:0; font-size: var(--text-h1);">Live Campus Occupancy (M-15)</h1>
    <p style="margin:4px 0 0; color:var(--color-slate-600); font-size:var(--text-sm);">
      Visitors currently inside campus (successful <strong>IN</strong> exists with no matching <strong>OUT</strong>). Missing OUT is NEVER auto-closed.
    </p>
  </div>
  <span class="cvms-badge cvms-badge--info" style="font-size:0.95rem;">Currently Inside: <?= count($insideList) ?></span>
</div>

<?php if ($flash !== null): ?>
  <div class="cvms-alert cvms-alert--success" style="margin-bottom: var(--space-4);"><?= Security::escape($flash) ?></div>
<?php endif; ?>
<?php if ($error !== null): ?>
  <div class="cvms-alert cvms-alert--danger" style="margin-bottom: var(--space-4);"><?= Security::escape($error) ?></div>
<?php endif; ?>

<section class="cvms-card" style="margin-bottom: var(--space-5);">
  <form method="get" action="" style="display:flex; gap:var(--space-3); flex-wrap:wrap; align-items:flex-end;">
    <div class="cvms-field" style="min-width:220px;">
      <label class="cvms-label" for="gate_id">Entry Gate</label>
      <select class="cvms-select" id="gate_id" name="gate_id">
        <option value="0">All Campus Gates</option>
        <?php foreach ($gates as $g): ?>
          <option value="<?= (int) $g['gate_id'] ?>" <?= $filters['gate_id'] === (int) $g['gate_id'] ? 'selected' : '' ?>>
            <?= Security::escape($g['gate_name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="cvms-field" style="flex:1 1 260px;">
      <label class="cvms-label" for="q">Search Pass No / Ref / Visitor Name</label>
      <input class="cvms-input" type="search" id="q" name="q" value="<?= Security::escape($filters['q']) ?>">
    </div>
    <button type="submit" class="cvms-btn cvms-btn--primary">Refresh Roster</button>
  </form>
</section>

<section class="cvms-card">
  <?php if ($insideList === []): ?>
    <div class="cvms-empty">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
      <h4>Campus Currently Clear</h4>
      <p style="margin:0;">0 visitors currently have an open campus IN record without a matching OUT.</p>
    </div>
  <?php else: ?>
    <div class="cvms-table-wrap">
      <table class="cvms-table">
        <thead>
          <tr>
            <th>Pass &amp; Visitor</th>
            <th>Category</th>
            <th>Entry Gate &amp; Officer</th>
            <th>Entered At / Stay</th>
            <th>Authorized Missing-OUT Correction (M-15 + M-21)</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($insideList as $row): ?>
            <tr>
              <td>
                <div class="mono" style="font-weight:700;"><?= Security::escape((string) $row['pass_number']) ?></div>
                <strong><?= Security::escape((string) $row['visitor_name']) ?></strong><br>
                <span class="cvms-hint mono"><?= Security::escape((string) ($row['masked_gov_id'] ?? '')) ?></span>
              </td>
              <td><?= Security::escape((string) $row['category_name']) ?></td>
              <td>
                <strong><?= Security::escape((string) $row['entry_gate_name']) ?></strong><br>
                <span class="cvms-hint"><?= Security::escape((string) $row['entry_officer_name']) ?> (<?= Security::escape((string) $row['entry_officer_badge']) ?>)</span>
              </td>
              <td>
                <div class="mono"><?= Security::escape((string) $row['entry_at']) ?></div>
                <span class="cvms-badge <?= !empty($row['is_overstay']) ? 'cvms-badge--danger' : 'cvms-badge--success' ?>" style="margin-top:4px;">
                  Stay: <?= Security::escape((string) $row['stay_duration']) ?><?= !empty($row['is_overstay']) ? ' · OVERSTAY' : '' ?>
                </span>
              </td>
              <td>
                <form method="post" action="" style="display:grid; gap:6px; min-width:260px;">
                  <?= Csrf::inputField() ?>
                  <input type="hidden" name="action" value="correct_exit">
                  <input type="hidden" name="movement_id" value="<?= Security::escape((string) $row['movement_id']) ?>">
                  <select class="cvms-select" name="reason_code" style="min-height:36px;" required>
                    <option value="VISITOR_LEFT_WITHOUT_SCAN">Visitor Left Without Exit Scan</option>
                    <option value="SCANNER_MALFUNCTION">Scanner Malfunction</option>
                    <option value="GATE_POWER_OUTAGE">Gate Power / Network Outage</option>
                    <option value="EMERGENCY_EVACUATION">Emergency Evacuation</option>
                    <option value="OTHER">Other Verified Exception</option>
                  </select>
                  <input class="cvms-input" style="min-height:36px;" type="datetime-local" step="1" name="corrected_exit_at" value="<?= date('Y-m-d\TH:i:s') ?>" required>
                  <input class="cvms-input" style="min-height:36px;" type="text" name="justification_notes" placeholder="Mandatory audit justification (min 8 chars)" required>
                  <button type="submit" class="cvms-btn cvms-btn--brass cvms-btn--sm">Record Audited Exit Correction</button>
                </form>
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
