# Phase 5: CNR Integration (M-24) & OCR Engine (M-25) Contracts

**Purpose:** Document the external integration interfaces implemented without inventing unverified third-party endpoints, API keys, or mock official court data in production code.

---

## 1. M-24 Official Court CNR Integration (`CaseLookupInterface`)

### Interface Contract (`src/Integration/CaseLookupInterface.php`)
- **Method:** `lookupByCnr(string $cnrNumber): CaseLookupResult`
- **DTO Output (`CaseLookupResult`):**
  - `status`: `'FOUND_VERIFIED' | 'NOT_FOUND' | 'SERVICE_UNAVAILABLE' | 'INVALID_CNR_FORMAT'`
  - `cnrNumber`: normalized 16-character alphanumeric CNR (`^[A-Z]{4}[A-Z0-9]{2}[0-9]{6}[0-9]{4}$` / 16 alphanumeric chars)
  - `isOfficiallyVerified`: `bool` (`true` ONLY when `status === 'FOUND_VERIFIED'`)
  - Case fields: `caseNumber`, `caseTitle`, `courtName`, `petitioner`, `respondent`, `caseStage`, `caseStatus`, `officialHearingDate` (`YYYY-MM-DD`), `rawSnapshot` (`array`)

### Production Adapter (`src/Integration/CourtApiCaseLookupAdapter.php`)
- Reads configuration from `config/app.php` (`cnr.api_url`, `cnr.api_key`, `cnr.timeout_seconds`, `cnr.verify_tls`) and database toggle `system_settings['cnr.integration_enabled']`.
- Sends `GET {CNR_API_URL}?cnr={CNR}` with `Authorization: Bearer {CNR_API_KEY}` and `Accept: application/json`.
- Fails closed to `CaseLookupResult::STATUS_UNAVAILABLE` whenever `CNR_API_URL` or `CNR_API_KEY` is unconfigured, TLS fails, HTTP status is `>= 500`, or network timeout expires (`CNR_TIMEOUT_SECONDS`), logging every attempt into PostgreSQL `integration_logs` (`service_name = 'CNR_CASE_API'`).
- Maps HTTP `404` or `{"found": false}` to `CaseLookupResult::STATUS_NOT_FOUND` (blocking manual fallback so invalid CNRs cannot bypass verification).
- Expected HTTP `200` JSON response fields:
  ```json
  {
    "found": true,
    "case_number": "CS/1234/2026",
    "case_title": "Petitioner vs. Respondent",
    "court_name": "Civil Judge Senior Division",
    "petitioner": "Applicant Name",
    "respondent": "Respondent Name",
    "case_stage": "Arguments",
    "case_status": "PENDING",
    "next_hearing_date": "2026-12-20"
  }
  ```

---

## 2. M-25 OCR Processing Engine (`OcrEngineInterface`)

### Interface Contract (`src/Ocr/OcrEngineInterface.php`)
- **Method:** `extract(string $filePath, string $mimeType, string $docTypeCode): OcrExtractionResult`
- **DTO Output (`OcrExtractionResult`):**
  - `ocrStatus`: `'COMPLETED' | 'FAILED' | 'SKIPPED'`
  - `engineName`: string identifier (e.g., `'TESSERACT_WIN'`)
  - `unmaskedAadhaarDetected`: `bool`
  - Masked extracted fields: `extractedName`, `extractedMaskedId`, `extractedDobOrYob`, `extractedGender`, `extractedAddress`
  - `isAuthenticityProof()`: always returns `false`

### Windows 11 Adapter (`src/Ocr/TesseractCliOcrAdapter.php`)
- Resolves binary path from `config['ocr']['tesseract_path']` (`TESSERACT_PATH` env var), falling back to standard Windows locations (`C:\Program Files\Tesseract-OCR\tesseract.exe`, `C:\Program Files (x86)\Tesseract-OCR\tesseract.exe`) or `tesseract` on `PATH`.
- Checks binary existence without invoking shell commands; uses array-argument `proc_open` with strict execution timeout (`OCR_TIMEOUT_SECONDS`) when running on `image/jpeg` or `image/png`.
- Returns `STATUS_SKIPPED` for `application/pdf` (avoiding unconfigured PDF rasterizers) and `STATUS_FAILED` with telemetry logged to `integration_logs` (`service_name = 'OCR_ENGINE'`) if Tesseract is not installed, allowing seamless manual review/entry on the visitor form.

---

## 3. Required External Inputs Before Production Activation

To enable live external CNR verification and local image OCR in production, please confirm:

1. **Official Court CNR / eCourts Integration Details (`M-24`):**
   - Authorized API endpoint URL (`CNR_API_URL`) and authentication mechanism (API key/header/client certificate) (`CNR_API_KEY`).
   - Exact JSON field mapping if your court service schema differs from the adapter contract above (e.g., `next_hearing_date` / `date_next_list`).
2. **Tesseract OCR Installation (`M-25`):**
   - Verified on local environment: `tesseract.exe` is currently not installed on this Windows 11 machine (`C:\Program Files\Tesseract-OCR\tesseract.exe` absent).
   - Provide `TESSERACT_PATH` in `config/.env` once Tesseract OCR for Windows is installed, or confirm manual review without local binary OCR during development.
3. **PostgreSQL Server & `M-6` Policy Decisions:**
   - Install/start PostgreSQL and enable `extension=pdo_pgsql` in `C:\xampp\php\php.ini` to run `database/schema.sql` and live DB integration.
   - Finalize `M-6` mentor rules (`PM-001`–`PM-008`) before Phase 6 begins.
