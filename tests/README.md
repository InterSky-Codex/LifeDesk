# Isolated database tests

Database-backed tests require a dedicated MySQL/MariaDB database named
`lifedesk_testing`. They refuse to start unless `.env.testing` selects
`APP_ENV=testing` and that exact database name. The development database
`lifedesk` is rejected before a PDO connection is created. Testing connections
are also restricted to `127.0.0.1`.

## Manual setup

1. Copy `.env.testing.example` to `.env.testing` and set credentials for a
   test-only database account. `.env.testing` is ignored by Git.
2. Open a MySQL/MariaDB administration client. The statements below create
   only `lifedesk_testing`; do not substitute or modify `lifedesk`.
3. Prefer a database account with privileges only on `lifedesk_testing`. After
   choosing a local password, run the following statements manually against
   the database server:

   ```sql
   CREATE DATABASE lifedesk_testing
     CHARACTER SET utf8mb4
     COLLATE utf8mb4_0900_ai_ci;
   CREATE USER 'lifedesk_test'@'127.0.0.1' IDENTIFIED BY 'choose-a-local-password';
   GRANT ALL PRIVILEGES ON lifedesk_testing.* TO 'lifedesk_test'@'127.0.0.1';
   ```

   These statements are instructions only; the project does not create users
   or databases automatically. Existing migrations require
   `utf8mb4_0900_ai_ci`; verify that the installed server supports this
   collation before continuing. Otherwise stop rather than applying
   incompatible migrations as part of this setup.
4. First run the read-only connection check:

   ```powershell
   php tests\test-database.php
   ```

   Continue only if it reports `lifedesk_testing`.
5. To prepare the test schema, explicitly select the testing environment for
   the migration process. The migration runner verifies both its configured
   target and `SELECT DATABASE()` before applying migrations:

   ```powershell
   $previousAppEnv = $env:APP_ENV
   $env:APP_ENV = 'testing'
   try {
       php database\migrate.php
   } finally {
       if ($null -eq $previousAppEnv) {
           Remove-Item Env:APP_ENV -ErrorAction SilentlyContinue
       } else {
           $env:APP_ENV = $previousAppEnv
       }
   }
   ```

6. Run database-backed tests only after the read-only check and test-schema
   setup succeed. The task integration and HTTP tests require at least two
   active users in `lifedesk_testing`; the HTTP-server test also requires an
   existing task owned by an active user. Provision fixtures only in the
   testing database. Fixture creation is not automated by this setup.

Development migrations to `lifedesk` require an explicit opt-in and are only
accepted with `APP_ENV=local`:

```powershell
php database\migrate.php --allow-development-database
```

Do not pass this flag when preparing or running tests. Testing migrations use
`APP_ENV=testing` and are restricted to `lifedesk_testing`.

## Test commands

These tests do not connect to a database and are safe before database setup:

```powershell
php tests\test-database-config.php
php tests\test-dashboard-service.php
php tests\test-task-foundation.php
php tests\test-router.php
php tests\test-settings-controller.php
php tests\test-workspace-controller.php
```

Database-backed runners use `tests/bootstrap.php`, which loads
`.env.testing`, validates the environment before application bootstrap, and
verifies `SELECT DATABASE()` before returning a PDO connection:

```powershell
php tests\test-database.php
php tests\test-migration-schema-inspector.php
php tests\test-auth.php
php tests\test-task-integration.php
php tests\test-task-http.php
php tests\test-task-http-server.php
```

Transactions in DML tests are cleanup, not an isolation boundary. The database
name and active server-selected database are independently checked first.
