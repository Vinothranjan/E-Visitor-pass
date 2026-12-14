<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use Cvms\Core\Csrf;
use Cvms\Core\Layout;
use Cvms\Core\Security;
use Cvms\Core\View;

try {
    $c = cvms_container();
    $config = $c['config'];
    $base = Security::baseUrl($config);
    $c['middleware']->resolveContext();

    $allCategories = $c['visitorCatalog']->getActiveCategories();
    $othersSubcategories = array_values(array_filter(
        $allCategories,
        static fn(array $cat): bool => ($cat['primary_group'] ?? '') === 'OTHERS'
    ));
    $validCodes = array_column($othersSubcategories, 'category_code');

    $docTypes = $c['visitorCatalog']->getVisitorDocumentTypes();
    $today = date('Y-m-d');

    $form = $_POST;
    $selectedCategory = strtoupper(trim((string) ($form['category_code'] ?? $_GET['category'] ?? 'OTHERS_WITNESS')));
    if (!in_array($selectedCategory, $validCodes, true)) {
        $selectedCategory = 'OTHERS_WITNESS';
    }
    $stagedToken = trim((string) ($form['staged_doc_token'] ?? ''));
    $errorMsg = null;

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        if (!Csrf::verify($_POST['csrf_token'] ?? '')) {
            $errorMsg = 'Security token expired or invalid. Please reload and resubmit.';
        } else {
            try {
                if ($stagedToken === '' && !empty($_FILES['supporting_document']['tmp_name'])) {
                    $uploadDocCode = strtoupper(trim((string) ($form['upload_doc_type_code'] ?? 'MASKED_AADHAAR')));
                    $stagedInfo = $c['visitorDocs']->uploadAndExtract($_FILES['supporting_document'], $uploadDocCode, true);
                    $stagedToken = $stagedInfo['staged_token'];
                    $form['staged_doc_token'] = $stagedToken;
                    if (empty($form['ocr_review_confirmed'])) {
                        $form['ocr_review_confirmed'] = '1';
                    }
                }

                $submissionResult = $c['visitorReg']->submitOthers($form);
                $_SESSION['_cvms_last_submission'] = $submissionResult;
                header('Location: ' . $base . '/visitor/submission-result.php', true, 303);
                exit;
            } catch (InvalidArgumentException $e) {
                $errorMsg = $e->getMessage();
            }
        }
    }

    $stagedEntry = $stagedToken !== '' ? $c['visitorDocs']->getStagedDocumentForSession($stagedToken) : null;
    if ($stagedEntry === null) {
        $stagedToken = '';
    }

    $val = static function (string $key, string $default = '') use ($form): string {
        return Security::escape((string) ($form[$key] ?? $default));
    };

    $submitToken = $c['visitorReg']->issueSubmissionToken();

    Layout::renderHead('Others Visitor Registration (M-4)', $base . '/assets');
    Layout::renderPublicHeader($base . '/index.php', 'Visitor Portal · Others Registration (M-4)', [
        ['href' => $base . '/visitor/select-category.php', 'label' => 'Change Category (M-2)', 'class' => 'cvms-btn cvms-btn--secondary cvms-btn--sm'],
        ['href' => $base . '/visitor/track.php', 'label' => 'Track Approval (M-7)', 'class' => 'cvms-btn cvms-btn--secondary cvms-btn--sm'],
    ]);
?>
<main class="visitor-main">
  <div class="cvms-stepper" aria-label="Registration Progress">
    <div class="cvms-step is-done"><span class="cvms-step__num">1</span><span>Category (M-2)</span></div>
    <div class="cvms-step is-active"><span class="cvms-step__num">2</span><span>Document &amp; OCR (M-5)</span></div>
    <div class="cvms-step is-active"><span class="cvms-step__num">3</span><span>Visitor &amp; Purpose (M-4)</span></div>
    <div class="cvms-step"><span class="cvms-step__num">4</span><span>Submission</span></div>
  </div>

  <?php if ($errorMsg !== null): ?>
    <div class="cvms-alert cvms-alert--danger" style="margin-bottom: var(--space-5);">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
      <div><span class="cvms-alert__title">Please Review Validation Message</span><?= Security::escape($errorMsg) ?></div>
    </div>
  <?php endif; ?>

  <form method="post" action="<?= Security::escape($base . '/visitor/others-register.php') ?>" enctype="multipart/form-data" id="others-registration-form"
        data-ocr-endpoint="<?= Security::escape($base . '/visitor/api-upload-ocr.php') ?>"
        data-preview-url="<?= Security::escape($base . '/visitor/staged-preview.php') ?>">
    <?= Csrf::inputField() ?>
    <input type="hidden" name="submission_token" value="<?= Security::escape($submitToken) ?>">
    <input type="hidden" name="staged_doc_token" id="staged_doc_token" value="<?= Security::escape($stagedToken) ?>">

    <!-- Section 1: Subcategory Selection -->
    <section class="cvms-card" style="margin-bottom: var(--space-5);">
      <div class="cvms-card__header">
        <div>
          <h1 class="cvms-card__title" style="font-size: var(--text-h1);">Others Visitor Registration</h1>
          <p class="cvms-card__subtitle">Supports manual registration and Masked Aadhaar OCR-assisted entry.</p>
        </div>
        <span class="cvms-badge cvms-badge--brass">M-4</span>
      </div>

      <div class="cvms-field" style="margin-bottom: var(--space-4);">
        <label class="cvms-label" for="others_category_code">Visitor Subcategory <span class="cvms-required">*</span></label>
        <select class="cvms-select" id="others_category_code" name="category_code" required>
          <?php foreach ($othersSubcategories as $cat): ?>
            <?php $cCode = (string) $cat['category_code']; ?>
            <option value="<?= Security::escape($cCode) ?>" <?= $selectedCategory === $cCode ? 'selected' : '' ?>>
              <?= Security::escape((string) $cat['display_name']) ?>
              <?= !empty($cat['requires_admin_approval']) ? ' (Admin Approval Required)' : '' ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div id="observer-approval-banner" class="cvms-alert cvms-alert--warn <?= $selectedCategory === 'OTHERS_COURT_OBSERVER' ? '' : 'is-hidden' ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
        <div>
          <span class="cvms-alert__title">Admin Verification &amp; Approval Compulsory</span>
          Ongoing Court Proceeding Observers must provide a detailed visit purpose and relevant case details. A Visitor Pass will NOT be generated until an Admin approves the application (trackable in M-7).
        </div>
      </div>
    </section>

    <!-- Section 2: Supporting Document Upload & OCR Assist (M-5, M-25) -->
    <section class="cvms-card" style="margin-bottom: var(--space-5);">
      <div class="cvms-card__header">
        <div>
          <h2 class="cvms-card__title">Supporting Document Upload &amp; OCR Assist</h2>
          <p class="cvms-card__subtitle">Upload Masked Aadhaar (for optional OCR pre-fill) or another permitted government-issued ID image.</p>
        </div>
        <span class="cvms-badge cvms-badge--info">M-5 / M-25</span>
      </div>

      <div class="cvms-alert cvms-alert--warn" style="margin-bottom: var(--space-4);">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
        <div>
          <span class="cvms-alert__title">Aadhaar Privacy Notice &amp; OCR Non-Authenticity Rule</span>
          Mask the first 8 digits of any Aadhaar image (e.g., <code>XXXX-XXXX-1234</code>). Unmasked 12-digit uploads are rejected. OCR output never certifies document authenticity; review and correct all fields manually.
        </div>
      </div>

      <div class="split-ocr">
        <div>
          <div class="cvms-field" style="margin-bottom: var(--space-3);">
            <label class="cvms-label" for="upload_doc_type_code">Supporting Document Type <span class="cvms-required">*</span></label>
            <select class="cvms-select" id="upload_doc_type_code" name="upload_doc_type_code">
              <?php foreach ($docTypes as $dt): ?>
                <option value="<?= Security::escape((string) $dt['doc_type_code']) ?>" <?= ($form['upload_doc_type_code'] ?? 'MASKED_AADHAAR') === $dt['doc_type_code'] ? 'selected' : '' ?>>
                  <?= Security::escape((string) $dt['display_name']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="cvms-dropzone" style="margin-bottom: var(--space-3);">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
            <div style="font-size: var(--text-sm); color: var(--color-slate-700);">Select JPG, PNG, or PDF (Max 5 MB)</div>
            <input type="file" id="supporting_document" name="supporting_document" accept=".jpg,.jpeg,.png,.pdf">
            <button type="button" id="btn-upload-ocr" class="cvms-btn cvms-btn--secondary cvms-btn--sm">Upload &amp; Extract Fields</button>
          </div>

          <div id="ocr-upload-status" class="cvms-alert cvms-alert--info <?= $stagedEntry !== null ? '' : 'is-hidden' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
            <div>
              <span class="cvms-alert__title" id="ocr-status-title">
                <?= $stagedEntry !== null ? 'Document Staged: ' . Security::escape((string) $stagedEntry['staged']['original_filename_sanitized']) : 'Upload Status' ?>
              </span>
              <span id="ocr-status-text">
                <?= $stagedEntry !== null ? 'OCR Status: ' . Security::escape((string) ($stagedEntry['ocr_result']['ocr_status'] ?? 'READY')) . ' — Review & verify fields.' : '' ?>
              </span>
            </div>
          </div>
        </div>

        <div>
          <div class="visitor-preview-box" id="doc-preview-box" style="margin-bottom: var(--space-4);">
            <?php if ($stagedEntry !== null && ($stagedEntry['staged']['mime_type'] ?? '') !== 'application/pdf'): ?>
              <img src="<?= Security::escape($base . '/visitor/staged-preview.php?token=' . rawurlencode($stagedToken)) ?>" alt="Staged supporting document preview">
            <?php elseif ($stagedEntry !== null): ?>
              <span class="cvms-badge cvms-badge--info">PDF Staged: <?= Security::escape((string) $stagedEntry['staged']['original_filename_sanitized']) ?></span>
            <?php else: ?>
              <span style="font-size: var(--text-sm); color: var(--color-slate-500);">Uploaded document preview will appear here (session-restricted).</span>
            <?php endif; ?>
          </div>

          <div class="grid-2" style="margin-bottom: var(--space-3);">
            <div class="cvms-field">
              <label class="cvms-label" for="ocr_reviewed_name">Reviewed Name on ID</label>
              <input class="cvms-input" type="text" id="ocr_reviewed_name" name="ocr_reviewed_name" value="<?= $val('ocr_reviewed_name') ?>">
            </div>
            <div class="cvms-field">
              <label class="cvms-label" for="ocr_reviewed_masked_id">Reviewed Masked ID Number</label>
              <input class="cvms-input" type="text" id="ocr_reviewed_masked_id" name="ocr_reviewed_masked_id" placeholder="XXXX-XXXX-1234" value="<?= $val('ocr_reviewed_masked_id') ?>">
            </div>
            <div class="cvms-field">
              <label class="cvms-label" for="ocr_reviewed_dob">Reviewed DOB / Year</label>
              <input class="cvms-input" type="text" id="ocr_reviewed_dob" name="ocr_reviewed_dob" value="<?= $val('ocr_reviewed_dob') ?>">
            </div>
            <div class="cvms-field">
              <label class="cvms-label" for="ocr_reviewed_gender">Reviewed Gender</label>
              <input class="cvms-input" type="text" id="ocr_reviewed_gender" name="ocr_reviewed_gender" value="<?= $val('ocr_reviewed_gender') ?>">
            </div>
          </div>
          <div class="cvms-field" style="margin-bottom: var(--space-3);">
            <label class="cvms-label" for="ocr_reviewed_address">Reviewed Address (Masked)</label>
            <input class="cvms-input" type="text" id="ocr_reviewed_address" name="ocr_reviewed_address" value="<?= $val('ocr_reviewed_address') ?>">
          </div>

          <label class="cvms-check" for="ocr_review_confirmed">
            <input type="checkbox" id="ocr_review_confirmed" name="ocr_review_confirmed" value="1" <?= !empty($form['ocr_review_confirmed']) ? 'checked' : '' ?>>
            <span style="font-size: var(--text-sm);">I have reviewed and confirmed the extracted or manually entered document details. <span class="cvms-required">*</span></span>
          </label>
        </div>
      </div>
    </section>

    <!-- Section 3: Visitor Personal & Contact Details -->
    <section class="cvms-card" style="margin-bottom: var(--space-5);">
      <div class="cvms-card__header">
        <div>
          <h2 class="cvms-card__title">Visitor Information</h2>
          <p class="cvms-card__subtitle">Every campus entrant requires individual registration details.</p>
        </div>
      </div>

      <div class="grid-2" style="margin-bottom: var(--space-4);">
        <div class="cvms-field">
          <label class="cvms-label" for="visitor_full_name">Visitor Full Name <span class="cvms-required">*</span></label>
          <input class="cvms-input" type="text" id="visitor_full_name" name="visitor_full_name" required value="<?= $val('visitor_full_name') ?>">
        </div>
        <div class="cvms-field">
          <label class="cvms-label" for="visitor_mobile_number">Mobile Number <span class="cvms-required">*</span></label>
          <input class="cvms-input" type="tel" id="visitor_mobile_number" name="visitor_mobile_number" required placeholder="10-digit mobile number" value="<?= $val('visitor_mobile_number') ?>">
        </div>
        <div class="cvms-field">
          <label class="cvms-label" for="visitor_email">Email</label>
          <input class="cvms-input" type="email" id="visitor_email" name="visitor_email" value="<?= $val('visitor_email') ?>">
        </div>
        <div class="cvms-field">
          <label class="cvms-label" for="visitor_gender">Gender</label>
          <select class="cvms-select" id="visitor_gender" name="visitor_gender">
            <option value="">Select gender</option>
            <?php foreach (['MALE' => 'Male', 'FEMALE' => 'Female', 'OTHER' => 'Other'] as $gKey => $gLbl): ?>
              <option value="<?= $gKey ?>" <?= strtoupper((string) ($form['visitor_gender'] ?? '')) === $gKey ? 'selected' : '' ?>><?= $gLbl ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="cvms-field">
          <label class="cvms-label" for="visitor_date_of_birth">Date of Birth</label>
          <input class="cvms-input" type="date" id="visitor_date_of_birth" name="visitor_date_of_birth" max="<?= Security::escape($today) ?>" value="<?= $val('visitor_date_of_birth') ?>">
        </div>
        <div class="cvms-field">
          <label class="cvms-label" for="visitor_gov_id_type">Government ID Type</label>
          <select class="cvms-select" id="visitor_gov_id_type" name="visitor_gov_id_type">
            <?php foreach ($docTypes as $dt): ?>
              <option value="<?= Security::escape((string) $dt['doc_type_code']) ?>" <?= ($form['visitor_gov_id_type'] ?? 'MASKED_AADHAAR') === $dt['doc_type_code'] ? 'selected' : '' ?>>
                <?= Security::escape((string) $dt['display_name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="cvms-field">
          <label class="cvms-label" for="visitor_gov_id_masked_number">Masked ID Number</label>
          <input class="cvms-input" type="text" id="visitor_gov_id_masked_number" name="visitor_gov_id_masked_number" placeholder="XXXX-XXXX-1234" value="<?= $val('visitor_gov_id_masked_number') ?>">
        </div>
        <div class="cvms-field">
          <label class="cvms-label" for="requested_visit_date">Requested Visit Date <span class="cvms-required">*</span></label>
          <input class="cvms-input" type="date" id="requested_visit_date" name="requested_visit_date" required min="<?= Security::escape($today) ?>" value="<?= $val('requested_visit_date', $today) ?>">
        </div>
      </div>

      <div class="cvms-field">
        <label class="cvms-label" for="visitor_address_text">Residential / Official Address</label>
        <input class="cvms-input" type="text" id="visitor_address_text" name="visitor_address_text" value="<?= $val('visitor_address_text') ?>">
      </div>
    </section>

    <!-- Section 4: Purpose & Subcategory-Specific Details -->
    <section class="cvms-card" style="margin-bottom: var(--space-5);">
      <div class="cvms-card__header">
        <div>
          <h2 class="cvms-card__title">Purpose of Visit &amp; Subcategory Details</h2>
          <p class="cvms-card__subtitle">Provide accurate purpose and supporting context for your visitor subcategory.</p>
        </div>
      </div>

      <div class="cvms-field" style="margin-bottom: var(--space-4);">
        <label class="cvms-label" for="purpose_description">Purpose of Visit <span class="cvms-required">*</span></label>
        <textarea class="cvms-textarea" id="purpose_description" name="purpose_description" required placeholder="Describe why you are visiting the court campus."><?= $val('purpose_description') ?></textarea>
      </div>

      <!-- Ongoing Court Proceedings Observer -->
      <div id="subpanel-OTHERS_COURT_OBSERVER" class="grid-2 <?= $selectedCategory === 'OTHERS_COURT_OBSERVER' ? '' : 'is-hidden' ?>">
        <div class="cvms-field">
          <label class="cvms-label" for="observer_case_ref">Relevant Case Number / CNR <span class="cvms-required">*</span></label>
          <input class="cvms-input" type="text" id="observer_case_ref" name="observer_case_ref" value="<?= $val('observer_case_ref') ?>">
        </div>
        <div class="cvms-field">
          <label class="cvms-label" for="observer_court_name">Presiding Court / Courtroom Name <span class="cvms-required">*</span></label>
          <input class="cvms-input" type="text" id="observer_court_name" name="observer_court_name" value="<?= $val('observer_court_name') ?>">
        </div>
        <div class="cvms-field" style="grid-column: 1 / -1;">
          <label class="cvms-label" for="observer_party_context">Interest / Context in Proceeding</label>
          <input class="cvms-input" type="text" id="observer_party_context" name="observer_party_context" placeholder="e.g., Legal researcher, relative, journalist" value="<?= $val('observer_party_context') ?>">
        </div>
      </div>

      <!-- Witness -->
      <div id="subpanel-OTHERS_WITNESS" class="grid-2 <?= $selectedCategory === 'OTHERS_WITNESS' ? '' : 'is-hidden' ?>">
        <div class="cvms-field">
          <label class="cvms-label" for="witness_summons_ref">Summons / Subpoena Reference</label>
          <input class="cvms-input" type="text" id="witness_summons_ref" name="witness_summons_ref" value="<?= $val('witness_summons_ref') ?>">
        </div>
        <div class="cvms-field">
          <label class="cvms-label" for="witness_court_name">Summoning Court Name</label>
          <input class="cvms-input" type="text" id="witness_court_name" name="witness_court_name" value="<?= $val('witness_court_name') ?>">
        </div>
      </div>

      <!-- Witness Companion -->
      <div id="subpanel-OTHERS_WITNESS_COMPANION" class="grid-2 <?= $selectedCategory === 'OTHERS_WITNESS_COMPANION' ? '' : 'is-hidden' ?>">
        <div class="cvms-field">
          <label class="cvms-label" for="primary_witness_name">Primary Witness Full Name <span class="cvms-required">*</span></label>
          <input class="cvms-input" type="text" id="primary_witness_name" name="primary_witness_name" value="<?= $val('primary_witness_name') ?>">
        </div>
        <div class="cvms-field">
          <label class="cvms-label" for="primary_witness_ref">Primary Witness Reference (if any)</label>
          <input class="cvms-input" type="text" id="primary_witness_ref" name="primary_witness_ref" value="<?= $val('primary_witness_ref') ?>">
        </div>
        <div class="cvms-field" style="grid-column: 1 / -1;">
          <label class="cvms-label" for="companion_relationship">Relationship to Primary Witness</label>
          <input class="cvms-input" type="text" id="companion_relationship" name="companion_relationship" value="<?= $val('companion_relationship') ?>">
        </div>
      </div>

      <!-- Visiting Police Officer -->
      <div id="subpanel-OTHERS_POLICE" class="grid-2 <?= $selectedCategory === 'OTHERS_POLICE' ? '' : 'is-hidden' ?>">
        <div class="cvms-field">
          <label class="cvms-label" for="visiting_police_badge_no">Police Badge / Buckle Number <span class="cvms-required">*</span></label>
          <input class="cvms-input" type="text" id="visiting_police_badge_no" name="visiting_police_badge_no" value="<?= $val('visiting_police_badge_no') ?>">
        </div>
        <div class="cvms-field">
          <label class="cvms-label" for="visiting_police_unit">Police Station / Unit <span class="cvms-required">*</span></label>
          <input class="cvms-input" type="text" id="visiting_police_unit" name="visiting_police_unit" value="<?= $val('visiting_police_unit') ?>">
        </div>
        <div class="cvms-field" style="grid-column: 1 / -1;">
          <label class="cvms-label" for="visiting_police_duty_ref">Official Duty / Escort / FIR Reference</label>
          <input class="cvms-input" type="text" id="visiting_police_duty_ref" name="visiting_police_duty_ref" value="<?= $val('visiting_police_duty_ref') ?>">
        </div>
      </div>
    </section>

    <!-- Declaration & Submit -->
    <section class="cvms-card">
      <label class="cvms-check" for="declaration_accepted" style="margin-bottom: var(--space-4);">
        <input type="checkbox" id="declaration_accepted" name="declaration_accepted" value="1" required <?= !empty($form['declaration_accepted']) ? 'checked' : '' ?>>
        <span style="font-size: var(--text-sm);">
          I confirm that all provided details are truthful and acknowledge that campus access is governed by Court security verification. <span class="cvms-required">*</span>
        </span>
      </label>

      <div style="display:flex; justify-content:space-between; align-items:center; gap:var(--space-4); flex-wrap:wrap;">
        <a href="<?= Security::escape($base . '/visitor/select-category.php') ?>" class="cvms-btn cvms-btn--secondary">Back to Categories</a>
        <button type="submit" id="btn-submit-registration" class="cvms-btn cvms-btn--primary">Submit Others Registration</button>
      </div>
    </section>
  </form>
</main>
<?php
    Layout::renderFooter($base . '/assets', ['js/visitor.js']);
} catch (Throwable $e) {
    $config = $config ?? ['app' => ['debug' => false]];
    View::renderFatalError($e, (bool) ($config['app']['debug'] ?? false), '../index.php');
}
