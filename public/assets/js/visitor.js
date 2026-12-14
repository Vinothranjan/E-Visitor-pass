/**
 * CVMS Phase 5: Visitor Portal Client Behavior (CSP-compliant, zero inline JS).
 */
(function () {
  'use strict';

  function byId(id) {
    return document.getElementById(id);
  }

  function setHidden(el, hidden) {
    if (!el) return;
    el.classList.toggle('is-hidden', Boolean(hidden));
  }

  function setRequired(id, isRequired) {
    var el = byId(id);
    if (!el) return;
    el.required = Boolean(isRequired);
  }

  function getCsrfToken(form) {
    if (!form) return '';
    var input = form.querySelector('input[name="csrf_token"]');
    return input ? input.value : '';
  }

  // =========================================================================
  // M-2: Visitor Category Selection
  // =========================================================================
  function initCategorySelection() {
    var form = byId('category-select-form');
    if (!form) return;

    var radioLitigant = byId('radio-cat-litigant');
    var radioOthers = byId('radio-cat-others');
    var cardLitigant = byId('card-cat-litigant');
    var cardOthers = byId('card-cat-others');
    var othersPanel = byId('others-subcategory-panel');

    function syncCategoryUI() {
      var isOthers = Boolean(radioOthers && radioOthers.checked);
      if (cardLitigant) cardLitigant.classList.toggle('is-selected', !isOthers);
      if (cardOthers) cardOthers.classList.toggle('is-selected', isOthers);
      setHidden(othersPanel, !isOthers);
    }

    if (radioLitigant) radioLitigant.addEventListener('change', syncCategoryUI);
    if (radioOthers) radioOthers.addEventListener('change', syncCategoryUI);
    syncCategoryUI();
  }

  // =========================================================================
  // M-3: Litigant Registration Mode, Purpose Date Lock, and M-24 CNR Lookup
  // =========================================================================
  function initLitigantRegistration() {
    var form = byId('litigant-registration-form');
    if (!form) return;

    var modeSelf = byId('mode_self');
    var modeOnBehalf = byId('mode_on_behalf');
    var onBehalfCard = byId('on-behalf-applicant-card');
    var litigantMobReq = byId('litigant-mobile-req');

    function syncApplicationMode() {
      var onBehalf = Boolean(modeOnBehalf && modeOnBehalf.checked);
      setHidden(onBehalfCard, !onBehalf);
      setHidden(litigantMobReq, onBehalf);
      setRequired('litigant_mobile_number', !onBehalf);
      setRequired('applicant_full_name', onBehalf);
      setRequired('applicant_mobile_number', onBehalf);
      setRequired('relationship_to_litigant', onBehalf);
    }

    if (modeSelf) modeSelf.addEventListener('change', syncApplicationMode);
    if (modeOnBehalf) modeOnBehalf.addEventListener('change', syncApplicationMode);
    syncApplicationMode();

    // Purpose & Case Hearing official date enforcement
    var purposeSelect = byId('purpose_code');
    var visitDateInput = byId('requested_visit_date');
    var visitDateHint = byId('visit-date-hint');
    var advPanel = byId('purpose-advocate-panel');
    var otherPanel = byId('purpose-other-panel');
    var verifiedPanel = byId('cnr-verified-panel');
    var manualPanel = byId('cnr-manual-panel');
    var manualHearingInput = byId('manual_hearing_date');

    function syncPurposeUI() {
      if (!purposeSelect) return;
      var code = purposeSelect.value;

      setHidden(advPanel, code !== 'ADVOCATE_VISIT');
      setHidden(otherPanel, code !== 'OTHER_LEGITIMATE');
      setRequired('advocate_name', code === 'ADVOCATE_VISIT');
      setRequired('purpose_description', code === 'OTHER_LEGITIMATE');

      var manualActive = manualPanel && !manualPanel.classList.contains('is-hidden');
      setRequired('manual_hearing_date', manualActive && code === 'CASE_HEARING');

      var officialDate = verifiedPanel ? (verifiedPanel.getAttribute('data-official-hearing-date') || '') : '';
      if (code === 'CASE_HEARING' && officialDate !== '' && visitDateInput) {
        visitDateInput.value = officialDate;
        visitDateInput.readOnly = true;
        visitDateInput.classList.add('cvms-input--locked');
        if (visitDateHint) {
          visitDateHint.textContent = 'Locked to officially scheduled court hearing date (' + officialDate + ').';
        }
      } else if (visitDateInput) {
        visitDateInput.readOnly = false;
        visitDateInput.classList.remove('cvms-input--locked');
        if (code === 'CASE_HEARING' && manualActive && manualHearingInput && manualHearingInput.value) {
          visitDateInput.value = manualHearingInput.value;
        }
        if (visitDateHint) {
          visitDateHint.textContent = code === 'CASE_HEARING'
            ? 'Case Hearing visits are validated against official or fallback hearing date.'
            : 'Select your planned court visit date.';
        }
      }
    }

    if (purposeSelect) purposeSelect.addEventListener('change', syncPurposeUI);
    if (manualHearingInput) {
      manualHearingInput.addEventListener('change', function () {
        if (purposeSelect && purposeSelect.value === 'CASE_HEARING' && visitDateInput && !visitDateInput.readOnly) {
          visitDateInput.value = manualHearingInput.value;
        }
      });
    }
    syncPurposeUI();

    // M-24 AJAX CNR Lookup
    var cnrInput = byId('cnr_number');
    var btnCnr = byId('btn-cnr-lookup');
    var banner = byId('cnr-status-banner');
    var bannerTitle = byId('cnr-status-title');
    var bannerText = byId('cnr-status-text');

    function setBanner(variantClass, title, message) {
      if (!banner) return;
      banner.className = 'cvms-alert ' + variantClass;
      if (bannerTitle) bannerTitle.textContent = title;
      if (bannerText) bannerText.textContent = message;
    }

    function applyCnrResult(payload) {
      var res = payload.result || {};
      var status = res.status || '';

      if (status === 'FOUND_VERIFIED') {
        setBanner('cvms-alert--success', 'Official Court Record Retrieved', res.message || 'CNR verified.');
        if (verifiedPanel) {
          verifiedPanel.setAttribute('data-official-hearing-date', res.official_hearing_date || '');
        }
        if (byId('cnr-out-case-no')) byId('cnr-out-case-no').textContent = res.case_number || '—';
        if (byId('cnr-out-hearing-date')) byId('cnr-out-hearing-date').textContent = res.official_hearing_date || 'Not listed';
        if (byId('cnr-out-court')) byId('cnr-out-court').textContent = res.court_name || '—';
        if (byId('cnr-out-status')) {
          byId('cnr-out-status').textContent = [res.case_status, res.case_stage].filter(Boolean).join(' / ') || '—';
        }
        if (byId('cnr-out-title')) byId('cnr-out-title').textContent = res.case_title || '—';

        setHidden(verifiedPanel, false);
        setHidden(manualPanel, true);
        setRequired('manual_case_number', false);
        setRequired('manual_court_name', false);
        setRequired('manual_party_names', false);
      } else if (status === 'SERVICE_UNAVAILABLE') {
        if (verifiedPanel) verifiedPanel.setAttribute('data-official-hearing-date', '');
        setHidden(verifiedPanel, true);

        if (payload.manual_fallback_allowed) {
          setBanner('cvms-alert--warn', 'Court Integration Unavailable — Permitted Manual Fallback Active', res.message || 'Enter case details manually below.');
          setHidden(manualPanel, false);
          setRequired('manual_case_number', true);
          setRequired('manual_court_name', true);
          setRequired('manual_party_names', true);
        } else {
          setBanner('cvms-alert--danger', 'Court Integration Unavailable', res.message || 'Manual fallback is disabled.');
          setHidden(manualPanel, true);
        }
      } else {
        if (verifiedPanel) verifiedPanel.setAttribute('data-official-hearing-date', '');
        setHidden(verifiedPanel, true);
        setHidden(manualPanel, true);
        setRequired('manual_case_number', false);
        setRequired('manual_court_name', false);
        setRequired('manual_party_names', false);
        setBanner('cvms-alert--danger', 'CNR Verification Failed', res.message || payload.error || 'Please check the 16-character CNR.');
      }

      syncPurposeUI();
    }

    if (btnCnr && cnrInput) {
      btnCnr.addEventListener('click', function () {
        var endpoint = form.getAttribute('data-cnr-endpoint');
        if (!endpoint) return;
        var cleanCnr = (cnrInput.value || '').replace(/\s+/g, '').toUpperCase();
        cnrInput.value = cleanCnr;

        btnCnr.disabled = true;
        setBanner('cvms-alert--info', 'Contacting Court Integration...', 'Verifying CNR ' + cleanCnr + '...');

        var fd = new FormData();
        fd.append('cnr_number', cleanCnr);
        fd.append('csrf_token', getCsrfToken(form));

        fetch(endpoint, { method: 'POST', body: fd, credentials: 'same-origin' })
          .then(function (resp) { return resp.json(); })
          .then(function (data) { applyCnrResult(data); })
          .catch(function () {
            setBanner('cvms-alert--danger', 'Network Error', 'Unable to reach CNR lookup endpoint.');
          })
          .finally(function () { btnCnr.disabled = false; });
      });
    }
  }

  // =========================================================================
  // M-4: Others Registration Subcategories
  // =========================================================================
  function initOthersRegistration() {
    var form = byId('others-registration-form');
    if (!form) return;

    var catSelect = byId('others_category_code');
    var observerBanner = byId('observer-approval-banner');
    var subpanels = [
      'OTHERS_COURT_OBSERVER',
      'OTHERS_WITNESS',
      'OTHERS_WITNESS_COMPANION',
      'OTHERS_POLICE'
    ];

    function syncSubcategoryUI() {
      if (!catSelect) return;
      var selected = catSelect.value;

      setHidden(observerBanner, selected !== 'OTHERS_COURT_OBSERVER');
      subpanels.forEach(function (code) {
        setHidden(byId('subpanel-' + code), selected !== code);
      });

      setRequired('observer_case_ref', selected === 'OTHERS_COURT_OBSERVER');
      setRequired('observer_court_name', selected === 'OTHERS_COURT_OBSERVER');
      setRequired('primary_witness_name', selected === 'OTHERS_WITNESS_COMPANION');
      setRequired('visiting_police_badge_no', selected === 'OTHERS_POLICE');
      setRequired('visiting_police_unit', selected === 'OTHERS_POLICE');
    }

    if (catSelect) catSelect.addEventListener('change', syncSubcategoryUI);
    syncSubcategoryUI();
  }

  // =========================================================================
  // M-5 & M-25: Supporting Document Upload, Preview & OCR Review Binding
  // =========================================================================
  function initDocumentUploadAndOcr() {
    var form = byId('litigant-registration-form') || byId('others-registration-form');
    if (!form) return;

    var btnUpload = byId('btn-upload-ocr');
    var fileInput = byId('supporting_document');
    var docTypeSelect = byId('upload_doc_type_code');
    var tokenInput = byId('staged_doc_token');
    var statusBox = byId('ocr-upload-status');
    var statusTitle = byId('ocr-status-title');
    var statusText = byId('ocr-status-text');
    var previewBox = byId('doc-preview-box');

    function setUploadAlert(cls, title, msg) {
      if (!statusBox) return;
      statusBox.className = 'cvms-alert ' + cls;
      if (statusTitle) statusTitle.textContent = title;
      if (statusText) statusText.textContent = msg;
    }

    function fillIfEmpty(id, val) {
      var el = byId(id);
      if (el && val && el.value.trim() === '') {
        el.value = val;
      }
    }

    function renderPreview(previewBase, token, mimeType, fileName) {
      if (!previewBox) return;
      while (previewBox.firstChild) {
        previewBox.removeChild(previewBox.firstChild);
      }

      if (mimeType === 'application/pdf') {
        var badge = document.createElement('span');
        badge.className = 'cvms-badge cvms-badge--info';
        badge.textContent = 'PDF Staged: ' + fileName;
        previewBox.appendChild(badge);
      } else {
        var img = document.createElement('img');
        img.src = previewBase + '?token=' + encodeURIComponent(token);
        img.alt = 'Staged supporting document preview';
        previewBox.appendChild(img);
      }
    }

    if (btnUpload && fileInput) {
      btnUpload.addEventListener('click', function () {
        var endpoint = form.getAttribute('data-ocr-endpoint');
        var previewBase = form.getAttribute('data-preview-url');
        if (!endpoint) return;

        if (!fileInput.files || fileInput.files.length === 0) {
          setUploadAlert('cvms-alert--danger', 'No File Selected', 'Please select a JPG, PNG, or PDF supporting document first.');
          return;
        }

        btnUpload.disabled = true;
        setUploadAlert('cvms-alert--info', 'Validating & Running OCR...', 'Checking file signature, Aadhaar privacy rules, and OCR extraction.');

        var fd = new FormData();
        fd.append('supporting_document', fileInput.files[0]);
        fd.append('doc_type_code', docTypeSelect ? docTypeSelect.value : 'MASKED_AADHAAR');
        fd.append('csrf_token', getCsrfToken(form));

        fetch(endpoint, { method: 'POST', body: fd, credentials: 'same-origin' })
          .then(function (resp) { return resp.json(); })
          .then(function (payload) {
            if (!payload.ok || !payload.data) {
              if (tokenInput) tokenInput.value = '';
              setUploadAlert('cvms-alert--danger', 'Upload Rejected', payload.error || 'Document validation failed.');
              return;
            }

            var d = payload.data;
            var ocr = d.ocr || {};
            var fields = ocr.extracted_fields || {};
            if (tokenInput) tokenInput.value = d.staged_token || '';

            renderPreview(previewBase, d.staged_token, d.mime_type, d.original_filename || 'document');

            if (ocr.ocr_status === 'SUCCESS' || ocr.ocr_status === 'PARTIAL') {
              setUploadAlert(
                'cvms-alert--success',
                'Document Staged & OCR Complete (' + ocr.ocr_status + ')',
                'Review extracted values below and correct any mistakes. OCR is never authenticity proof.'
              );
            } else {
              setUploadAlert(
                'cvms-alert--warn',
                'Document Staged (' + (ocr.ocr_status || 'MANUAL') + ')',
                ocr.error_message || 'OCR unavailable; please enter/confirm details manually below.'
              );
            }

            if (byId('ocr_reviewed_name') && fields.full_name) byId('ocr_reviewed_name').value = fields.full_name;
            if (byId('ocr_reviewed_masked_id') && fields.masked_id) byId('ocr_reviewed_masked_id').value = fields.masked_id;
            if (byId('ocr_reviewed_dob') && fields.dob_or_yob) byId('ocr_reviewed_dob').value = fields.dob_or_yob;
            if (byId('ocr_reviewed_gender') && fields.gender) byId('ocr_reviewed_gender').value = fields.gender;
            if (byId('ocr_reviewed_address') && fields.address) byId('ocr_reviewed_address').value = fields.address;

            // Convenience prefill into Others / Litigant empty fields without overwriting user input
            fillIfEmpty('visitor_full_name', fields.full_name);
            fillIfEmpty('visitor_gov_id_masked_number', fields.masked_id);
            fillIfEmpty('visitor_address_text', fields.address);
            if (docTypeSelect) {
              var visType = byId('visitor_gov_id_type');
              var litType = byId('litigant_gov_id_type');
              if (visType) visType.value = docTypeSelect.value;
              if (litType) litType.value = docTypeSelect.value;
            }
          })
          .catch(function () {
            setUploadAlert('cvms-alert--danger', 'Upload Error', 'Failed to upload document to server.');
          })
          .finally(function () { btnUpload.disabled = false; });
      });
    }

    // Double-submit guard on final form POST
    form.addEventListener('submit', function () {
      var submitBtn = byId('btn-submit-registration');
      if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.textContent = 'Submitting Application...';
      }
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    initCategorySelection();
    initLitigantRegistration();
    initOthersRegistration();
    initDocumentUploadAndOcr();

    document.addEventListener('click', function (e) {
      if (e.target && e.target.closest('[data-print-pass]')) {
        window.print();
      }
    });
  });
})();
