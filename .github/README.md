# Dreeve for shared hosting

**Run [Dreeve](https://github.com/dreeveapp/dreeve), the self-hosted dashboard for your Strava and fitness data, on ordinary web hosting: cPanel, Plesk, DirectAdmin and similar. No Docker, no VPS.**

> [!IMPORTANT]
> This is an **unofficial** fork. It isn't made or supported by the Dreeve project. For Dreeve itself, its features and its official Docker install, go to [dreeveapp/dreeve](https://github.com/dreeveapp/dreeve) and [docs.dreeve.app](https://docs.dreeve.app). Please don't report problems with this fork to the Dreeve project.

## Why this fork exists

Official Dreeve only runs in Docker, on PHP 8.6 with the `zstd` extension. Most shared hosting can't run Docker, offers PHP up to 8.5, and doesn't have `zstd`. The Dreeve maintainer has said installs without Docker won't be supported ([#2139](https://github.com/dreeveapp/dreeve/issues/2139)), so this fork does the small amount of work needed and keeps up with upstream releases.

Everything Dreeve does still works: the dashboard, heatmaps, segments, gear, challenges, Strava API import and file import. The only exception is Dreeve's built-in backup command; use your host's backups instead.

## What you need

- A hosting account where you can add a **subdomain** (for example `dreeve.example.com`). Dreeve doesn't work in a sub-folder such as `example.com/dreeve`, but a redirect from one is fine.
- **PHP 8.5** with these extensions, which most hosts enable by default: `intl`, `gd`, `pdo_sqlite`, `bcmath`, `mbstring`, `dom`, `xml`, `curl`, `iconv`, `fileinfo`.
- A **terminal**: SSH, or your control panel's built-in terminal (for example cPanel → Terminal). It's needed for a few one-off setup commands.
- **Cron jobs**, which every control panel has.

## Install

Follow the step-by-step guide: **[shared-hosting/INSTALL.md](../shared-hosting/INSTALL.md)**.

In short:
1. Create a subdomain whose document root is Dreeve's `public/` folder, and set it to PHP 8.5.
2. Upload the [latest release](https://github.com/boardtc/dreeve-shared-hosting/releases/latest) zip. It already contains all dependencies, the country map data and `fit-tool`, so you don't need Composer.
3. Create `.env.local`, set up the database and set an admin password.
4. Add one cron job for imports.

## Tested on

| Host | Status |
|---|---|
| cPanel with CloudLinux and LiteSpeed (PHP 8.5) | ✅ In daily use |
| Plesk | Should work, but untested. The guide has the Plesk settings. Reports welcome. |
| DirectAdmin | Should work, but untested. The guide has the DirectAdmin settings. Reports welcome. |

If you get it running on another host, please [open an issue](https://github.com/boardtc/dreeve-shared-hosting/issues) saying so, so this table can grow.

## What the fork changes

The changes are deliberately small, so they can be reapplied to each Dreeve release:

| Change | Why |
|---|---|
| `composer.json` requires PHP `>=8.5` (was `>=8.6`) and no longer requires `ext-zstd` | Dreeve's only PHP 8.6 function, `clamp()`, is already covered by `symfony/polyfill-php86`, which Dreeve depends on. |
| `CompressedString` falls back to gzip when `zstd` isn't installed, and reads either format | Lets Dreeve store activity data without the `zstd` extension. Data written either way can be read. |
| `public/.htaccess` | Routes requests to Dreeve on Apache and LiteSpeed. The Docker image uses Caddy instead. |
| Four test helper files and one test | They used syntax only PHP 8.6 accepts. The built-in backup test is grouped as `requires-zstd`, so it only runs where `zstd` is installed. |
| `shared-hosting/`, `.github/README.md` and two workflows | This documentation, tests on PHP 8.5 **without** `zstd`, and the release build. |

Every commit is checked by the full Dreeve test suite (about 4,950 tests) on PHP 8.5 without `zstd`. A few dozen snapshot tests differ only in how HTML characters are written on a different Linux (`·` vs `&middot;`). Those are listed in [`shared-hosting/known-test-differences.txt`](../shared-hosting/known-test-differences.txt), and any *other* failure fails the build. See [shared-hosting/MAINTAINING.md](../shared-hosting/MAINTAINING.md).

## Versions

Releases are named after the Dreeve release they're built on, plus a fork number. `5.9.4-sh.1` is Dreeve v5.9.4 with the first set of shared-hosting changes. Updating is described in the install guide.

## Licence

Dreeve is licensed under the [GNU AGPL v3](../LICENSE), and so is this fork. All credit for Dreeve goes to its authors and contributors. If you like it, consider [supporting the Dreeve project](https://github.com/sponsors/robiningelbrecht).
