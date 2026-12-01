# Database operations

Run migrations only from the LifeDesk project directory:

```powershell
php database/migrate.php
```

The migration runner refuses configurations and live connections that are not named `lifedesk`. It records applied migrations in the `migrations` table and skips them on later runs.

After migration, provision the first administrator interactively:

```powershell
php database/create-admin.php
```

Supply the name and email at the prompts, then enter and confirm a unique password of at least 12 characters. On Windows, the script uses PowerShell's secure prompt so password entry is not echoed. The script does not contain, print, or log a password. Do not put passwords in command arguments, environment variables, migration files, source control, or documentation.
