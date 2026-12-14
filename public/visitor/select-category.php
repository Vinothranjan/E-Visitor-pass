<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use Cvms\Core\Layout;
use Cvms\Core\Security;
use Cvms\Core\View;

try {
    $c = cvms_container();
    $config = $c['config'];
    $base = Security::baseUrl($config);
    $c['middleware']->resolveContext();

    $categories = $c['visitorCatalog']->getActiveCategories();
    $othersSubcategories = array_values(array_filter(
        $categories,
        static fn(array $cat): bool => ($cat['primary_group'] ?? '') === 'OTHERS'
    ));

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $primary = strtoupper(trim((string) ($_POST['primary_category'] ?? '')));
        if ($primary === 'LITIGANT') {
            header('Location: ' . $base . '/visitor/litigant-register.php', true, 303);
            exit;
        }
        $sub = strtoupper(trim((string) ($_POST['others_subcategory'] ?? '')));
        $validCodes = array_column($othersSubcategories, 'category_code');
        if ($primary === 'OTHERS' && in_array($sub, $validCodes, true)) {
            header('Location: ' . $base . '/visitor/others-register.php?category=' . rawurlencode($sub), true, 303);
            exit;
        }
        $selectionError = 'Please select a primary visitor category (and subcategory if choosing Others).';
    }

    Layout::renderHead('Visitor Category Selection (M-2)', $base . '/assets');
    Layout::renderPublicHeader($base . '/index.php', 'Visitor Portal · Category Selection (M-2)', [
        ['href' => $base . '/index.php', 'label' => 'Home (M-1)', 'class' => 'cvms-btn cvms-btn--secondary cvms-btn--sm'],
        ['href' => $base . '/visitor/track.php', 'label' => 'Track Approval (M-7)', 'class' => 'cvms-btn cvms-btn--secondary cvms-btn--sm'],
    ]);
?>
<main class="visitor-main">
  <div class="cvms-stepper" aria-label="Registration Progress">
    <div class="cvms-step is-active"><span class="cvms-step__num">1</span><span>Category (M-2)</span></div>
    <div class="cvms-step"><span class="cvms-step__num">2</span><span>Details &amp; Purpose</span></div>
    <div class="cvms-step"><span class="cvms-step__num">3</span><span>Document &amp; OCR</span></div>
    <div class="cvms-step"><span class="cvms-step__num">4</span><span>Submission</span></div>
  </div>

  <?php if (!empty($selectionError)): ?>
    <div class="cvms-alert cvms-alert--danger" style="margin-bottom: var(--space-4);">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
      <div><span class="cvms-alert__title">Selection Required</span><?= Security::escape($selectionError) ?></div>
    </div>
  <?php endif; ?>

  <section class="cvms-card">
    <div class="cvms-card__header">
      <div>
        <h1 class="cvms-card__title" style="font-size: var(--text-h1);">Select Visitor Category</h1>
        <p class="cvms-card__subtitle">Every person entering the court campus must hold an individual visitor application/pass.</p>
      </div>
      <span class="cvms-badge cvms-badge--info">M-2</span>
    </div>

    <form method="post" action="<?= Security::escape($base . '/visitor/select-category.php') ?>" id="category-select-form">
      <div class="grid-2" style="margin-bottom: var(--space-5);">
        <label class="cvms-select-card" id="card-cat-litigant" for="radio-cat-litigant">
          <div style="display:flex; justify-content:space-between; align-items:center;">
            <span class="cvms-badge cvms-badge--info">Category 1</span>
            <input type="radio" name="primary_category" id="radio-cat-litigant" value="LITIGANT" checked>
          </div>
          <strong style="font-size: var(--text-h3); color: var(--color-navy-950);">Litigant (Case Party)</strong>
          <span style="font-size: var(--text-sm); color: var(--color-slate-600);">
            Supports applying personally or on behalf of a litigant (including arrested/unable litigants), CNR case lookup, and hearing / advocate / legitimate visits.
          </span>
        </label>

        <label class="cvms-select-card" id="card-cat-others" for="radio-cat-others">
          <div style="display:flex; justify-content:space-between; align-items:center;">
            <span class="cvms-badge cvms-badge--brass">Category 2</span>
            <input type="radio" name="primary_category" id="radio-cat-others" value="OTHERS">
          </div>
          <strong style="font-size: var(--text-h3); color: var(--color-navy-950);">Others</strong>
          <span style="font-size: var(--text-sm); color: var(--color-slate-600);">
            Witness, Witness Companion, Visiting Police Officer, General Court Attendee, or Ongoing Court Proceedings Observer.
          </span>
        </label>
      </div>

      <div id="others-subcategory-panel" class="cvms-card cvms-card--subtle is-hidden" style="margin-bottom: var(--space-5);">
        <div class="cvms-card__header">
          <div>
            <h2 class="cvms-card__title">Select Others Subcategory</h2>
            <p class="cvms-card__subtitle">Ongoing Court Proceedings Observers require Admin verification and approval before pass generation.</p>
          </div>
        </div>
        <div class="grid-2">
          <?php foreach ($othersSubcategories as $idx => $sub): ?>
            <?php
              $code = (string) $sub['category_code'];
              $requiresAdmin = !empty($sub['requires_admin_approval']);
            ?>
            <label class="cvms-select-card" for="sub-<?= Security::escape($code) ?>">
              <div style="display:flex; justify-content:space-between; align-items:center; gap:var(--space-2);">
                <span class="cvms-badge <?= $requiresAdmin ? 'cvms-badge--warn' : 'cvms-badge--neutral' ?>">
                  <?= $requiresAdmin ? 'Admin Approval Required (M-7)' : 'Standard Validation' ?>
                </span>
                <input type="radio" name="others_subcategory" id="sub-<?= Security::escape($code) ?>" value="<?= Security::escape($code) ?>" <?= $idx === 0 ? 'checked' : '' ?>>
              </div>
              <strong style="color: var(--color-navy-950);"><?= Security::escape((string) $sub['display_name']) ?></strong>
              <?php if (!empty($sub['description'])): ?>
                <span style="font-size: var(--text-xs); color: var(--color-slate-600);"><?= Security::escape((string) $sub['description']) ?></span>
              <?php endif; ?>
            </label>
          <?php endforeach; ?>
        </div>
      </div>

      <div style="display:flex; justify-content:space-between; align-items:center; gap:var(--space-4); flex-wrap:wrap;">
        <a href="<?= Security::escape($base . '/visitor/index.php') ?>" class="cvms-btn cvms-btn--secondary">Back to Visitor Portal</a>
        <button type="submit" class="cvms-btn cvms-btn--primary">Continue to Registration</button>
      </div>
    </form>
  </section>
</main>
<?php
    Layout::renderFooter($base . '/assets', ['js/visitor.js']);
} catch (Throwable $e) {
    $config = $config ?? ['app' => ['debug' => false]];
    View::renderFatalError($e, (bool) ($config['app']['debug'] ?? false), '../index.php');
}
