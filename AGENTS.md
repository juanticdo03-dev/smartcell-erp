# AGENTS.md - SmartCell ERP

## 🚀 Key Commands & Verification
- **PHP Console Tests (Deals & Returns):**
  `/c/xampp/php/php.exe tests/devoluciones_mysql.php`
- **PHP Operational Reports Tests:**
  `/c/xampp/php/php.exe tests/reportes_operativos_mysql.php`
- **Frontend/Node.js Tests:**
  `node tests/reportes_frontend.cjs`
- **Database Connection:** MySQL / MariaDB via PDO (default database: `bd_smartcell`, test databases are created dynamically with prefix `smartcell_test_`).

## 📁 Architecture & Boundaries
- **Backend:** Plain PHP 8.x, procedural/modular structure with PDO transactions (`FOR UPDATE` locking), API endpoints in `api/`, security middleware in `helpers/security.php` (RBAC & CSRF tokens).
- **Frontend:** Vanilla JavaScript (ES6+), Tailwind CSS, SweetAlert2, Chart.js, Lucide Icons.
- **Database Migrations:** SQL files stored in `database/migrations/` and base schema in `database/bd_smartcell.sql`.
- **Strict Restrictions:** Do not read or modify local credentials files (e.g. `.env`, DB connection config files), `vendor/`, or `node_modules/`.

## ⚙️ Quirks & Conventions
- **Timezone:** Explicitly uses `America/Lima` for dates and commercial reports logic.
- **Database Testing:** Test scripts bootstrap isolated temporary databases automatically; ensure MySQL service is running and user has permission to create/drop test databases.
- **Security:** All AJAX requests require proper session authentication and Anti-CSRF token handling via headers/cookies.
- **Database Changes:** Any structural change to the database must be added as a new SQL file under `database/migrations/` (never run direct `ALTER`/`DROP` statements on `bd_smartcell`).
- **Code Edits:** Keep edits surgical and precise without altering existing Tailwind styles or receipt layouts unless explicitly requested.
- **Post-Change Verification:** Always run the corresponding verification script from `tests/` after modifying backend logic or reporting modules.
