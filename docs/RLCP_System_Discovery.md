# RLCP System Discovery — Phase 1

**Project:** Web-Based Beneficiary Information and Program Management System for Risen Lord Church Phils., Inc.

**Project root:** `C:\rlcsystem\app`  
**Discovery date:** November 12, 2026 (Asia/Manila)  
**Deliverable:** Evidence collection for Chapters 1–3; this is not the manuscript, a deployment certification, or a usability evaluation.

## 1. Audit boundary and evidence standard

This audit inspected the current working tree, including pre-existing staged, unstaged, and untracked source. Findings describe that snapshot, not only committed HEAD. Existing application changes and architecture artifacts were left in place. The report did not exist when checked before creation; no existing report required a backup.

Evidence was obtained from source files, dependency manifests and installed-package metadata, read-only CLI commands, existing Markdown documentation, and Laravel Boost's schema inspection. No beneficiary rows, photos, account credentials, queue payloads, sessions, or logs were inspected or exported. Database inspection was limited to schema metadata. No data queries, migrations, seeders, package installation, configuration changes, authentication changes, server startup, queue processing, exports, browser form submissions, or test runs were performed. Only this report was authored. Existing diagrams and Word files were inventoried, not generated or revised.

The shell sandbox initially failed to launch. Source inspection continued through approved read-only commands outside the sandbox. `.ai/rules` was absent (`Test-Path .ai/rules` returned false), so there was no index or matching rule set to read or search. Project `AGENTS.md` and the using-superpowers, Laravel, Livewire, Fortify, and verification skill instructions were consulted. Documentation-only work did not require application changes or framework API changes.

### Evidence labels

| Label | Meaning |
| --- | --- |
| **VERIFIED — SOURCE** | A reachable route, handler, policy, view, or supporting implementation was inspected. This does not prove production execution. |
| **VERIFIED — ENVIRONMENT** | A read-only command or connected schema returned the stated metadata during this audit. |
| **DOCUMENTED — NOT REEXECUTED** | An existing repository document describes a procedure or historical result; it was not reproduced here. |
| **DRAFT / PARTIAL** | The implementation explicitly limits the feature, or only part of the proposed capability exists. |
| **NOT FOUND IN INSPECTED IMPLEMENTATION** | No supporting route/schema/implementation was identified in the inspected scope; this does not establish the approved project roadmap. |
| **RESEARCHER INPUT REQUIRED** | Requires organizational confirmation, field evidence, an approved research design, academic sources, or measured results unavailable from code. |

### Read-only verification ledger

| Inspection | Result and limits |
| --- | --- |
| `php -v` | PHP 8.4.25, NTS, Windows x64; Zend OPcache 8.4.25. |
| `composer show --direct` | Confirmed installed direct PHP package versions recorded below. |
| `php -m` | Included `pdo_sqlite`, `sqlite3`, `PDO`, `mbstring`, `openssl`, `ctype`, `filter`, `hash`, `session`, `tokenizer`, `fileinfo`, `dom`, `gd`, `xml`, and `zip`, among others. This is not a fresh-install compatibility test. |
| `php artisan route:list --except-vendor --no-ansi` | Returned 61 routes. Vendor-generated and Livewire-attributed routes require source/vendor inspection beyond this filtered list. |
| `php artisan route:list --only-vendor --path=passkeys --no-ansi` | Returned seven passkey endpoints. |
| `php artisan dev --help --no-ansi`, `php artisan serve --help --no-ansi` | Both commands exist. Neither was started. |
| Boost `database_schema`, full metadata mode | Connected engine is SQLite; 16 tables, columns, unique indexes, and foreign keys inspected without row access. |
| Selected `.env` entries | Only `APP_ENV`, `DB_CONNECTION`, `SESSION_DRIVER`, `QUEUE_CONNECTION`, and `CACHE_STORE` were displayed: local, sqlite, database, database, database. Secrets and full configuration were not displayed. Source selections alone do not prove all effective cached settings. |
| Installed JS package metadata | Exact installed versions and Node engine declarations read from selected `node_modules/*/package.json` files; no install or build. |
| `Get-Command node,npm,composer,php` | PHP and Composer resolve through Herd wrappers. Node/npm were not resolved by that shell; their active CLI versions remain unverified. |
| Source and Markdown searches | Inventoried `app`, `routes`, migrations, views, tests, scripts, and docs; searched academic terms including FDD, related studies, interviews, and SUS. No complete academic evidence set was identified. |

Source references below are relative to the project root. A path plus a method/scope/route name is the code locator; short excerpts describe inspected code rather than example production records.

## 2. Verified system findings: overview and implementation status

### 2.1 Purpose, users, and boundary

**VERIFIED — SOURCE:** The application maintains beneficiary profiles, staff assignments, program activities, attendance, assistance releases, and reports. Its intended organizational identity is RLCP. Evidence: `README.md` overview; `routes/web.php`; `app/Models/Beneficiary.php`; `app/Http/Controllers/{BeneficiaryController,ProgramActivityController,AssistanceTransactionController,ReportController}.php`.

The principal operational users are a **Project Director** and **verified, approved Caseworkers**. Public visitors can view informational pages and begin staff onboarding. Pending/rejected Caseworkers have restricted account functions. Beneficiaries and guardians are represented in beneficiary records; they are not implemented login roles. Evidence: `app/Models/User.php::{isProjectDirector,isCaseworker,isEligibleCaseworker,canAccessStaff}` checks `project_director`, `caseworker`, verified email, and approval; `Beneficiary.php` extends `Model`, while `User.php` extends `Authenticatable`; `routes/web.php` separates public, guest-registration, and staff routes.

The system supports operational record keeping. Code alone does not establish RLCP's previous manual process, number of beneficiaries, staffing levels, official program eligibility, service effectiveness, or measured time savings. Those facts are **RESEARCHER INPUT REQUIRED**.

### 2.2 Module status matrix

| Module | Status | Verified behavior and code evidence |
| --- | --- | --- |
| Public information | Implemented pages; content approval unverified | `routes/web.php`: `Route::view` for `/`, `/about`, `/programs`, `/community/activities`; views in `resources/views/welcome.blade.php` and `resources/views/public/`. Page presence does not authenticate organizational claims. |
| Family/program application | **DRAFT / PARTIAL** | `resources/views/public/application.blade.php:37` labels applications not open; line 40 states no intake endpoint; `resources/js/public-application.js::initializeApplicationDraft` prevents submission, validates sample fields, resets them, and reports nothing submitted/saved/emailed. Only GET `/application` exists. |
| Staff onboarding | Implemented in source | Custom `RegistrationController` plus `EmailRegistrationService`: email request, eight-digit code or token verification, name/password completion, pending Caseworker creation. Fortify's default registration is disabled in `config/fortify.php`. |
| Director account review | Implemented in source | `AccountRequestController::{index,review}`, `ReviewCaseworkerAccount::execute`, `UserPolicy::reviewAccountRequests`: approve/reject pending Caseworkers with confirmation; rejection requires a reason. |
| Direct creation of Caseworker by Director | Disabled/inert code remains | `UserPolicy::createCaseworker` returns `false`; `CaseworkerController::store` exists but is not referenced by current web routes. File presence is not an available workflow. |
| Beneficiary registry | Implemented in source | `BeneficiaryController::{index,create,store,edit,update,show}`: search, status/caseworker filters, profiles, private photos, histories; paginated results. Director alone creates records. |
| Caseload assignment | Implemented in source | `BeneficiaryCaseworkerAssignmentController::__invoke`: assign/reassign/unassign up to 100 selected nonarchived records to an eligible Caseworker; transaction and notifications. `MyCaseloadController::index` and `CaseworkerCaseload::summary` provide personal lists/summaries. |
| Archive and restore | Implemented in source | `Beneficiary` uses `SoftDeletes`; single and bulk archive/restore handlers; `BeneficiaryPolicy::forceDelete` always returns false. No separate archive table or permanent-delete workflow identified. |
| Program activity management | Implemented in source | `ProgramActivityController::{index,create,store,edit,update}`; both operational roles manage shared activity definitions. Development areas: physical, cognitive, socio_emotional, spiritual. No activity-delete route identified. |
| Manual attendance | Implemented in source | `ActivityAttendanceController::store`: active, visible beneficiary by business ID; UTC check-in and authenticated recorder; composite uniqueness prevents duplicate activity-beneficiary attendance. |
| NFC UID attendance | **DRAFT / PARTIAL hardware integration** | `NfcAttendanceController::store` persists `source => 'nfc_test'`; `resources/js/attendance-workspace.js:488` describes future reader adapters. UID-based application behavior exists; physical-device validation and production `nfc` recording are not established. |
| NFC card management/lookup | Implemented application logic | `BeneficiaryNfcController::{check,update,destroy}`, `NfcLookupController::lookup`, `NfcCardUid`: normalize, validate, check ownership, link, confirm replacement, unlink, and scoped lookup. No card writing or public identity verification endpoint identified. |
| Assistance releases | Implemented in source | `AssistanceTransactionController::{create,store}`: active authorized beneficiary, category/item/quantity/date/notes, recorder, idempotent submission token. No assistance edit/delete route identified. |
| Reporting | Implemented in source | `ReportController::index`, `ReportExportController::__invoke`, `ReportPdfExportController::__invoke`, `ActivityAttendanceExportController::__invoke`: date-filtered attendance/assistance reporting, CSV and PDF, and per-activity CSV. |
| Notifications | Implemented in source | `AccountNotificationService`, `AccountNotification::scopeForRecipient`, `AccountNotificationController`: stored account/assignment notices and recipient-scoped unread/read endpoints. Verification jobs and decision mail support asynchronous delivery. Actual current delivery not tested. |
| Profile/security/appearance | Implemented in source | `routes/settings.php`, `app/Livewire/Settings/`, matching views; Fortify enables password reset, email verification, 2FA, and passkeys. `Profile` includes an own-account deletion component when allowed by its view condition. No auth changes made. |
| Inventory, payment gateway, donor accounting, offline synchronization, beneficiary self-service | Not found in inspected implementation | Current `routes/web.php`, models, and 16-table schema contain no dedicated implementations for these capabilities. They must not be described as delivered modules. Their planned status is **RESEARCHER INPUT REQUIRED**. |

### 2.3 Scope and concrete limitations

- **Record scope:** a Caseworker sees currently assigned, nonarchived beneficiaries, including active/inactive records. Operational releases/check-ins additionally require active status. Do not equate `status = inactive` with soft archive. Evidence: `Beneficiary::scopeVisibleTo`, `BeneficiaryPolicy::view`, `AssistanceTransactionController::store`, `ActivityAttendanceController::store`.
- **Assignment scope changes over time:** historical transaction access follows current beneficiary assignment, not `recorded_by`. Directors retain historical rows including archived beneficiaries. Evidence: `ActivityAttendance::scopeVisibleTo` and `AssistanceTransaction::scopeVisibleTo`; both return an unrestricted query for eligible Directors and otherwise scope through the beneficiary.
- **Independent operations:** assistance has no activity/attendance prerequisite or foreign key to attendance. Its controller authorizes beneficiary update and active status directly. Evidence: `AssistanceTransactionController::store`; assistance migration and connected schema.
- **Reporting limits:** PDF fetches up to 1,001 rows and rejects more than 1,000; it directs the user to a shorter date range or CSV. CSV uses descending timestamp/id batches of 200. Evidence: `ReportPdfExportController::__invoke`; `app/Support/ExportRows.php::descending`. This is not a measured maximum system capacity.
- **Time handling:** assistance input is interpreted in Asia/Manila and stored as UTC; attendance uses `now('UTC')`; report dates become an inclusive local-day interval expressed as a half-open UTC range. Evidence: the assistance/manual/NFC handlers and report controllers.
- **File limits:** beneficiary photos accept JPG/JPEG/PNG/WebP, maximum 10,240 KB by application validation. Stored on the local disk and served through authorized routes. Evidence: `BeneficiaryController::{store,update}`, `routes/web.php` photo closure, `config/filesystems.php` local root `storage/app/private`.
- **Editing limits:** the beneficiary update validator does not accept assignment, NFC UID, or status changes; assignment and NFC use dedicated handlers, and creation forces `status = active`. The existence of inactive filters/schema values does not establish a routed status-change operation. Evidence: `BeneficiaryController::{store,update,index}`.
- **Mail dependency:** registration delivery requires a functioning database queue worker and permitted transport; log transports are rejected. Source presence does not prove the worker is running, SMTP acceptance, or inbox receipt. Evidence: `EmailRegistrationService::{assertSafeMailTransport,queueVerification,deliverLink}`, `SendRegistrationVerification::__construct`, `docs/local-lan-mail-queue.md`.
- **Research limits:** no load test, measured hardware minimum, organizational impact evaluation, or completed SUS study was established in this phase.

## 3. User roles, permissions, and route restrictions

### 3.1 Layered authorization

1. `bootstrap/app.php` appends `EnsureAccountApproval` to web middleware and replaces the session middleware with `RegistrationSafeSession`. Registration response protection is also configured.
2. Operational routes in `routes/web.php` use `['auth', 'verified', EnsureStaffAccess::class]`. `EnsureStaffAccess::handle` requires `User::canAccessStaff()`.
3. `User::canAccessStaff()` requires a verified email and either the Director role or an eligible Caseworker. `isEligibleCaseworker()` requires role `caseworker`, verified email, and `approval_status = approved`.
4. Controllers enforce `Gate::authorize` for actions; account review routes additionally use `->can('reviewAccountRequests', User::class)`.
5. Query scopes apply record-level restrictions before pagination, suggestions, attendance counts, and exports. See `Beneficiary::scopeVisibleTo`, transaction model scopes, `MyCaseloadController::index`, and report controllers.
6. `AppServiceProvider::boot` registers persistent Livewire middleware for account approval, staff access, verified email, and password confirmation. UI conditions are supported by server checks; hidden buttons alone are not the authorization mechanism.

Pending/rejected Caseworkers are redirected to account status for ordinary blocked pages; JSON/Livewire requests can receive 403. `EnsureAccountApproval::handle` permits a named allowlist for status, own notifications, logout, verification, and security-related actions. Unverified users still face route-level email verification requirements. Security settings require password confirmation. Do not describe pending accounts as having unrestricted settings access.

### 3.2 Effective access matrix

Assume a verified Director or a verified, approved Caseworker. Staff middleware supplements policies that check only role names.

| Action/data | Project Director | Caseworker | Source evidence |
| --- | --- | --- | --- |
| Dashboard | Organization summary | Personal caseload summary and shared upcoming activities | `DashboardController::index` chooses role-specific views. |
| Registry/search | All nonarchived beneficiaries | Own currently assigned nonarchived beneficiaries | `BeneficiaryController::index`; `Beneficiary::scopeVisibleTo`; `BeneficiarySearchController`. |
| My Caseload endpoint | Denied | Own caseload; forged owner filters ignored | `BeneficiaryPolicy::viewMyCaseload`; `MyCaseloadController::index`. |
| Create beneficiary / creation NFC check | Allowed | Denied; create-page GET redirects with explanatory message | `BeneficiaryPolicy::create`; `BeneficiaryController::{create,store}`; `BeneficiaryNfcController::check`. |
| View/edit profile, photo, attendance/assistance history | Any authorized nonarchived beneficiary | Own assigned nonarchived beneficiary | `BeneficiaryPolicy::{view,update}`; `BeneficiaryController::show`; photo route `->can('view', 'beneficiary')`. |
| Assign/reassign/unassign | Allowed | Denied | `BeneficiaryPolicy::assignCaseworker`; assignment controller. |
| Archive/restore and archived photos | Allowed | Denied | `BeneficiaryPolicy::{viewArchived,delete,restore}`; bulk controllers. |
| Permanent deletion | Denied | Denied | `BeneficiaryPolicy::forceDelete` returns false; no route found. |
| Create/edit/view activities | Shared organization-wide definitions | Shared organization-wide definitions | `ProgramActivityPolicy::{viewAny,view,create,update}`; activity controller. |
| Record manual/test-UID attendance | Active authorized beneficiary | Active assigned beneficiary | Activity policy plus beneficiary visibility/view checks in both attendance handlers. |
| View activity attendance and CSV | Organization history, including archived-linked rows | Rows of currently assigned nonarchived beneficiaries | `ActivityAttendance::scopeVisibleTo`; activity workspace and export controllers. |
| Link/replace/unlink NFC | Authorized profile | Own assigned profile | `BeneficiaryNfcController::{update,destroy}` uses beneficiary update gate. |
| NFC lookup | Active authorized record | Active assigned record | `NfcLookupController::lookup`: `visibleTo`, active status, and view gate. |
| Record assistance | Active authorized beneficiary | Active assigned beneficiary | `AssistanceTransactionController::{create,store}`. |
| Reports and CSV/PDF | Organization transaction history | Current assigned nonarchived beneficiaries' transactions | Report controllers and both transaction visibility scopes. |
| Review staff requests | Allowed | Denied | `UserPolicy::reviewAccountRequests`; account review routes/action. |
| Directly create Caseworker | Disabled | Disabled | `UserPolicy::createCaseworker`; no routed controller. |
| Notifications | Own account-request notices | Own decision notices; assignment notices when eligible | `UserPolicy::viewAccountNotifications`; `AccountNotification::scopeForRecipient`; notification controller `owned`. |
| Own profile/security/appearance | Permitted route/feature conditions | Permitted route/feature conditions | `routes/settings.php`; Livewire settings components; account approval allowlist restricts pending/rejected accounts. |

**Important history interpretation:** `recorded_by` preserves attribution; it does not confer continuing access after reassignment. `tests/Feature/AssignedBeneficiaryAccessTest.php::{test_reassignment_and_unassignment_revoke_all_prior_access_on_subsequent_requests,test_reports_csv_and_real_pdf_downloads_only_include_visible_records}` expresses regression expectations. Tests were inspected, not executed here.

## 4. System requirements and installation evidence

### 4.1 Installed and declared software

| Component | Verified value | Evidence / qualification |
| --- | --- | --- |
| PHP | Installed CLI 8.4.25 | `php -v`. Project instructions/README target PHP 8.4; `composer.json` and installed framework declare `^8.3`. Distinguish project target from dependency constraint. |
| Laravel | Installed 13.33.0 | `composer show --direct`; manifest constraint `^13.17`. |
| Livewire / Flux / Blaze | Installed 4.4.6 / 2.20.0 / 1.0.19 | Composer inspection; constraints `^4.1`, `^2.13.1`, `^1.0`. |
| Fortify | Installed 1.40.0 | Composer inspection; constraint `^1.37.2`; `config/fortify.php`. |
| Laravel Dompdf | Installed 3.1.2 | Composer inspection; constraint `^3.1`; PDF controller uses `Pdf::loadView`. |
| PHPUnit / Pint / Larastan | Installed 12.5.36 / 1.32.1 / 3.12.2 | Composer inspection; test/format/static-analysis tooling, not application features. |
| Tailwind CSS / Tailwind Vite plugin | Installed 4.3.3 / 4.3.3 | Respective installed package manifests; root constraints `^4.0.7` / `^4.1.11`. |
| Vite / Vite+ | Installed 8.3.1 / 0.3.0 | Installed manifests; root constraints `^8.0.0` / `0.3.0`. `package.json` scripts are `vp build` and `vp dev`. |
| Laravel Vite plugin / JS passkeys | Installed 3.2.0 / 0.2.0 | Installed manifests; root constraints `^3.1` / `^0.2.0`. |
| Interface | Blade, Livewire, Flux, Alpine-style directives, JavaScript | `resources/views`, `app/Livewire/Settings`, `resources/js/app.js`; no React/Vue/Inertia application layer identified in direct dependencies. |
| Node requirement | Vite: `^20.19.0 || >=22.12.0`; Vite+: `^20.19.0 || ^22.18.0 || >=24.11.0` | Installed package `engines.node`; all installed packages' constraints must be satisfied. This audit did not verify a running Node/npm version. |
| Database | Connected SQLite | Boost schema; selected local `DB_CONNECTION=sqlite`; `config/database.php` defaults to SQLite and `database/database.sqlite` unless overridden. No database file was opened manually. |
| Session/cache/queue selection | Database-backed in local environment selections | Selected `.env` values and config defaults; registration jobs explicitly choose database connection. Full effective runtime config not dumped. |
| Development host | Windows with Herd PHP/Composer wrappers | Environment context and command resolution; repository also contains a Windows LAN queue helper. Does not establish production hosting. |

`vite.config.js` registers app CSS/JS, passkeys, public-home assets, registration assets, Tailwind, and a Bunny Instrument Sans font configuration. `resources/js/app.js` imports attendance, NFC registration, registry, notifications, caseload, registration, and login interaction modules. External font/build connectivity was not tested.

**Configuration discrepancy to resolve:** `.github/workflows/tests.yml` selects PHP 8.3 and Node 22, while the project instructions target PHP 8.4. This is a declared CI configuration, not evidence of a failing or passing CI run. No workflow was changed.

### 4.2 Hardware and supporting software

| Requirement | Evidence-supported statement | Missing validation |
| --- | --- | --- |
| Server/development computer | Must run the project's PHP and JS tooling, SQLite, web process, and queue worker. Windows setup is documented in README and the LAN runbook. | **RESEARCHER INPUT REQUIRED:** actual deployment CPU, RAM, disk, OS edition, storage growth, backup media, and concurrent-user target. No minimum numeric specification is justified by this audit. |
| Client device | Browser-based interface; viewport metadata and existing desktop/mobile/tablet QA artifacts exist under `docs/qa`. | **RESEARCHER INPUT REQUIRED:** approved browser/device support matrix and fresh functional/accessibility results. Existing images were inventoried, not visually revalidated. |
| NFC reader/cards | UID text entry and Enter handling exist in `resources/js/nfc-registration.js:283`; attendance has a future adapter hook and test-UID endpoint. | **RESEARCHER INPUT REQUIRED:** exact reader model, card standard, driver, connection, scanning behavior, accuracy, and acceptance tests. No physical device was inspected. |
| Network | LAN/browser access and a mail transport are described in `docs/local-lan-mail-queue.md` and README. | **RESEARCHER INPUT REQUIRED:** actual network topology, bandwidth, addressing, TLS, remote-access policy, reliability, and internet dependencies. |
| Runtime extensions | Installed PHP has SQLite, file inspection/image/XML, and framework-required extensions; installed `vendor/laravel/framework/composer.json` lists framework requirements. | Fresh-host dependency validation still required; this is not a complete portable extension checklist. |
| Mail and storage | Registration requires a supported mail transport, worker, stable application key, and writable application/cache/storage paths. Photos use private local storage. | Actual delivery readiness, recovery, retention, permissions, backup/restore, and operational ownership require confirmation. |

### 4.3 Installation and startup procedures: verified definitions, not executed

The following sequence is supported by `README.md`, `composer.json`, package scripts, config files, and inspected command help. It is for a **fresh isolated installation**, not an instruction to reinitialize this existing database. No command in this subsection was executed unless listed in the read-only ledger.

1. Obtain the project and use PHP 8.4, Composer, compatible Node/npm, SQLite extensions, and writable `storage/` and `bootstrap/cache/`.
2. Install locked dependencies with `composer install` and `npm ci`.
3. Copy `.env.example` to `.env` only if absent; create `database/database.sqlite` only if needed by the chosen fresh SQLite setup. Generate an application key only for a fresh installation (`php artisan key:generate`). Retain the established key when maintaining an existing installation.
4. Configure application origin, SQLite location, database queue/session/cache settings, and a supported mail service without publishing credentials. `.env.example`'s log mailer is insufficient for this registration service.
5. On that fresh installation only, apply schema using `php artisan migrate --no-interaction`; build assets with `npm run build`. These operations are expressly outside this audit and were not run.
6. README documents separate development terminals for `php artisan serve`, `npm run dev`, and `php artisan queue:work database --queue=default --tries=1`. `composer run dev` delegates to the available `php artisan dev` command. Help confirms command existence, not successful startup or exact combined process readiness.
7. The documented Windows LAN installation instead has `scripts/lan-mail-queue.ps1` lifecycle actions, described in `docs/local-lan-mail-queue.md`. The helper guards worker duplication and depends on a specific temporary PHP runtime. Do not assume that runtime or a running worker exists now; do not run a generic worker alongside it against the same queue.
8. A first verified Director must be provisioned through an administrator-controlled process; public registration creates pending Caseworkers. README supplies no approved first-Director provisioning command/default credential. **RESEARCHER INPUT REQUIRED:** installation owner and reproducible, approved bootstrap procedure.

`composer.json` also defines `composer setup`, which installs packages, creates environment/key as configured, runs `migrate --force`, and builds assets. It was not executed and should not be treated as a harmless discovery command. An end-to-end clean installation, actual server origin, worker lifecycle, and mail receipt remain unverified.

## 5. User manual discovery

Paths below are route templates, not claims that a particular host is currently running. `{beneficiary}` and `{activity}` denote internal route identifiers, not real records. Public staff registration and proposed family enrollment are separate processes.

### 5.1 Pages and navigation

| Page/navigation | Route path or name | Available actions / source |
| --- | --- | --- |
| Public home | `/`, `home` | Informational sections, public navigation, staff login dialog and registration entry; `welcome.blade.php`, `components/public/header.blade.php`, `components/staff-login-dialog.blade.php`. |
| About / Programs / Community Activities | `/about`, `/programs`, `/community/activities` | Public content pages; `routes/web.php` and `resources/views/public/{about,programs,activities}.blade.php`. Do not assume these static routes publish operational activity records. |
| Start an Application | `/application`, `program-application` | Sample-only guardian contact preview; explicitly no intake persistence; public application view and JS. |
| Staff login / recovery | `/login`, password reset and 2FA screens | Fortify view callbacks in `FortifyServiceProvider::configureViews`; `resources/views/livewire/auth/`. No emailed registration code required for ordinary password login. |
| Staff registration | `/register`, `/register/code`, `/register/complete`, `/register/awaiting-approval`; token verification `/register/verify/{token}` | Request email, verify, complete account, await review; registration controller/views. Token route is an alternative verification path. |
| Account status | `/account/status`, `account.status` | Pending/rejected Caseworker state; `AccountStatusController`, `resources/views/account-status.blade.php`. Eligible accounts redirect to dashboard/verification. |
| Dashboard | `/dashboard`, `dashboard` | Director metrics/trend, activities/recent assistance; Caseworker caseload counts/preview; dashboard controller and role-specific views. |
| My Caseload | `/my-caseload`, `my-caseload.index` | Caseworker-only search/status-filtered list; reuses `resources/views/beneficiaries/index.blade.php`. |
| Registry | `/beneficiaries`, `beneficiaries.index` | Beneficiary/caseload tabs, name/ID search, status filter, Director caseworker filter; assignment/archive actions by permission. |
| Create/Edit/Profile | `/beneficiaries/create`, `/beneficiaries/{beneficiary}/edit`, `/beneficiaries/{beneficiary}` | Director creation; authorized editing; personal/guardian/education information, attendance and assistance histories, NFC card controls and assistance dialog; beneficiary views/controller. |
| Archived registry | `/beneficiaries/archived` | Director search and single/bulk restore; `beneficiaries/archived.blade.php`, archive/restore controllers. |
| Attendance | `/attendance` or `/activities/{activity}` | Select activity, source counts, search, manual/Test UID check-in, scanning controls, per-activity CSV; `activities/show.blade.php`, activity/attendance handlers. |
| Manage Activities | `/activities`, `/activities/create`, `/activities/{activity}/edit` | Attendance page links to Manage Activities; create/edit definitions; `ProgramActivityController` and activity views. |
| Assistance form | `/beneficiaries/{beneficiary}/assistance/create` | Standalone form plus profile dialog; `resources/views/assistance/create.blade.php`, beneficiary profile, assistance controller. |
| Reports | `/reports`; `/reports/export/{type}`; `/reports/pdf/{type}` | Date filters, counts, paginated history, attendance/assistance CSV/PDF; `reports/index.blade.php`, report handlers. Export types restricted to attendance/assistance. |
| NFC lookup | `/nfc`, POST `/nfc/lookup` | UID input redirects to authorized active beneficiary profile; `nfc/lookup.blade.php`, lookup controller. |
| Account Requests | `/account-requests` | Director status filters and approve/reject dialogs; account review controller/action/view. |
| Notifications | `account.notifications.*` | Dropdown/unread polling and mark-read/read-all operations, not a separate full page; `components/rlcp-notifications.blade.php`, notification controller/model. |
| Settings | `/settings` redirects to `/settings/profile`; `/settings/security`; `/settings/appearance` | Own profile, password, 2FA/passkeys, appearance; `routes/settings.php`, Livewire classes/views. Pending-account navigation points to security instead of profile. |

Staff sidebar evidence: `resources/views/layouts/app/sidebar.blade.php` links Dashboard, conditional My Caseload, Registry, Attendance, Reports, NFC, conditional Account Requests, and Settings; restricted users see Account status. Attendance links to Manage Activities (`resources/views/activities/show.blade.php:31`). No separate sidebar link is required for every reachable page.

### 5.2 Workflow evidence for later manual writing

| Workflow | Verified sequence and relevant failure/limit |
| --- | --- |
| Register staff | Enter email; request a queued verification message; enter eight-digit code in the requesting browser or follow token verification; enter name/confirmed password; account becomes email-verified, role Caseworker, approval pending; wait for Director decision and then sign in. `RegistrationController::{requestLink,verifyCode,verify,complete}`, `EmailRegistrationService::{requestLink,verifyCode,verify,complete}`. Code/token lifetime 30 minutes; completion session 15 minutes; five code attempts; resend supersedes previous generation. No account auto-approval. |
| Review staff | Director opens Account Requests, chooses status filter, confirms approval or rejection with required rejection reason. Action conditionally updates a pending Caseworker once, saves reviewer/time, stores notice, then queues decision email. Repeated/stale decisions do not overwrite completed review. `ReviewCaseworkerAccount::execute`, `AccountRequestController::review`, `AccountNotificationService::decisionSaved`. |
| Register beneficiary | Director opens Registry/Create; supplies unique business ID, full name and registration date; optional birthdate/contact/education/photo, NFC and eligible caseworker; saves active record, then profile opens. Invalid/duplicate ID/card or ineligible assignment produces validation errors. `BeneficiaryController::{create,store}`. Initial RLCP beneficiary eligibility approval is not an implemented online application process. |
| Manage profile/caseload | Search name/ID and filter; open authorized profile; edit permitted fields. Director selects up to 100 records to assign/reassign/unassign; assignees must be verified approved Caseworkers. Stored assignment notices reflect additions/removals. `BeneficiaryController::{index,edit,update}`, assignment controller and notification service. |
| Archive/restore | Director archives individually or by bulk selection; records are soft deleted; opens Archived Registry to restore. Private archived photos use a separate authorized handler. `BeneficiaryController::{destroy,archived,restore}`, bulk controllers. |
| Define activity | Attendance → Manage Activities → Create/Edit; supply title/date and development area, optional start time/location/description; save returns to attendance workspace. `ProgramActivityController::{store,update}`; activity views. |
| Manual attendance | Select activity; enter business beneficiary ID; active visible beneficiary is authorized; save UTC check-in and authenticated recorder with source manual; repeat yields already-recorded result without replacing original row. `ActivityAttendanceController::store`, unique schema index. |
| UID attendance | Select activity, start scanning/Test UID mode, input UID; normalization and format checks resolve an authorized active record; endpoint creates/reuses attendance pair with source nfc_test. Unknown/inactive/archived/out-of-scope cards fail. `NfcAttendanceController::store`, attendance JS/view. Physical reader acceptance remains unverified. |
| Link/replace/unlink/lookup card | Open authorized profile, validate available card UID, link it; replacement requires confirmation and matching expected previous UID; unlink through dedicated action. NFC lookup normalizes UID and redirects only for an active visible beneficiary. `BeneficiaryNfcController`, `NfcLookupController`, `NfcCardUid`. Archived rows retain UID ownership unless explicitly changed through a valid workflow. |
| Record assistance | Authorized active beneficiary profile → Record Assistance Release (or standalone form); choose education/healthcare/gifts/other, item, integer quantity 1–100000, Philippine date/time, optional notes; save to history. Required UUID submission token permits exact replay; reuse with changed payload is rejected. `AssistanceTransactionController::store`. No attendance prerequisite or inventory deduction. |
| Report/export | Reports → choose start/end dates → review counts/history → CSV or PDF; per-activity attendance also has CSV. Reversed dates fail; default range is current month to today in Manila; PDF >1000 rows fails with guidance. All transaction queries retain role scope. `ReportController`, both report export controllers, activity export controller. No real exports were generated here. |

NFC formats are application-supported identifiers, not a certified hardware standard: `NfcCardUid::normalize` strips spaces/colons/hyphens and uppercases; `formatRules` accepts 10 decimal digits or 8/14/20 hexadecimal characters. Unique UID ownership spans archived records. Evidence: `app/Support/NfcCardUid.php`, NFC migration and connected unique index.

### 5.3 Screenshot collection checklist — not captured in this phase

Use an approved synthetic-data environment when screenshots are authorized. Do not photograph/export real beneficiary information, mail tokens, credentials, or security recovery codes.

| Required screenshot set | Documentation purpose | Existing artifact leads / caveat |
| --- | --- | --- |
| Public home, About, Programs, Community Activities, draft Application; desktop/mobile | Public navigation and explicit draft boundary | `docs/qa/public-homepage/`; images inventoried only. |
| Staff login, registration email/code/completion, awaiting approval, account status | Separate onboarding from ordinary login and family application | `docs/qa/registration-dialog/`; code page/source may be newer than existing images. |
| Director and Caseworker dashboards | Role-specific summary and caseload | `docs/qa/staff-branding/`; revalidate against current source. |
| Director Registry, caseload tab, create/edit, assignment confirmation, archived/restore | Record lifecycle and Director permissions | Beneficiary views and associated browser tests identify capture targets. |
| Caseworker My Caseload and profile with synthetic histories | Assignment-only visibility and permitted actions | `tests/browser/{caseload-layout,assigned-access}.test.mjs` are leads, not current visual results. |
| Activity list/create/edit and attendance empty/selected/manual/duplicate/error/Test UID states | Operational sequence and validation | `resources/views/activities/`; attendance tests and JS. |
| Assistance form, validation, saved history, replay/conflict feedback | Independent assistance recording and duplicate protection | Assistance view, profile dialog, integrity tests. |
| Reports filters/totals, synthetic CSV/PDF example, PDF limit message | Report interpretation and export limits | Report views/controllers; export integrity tests. |
| NFC link/replace/unlink and lookup failure/success | Card lifecycle and scoped lookup | NFC/profile views and NFC tests. |
| Director account review and notification states; settings overview | Staff approval and own-account maintenance | Account request/status views and settings; conceal all secrets. |

Existing `docs/figma/*.svg` and preview files are design drafts, not execution screenshots. `docs/rlcp-branding-review.md` records a browser verification limitation; historical QA artifacts must not be presented as freshly validated evidence for this snapshot.

## 6. System design and architecture evidence

### 6.1 Application structure and package responsibilities

**Architectural interpretation supported by source:** a Laravel monolithic web application using MVC, server-rendered Blade, Livewire settings, Eloquent persistence, policies/scopes, focused actions/services, and asynchronous mail jobs. Calling this a microservices system or a separate SPA/API architecture is unsupported by the inspected project.

| Layer/package | Source paths and concrete responsibility |
| --- | --- |
| Entry/routing/middleware | `artisan`, `bootstrap/app.php`, `routes/web.php`, `routes/settings.php`, `routes/console.php`, `app/Http/Middleware/`: route loading, health path `/up`, session/approval/staff protection. `inspire` is a console command, not a program-management feature. |
| Presentation | `resources/views/{beneficiaries,activities,assistance,reports,nfc,account-requests}`, dashboard/auth/public/settings views and reusable components; `resources/js/` handles client interactions; `resources/css/` and `vite.config.js` bundle UI assets. |
| HTTP orchestration | `app/Http/Controllers/`: beneficiary, assignment/archive, activities/attendance, assistance, reports/exports, onboarding, account review, notification and dashboard requests. |
| Authorization | `app/Policies/{BeneficiaryPolicy,ProgramActivityPolicy,UserPolicy}.php`; user eligibility methods and model visibility scopes. |
| Actions/services | `app/Actions/ReviewCaseworkerAccount.php`; `app/Services/{EmailRegistrationService,AccountNotificationService,CaseworkerCaseload}.php`; focused Fortify reset action. |
| Data/model | `app/Models/{User,Beneficiary,ProgramActivity,ActivityAttendance,AssistanceTransaction,RegistrationRequest,AccountNotification}.php`; migrations implement schema; database roles/relations are not inferred from UI labels alone. |
| Supporting utilities/responses | `app/Support/{NfcCardUid,ExportRows}.php`; `app/Http/Responses/{AttendanceCheckInResponse,ApprovalAwareResponse}.php`. |
| Reactive components | `app/Livewire/Settings/{Profile,Security,Appearance,DeleteUserForm}.php`, `TwoFactor/RecoveryCodes.php`, `app/Livewire/Actions/Logout.php`, corresponding Blade views. Auth view directory names do not by themselves establish Livewire classes. |
| Background/email | `app/Jobs/{SendRegistrationVerification,SkipRegistrationVerification}.php`, `app/Mail/{RegistrationVerificationMail,AccountDecisionMail}.php`; notification service schedules decision mail after commit. |
| Infrastructure/config | `config/{database,queue,filesystems,fortify}.php`, `.env.example`, Composer/npm scripts, `scripts/lan-mail-queue.{ps1,php}`. Configurable drivers are not proof that all supported backends have been tested. |

### 6.2 Database table inventory

All 16 tables below were confirmed by connected schema metadata. Migration paths identify code evidence; field descriptions contain no row values. Domain tables have normal primary keys and timestamps unless noted.

| Table | Purpose and important fields | Migration source |
| --- | --- | --- |
| `users` | Staff identity/authentication: name/email/password, role, approval status/reviewer/time/reason, email verification, 2FA fields | `0001_01_01_000000_create_users_table.php`, `2025_08_14_170933_add_two_factor_columns_to_users_table.php`, `2026_09_29_014405_add_role_to_users_table.php`, `2026_10_08_000001_add_caseworker_approval_fields_to_users_table.php` |
| `beneficiaries` | Internal id; unique business beneficiary_id; name, registration date/status, photo, birthdate/address, guardian/contact, school/grade, deleted_at, NFC UID, caseworker_id | `2026_09_27_122858_create_beneficiaries_table.php`, `2026_09_27_131325_add_profile_fields_to_beneficiaries_table.php`, `2026_09_27_133810_add_personal_details_to_beneficiaries_table.php`, `2026_09_29_011746_add_soft_deletes_to_beneficiaries_table.php`, `2026_09_30_084222_add_nfc_uid_to_beneficiaries_table.php`, `2026_10_07_000001_add_caseworker_id_to_beneficiaries_table.php` |
| `program_activities` | Title, date, optional time, development area, location/description, created_by | `2026_09_29_060908_create_program_activities_table.php` |
| `activity_attendances` | Activity FK, beneficiary FK, checked_in_at, source, recorded_by | `2026_09_29_063658_create_activity_attendances_table.php` |
| `assistance_transactions` | Beneficiary FK, category/item/quantity, released_at/notes, recorded_by, submission_token | `2026_09_29_083019_create_assistance_transactions_table.php`, `2026_10_02_052643_add_submission_token_to_assistance_transactions_table.php` |
| `registration_requests` | Unique email, nullable unique token/session hashes, expiry/verification/completion times | `2026_10_09_000001_create_registration_requests_table.php` |
| `account_notifications` | UUID id, recipient/account FKs, kind/event_key, read_at, assignment added/removed counts | `2026_10_09_000002_create_account_notifications_table.php`, `2026_10_10_000001_add_assignment_counts_to_account_notifications_table.php` |
| `passkeys` | Staff FK, name, unique credential_id, credential data, last_used_at | `2024_01_01_000000_create_passkeys_table.php` |
| `password_reset_tokens` | Email primary key, reset token, created_at | `0001_01_01_000000_create_users_table.php` |
| `sessions` | Session id, nullable indexed user_id, request/session metadata, last_activity | Same users migration; user_id has no declared foreign key in inspected schema. |
| `cache` | Key/value/expiration | `0001_01_01_000001_create_cache_table.php` |
| `cache_locks` | Key/owner/expiration | Same cache migration. |
| `jobs` | Queue payload/reservation/attempt metadata | `0001_01_01_000002_create_jobs_table.php` |
| `job_batches` | Batch counts/options/failure/timing metadata | Same jobs migration. |
| `failed_jobs` | Unique job UUID, connection/queue, payload/exception/failure time | Same jobs migration. |
| `migrations` | Framework migration tracking id/name/batch | Confirmed by connected schema; framework-managed migration repository rather than a domain model/migration of its own. |

Migration filenames in this table are under `database/migrations/`. Sensitive operational columns are described structurally only; their contents were not read.

### 6.3 Relationships, cardinalities, and constraints

| Relationship | Verified implementation and schema behavior |
| --- | --- |
| User → assigned beneficiaries | `User::assignedBeneficiaries` hasMany; `Beneficiary::caseworker` belongsTo through nullable caseworker_id. One user may have zero/many beneficiaries; a beneficiary has zero/one assigned user. FK nulls on user deletion; application logic restricts assignees to eligible Caseworkers. |
| User → created activities | `ProgramActivity::creator` belongsTo users via nullable created_by; FK nulls on user deletion. Inverse model method was not required/found in User. |
| Activity → attendance | `ProgramActivity::attendances` hasMany; `ActivityAttendance::activity` belongsTo via program_activity_id. Required FK restricts deletion. |
| Beneficiary → attendance | `ActivityAttendance::beneficiary` belongsTo withTrashed; beneficiary FK required/restrict-on-delete. Conceptual inverse is one-to-many, but `Beneficiary.php` does not declare an attendance hasMany method; controllers query history explicitly. |
| Beneficiary → assistance | `AssistanceTransaction::beneficiary` belongsTo withTrashed; required FK/restrict-on-delete. Conceptual inverse is one-to-many; no corresponding hasMany method in Beneficiary. |
| User → transaction recorder | Attendance/assistance `recorder` belongsTo through nullable recorded_by; FK nulls on user deletion. Attribution is separate from ownership/access. |
| User → account reviews | Nullable users.approval_reviewed_by references users.id and nulls on delete. This is a schema self-reference, not a declared reviewer relationship method in User. |
| User → account notifications | recipient_id and account_id both reference users.id with cascade delete. Model scopes select recipient/account; `AccountNotification.php` does not declare belongsTo methods for these columns. |
| User → passkeys | passkeys.user_id FK cascades on delete; User uses the vendor PasskeyAuthenticatable trait; Security component calls the trait-provided passkeys relationship. |
| Registration request → staff account | No user_id FK exists. `EmailRegistrationService::complete` obtains email from the verified request, inserts User, and records completion. This is an application process association, not a database FK to invent in a class/ER diagram. |

**Integrity evidence:** unique staff email; unique beneficiary business ID and nullable NFC UID; unique `(program_activity_id, beneficiary_id)` attendance pair (`activity_attendance_unique_beneficiary`); nullable unique assistance submission_token; unique registration email and nullable token/session hashes; unique passkey credential ID; unique `(recipient_id, event_key)` notification pair. See the corresponding migrations and Boost schema. Assistance requires a UUID token in the controller even though legacy schema rows may have null tokens. Role eligibility and assistance category/quantity rules are enforced in application validation; do not label them all database-enforced constraints.

### 6.4 Data flows and UML-ready evidence — no diagrams generated

| Flow / diagram input | Verified elements and boundaries |
| --- | --- |
| General request flow | Browser → web route/middleware → controller or settings Livewire component → gate/policy → validated model/service operation → database/private file storage → Blade/JSON/redirect/download. Evidence: bootstrap/routes, controllers, policies, models, views. This is an architectural reading of code. |
| Registration sequence | Guest request → email service transaction/upsert → after-commit database job → worker decrypts current generation → mail → verification consumes token → short completion session → pending verified Caseworker → Director notice. Source: registration controller/service/jobs and notification service. No actual email was sent. |
| Director review sequence | Authorized review → validate confirmation/decision/reason → conditional pending-account update in transaction → stored notice → after-commit queued decision mail → restricted/eligible access determined on subsequent requests. Source: review action, notification service, approval middleware. |
| Assignment sequence | Director submits selected IDs → validate eligible assignee and all selected records → transactional association/dissociation → stored added/removed notices → later reads use current assignment. Source: assignment controller and visibility scopes. |
| Attendance sequence | Staff selects activity → supplies business ID or UID → active/visibility validation → authorize beneficiary → write/reuse unique pair → feedback/updated counts/records. Manual and UID differ in lookup and source, not in creating an assistance release. |
| Assistance sequence | Authorized active profile → validated payload/token → Manila-to-UTC time conversion → create or exact replay check → profile history. No activity/attendance edge. |
| Reports sequence | Authorized date range → local-day UTC boundaries → scoped attendance/assistance queries → totals and pages or CSV/PDF. CSV batches; PDF limit. Source: report controllers and ExportRows. |
| Use Case diagram inputs | Actors: public visitor/staff applicant, Director, approved Caseworker; pending/rejected Caseworker state where useful. Services/devices such as mail transport/reader are supporting systems, not invented staff roles. Use cases derive from permission/workflow tables above. |
| Class diagram inputs | Seven application models, declared relationship methods and schema links; controller/service/action collaborations above. Distinguish actual Eloquent methods, trait-provided behavior, and conceptual FK associations. |
| Sequence diagram inputs | Registration/review, assignment, manual/test UID check-in, assistance replay, scoped report export; methods/alternate outcomes listed above. Choose scope with adviser before drawing. |
| Package diagram inputs | Presentation, HTTP/middleware, authorization, actions/services, models/persistence, background mail, support/infrastructure are source groupings. Do not depict independent deployable services without evidence. |
| Deployment diagram inputs | Documented Windows/LAN browser clients, PHP web process, separate queue worker, SQLite, private local files, mail transport, optional UID reader. Actual production nodes, network addresses, TLS termination, and hardware are **RESEARCHER INPUT REQUIRED**. |
| Manual process flow inputs | **RESEARCHER INPUT REQUIRED:** actual paper/spreadsheet forms, actors, approval steps, handoffs, duplicate resolution, reporting practice, and observed bottlenecks. Existing application logic cannot establish the as-is manual process. |
| Proposed process flow inputs | Current implemented workflows can support a future proposed-system flow, clearly excluding live family intake and unvalidated reader integration. Stakeholder acceptance remains **RESEARCHER INPUT REQUIRED**. |

**Existing artifacts:** `docs/architecture/RLCP-System-Architecture.drawio`, its PDF, six verified-page PNG filenames, separate package/use-case/domain/sequence/deployment/flow draw.io files, `inventory.md`, `README.md`, and validation JSON files exist. An existing `RLCP-Architecture-Explanations.docx` and `docs/figma/` drafts also exist. Their presence is verified; their full diagram/Word content and consistency were not recertified. They were not edited, executed, exported, or regenerated.

## 7. Chapter 1 documentation requirements

### 7.1 Available evidence and missing research

| Requirement | Available evidence | What must be supplied before manuscript claims |
| --- | --- | --- |
| Background of the Study | Code establishes an integrated beneficiary/activity/attendance/assistance record system and two operational staff roles. Sources: README, routes, models/controllers. | **RESEARCHER INPUT REQUIRED:** documented current practices, local setting, actual difficulties, frequency/severity, baseline measures, stakeholder statements, and cited broader context. Do not assert lost records, delays, or duplication rates from feature presence. |
| Company Profile | RLCP name in supplied project title and repository branding/public views. `docs/public-homepage.md` notes Daraga/Albay context in preview content. | **RESEARCHER INPUT REQUIRED:** official legal name, address, registration/history, founding date, organizational chart, officers, program partnerships, beneficiary population, approved mission/vision and permission to use materials. Public draft copy is not authoritative organizational evidence. |
| Importance of the Study | Candidate beneficiaries of the software: Director, Caseworkers, organization, represented beneficiaries/guardians, and future maintainers. Trace to role/workflow evidence. | **RESEARCHER INPUT REQUIRED:** stakeholder-confirmed needs and expected value. Efficiency, service quality, accuracy, accountability, or satisfaction improvements remain anticipated until measured. |
| Statement of the Problem | Candidate investigation areas: unified records, assigned access, attendance duplicate handling, assistance traceability, and consolidated reporting; source-backed feature domains only. | **RESEARCHER INPUT REQUIRED:** approved general/specific problems with interview/observation/document evidence. These are topics for validation, not findings about actual organizational failures. |
| Objectives of the Study | Implementation supports objectives to maintain profiles/assignments, manage activities, record attendance/assistance, enforce access, and produce scoped reports. | **RESEARCHER INPUT REQUIRED:** approved objective wording, measurable acceptance criteria, research evaluation objectives, and adviser alignment. Do not add live family enrollment or proven physical NFC scanning as delivered objectives. |
| Definition of Terms | Operational definitions can be derived from code below. | **RESEARCHER INPUT REQUIRED:** school format, conceptual definitions and citations, and organization-specific terminology. |
| 18 Related Studies | No verified 18-study bibliography or synthesis organized into the requested six categories was identified in the inspected Markdown/source scope. | **RESEARCHER INPUT REQUIRED:** the six exact category names (not supplied), approved publication/date/location criteria, 18 verifiable sources, citations, summaries, comparison and research-gap synthesis. No literature search or invented study entries performed in Phase 1. |

`docs/public-homepage.md` explicitly calls mission/vision editorial drafts requiring owner review. Do not copy them into an official Company Profile as approved facts. Likewise, public references to a Compassion-related program are interface text, not independent verification of an organizational partnership.

### 7.2 Related-study allocation register

The six categories were referenced in the request but not named. The table reserves 18 study slots without inventing category titles or publications. Three per category is a provisional equal allocation, subject to adviser requirements.

| Requested category | Study slots | Status |
| --- | --- | --- |
| Category 1 — **RESEARCHER INPUT REQUIRED** | 01–03 | Category name, sources, synthesis and relevance required. |
| Category 2 — **RESEARCHER INPUT REQUIRED** | 04–06 | Same requirements. |
| Category 3 — **RESEARCHER INPUT REQUIRED** | 07–09 | Same requirements. |
| Category 4 — **RESEARCHER INPUT REQUIRED** | 10–12 | Same requirements. |
| Category 5 — **RESEARCHER INPUT REQUIRED** | 13–15 | Same requirements. |
| Category 6 — **RESEARCHER INPUT REQUIRED** | 16–18 | Same requirements. |

For each approved study, later record bibliographic details, accessible source, research setting/method, reported findings, limitations, relationship to RLCP features, and the remaining gap. Existing software audit documents are internal technical evidence, not a substitute for 18 external related studies.

### 7.3 Candidate operational terms

| Term | Definition supported by this implementation | Code evidence |
| --- | --- | --- |
| Beneficiary | A managed program record with a unique business identifier, distinct from a staff account. | Beneficiary model and schema; User authentication model. |
| Project Director | Staff role with beneficiary creation/assignment/archive/restore and account review authority, subject to verified staff access. | User role methods; BeneficiaryPolicy; UserPolicy. |
| Caseworker | Staff role that must be verified/approved for operational access and uses current beneficiary assignments. | User eligibility; Beneficiary visibility scope. |
| Caseload | Set of nonarchived beneficiary records currently assigned to a Caseworker. | User::assignedBeneficiaries; MyCaseloadController. |
| Program activity | Dated program event with a development area and optional time/location/description. | ProgramActivity model/controller. |
| Attendance | One recorded check-in per activity-beneficiary pair, including time, source and recording staff member. | ActivityAttendance model, handler and unique index. |
| Assistance release | Recorded category/item/quantity/date/notes for an active beneficiary, with staff attribution and replay protection. | AssistanceTransactionController and model. |
| NFC UID | Normalized application card identifier; lookup/link and Test UID input do not by themselves establish physical NFC certification. | NfcCardUid; NFC controllers. |
| Archive | Soft deletion through deleted_at, retaining a restorable record and historical associations. | Beneficiary SoftDeletes; restore handlers. |
| Submission token | Required UUID identifying an assistance submission; exact retry reuses the saved release, changed payload conflicts. | AssistanceTransactionController::store and token migration. |
| Scoped report | Attendance/assistance output limited by current user access and selected Philippine dates. | Report controllers; transaction visibility scopes. |

## 8. Chapter 2 documentation requirements

### 8.1 Feature-Driven Development and the five processes

FDD is the requested methodological framework; the repository does not establish that the team actually followed it. Existing models, feature handlers, tests, and technical notes can be mapped to FDD artifacts later. This mapping is not evidence of historical methodology use, interviews, iteration dates, ownership, or completed stakeholder approval. An academic FDD reference and school-approved methodological description are **RESEARCHER INPUT REQUIRED**.

| FDD process | Available project material | Evidence still required |
| --- | --- | --- |
| 1. Develop an overall model | Domain models, FK metadata, policies, source inventory, existing architecture artifacts. | **RESEARCHER INPUT REQUIRED:** domain walkthroughs, expert participants, initial model versions, review decisions, and date/approval trail. |
| 2. Build a feature list | Module matrix, routes, handlers, workflows, existing feature documentation. | **RESEARCHER INPUT REQUIRED:** approved hierarchical feature list, stakeholder priorities, acceptance criteria, and scope baseline. |
| 3. Plan by feature | Feature boundaries and dependencies can be identified from registration, assignments, attendance, assistance, reports. | **RESEARCHER INPUT REQUIRED:** actual schedules, feature owners, milestones, iteration durations, risks and resources. File timestamps are not a validated project plan. |
| 4. Design by feature | Validation, policies, action/service collaboration and data relationships exist. | **RESEARCHER INPUT REQUIRED:** feature design packages, review/inspection records, model refinements, prototype feedback, and design sign-offs. |
| 5. Build by feature | Implemented handlers/views, regression test files, Composer quality scripts and CI workflow. | **RESEARCHER INPUT REQUIRED:** actual implementation/inspection/test execution records for chosen revisions, feature acceptance, release history and stakeholder feedback. Test existence is not a passing test report. |

### 8.2 Scope and delimitation

**Evidence available:** the delivered modules and restrictions in Sections 2–6 establish the software boundary: staff-managed records, current assignment access, organization-wide activity definitions, manual/Test UID attendance, independent assistance, scoped reporting, approval notifications, and account settings. Public family application intake is a local preview. Physical reader use, actual deployment capacity and production topology remain unverified.

**RESEARCHER INPUT REQUIRED:** study locale, time frame, participants, sampling method/sample size, instruments, exclusions agreed with RLCP, institutional limitations, evaluation environment and generalization limits. Separate these research delimitations from technical constraints such as the PDF row cap.

### 8.3 Data gathering technique and sources of data

| Source/technique | What is available | Academic boundary |
| --- | --- | --- |
| Repository/source inspection | This report's code paths, installed-version metadata, schema metadata, route inventory and existing docs. | Verified technical artifact analysis only; no claim of field interviews/observation. |
| Existing internal feature/runbook documents | Access, onboarding, integrity, queue and architecture notes under `docs/`. | Secondary project evidence; historical claims must be attributed and checked against revision/source. |
| Interviews/focus groups | No authenticated transcripts, participant roster or completed instruments established in inspected scope. | **RESEARCHER INPUT REQUIRED:** interview guide, authorized participants, dates, consent and verified responses. |
| Observation of current process | Not established by application code. | **RESEARCHER INPUT REQUIRED:** actual workflow observation, field notes, handoffs, timings and limitations. |
| Document analysis of RLCP forms | Database field names exist, but are not proof of approved source forms. | **RESEARCHER INPUT REQUIRED:** authorized blank forms/templates, reporting requirements and documentary provenance. No real beneficiary records should be attached. |
| Literature review | No verified 18-study evidence set found. | **RESEARCHER INPUT REQUIRED:** named categories, selection criteria, reliable publications and synthesis. |
| Survey/usability evaluation | No completed survey dataset, respondent evidence or SUS results established. | **RESEARCHER INPUT REQUIRED:** approved evaluation plan, instrument/source, consent, respondent selection and anonymized results. |

Primary organizational data must come from authorized participants/documents; technical source inspection is direct evidence about this software, not a proxy for those participants' experiences. Do not invent sample sizes, instruments administered, dates, quotes, or responses.

## 9. Chapter 3 documentation requirements

| Required discussion/artifact | Verified material ready to support later work | Remaining requirement |
| --- | --- | --- |
| System Architecture | Sections 4 and 6: Laravel MVC/Blade/Livewire, policies/scopes, SQLite, private files, queued mail. | **RESEARCHER INPUT REQUIRED:** approved presentation and actual deployment facts. No new drawing in Phase 1. |
| Manual process flow | None verified from code. | **RESEARCHER INPUT REQUIRED:** signed-off as-is actors, forms, decisions, handoffs, exceptions and bottlenecks. |
| Proposed process flow | Registration/review, beneficiary lifecycle/assignment, activity attendance, independent assistance, reports. | Validate business sequence with RLCP; clearly mark draft intake and hardware limits. |
| Use Case diagram | Actors, permission matrix, route/action inventory. | Adviser-selected notation/detail and confirmed stakeholder boundaries. |
| Class diagram | Seven models, declared methods, trait-provided passkeys, FK cardinalities and controller/service collaborations. | Decide conceptual/domain vs implementation class diagram; do not invent undeclared Eloquent relationships. |
| Sequence diagram | Methods, alternate flows, transaction/after-commit boundaries, duplicate/replay checks. | Select representative scenarios; confirm desired coverage before diagram production. |
| Package diagram | Source responsibility groupings in Section 6.1. | Confirm manuscript abstraction level; package groups are not independent services. |
| Deployment diagram | Documented LAN arrangement and discovered local runtime; deployment uncertainty identified. | **RESEARCHER INPUT REQUIRED:** actual server, network, TLS, worker supervision, backup, mail service, reader/cards and client hardware. |
| Hardware and Software Requirements | Installed versions, Node engine declarations, extensions and functional dependencies in Section 4. | **RESEARCHER INPUT REQUIRED:** measured minimum/recommended hardware and validated browser/device matrix; clean-install evidence. |
| System Features | Implemented/draft/disabled module matrix and source-backed workflows. | Confirm accepted scope and capture synthetic-data screenshots later. |
| System Usability Scale (SUS) | No completed SUS instrument, respondent dataset, score computation, or evaluation report identified. Existing software tests/screenshots are not SUS responses. | **RESEARCHER INPUT REQUIRED:** authoritative instrument/scoring citation, approved respondent plan, task scenarios, consent, anonymized responses, computation checks and interpretation. Do not invent a score, adjective rating, percentile, or respondent count. |

### Existing tests as technical evidence, not research results

The following files contain behavior expectations useful for later traceability. They were inspected/listed, not executed in Phase 1; no fresh pass rate or coverage percentage is claimed.

| Concern | Existing evidence |
| --- | --- |
| Assignment isolation and access revocation | `tests/Feature/AssignedBeneficiaryAccessTest.php`, `BeneficiaryCaseworkerAssignmentTest.php`, `CaseworkerCaseloadTest.php`, `BeneficiaryCreateCaseworkerTest.php`. |
| Approval and review restrictions | `tests/Feature/{AccountApprovalAccessTest,DirectorAccountReviewTest,UserApprovalFoundationTest}.php`. |
| Staff verification and queued delivery | `tests/Feature/Auth/{RegistrationTest,RegistrationDeliveryQueueTest,RegistrationEmailReliabilityTest}.php`. |
| Attendance uniqueness, malformed references and timestamps | `tests/Feature/{AttendanceIntegrityTest,AttendanceTimestampIntegrityTest,AttendanceWorkspaceTest}.php`; relevant `tests/js/attendance-*.test.mjs`. |
| Assistance replay, validation and recorder/time integrity | `tests/Feature/AssistanceReleaseIntegrityTest.php`: exact replay, changed payload, ownership, schema uniqueness/FKs, and UTC/PHT cases. |
| Report totals, scope, CSV/PDF and batching | `tests/Feature/{ReportExportIntegrityTest,ReportExportChunkingTest}.php`, assigned-access tests. |
| NFC lifecycle | `tests/Feature/{BeneficiaryNfcRegistrationTest,BeneficiaryCreateNfcTest}.php`; `tests/js/nfc-registration.test.mjs`. |
| Public/interface behavior | `tests/Feature/PublicHomepageTest.php`, `Auth/RegistrationPresentationTest.php`, `tests/browser/`; existing QA files do not establish current browser acceptance. |

`phpunit.xml` defines in-memory SQLite, array cache/mail/session and sync queue for tests; `tests/Support/TestIsolation.php` exists. The Composer test script also clears configuration, checks formatting/static analysis and runs PHP tests. None of these commands was run because this phase preserved application state. Historical test claims in docs are **DOCUMENTED — NOT REEXECUTED**, not current results or SUS findings.

## 10. Missing information and evidence conflicts

| Priority | Gap / conflict | Required input or follow-up |
| --- | --- | --- |
| High | Six related-study category names and 18 studies unavailable | **RESEARCHER INPUT REQUIRED:** exact adviser-approved categories, publication criteria and verified bibliography/synthesis. |
| High | Organizational profile and current manual process unverified | **RESEARCHER INPUT REQUIRED:** official profile, approved mission/vision, program descriptions/partnerships, blank forms and confirmed manual workflows. |
| High | Problem/background statements have no field evidence | **RESEARCHER INPUT REQUIRED:** authorized interviews/observations/document analysis and baseline measures; no invented findings. |
| High | Actual FDD use, plan and process records unverified | **RESEARCHER INPUT REQUIRED:** actual feature plan, dates, roles, design reviews and acceptance evidence. Do not retroactively present a suggested mapping as historical fact. |
| High | No SUS results | **RESEARCHER INPUT REQUIRED:** approved instrument, respondent/task plan, consent, real anonymized responses and verified calculations. |
| High | Public family application is draft only | Stakeholder scope decision required; do not describe it as delivered online enrollment/intake. Source explicitly forbids real information in preview. |
| High | Physical NFC operation unvalidated | Reader/card specifications and controlled hardware tests required before claims of actual scanning performance or production NFC source. |
| Medium | First-Director provisioning unspecified | Administrator-approved fresh-install procedure required without default/shared credentials. |
| Medium | Hardware capacity and production topology unknown | Actual specifications, expected workload, network/TLS, queue supervision and tested backup/restore procedure required. |
| Medium | Node/npm unavailable on inspected shell PATH | Confirm local tooling path/version and clean-build compatibility later. Installed JS packages alone do not prove usable CLI tooling. |
| Medium | Project PHP 8.4 target vs CI PHP 8.3 | Confirm intended support matrix and validation environment; no dependency/config changes in this phase. |
| Medium | Historic documentation may conflict with current access | `docs/caseworker-dashboard.md` says ordinary Registry access was broader at that earlier change. Current `Beneficiary::scopeVisibleTo`, policies, assigned-access tests and handlers enforce assigned-only access. Use current source for this report, not the obsolete broader-access description. |
| Medium | New registration code UI vs older link terminology | Current controller/service implement eight-digit code flow and retain token-link route; older doc wording/route names such as requestLink do not imply code UI is absent. |
| Medium | Existing screenshot/diagram revision consistency unknown | Revalidate existing artifacts later using synthetic records and the accepted source revision; do not claim current visual verification from filenames. |
| Medium | Mission/vision and public program narrative may be drafts | Obtain official organizational approval and sources; `docs/public-homepage.md` explicitly identifies draft text. |
| Medium | No formal planned-module baseline supplied | **RESEARCHER INPUT REQUIRED:** approved proposal/backlog; absence of implementation does not prove an item is planned. |

## 11. Recommended next steps — for later authorization

1. Review this discovery report with the researcher/adviser and RLCP representative. Confirm project title, organizational identity, two-role permission matrix, module scope and draft exclusions.
2. Supply the six related-study categories, school manuscript guide, approved proposal/objectives, official company profile, authorized blank forms and documentary sources. Gather actual manual-process evidence without exporting personal beneficiary records.
3. Provide the actual methodology records. Build a traceability matrix connecting validated problems, objectives, FDD features, implementation paths and acceptance criteria; distinguish retrospective code analysis from contemporaneous FDD process evidence.
4. Confirm development/deployment tooling, first-Director setup, hardware/network/mail/reader details and operational responsibilities. Schedule any clean installation, synthetic tests, device validation, backup/restore check or browser capture as separate work.
5. When diagram work is authorized, reconcile existing artifacts against the current source; prepare only the requested diagram types and clearly separate manual and proposed flows. Do not infer an assistance dependency on attendance or live intake from the draft application page.
6. Plan and conduct the approved usability evaluation with real consenting respondents and anonymized results; verify scoring against the selected authoritative SUS source. Software regression tests cannot replace that study.
7. Draft Chapters 1–3 only after explicit instruction, using verified facts and clearly unresolved researcher-input markers. Do not create a Word manuscript, new diagrams, fabricated studies, or research findings from this discovery alone.

**Phase 1 stopping point:** source-backed discovery is documented here. Subsequent manuscript writing, diagram production, runtime validation and research data collection remain outside this phase.
