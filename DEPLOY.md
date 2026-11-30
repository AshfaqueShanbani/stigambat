# v5 — MVC + Security + Reports + SEO

## Structure (MVC)
- `index.php` — front controller for the public website (Router → `SiteController`).
- `src/Core` — Router, Controller, View, Filters (validated filters incl. gender).
- `src/Controllers` — Site, Report, Student, Security controllers.
- `src/Models` — Report (all reports), Student.
- `src/Services` — XlsxWriter + Zip (real Excel, no extensions), Export (xlsx/csv/pdf), WhatsApp, Seo.
- `src/Security` — Detector (attack patterns), Firewall (log + block), RateLimiter, Headers.
- `views/` — templates. `app/*.php` keep their URLs; converted pages just call their controller.
- `inc/pdf.php`, receipt / ID card / admission form designs are **unchanged**.

## Upload to cPanel
1. Upload all files (keep `config/config.php` from the server).
2. Open the website once — new tables (`security_events`, `blocked_ips`, `rate_limits`) are created automatically
   (or run `sql/update_v5_security.sql` in phpMyAdmin).
3. Admin → **Settings → Website, SEO & History**: city, year established, Facebook links, Google description, history timeline. Save.
4. Admin → **Security Center**: add your office IP under *Trusted IPs*.
5. When SSL is active, uncomment the two HTTPS lines in `.htaccess`.
6. Google Search Console → add the site → submit `https://YOURDOMAIN/sitemap.xml`.

## Tests
```
php tests/run.php                                                                   # unit tests
TEST_DB_HOST=127.0.0.1 TEST_DB_USER=root TEST_DB_NAME=stigambat_test php tests/run.php  # + integration (wipes that test DB)
TCMS_E2E_DB=stigambat_test php -S 127.0.0.1:8765 -t .   &   php tests/e2e.php http://127.0.0.1:8765/
```
The `tests/`, `src/`, `views/`, `sql/` folders and `*.md` files are blocked from the web by `.htaccess`.

## Developer account & Developer Console (`app/developer.php`)
- **Create the first Developer** — either:
  - log in as Administrator → open `app/developer.php` → fill the form (works only while no Developer exists), or
  - cPanel Terminal: `php tools/make_developer.php developer "Your Name"` (prints a password once; also resets a forgotten developer password).
- Developer = all admin rights + Developer Console: Overview, **Errors** (grouped, count, page, user, IP, stack trace, mark fixed, Excel),
  **Accounts** (create any role incl. admin, reset password, unlock, enable/disable, *login as* user), **System** (PHP, extensions, DB tables, folders, raw settings), **Tools** (maintenance mode, error display, cache, log cleanup).
- Developer accounts are hidden from admins (Users page) and cannot be edited or disabled by them.
- Errors are never shown to users: they get "Something went wrong #REF". Search that reference in Developer Console → Errors.
  If the database itself is down, errors go to `storage/logs/errors.log` (shown at the bottom of the Errors tab; folder is web-protected).
