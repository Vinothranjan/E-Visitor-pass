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
        'admin.visitor.manage'
    );

    $allowedFilters = ['PENDING_APPROVALS', 'ALL', 'PASSES', 'APPROVAL_HISTORY'];
    $filter = strtoupper(trim((string) ($_GET['filter'] ?? 'PENDING_APPROVALS')));
    if (!in_array($filter, $allowedFilters, true)) {
        $filter = 'PENDING_APPROVALS';
    }
    $search = trim((string) ($_GET['q'] ?? ''));

    $rows = $c['visitorApprovals']->listApplications($filter, $search, 150);

    Layout::renderHead('Visitor Applications & Passes (M-14)', $base . '/assets');
    Layout::renderAdminShellStart($user, $base, 'visitors', Csrf::inputField());
?>
<div style="display:flex; justify-content:space-between; align-items:flex-end; flex-wrap:wrap; gap:var(--space-4); margin-bottom: var(--space-5);">
  <div>
    <h1 style="margin:0; font-size: var(--text-h1);">Visitor Applications &amp; Passes (M-14)</h1>
    <p style="margin: var(--space-1) 0 0; color: var(--color-slate-600); font-size: var(--text-sm);">
      Approval-gated reviews (Court Observers &amp; pending CNR hearing requests), case verification inspection, and pass lifecycle control.
    </p>
  </div>
</div>

<div class="cvms-tabs" role="tablist">
  <a href="?filter=PENDING_APPROVALS<?= $search !== '' ? '&q=' . rawurlencode($search) : '' ?>" class="cvms-tab <?= $filter === 'PENDING_APPROVALS' ? 'is-active' : '' ?>" style="text-decoration:none;">Pending Approvals</a>
  <a href="?filter=PASSES<?= $search !== '' ? '&q=' . rawurlencode($search) : '' ?>" class="cvms-tab <?= $filter === 'PASSES' ? 'is-active' : '' ?>" style="text-decoration:none;">Generated Passes</a>
  <a href="?filter=APPROVAL_HISTORY<?= $search !== '' ? '&q=' . rawurlencode($search) : '' ?>" class="cvms-tab <?= $filter === 'APPROVAL_HISTORY' ? 'is-active' : '' ?>" style="text-decoration:none;">Approval-Gated History</a>
  <a href="?filter=ALL<?= $search !== '' ? '&q=' . rawurlencode($search) : '' ?>" class="cvms-tab <?= $filter === 'ALL' ? 'is-active' : '' ?>" style="text-decoration:none;">All Visitor Applications</a>
</div>

<section class="cvms-card" style="margin-bottom: var(--space-5);">
  <form method="get" action="" style="display:flex; gap:var(--space-3); flex-wrap:wrap; align-items:center;">
    <input type="hidden" name="filter" value="<?= Security::escape($filter) ?>">
    <input class="cvms-input" type="search" name="q" placeholder="Search Reference No, Pass No, CNR, or Visitor Name" style="flex:1 1 280px;" value="<?= Security::escape($search) ?>">
    <button type="submit" class="cvms-btn cvms-btn--primary">Search</button>
    <?php if ($search !== ''): ?>
      <a href="?filter=<?= Security::escape($filter) ?>" class="cvms-btn cvms-btn--secondary">Reset</a>
    <?php endif; ?>
  </form>
</section>

<section class="cvms-card">
  <?php if ($rows === []): ?>
    <div class="cvms-empty">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
      <h4>No Visitor Records Found</h4>
      <p style="margin:0;">All applications matching this filter have been processed or none exist yet.</p>
    </div>
  <?php else: ?>
    <div class="cvms-table-wrap">
      <table class="cvms-table">
        <thead>
          <tr>
            <th>Reference / Pass</th>
            <th>Visitor &amp; Mode</th>
            <th>Category &amp; Purpose</th>
            <th>Visit Date</th>
            <th>Case Status</th>
            <th>App / Pass Status</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <?php
              $wStat = (string) $r['workflow_status'];
              $wBadge = match ($wStat) {
                  'PASS_GENERATED', 'APPROVED' => 'cvms-badge--success',
                  'REJECTED'                   => 'cvms-badge--danger',
                  'UNDER_VERIFICATION'         => 'cvms-badge--warn',
                  default                      => 'cvms-badge--info',
              };
              $pStat = $r['effective_pass_status'] ?? null;
              $pBadge = match ($pStat) {
                  'ACTIVE'               => 'cvms-badge--success',
                  'CANCELLED', 'REVOKED' => 'cvms-badge--danger',
                  default                => 'cvms-badge--neutral',
              };
            ?>
            <tr>
              <td>
                <div class="mono" style="font-weight:700;"><?= Security::escape((string) $r['reference_number']) ?></div>
                <?php if (!empty($r['pass_number'])): ?>
                  <div class="mono" style="font-size:12px; color:var(--color-slate-600);"><?= Security::escape((string) $r['pass_number']) ?></div>
                <?php endif; ?>
              </td>
              <td>
                <strong><?= Security::escape((string) $r['visitor_name']) ?></strong><br>
                <span class="cvms-hint">
                  <?= Security::escape((string) $r['application_mode']) ?>
                  <?= $r['application_mode'] === 'ON_BEHALF' ? (' · Applicant: ' . Security::escape((string) $r['applicant_name'])) : '' ?>
                </span>
              </td>
              <td>
                <strong><?= Security::escape((string) $r['category_name']) ?></strong><br>
                <span class="cvms-hint"><?= Security::escape((string) $r['purpose_name']) ?></span>
              </td>
              <td class="mono"><?= Security::escape((string) $r['requested_visit_date']) ?></td>
              <td>
                <?php if (($r['case_verification']['code'] ?? 'NOT_APPLICABLE') !== 'NOT_APPLICABLE'): ?>
                  <span class="cvms-badge <?= Security::escape($r['case_verification']['badge']) ?>">
                    <?= Security::escape($r['case_verification']['label']) ?>
                  </span>
                <?php else: ?>
                  <span class="cvms-hint">—</span>
                <?php endif; ?>
              </td>
              <td>
                <span class="cvms-badge <?= Security::escape($wBadge) ?>"><?= Security::escape($wStat) ?></span>
                <?php if ($pStat !== null): ?>
                  <br><span class="cvms-badge <?= Security::escape($pBadge) ?>" style="margin-top:4px;">Pass: <?= Security::escape($pStat) ?></span>
                <?php endif; ?>
              </td>
              <td>
                <a href="<?= Security::escape($base . '/admin/visitor-detail.php?app_id=' . rawurlencode((string) $r['application_id'])) ?>" class="cvms-btn cvms-btn--secondary cvms-btn--sm">Inspect</a>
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
