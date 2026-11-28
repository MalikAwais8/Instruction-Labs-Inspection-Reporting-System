# Deployment and maintenance playbook

## 1. Sources of truth

| Area | Source of truth | Never overwrite from the other side |
|---|---|---|
| Application source | Git repository | Live file-manager edits |
| Live configuration | `htdocs/.env` on the hosting account | `.env` from Git or from another machine |
| Live data | Hosting MySQL database | A local SQL dump imported over the live database |
| Runtime files | `htdocs/storage/` on the hosting account | `storage/` contents from Git or a local machine |

Git and the live site are **not automatically synchronised**. A push updates the repository only. Deployment is a separate, deliberate step.

---

## 2. Normal update cycle

1. Work locally in `C:\xampp\htdocs\inslab`.
2. Make the change.
3. Run checks:

   ```powershell
   C:\xampp\php84-test\php.exe -l path\to\changed.php
   C:\xampp\php84-test\php.exe tests\run.php
   ```

4. Review what changed:

   ```powershell
   git status --short
   git diff
   ```

5. Commit and push:

   ```powershell
   git add .
   git commit -m "Short description of the change"
   git push
   ```

6. Tag meaningful releases:

   ```powershell
   git tag -a v0.2.0 -m "Release v0.2.0"
   git push --tags
   ```

---

## 3. Deploying code to InfinityFree

1. Take a backup of the live database first (phpMyAdmin → Export → SQL).
2. Download the changed files from the Git commit/tag, or create a ZIP from the local project.
3. Exclude these from any deployment ZIP:

   ```text
   .env
   it_lab_inspection_hosted.sql
   /vendor/          (unless Composer dependencies changed)
   /storage/logs/*
   /storage/sessions/*
   /storage/cache/*
   /storage/reports/*
   /storage/uploads/*
   /storage/backups/*
   ```

4. Upload only the changed files through FTP or the InfinityFree file manager.
5. Do **not** overwrite the live `.env` or live `storage/`.
6. If `composer.json` / `composer.lock` changed, run `composer install` locally and upload the updated `/vendor/` folder too.
7. Open the site and smoke-test the affected feature.
8. Check `storage/logs/php-error.log` if anything fails.

---

## 4. Deploying database changes

Never re-import a full local SQL dump over the live database. It overwrites users, password hashes, settings, audit history and live data.

For every database change:

1. Add a numbered migration in `database/migrations/` locally.
2. Apply it locally with:

   ```powershell
   C:\xampp\php84-test\php.exe bin\console migrate
   ```

3. Produce a **targeted SQL patch** containing only the required `CREATE TABLE`, `ALTER TABLE`, `UPDATE` or `INSERT IGNORE` statements.
4. Back up the live database.
5. Paste the targeted patch into phpMyAdmin → SQL and run it.
6. Record the migration in the live ledger:

   ```sql
   INSERT INTO migrations (migration, batch, execution_time_ms, applied_at)
   VALUES ('0027_your_migration_name', 27, 0, NOW(6));
   ```

7. Run the database verification queries from this playbook's companion checks and confirm the app still loads.

Use `INSERT IGNORE` for seed rows so administrator choices survive later migrations.

---

## 5. Rollback

Code rollback:

1. Check out the previous Git tag/commit locally.
2. Upload the previous version of the affected files.
3. Keep the live `.env` and `storage/` untouched.

Database rollback:

1. Restore the phpMyAdmin SQL backup taken before the change.
2. Re-check the `migrations` ledger.
3. Re-upload the previous code version if the schema reverted.

Because a restored backup also restores the `migrations` table, the ledger should again match the restored schema.

---

## 6. Golden rules

- Never edit live PHP files directly in the file manager.
- Never commit `.env`, live SQL dumps, password hashes, audit logs or uploaded files.
- Never import a full dump over an existing live database.
- Always back up before touching code or schema.
- Always deploy from a known Git commit/tag.
- Always smoke-test after deployment and check the error log.
