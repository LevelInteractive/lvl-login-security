# CLAUDE.md

Guidance for Claude Code when working in this repository.

## Project Overview

Level Login Security (`lvl-login-security`) is a WordPress plugin that locks out IPs after failed logins, optionally blocks unknown usernames immediately, supports permanent blocks (IP or CIDR) and an IP whitelist, can disable XML-RPC and the user REST endpoints, and adds two-factor authentication (authenticator app, email, backup codes) with an enforcement policy. Requires WordPress 6.9+ and PHP 8.3+.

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
  - `Auth/`: `LoginGuard` (`authenticate` priority 99 and `wp_login_failed`), `LockoutScreen` (replaces the wp-login.php form for locked-out IPs), `LockoutMessage` (shared error text), `XmlRpcBlocker`, `UsersEndpointBlocker` (`/wp/v2/users` needs `edit_posts`).
  - `TwoFactor/`: `Policy` (who must use 2FA and their `TwoFactorState`), `Methods/` (`TotpMethod`, `EmailMethod`, `BackupCodes`), `Totp/` (RFC 6238), `Crypto/` (`KeyRing`, `SecretBox`), `UserState` (all `lvl_login_security_2fa_*` user meta), `LoginChallenge` (`wp_login` priority 1 + `login_form_lvl_ls_2fa`), `Enforcer` (grace notices, dashboard/REST/login blocking), `SessionBypass` (WP Engine via `WpEngineSignOn`, Level DevOps SSO, filter; model bypass detection on WP 2FA 4.4.0, never trust request parameters alone), `SetupService` (rules for the user's own page). Kill switch: `LVL_LOGIN_SECURITY_DISABLE_2FA`.
  - `ActivityLog/`: `ActivityLogSubscriber` listens to the plugin's own `lvl_login_security_*` actions and logs them through an `EventLogger` (`WsalLogger` for WP Activity Log; no-op when it's inactive). `Events` holds the IDs (3700–3749 reserved) and definitions, registered on `wsal_custom_alerts_register`. New loggable behaviour: fire an action in the service, then map it in the subscriber.
  - `Admin/TwoFactorPage` (Users > Two-factor), `Admin/UsersTwoFactorColumn` (Users screen column and Reset/Unblock), `Cli/TwoFactorCommand` (`wp lvl-login-security 2fa`).
  - `Rest/`: one controller per resource, all extending `RestController` (`manage_options` permission, maps `ValidationException` to `WP_Error`). `TwoFactorController` is the exception: any logged-in user, own account only.
  - `Admin/AdminPage`: menu page, enqueues CSS and script modules, passes config via `script_module_data_@lvl-login-security/admin`. Markup lives in `templates/admin-page.php`.
  - `Database/Schema`: dbDelta tables; bump `Schema::VERSION` when table definitions change.
  - `Update/Updater`: self-hosted updates from wordpress.level-cdn.com (same contract as Schema Foundry).
- Services throw `Support\ValidationException` (code + translated message + HTTP status). They don't return `WP_Error`, so they stay unit-testable.
- All stored times are UTC `DATETIME`; the code works in Unix timestamps via `Support\Clock`.

## Front end

- `assets/js/`: ES modules, one class per file, `#private` fields, dependencies passed in. Entry points: `admin.js` (settings screen) and `two-factor.js` (user setup page). Each page lists its modules in its `MODULES` const (`AdminPage`, `TwoFactorPage`), paths relative to `assets/`; `Admin\ScriptModules` registers them with bare specifiers (`@lvl-login-security/...`) so the import map carries version query strings.
- `assets/vendor/qrcode-generator/`: unmodified MIT library (v2.0.4), loaded as a script module by `QrCode.js`. Don't edit it; replace it to upgrade.
- Rows are rendered by cloning `<template>` elements from the PHP template and setting `textContent`. Never use `innerHTML` with API data.
- JS strings are translated in `Admin/Strings.php` and passed as module data.
- `assets/css/admin.css`: plain CSS, BEM blocks prefixed `lvl-ls`, tokens as custom properties on `.lvl-ls` (Schema Foundry palette).

## Conventions

- Prefix: `lvl_login_security_` (options, hooks, tables, cron), `lvl-login-security` (text domain, handles, REST namespace), `LVL_LOGIN_SECURITY_` (constants).
- Every PHP file has the `defined( 'WPINC' )` guard.
- Escape late in templates; REST args declare types/enums/bounds and sanitize callbacks.
