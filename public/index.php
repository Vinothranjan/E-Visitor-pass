<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use Cvms\Core\Layout;
use Cvms\Core\Security;
use Cvms\Core\View;

try {
    $c = cvms_container();
    $config = $c['config'];
    $base = Security::baseUrl($config);
    $ctx = $c['middleware']->resolveContext();
    $publicSettings = $c['settings']->getPublicSettings();
    $courtName = (string) ($publicSettings['campus.court_name'] ?? 'District & Sessions Court Campus');
    $openTime = (string) ($publicSettings['campus.open_time'] ?? '09:30');
    $closeTime = (string) ($publicSettings['campus.close_time'] ?? '17:30');

    Layout::renderHead('Home Page (M-1)', $base . '/assets');
    Layout::renderPublicHeader($base . '/index.php', $courtName . ' · Public Visitor Portal', [
        ['href' => $base . '/visitor/select-category.php', 'label' => 'Apply for Visitor Pass', 'class' => 'cvms-btn cvms-btn--primary cvms-btn--sm'],
        ['href' => $base . '/visitor/track.php', 'label' => 'Track Approval Application', 'class' => 'cvms-btn cvms-btn--secondary cvms-btn--sm'],
        ['href' => $base . '/police/login.php', 'label' => 'Police Portal', 'class' => 'cvms-btn cvms-btn--secondary cvms-btn--sm'],
        ['href' => $base . '/employee/login.php', 'label' => 'Employee Portal', 'class' => 'cvms-btn cvms-btn--secondary cvms-btn--sm'],
        ['href' => $base . '/admin/login.php', 'label' => 'Admin Login', 'class' => 'cvms-btn cvms-btn--secondary cvms-btn--sm'],
    ]);
?>
<main class="visitor-main visitor-main--wide">
  <div class="cvms-alert cvms-alert--info" style="margin-bottom: var(--space-6);">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
    <div>
      <span class="cvms-alert__title">Campus Hours: <?= Security::escape($openTime) ?> – <?= Security::escape($closeTime) ?></span>
      Campus-level entry and exit pass system. Visitor tracking monitors campus entry/exit gates only — not individual courtrooms.
    </div>
  </div>

  <div class="hero-grid" style="margin-bottom: var(--space-6);">
    <section class="cvms-card">
      <span class="cvms-badge cvms-badge--brass" style="margin-bottom: var(--space-3);">Official Campus Entry Portal</span>
      <h1 style="margin:0 0 var(--space-3); font-size: var(--text-display); line-height:1.2;"><?= Security::escape($courtName) ?></h1>
      <p style="color: var(--color-slate-600); margin: 0 0 var(--space-5);">
        Register online before arriving at the court campus. Supports Litigant registration (self or on behalf of another person with CNR lookup), Witness/Attendee/Observer registration, compulsory government ID upload with OCR assist, and selective tracking for Admin-approval applications.
      </p>
      <div style="display:flex; flex-wrap:wrap; gap: var(--space-3);">
        <a href="<?= Security::escape($base . '/visitor/select-category.php') ?>" class="cvms-btn cvms-btn--primary">Apply for Visitor Pass (M-2)</a>
        <a href="<?= Security::escape($base . '/visitor/track.php') ?>" class="cvms-btn cvms-btn--secondary">Track Approval Application (M-7)</a>
        <a href="<?= Security::escape($base . '/visitor/index.php') ?>" class="cvms-btn cvms-btn--secondary">Visitor Portal Overview</a>
      </div>
    </section>

    <aside class="cvms-card cvms-card--subtle">
      <div class="cvms-card__header"><h2 class="cvms-card__title">Staff &amp; Officer Portals</h2></div>
      <div style="display:flex; flex-direction:column; gap: var(--space-3);">
        <a href="<?= Security::escape($base . '/police/login.php') ?>" class="cvms-btn cvms-btn--secondary" style="justify-content:space-between;"><span>Police Gate Terminal Login</span><span class="cvms-badge cvms-badge--info">M-8</span></a>
        <a href="<?= Security::escape($base . '/police/register.php') ?>" class="cvms-btn cvms-btn--secondary" style="justify-content:space-between;"><span>Police Account Registration</span><span class="cvms-badge cvms-badge--neutral">M-8</span></a>
        <a href="<?= Security::escape($base . '/employee/login.php') ?>" class="cvms-btn cvms-btn--secondary" style="justify-content:space-between;"><span>Court Employee Login</span><span class="cvms-badge cvms-badge--neutral">M-18</span></a>
        <a href="<?= Security::escape($base . '/employee/register.php') ?>" class="cvms-btn cvms-btn--secondary" style="justify-content:space-between;"><span>Employee Registration</span><span class="cvms-badge cvms-badge--neutral">M-18</span></a>
        <a href="<?= Security::escape($base . '/admin/login.php') ?>" class="cvms-btn cvms-btn--primary" style="justify-content:space-between;"><span>Admin / Super Admin Login</span><span class="cvms-badge cvms-badge--brass">M-23</span></a>
      </div>
    </aside>
  </div>
</main>
<?php
    Layout::renderFooter($base . '/assets');
} catch (Throwable $e) {
    $config = $config ?? ['app' => ['debug' => false]];
    View::renderFatalError($e, (bool) ($config['app']['debug'] ?? false), 'index.php');
}
