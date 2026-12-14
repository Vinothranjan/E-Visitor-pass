/**
 * CVMS Phase 7: Police QR Scanner, Entry/Exit Verification Console (CSP-safe external JS).
 * Camera stream runs locally inside browser memory; zero images/footage are ever saved.
 */
(function () {
  'use strict';

  function byId(id) {
    return document.getElementById(id);
  }

  function setHidden(el, hide) {
    if (el) el.classList.toggle('is-hidden', Boolean(hide));
  }

  function setText(id, val) {
    var el = byId(id);
    if (el) el.textContent = (val !== null && val !== undefined && val !== '') ? String(val) : '—';
  }

  document.addEventListener('DOMContentLoaded', function () {
    var app = byId('police-scanner-app');
    if (!app) return;

    var inspectUrl = app.getAttribute('data-inspect-url');
    var confirmUrl = app.getAttribute('data-confirm-url');
    var csrfInput = app.querySelector('input[name="csrf_token"]');

    var activeNonce = '';
    var activeDirection = '';
    var mediaStream = null;
    var detector = null;
    var rafHandle = null;
    var lastScannedToken = '';
    var lastScanAt = 0;

    var captureSection = byId('scan-capture-section');
    var dossierPanel = byId('scan-dossier-panel');
    var rejectedPanel = byId('scan-rejected-panel');
    var confirmedPanel = byId('scan-confirmed-panel');

    var videoEl = byId('gate-cam-video');
    var placeholderEl = byId('cam-placeholder');
    var camBadge = byId('cam-status-badge');
    var camAlert = byId('cam-alert-box');
    var camAlertTitle = byId('cam-alert-title');
    var camAlertMsg = byId('cam-alert-msg');
    var btnStartCam = byId('btn-start-cam');
    var btnStopCam = byId('btn-stop-cam');

    var tokenInput = byId('qr-token-input');
    var modeSelect = byId('scan-input-mode');
    var manualForm = byId('manual-scan-form');
    var btnValidate = byId('btn-validate-token');

    var chkIdVerified = byId('chk-id-verified');
    var btnConfirmMove = byId('btn-confirm-movement');
    var btnToggleReject = byId('btn-toggle-reject');
    var rejectBox = byId('reject-reason-box');
    var rejectInput = byId('reject-reason-input');
    var btnSubmitReject = byId('btn-submit-reject');
    var remarksInput = byId('gate-remarks');

    function getCsrf() {
      return csrfInput ? csrfInput.value : '';
    }

    function showCamAlert(title, msg) {
      setText('cam-alert-title', title);
      setText('cam-alert-msg', msg);
      setHidden(camAlert, false);
    }

    function stopCamera() {
      if (rafHandle !== null) {
        cancelAnimationFrame(rafHandle);
        rafHandle = null;
      }
      if (mediaStream) {
        mediaStream.getTracks().forEach(function (track) { track.stop(); });
        mediaStream = null;
      }
      if (videoEl) {
        videoEl.srcObject = null;
      }
      setHidden(videoEl, true);
      setHidden(placeholderEl, false);
      setHidden(btnStartCam, false);
      setHidden(btnStopCam, true);
      if (camBadge) {
        camBadge.className = 'cvms-badge cvms-badge--neutral';
        camBadge.textContent = 'Camera Idle';
      }
    }

    function resetToScanner() {
      activeNonce = '';
      activeDirection = '';
      if (chkIdVerified) chkIdVerified.checked = false;
      if (btnConfirmMove) btnConfirmMove.disabled = true;
      if (remarksInput) remarksInput.value = '';
      if (rejectInput) rejectInput.value = '';
      setHidden(rejectBox, true);
      setHidden(dossierPanel, true);
      setHidden(rejectedPanel, true);
      setHidden(confirmedPanel, true);
      setHidden(captureSection, false);
      if (tokenInput) {
        tokenInput.value = '';
        tokenInput.focus();
      }
    }

    function showRejected(code, reason) {
      activeNonce = '';
      setHidden(captureSection, true);
      setHidden(dossierPanel, true);
      setHidden(confirmedPanel, true);
      setHidden(rejectedPanel, false);
      setText('rej-code-badge', code || 'VALIDATION_FAILED');
      setText('rej-reason-text', reason || 'Scan failed backend validation.');
    }

    function showDossier(data) {
      activeNonce = data.inspection_nonce || '';
      activeDirection = data.direction || '';
      var pass = data.pass || {};

      setHidden(captureSection, true);
      setHidden(rejectedPanel, true);
      setHidden(confirmedPanel, true);
      setHidden(dossierPanel, false);
      setHidden(rejectBox, true);

      if (chkIdVerified) chkIdVerified.checked = false;
      if (btnConfirmMove) btnConfirmMove.disabled = true;

      var banner = byId('gate-direction-banner');
      var badge = byId('dir-badge');
      var openBox = byId('d-open-entry-box');

      if (activeDirection === 'OUT') {
        if (banner) banner.className = 'gate-banner gate-banner--out';
        if (badge) { badge.className = 'cvms-badge cvms-badge--info'; badge.textContent = 'SAME QR SCANNED · OPEN IN RECORD'; }
        setText('dir-heading', 'VISITOR ALREADY INSIDE — CONFIRM EXIT (OUT)');
        setText('dir-subtext', 'Confirm departing visitor identity matches pass holder to close campus entry.');
        if (btnConfirmMove) {
          btnConfirmMove.className = 'cvms-btn cvms-btn--info cvms-btn--gate';
          btnConfirmMove.textContent = 'CONFIRM EXIT (OUT)';
        }
        if (btnToggleReject) btnToggleReject.textContent = 'Flag Exit Discrepancy — Wrong Person / Security Alert';
        if (data.open_movement) {
          setText('d-entry-gate', data.open_movement.entry_gate);
          setText('d-entry-at', data.open_movement.entry_at);
          setText('d-duration', data.open_movement.duration);
          setHidden(openBox, false);
        }
      } else {
        if (banner) banner.className = 'gate-banner gate-banner--in';
        if (badge) { badge.className = 'cvms-badge cvms-badge--success'; badge.textContent = 'PASS VALID · OUTSIDE CAMPUS'; }
        setText('dir-heading', 'ELIGIBLE FOR CAMPUS ENTRY (IN)');
        setText('dir-subtext', 'Verify visitor government photo ID matches details below before admitting.');
        if (btnConfirmMove) {
          btnConfirmMove.className = 'cvms-btn cvms-btn--success cvms-btn--gate';
          btnConfirmMove.textContent = 'CONFIRM ENTRY (IN)';
        }
        if (btnToggleReject) btnToggleReject.textContent = 'Reject Entry — Identity Mismatch / Security Hold';
        setHidden(openBox, true);
      }

      setText('dossier-pass-no', pass.pass_number);
      setText('d-visitor-name', pass.visitor_name);
      setText('d-masked-id', (pass.gov_id_type || 'ID') + ': ' + (pass.masked_gov_id || 'Verify Physical ID'));
      setText('d-cat-purpose', (pass.category_name || '') + ' · ' + (pass.purpose_name || ''));
      setText('d-gender-dob', (pass.gender || '—') + ' / ' + (pass.dob_or_age || '—'));
      setText('d-valid-window', (pass.valid_from_date || '') + ' (' + (pass.valid_window || '') + ')');
      setText('d-case-ref', (pass.reference_number || '') + (pass.case_line && pass.case_line !== 'Not Applicable' ? (' · ' + pass.case_line) : ''));
      setText('confirm-holder-echo', pass.visitor_name || 'visitor');

      var cBadge = byId('dossier-case-badge');
      var cv = pass.case_verification || {};
      if (cBadge) {
        cBadge.className = 'cvms-badge ' + (cv.badge || 'cvms-badge--neutral');
        cBadge.textContent = cv.label || 'Case Status';
      }
    }

    function showConfirmed(res) {
      activeNonce = '';
      setHidden(captureSection, true);
      setHidden(dossierPanel, true);
      setHidden(rejectedPanel, true);
      setHidden(confirmedPanel, false);

      var card = byId('conf-card');
      var badge = byId('conf-badge');
      if (res.action === 'EXIT_CONFIRMED') {
        if (card) card.className = 'cvms-card cvms-card--status-info';
        if (badge) { badge.className = 'cvms-badge cvms-badge--info'; badge.textContent = 'M-11 EXIT COMMITTED'; }
        setText('conf-title', 'EXIT CONFIRMED (OUT)');
        setText('conf-detail', res.visitor_name + ' (' + res.pass_number + ') exited ' + res.gate_name + ' · Campus duration: ' + res.duration + ' · Pass Status: ' + res.next_pass_status + '.');
      } else {
        if (card) card.className = 'cvms-card cvms-card--status-success';
        if (badge) { badge.className = 'cvms-badge cvms-badge--success'; badge.textContent = 'M-10 ENTRY COMMITTED'; }
        setText('conf-title', 'ENTRY CONFIRMED (IN)');
        setText('conf-detail', res.visitor_name + ' (' + res.pass_number + ') admitted via ' + res.gate_name + ' at ' + res.entry_at + '. Live campus occupancy updated.');
      }
    }

    function inspectPayload(payloadStr, mode) {
      if (!payloadStr || !payloadStr.trim()) {
        showRejected('EMPTY_QR', 'Please scan a QR pass or enter a Pass Number.');
        return;
      }
      if (btnValidate) btnValidate.disabled = true;

      var fd = new FormData();
      fd.append('qr_payload', payloadStr.trim());
      fd.append('input_mode', mode || 'CAMERA');
      fd.append('csrf_token', getCsrf());

      fetch(inspectUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (resp) { return resp.json(); })
        .then(function (data) {
          if (data.ok) {
            stopCamera();
            showDossier(data);
          } else {
            showRejected(data.rejection_code || data.status || 'REJECTED', data.reason || 'Pass validation failed.');
          }
        })
        .catch(function () {
          showRejected('NETWORK_ERROR', 'Unable to reach gate validation server. Check local network and retry.');
        })
        .finally(function () {
          if (btnValidate) btnValidate.disabled = false;
        });
    }

    function sendConfirmation(decision, reason) {
      if (!activeNonce) {
        showRejected('SESSION_EXPIRED', 'Scan verification expired. Please scan the visitor pass again.');
        return;
      }
      if (btnConfirmMove) btnConfirmMove.disabled = true;
      if (btnSubmitReject) btnSubmitReject.disabled = true;

      var fd = new FormData();
      fd.append('decision', decision);
      fd.append('inspection_nonce', activeNonce);
      fd.append('identity_verified', (chkIdVerified && chkIdVerified.checked) ? '1' : '0');
      fd.append('remarks', remarksInput ? remarksInput.value : '');
      fd.append('reason', reason || '');
      fd.append('csrf_token', getCsrf());

      fetch(confirmUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (resp) { return resp.json().then(function (j) { return { status: resp.status, body: j }; }); })
        .then(function (res) {
          var b = res.body || {};
          if (res.status === 200 && b.ok) {
            if (b.action === 'ENTRY_CONFIRMED' || b.action === 'EXIT_CONFIRMED') {
              showConfirmed(b);
            } else {
              showRejected(b.action || 'DENIED', 'Security decision logged cleanly: ' + (b.reason || ''));
            }
          } else {
            showRejected(b.conflict ? 'DUPLICATE_OR_CONFLICT' : 'GATE_ERROR', b.reason || 'Gate confirmation rejected.');
          }
        })
        .catch(function () {
          showRejected('NETWORK_ERROR', 'Network failure while confirming movement. Verify scan history before retrying.');
        })
        .finally(function () {
          if (btnSubmitReject) btnSubmitReject.disabled = false;
        });
    }

    function scanLoop() {
      if (!mediaStream || !videoEl || !detector) return;
      if (videoEl.readyState >= 2) {
        detector.detect(videoEl)
          .then(function (barcodes) {
            if (barcodes && barcodes.length > 0 && barcodes[0].rawValue) {
              var val = barcodes[0].rawValue;
              var now = Date.now();
              if (val !== lastScannedToken || (now - lastScanAt) > 2500) {
                lastScannedToken = val;
                lastScanAt = now;
                inspectPayload(val, 'CAMERA');
                return;
              }
            }
            if (mediaStream) rafHandle = requestAnimationFrame(scanLoop);
          })
          .catch(function () {
            if (mediaStream) rafHandle = requestAnimationFrame(scanLoop);
          });
      } else if (mediaStream) {
        rafHandle = requestAnimationFrame(scanLoop);
      }
    }

    if (btnStartCam) {
      btnStartCam.addEventListener('click', function () {
        setHidden(camAlert, true);
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
          showCamAlert('Camera Unavailable', 'Browser camera access is unavailable on this device or non-HTTPS origin. Use the USB 2D Scanner / Pass lookup panel.');
          return;
        }
        if (typeof window.BarcodeDetector === 'undefined') {
          showCamAlert('BarcodeDetector Unsupported', 'Your browser lacks built-in QR BarcodeDetector. Focus the USB 2D Scanner box or scan using Edge/Chrome.');
        } else {
          detector = new window.BarcodeDetector({ formats: ['qr_code'] });
        }

        if (camBadge) { camBadge.className = 'cvms-badge cvms-badge--info'; camBadge.textContent = 'Requesting Permission...'; }

        navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } })
          .then(function (stream) {
            mediaStream = stream;
            if (videoEl) {
              videoEl.srcObject = stream;
              setHidden(videoEl, false);
            }
            setHidden(placeholderEl, true);
            setHidden(btnStartCam, true);
            setHidden(btnStopCam, false);
            if (camBadge) { camBadge.className = 'cvms-badge cvms-badge--success'; camBadge.textContent = 'Camera Active'; }
            if (detector) rafHandle = requestAnimationFrame(scanLoop);
          })
          .catch(function (err) {
            stopCamera();
            var name = err && err.name ? err.name : '';
            if (name === 'NotAllowedError' || name === 'PermissionDeniedError') {
              showCamAlert('Camera Permission Denied', 'Allow camera access in browser site settings, or use the USB 2D Scanner / Pass Number box on the right.');
            } else {
              showCamAlert('Camera Unavailable', 'No usable camera detected (' + (name || 'Hardware error') + '). Use the USB 2D Scanner / Pass Number box.');
            }
          });
      });
    }

    if (btnStopCam) {
      btnStopCam.addEventListener('click', stopCamera);
    }

    if (manualForm) {
      manualForm.addEventListener('submit', function (e) {
        e.preventDefault();
        inspectPayload(tokenInput ? tokenInput.value : '', modeSelect ? modeSelect.value : 'USB_SCANNER');
      });
    }

    if (chkIdVerified) {
      chkIdVerified.addEventListener('change', function () {
        if (btnConfirmMove) btnConfirmMove.disabled = !chkIdVerified.checked;
      });
    }

    if (btnConfirmMove) {
      btnConfirmMove.addEventListener('click', function () {
        sendConfirmation(activeDirection === 'OUT' ? 'CONFIRM_OUT' : 'CONFIRM_IN', '');
      });
    }

    if (btnToggleReject) {
      btnToggleReject.addEventListener('click', function () {
        setHidden(rejectBox, !rejectBox.classList.contains('is-hidden'));
      });
    }

    if (btnSubmitReject) {
      btnSubmitReject.addEventListener('click', function () {
        var rsn = rejectInput ? rejectInput.value : '';
        sendConfirmation(activeDirection === 'OUT' ? 'FLAG_DISCREPANCY' : 'REJECT_ENTRY', rsn);
      });
    }

    if (byId('btn-cancel-dossier')) byId('btn-cancel-dossier').addEventListener('click', resetToScanner);
    if (byId('btn-next-from-rej')) byId('btn-next-from-rej').addEventListener('click', resetToScanner);
    if (byId('btn-next-from-conf')) byId('btn-next-from-conf').addEventListener('click', resetToScanner);
    window.addEventListener('beforeunload', stopCamera);
  });
})();
