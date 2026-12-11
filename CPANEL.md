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
| PHP 8.5 | Available in **Select PHP Version**, per domain. The account default is 8.2. |
| intl, gd, pdo_sqlite, bcmath, mbstring, dom, xml, xmlreader, xmlwriter, curl, iconv, fileinfo, sqlite3, uri | Already enabled or built in for PHP 8.5. |
| opcache | Built into PHP 8.5. |
| Command line | cPanel **Terminal** works, and **SSH Access** is available. |
| zstd | Not available on this server. The fork's gzip fallback covers it. |

## Installing

1. **Subdomain:** in cPanel → Domains, create `dreeve.seangan.com`, with its document root at `/home/seangan/dreeve/public`.
2. **PHP:** in Select PHP Version → Per Domain Settings, set `dreeve.seangan.com` to **8.5**.
3. **Code:** in Terminal, run `git clone -b php85-compat https://github.com/boardtc/dreeve.git ~/dreeve`, then `cd ~/dreeve && composer install --no-dev --optimize-autoloader`. Use the PHP 8.5 binary, for example `/opt/alt/php85/usr/bin/php`, if the default `php` on the command line is 8.2.
4. **Extra build steps** (Dreeve's Docker image does these for you):
   - Run `php bin/console app:geography:build-countries-asset` to build the country boundary data for the heatmap and countries pages.
   - Install `fit-tool`, needed to import Garmin .FIT files in file mode. The `php85` workflow builds a static Linux binary and saves it as the `fit-tool-linux-amd64` artifact. Upload it to `~/bin/fit-tool`, run `chmod +x` on it, and make sure `~/bin` is on the `PATH` that PHP and cron see.
5. **Config:** create `.env.local` with `APP_ENV=prod`, `APP_URL=https://dreeve.seangan.com`, the admin login and the Strava settings (see Importing). Make `storage/` and `build/` writable.
6. **Redirect:** in cPanel → Domains → Redirects, send `seangan.com/dreeve` to `https://dreeve.seangan.com` (permanent).
7. **Scheduled jobs:** Docker Dreeve runs a background daemon. On cPanel, cron jobs do the same work, for example:
   - every 15 min: `cd ~/dreeve && /opt/alt/php85/usr/bin/php bin/console app:import:strava` (or `app:import:files`)

### Why a subdomain and not seangan.com/dreeve

Dreeve doesn't fully work under a sub-path; its docs say `APP_URL` "should point at the root of a domain or subdomain". A pull request that tried to add full sub-path support was closed unmerged ([#2887](https://github.com/dreeveapp/dreeve/pull/2887)). A subdomain on the same cPanel account, with the `/dreeve` redirect, avoids the problem.

## Importing: Strava API first, then files

Strava now only allows API access while the app owner has a Strava subscription.

1. **First import, during the Strava trial (ends 9 Jan 2027):** set `IMPORT_MODE=stravaApi` with `STRAVA_CLIENT_ID`, `STRAVA_CLIENT_SECRET` and `STRAVA_REFRESH_TOKEN`. Get the refresh token through Dreeve's own Strava authorisation page, not the token shown on Strava's API settings page. Dreeve imports a limited number of activities per run to stay within Strava's rate limits, so let the cron job run until it has caught up.
2. **After cancelling the subscription:** switch to `IMPORT_MODE=files`. Drop new FIT, GPX or TCX files into the `watch/` folder, either from Strava's free bulk export or straight from your Garmin. The cron job imports them.

Everything already imported stays in Dreeve when you switch.

## Backups

Dreeve's built-in backup (`app:backup:create`) uses `tar --zstd`, so it isn't used here. Use **cPanel → Backup** instead. It covers `~/dreeve/storage`, which holds the SQLite database and files.
