# Dreeve on cPanel (PHP 8.5 fork)

This fork of [Dreeve](https://github.com/dreeveapp/dreeve) runs on the seangan.com cPanel hosting (CloudLinux, LiteSpeed), without Docker. It is set up for **https://dreeve.seangan.com**, with **https://seangan.com/dreeve** redirecting there.

Upstream Dreeve only supports Docker on PHP 8.6 with the zstd extension. This host offers up to PHP 8.5 and has no zstd extension. The maintainer won't support installs without Docker ([#2139](https://github.com/dreeveapp/dreeve/issues/2139)), so the fork is kept separately and not offered back as a pull request.

## What the fork changes

The changes are on the `php85-compat` branch. They are deliberately small, so upstream updates rebase easily.

| Change | Why |
|---|---|
| `composer.json`: `"php": ">=8.5"` (was `>=8.6`); `ext-zstd` no longer required | The host's newest PHP is 8.5. Dreeve's only PHP 8.6 function, `clamp()`, is already covered by `symfony/polyfill-php86`, which is in Dreeve's dependencies. |
| `src/Infrastructure/ValueObject/String/CompressedString.php` | Uses gzip when the zstd extension is missing. It reads either format by checking the data's first bytes, so zstd and gzip data can coexist. |
| 4 test builder files | They used readonly properties with default values, which only PHP 8.6 accepts. |
| `CreateBackupConsoleCommandTest` | Skipped when zstd is missing (see Backups). |
| `.github/workflows/php85.yml` | Lints every file with PHP 8.5, builds `fit-tool` and the country data, and runs the full test suite on PHP 8.5 **with zstd deliberately absent**. |

The `php84-compat` branch was an earlier, larger attempt for PHP 8.4. It isn't needed now that PHP 8.5 is available.

### Test results

On PHP 8.5 without zstd (11 Dec 2026):
- All 4,950 tests run and 4,900 pass.
- 48 failures are snapshot tests. The test library re-saves pages with libxml (`DOMDocument::saveHTML`), and the libxml on GitHub's Ubuntu runner writes characters differently from the one in Dreeve's Alpine Docker image: `·` vs `&middot;`, `[` vs `%5B`, `"&quot;…"` vs `'…'`. The pages Dreeve serves are the same. Several upstream snapshots even contain garbled text such as `I&acirc;&#128;&#153;ve`, which shows it's the serialiser.
- 1 failure is a JSON error message that PHP 8.6 words differently ("near location 1:33").
- 1 test is the built-in backup test, which is now skipped without zstd.

### Pulling in upstream updates

```
git fetch upstream
git rebase upstream/master php85-compat
```

Then check the `php85` workflow. Its lint step lists any new PHP 8.6-only syntax.

## What the hosting already has (checked in cPanel, 11 Dec 2026)

No support ticket is needed.

| Requirement | Status |
|---|---|
| PHP 8.5 | Installed (`/opt/alt/php85`). The account default is 8.2. The subdomain uses 8.5 through its `.htaccess` (see below). |
| intl, gd, pdo_sqlite, bcmath, mbstring, dom, xml, xmlreader, xmlwriter, curl, iconv, fileinfo, sqlite3, uri | Already enabled or built in for PHP 8.5. |
| opcache | Built into PHP 8.5. |
| Command line | cPanel **Terminal** works, and **SSH Access** is available. |
| zstd | Not available on this server. The fork's gzip fallback covers it. |

## How it's installed (done 11 Dec 2026)

| Piece | Where / how |
|---|---|
| Subdomain | `dreeve.seangan.com`, document root `/home/seangan/dreeve/public`. AutoSSL certificate is live. |
| Code | `/home/seangan/dreeve`, a clone of `php85-compat`. Dependencies were installed with `composer install --no-dev --optimize-autoloader --no-scripts`, using `/opt/alt/php85/usr/bin/php`. |
| PHP 8.5 | Set in `public/.htaccess` with `AddHandler application/x-httpd-alt-php85___lsphp .php`. The PHP selector's per-domain setting needs CloudLinux Isolates, which this account doesn't have, so the handler line does it instead. The rest of the account stays on 8.2. |
| Web routing | `public/.htaccess` sends every request that isn't a real file to `index.php`, and sets the security headers from Dreeve's Caddyfile. cPanel's own error-log block stays at the bottom. |
| Config | `.env.local` (mode 600, not in git) sets `APP_ENV=prod`, `APP_URL`, `TZ=Europe/Dublin`, `IMPORT_MODE=files`, an empty `TRUSTED_PROXIES` and the admin login. `APP_SECRET` was generated on the server. |
| Database | SQLite in `storage/database/`, created with `bin/console app:db:migrate`. |
| Country data | Built with `bin/console app:geography:build-countries-asset` into `resources/countries/`. |
| Redirect | `public_html/.htaccess`: `seangan.com/dreeve` and `www.seangan.com/dreeve` both 301 to `https://dreeve.seangan.com`. |
| Scheduled job | `*/15 * * * *`: `app:cron:run-file-import`, guarded by `flock`, logging to `storage/cron.log`. |
| File imports | Drop FIT/GPX/TCX files into `storage/files/watch/`. |

Use the PHP 8.5 binary for every console command. The default `php` on the command line is 8.2:

```
cd ~/dreeve && /opt/alt/php85/usr/bin/php bin/console <command>
```

### Still to do

1. **Admin password:** run `bin/console security:hash-password` and put the hash in `.env.local` as `ADMIN_PASSWORD_HASH='…'` (single quotes). Until then, nobody can log in to `/admin`.
2. **fit-tool** (only for .FIT files in file mode): download the `fit-tool-linux-amd64` artifact from the `php85` workflow, upload it as `~/bin/fit-tool`, run `chmod +x` on it, and add `PATH=/home/seangan/bin:/usr/bin:/bin` at the top of the crontab.
3. **Strava API import during the trial:** see Importing below. Switch `IMPORT_MODE=stravaApi`, then change the cron job's command to `app:cron:run-strava-import`.

### Updating Dreeve later

```
cd ~/dreeve && git pull
/opt/alt/php85/usr/bin/php /usr/local/bin/composer install --no-dev --optimize-autoloader --no-scripts
/opt/alt/php85/usr/bin/php bin/console app:db:migrate --no-interaction
/opt/alt/php85/usr/bin/php bin/console cache:clear
```

### Why a subdomain and not seangan.com/dreeve

Dreeve doesn't fully work under a sub-path; its docs say `APP_URL` "should point at the root of a domain or subdomain". A pull request that tried to add full sub-path support was closed unmerged ([#2887](https://github.com/dreeveapp/dreeve/pull/2887)). A subdomain on the same cPanel account, with the `/dreeve` redirect, avoids the problem.

## Importing: Strava API first, then files

Strava now only allows API access while the app owner has a Strava subscription.

1. **First import, during the Strava trial (ends 9 Jan 2027):** set `IMPORT_MODE=stravaApi` in `.env.local`, and switch the cron job to `app:cron:run-strava-import`. Add `STRAVA_CLIENT_ID`, `STRAVA_CLIENT_SECRET` and `STRAVA_REFRESH_TOKEN`. Get the refresh token through Dreeve's own Strava authorisation page, not the token shown on Strava's API settings page. Dreeve imports a limited number of activities per run to stay within Strava's rate limits, so let the cron job run until it has caught up.
2. **After cancelling the subscription:** switch back to `IMPORT_MODE=files` and `app:cron:run-file-import`. Drop new FIT, GPX or TCX files into `storage/files/watch/`, either from Strava's free bulk export or straight from your Garmin. The cron job imports them.

Everything already imported stays in Dreeve when you switch.

## Backups

Dreeve's built-in backup (`app:backup:create`) uses `tar --zstd`, so it isn't used here. Use **cPanel → Backup** instead. It covers `~/dreeve/storage`, which holds the SQLite database and files.
