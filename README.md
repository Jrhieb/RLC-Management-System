# RLCP Beneficiary Management System

The **Risen Lord Church Phils., Inc. (RLCP) Beneficiary Management System** is a Laravel web application for managing beneficiary records, Caseworker assignments, program activities, attendance, assistance releases, and reports.

The system supports a Director and approved Caseworkers. Beneficiaries are managed records—not login accounts. During registration, applicants enter an eight-digit emailed code, create their account, and wait for Director approval. Email codes are not required for ordinary login.

## Quick start (Windows)

Open PowerShell, then run:

```powershell
cd C:\rlcsystem\app
composer run dev
```

Wait until the terminal prints `Server running on [http://127.0.0.1:8000]`, then open this address in your browser:

**http://127.0.0.1:8000**

Click **Log In** in the top navigation to open the Staff Login popup. Opening `http://127.0.0.1:8000/login` also opens the popup on the home page.

Keep the terminal window open while using the system. Press `Ctrl+C` in that window to stop the server, queue worker, and Vite together.

- `composer run dev` starts the web server, the queue worker, and the Vite development server at the same time.
- On a fresh copy of the project, run `composer run setup` once first, then use `composer run dev`.
- If the terminal or browser reports missing database tables or columns, run `php artisan migrate` once, then reload the page.
- To launch the browser from the terminal, run `Start-Process 'http://127.0.0.1:8000'` in a second PowerShell window.
- To open the system from a phone or another PC, see [Open from another device](#open-from-a-phone-or-another-device-on-the-same-network).

## Main features

- **Staff onboarding:** email-first registration, single-use emailed codes with a 30-minute expiry and five-attempt limit, pending-account review, and approval or rejection notifications. Requesting another code invalidates the previous code. Code entry uses the browser where it was requested.
- **Beneficiary registry:** profile information, photos, search, Caseworker assignment, and archiving/restoration.
- **Caseworker workspace:** assigned caseloads, beneficiary profiles, and scoped history.
- **Program activities:** activity creation, editing, and attendance management.
- **Attendance:** manual check-in and NFC UID input, with duplicate protection for each activity–beneficiary pair.
- **NFC card management:** link, replace, unlink, and look up cards within the staff member's authorized scope.
- **Assistance releases:** record assistance details, quantities, release times, and the recording staff member. Repeated submissions reuse the original record only when the payload matches.
- **Reporting:** attendance and assistance reports, CSV exports, and PDF exports of up to 1,000 records.
- **Account security:** profile and password settings, email verification, two-factor authentication, and passkeys, subject to configured features and access rules.

Attendance, assistance, and reporting are independent operations. Recording attendance is not a prerequisite for receiving assistance.

## Roles and access

| Role or account state | Access |
| --- | --- |
| Staff Applicant | Requests an email verification link and completes registration as a pending Caseworker. |
| Pending or rejected Caseworker | Can authenticate but remains restricted to account status, own notifications, and permitted security/verification actions. |
| Approved Caseworker with verified email | Accesses currently assigned, nonarchived beneficiaries; manages their profiles and NFC cards; records eligible attendance and assistance; views scoped reports. |
| Director with verified email | Reviews staff requests, registers and assigns beneficiaries, archives/restores records, and accesses organization-wide program operations and reports. |

Both eligible staff roles can manage organization-wide activity definitions. Beneficiary data and historical report rows remain subject to role and assignment scope. Historical `recorded_by` fields preserve who recorded a transaction; they do not determine current Caseworker access.

## Technology stack

The dependency manifests declare the following major versions. Lockfiles determine the exact resolved versions.

| Layer | Technology |
| --- | --- |
| Runtime | PHP 8.4 for this project |
| Backend | Laravel 13 |
| Authentication | Laravel Fortify |
| Interface | Blade, Livewire 4, Flux UI 2, and JavaScript |
| Styling and assets | Tailwind CSS 4, Vite 8, and Vite+ |
| Document generation | Laravel Dompdf 3 |
| Local persistence | SQLite; database-backed sessions, cache, and queue in the example configuration |
| Quality tools | PHPUnit 12, Laravel Pint, and Larastan/PHPStan |

See [composer.json](composer.json) and [package.json](package.json) for dependencies and available scripts.

## Local development setup

### Requirements

- PHP 8.4 and the extensions required by Composer, including SQLite support.
- Composer.
- Node.js compatible with the locked Vite/Vite+ dependencies, and npm.
- A writable `storage/` directory and `bootstrap/cache/` directory.
- An SMTP service or local mail-capture service for testing registration email.

### Install a fresh local copy

Run these commands from the project root in PowerShell:

```powershell
composer install
npm ci

if (-not (Test-Path -LiteralPath '.env')) {
    Copy-Item -LiteralPath '.env.example' -Destination '.env'
}

if (-not (Test-Path -LiteralPath 'database/database.sqlite')) {
    New-Item -ItemType File -Path 'database/database.sqlite' | Out-Null
}

php artisan key:generate
```

The key-generation command is for a fresh installation. Retain the existing application key when working with an established installation and its data.

Configure your local `.env` before running migrations:

| Setting | Purpose |
| --- | --- |
| `APP_NAME` | Application name displayed by the installation. |
| `APP_URL` | Base URL reachable by the intended browser clients and email-link recipients. |
| `DB_CONNECTION` | Use `sqlite` for the documented local setup. |
| `DB_DATABASE` | Optional explicit SQLite file path; otherwise use the application's SQLite default. |
| `QUEUE_CONNECTION` | Use `database` for local queued work. Registration verification explicitly dispatches to the database queue. |
| `SESSION_DRIVER`, `CACHE_STORE` | The example configuration uses `database`. |
| `MAIL_MAILER` | Use `smtp` with a suitable SMTP or local mail-capture service. |
| `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_SCHEME` | Transport settings supplied by the mail service. |
| `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | Sender identity for application email. |

**Registration mail does not work with the example's `log` mailer.** The registration service intentionally rejects log transports so verification links cannot be written to application logs. Configure a supported mail transport before testing onboarding.

Then prepare the database and frontend assets:

```powershell
php artisan migrate --no-interaction
npm run build
```

### Run the application

From PowerShell in the project root, start everything with one command:

```powershell
composer run dev
```

This starts the web server, the database queue worker, and the Vite development server together. Wait for the terminal to print the server address, then open:

**http://127.0.0.1:8000**

Use `http://localhost:8000` if `127.0.0.1` does not resolve. Keep the terminal window open while using the system and press `Ctrl+C` to stop all three processes.

To open the browser directly from the terminal, run this in a second PowerShell window:

```powershell
Start-Process 'http://127.0.0.1:8000'
```

#### Alternative: separate terminals

For explicit development processes, use separate terminals:

```powershell
# Terminal 1: application server
php artisan serve
```

```powershell
# Terminal 2: frontend development server
npm run dev
```

```powershell
# Terminal 3: database queue worker
php artisan queue:work database --queue=default --tries=1
```

Open the address printed by the application server (`http://127.0.0.1:8000` by default).

#### Open from a phone or another device on the same network

`composer run dev` and the default `php artisan serve` listen on localhost only, so other devices cannot connect. To allow access over the local network:

1. Stop `composer run dev` with `Ctrl+C`.
2. Remove the Vite hot-reload file and start the server on all network interfaces:

   ```powershell
   Remove-Item public\hot -ErrorAction SilentlyContinue
   php artisan serve --host=0.0.0.0 --port=8000
   ```

3. Allow PHP through Windows Firewall if prompted. If no prompt appears, run PowerShell as Administrator and add the rule once:

   ```powershell
   New-NetFirewallRule -DisplayName "Laravel Dev 8000" -Direction Inbound -Protocol TCP -LocalPort 8000 -Action Allow
   ```

4. Find this PC's IPv4 address with `ipconfig`, then open `http://<PC-IP>:8000` on the other device (for example, `http://192.168.1.32:8000`).

Set `APP_URL` in `.env` to the same address and run `php artisan config:clear` so generated links and emails use it. In this mode the built assets in `public/build/` are used; there is no live CSS/JS hot reload. Use `composer run dev` again for local development.

Verification and decision emails require a running worker. For the existing Windows LAN installation, follow the dedicated [mail queue runbook](docs/local-lan-mail-queue.md), which describes its guarded worker helper and lifecycle. Do not run the generic worker above alongside that helper against the same queue.

### First staff account

Public registration creates pending Caseworker accounts; it does not create a Director. A new installation needs an initial verified Director account provisioned through an administrator-controlled setup process. Coordinate that provisioning with the project administrator before testing staff approval. This README does not supply default credentials or an account-promotion command.

## Architecture

Browser requests enter the route and middleware layer. Controllers and Livewire components authorize actions through policies, use services where needed, and query Eloquent models. Blade templates and JavaScript provide the interface. Registration verification jobs and decision mail are processed asynchronously after their associated transactions commit.

The main application models are:

- `User`
- `Beneficiary`
- `ProgramActivity`
- `ActivityAttendance`
- `AssistanceTransaction`
- `RegistrationRequest`
- `AccountNotification`

The documented Windows LAN setup includes desktop and phone browsers, a scanning computer with a USB reader, a PHP web process, a separate queue worker, SQLite, local file storage, and an SMTP transport. This describes the documented arrangement, not a claim about current runtime availability. The NFC attendance endpoint currently records `source = nfc_test`; physical reader behavior requires separate hardware validation.

### Architecture diagrams

- [Editable six-tab draw.io document](docs/architecture/RLCP-System-Architecture.drawio)
- [Six-page architecture PDF](docs/architecture/RLCP-System-Architecture.pdf)
- [Source inventory and implementation evidence](docs/architecture/inventory.md)

The diagram order is: Package, Use Case, Class, Sequence, Deployment, and Process Flow. The manuscript title “Proposed System” is retained while the diagrams describe the implementation.

## Project structure

| Directory | Contents |
| --- | --- |
| `Backend/Actions/` | Focused application actions, including staff-account review. |
| `Backend/Http/` | Controllers, middleware, and HTTP response helpers. |
| `Backend/Livewire/` | Reactive settings components and actions. |
| `Backend/Models/` | Eloquent models and visibility scopes. |
| `Backend/Policies/` | Role- and record-level authorization. |
| `Backend/Services/` | Registration, account notifications, and caseload logic. |
| `Backend/Jobs/`, `Backend/Mail/` | Queued work and email definitions. |
| `database/` | Migrations, factories, and seeders. |
| `Frontend/` | Frontend source: Blade views (`views/`), JavaScript (`js/`), and styles (`css/`). |
| `routes/` | Web, settings, and console route definitions. |
| `config/`, `bootstrap/` | Application configuration and startup wiring. |
| `scripts/` | Asset and Windows LAN queue helpers. |
| `scripts/maintenance/` | Archived UI/update scripts; not application entry points. |
| `Public_Assets/reference/` | Design references and original images, separate from served `public/` assets. |
| `docs/tasks/` | Original task briefs. |
| `storage/backups/maintenance/` | Local script backups, excluded from Git. |
| `storage/local-tools/installers/` | Local installers, excluded from Git and Docker builds. |
| `tests/` | PHP tests, JavaScript tests, and browser checks. |
| `docs/` | Feature documentation, integrity audits, operational notes, and architecture diagrams. |
| `README.md` | Project guide, kept separately at the repository root. |
| `.gitignore` | Git exclusions, kept separately at the repository root; it is not part of the frontend or database source. |

Composer/npm manifests, `artisan`, and deployment entry files stay at the root so existing commands and Render builds keep working. VS Code's local workspace settings nest related configuration files under `composer.json`, `package.json`, and `Dockerfile`, and hide dependency/tool directories from Explorer without deleting them.

## Tests and quality checks

The Composer test script runs configuration clearing, a formatting check, static analysis, and the PHP test suite:

```powershell
composer test
```

For a focused behavior check:

```powershell
php artisan test --compact tests/Feature/AttendanceIntegrityTest.php
```

Other useful checks:

```powershell
composer types:check
npm run build
```

The PHPUnit configuration selects an in-memory SQLite database, array mail/session/cache stores, and a synchronous test queue. Browser checks under `tests/browser/` have separate environment and fixture requirements; review their support files before running them against an installation.

## Further documentation

- [Email-first registration](docs/email-first-registration.md)
- [Queued registration delivery](docs/queued-registration-delivery.md)
- [Director account review](docs/director-account-review.md)
- [Assigned beneficiary access](docs/assigned-beneficiary-access.md)
- [Assignment notifications](docs/beneficiary-assignment-notifications.md)
- [Attendance integrity](docs/attendance-integrity-audit.md)
- [Assistance release integrity](docs/assistance-integrity-audit.md)
- [Report export integrity](docs/report-export-integrity-audit.md)
- [Windows LAN mail queue operation](docs/local-lan-mail-queue.md)

Some feature documents include historical rollout results. Consult current source code and the relevant operational runbook when preparing an installation.
