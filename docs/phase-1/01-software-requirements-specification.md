# Deliverable 1: Complete Software Requirements Specification (SRS)
## Court Visitor Management System — Phase 1 Documentation

**Document ID:** `CVMS-P1-DEL-01`  
**Phase:** Phase 1 — Requirements Analysis & Finalization  
**Status:** Draft for Stakeholder / Mentor Review (STOP GATE before Phase 2)  
**Target Stack:** HTML5 / CSS3 / JavaScript (Frontend) · PHP (Backend) · PostgreSQL (Database) · Windows 11 / XAMPP / pgAdmin  

---

## 1. Purpose and Scope

### 1.1 Document Purpose
This Software Requirements Specification (SRS) defines the complete functional, non-functional, operational, security, and architectural requirements for the **Court Visitor Management System (CVMS)**. It serves as the authoritative Phase 1 baseline across all **28 modules (`M-1` through `M-28`)** prior to database creation, UI/UX design, or application programming.

### 1.2 Project Scope — Campus-Level Boundary
The Court Visitor Management System digitally manages the registration, document processing, pass issuance, gate verification, campus entry/exit movement tracking, and administrative monitoring of visitors entering and leaving a **court campus**.

**Critical Scope Boundary (Finalized):**
- **Campus-Level Tracking Only:** The system tracks visitor entry **into** and exit **from** the overall court campus perimeter gates.
- **Out of Scope — Intra-Campus Movement:** The system **does not** track, log, or monitor visitor movement between individual courtrooms, chambers, floors, or departments inside the campus.
- **No Unapproved Stack Additions:** No external web frameworks, SPA frameworks, or alternative backend languages may be introduced without documented necessity and explicit approval.

---

## 2. System Context and Three Portals

The system is organized into **three user-facing portals** supported by **six core backend services**:

1. **Visitor Portal (`M-1` to `M-7`)**  
   Public-facing interface enabling visitors (or applicants acting on behalf of incapacitated/arrested litigants) to select their visitor category, submit personal and case details, upload compulsory government-issued supporting documents, review OCR-extracted metadata, track approval-gated applications, and obtain/download QR-enabled visitor passes.
2. **Police Portal (`M-8` to `M-12`)**  
   Authenticated gate-operations interface for authorized court security/police officers (whose accounts require Admin verification before activation) to log in, scan visitor QR passes, verify visitor identity against official records, confirm campus `IN` and `OUT` movements, prevent duplicate/invalid entries, and review their own personal scan history.
3. **Admin Portal (`M-13` to `M-22`)**  
   Role-restricted administrative and oversight interface for court administrators to monitor real-time campus occupancy, manage visitor records and approval queues, correct missing `OUT` records with mandatory audit logging, inspect entry/exit logs and all police officers' scan histories, govern uploaded supporting documents, verify/approve employee and police registrations, generate reports/analytics, inspect immutable audit logs, and configure system rules (including provisional `M-6` pass rules).
4. **Backend and Core Services (`M-23` to `M-28`)**  
   Shared modular PHP service layer managing authentication & RBAC (`M-23`), authorized court CNR case data integration with controlled manual fallback (`M-24`), OCR document processing (`M-25`), cryptographic QR generation & atomic gate state validation (`M-26`), notification delivery (`M-27`), and PostgreSQL persistence & platform security (`M-28`).

---

## 3. Complete 28-Module Inventory

| Layer / Portal | Module ID | Module Name | Detailed Spec File |
| :--- | :--- | :--- | :--- |
| **Visitor Portal** | `M-1` | Home Page | [02a-modules-visitor-portal-m1-to-m7.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/02a-modules-visitor-portal-m1-to-m7.md) |
| **Visitor Portal** | `M-2` | Visitor Category Selection | [02a-modules-visitor-portal-m1-to-m7.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/02a-modules-visitor-portal-m1-to-m7.md) |
| **Visitor Portal** | `M-3` | Litigant Registration | [02a-modules-visitor-portal-m1-to-m7.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/02a-modules-visitor-portal-m1-to-m7.md) |
| **Visitor Portal** | `M-4` | Others Registration | [02a-modules-visitor-portal-m1-to-m7.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/02a-modules-visitor-portal-m1-to-m7.md) |
| **Visitor Portal** | `M-5` | Document Upload and OCR | [02a-modules-visitor-portal-m1-to-m7.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/02a-modules-visitor-portal-m1-to-m7.md) |
| **Visitor Portal** | `M-6` | Visitor Pass Generation *(Pending Mentor Decision)* | [02a-modules-visitor-portal-m1-to-m7.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/02a-modules-visitor-portal-m1-to-m7.md) |
| **Visitor Portal** | `M-7` | Application Tracking | [02a-modules-visitor-portal-m1-to-m7.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/02a-modules-visitor-portal-m1-to-m7.md) |
| **Police Portal** | `M-8` | Police Login and Account Management | [02b-modules-police-portal-m8-to-m12.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/02b-modules-police-portal-m8-to-m12.md) |
| **Police Portal** | `M-9` | QR Scanner | [02b-modules-police-portal-m8-to-m12.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/02b-modules-police-portal-m8-to-m12.md) |
| **Police Portal** | `M-10` | Entry Verification | [02b-modules-police-portal-m8-to-m12.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/02b-modules-police-portal-m8-to-m12.md) |
| **Police Portal** | `M-11` | Exit Verification | [02b-modules-police-portal-m8-to-m12.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/02b-modules-police-portal-m8-to-m12.md) |
| **Police Portal** | `M-12` | Police Scan History | [02b-modules-police-portal-m8-to-m12.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/02b-modules-police-portal-m8-to-m12.md) |
| **Admin Portal** | `M-13` | Admin Dashboard | [02c-modules-admin-portal-m13-to-m22.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/02c-modules-admin-portal-m13-to-m22.md) |
| **Admin Portal** | `M-14` | Visitor Management | [02c-modules-admin-portal-m13-to-m22.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/02c-modules-admin-portal-m13-to-m22.md) |
| **Admin Portal** | `M-15` | Live Visitor Monitoring | [02c-modules-admin-portal-m13-to-m22.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/02c-modules-admin-portal-m13-to-m22.md) |
| **Admin Portal** | `M-16` | Entry and Exit Records | [02c-modules-admin-portal-m13-to-m22.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/02c-modules-admin-portal-m13-to-m22.md) |
| **Admin Portal** | `M-17` | Document Management | [02c-modules-admin-portal-m13-to-m22.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/02c-modules-admin-portal-m13-to-m22.md) |
| **Admin Portal** | `M-18` | Employee Management | [02c-modules-admin-portal-m13-to-m22.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/02c-modules-admin-portal-m13-to-m22.md) |
| **Admin Portal** | `M-19` | Police Management | [02c-modules-admin-portal-m13-to-m22.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/02c-modules-admin-portal-m13-to-m22.md) |
| **Admin Portal** | `M-20` | Reports and Analytics | [02c-modules-admin-portal-m13-to-m22.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/02c-modules-admin-portal-m13-to-m22.md) |
| **Admin Portal** | `M-21` | Audit Logs | [02c-modules-admin-portal-m13-to-m22.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/02c-modules-admin-portal-m13-to-m22.md) |
| **Admin Portal** | `M-22` | System Settings | [02c-modules-admin-portal-m13-to-m22.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/02c-modules-admin-portal-m13-to-m22.md) |
| **Backend & Core** | `M-23` | Authentication and Role Management | [02d-modules-backend-core-m23-to-m28.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/02d-modules-backend-core-m23-to-m28.md) |
| **Backend & Core** | `M-24` | Case Information Integration | [02d-modules-backend-core-m23-to-m28.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/02d-modules-backend-core-m23-to-m28.md) |
| **Backend & Core** | `M-25` | OCR Processing Engine | [02d-modules-backend-core-m23-to-m28.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/02d-modules-backend-core-m23-to-m28.md) |
| **Backend & Core** | `M-26` | QR Generation and Validation Engine | [02d-modules-backend-core-m23-to-m28.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/02d-modules-backend-core-m23-to-m28.md) |
| **Backend & Core** | `M-27` | Notification System | [02d-modules-backend-core-m23-to-m28.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/02d-modules-backend-core-m23-to-m28.md) |
| **Backend & Core** | `M-28` | Database and Security Management | [02d-modules-backend-core-m23-to-m28.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/02d-modules-backend-core-m23-to-m28.md) |

---

## 4. Technology Stack and Architectural Constraints

| Layer | Mandated Technology | Environment & Architectural Notes |
| :--- | :--- | :--- |
| **Frontend** | HTML5, CSS3, Vanilla JavaScript | Standards-compliant semantic HTML5, responsive CSS3, modular ES6+ JS (`fetch` API for async CNR lookup, OCR preview, QR scan submission, dashboard polling). No external SPA frameworks without explicit approval. |
| **Backend** | PHP (on Apache / XAMPP) | Layered modular PHP architecture (Routing/Controllers -> Request Validators -> Domain Services -> PostgreSQL Repositories). Requires `pdo_pgsql` / `pgsql`, `openssl`, `fileinfo`, `gd`/`imagick` extensions enabled in XAMPP `php.ini`. |
| **Database** | PostgreSQL (administered via pgAdmin) | Normalized relational schema with ACID transactions, row-level locking (`FOR UPDATE`) for concurrent gate scans, strict foreign keys, check constraints, and append-only audit privileges. |
| **Operating Environment** | Windows 11, XAMPP, PostgreSQL, pgAdmin | Local Windows filesystem storage outside Apache `htdocs` webroot for uploaded supporting documents; local/configured external endpoints for CNR (`M-24`), OCR (`M-25`), and Notifications (`M-27`). |

> [!NOTE]
> **Pending Stack Clarifications (No unapproved languages/frameworks introduced):**  
> Selection of specific PHP-compatible libraries/tools for `M-25` (OCR engine — e.g., local Tesseract OCR binary invoked safely via PHP vs. authorized cloud OCR API) and `M-26` / `M-9` (server-side QR image rendering in PHP + client-side browser camera QR decoding in JS) requires mentor/stakeholder confirmation in [Deliverable 13](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/13-decisions-and-clarifications.md).

---

## 5. User Personas and Stakeholders

1. **Litigant (Self-Applicant):** Party to a case entering campus for a scheduled case hearing, advocate meeting, or other legitimate court-related task.
2. **On-Behalf Applicant (Proxy Applicant):** Authorized representative/family member submitting an application when the actual litigant is arrested, incapacitated, or otherwise unable to register personally. System maintains distinct Applicant and Actual Litigant data records.
3. **Others — General Categories:**
   - **Witness:** Individual appearing to give testimony.
   - **Witness Companion:** Individual accompanying a witness.
   - **Police (Campus Visitor):** Visiting police personnel entering the court campus for case/duty business (distinct from gate-duty Police Portal users).
   - **Court Attendee:** Other legitimate court campus attendees not categorized as litigant/witness/observer.
4. **Others — Court Proceedings Observer:** Member of the public/press/student/observer wishing to observe ongoing court proceedings; requires mandatory purpose, relevant case details, and mandatory Admin approval prior to pass issuance.
5. **Gate Police Officer (Police Portal User):** Court perimeter security officer verifying visitor identity and scanning QR passes at entry and exit gates; account requires Admin approval before activation.
6. **Court Employee (Employee Portal/Registration Subject):** Staff member registering with an original organizational authorization document requiring manual Admin verification and approval; post-activation system permissions are flagged for clarification (`Q-005`).
7. **System Administrator (Admin Portal User):** Authorized court system administrator overseeing operations, approvals, live occupancy corrections, documents, police/employee accounts, audit logs, reports, and system settings.
8. **External Data / Service Providers:** Authorized Court CNR Data Source (`M-24`), OCR Processing Service/Engine (`M-25`), Notification Gateway (`M-27`).

---

## 6. High-Level Architectural Principles

1. **Strict Separation of Verified vs. Unverified Data:** Official CNR data (`M-24`) is cryptographically/flag-marked as verified; manual-fallback case entries and OCR-extracted values (`M-25`) are explicitly flagged as unverified/non-authoritative.
2. **Zero Silent Assumption of Exit:** A visitor remains `INSIDE` campus until an authoritative Police-verified `OUT` scan (`M-11`) or an audit-logged Admin manual correction (`M-15` + `M-21`) closes the open `IN` record.
3. **Aadhaar Data Minimization:** Never retain full 12-digit Aadhaar numbers unnecessarily; prioritize Masked Aadhaar (`M-4`/`M-5`) and enforce non-retention/redaction safeguards.
4. **Least-Privilege Document Access:** Uploaded ID documents reside outside public web roots and are served strictly via authenticated, RBAC-enforced, audit-logged download/preview streams (`M-17`).
5. **Single QR, Authoritative Server-Side State Machine:** One QR pass token serves both entry and exit (`M-10`/`M-11`/`M-26`), with PostgreSQL transactional locks preventing duplicate scans and recording every valid and failed attempt.
6. **Configurable Provisional Logic for `M-6`:** Pass generation workflows and eligibility rules remain rule-driven via `M-22` pending final mentor decisions.

---

## 7. Complete Phase 1 Deliverable Index

| Deliverable # | Title | File |
| :--- | :--- | :--- |
| **1** | Complete Software Requirements Specification (Master SRS) | [01-software-requirements-specification.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/01-software-requirements-specification.md) |
| **2** | Detailed 28-Module Specification (`M-1` through `M-28`) | [02-modules-overview.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/02-modules-overview.md) |
| **3** | Functional Requirements Document (FRD) | [03-functional-requirements.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/03-functional-requirements.md) |
| **4** | Non-Functional Requirements Document (NFRD) | [04-non-functional-requirements.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/04-non-functional-requirements.md) |
| **5** | User-Role Permission Matrix | [05-user-role-permission-matrix.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/05-user-role-permission-matrix.md) |
| **6** | Module Dependency Matrix | [06-module-dependency-matrix.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/06-module-dependency-matrix.md) |
| **7** | Visitor Workflow | [07-visitor-workflow.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/07-visitor-workflow.md) |
| **8** | Police Workflow | [08-police-workflow.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/08-police-workflow.md) |
| **9** | Admin Workflow | [09-admin-workflow.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/09-admin-workflow.md) |
| **10** | Backend Workflow | [10-backend-workflow.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/10-backend-workflow.md) |
| **11** | Business Rules Documentation | [11-business-rules.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/11-business-rules.md) |
| **12** | Exception-Handling Documentation | [12-exception-handling.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/12-exception-handling.md) |
| **13** | Finalized/Pending Decision Register, Pending Mentor Decisions & Clarifying Questions | [13-decisions-and-clarifications.md](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-1/13-decisions-and-clarifications.md) |

---

## 8. System Glossary

- **CNR (Case Number Record):** Unique 16-character alphanumeric identifier assigned to a court case used to query official case metadata (`M-24`).
- **Applicant:** Person submitting the registration form; identical to Actual Visitor in self-applications, distinct in on-behalf applications.
- **Actual Litigant / Visitor:** The litigant or person on whose behalf/identity the court campus visit relates.
- **Reference Number:** Unique tracking identifier generated for applications entering an Admin verification/approval queue (`M-7`).
- **Pass ID / QR Token:** Cryptographically protected identifier embedded in the visitor pass QR code (`M-6`, `M-26`).
- **IN Record:** Confirmed campus perimeter entry event recorded by an authenticated Police officer (`M-10`).
- **OUT Record:** Confirmed campus perimeter exit event recorded by an authenticated Police officer (`M-11`) or authorized Admin correction (`M-15`).
- **Live Occupancy:** Count and roster of visitors having a successful `IN` record with no matching successful `OUT` record.
- **OCR (Optical Character Recognition):** Automated extraction of permitted text fields from uploaded government document images (`M-25`), strictly non-authoritative.
