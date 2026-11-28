# University IT Lab Inspection & Reporting System

Modular, database-driven web application for recurring IT Lab inspections, equipment
condition monitoring, damage tracking and management reporting.

**Status: Phase 2 running locally — authentication, RBAC with delegated administration, audit
trail, administration screens, migrations and seeders are implemented. Modules still to come:
inspection workflows, scheduling, damage reports, PDF reporting and share links.**

> **Schema verification:** the full 32-table DDL in `docs/03-schema.md` was executed against a
> real MariaDB 10.4.32 server and the same DDL is shipped as migrations (`database/migrations/`)
> plus a ready-to-import dump (`it_lab_inspection_full.sql`). One defect was found and fixed
> during verification (circular FK between `inspection_requirements` and `inspections` → deferred
> `ALTER TABLE`). See `docs/03-schema.md` §8–§9.

---

## Running it on XAMPP

1. Start **Apache** and **MySQL/MariaDB** from the XAMPP control panel.
2. Import `it_lab_inspection_full.sql` into phpMyAdmin (database `it_lab_inspection`). Select the
   database first — the dump contains no `CREATE DATABASE`/`USE` statement.
3. Copy the settings in `.env` if you need to change them (it already points at
   `it_lab_inspection` on `127.0.0.1:3306`). Generate an application key:

   ```
   php bin/console key:generate
   ```

4. Open the application:

   * http://localhost/inslab/public
   * http://localhost/inslab/public/index.php (works without mod_rewrite)

   The front controller lives in `public/`, so the project folder itself must not be the
   document root. If you make `inslab/public` the document root (or an Apache `Alias`/`VirtualHost`),
   both URL styles keep working — the application derives its base path from the request.

5. Sign in with the system owner account and the **temporary password printed by
   `php bin/console admin:create`**. The first sign-in forces a password change.

   Owner e-mail: `muhammad.awais@cust.edu.pk`
   Only `@cust.edu.pk` accounts may exist (`ALLOWED_EMAIL_DOMAINS`, editable in Admin → Settings).

---

## Command line

```
php bin/console list                 # show every command
php bin/console health               # PHP, .env, storage, database and migration checks
php bin/console migrate              # apply pending migrations
php bin/console migrate:status       # per-migration status table
php bin/console migrate:rollback     # roll back the last batch (--steps=N)
php bin/console db:seed              # run the seeders (idempotent)
php bin/console permissions:sync     # rebuild the permissions table from config/permissions.php
php bin/console admin:create         # create the initial system owner
php bin/console admin:reset-password --email=user@cust.edu.pk
php bin/console settings:list        # system_settings (--group=general)
php bin/console settings:set --key=general.timezone --value=Asia/Karachi
php bin/console key:generate         # write APP_KEY into .env
php bin/console assets:publish       # copy vendor front-end assets into public/assets/vendor
php bin/console install              # migrate + seed in one step
php tests/run.php                    # test suite (also: composer test)
```

---

## Documentation index

| # | Document | Contents |
|---|---|---|
| 1 | [`docs/01-architecture.md`](docs/01-architecture.md) | Architecture proposal, runtime model, directory layout, configuration strategy, local-asset strategy, service contracts |
| 2 | [`docs/02-erd.md`](docs/02-erd.md) | ERD (Mermaid), cardinality rules, deletion/archival policy |
| 3 | [`docs/03-schema.md`](docs/03-schema.md) | Full DDL for all 32 tables, indexes, FK policies, seed data, transaction boundaries, migration strategy |
| 4 | [`docs/04-permissions.md`](docs/04-permissions.md) | Permission catalogue, role matrix, delegated-administration rules G1–G12, enforcement points, worked examples |
| 5 | [`docs/05-routes.md`](docs/05-routes.md) | Complete route list with required permissions, CLI commands, HTTP status semantics |
| 6 | [`docs/06-roadmap.md`](docs/06-roadmap.md) | Phases 1–9 with scope and exit criteria, working rules, risk register |
| 7 | [`docs/07-open-questions.md`](docs/07-open-questions.md) | Open client decisions with implemented defaults |

---

## Design snapshot

* **Stack:** PHP 8.0+ syntax baseline (8.2+ recommended in production), MySQL 8 / MariaDB 10.4+,
  PDO prepared statements, Bootstrap 5 + vanilla JS + Chart.js served locally, dompdf for PDF,
  no Node.js runtime, no paid services.
* **Architecture:** single front controller (`public/index.php`), custom router, middleware pipeline,
  Controller → Service → Repository → PDO, server-rendered views, migrations + seeders.
* **Authorisation:** database-driven RBAC with per-user allow/deny overrides, delegated
  administration (a Manager IT gains administrative powers **only** by explicit delegation),
  owner floor, self-escalation prevention and last-owner protection.
* **Data integrity:** one transaction per inspection submission (inspection + answers + damage +
  audit), race-safe reference numbers (`INS-2026-00001`, `DMG-2026-00001`), immutable checklist
  versions with wording snapshots, overdue/missed computation without cron.
* **Portability:** Windows/XAMPP, shared hosting, university Linux/Apache and VPS from the same
  codebase; environment-based configuration; private storage outside the document root.

---

## Repository layout

```
inslab/
├── app/            Controllers · Models · Services · Middleware · Support · Views · Helpers · Console
├── config/         app.php · database.php · permissions.php · security.php · mail.php
├── database/       migrations/ · seeders/
├── public/         index.php · .htaccess · assets/{css,js,vendor}
├── routes/         web.php
├── storage/        logs · sessions · cache · reports · uploads · backups   (outside document root)
├── bin/console     CLI entry point
├── tests/          run.php — dependency-free test runner
├── docs/           design + operations guides
├── .env            local configuration (never commit)
├── .env.example    configuration template (no secrets)
├── it_lab_inspection_full.sql   ready-to-import schema + baseline seed
└── composer.json
```

---

## Licence / ownership

Internal university project. All configuration is environment-driven; no credentials, domain
names or absolute server paths appear in the source tree.
