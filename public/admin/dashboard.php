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
        'admin.dashboard.view'
    );

    $pdo = $c['db']->pdo();
    $pendingPolice = (int) $pdo->query("SELECT COUNT(*) FROM police_profiles WHERE verification_status = 'PENDING_VERIFICATION'")->fetchColumn();
    $pendingEmp = (int) $pdo->query("SELECT COUNT(*) FROM employee_profiles WHERE verification_status = 'PENDING_VERIFICATION'")->fetchColumn();
    $pendingVisitors = (int) $pdo->query("SELECT COUNT(*) FROM visitor_applications WHERE requires_admin_approval = TRUE AND workflow_status IN ('SUBMITTED', 'UNDER_VERIFICATION')")->fetchColumn();
    $activePasses = (int) $pdo->query("SELECT COUNT(*) FROM visitor_passes WHERE pass_status = 'ACTIVE'")->fetchColumn();
    $activeUsers = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE account_status = 'ACTIVE'")->fetchColumn();
    $gateStats = $c['scanHistory']->getGateDashboardStats(null);

    Layout::renderHead('Admin Dashboard', $base . '/assets');
    Layout::renderAdminShellStart($user, $base, 'dashboard', Csrf::inputField());
?>
<h1 style="margin:0 0 var(--space-5); font-size: var(--text-h1);">Protected Admin Dashboard</h1>

<div class="grid-3" style="margin-bottom: var(--space-6);">
  <div class="kpi-card">
    <div class="meta-label">Live Campus Occupancy (M-15)</div>
    <div class="kpi-card__value" style="color:var(--color-navy-900);"><?= $gateStats['live_campus_occupancy'] ?></div>
    <a href="<?= Security::escape($base . '/admin/occupancy.php') ?>" class="cvms-badge cvms-badge--info" style="text-decoration:none;">Open IN without OUT</a>
  </div>
  <div class="kpi-card">
    <div class="meta-label">Total Gate Scans (M-16)</div>
    <div class="kpi-card__value"><?= $gateStats['total_scans'] ?></div>
    <a href="<?= Security::escape($base . '/admin/scan-history.php') ?>" class="cvms-badge cvms-badge--neutral" style="text-decoration:none;">IN: <?= $gateStats['total_in'] ?> · OUT: <?= $gateStats['total_out'] ?> · Fail: <?= $gateStats['total_failed'] ?></a>
  </div>
  <div class="kpi-card">
    <div class="meta-label">Pending Visitor Approvals (M-14)</div>
    <div class="kpi-card__value"><?= $pendingVisitors ?></div>
    <a href="<?= Security::escape($base . '/admin/visitors.php?filter=PENDING_APPROVALS') ?>" class="cvms-badge cvms-badge--warn" style="text-decoration:none;">Review Visitor Requests</a>
  </div>
  <div class="kpi-card">
    <div class="meta-label">Active Visitor Passes (M-6)</div>
    <div class="kpi-card__value"><?= $activePasses ?></div>
    <a href="<?= Security::escape($base . '/admin/visitors.php?filter=PASSES') ?>" class="cvms-badge cvms-badge--success" style="text-decoration:none;">View Issued Passes</a>
  </div>
  <div class="kpi-card">
    <div class="meta-label">Pending Police Requests (M-19)</div>
    <div class="kpi-card__value"><?= $pendingPolice ?></div>
    <a href="<?= Security::escape($base . '/admin/approvals.php') ?>" class="cvms-badge cvms-badge--warn" style="text-decoration:none;">Review Police Queue</a>
  </div>
  <div class="kpi-card">
    <div class="meta-label">Pending Employee Verifications (M-18)</div>
    <div class="kpi-card__value"><?= $pendingEmp ?></div>
    <a href="<?= Security::escape($base . '/admin/approvals.php') ?>" class="cvms-badge cvms-badge--warn" style="text-decoration:none;">Verify Org Docs</a>
  </div>
</div>

<div class="cvms-card">
  <div class="cvms-card__header"><h2 class="cvms-card__title">Active Session &amp; RBAC Privileges</h2></div>
  <p><strong>Role(s):</strong> <span class="mono"><?= Security::escape(implode(', ', $user['roles'])) ?></span></p>
  <p><strong>Granted Permissions:</strong> <span class="mono"><?= Security::escape(implode(', ', $user['permissions'])) ?></span></p>
</div>
<?php
    Layout::renderAdminShellEnd($base . '/assets');
} catch (AuthException $ae) {
    $base = isset($c['config']) ? Security::baseUrl($c['config']) : '..';
    View::renderAccessDenied($ae, $base . '/admin/login.php', $base . '/index.php');
} catch (Throwable $e) {
    $debug = isset($c['config']['app']['debug']) ? (bool) $c['config']['app']['debug'] : false;
    View::renderFatalError($e, $debug, '../index.php');
}
