# LifeDesk deployment blocker: InfinityFree

**Status:** blocked and postponed  
**Audit date:** 2026-12-01

## Summary

The current LifeDesk project requires PHP `^8.5`. The InfinityFree account was last observed using PHP 8.3, and the live site reports that Composer requires PHP `>= 8.5.0`. The application cannot be deployed to that runtime as-is.

Deployment is postponed until the hosting account provides a PHP runtime that satisfies the project requirement. Keep the project requirement unchanged; do not bypass Composer's platform check.

## Evidence

- The root requirement is `php: ^8.5` in [`composer.json`](../composer.json).
- The lockfile records the same root platform requirement in [`composer.lock`](../composer.lock).
- Composer's generated [`platform_check.php`](../vendor/composer/platform_check.php) checks for `PHP_VERSION_ID >= 80500`.
- `composer prohibits php 8.4 --locked` identified only the LifeDesk root requirement as blocking PHP 8.4. The locked production dependencies accept PHP 8.4 or earlier; no package downgrade was identified as necessary.
- A static search of application and test PHP files found no known PHP 8.5-only syntax or functions. This is not runtime compatibility proof.
- The last observed InfinityFree account setting showed PHP 8.3. The current live site displays the Composer PHP-version error. The dashboard required login during the audit, so the selected version was not rechecked.
- The local verification runtime is PHP 8.5.4. `composer validate --no-check-publish` passed, and `composer check-platform-reqs --lock --no-dev` passed for PHP, `iconv`, and `pcre` on that local runtime only.

## Regression baseline

The project owner reports a baseline of **50 passed / 0 failed / 0 skipped**. The suite was not rerun during this read-only audit, and PHP 8.4 compatibility was not executed or certified.

## Changes and deployment actions

- No application source, `composer.json`, `composer.lock`, local configuration, or database was changed.
- No files were uploaded to InfinityFree.
- No deployment package was created.
- No secrets or database credentials are recorded in this document.

## Resume conditions

Resume deployment only after confirming that the hosting account actually runs PHP 8.5 or newer and provides the PHP extensions required by LifeDesk. Then verify the application on that hosting runtime before deployment. Until then, keep InfinityFree deployment paused.
