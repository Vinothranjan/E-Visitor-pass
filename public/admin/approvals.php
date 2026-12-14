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
        'admin.police.manage'
    );

    $flash = null;
    $error = null;

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $c['middleware']->requireCsrf($_POST['csrf_token'] ?? null);
        try {
            $scope = (string) ($_POST['scope'] ?? '');
            $targetUserId = (string) ($_POST['target_user_id'] ?? '');
            $decision = (string) ($_POST['decision'] ?? '');
            $reason = (string) ($_POST['reason'] ?? '');

            if ($scope === 'police') {
                $gateId = !empty($_POST['assigned_gate_id']) ? (int) $_POST['assigned_gate_id'] : null;
                $c['staffApprovals']->reviewPoliceAccount($user, $targetUserId, $decision, $reason, $gateId);
                $flash = 'Police account updated: ' . $decision;
            } elseif ($scope === 'employee') {
                $origDocVerified = !empty($_POST['original_doc_verified']);
                $c['staffApprovals']->reviewEmployeeAccount($user, $targetUserId, $decision, $origDocVerified, $reason);
                $flash = 'Employee account updated: ' . $decision;
            }
        } catch (Throwable $ex) {
            $error = $ex->getMessage();
        }
    }

    $policeList = $c['staffApprovals']->listPoliceRequests();
    $empList = $c['staffApprovals']->listEmployeeRequests();

    Layout::renderHead('Staff Approvals', $base . '/assets');
    Layout::renderAdminShellStart($user, $base, 'approvals', Csrf::inputField());
?>
<h1 style="margin:0 0 var(--space-5); font-size: var(--text-h1);">Police &amp; Employee Registration Approvals</h1>

<?php if ($flash !== null): ?>
  <div class="cvms-alert cvms-alert--success" style="margin-bottom: var(--space-4);"><?= Security::escape($flash) ?></div>
<?php endif; ?>
<?php if ($error !== null): ?>
  <div class="cvms-alert cvms-alert--danger" style="margin-bottom: var(--space-4);"><?= Security::escape($error) ?></div>
<?php endif; ?>

<section class="cvms-card" style="margin-bottom: var(--space-6);">
  <div class="cvms-card__header">
    <div><h2 class="cvms-card__title">Police Account Verification Queue (M-19)</h2><p class="cvms-card__subtitle">Police accounts remain inactive until explicitly approved by an Administrator.</p></div>
  </div>
  <div class="cvms-table-wrap">
    <table class="cvms-table">
      <thead><tr><th>Badge ID</th><th>Officer &amp; Unit</th><th>Status</th><th>Decision Controls</th></tr></thead>
      <tbody>
        <?php foreach ($policeList as $p): ?>
          <tr>
            <td class="mono"><?= Security::escape($p['service_badge_number']) ?></td>
            <td>
              <strong><?= Security::escape($p['full_name']) ?></strong> (<?= Security::escape($p['rank_title']) ?>)<br>
              <span class="cvms-hint"><?= Security::escape($p['station_or_unit']) ?> · <?= Security::escape($p['email']) ?></span>
            </td>
            <td><span class="cvms-badge cvms-badge--neutral"><?= Security::escape($p['account_status']) ?></span></td>
            <td>
              <form method="post" action="" style="display:flex; gap:6px; flex-wrap:wrap; align-items:center;">
                <?= Csrf::inputField() ?>
                <input type="hidden" name="scope" value="police">
                <input type="hidden" name="target_user_id" value="<?= Security::escape($p['user_id']) ?>">
                <input class="cvms-input" style="min-height:36px; width:190px;" name="reason" type="text" placeholder="Verification / rejection reason">
                <?php if ($p['account_status'] === 'PENDING_VERIFICATION'): ?>
                  <button type="submit" name="decision" value="APPROVE" class="cvms-btn cvms-btn--success cvms-btn--sm">Approve</button>
                  <button type="submit" name="decision" value="REJECT" class="cvms-btn cvms-btn--danger cvms-btn--sm">Reject</button>
                <?php elseif ($p['account_status'] === 'ACTIVE'): ?>
                  <button type="submit" name="decision" value="SUSPEND" class="cvms-btn cvms-btn--danger-outline cvms-btn--sm">Suspend</button>
                <?php elseif ($p['account_status'] === 'SUSPENDED'): ?>
                  <button type="submit" name="decision" value="REACTIVATE" class="cvms-btn cvms-btn--info cvms-btn--sm">Reactivate</button>
                <?php endif; ?>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<section class="cvms-card">
  <div class="cvms-card__header">
    <div><h2 class="cvms-card__title">Employee Original Document Verification Queue (M-18)</h2><p class="cvms-card__subtitle">Admin must inspect the uploaded original organizational authorization document before approving.</p></div>
  </div>
  <div class="cvms-table-wrap">
    <table class="cvms-table">
      <thead><tr><th>Emp Code</th><th>Employee &amp; Department</th><th>Authorization Document</th><th>Status</th><th>Manual Verification &amp; Decision</th></tr></thead>
      <tbody>
        <?php foreach ($empList as $e): ?>
          <tr>
            <td class="mono"><?= Security::escape($e['employee_code']) ?></td>
            <td>
              <strong><?= Security::escape($e['full_name']) ?></strong> (<?= Security::escape($e['designation']) ?>)<br>
              <span class="cvms-hint"><?= Security::escape($e['department_unit']) ?> · Ref: <?= Security::escape($e['auth_doc_ref_number']) ?></span>
            </td>
            <td>
              <a class="cvms-btn cvms-btn--secondary cvms-btn--sm" target="_blank" href="<?= Security::escape($base . '/admin/document-stream.php?doc_id=' . urlencode($e['auth_document_id'])) ?>">Inspect Document</a>
            </td>
            <td><span class="cvms-badge cvms-badge--neutral"><?= Security::escape($e['account_status']) ?></span></td>
            <td>
              <form method="post" action="" style="display:flex; gap:6px; flex-wrap:wrap; align-items:center;">
                <?= Csrf::inputField() ?>
                <input type="hidden" name="scope" value="employee">
                <input type="hidden" name="target_user_id" value="<?= Security::escape($e['user_id']) ?>">
                <?php if ($e['account_status'] === 'PENDING_VERIFICATION'): ?>
                  <label style="font-size:12px; display:flex; align-items:center; gap:4px;">
                    <input type="checkbox" name="original_doc_verified" value="1"> Original Doc Verified
                  </label>
                  <input class="cvms-input" style="min-height:36px; width:170px;" name="reason" type="text" placeholder="Verification / reject reason">
                  <button type="submit" name="decision" value="APPROVE" class="cvms-btn cvms-btn--success cvms-btn--sm">Approve</button>
                  <button type="submit" name="decision" value="REJECT" class="cvms-btn cvms-btn--danger cvms-btn--sm">Reject</button>
                <?php elseif ($e['account_status'] === 'ACTIVE'): ?>
                  <input type="hidden" name="original_doc_verified" value="1">
                  <input class="cvms-input" style="min-height:36px; width:170px;" name="reason" type="text" placeholder="Suspension reason">
                  <button type="submit" name="decision" value="SUSPEND" class="cvms-btn cvms-btn--danger-outline cvms-btn--sm">Suspend</button>
                <?php endif; ?>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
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
