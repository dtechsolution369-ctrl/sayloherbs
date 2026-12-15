# Saylo Herbs India — Website Modernization

Modernized PHP 8.3 + MySQL/MariaDB codebase for **Saylo Herbs India** (`sayloherbs.com`).

> **Confidential:** Company-owned source code. Never push to external repositories or deploy to production without explicit approval.

## Technology Stack

- **Backend:** PHP 8.3 (zero external frameworks/Composer dependencies)
- **Database:** Local MySQL 8.0 (`sayloherbs_local`) / Production Hostinger MariaDB
- **Frontend:** Vanilla HTML5, CSS3, ES5/ES6 JavaScript (UTF-8)
- **Version Control:** Local Git (`main` + `modernize/phase4-5`)

## Directory Structure

```text
sayloherbs.com/
├── public/                 # Web document root
│   ├── .htaccess           # Apache security headers & caching
│   ├── index.html          # Storefront markup (no inline CSS/JS)
│   ├── saylo_admin.html    # Sanitized admin panel markup (no credentials)
│   ├── saylo_api.php       # Thin API front controller
│   ├── banner_manager.php  # Auth + CSRF protected banner uploader
│   ├── settings_manager.php# Auth + CSRF protected settings manager
│   ├── video_manager.php   # Auth + CSRF protected video manager
│   ├── check_banners.php   # Auth protected banner status JSON
│   ├── assets/
│   │   ├── css/            # main.css, components.css, responsive.css, admin.css
│   │   └── js/             # api.js, banners.js, products.js, ui.js, main.js, admin/
│   ├── image/              # Legacy product asset directory
│   └── images/             # Product/hero uploads (+ .htaccess disabling PHP execution)
├── app/
│   ├── Controllers/        # PublicController, AdminController, BackupController
│   ├── Helpers/            # Env, Logger, Response
│   ├── Middleware/         # Auth (sessions, CSRF, rate limiting)
│   └── Services/           # SettingsService, UploadService, BackupService
├── config/
│   ├── app.php             # App bootstrap, PSR-4 autoloader, security config
│   ├── database.php        # Shared PDO factory (.env or legacy fallback)
│   └── saylo_config.php    # Local legacy DB credentials (gitignored)
├── database/
│   ├── schema/schema.sql   # Structure-only DDL snapshot (no data/secrets)
│   └── migrations/         # Proposed versioned migration SQL files
├── storage/                # Private storage outside public/ (gitignored)
│   ├── backups/            # Safe JSON backups
│   ├── data/               # products_data.json snapshot
│   ├── legacy/             # Archived legacy HTML files
│   └── logs/               # app.log & rate_limit.json
├── tests/
│   └── run_tests.php       # Automated API, auth, isolation & unit tests
├── docs/                   # Project status, architecture, API, security & ops docs
└── .env.example            # Safe environment template (no real secrets)
```

## Local Development

Start the PHP built-in development server bound to `127.0.0.1`:

```powershell
php -S 127.0.0.1:8000 -t public
```

- Storefront: `http://127.0.0.1:8000/`
- Admin panel: `http://127.0.0.1:8000/saylo_admin.html`
- Public API: `http://127.0.0.1:8000/saylo_api.php?action=public_data`
- Product JSON: `http://127.0.0.1:8000/saylo_api.php?action=get_products_file`

## Running Tests

```powershell
php tests\run_tests.php
```

See [docs/TESTING.md](docs/TESTING.md), [docs/PROJECT_STATUS.md](docs/PROJECT_STATUS.md), and [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) for full details.
