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
| IP detection | `REMOTE_ADDR` by default; can read `X-Forwarded-For`, `X-Real-IP`, `CF-Connecting-IP`, or `True-Client-IP` when the site is behind a proxy/CDN. The settings screen shows what each source currently reports. |
| Updates | Self-hosted updates from `wordpress.level-cdn.com`, same as Level's other plugins. |

Lockouts apply to everything that authenticates through `wp_authenticate()`: `wp-login.php`, XML-RPC, and REST API application passwords. Locked-out visitors still reach `wp-login.php`, but get the standard login page with only the lockout message: no form and no "Lost your password?" link, with HTTP status 403. The message is a generic "try again later" and doesn't say how long the lockout lasts. Requests posted straight to `wp-login.php` still count as attempts.

Safety rails: you can't permanently block your own current IP (even through a range), and you can't block an IP that's on the whitelist.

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

Deleting the plugin removes all of the above (on every site of a multisite network).

### Hooks

- `lvl_login_security_locked_out` (action): fires after an automatic lockout, receives the `Level\LoginSecurity\Lockout\Lockout` object. Useful for notifications or logging.

### REST API

Namespace `lvl-login-security/v1`. Every route requires `manage_options`. Cookie-authenticated requests need a `wp_rest` nonce.

| Method | Route | Purpose |
|---|---|---|
| GET / POST | `/settings` | Read / update settings |
| GET | `/stats` | Dashboard figures and the current user's IP |
| GET | `/lockouts?status=active\|temporary\|permanent\|expired\|all&search=&page=&per_page=` | List lockouts |
| POST | `/lockouts` `{ip, note}` | Permanently block an IP or range |
| POST | `/lockouts/{id}/permanent` | Flag a lockout as permanent |
| DELETE | `/lockouts/{id}` | Unlock |
| GET / POST | `/whitelist` `{ip, note}` | List / add |
| DELETE | `/whitelist/{id}` | Remove |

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
