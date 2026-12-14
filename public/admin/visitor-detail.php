<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use Cvms\Auth\AuthException;
use Cvms\Auth\RbacService;
use Cvms\Core\Csrf;
use Cvms\Core\Layout;
use Cvms\Core\Security;
use Cvms\Core\View;
use Cvms\Integration\CaseLookupResult;

try {
    $c = cvms_container();
    $base = Security::baseUrl($c['config']);

    $user = $c['middleware']->requireAccess(
        [RbacService::ROLE_SUPER_ADMIN, RbacService::ROLE_ADMIN],
        'admin.visitor.manage'
    );

    $appId = trim((string) ($_GET['app_id'] ?? $_POST['app_id'] ?? ''));
    if ($appId === '') {
        header('Location: ' . $base . '/admin/visitors.php', true, 303);
        exit;
    }

    $flash = null;
    $error = null;

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $c['middleware']->requireCsrf($_POST['csrf_token'] ?? null);
        try {
            $action = (string) ($_POST['action'] ?? '');
            if ($action === 'mark_under_verification') {
                $c['visitorApprovals']->markUnderVerification($user, $appId, (string) ($_POST['internal_notes'] ?? ''));
                $flash = 'Application marked UNDER_VERIFICATION.';
            } elseif ($action === 'reverify_cnr') {
                $res = $c['visitorApprovals']->reverifyCnrForApplication($user, $appId);
                if ($res->status === CaseLookupResult::STATUS_FOUND_VERIFIED && $res->isOfficiallyVerified) {
                    $flash = 'Official court CNR verification succeeded (' . $res->caseNumber . ', Hearing: ' . ($res->officialHearingDate ?? 'N/A') . ').';
                } else {
                    $error = 'CNR Re-verification Result (' . $res->status . '): ' . ($res->message ?? 'Case remains unverified.');
                }
            } elseif ($action === 'approve') {
                $res = $c['visitorApprovals']->approveApplication($user, $appId, (string) ($_POST['internal_notes'] ?? ''));
                $flash = !empty($res['pass']['pass_number'])
                    ? ('Application approved and pass ' . $res['pass']['pass_number'] . ' generated automatically.')
                    : 'Application approved.';
            } elseif ($action === 'issue_pass') {
                $res = $c['visitorApprovals']->issuePassForApprovedApplication($user, $appId);
                $flash = 'Pass ' . $res['pass_number'] . ' generated successfully.';
            } elseif ($action === 'reject') {
                $c['visitorApprovals']->rejectApplication(
                    $user,
                    $appId,
                    (string) ($_POST['public_reason'] ?? ''),
                    (string) ($_POST['internal_notes'] ?? '')
                );
                $flash = 'Application rejected cleanly. No visitor pass will be issued.';
            } elseif ($action === 'revoke_pass') {
                $res = $c['visitorApprovals']->revokePass(
                    $user,
                    (string) ($_POST['pass_id'] ?? ''),
                    (string) ($_POST['revocation_reason'] ?? '')
                );
                $flash = 'Pass ' . $res['pass_number'] . ' revoked (' . $res['pass_status'] . ').';
            } elseif ($action === 'reissue_pass') {
                $res = $c['visitorApprovals']->reissuePass(
                    $user,
                    $appId,
                    (string) ($_POST['reissue_reason'] ?? '')
                );
                $flash = 'New pass ' . $res['pass_number'] . ' reissued cleanly (previous pass cancelled).';
            }
        } catch (Throwable $ex) {
            $error = $ex->getMessage();
        }
    }

    $detail = $c['visitorApprovals']->getApplicationDetail($appId);
    $app = $detail['application'];
    $lit = $detail['litigant_details'];
    $oth = $detail['others_details'];
    $case = $detail['case_record'];
    $caseVer = $detail['case_verification'];
    $docs = $detail['documents'];
    $passes = $detail['passes'];

    Layout::renderHead('Visitor Detail ' . $app['reference_number'] . ' (M-14)', $base . '/assets');
    Layout::renderAdminShellStart($user, $base, 'visitors', Csrf::inputField());
?>
<div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:var(--space-3); margin-bottom: var(--space-5);">
  <div>
    <h1 style="margin:0; font-size: var(--text-h1);"><span class="mono"><?= Security::escape((string) $app['reference_number']) ?></span></h1>
    <p style="margin:4px 0 0; color:var(--color-slate-600); font-size:var(--text-sm);">
      <?= Security::escape((string) $app['category_name']) ?> · <?= Security::escape((string) $app['purpose_name']) ?> · Mode: <?= Security::escape((string) $app['application_mode']) ?>
    </p>
  </div>
  <div style="display:flex; gap:var(--space-2); align-items:center;">
    <span class="cvms-badge cvms-badge--info"><?= Security::escape((string) $app['workflow_status']) ?></span>
    <a href="<?= Security::escape($base . '/admin/visitors.php') ?>" class="cvms-btn cvms-btn--secondary cvms-btn--sm">Back to List</a>
  </div>
</div>

<?php if ($flash !== null): ?>
  <div class="cvms-alert cvms-alert--success" style="margin-bottom: var(--space-4);"><?= Security::escape($flash) ?></div>
<?php endif; ?>
<?php if ($error !== null): ?>
  <div class="cvms-alert cvms-alert--danger" style="margin-bottom: var(--space-4);"><?= Security::escape($error) ?></div>
<?php endif; ?>

<div class="grid-2" style="margin-bottom: var(--space-5);">
  <!-- Identity & Applicant Separation -->
  <section class="cvms-card">
    <div class="cvms-card__header"><h2 class="cvms-card__title">Visitor &amp; Applicant Identities</h2></div>
    <div class="pass-meta-grid">
      <div><div class="meta-label">Actual Visitor / Litigant</div><div class="meta-val"><?= Security::escape((string) $app['visitor_name']) ?></div></div>
      <div><div class="meta-label">Visitor Mobile</div><div class="meta-val mono"><?= Security::escape((string) ($app['visitor_mobile'] ?? '—')) ?></div></div>
      <div><div class="meta-label">Pass Holder</div><div class="meta-val"><?= Security::escape((string) $app['pass_holder_name']) ?></div></div>
      <div><div class="meta-label">Pass Holder Masked ID</div><div class="meta-val mono"><?= Security::escape((string) ($app['pass_holder_masked_id'] ?? '—')) ?></div></div>
      <div><div class="meta-label">Applicant (Submitted By)</div><div class="meta-val"><?= Security::escape((string) $app['applicant_name']) ?></div></div>
      <div><div class="meta-label">Applicant Mobile</div><div class="meta-val mono"><?= Security::escape((string) ($app['applicant_mobile'] ?? '—')) ?></div></div>
      <div><div class="meta-label">Requested Visit Date</div><div class="meta-val mono"><?= Security::escape((string) $app['requested_visit_date']) ?></div></div>
      <div><div class="meta-label">Purpose Notes</div><div class="meta-val"><?= Security::escape((string) ($app['purpose_description'] ?? '—')) ?></div></div>
    </div>
    <?php if ($lit !== null): ?>
      <hr style="border:none; border-top:1px solid var(--border-subtle); margin: var(--space-4) 0;">
      <div class="pass-meta-grid">
        <div><div class="meta-label">Party Role</div><div class="meta-val"><?= Security::escape((string) $lit['litigant_party_role']) ?></div></div>
        <div><div class="meta-label">Custody / On-Behalf Reason</div><div class="meta-val"><?= Security::escape((string) ($lit['on_behalf_reason'] ?? 'Self')) ?></div></div>
        <?php if (!empty($lit['advocate_name'])): ?>
          <div><div class="meta-label">Advocate Name</div><div class="meta-val"><?= Security::escape((string) $lit['advocate_name']) ?></div></div>
        <?php endif; ?>
      </div>
    <?php elseif ($oth !== null): ?>
      <hr style="border:none; border-top:1px solid var(--border-subtle); margin: var(--space-4) 0;">
      <div class="pass-meta-grid">
        <?php if (!empty($oth['observer_case_ref'])): ?>
          <div><div class="meta-label">Observer Case Ref</div><div class="meta-val mono"><?= Security::escape((string) $oth['observer_case_ref']) ?></div></div>
          <div><div class="meta-label">Observer Presiding Court</div><div class="meta-val"><?= Security::escape((string) $oth['observer_court_name']) ?></div></div>
        <?php endif; ?>
        <?php if (!empty($oth['primary_witness_name'])): ?>
          <div><div class="meta-label">Primary Witness</div><div class="meta-val"><?= Security::escape((string) $oth['primary_witness_name']) ?></div></div>
        <?php endif; ?>
        <?php if (!empty($oth['visiting_police_badge_no'])): ?>
          <div><div class="meta-label">Police Badge / Unit</div><div class="meta-val"><?= Security::escape((string) $oth['visiting_police_badge_no'] . ' · ' . (string) $oth['visiting_police_unit']) ?></div></div>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </section>

  <!-- Case Verification & Supporting Document Inspection -->
  <section class="cvms-card">
    <div class="cvms-card__header">
      <h2 class="cvms-card__title">Case Verification &amp; Supporting Documents</h2>
      <span class="cvms-badge <?= Security::escape($caseVer['badge']) ?>"><?= Security::escape($caseVer['label']) ?></span>
    </div>

    <?php if ($case !== null): ?>
      <div class="pass-meta-grid" style="margin-bottom: var(--space-4);">
        <div><div class="meta-label">CNR Number</div><div class="meta-val mono"><?= Security::escape((string) ($case['cnr_number'] ?? '—')) ?></div></div>
        <div><div class="meta-label">Lookup Source</div><div class="meta-val"><?= Security::escape((string) $case['lookup_outcome']) ?></div></div>
        <?php if (!empty($case['is_officially_verified'])): ?>
          <div><div class="meta-label">Official Case / Hearing Date</div><div class="meta-val mono"><?= Security::escape((string) ($case['official_case_number'] ?? '') . ' · ' . (string) ($case['official_hearing_date'] ?? 'N/A')) ?></div></div>
          <div><div class="meta-label">Official Court / Status</div><div class="meta-val"><?= Security::escape((string) ($case['official_court_name'] ?? '') . ' (' . (string) ($case['official_case_status'] ?? '') . ')') ?></div></div>
        <?php else: ?>
          <div><div class="meta-label">Manual Case (Unverified)</div><div class="meta-val"><?= Security::escape((string) ($case['manual_case_number'] ?? '—')) ?></div></div>
          <div><div class="meta-label">Manual Hearing Date (Unverified)</div><div class="meta-val mono"><?= Security::escape((string) ($case['manual_hearing_date'] ?? '—')) ?></div></div>
        <?php endif; ?>
      </div>
      <?php if (!empty($case['cnr_number']) && empty($case['is_officially_verified'])): ?>
        <form method="post" action="" style="margin-bottom: var(--space-4);">
          <?= Csrf::inputField() ?>
          <input type="hidden" name="app_id" value="<?= Security::escape($appId) ?>">
          <button type="submit" name="action" value="reverify_cnr" class="cvms-btn cvms-btn--info cvms-btn--sm">Re-Verify Official CNR (M-24)</button>
        </form>
      <?php endif; ?>
    <?php endif; ?>

    <h3 style="margin:0 0 var(--space-2); font-size: var(--text-label);">Compulsory Supporting Document (M-17)</h3>
    <?php foreach ($docs as $d): ?>
      <div style="padding:var(--space-3); border:1px solid var(--border-subtle); border-radius:var(--radius-md); background:var(--bg-surface-subtle); margin-bottom:var(--space-2);">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:var(--space-2); flex-wrap:wrap;">
          <div>
            <strong><?= Security::escape((string) $d['doc_type_name']) ?></strong>
            <div class="cvms-hint">OCR Status: <?= Security::escape((string) ($d['ocr_status'] ?? 'NONE')) ?> · Auth Proof: FALSE · Corrected: <?= !empty($d['was_manually_corrected']) ? 'YES' : 'NO' ?></div>
          </div>
          <a class="cvms-btn cvms-btn--secondary cvms-btn--sm" target="_blank" href="<?= Security::escape($base . '/admin/document-stream.php?doc_id=' . rawurlencode((string) $d['document_id'])) ?>">Inspect Document</a>
        </div>
      </div>
    <?php endforeach; ?>
  </section>
</div>

<!-- Admin Verification Decisions & Pass Controls -->
<section class="cvms-card" style="margin-bottom: var(--space-5);">
  <div class="cvms-card__header"><h2 class="cvms-card__title">Verification Decisions &amp; Pass Control</h2></div>

  <?php if (in_array((string) $app['workflow_status'], ['SUBMITTED', 'UNDER_VERIFICATION'], true)): ?>
    <div style="display:grid; gap:var(--space-4);">
      <form method="post" action="" style="display:flex; gap:var(--space-3); flex-wrap:wrap; align-items:flex-end;">
        <?= Csrf::inputField() ?>
        <input type="hidden" name="app_id" value="<?= Security::escape($appId) ?>">
        <div class="cvms-field" style="flex:1 1 280px;">
          <label class="cvms-label" for="internal_notes">Internal Verification Notes (Admin Only)</label>
          <input class="cvms-input" type="text" id="internal_notes" name="internal_notes" placeholder="Optional internal remarks">
        </div>
        <?php if ($app['workflow_status'] === 'SUBMITTED'): ?>
          <button type="submit" name="action" value="mark_under_verification" class="cvms-btn cvms-btn--secondary">Mark Under Verification</button>
        <?php endif; ?>
        <button type="submit" name="action" value="approve" class="cvms-btn cvms-btn--success">Approve Application &amp; Generate Pass</button>
      </form>

      <form method="post" action="" style="display:flex; gap:var(--space-3); flex-wrap:wrap; align-items:flex-end; padding-top:var(--space-3); border-top:1px solid var(--border-subtle);">
        <?= Csrf::inputField() ?>
        <input type="hidden" name="app_id" value="<?= Security::escape($appId) ?>">
        <div class="cvms-field" style="flex:1 1 320px;">
          <label class="cvms-label" for="public_reason">Public Rejection Reason (Mandatory, shown on M-7)</label>
          <input class="cvms-input" type="text" id="public_reason" name="public_reason" placeholder="Enter clear rejection reason (min 5 chars)">
        </div>
        <button type="submit" name="action" value="reject" class="cvms-btn cvms-btn--danger">Reject Application</button>
      </form>
    </div>
  <?php elseif ($app['workflow_status'] === 'APPROVED' && $passes === []): ?>
    <form method="post" action="">
      <?= Csrf::inputField() ?>
      <input type="hidden" name="app_id" value="<?= Security::escape($appId) ?>">
      <button type="submit" name="action" value="issue_pass" class="cvms-btn cvms-btn--primary">Generate Approved Visitor Pass (M-6)</button>
    </form>
  <?php endif; ?>

  <?php if ($passes !== []): ?>
    <h3 style="margin: var(--space-4) 0 var(--space-2); font-size: var(--text-label);">Issued Passes</h3>
    <div class="cvms-table-wrap" style="margin-bottom: var(--space-4);">
      <table class="cvms-table">
        <thead><tr><th>Pass No</th><th>Validity</th><th>Mode</th><th>Status</th><th>Controls</th></tr></thead>
        <tbody>
          <?php foreach ($passes as $p): ?>
            <tr>
              <td class="mono"><strong><?= Security::escape((string) $p['pass_number']) ?></strong></td>
              <td class="mono"><?= Security::escape((string) $p['valid_from_date'] . ' ' . substr((string) $p['valid_from_time'], 0, 5) . '–' . substr((string) $p['valid_until_time'], 0, 5)) ?></td>
              <td><?= Security::escape((string) $p['issuance_mode']) ?></td>
              <td><span class="cvms-badge <?= $p['effective_status'] === 'ACTIVE' ? 'cvms-badge--success' : 'cvms-badge--danger' ?>"><?= Security::escape((string) $p['effective_status']) ?></span></td>
              <td>
                <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                  <a href="<?= Security::escape($base . '/visitor/pass-view.php?pass_id=' . rawurlencode((string) $p['pass_id'])) ?>" target="_blank" class="cvms-btn cvms-btn--secondary cvms-btn--sm">Preview Pass</a>
                  <?php if ($p['effective_status'] === 'ACTIVE'): ?>
                    <form method="post" action="" style="display:flex; gap:6px; align-items:center;">
                      <?= Csrf::inputField() ?>
                      <input type="hidden" name="app_id" value="<?= Security::escape($appId) ?>">
                      <input type="hidden" name="pass_id" value="<?= Security::escape((string) $p['pass_id']) ?>">
                      <input class="cvms-input" style="min-height:36px; width:190px;" name="revocation_reason" type="text" placeholder="Mandatory revocation reason">
                      <button type="submit" name="action" value="revoke_pass" class="cvms-btn cvms-btn--danger cvms-btn--sm">Revoke</button>
                    </form>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <form method="post" action="" style="display:flex; gap:var(--space-3); flex-wrap:wrap; align-items:flex-end;">
      <?= Csrf::inputField() ?>
      <input type="hidden" name="app_id" value="<?= Security::escape($appId) ?>">
      <div class="cvms-field" style="flex:1 1 280px;">
        <label class="cvms-label" for="reissue_reason">Authorized Pass Reissue Reason (Mandatory — cancels active pass first)</label>
        <input class="cvms-input" type="text" id="reissue_reason" name="reissue_reason" placeholder="Reason for authorized pass reissue">
      </div>
      <button type="submit" name="action" value="reissue_pass" class="cvms-btn cvms-btn--brass cvms-btn--sm">Reissue New Pass</button>
    </form>
  <?php endif; ?>
</section>

<!-- Lifecycle History & Audit Trail -->
<div class="grid-2">
  <section class="cvms-card">
    <div class="cvms-card__header"><h2 class="cvms-card__title">Application Timeline &amp; Download Logs</h2></div>
    <div class="cvms-table-wrap">
      <table class="cvms-table">
        <thead><tr><th>Status</th><th>Notes</th><th>UTC Time</th></tr></thead>
        <tbody>
          <?php foreach ($detail['status_history'] as $sh): ?>
            <tr>
              <td><strong><?= Security::escape((string) $sh['to_status']) ?></strong></td>
              <td><?= Security::escape((string) ($sh['change_note'] ?? '—')) ?></td>
              <td class="mono"><?= Security::escape((string) $sh['changed_at']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php if ($detail['downloads'] !== []): ?>
      <p class="cvms-hint" style="margin-top:var(--space-3);">Recorded pass downloads: <strong><?= count($detail['downloads']) ?></strong></p>
    <?php endif; ?>
  </section>

  <section class="cvms-card">
    <div class="cvms-card__header"><h2 class="cvms-card__title">Relevant Audit Trail (M-21)</h2></div>
    <div class="cvms-table-wrap">
      <table class="cvms-table">
        <thead><tr><th>Action</th><th>Outcome</th><th>UTC Time</th></tr></thead>
        <tbody>
          <?php foreach ($detail['audit_logs'] as $au): ?>
            <tr>
              <td class="mono"><?= Security::escape((string) $au['action_type']) ?></td>
              <td><?= Security::escape((string) $au['outcome']) ?></td>
              <td class="mono"><?= Security::escape((string) $au['occurred_at']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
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
