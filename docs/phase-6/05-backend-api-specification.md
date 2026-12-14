# Phase 6: Backend & Endpoint API Specification

**Document ID:** `CVMS-P6-05`

---

## 1. HTTP Endpoints Added / Updated

| Endpoint | Method | Auth / Ownership Gate | CSRF | Purpose |
|---|---|---|---|---|
| `public/visitor/pass-view.php` | `GET` | Session pass ownership (`_cvms_authorized_passes`) OR Admin RBAC (`admin.visitor.manage`) | N/A (read) | Renders institutional pass card + SVG QR + status badges + print controls |
| `public/visitor/pass-download.php` | `GET` | Session pass ownership OR Admin RBAC (`admin.visitor.manage`) | N/A (binary stream) | Downloads `PDF` (`PassPdfRenderer`) or `PNG_QR` (`QrMatrixEncoder`), logging to `pass_downloads` without regenerating tokens |
| `public/visitor/track.php` | `POST` | Reference No + Registered Mobile match + Rate limit (`25 / 300s`) | Required (`Csrf::verify`) | `M-7` tracking lookup & timeline display + session pass authorization |
| `public/visitor/submission-result.php` | `GET` | Originating registration session (`_cvms_last_submission`) | N/A | Displays generated pass CTAs OR `Verification Pending` / `M-7` instructions |
| `public/admin/visitors.php` | `GET` | Authenticated `ADMIN`/`SUPER_ADMIN` + `admin.visitor.manage` | N/A | `M-14` Application queue, Active Passes view & search |
| `public/admin/visitor-detail.php` | `GET`/`POST` | Authenticated `ADMIN`/`SUPER_ADMIN` + `admin.visitor.manage` | Required (`requireCsrf`) | Full visitor dossier, `mark_under_verification`, `reverify_cnr`, `approve`, `issue_pass`, `reject`, `revoke_pass`, `reissue_pass` |

---

## 2. Internal Backend Service APIs (`src/`)

### `Cvms\Pass\PassGenerationService`
- `issuePassWithinTransaction(string $applicationId, string $issuanceMode, ?string $issuedByUserId = null, bool $allowReissue = false, ?string $reissueReason = null): array`
  - **Trusted Backend Only:** Never directly exposed as a public unauthenticated HTTP endpoint.
  - Performs `FOR UPDATE` row lock, eligibility + document + OCR review + `CASE_HEARING` official verification checks, daily quota check, atomic `daily_counters` pass number minting, and `M-26` QR signing.
- `revokePass(array $adminUser, string $passId, string $reason, string $targetStatus = 'CANCELLED'): array`
- `getPassViewData(string $passId): array`
- `renderPdfDownload(string $passId, string $channel = 'SUBMISSION_SESSION'): array`
- `renderQrPngDownload(string $passId, string $channel = 'SUBMISSION_SESSION'): array`
- `evaluateEffectiveStatus(array $passRow): string`
- `authorizePassInSession(string $passId, string $applicationId): void` / `isPassAuthorizedInSession(string $passId): bool`

### `Cvms\Pass\QrTokenService` & `Cvms\Pass\QrMatrixEncoder`
- `QrTokenService::mintToken(): array` — produces `qr_key_version`, `qr_token_id`, `qr_payload`, `qr_token_hash`.
- `QrTokenService::reconstructTokenPayload(string $keyVersion, string $qrTokenId): string`
- `QrTokenService::verifyTokenPayload(string $rawPayload): ?array` — constant-time signature validation for gate integration.
- `QrMatrixEncoder::encode(string $payload): array`, `toSvg(...)`, `toPngBinary(...)`.

### `Cvms\Admin\VisitorApprovalService`
- `listApplications(string $filter = 'PENDING_APPROVALS', string $search = '', int $limit = 100): array`
- `getApplicationDetail(string $applicationId): array`
- `markUnderVerification(array $adminUser, string $applicationId, string $notes = ''): void`
- `reverifyCnrForApplication(array $adminUser, string $applicationId): CaseLookupResult`
- `approveApplication(array $adminUser, string $applicationId, string $internalNotes = ''): array`
- `issuePassForApprovedApplication(array $adminUser, string $applicationId): array`
- `rejectApplication(array $adminUser, string $applicationId, string $publicReason, string $internalNotes = ''): void`
- `revokePass(array $adminUser, string $passId, string $reason): array`
- `reissuePass(array $adminUser, string $applicationId, string $reason): array`

### `Cvms\Notification\NotificationService`
- `notifyPassGenerated(...)`, `notifyApplicationSubmitted(...)`, `notifyApplicationRejected(...)`, `notifyPassRevoked(...)`
  - Best-effort, masked-recipient logging into `notifications` and `notification_attempts` without blocking caller transactions.
