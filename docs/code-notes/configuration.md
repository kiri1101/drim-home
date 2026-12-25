# Notes: configuration files outside PHP

## `.github/workflows/tests.yml`

**`on:`**

No `branches:` filter on pull_request — every PR gets CI regardless of its base.
A base-filtered trigger reports *no checks at all* (not a failure, not "pending") on a
PR stacked onto a feature branch, which is how PRs #62–#64 sat unverified for 2 months.

Deliberately using the default types [opened, synchronize, reopened]. Adding `edited`
to re-verify after a base change was tried and reverted: `edited` also fires on
title/body edits, and the only way to filter those out is a job-level `if` — but a
skipped job still publishes a check run under the same name, which overwrites the real
result. The PR then displays "skipping" for checks that had genuinely passed.

Residual gap, accepted: retargeting a PR does not re-run CI, so its checks still
describe the old merge result. After changing a base, push a commit or
`gh pr close <N> && gh pr reopen <N>` to force a fresh run.

**`env:`**

package:discover (composer post-autoload-dump) boots the app before .env exists in CI.
testing is exempt from the pepper + MaxMind fail-fast guards in AppServiceProvider.

**`extensions: mbstring, dom, fileinfo, curl, zip, bcmath, gd, intl, openssl, pdo, pdo_pgsql, pgsql, simplexml, redis`**

gd → UploadedFile::fake()->image(); bcmath → PaymentService bccomp;
pdo_pgsql/pgsql → Postgres test DB; intl → libphonenumber region maps;
simplexml → aws/aws-sdk-php (S3 filesystem driver);
redis → the cache and rate-limiter store (Phase C1).

**`- name: Install Composer dependencies`**

v4 is required for Node 24: it bumps the transitive actions/cache to v5.
actions/cache was the second half of the Node 20 deprecation annotation.

**`- name: Install Composer dependencies`**

v4 is required for Node 24: it bumps the transitive actions/cache to v5.
actions/cache was the second half of the Node 20 deprecation annotation.

## `.gitignore`

**`.playwright-mcp/`**

Browser-automation output (screenshots, console logs, accessibility-tree
dumps). Written automatically by the Playwright/Chrome DevTools MCP servers.
Never commit: the .yml snapshots are full text dumps of whatever page was
open, so driving an authenticated page writes its contents here.

## `public/.htaccess`

**`RewriteCond %{REQUEST_FILENAME} !-d`**

Redirect Trailing Slashes If Not A Folder...

**`RewriteCond %{REQUEST_FILENAME} !-d`**

Send Requests To Front Controller...

## `.claude/notify.ps1`

Claude Code notification hook — fires a native Windows 10/11 toast.

Triggered from .claude/settings.local.json on the "Notification" event.
Uses Windows Runtime APIs directly so no third-party PowerShell module is
required. Borrows the system PowerShell shortcut's AUMID so the toast has a
registered app identity (toasts from unregistered AUMIDs are silently dropped
by Windows). If you'd prefer a Claude-specific icon, register a custom AUMID
in HKCU:\Software\Classes\AppUserModelId\... and swap it in below.

## `phpunit.xml`

- `APP_LOCALE`: The shipped locale (#223), whatever a developer's .env says.
- `CACHE_LIMITER_STORE`: The limiter's counters stay in the array store, flushed between tests like the cache (#201).
- `FILESYSTEM_DISK`, `MEDIA_*_DISK`, `CHAT_DISK`, `VERIFICATION_DISK`: Local disks, so a developer's .env can never send test files to a real bucket (#300).
- `REDIS_DB`: Redis databases of their own, so a test's flush never wipes a developer's cache (Phase C1).
- `SLOW_QUERY_THRESHOLD_MS`: High, so the suite's own migrations and fixtures stay out of storage/logs/slow-queries; QueryMonitoringTest sets its own (#229).
