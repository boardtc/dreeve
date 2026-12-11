# Installing Dreeve on shared hosting

This guide uses these placeholders. Replace them with your own:

| Placeholder | Meaning | Example |
|---|---|---|
| `dreeve.example.com` | The subdomain Dreeve will live on | `dreeve.mysite.com` |
| `~/dreeve` | The folder Dreeve's files go in, inside your home folder | `/home/myuser/dreeve` |
| `PHP85` | The full path to PHP 8.5 on the command line (see step 2) | `/opt/alt/php85/usr/bin/php` |

> [!NOTE]
> The command-line `php` on shared hosting is often an older version than the one your website uses. Always run Dreeve's commands with the full PHP 8.5 path.

## 1. Create the subdomain

Create `dreeve.example.com` with its **document root set to `~/dreeve/public`**:

- **cPanel:** Domains → Create A New Domain (or Subdomains, in older versions). Untick "Share document root" and enter `dreeve/public`.
- **Plesk:** Websites & Domains → Add Subdomain. Set the document root to `dreeve/public`.
- **DirectAdmin:** Subdomain Management → add `dreeve`. Then, under Domain Setup, point its public folder at `dreeve/public`, or create the subdomain first and move the files in later.

Make sure HTTPS is on. Let's Encrypt or AutoSSL usually issues a certificate within a few minutes.

If you'd also like `example.com/dreeve` to work, add a redirect from it to `https://dreeve.example.com`. Dreeve itself has to run at the root of its own (sub)domain.

## 2. Set the subdomain to PHP 8.5

- **cPanel with MultiPHP Manager:** select the subdomain and pick PHP 8.5.
- **cPanel with CloudLinux "Select PHP Version":** the per-domain setting only works if your host has enabled CloudLinux Isolates. If it says it can't, leave it. Step 5's `.htaccess` sets PHP 8.5 for the subdomain instead.
- **Plesk:** Websites & Domains → your subdomain → PHP → choose 8.5 (FPM).
- **DirectAdmin:** Domain Setup → your subdomain → PHP version selector → 8.5.

Then check these extensions are enabled for PHP 8.5. Most are on by default: `intl`, `gd`, `pdo_sqlite`, `bcmath`, `mbstring`, `dom`, `xml`, `curl`, `iconv`, `fileinfo`. Turning on `opcache` makes Dreeve faster.

**Find the command-line path to PHP 8.5** (`PHP85` in the rest of this guide). Common locations:

| Panel | Path |
|---|---|
| cPanel with CloudLinux | `/opt/alt/php85/usr/bin/php` |
| cPanel with EasyApache | `/opt/cpanel/ea-php85/root/usr/bin/php` |
| Plesk | `/opt/plesk/php/8.5/bin/php` |
| DirectAdmin | `/usr/local/php85/bin/php` |

Check it in the terminal with `PHP85 -v`, which should print `PHP 8.5.x`.

## 3. Put Dreeve's files on the server

**Option A: release zip (recommended, no Composer needed)**

1. Download `dreeve-shared-hosting-<version>.zip` from the [latest release](https://github.com/boardtc/dreeve-shared-hosting/releases/latest).
2. Upload it to your home folder with your panel's File Manager, and extract it. You should end up with `~/dreeve/public`, `~/dreeve/bin`, `~/dreeve/vendor` and so on.

The zip already contains all PHP dependencies, the country map data and `fit-tool` (the decoder for Garmin `.FIT` files).

**Option B: Git and Composer**

```
git clone https://github.com/boardtc/dreeve-shared-hosting.git ~/dreeve
cd ~/dreeve
PHP85 $(command -v composer) install --no-dev --optimize-autoloader --no-scripts
PHP85 bin/console app:geography:build-countries-asset
```

With this option you also need to install `fit-tool` yourself (see step 7).

## 4. Configure Dreeve

Copy the example settings file and edit it:

```
cd ~/dreeve
cp shared-hosting/env.local.example .env.local
chmod 600 .env.local
```

Open `.env.local` in the panel's File Manager or with `nano`, and set at least:
- `APP_URL=https://dreeve.example.com`
- `TZ`, your timezone, for example `Europe/Dublin`

Then add a random secret key. This command generates one and writes it into the file:

```
echo "APP_SECRET=$(openssl rand -hex 32)" >> .env.local
```

**Admin password.** Dreeve's admin area needs a password, and `.env.local` stores only a hash of it. This command asks for the password without showing it, then saves the hash:

```
read -rsp "Admin password: " PW && echo && H=$(PW="$PW" PHP85 -r 'echo password_hash(getenv("PW"), PASSWORD_BCRYPT);') && sed -i "s|^ADMIN_PASSWORD_HASH=.*|ADMIN_PASSWORD_HASH='$H'|" .env.local && unset PW H
```

The username is `admin` unless you change `ADMIN_USERNAME`.

## 5. Web server routing

The release zip and the Git repository both include `public/.htaccess`, which sends requests to Dreeve. This works on Apache and LiteSpeed, which most cPanel and DirectAdmin hosts use.

**If your subdomain didn't switch to PHP 8.5 in step 2,** uncomment the matching `AddHandler` line at the top of `public/.htaccess`.

If your control panel put its own lines in `public/.htaccess` when you created the subdomain, keep them below Dreeve's.

On **Plesk with nginx only** (no Apache), `.htaccess` is ignored. Add this under Apache & nginx Settings → Additional nginx directives:

```
location / { try_files $uri /index.php$is_args$args; }
```

## 6. Set up the database

```
cd ~/dreeve
mkdir -p storage/database storage/files/watch
PHP85 bin/console app:db:migrate --no-interaction
PHP85 bin/console cache:clear
```

Now open `https://dreeve.example.com`. You should see Dreeve, and you can log in to the admin area with `admin` and your password.

## 7. fit-tool (for Garmin .FIT files)

Dreeve uses a small program called `fit-tool` to read `.FIT` files, the format Garmin, Wahoo and Zwift devices record in. You only need it if you import files (see "Importing").

- **Release zip:** it's already at `~/dreeve/bin/fit-tool`. Make it executable with `chmod +x ~/dreeve/bin/fit-tool`.
- **Git install:** download `fit-tool-linux-amd64` from the latest release, upload it as `~/dreeve/bin/fit-tool`, and run `chmod +x` on it.

Dreeve looks for `fit-tool` on the `PATH`, so the cron job below adds `~/dreeve/bin` to it.

## 8. Cron job

Dreeve's Docker version runs a background process. On shared hosting, a cron job does the same work. Add one to run **every 15 minutes**, replacing `/home/myuser` with your home folder:

**If you import from Strava** (`IMPORT_MODE=stravaApi`):

```
PATH=/home/myuser/dreeve/bin:/usr/local/bin:/usr/bin:/bin
*/15 * * * * cd /home/myuser/dreeve && flock -n storage/cron.lock PHP85 bin/console app:cron:run-strava-import >> storage/cron.log 2>&1
```

**If you import files** (`IMPORT_MODE=files`, the default):

```
PATH=/home/myuser/dreeve/bin:/usr/local/bin:/usr/bin:/bin
*/15 * * * * cd /home/myuser/dreeve && flock -n storage/cron.lock PHP85 bin/console app:cron:run-file-import >> storage/cron.log 2>&1
```

`flock` stops a new run from starting while the previous one is still going. In a control panel's cron form, the `PATH=` line can't always be added; if so, put `PATH=/home/myuser/dreeve/bin:$PATH` at the start of the command instead.

## Importing your activities

Dreeve has two modes. Pick one with `IMPORT_MODE` in `.env.local`, and use the matching cron job. Dreeve's own docs explain both: [Strava import](https://docs.dreeve.app/importing/strava-import/) and [file import](https://docs.dreeve.app/importing/file-import/).

**Strava API** (`IMPORT_MODE=stravaApi`) brings in the most detail: your activity titles, descriptions, gear, segments, challenges and trophies.
- Strava only allows API access while you have a **paid Strava subscription**.
- Create an API application at [strava.com/settings/api](https://www.strava.com/settings/api), with its Authorization Callback Domain set to `dreeve.example.com`.
- Put the Client ID and Client Secret in `.env.local`.
- Open Dreeve. It walks you through connecting to Strava, then shows a refresh token to put in `.env.local` as `STRAVA_REFRESH_TOKEN`. Don't use the refresh token on Strava's own API page; it won't work.
- Strava allows an app about **1,000 requests a day**, so a long history takes a few days to import. The cron job carries on where it left off each time.

**Files** (`IMPORT_MODE=files`) needs no Strava subscription.
- Put `.fit`, `.tcx` or `.gpx` files in `~/dreeve/storage/files/watch/`, or upload them in Dreeve's admin area at `/admin/upload`. The cron job imports them.
- Files don't contain your Strava titles, descriptions or gear. Activities arrive named like "Morning Run".

You can switch modes later. Activities already imported stay, and duplicates are skipped.

## Backups

Dreeve's built-in backup needs `tar --zstd`, which shared hosting usually lacks, so use your host's backups instead. Everything that matters is in **`~/dreeve/storage`** (the SQLite database and imported files) and **`~/dreeve/.env.local`**.

## Updating

**Release zip:** download the new zip and extract it over the old folder. `storage/` and `.env.local` aren't in the zip, so they're kept. Then run:

```
cd ~/dreeve
PHP85 bin/console app:db:migrate --no-interaction
PHP85 bin/console cache:clear
```

**Git install:** run `git pull`, then repeat the Composer command from step 3 and the two commands above.

## Troubleshooting

| Symptom | Likely cause |
|---|---|
| A blank page or "500 Internal Server Error" | The subdomain isn't on PHP 8.5. Recheck step 2, or the `AddHandler` line in step 5. Your host's PHP error log has the details. |
| "Your Composer dependencies require a PHP version >= 8.5" | Same cause: the website is running an older PHP. |
| Commands fail with syntax errors | You ran `php` instead of the full PHP 8.5 path. |
| Every page except the home page is "Not Found" | `public/.htaccess` is missing or ignored. See step 5. |
| `.FIT` files fail to import with "fit-tool" errors | `fit-tool` isn't executable, or isn't on the cron job's `PATH`. See steps 7 and 8. |
| Nothing imports | Check `~/dreeve/storage/cron.log`, and that `IMPORT_MODE` matches the cron command. |

Still stuck? [Open an issue](https://github.com/boardtc/dreeve-shared-hosting/issues) in this fork, not in the Dreeve project. Include your host or panel, your PHP version and any error message.
