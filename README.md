<p align="center">
  <img src="public/images/verifacex-official.png" alt="VeriFaceX logo" width="100">
</p>

<h1 align="center">VeriFaceX</h1>
<p align="center"><strong>Attendance verification and classroom occupancy monitoring</strong><br>Visayas State University Alangalang</p>

VeriFaceX combines barcode identification, facial verification, and camera-based people counting in a Laravel application. Administrators manage academic records and review activity, instructors conduct attendance and monitor classrooms, and students view their schedules, attendance, and enrollment status.

## Features

| Area | Capabilities |
| --- | --- |
| Administrator portal | User and academic management, face replacement approvals, monitoring, reports, evaluation results, and record archiving |
| Instructor portal | Section-based course offerings, rosters, student enrollment, weekly schedules, attendance, and activity reports |
| Student portal | Dashboard, schedule, activity history, phone face enrollment, notifications, and system evaluation |
| Camera A | Barcode identification followed by facial verification, capture-quality checks, obstruction checks, and optional configured liveness screening |
| Camera B | Person detection, configurable line crossing, entry/exit totals, and room occupancy |
| Review and reporting | Attendance classifications, verified guest scans, verification activity, occupancy comparisons, CSV exports, and print layouts |
| Optional integrations | Authorized camera sharing, instructor-confirmed occupancy identity links, email APIs, Web Push, and laboratory/cloud synchronization |

## How attendance works

1. The monitoring browser identifies an active student from a barcode.
2. Camera A captures an acceptable facial sample and compares it with that student's enrolled templates.
3. Successful verification records attendance for an eligible class. Scheduled arrivals are Present during the configured grace period and Late afterward, through class end.
4. A verified student outside the course roster is recorded in the class activity report as a guest scan.
5. Camera B records physical entry and exit crossings independently. Reports compare observed occupancy with recorded attendance.

Optional identity links require an authorized instructor's confirmation. Timing and crossing order alone do not establish who entered or exited. See [identity-linked occupancy](docs/IDENTITY_LINKED_OCCUPANCY.md).

## Technology

- **Backend** — PHP 8.2+, Laravel 12, MySQL/MariaDB
- **Frontend** — Blade, JavaScript, Vite, and the shared VeriFaceX design system
- **Computer vision** — face-api, TensorFlow.js/COCO-SSD, and ONNX Runtime Web
- **Deployment** — Docker with Apache, HTTPS, and an external TLS-verified database
- **Testing** — PHPUnit with isolated SQLite fixtures and Node.js tests

Camera inference runs on the device hosting the monitoring browser. HTTPS or localhost and browser camera permission are required. Keep the monitoring device awake while recording classroom activity.

## Local setup

Install PHP 8.2+, Composer, Node.js 22.12+ with npm, and MySQL/MariaDB. Enable the PHP extensions required by `composer.lock`, including cURL, mbstring, PDO MySQL, XML/DOM, and ZIP.

```bash
git clone https://github.com/mark-exze/VeriFaceX.git
cd VeriFaceX-P2_VSC
composer install
npm ci
```

Copy `.env.example` to `.env` and configure a dedicated development database.

```bash
# Windows PowerShell
Copy-Item .env.example .env

# Linux / macOS
cp .env.example .env
```

Set the connection fields in `.env` to match that database, then initialize it.

```bash
php artisan key:generate
php artisan migrate
php artisan db:seed
npm run build
php artisan serve
```

The setup commands above are for a new development installation. Existing installations must retain their `APP_KEY` and review pending migrations before applying them. The local/testing seeder creates synthetic demonstration accounts. Inspect `database/seeders/DatabaseSeeder.php` and the development barcode settings in `.env.example` for the demo workflow.

For frontend development, run `npm run dev` in another terminal. Run `php artisan schedule:work` when testing scheduled notifications and retention tasks. On Windows XAMPP, use `C:\xampp\php\php.exe` if PHP is absent from PATH and `npm.cmd` if PowerShell blocks `npm.ps1`.

## Deployment

The repository includes a multi-stage [Dockerfile](Dockerfile) that builds Vite assets, installs production Composer dependencies, and starts Apache on `PORT`. Start with [.env.render.example](.env.render.example) and follow the deployment guides for production environment values, database TLS, sessions, and storage.

| Guide | Purpose |
| --- | --- |
| [Render pilot](docs/RENDER_PILOT.md) | Container configuration and deployment checks |
| [Administrator bootstrap](docs/ADMIN_BOOTSTRAP.md) | Explicitly enabled initial administrator provisioning |
| [Online monitoring](docs/ONLINE_MONITORING.md) | Camera operation through the deployed HTTPS application |
| [Phone enrollment](docs/PHONE_FACE_ENROLLMENT.md) | Student camera access and enrollment configuration |
| [Email setup](docs/STUDENT_IMPORT_EMAIL.md) / [Gmail API](docs/GMAIL_API_MAIL.md) | Account invitation transports and import outcomes |
| [Notifications](docs/STUDENT_NOTIFICATIONS.md) | Saved notifications, scheduling, and optional Web Push |
| [Laboratory synchronization](docs/HYBRID_CAMERA.md) | Optional local/cloud architecture |

Keep production environment files, TLS certificates, biometric records, and backups outside Git. Production migrations and initial administrator provisioning require an explicitly controlled deployment step. Camera accuracy and throughput require validation on the intended hardware and lighting. Browser-side liveness screening assumes a trusted client. See [attendance liveness](docs/ATTENDANCE_LIVENESS.md) and [camera streaming](docs/CAMERA_STREAMING.md) for their operating limits.

## Validation

```bash
php artisan test
vendor/bin/pint --test
npm test
npm run build
python -m unittest discover -s tests/deployment
```

On Windows, use `php vendor/bin/pint --test`. PHPUnit checks that tests use an isolated in-memory SQLite database. Browser test guidance is in [tests/browser/README.md](tests/browser/README.md).

## Project structure

```text
app/                 Controllers, models, services, and authorization
config/              Application and feature configuration
database/            Migrations, factories, and seeders
docker/              Container startup and environment checks
docs/                Feature, deployment, and operational guides
public/models/       Bundled vision models and applicable license notices
resources/           Blade views, styles, and browser modules
routes/              Web, API, and scheduled command definitions
tests/               Backend, frontend, browser, and deployment checks
```

Root configuration files are intentional: Composer and npm lockfiles keep installs reproducible; environment examples document setup without credentials; `artisan`, `bootstrap/`, and tracked `storage/` placeholders support Laravel startup. Docker files support container deployment, `.github/` contains automated checks, and deployment guides explain configuration. Keep these files when packaging the source. The retired Railway startup script and student-specific sample barcode artifacts have been removed.

## Research context

VeriFaceX is a capstone research system. Automated tests verify defined software behavior. Recognition accuracy, counting accuracy, security acceptance, and classroom performance require separate measured evaluation. Refer to [the evaluation instrument](docs/EVALUATION_INSTRUMENT.md) for the study questionnaire.

## Public source edition

This repository starts with a fresh history. Private operational notes, personal portraits, databases, uploads, credentials, backups, and local environment files are excluded. Researcher images use the application logo. Tests and development seeders contain synthetic fixtures and development-only passwords; never use those passwords in production. Configure your own email sender and secrets privately. See [publication review](docs/PUBLICATION_REVIEW.md).
