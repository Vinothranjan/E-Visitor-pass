<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use Cvms\Core\Csrf;
use Cvms\Core\Layout;
use Cvms\Core\Security;
use Cvms\Core\View;
use Cvms\Integration\CaseLookupResult;

try {
    $c = cvms_container();
    $config = $c['config'];
    $base = Security::baseUrl($config);
    $c['middleware']->resolveContext();

    $purposes = $c['visitorCatalog']->getPurposesForGroup('LITIGANT');
    $docTypes = $c['visitorCatalog']->getVisitorDocumentTypes();
    $manualFallbackEnabled = $c['caseVerification']->isManualFallbackAllowed();
    $today = date('Y-m-d');

    $form = $_POST;
    $mode = strtoupper(trim((string) ($form['application_mode'] ?? 'SELF')));
    if (!in_array($mode, ['SELF', 'ON_BEHALF'], true)) {
        $mode = 'SELF';
    }
    $selectedPurpose = strtoupper(trim((string) ($form['purpose_code'] ?? 'CASE_HEARING')));
    $stagedToken = trim((string) ($form['staged_doc_token'] ?? ''));
    $errorMsg = null;

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        if (!Csrf::verify($_POST['csrf_token'] ?? '')) {
            $errorMsg = 'Security token expired or invalid. Please reload and resubmit.';
        } else {
            try {
                // Progressive non-JS support: stage uploaded file on direct POST if JS button was not clicked first.
                if ($stagedToken === '' && !empty($_FILES['supporting_document']['tmp_name'])) {
                    $uploadDocCode = strtoupper(trim((string) ($form['upload_doc_type_code'] ?? 'MASKED_AADHAAR')));
                    $stagedInfo = $c['visitorDocs']->uploadAndExtract($_FILES['supporting_document'], $uploadDocCode, true);
                    $stagedToken = $stagedInfo['staged_token'];
                    $form['staged_doc_token'] = $stagedToken;
                    if (empty($form['ocr_review_confirmed'])) {
                        $form['ocr_review_confirmed'] = '1';
                    }
                }

                $submissionResult = $c['visitorReg']->submitLitigant($form);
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

    // Rehydrate cached CNR lookup status on validation round-trip if present
    $cnrValue = strtoupper(preg_replace('/\s+/', '', trim((string) ($form['cnr_number'] ?? ''))) ?? '');
    $cachedCase = null;
    if ($cnrValue !== '' && strlen($cnrValue) === 16) {
        $cachedCase = $c['caseVerification']->resolveAuthoritativeLookup($cnrValue);
    }
    $showVerifiedBox = $cachedCase !== null && $cachedCase->status === CaseLookupResult::STATUS_FOUND_VERIFIED;
    $showManualBox = ($cachedCase !== null && $cachedCase->status === CaseLookupResult::STATUS_UNAVAILABLE && $manualFallbackEnabled)
        || !empty($form['manual_case_number']);

    $val = static function (string $key, string $default = '') use ($form): string {
        return Security::escape((string) ($form[$key] ?? $default));
    };

    $submitToken = $c['visitorReg']->issueSubmissionToken();

    Layout::renderHead('Litigant Registration (M-3)', $base . '/assets');
    Layout::renderPublicHeader($base . '/index.php', 'Visitor Portal · Litigant Registration (M-3)', [
        ['href' => $base . '/visitor/select-category.php', 'label' => 'Change Category (M-2)', 'class' => 'cvms-btn cvms-btn--secondary cvms-btn--sm'],
        ['href' => $base . '/visitor/track.php', 'label' => 'Track Approval (M-7)', 'class' => 'cvms-btn cvms-btn--secondary cvms-btn--sm'],
    ]);
?>
<main class="visitor-main">
  <div class="cvms-stepper" aria-label="Registration Progress">
    <div class="cvms-step is-done"><span class="cvms-step__num">1</span><span>Category (M-2)</span></div>
    <div class="cvms-step is-active"><span class="cvms-step__num">2</span><span>Litigant &amp; CNR (M-3)</span></div>
    <div class="cvms-step"><span class="cvms-step__num">3</span><span>Document &amp; OCR (M-5)</span></div>
    <div class="cvms-step"><span class="cvms-step__num">4</span><span>Submission</span></div>
  </div>

  <?php if ($errorMsg !== null): ?>
    <div class="cvms-alert cvms-alert--danger" style="margin-bottom: var(--space-5);">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
      <div><span class="cvms-alert__title">Please Review Validation Message</span><?= Security::escape($errorMsg) ?></div>
    </div>
  <?php endif; ?>

  <form method="post" action="<?= Security::escape($base . '/visitor/litigant-register.php') ?>" enctype="multipart/form-data" id="litigant-registration-form"
        data-cnr-endpoint="<?= Security::escape($base . '/visitor/api-cnr-lookup.php') ?>"
        data-ocr-endpoint="<?= Security::escape($base . '/visitor/api-upload-ocr.php') ?>"
        data-preview-url="<?= Security::escape($base . '/visitor/staged-preview.php') ?>">
    <?= Csrf::inputField() ?>
    <input type="hidden" name="submission_token" value="<?= Security::escape($submitToken) ?>">
    <input type="hidden" name="staged_doc_token" id="staged_doc_token" value="<?= Security::escape($stagedToken) ?>">

    <!-- Section 1: Application Mode (Self vs. On-Behalf) -->
    <section class="cvms-card" style="margin-bottom: var(--space-5);">
      <div class="cvms-card__header">
        <div>
          <h1 class="cvms-card__title" style="font-size: var(--text-h1);">Litigant Registration</h1>
          <p class="cvms-card__subtitle">Supports applying personally or on behalf of an arrested / unable litigant with separate person records.</p>
        </div>
        <span class="cvms-badge cvms-badge--info">M-3</span>
      </div>

      <div class="grid-2">
        <label class="cvms-select-card" for="mode_self">
          <div style="display:flex; justify-content:space-between; align-items:center;">
            <strong>Applying Personally (Self)</strong>
            <input type="radio" name="application_mode" id="mode_self" value="SELF" <?= $mode === 'SELF' ? 'checked' : '' ?>>
          </div>
          <span style="font-size: var(--text-xs); color: var(--color-slate-600);">The litigant is applying for their own court campus entry pass.</span>
        </label>

        <label class="cvms-select-card" for="mode_on_behalf">
          <div style="display:flex; justify-content:space-between; align-items:center;">
            <strong>Applying on Behalf of Litigant</strong>
            <input type="radio" name="application_mode" id="mode_on_behalf" value="ON_BEHALF" <?= $mode === 'ON_BEHALF' ? 'checked' : '' ?>>
          </div>
          <span style="font-size: var(--text-xs); color: var(--color-slate-600);">For family/representative applying when the litigant is arrested, hospitalized, or unable to apply.</span>
        </label>
      </div>
    </section>

    <!-- Section 2A: Actual Litigant Details -->
    <section class="cvms-card" style="margin-bottom: var(--space-5);">
      <div class="cvms-card__header">
        <div>
          <h2 class="cvms-card__title">Actual Litigant Details</h2>
          <p class="cvms-card__subtitle">Case party information stored separately from any third-party applicant.</p>
        </div>
        <span class="cvms-badge cvms-badge--neutral">Case Party</span>
      </div>

      <div class="grid-2" style="margin-bottom: var(--space-4);">
        <div class="cvms-field">
          <label class="cvms-label" for="litigant_full_name">Litigant Full Name <span class="cvms-required">*</span></label>
          <input class="cvms-input" type="text" id="litigant_full_name" name="litigant_full_name" required value="<?= $val('litigant_full_name') ?>">
        </div>
        <div class="cvms-field">
          <label class="cvms-label" for="litigant_party_role">Party Role in Case <span class="cvms-required">*</span></label>
          <select class="cvms-select" id="litigant_party_role" name="litigant_party_role" required>
            <?php foreach (['PETITIONER' => 'Petitioner / Plaintiff', 'RESPONDENT' => 'Respondent / Defendant', 'COMPLAINANT' => 'Complainant', 'ACCUSED' => 'Accused', 'OTHER' => 'Other Party'] as $pKey => $pLbl): ?>
              <option value="<?= $pKey ?>" <?= ($form['litigant_party_role'] ?? '') === $pKey ? 'selected' : '' ?>><?= Security::escape($pLbl) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="cvms-field">
          <label class="cvms-label" for="litigant_mobile_number">Litigant Mobile Number <span id="litigant-mobile-req" class="cvms-required <?= $mode === 'ON_BEHALF' ? 'is-hidden' : '' ?>">*</span></label>
          <input class="cvms-input" type="tel" id="litigant_mobile_number" name="litigant_mobile_number" placeholder="10-digit mobile number" value="<?= $val('litigant_mobile_number') ?>">
          <span class="cvms-hint">Optional when applying on behalf of a litigant in custody.</span>
        </div>
        <div class="cvms-field">
          <label class="cvms-label" for="litigant_email">Litigant Email</label>
          <input class="cvms-input" type="email" id="litigant_email" name="litigant_email" value="<?= $val('litigant_email') ?>">
        </div>
        <div class="cvms-field">
          <label class="cvms-label" for="litigant_gender">Gender</label>
          <select class="cvms-select" id="litigant_gender" name="litigant_gender">
            <option value="">Select gender</option>
            <?php foreach (['MALE' => 'Male', 'FEMALE' => 'Female', 'OTHER' => 'Other'] as $gKey => $gLbl): ?>
              <option value="<?= $gKey ?>" <?= strtoupper((string) ($form['litigant_gender'] ?? '')) === $gKey ? 'selected' : '' ?>><?= $gLbl ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="cvms-field">
          <label class="cvms-label" for="litigant_date_of_birth">Date of Birth</label>
          <input class="cvms-input" type="date" id="litigant_date_of_birth" name="litigant_date_of_birth" max="<?= Security::escape($today) ?>" value="<?= $val('litigant_date_of_birth') ?>">
        </div>
        <div class="cvms-field">
          <label class="cvms-label" for="litigant_gov_id_type">Government ID Type</label>
          <select class="cvms-select" id="litigant_gov_id_type" name="litigant_gov_id_type">
            <?php foreach ($docTypes as $dt): ?>
              <option value="<?= Security::escape((string) $dt['doc_type_code']) ?>" <?= ($form['litigant_gov_id_type'] ?? 'MASKED_AADHAAR') === $dt['doc_type_code'] ? 'selected' : '' ?>>
                <?= Security::escape((string) $dt['display_name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="cvms-field">
          <label class="cvms-label" for="litigant_gov_id_masked_number">Masked ID Number (e.g. XXXX-XXXX-1234)</label>
          <input class="cvms-input" type="text" id="litigant_gov_id_masked_number" name="litigant_gov_id_masked_number" placeholder="XXXX-XXXX-1234" value="<?= $val('litigant_gov_id_masked_number') ?>">
          <span class="cvms-hint">Never enter full unmasked 12-digit Aadhaar numbers.</span>
        </div>
      </div>

      <div class="cvms-field">
        <label class="cvms-label" for="litigant_address_text">Litigant Address</label>
        <input class="cvms-input" type="text" id="litigant_address_text" name="litigant_address_text" value="<?= $val('litigant_address_text') ?>">
      </div>
    </section>

    <!-- Section 2B: Applicant Details (Shown for On-Behalf) -->
    <section class="cvms-card <?= $mode === 'ON_BEHALF' ? '' : 'is-hidden' ?>" id="on-behalf-applicant-card" style="margin-bottom: var(--space-5);">
      <div class="cvms-card__header">
        <div>
          <h2 class="cvms-card__title">Applicant Details (Applying on Behalf of Litigant)</h2>
          <p class="cvms-card__subtitle">Stored separately from the actual litigant above. Specify who will carry the campus visitor pass.</p>
        </div>
        <span class="cvms-badge cvms-badge--brass">On-Behalf</span>
      </div>

      <div class="grid-2" style="margin-bottom: var(--space-4);">
        <div class="cvms-field">
          <label class="cvms-label" for="applicant_full_name">Applicant Full Name <span class="cvms-required">*</span></label>
          <input class="cvms-input" type="text" id="applicant_full_name" name="applicant_full_name" value="<?= $val('applicant_full_name') ?>">
        </div>
        <div class="cvms-field">
          <label class="cvms-label" for="applicant_mobile_number">Applicant Mobile Number <span class="cvms-required">*</span></label>
          <input class="cvms-input" type="tel" id="applicant_mobile_number" name="applicant_mobile_number" value="<?= $val('applicant_mobile_number') ?>">
        </div>
        <div class="cvms-field">
          <label class="cvms-label" for="applicant_email">Applicant Email</label>
          <input class="cvms-input" type="email" id="applicant_email" name="applicant_email" value="<?= $val('applicant_email') ?>">
        </div>
        <div class="cvms-field">
          <label class="cvms-label" for="relationship_to_litigant">Relationship to Litigant <span class="cvms-required">*</span></label>
          <input class="cvms-input" type="text" id="relationship_to_litigant" name="relationship_to_litigant" placeholder="e.g., Spouse, Brother, Father, Authorized Representative" value="<?= $val('relationship_to_litigant') ?>">
        </div>
        <div class="cvms-field">
          <label class="cvms-label" for="on_behalf_reason">Reason Litigant Cannot Apply Personally <span class="cvms-required">*</span></label>
          <select class="cvms-select" id="on_behalf_reason" name="on_behalf_reason">
            <?php foreach ([
                'ARRESTED_IN_CUSTODY'        => 'Litigant Arrested / In Custody',
                'HOSPITALIZED_INCAPACITATED' => 'Hospitalized / Incapacitated',
                'ELDERLY_MINOR_UNABLE'       => 'Elderly / Minor / Unable to Apply',
                'OTHER'                      => 'Other Valid Reason',
            ] as $rKey => $rLbl): ?>
              <option value="<?= $rKey ?>" <?= ($form['on_behalf_reason'] ?? 'ARRESTED_IN_CUSTODY') === $rKey ? 'selected' : '' ?>><?= $rLbl ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="cvms-field">
          <label class="cvms-label" for="pass_holder_role">Who Will Visit Campus &amp; Hold Pass?</label>
          <select class="cvms-select" id="pass_holder_role" name="pass_holder_role">
            <option value="APPLICANT" <?= ($form['pass_holder_role'] ?? 'APPLICANT') === 'APPLICANT' ? 'selected' : '' ?>>Applicant Entering Campus on Litigant's Behalf</option>
            <option value="ACTUAL_LITIGANT" <?= ($form['pass_holder_role'] ?? '') === 'ACTUAL_LITIGANT' ? 'selected' : '' ?>>Actual Litigant (Applicant Assisted Only)</option>
          </select>
        </div>
        <div class="cvms-field">
          <label class="cvms-label" for="applicant_gov_id_type">Applicant Gov ID Type</label>
          <select class="cvms-select" id="applicant_gov_id_type" name="applicant_gov_id_type">
            <?php foreach ($docTypes as $dt): ?>
              <option value="<?= Security::escape((string) $dt['doc_type_code']) ?>" <?= ($form['applicant_gov_id_type'] ?? 'MASKED_AADHAAR') === $dt['doc_type_code'] ? 'selected' : '' ?>>
                <?= Security::escape((string) $dt['display_name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="cvms-field">
          <label class="cvms-label" for="applicant_gov_id_masked_number">Applicant Masked ID Number</label>
          <input class="cvms-input" type="text" id="applicant_gov_id_masked_number" name="applicant_gov_id_masked_number" placeholder="XXXX-XXXX-1234" value="<?= $val('applicant_gov_id_masked_number') ?>">
        </div>
      </div>

      <div class="cvms-field">
        <label class="cvms-label" for="on_behalf_notes">Additional Context / Remand / Parokar Notes</label>
        <input class="cvms-input" type="text" id="on_behalf_notes" name="on_behalf_notes" value="<?= $val('on_behalf_notes') ?>">
      </div>
    </section>

    <!-- Section 3: CNR Lookup & Case Information (M-24) -->
    <section class="cvms-card" style="margin-bottom: var(--space-5);">
      <div class="cvms-card__header">
        <div>
          <h2 class="cvms-card__title">CNR Number &amp; Official Case Verification</h2>
          <p class="cvms-card__subtitle">Enter the 16-character Case Number Record (CNR). Permitted manual fallback activates only when official court integration is unavailable.</p>
        </div>
        <span class="cvms-badge cvms-badge--info">M-24</span>
      </div>

      <div style="display:flex; gap:var(--space-3); align-items:flex-end; flex-wrap:wrap; margin-bottom: var(--space-4);">
        <div class="cvms-field" style="flex:1 1 280px;">
          <label class="cvms-label" for="cnr_number">CNR Number (16 Alphanumeric Characters) <span class="cvms-required">*</span></label>
          <input class="cvms-input" type="text" id="cnr_number" name="cnr_number" required maxlength="16" placeholder="e.g., MHAU010012342026" style="text-transform:uppercase; font-family:var(--font-mono);" value="<?= $val('cnr_number') ?>">
        </div>
        <button type="button" id="btn-cnr-lookup" class="cvms-btn cvms-btn--info">Verify CNR</button>
      </div>

      <div id="cnr-status-banner" class="cvms-alert cvms-alert--info is-hidden" style="margin-bottom: var(--space-4);">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
        <div>
          <span class="cvms-alert__title" id="cnr-status-title">CNR Status</span>
          <span id="cnr-status-text"></span>
        </div>
      </div>

      <!-- Verified Court Data Panel -->
      <div id="cnr-verified-panel" class="cvms-card cvms-card--subtle cvms-card--status-success <?= $showVerifiedBox ? '' : 'is-hidden' ?>"
           data-official-hearing-date="<?= $showVerifiedBox ? Security::escape((string) ($cachedCase->officialHearingDate ?? '')) : '' ?>"
           style="margin-bottom: var(--space-4);">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:var(--space-3);">
          <strong>Retrieved Court Case Record</strong>
          <span class="cvms-badge cvms-badge--success">Officially Verified</span>
        </div>
        <div class="pass-meta-grid">
          <div><div class="meta-label">Case Number</div><div class="meta-val" id="cnr-out-case-no"><?= $showVerifiedBox ? Security::escape((string) ($cachedCase->caseNumber ?? '')) : '—' ?></div></div>
          <div><div class="meta-label">Official Hearing Date</div><div class="meta-val" id="cnr-out-hearing-date"><?= $showVerifiedBox ? Security::escape((string) ($cachedCase->officialHearingDate ?? '')) : '—' ?></div></div>
          <div><div class="meta-label">Presiding Court</div><div class="meta-val" id="cnr-out-court"><?= $showVerifiedBox ? Security::escape((string) ($cachedCase->courtName ?? '')) : '—' ?></div></div>
          <div><div class="meta-label">Case Status / Stage</div><div class="meta-val" id="cnr-out-status"><?= $showVerifiedBox ? Security::escape(trim(($cachedCase->caseStatus ?? '') . ' / ' . ($cachedCase->caseStage ?? ''), ' /')) : '—' ?></div></div>
          <div style="grid-column: 1 / -1;"><div class="meta-label">Case Title / Parties</div><div class="meta-val" id="cnr-out-title"><?= $showVerifiedBox ? Security::escape((string) ($cachedCase->caseTitle ?? '')) : '—' ?></div></div>
        </div>
      </div>

      <!-- Permitted Manual Fallback Panel (NEVER Officially Verified) -->
      <div id="cnr-manual-panel" class="cvms-card cvms-card--subtle cvms-card--status-warn <?= $showManualBox ? '' : 'is-hidden' ?>">
        <div class="cvms-alert cvms-alert--warn" style="margin-bottom: var(--space-4);">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
          <div>
            <span class="cvms-alert__title">Unverified Manual Fallback (Court Integration Unavailable)</span>
            Manually entered case details are recorded for context only and are NEVER marked as officially verified. Unverified Case Hearing requests may require Admin verification.
          </div>
        </div>
        <div class="grid-2">
          <div class="cvms-field">
            <label class="cvms-label" for="manual_case_number">Manual Case Number</label>
            <input class="cvms-input" type="text" id="manual_case_number" name="manual_case_number" value="<?= $val('manual_case_number') ?>">
          </div>
          <div class="cvms-field">
            <label class="cvms-label" for="manual_court_name">Presiding Court / Judge</label>
            <input class="cvms-input" type="text" id="manual_court_name" name="manual_court_name" value="<?= $val('manual_court_name') ?>">
          </div>
          <div class="cvms-field">
            <label class="cvms-label" for="manual_party_names">Petitioner vs. Respondent Names</label>
            <input class="cvms-input" type="text" id="manual_party_names" name="manual_party_names" value="<?= $val('manual_party_names') ?>">
          </div>
          <div class="cvms-field">
            <label class="cvms-label" for="manual_case_stage">Case Stage</label>
            <input class="cvms-input" type="text" id="manual_case_stage" name="manual_case_stage" value="<?= $val('manual_case_stage') ?>">
          </div>
          <div class="cvms-field">
            <label class="cvms-label" for="manual_hearing_date">Expected Hearing Date (if Case Hearing)</label>
            <input class="cvms-input" type="date" id="manual_hearing_date" name="manual_hearing_date" min="<?= Security::escape($today) ?>" value="<?= $val('manual_hearing_date') ?>">
          </div>
        </div>
      </div>
    </section>

    <!-- Section 4: Purpose of Visit & Date Enforcement -->
    <section class="cvms-card" style="margin-bottom: var(--space-5);">
      <div class="cvms-card__header">
        <div>
          <h2 class="cvms-card__title">Purpose of Visit &amp; Visit Date</h2>
          <p class="cvms-card__subtitle">Case Hearing visits are permitted strictly on the officially scheduled hearing date.</p>
        </div>
      </div>

      <div class="grid-2" style="margin-bottom: var(--space-4);">
        <div class="cvms-field">
          <label class="cvms-label" for="purpose_code">Visit Purpose <span class="cvms-required">*</span></label>
          <select class="cvms-select" id="purpose_code" name="purpose_code" required>
            <?php foreach ($purposes as $p): ?>
              <?php $pCode = (string) $p['purpose_code']; ?>
              <option value="<?= Security::escape($pCode) ?>" <?= $selectedPurpose === $pCode ? 'selected' : '' ?>>
                <?= Security::escape((string) $p['display_name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="cvms-field">
          <label class="cvms-label" for="requested_visit_date">Visit Date <span class="cvms-required">*</span></label>
          <input class="cvms-input" type="date" id="requested_visit_date" name="requested_visit_date" required min="<?= Security::escape($today) ?>" value="<?= $val('requested_visit_date', $today) ?>">
          <span class="cvms-hint" id="visit-date-hint">For Case Hearing with verified CNR, date is locked to the official hearing date.</span>
        </div>
      </div>

      <div id="purpose-advocate-panel" class="grid-2 <?= $selectedPurpose === 'ADVOCATE_VISIT' ? '' : 'is-hidden' ?>" style="margin-bottom: var(--space-4);">
        <div class="cvms-field">
          <label class="cvms-label" for="advocate_name">Advocate Name <span class="cvms-required">*</span></label>
          <input class="cvms-input" type="text" id="advocate_name" name="advocate_name" value="<?= $val('advocate_name') ?>">
        </div>
        <div class="cvms-field">
          <label class="cvms-label" for="advocate_bar_id">Bar Council Enrollment ID (Optional)</label>
          <input class="cvms-input" type="text" id="advocate_bar_id" name="advocate_bar_id" value="<?= $val('advocate_bar_id') ?>">
        </div>
        <div class="cvms-field" style="grid-column: 1 / -1;">
          <label class="cvms-label" for="meeting_purpose_notes">Advocate Consultation Notes</label>
          <input class="cvms-input" type="text" id="meeting_purpose_notes" name="meeting_purpose_notes" value="<?= $val('meeting_purpose_notes') ?>">
        </div>
      </div>

      <div id="purpose-other-panel" class="<?= $selectedPurpose === 'OTHER_LEGITIMATE' ? '' : 'is-hidden' ?>">
        <div class="cvms-field">
          <label class="cvms-label" for="purpose_description">Specific Court-Related Visit Reason <span class="cvms-required">*</span></label>
          <textarea class="cvms-textarea" id="purpose_description" name="purpose_description" placeholder="Specify certified copy application, filing, bail bond, or other legitimate court purpose (min. 10 characters)."><?= $val('purpose_description') ?></textarea>
        </div>
      </div>
    </section>

    <!-- Section 5: Compulsory Supporting Document Upload & OCR Review (M-5, M-25) -->
    <section class="cvms-card" style="margin-bottom: var(--space-5);">
      <div class="cvms-card__header">
        <div>
          <h2 class="cvms-card__title">Supporting Government ID &amp; OCR Review</h2>
          <p class="cvms-card__subtitle">Compulsory for all visitors. Documents are stored securely outside the webroot with restricted access.</p>
        </div>
        <span class="cvms-badge cvms-badge--info">M-5 / M-25</span>
      </div>

      <div class="cvms-alert cvms-alert--warn" style="margin-bottom: var(--space-4);">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
        <div>
          <span class="cvms-alert__title">Aadhaar Privacy &amp; OCR Disclaimer</span>
          Mask the first 8 digits before uploading any Aadhaar image (example: <code>XXXX-XXXX-1234</code>). Full 12-digit unmasked Aadhaar uploads will be rejected. OCR is an input convenience only and is NEVER treated as proof of authenticity.
        </div>
      </div>

      <div class="split-ocr" style="margin-bottom: var(--space-4);">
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
            <button type="button" id="btn-upload-ocr" class="cvms-btn cvms-btn--secondary cvms-btn--sm">Upload &amp; Run OCR</button>
          </div>

          <div id="ocr-upload-status" class="cvms-alert cvms-alert--info <?= $stagedEntry !== null ? '' : 'is-hidden' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
            <div>
              <span class="cvms-alert__title" id="ocr-status-title">
                <?= $stagedEntry !== null ? 'Document Staged: ' . Security::escape((string) $stagedEntry['staged']['original_filename_sanitized']) : 'Upload Status' ?>
              </span>
              <span id="ocr-status-text">
                <?= $stagedEntry !== null ? 'OCR Status: ' . Security::escape((string) ($stagedEntry['ocr_result']['ocr_status'] ?? 'READY')) . ' — Review & verify fields on the right.' : '' ?>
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
            <span style="font-size: var(--text-sm);">I have reviewed and corrected the extracted or manually entered document details. <span class="cvms-required">*</span></span>
          </label>
        </div>
      </div>
    </section>

    <!-- Declaration & Submit -->
    <section class="cvms-card">
      <label class="cvms-check" for="declaration_accepted" style="margin-bottom: var(--space-4);">
        <input type="checkbox" id="declaration_accepted" name="declaration_accepted" value="1" required <?= !empty($form['declaration_accepted']) ? 'checked' : '' ?>>
        <span style="font-size: var(--text-sm);">
          I declare that the information provided is accurate, belongs to an individual campus visitor, and I acknowledge that campus entry/exit is subject to security identity verification by Court Police. <span class="cvms-required">*</span>
        </span>
      </label>

      <div style="display:flex; justify-content:space-between; align-items:center; gap:var(--space-4); flex-wrap:wrap;">
        <a href="<?= Security::escape($base . '/visitor/select-category.php') ?>" class="cvms-btn cvms-btn--secondary">Back to Categories</a>
        <button type="submit" id="btn-submit-registration" class="cvms-btn cvms-btn--primary">Submit Litigant Registration</button>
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
