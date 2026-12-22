# Level Login Security

Brute force protection for the WordPress login. Locks out IP addresses after repeated failed logins, optionally blocks anyone who tries a username that doesn't exist, supports permanent blocks, and never locks out whitelisted IPs.

## Requirements

- WordPress 6.9+
- PHP 8.3+

## Installation

1. Upload the `lvl-login-security` folder to `wp-content/plugins/`.
2. Activate the plugin.
3. Go to **Login Security** in the admin menu.

**Whitelist your own IP first** (there's a button in the page header), especially before enabling unknown-username blocking.

## Features

| Feature | Details |
|---|---|
| Brute force lockout | Lock an IP after *N* failed logins within *M* minutes (defaults: 5 in 15 minutes). |
| Lockout duration | Configurable in minutes, hours, or days (default 60 minutes, max 1 year). Every login attempt during a lockout restarts the timer. |
| Unknown usernames | Optional: lock an IP out on the first attempt with a username or email that doesn't exist. |
| Permanent blocks | Flag any lockout as permanent, or add permanent blocks manually. Accepts single IPs or CIDR ranges (`203.0.113.0/24`, `2001:db8::/48`). |
| Whitelist | IPs and CIDR ranges that are never tracked or locked out. Whitelisting an IP lifts its active lockouts. |
| XML-RPC | On by default: turns XML-RPC off entirely and removes the pingback header and RSD link. |
| User REST endpoints | Optional (off by default): `/wp/v2/users` and everything below it return a 403 unless the user can `edit_posts`, so visitors can't list usernames. |
| Two-factor | Authenticator app (TOTP), emailed codes, and backup codes. Can be required for editors and above with a grace period, after which the dashboard (or login) is blocked until it's set up. See [Two-factor authentication](#two-factor-authentication). |
| IP detection | `REMOTE_ADDR` by default; can read `X-Forwarded-For`, `X-Real-IP`, `CF-Connecting-IP`, or `True-Client-IP` when the site is behind a proxy/CDN. The settings screen shows what each source currently reports. |
| Updates | Self-hosted updates from `wordpress.level-cdn.com`, same as Level's other plugins. |

Lockouts apply to everything that authenticates through `wp_authenticate()`: `wp-login.php`, XML-RPC, and REST API application passwords. Locked-out visitors still reach `wp-login.php`, but get the standard login page with only the lockout message: no form and no "Lost your password?" link, with HTTP status 403. The message is a generic "try again later" and doesn't say how long the lockout lasts. Requests posted straight to `wp-login.php` still count as attempts.

Safety rails: you can't permanently block your own current IP (even through a range), and you can't block an IP that's on the whitelist.

## Two-factor authentication

Settings live on the **Two-factor** tab. Each user manages their own under **Users > Two-factor** (or **Profile > Two-factor** for roles that can't manage users); their Profile screen also has a *Set up* / *Edit two-factor authentication* button. Any user can opt in; the policy decides who must.

| Setting | Default | Notes |
|---|---|---|
| Require for editors and above | Off | Users with `edit_others_posts`. Change with the `lvl_login_security_2fa_capability` filter. Whitelisted IPs still need two-factor. |
| Methods | All on | Authenticator app, email, backup codes. At least one of app/email stays on. Switching a method off doesn't remove it from users already using it. |
| Grace period | 3 days | Counted from each user's first login (or dashboard visit) after two-factor becomes required for them. |
| After the grace period | Block dashboard | **Block dashboard**: the user can log in but every dashboard page goes to setup, and other REST/AJAX requests are refused. **Block login**: the password step fails until an administrator unblocks them; anyone still logged in is logged out. With a grace period of 0, users always go to setup instead of being blocked, so there's always a way in. |
| Remember this device | On, 30 days | Shows a checkbox on the code screen. Changing a user's password (profile, administrator, WP-CLI or reset link) forgets all their remembered devices. |

**Login flow.** After a correct password, users with two-factor set up go to `wp-login.php?action=lvl_ls_2fa`. The session WordPress just created is destroyed and a short-lived (10 minute) HttpOnly cookie carries the challenge, so nothing sensitive is in the URL. `wp_login` is intercepted at priority 1 and fired again after the code is verified, so other plugins see one login. "Remember me", `redirect_to` and the in-dashboard re-login modal all work. Wrong codes count as failed logins for the IP lockout rules; 5 wrong codes send the user back to the password form.

**Storage and keys.** Authenticator secrets are encrypted with libsodium using a key derived from `LVL_LOGIN_SECURITY_2FA_KEY` if defined, otherwise the `AUTH_KEY`/`AUTH_SALT` salts. The key never touches the database. Changing it (or rotating salts without the constant) makes authenticator secrets unreadable. Affected users are still asked for a code, never let in with just a password: they log in with a backup code and set up their app again, or an administrator resets them (Users screen or `wp lvl-login-security 2fa reset`). To keep secrets stable across salt rotation, add a long random value to `wp-config.php`:

```php
define( 'LVL_LOGIN_SECURITY_2FA_KEY', 'paste-64-random-characters-here' );
```

Backup codes are stored with `password_hash()`; email codes, device tokens and challenge tokens are stored as keyed hashes.

**Single sign-on.** These logins skip the code and the setup enforcement:

- WP Engine user portal sign-on, detected as in WP 2FA 4.4.0: WP Engine must confirm the request ID, or the login must come from its `SignOnUserProvider::login_user()`. Its `nonce`/`install_name` URL parameters alone are never enough, so they can't be added to a password login to skip the code.
- Level DevOps SSO (`level-devops` plugin): its session is marked when it fires `level_devops_event` with `login`.
- Anything returning true from the `lvl_login_security_2fa_bypass` filter (receives the `WP_User`).

Application passwords aren't affected (they never use the login form).

**Recovering access.**

- **Users** screen: *Reset two-factor* (lost phone; removes the method, backup codes and remembered devices, and restarts the grace period) and *Unblock* (for users blocked after the grace period; they go straight to setup).
- WP-CLI: `wp lvl-login-security 2fa status|reset|unblock <user>` (ID, login or email).
- Emergency switch: `define( 'LVL_LOGIN_SECURITY_DISABLE_2FA', true );` in `wp-config.php` turns two-factor off without changing settings or user data.

## WP Activity Log

When [WP Activity Log](https://wordpress.org/plugins/wp-security-audit-log/) is active, the plugin registers its own events (IDs 3700–3720) under **Level Login Security** in WP Activity Log's event settings, where each can be switched on or off. WP Activity Log already records logins (once, after the two-factor code), failed passwords, unknown usernames and logouts, so those aren't duplicated.

| ID | Severity | Event |
|---|---|---|
| 3700 | High | IP address locked out (reason, username tried, attempts) |
| 3701 | High | IP address or range permanently blocked |
| 3702 | Medium | IP address unlocked |
| 3703 | High | IP address added to the whitelist |
| 3704 | Medium | IP address removed from the whitelist |
| 3705 | Low | Whitelist note changed |
| 3706 | Medium | Setting changed (previous and new value) |
| 3707 | Critical | Two-factor requirement turned off |
| 3708 | Critical | XML-RPC turned back on |
| 3709 | Medium | User set up or switched their two-factor method |
| 3710 | High | User turned off two-factor |
| 3711 | Low | User generated new backup codes |
| 3712 | Low | User forgot remembered devices |
| 3713 | Medium | Wrong two-factor code entered |
| 3714 | High | Too many wrong codes; sent back to the password form |
| 3715 | Medium | Logged in with a backup code (codes left) |
| 3716 | Low | Two-factor skipped on a remembered device |
| 3717 | Low | Two-factor skipped for single sign-on (WP Engine, Level DevOps, filter) |
| 3718 | High | Login refused (or logged out) for missing the grace period |
| 3719 | High | Administrator reset a user's two-factor (Users screen or WP-CLI) |
| 3720 | Medium | Administrator unblocked a user |

Attempts against an already locked-out IP and requests to a disabled XML-RPC aren't logged; they would flood the log.

## How it works

- `login_form_login` action: for a locked-out IP, renders the lockout page with core's `login_header()`/`login_footer()` and exits before WordPress processes the login.
- `authenticate` filter (priority 99, after core's handlers) replaces the result with an error while the IP is locked out, so a correct password can't bypass a lockout.
- While an IP is temporarily locked out, every attempt that submits a username or password restarts the lockout from the full duration. This includes attempts with the correct password, so an attacker can't learn the password from when the lockout ends. Just viewing the login page doesn't count.
- `wp_login_failed` records the attempt and creates a lockout when a rule triggers. The current error message is swapped for the lockout message straight away.
- Failed attempts are stored per IP and cleared when a lockout starts or is lifted.
- A daily cron job (`lvl_login_security_cleanup`) deletes attempts older than a day and temporary lockouts that expired more than 30 days ago. Until then they're visible under the **Expired** filter.

### Data

| Storage | Contents |
|---|---|
| `{prefix}lvl_login_security_lockouts` | Lockouts: IP/range, username tried, reason, attempts, permanent flag, note, created/expires (UTC) |
| `{prefix}lvl_login_security_attempts` | Failed attempts: IP, username, time (UTC) |
| `{prefix}lvl_login_security_whitelist` | Whitelisted IPs/ranges with notes |
| `lvl_login_security_settings` option | Settings |
| `lvl_login_security_db_version` option | Installed schema version |
| `lvl_login_security_2fa_*` user meta | Two-factor method, encrypted secret, hashed codes, remembered devices, grace start |

Deleting the plugin removes all of the above (on every site of a multisite network), including every user's two-factor data.

### Hooks

- `lvl_login_security_locked_out` (action): fires after an automatic lockout, receives the `Level\LoginSecurity\Lockout\Lockout` object. Useful for notifications or logging.
- `lvl_login_security_2fa_capability` (filter): capability that makes two-factor required. Default `edit_others_posts`.
- `lvl_login_security_2fa_bypass` (filter): return true to skip two-factor for a login. Receives `false` (or `true` for WP Engine sign-on) and the `WP_User`.
- `lvl_login_security_2fa_verified` / `lvl_login_security_2fa_failed` (actions): a code was accepted / rejected. Receive the `WP_User` and the method (`totp`, `email`, `backup`).
- `lvl_login_security_2fa_reset` (action): an administrator reset a user's two-factor. Receives the user ID.
- Lockouts and whitelist (actions): `lvl_login_security_blocked_permanently` and `lvl_login_security_unlocked` receive the `Lockout`; `lvl_login_security_whitelist_added` and `lvl_login_security_whitelist_removed` receive the `WhitelistEntry`; `lvl_login_security_whitelist_note_updated` receives the entry and the previous note.
- Two-factor (actions, all receive the `WP_User` first): `lvl_login_security_2fa_method_set` (method, previous method), `lvl_login_security_2fa_disabled` (previous method), `lvl_login_security_2fa_backup_codes_regenerated`, `lvl_login_security_2fa_devices_forgotten`, `lvl_login_security_2fa_too_many_attempts`, `lvl_login_security_2fa_backup_code_used` (codes left), `lvl_login_security_2fa_trusted_device`, `lvl_login_security_2fa_bypassed` (single sign-on name), `lvl_login_security_2fa_login_blocked`. `lvl_login_security_2fa_unblocked` receives the user ID.

### REST API

Namespace `lvl-login-security/v1`. Every route except `/two-factor` requires `manage_options`. The `/two-factor` routes act on the logged-in user only. Cookie-authenticated requests need a `wp_rest` nonce.

| Method | Route | Purpose |
|---|---|---|
| GET / POST | `/settings` | Read / update settings |
| GET | `/stats` | Dashboard figures and the current user's IP |
| GET | `/lockouts?status=active\|temporary\|permanent\|expired\|all&search=&page=&per_page=` | List lockouts |
| POST | `/lockouts` `{ip, note}` | Permanently block an IP or range |
| POST | `/lockouts/{id}/permanent` | Flag a lockout as permanent |
| DELETE | `/lockouts/{id}` | Unlock |
| GET / POST | `/whitelist` `{ip, note}` | List / add |
| POST / PUT / PATCH | `/whitelist/{id}` `{note}` | Change an entry's note |
| DELETE | `/whitelist/{id}` | Remove |
| GET / DELETE | `/two-factor` | Current user's status / turn off (refused when required) |
| POST | `/two-factor/totp`, `/two-factor/totp/confirm` `{code}` | Start / finish authenticator setup |
| POST | `/two-factor/email`, `/two-factor/email/confirm` `{code}` | Send / confirm an email code |
| POST | `/two-factor/backup-codes` | New backup codes (shown once) |
| DELETE | `/two-factor/devices` | Forget remembered devices |

## Development

No build step: CSS and JS are served as-is. JS is native ES modules loaded with the WordPress Script Modules API.

```bash
composer install     # dev tools: PHPCS (WPCS), PHPUnit
composer lint        # WordPress Coding Standards
composer lint:fix    # auto-fix what PHPCS can
composer test        # unit tests
composer check       # lint + test
```

Release zips don't need `vendor/`: `autoload.php` falls back to a built-in PSR-4 loader when Composer's autoloader is missing.

## License

GPL-2.0+
