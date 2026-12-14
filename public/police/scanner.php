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

    $user = $c['middleware']->requireAccess([RbacService::ROLE_POLICE], 'gate.scan.execute');
    $gates = $c['scanHistory']->listActiveGates();

    Layout::renderHead('Police QR Scanner (M-9 / M-10 / M-11)', $base . '/assets');
    Layout::renderPoliceHeader($user, $base, 'scanner', Csrf::inputField());
?>
<main class="police-main" id="police-scanner-app"
      data-inspect-url="<?= Security::escape($base . '/police/api-scan-inspect.php') ?>"
      data-confirm-url="<?= Security::escape($base . '/police/api-gate-confirm.php') ?>">
  <?= Csrf::inputField() ?>

  <div class="cvms-alert cvms-alert--info" style="margin-bottom: var(--space-5);">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
    <div>
      <span class="cvms-alert__title">Campus Gate Security Protocol (M-9 to M-11)</span>
      Active Checkpoint: <strong><?= Security::escape((string) ($user['active_gate_name'] ?? ($gates[0]['gate_name'] ?? 'Default Gate'))) ?></strong>.
      Camera video stays local in your browser — zero visitor photographs or video footage are stored. Scanning alone never grants entry/exit; verify physical Gov ID and confirm explicitly below.
    </div>
  </div>

  <!-- Scanner Input Panel (Camera + USB / Manual Pass Number) -->
  <section id="scan-capture-section" class="grid-2" style="gap: var(--space-6); margin-bottom: var(--space-5);">
    <div class="cvms-card">
      <div class="cvms-card__header">
        <div>
          <h1 class="cvms-card__title" style="font-size: var(--text-h2);">Camera QR Scanner (M-9)</h1>
          <p class="cvms-card__subtitle">Same QR handles IN (outside) and OUT (inside).</p>
        </div>
        <span id="cam-status-badge" class="cvms-badge cvms-badge--neutral">Camera Idle</span>
      </div>

      <div class="scanner-viewfinder" id="cam-viewfinder" style="margin-bottom: var(--space-4);">
        <video id="gate-cam-video" class="is-hidden" autoplay playsinline muted style="width:100%; max-height:260px; border-radius:var(--radius-md); object-fit:cover;"></video>
        <div id="cam-placeholder">
          <div class="scanner-reticle" style="margin:0 auto var(--space-3);">
            <div class="scanner-line"></div>
            <span style="font-size:var(--text-xs); color:#cbd5e1;">Align Visitor Pass QR</span>
          </div>
          <div style="font-size: var(--text-sm); color:#cbd5e1;" id="cam-helper-text">Click "Open Camera" to request browser camera permission.</div>
        </div>
      </div>

      <div id="cam-alert-box" class="cvms-alert cvms-alert--warn is-hidden" style="margin-bottom: var(--space-3);">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        <div>
          <span class="cvms-alert__title" id="cam-alert-title">Camera Notice</span>
          <span id="cam-alert-msg"></span>
        </div>
      </div>

      <div style="display:flex; gap:var(--space-2); flex-wrap:wrap;">
        <button type="button" id="btn-start-cam" class="cvms-btn cvms-btn--primary">Open Camera</button>
        <button type="button" id="btn-stop-cam" class="cvms-btn cvms-btn--secondary is-hidden">Stop Camera</button>
      </div>
    </div>

    <div class="cvms-card">
      <div class="cvms-card__header">
        <div>
          <h2 class="cvms-card__title">USB 2D Scanner / Manual Pass Lookup</h2>
          <p class="cvms-card__subtitle">Accepts signed QR strings (`CVMS1...`) or Pass Number (`CVP-...`).</p>
        </div>
        <span class="cvms-badge cvms-badge--info">M-9 / M-26</span>
      </div>

      <form id="manual-scan-form">
        <div class="cvms-field" style="margin-bottom: var(--space-3);">
          <label class="cvms-label" for="qr-token-input">QR Token String or Pass Number <span class="cvms-required">*</span></label>
          <input class="cvms-input mono" id="qr-token-input" type="text" autofocus placeholder="Scan QR or enter CVP-YYYYMMDD-000001">
          <span class="cvms-hint">USB scanners auto-submit on Enter. All lookups enforce full server validation.</span>
        </div>
        <div class="cvms-field" style="margin-bottom: var(--space-4);">
          <label class="cvms-label" for="scan-input-mode">Scan Source</label>
          <select class="cvms-select" id="scan-input-mode">
            <option value="USB_SCANNER">USB Hardware QR Scanner</option>
            <option value="MANUAL_PASS_NO">Manual Pass Number Entry</option>
            <option value="CAMERA">Camera Token Paste</option>
          </select>
        </div>
        <button type="submit" id="btn-validate-token" class="cvms-btn cvms-btn--primary" style="width:100%;">Validate Pass via Server</button>
      </form>
    </div>
  </section>

  <!-- Verified Visitor Identity & Entry/Exit Panel (M-10 / M-11) -->
  <section id="scan-dossier-panel" class="is-hidden">
    <div id="gate-direction-banner" class="gate-banner gate-banner--in">
      <div>
        <span id="dir-badge" class="cvms-badge cvms-badge--success" style="margin-bottom:6px;">PASS VALID</span>
        <h2 id="dir-heading" style="margin:0; font-size: var(--text-h1);">ELIGIBLE FOR CAMPUS ENTRY (IN)</h2>
        <div id="dir-subtext" style="font-size:var(--text-sm); margin-top:4px;"></div>
      </div>
      <span id="dossier-pass-no" class="mono" style="font-weight:700; font-size:1.15rem;"></span>
    </div>

    <div class="grid-2" style="gap: var(--space-6);">
      <div class="cvms-card">
        <div class="cvms-card__header">
          <h3 class="cvms-card__title">Visitor Identity Details</h3>
          <span id="dossier-case-badge" class="cvms-badge cvms-badge--neutral">Case Status</span>
        </div>
        <div class="pass-meta-grid">
          <div><div class="meta-label">Pass Holder Name</div><div class="meta-val" id="d-visitor-name">—</div></div>
          <div><div class="meta-label">Masked Gov ID</div><div class="meta-val mono" id="d-masked-id">—</div></div>
          <div><div class="meta-label">Category &amp; Purpose</div><div class="meta-val" id="d-cat-purpose">—</div></div>
          <div><div class="meta-label">Gender / DOB</div><div class="meta-val" id="d-gender-dob">—</div></div>
          <div><div class="meta-label">Valid Date &amp; Window</div><div class="meta-val mono" id="d-valid-window">—</div></div>
          <div><div class="meta-label">Case / App Reference</div><div class="meta-val" id="d-case-ref">—</div></div>
        </div>
        <div id="d-open-entry-box" class="cvms-alert cvms-alert--info is-hidden" style="margin-top: var(--space-4);">
          <div>
            <span class="cvms-alert__title">Open Entry Record Found</span>
            Entered <strong id="d-entry-gate">—</strong> at <span class="mono" id="d-entry-at">—</span> · Duration Inside: <strong id="d-duration">—</strong>
          </div>
        </div>
      </div>

      <div class="cvms-card">
        <div class="cvms-card__header"><h3 class="cvms-card__title" id="confirm-panel-title">Identity Verification &amp; Confirmation</h3></div>
        <label class="cvms-check" for="chk-id-verified" style="margin-bottom: var(--space-4);">
          <input type="checkbox" id="chk-id-verified">
          <span style="font-size: var(--text-sm);">
            <strong>I have physically verified</strong> that the visitor presenting this pass matches <strong id="confirm-holder-echo">the visitor</strong> and their original government photo ID. <span class="cvms-required">*</span>
          </span>
        </label>

        <div class="cvms-field" style="margin-bottom: var(--space-4);">
          <label class="cvms-label" for="gate-remarks">Optional Gate Remarks</label>
          <input class="cvms-input" type="text" id="gate-remarks" placeholder="Optional officer note">
        </div>

        <div style="display:flex; flex-direction:column; gap: var(--space-3);">
          <button type="button" id="btn-confirm-movement" class="cvms-btn cvms-btn--success cvms-btn--gate" disabled>CONFIRM ENTRY (IN)</button>
          <button type="button" id="btn-toggle-reject" class="cvms-btn cvms-btn--danger-outline">Reject — Identity Mismatch / Security Discrepancy</button>
        </div>

        <div id="reject-reason-box" class="is-hidden" style="margin-top: var(--space-4); padding-top: var(--space-4); border-top: 1px solid var(--border-subtle);">
          <div class="cvms-field" style="margin-bottom: var(--space-3);">
            <label class="cvms-label" for="reject-reason-input">Mandatory Rejection / Discrepancy Reason <span class="cvms-required">*</span></label>
            <input class="cvms-input" type="text" id="reject-reason-input" placeholder="e.g., Photo on physical Aadhaar does not match bearer">
          </div>
          <button type="button" id="btn-submit-reject" class="cvms-btn cvms-btn--danger">Submit Rejection / Flag Incident</button>
        </div>
      </div>
    </div>

    <div style="margin-top: var(--space-4);">
      <button type="button" id="btn-cancel-dossier" class="cvms-btn cvms-btn--secondary">Cancel / Scan Another Pass</button>
    </div>
  </section>

  <!-- Invalid / Expired / Cancelled / Error Panel -->
  <section id="scan-rejected-panel" class="is-hidden">
    <div class="gate-banner gate-banner--invalid">
      <div>
        <span id="rej-code-badge" class="cvms-badge cvms-badge--danger" style="margin-bottom:6px;">PASS_REJECTED</span>
        <h2 style="margin:0; font-size: var(--text-h1);">PASS REJECTED — DO NOT ADMIT / CONFIRM</h2>
      </div>
    </div>
    <div class="cvms-card">
      <p id="rej-reason-text" style="margin-top:0; font-weight:600;"></p>
      <p style="font-size: var(--text-sm); color: var(--color-slate-600);">This validation failure has been logged cleanly in scan history.</p>
      <div style="display:flex; gap:var(--space-3); flex-wrap:wrap;">
        <button type="button" id="btn-next-from-rej" class="cvms-btn cvms-btn--primary cvms-btn--gate">Scan Next Visitor</button>
        <a href="<?= Security::escape($base . '/police/scan-history.php') ?>" class="cvms-btn cvms-btn--secondary">View My Scan History (M-12)</a>
      </div>
    </div>
  </section>

  <!-- Confirmed Movement Outcome Panel -->
  <section id="scan-confirmed-panel" class="is-hidden">
    <div id="conf-card" class="cvms-card cvms-card--status-success" style="text-align:center; padding: var(--space-8) var(--space-6);">
      <span id="conf-badge" class="cvms-badge cvms-badge--success" style="margin-bottom: var(--space-3);">CONFIRMED</span>
      <h2 id="conf-title" style="margin:0 0 var(--space-2);">MOVEMENT CONFIRMED</h2>
      <p id="conf-detail" style="color: var(--color-slate-700); max-width:560px; margin:0 auto var(--space-5);"></p>
      <div style="display:flex; justify-content:center; gap:var(--space-3); flex-wrap:wrap;">
        <button type="button" id="btn-next-from-conf" class="cvms-btn cvms-btn--primary cvms-btn--gate">Scan Next Visitor</button>
        <a href="<?= Security::escape($base . '/police/scan-history.php') ?>" class="cvms-btn cvms-btn--secondary">View My Scan History (M-12)</a>
      </div>
    </div>
  </section>
</main>
<?php
    Layout::renderFooter($base . '/assets', ['js/police.js']);
} catch (AuthException $ae) {
    $base = isset($c['config']) ? Security::baseUrl($c['config']) : '..';
    View::renderAccessDenied($ae, $base . '/police/login.php', $base . '/index.php');
} catch (Throwable $e) {
    $debug = isset($c['config']['app']['debug']) ? (bool) $c['config']['app']['debug'] : false;
    View::renderFatalError($e, $debug, '../index.php');
}
