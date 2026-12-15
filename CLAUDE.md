# CLAUDE.md

Guidance for Claude Code when working in this repository.

## Project Overview

Level Login Security (`lvl-login-security`) is a WordPress plugin that locks out IPs after failed logins, optionally blocks unknown usernames immediately, supports permanent blocks (IP or CIDR) and an IP whitelist. Requires WordPress 6.9+ and PHP 8.3+.

## Commands

```bash
composer install     # dev dependencies
composer lint        # PHPCS with WordPress Coding Standards (phpcs.xml.dist)
composer lint:fix    # phpcbf
composer test        # PHPUnit unit tests (tests/Unit)
composer check       # lint + test; run before calling work done
```

There is no JS/CSS build. Assets in `assets/` are served as-is.

## Architecture

- Namespace `Level\LoginSecurity`, PSR-4 from `src/`. One class per file, `declare(strict_types=1)`, typed everything.
- `lvl-login-security.php`: header, constants (`LVL_LOGIN_SECURITY_*`), activation/deactivation closures, boots `Plugin` on `plugins_loaded`.
- `autoload.php`: Composer autoloader, or a PSR-4 fallback when `vendor/` is absent (release zips).
- `src/Plugin.php`: composition root. Builds every object with constructor injection and calls `register()` on each component. Classes never add hooks in their constructors.
- Layers:
  - `Network/`: `IpMatcher` (validation, normalization, CIDR matching), `IpResolver` (reads the client IP from `$_SERVER`), `ClientIp` (resolver + configured source).
  - `Settings/`: `Settings` (the `lvl_login_security_settings` option) and `SettingsSanitizer` (pure, unit tested).
  - `Lockout/` and `Whitelist/`: value objects (`Lockout`, `WhitelistEntry`), repositories (all SQL lives here, via `$wpdb->prepare()` with `%i` for table names), services holding the rules (`LockoutService`, `WhitelistService`).
  - `Auth/`: `LoginGuard` (`authenticate` priority 99 and `wp_login_failed`), `LockoutScreen` (replaces the wp-login.php form for locked-out IPs), `LockoutMessage` (shared error text).
  - `Rest/`: one controller per resource, all extending `RestController` (`manage_options` permission, maps `ValidationException` to `WP_Error`).
  - `Admin/AdminPage`: menu page, enqueues CSS and script modules, passes config via `script_module_data_@lvl-login-security/admin`. Markup lives in `templates/admin-page.php`.
  - `Database/Schema`: dbDelta tables; bump `Schema::VERSION` when table definitions change.
  - `Update/Updater`: self-hosted updates from wordpress.level-cdn.com (same contract as Schema Foundry).
- Services throw `Support\ValidationException` (code + translated message + HTTP status). They don't return `WP_Error`, so they stay unit-testable.
- All stored times are UTC `DATETIME`; the code works in Unix timestamps via `Support\Clock`.

## Front end

- `assets/js/`: ES modules, one class per file, `#private` fields, dependencies passed in. `admin.js` is the entry point and wires everything. Each module is registered in `AdminPage::MODULES` with a bare specifier (`@lvl-login-security/...`) so the import map carries version query strings. Add new modules there.
- Rows are rendered by cloning `<template>` elements from the PHP template and setting `textContent`. Never use `innerHTML` with API data.
- JS strings are translated in `Admin/Strings.php` and passed as module data.
- `assets/css/admin.css`: plain CSS, BEM blocks prefixed `lvl-ls`, tokens as custom properties on `.lvl-ls` (Schema Foundry palette).

## Conventions

- Prefix: `lvl_login_security_` (options, hooks, tables, cron), `lvl-login-security` (text domain, handles, REST namespace), `LVL_LOGIN_SECURITY_` (constants).
- Every PHP file has the `defined( 'WPINC' )` guard.
- Escape late in templates; REST args declare types/enums/bounds and sanitize callbacks.
