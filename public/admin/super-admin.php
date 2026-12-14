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
        [RbacService::ROLE_SUPER_ADMIN],
        'admin.accounts.manage'
    );

    $flash = null;
    $error = null;

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $c['middleware']->requireCsrf($_POST['csrf_token'] ?? null);
        try {
            $action = (string) ($_POST['action'] ?? '');
            if ($action === 'create_admin') {
                $c['superAdmin']->createAdminAccount(
                    $user,
                    (string) ($_POST['full_name'] ?? ''),
                    (string) ($_POST['email'] ?? ''),
                    (string) ($_POST['login_identifier'] ?? ''),
                    (string) ($_POST['password'] ?? ''),
                    (string) ($_POST['role_code'] ?? RbacService::ROLE_ADMIN)
                );
                $flash = 'Administrator account created cleanly.';
            } elseif ($action === 'set_status') {
                $c['superAdmin']->setAdminStatus(
                    $user,
                    (string) ($_POST['target_user_id'] ?? ''),
                    (string) ($_POST['new_status'] ?? 'SUSPENDED'),
                    (string) ($_POST['reason'] ?? '')
                );
                $flash = 'Administrator status updated.';
            }
        } catch (Throwable $ex) {
            $error = $ex->getMessage();
        }
    }

    $admins = $c['superAdmin']->listAdminAccounts($user);

    Layout::renderHead('Super Admin — Admin Accounts', $base . '/assets');
    Layout::renderAdminShellStart($user, $base, 'super-admin', Csrf::inputField());
?>
<h1 style="margin:0 0 var(--space-5); font-size: var(--text-h1);">Super Admin: Manage Administrator Accounts</h1>

<?php if ($flash !== null): ?>
  <div class="cvms-alert cvms-alert--success" style="margin-bottom: var(--space-4);"><?= Security::escape($flash) ?></div>
<?php endif; ?>
<?php if ($error !== null): ?>
  <div class="cvms-alert cvms-alert--danger" style="margin-bottom: var(--space-4);"><?= Security::escape($error) ?></div>
<?php endif; ?>

<section class="cvms-card" style="margin-bottom: var(--space-6);">
  <div class="cvms-card__header"><h2 class="cvms-card__title">Create New Administrator</h2><span class="cvms-badge cvms-badge--brass">SUPER_ADMIN ONLY</span></div>
  <form method="post" action="">
    <?= Csrf::inputField() ?>
    <input type="hidden" name="action" value="create_admin">
    <div class="grid-2" style="margin-bottom: var(--space-4);">
      <div class="cvms-field"><label class="cvms-label">Full Name *</label><input class="cvms-input" name="full_name" type="text" required></div>
      <div class="cvms-field"><label class="cvms-label">Login Identifier *</label><input class="cvms-input mono" name="login_identifier" type="text" required></div>
      <div class="cvms-field"><label class="cvms-label">Email *</label><input class="cvms-input" name="email" type="email" required></div>
      <div class="cvms-field"><label class="cvms-label">Role *</label>
        <select class="cvms-select" name="role_code">
          <option value="ADMIN">ADMIN (Operational Admin)</option>
          <option value="SUPER_ADMIN">SUPER_ADMIN (Unrestricted)</option>
        </select>
      </div>
      <div class="cvms-field"><label class="cvms-label">Initial Strong Password *</label><input class="cvms-input" name="password" type="password" required></div>
    </div>
    <button type="submit" class="cvms-btn cvms-btn--primary">Create Administrator Account</button>
  </form>
</section>

<section class="cvms-card">
  <div class="cvms-card__header"><h2 class="cvms-card__title">Existing Admin &amp; Super Admin Accounts</h2></div>
  <div class="cvms-table-wrap">
    <table class="cvms-table">
      <thead><tr><th>Identifier</th><th>Name &amp; Email</th><th>Role</th><th>Status</th><th>Action</th></tr></thead>
      <tbody>
        <?php foreach ($admins as $adm): ?>
          <tr>
            <td class="mono"><?= Security::escape($adm['login_identifier']) ?></td>
            <td><?= Security::escape($adm['full_name']) ?> <div class="cvms-hint"><?= Security::escape($adm['email']) ?></div></td>
            <td><span class="cvms-badge cvms-badge--brass"><?= Security::escape($adm['role_code']) ?></span></td>
            <td><span class="cvms-badge cvms-badge--neutral"><?= Security::escape($adm['account_status']) ?></span></td>
            <td>
              <?php if ($adm['user_id'] !== $user['user_id']): ?>
                <form method="post" action="" style="display:flex; gap:6px;">
                  <?= Csrf::inputField() ?>
                  <input type="hidden" name="action" value="set_status">
                  <input type="hidden" name="target_user_id" value="<?= Security::escape($adm['user_id']) ?>">
                  <input type="hidden" name="reason" value="Managed by Super Admin">
                  <?php if ($adm['account_status'] === 'ACTIVE'): ?>
                    <button type="submit" name="new_status" value="SUSPENDED" class="cvms-btn cvms-btn--danger-outline cvms-btn--sm">Suspend</button>
                  <?php else: ?>
                    <button type="submit" name="new_status" value="ACTIVE" class="cvms-btn cvms-btn--success cvms-btn--sm">Activate</button>
                  <?php endif; ?>
                </form>
              <?php else: ?>
                <span class="cvms-hint">Current Session</span>
              <?php endif; ?>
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
    View::renderAccessDenied($ae, $base . '/admin/login.php', $base . '/admin/dashboard.php');
} catch (Throwable $e) {
    $debug = isset($c['config']['app']['debug']) ? (bool) $c['config']['app']['debug'] : false;
    View::renderFatalError($e, $debug, '../index.php');
}
