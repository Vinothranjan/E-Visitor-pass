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

    $user = $c['middleware']->requireAccess([RbacService::ROLE_EMPLOYEE], 'employee.portal.access');

    $profSql = sprintf(
        'SELECT employee_code, designation, department_unit, auth_doc_ref_number, original_doc_verified, verification_status, verified_at
         FROM employee_profiles WHERE user_id = %s',
        $c['db']->castUuid(':uid')
    );
    $stmt = $c['db']->pdo()->prepare($profSql);
    $stmt->execute([':uid' => $user['user_id']]);
    $profile = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    Layout::renderHead('Employee Workspace', $base . '/assets');
    Layout::renderPublicHeader($base . '/index.php', 'Verified Court Employee Workspace (M-18)', [
        ['href' => $base . '/index.php', 'label' => 'Home', 'class' => 'cvms-btn cvms-btn--secondary cvms-btn--sm'],
    ]);
?>
<main class="visitor-main">
  <div class="cvms-card cvms-card--status-success" style="margin-bottom: var(--space-5);">
    <div class="cvms-card__header">
      <div>
        <h1 class="cvms-card__title" style="font-size: var(--text-h1);">Protected Employee Workspace</h1>
        <p class="cvms-card__subtitle">Accessible strictly to manually verified, approved Employee accounts.</p>
      </div>
      <span class="cvms-badge cvms-badge--success">ACTIVE EMPLOYEE</span>
    </div>
    <div class="grid-2" style="margin-bottom: var(--space-4);">
      <div><strong>Name:</strong> <?= Security::escape($user['full_name']) ?></div>
      <div><strong>Employee Code:</strong> <span class="mono"><?= Security::escape($profile['employee_code'] ?? $user['login_identifier']) ?></span></div>
      <div><strong>Designation:</strong> <?= Security::escape($profile['designation'] ?? '') ?></div>
      <div><strong>Department:</strong> <?= Security::escape($profile['department_unit'] ?? '') ?></div>
      <div><strong>Org Auth Ref:</strong> <span class="mono"><?= Security::escape($profile['auth_doc_ref_number'] ?? '') ?></span></div>
      <div><strong>Original Doc Verified:</strong> <?= !empty($profile['original_doc_verified']) ? 'YES' : 'NO' ?></div>
    </div>
    <p><strong>Approved Permissions Only:</strong> <span class="mono"><?= Security::escape(implode(', ', $user['permissions'])) ?></span></p>
    <form method="post" action="<?= Security::escape($base . '/auth/logout.php') ?>">
      <?= Csrf::inputField() ?>
      <input type="hidden" name="redirect_to" value="<?= Security::escape($base . '/employee/login.php') ?>">
      <button type="submit" class="cvms-btn cvms-btn--secondary">Sign Out</button>
    </form>
  </div>
</main>
<?php
    Layout::renderFooter($base . '/assets');
} catch (AuthException $ae) {
    $base = isset($c['config']) ? Security::baseUrl($c['config']) : '..';
    View::renderAccessDenied($ae, $base . '/employee/login.php', $base . '/index.php');
} catch (Throwable $e) {
    $debug = isset($c['config']['app']['debug']) ? (bool) $c['config']['app']['debug'] : false;
    View::renderFatalError($e, $debug, '../index.php');
}
