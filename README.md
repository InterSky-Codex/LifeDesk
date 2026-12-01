# LifeDesk

**Your All-in-One Productivity Workspace**

LifeDesk is a web-based personal productivity platform designed to help students organize their daily activities, manage tasks, schedule events, keep notes, track personal finances, store documentation, and access learning resources in one centralized workspace.

---

## Screenshots / Preview

### Dashboard

| Desktop (Dark Mode) | Desktop (Light Mode) | Mobile (Dark Mode) |
| --- | --- | --- |
| ![Dashboard Desktop Dark](docs/screenshots/Dashboard/desktop-dark.png) | ![Dashboard Desktop Light](docs/screenshots/Dashboard/desktop-light.png) | ![Dashboard Mobile Dark](docs/screenshots/Dashboard/mobile-dark.png) |

### Core Modules

| Tasks | Calendar | Notes |
| --- | --- | --- |
| ![Tasks](docs/screenshots/Tasks/task.png) | ![Calendar](docs/screenshots/Calendar/calendar.png) | ![Notes](docs/screenshots/Notes/notes.png) |

| Finance | Documentation | Learning Hub |
| --- | --- | --- |
| ![Finance](docs/screenshots/Finance/finance.png) | ![Documentation](docs/screenshots/Documentation/documentation.png) | ![Learning Hub](docs/screenshots/Learning-Hub/learning-hub.png) |

| Settings | Admin User Management |
| --- | --- |
| ![Settings](docs/screenshots/Settings/settings.png) | ![User Management](docs/screenshots/User-Management/user-management.png) |

### Authentication

| Login (Desktop Dark) | Login (Desktop Light) | Login (Mobile Dark) |
| --- | --- | --- |
| ![Login Desktop Dark](docs/screenshots/Authentication/Login/desktop-dark.png) | ![Login Desktop Light](docs/screenshots/Authentication/Login/desktop-light.png) | ![Login Mobile Dark](docs/screenshots/Authentication/Login/mobile-dark.png) |

| Register (Dark) | Register (Light) |
| --- | --- |
| ![Register Dark](docs/screenshots/Authentication/Register/desktop-dark.png) | ![Register Light](docs/screenshots/Authentication/Register/desktop-light.png) |

| Registration Pending (Dark) | Registration Pending (Light) |
| --- | --- |
| ![Registration Pending Dark](docs/screenshots/Authentication/Register-Pending/desktop-dark.png) | ![Registration Pending Light](docs/screenshots/Authentication/Register-Pending/desktop-light.png) |

---

## Key Features

- **Dashboard**: Overview of task counts, completion progress, upcoming deadlines, recent tasks, and urgent tasks.
- **Task Management**: Create, update, filter, prioritize, and track personal tasks.
- **Calendar & Scheduling**: Event management and schedule views powered by FullCalendar (`7.1.5`).
- **Notes**: Personal study notes with creation, editing, and organization.
- **Personal Finance Tracking**: Track personal income and expenses with formatted currency and monthly filtering.
- **Documentation Management**: Store, organize, and pin personal reference documents.
- **Learning Hub**: Browse structured learning categories and reference materials, with administrator content management.
- **User Settings**: Manage profile preferences including workspace theme, landing page (`dashboard` or `tasks`), and date/time formatting.
- **Authentication and Role-Based Access Control**: Session-based authentication, CSRF protection, IP rate limiting, registration approval workflow (`pending`, `active`, `rejected`, `inactive`), and administrator vs. regular user role separation.
- **Public Landing Page with Indonesian and English Support**: Default Indonesian (`ID`) and switchable English (`EN`) landing experience on `/`.
- **Dark and Light Themes**: Shared guest theme preference (`lifedesk-theme` in `localStorage`) across `/` and `/login`, alongside persisted user theme preferences inside the authenticated workspace.

---

## Technology Stack

- **Backend**: PHP Native (Custom MVC)
- **Database**: MySQL
- **Dependency Management**: Composer (`vlucas/phpdotenv`)
- **Frontend**: HTML5, CSS3, JavaScript (plus FullCalendar `7.1.5` vendor bundle)

---

## System Requirements

- **PHP**: `>= 8.5` (`composer.json` requires `"php": "^8.5"`)
- **Database**: MySQL 8.0 compatible database supporting `utf8mb4` and `utf8mb4_0900_ai_ci`
- **Composer**: Latest stable version
- **Required PHP Extensions** (verified from `composer.lock` and application source):
  - `pdo` and `pdo_mysql`
  - `mbstring`
  - `json`
  - `ctype`
  - `filter`
  - `iconv`
  - `pcre`
  - `session`
  - `openssl` (for cryptographic hashing and token generation)

---

## Project Structure

```text
LifeDesk/
├── app/
│   ├── Controllers/       # HTTP controllers (including Admin/ controllers)
│   ├── Core/              # Router, Request, Response, Session, Database, ID helpers
│   ├── Database/          # Migration target guards and schema inspector
│   ├── Exceptions/        # Domain validation and duplicate-email exceptions
│   ├── Finance/           # Finance category definitions
│   ├── Helpers/           # CSRF, Flash, formatters, slug, and time helpers
│   ├── Mail/              # Mailer interface
│   ├── Middleware/        # AuthMiddleware and AdminMiddleware
│   ├── Models/            # Database models (User, Task, Note, CalendarEvent, etc.)
│   ├── Services/          # Business logic and audit/rate-limit services
│   └── Validators/        # Input validation classes
├── bootstrap/             # Application bootstrap and environment loading
├── config/                # App, database, and isolated testing database configs
├── database/
│   ├── migrations/        # Sequential schema migrations (16 files)
│   ├── seeders/           # Database seeders
│   ├── create-admin.php   # Interactive CLI administrator provisioning script
│   ├── migrate.php        # CLI migration runner with environment safety checks
│   └── seed-demo-users.php
├── docs/                  # Quality baseline, deployment notes, and README screenshots
├── public/
│   ├── assets/            # CSS, JS, images, and vendor assets
│   ├── .htaccess          # Apache rewrite rules
│   └── index.php          # Front controller
├── resources/
│   └── views/             # PHP view templates grouped by module and layout
├── routes/
│   └── web.php            # Web route definitions
├── storage/
│   ├── logs/              # Application and PHP error logs
│   └── uploads/           # Uploaded file storage
├── tests/                 # PHP and Node.js unit, integration, and HTTP test suites
├── .env.example           # Example local environment configuration
├── .env.testing.example   # Example isolated testing environment configuration
├── composer.json          # Composer manifest and PSR-4 autoloading
└── dev-router.php         # Router script for PHP built-in development server
```

---

## Local Installation

1. **Clone the repository**

   ```bash
   git clone <repository-url> LifeDesk
   cd LifeDesk
   ```

2. **Install Composer dependencies**

   ```bash
   composer install
   ```

3. **Create the local database**

   Create a MySQL database named `lifedesk` with `utf8mb4` character set and `utf8mb4_0900_ai_ci` collation:

   ```sql
   CREATE DATABASE lifedesk
     CHARACTER SET utf8mb4
     COLLATE utf8mb4_0900_ai_ci;
   ```

4. **Configure environment variables**

   Copy `.env.example` to `.env` and update the database credentials for your local MySQL server:

   ```bash
   cp .env.example .env
   ```

   On Windows PowerShell:

   ```powershell
   Copy-Item .env.example .env
   ```

5. **Run database migrations**

   The migration runner requires explicit opt-in when targeting the local development database:

   ```bash
   php database/migrate.php --allow-development-database
   ```

6. **Provision the initial administrator**

   Create the first active administrator account interactively via CLI:

   ```bash
   php database/create-admin.php
   ```

7. **Start the local development server**

   ```bash
   php -S 127.0.0.1:8000 -t public dev-router.php
   ```

   Open `http://127.0.0.1:8000` in your browser.

---

## Environment Configuration

The repository includes `.env.example` for local development and `.env.testing.example` for isolated database testing.

Variables defined in `.env.example`:

```dotenv
APP_NAME=LifeDesk
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=lifedesk
DB_USERNAME=your_local_db_user
DB_PASSWORD=replace-with-local-password
DB_CHARSET=utf8mb4
```

For isolated testing, copy `.env.testing.example` to `.env.testing` and configure a dedicated `lifedesk_testing` database and restricted test user on `127.0.0.1`. See `tests/README.md` for details.

---

## Testing

Database-backed tests use `tests/bootstrap.php`, which loads `.env.testing` and enforces `APP_ENV=testing` with `DB_DATABASE=lifedesk_testing` on `127.0.0.1`. Tests refuse to run against the `lifedesk` development database.

### Preparing the Isolated Testing Database

1. Copy `.env.testing.example` to `.env.testing` and set your test database password.
2. Create `lifedesk_testing` and a dedicated `lifedesk_test`@`127.0.0.1` user with privileges limited to `lifedesk_testing.*`.
3. Run migrations against `lifedesk_testing` with `APP_ENV=testing`:

   ```powershell
   $env:APP_ENV = 'testing'
   php database/migrate.php
   Remove-Item Env:APP_ENV -ErrorAction SilentlyContinue
   ```

4. Optionally seed test fixtures if running integration/HTTP suites that require baseline test users:

   ```bash
   php tests/seed-testing-fixtures.php
   ```

### Test Execution Commands

Run standalone and database-backed PHP test scripts individually:

```bash
php tests/test-database-config.php
php tests/test-database.php
php tests/test-router.php
php tests/test-auth.php
php tests/test-landing-routes.php
```

Run JavaScript unit tests with Node.js:

```bash
node tests/test-theme-preference.js
node tests/test-theme-ui-scripts.js
```

### Historical Regression Baseline

As historical evidence from the Phase H5 release gate (not a new test execution performed for this documentation update), the last recorded regression baseline was **50 passed, 0 failed, 0 skipped** across the PHP and theme-preference test catalog, alongside passing execution of `tests/test-theme-ui-scripts.js`.

---

## Current Project Status

- Public landing page (`/`), bilingual `ID | EN` switching, and `/login` theme switcher integration are complete.
- **H5 Delivery Gate**: `PASS`.
- **Local Release Candidate**: Approved for local verification.
- **Production Deployment**: Not yet approved.
- **InfinityFree Deployment Blocker**: Currently blocked because the observed InfinityFree hosting runtime runs PHP 8.3 while LifeDesk requires PHP `>= 8.5` (see `docs/deployment-blocker-infinityfree.md`).

---

## Security Notes

- Never commit `.env` or `.env.testing` to version control (both are listed in `.gitignore`).
- Never publish database credentials, API tokens, or SQL database dumps.
- Always serve the application over HTTPS in production.
- Always use a separate production database with least-privilege credentials, distinct from local development and `lifedesk_testing`.

---

## Roadmap / Future Improvements

- Deploy to a production hosting environment that supports PHP `>= 8.5` and required extensions.
- Add static asset cache-busting versioning for CSS and JavaScript bundles.
- Extend the standalone theme switcher to additional public auth views such as `/register`.
- Configure automated CI execution for PHP linting, PHP test suites, and JavaScript unit tests.

---

## License

`composer.json` declares `"license": "MIT"`, while no standalone `LICENSE` file is currently present in the repository root. Until a `LICENSE` file is added, licensing terms beyond the `composer.json` metadata are not further specified.
