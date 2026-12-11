# Maintaining the fork

How this fork is kept in step with Dreeve, and how releases are made.

## Branches and tags

| Name | What it is |
|---|---|
| `main` | The default branch: the latest Dreeve **release** tag, plus the fork's commits on top. |
| `5.9.4-sh.1`, … | Release tags: Dreeve version + `-sh.` + fork number. They don't start with `v`, so Dreeve's own tag-triggered workflows (Docker image, docs site) don't run in this fork. |
| `upstream` remote | `https://github.com/dreeveapp/dreeve.git` |

## The fork's commits

Keep these few and small. Each Dreeve release means reapplying them:

1. **Run on PHP 8.5 without ext-zstd:** `composer.json` (PHP floor, no `ext-zstd`) and `src/Infrastructure/ValueObject/String/CompressedString.php` (gzip fallback, reads both formats).
2. **Test builders:** drop `readonly` on properties that have defaults. PHP 8.6 allows a readonly property with a default value; PHP 8.5 doesn't.
3. **Built-in backup test in group `requires-zstd`:** it needs `tar --zstd`, so the no-zstd run excludes it. Tests that depend on whether zstd is installed use the groups `requires-zstd` and `requires-no-zstd`, never `markTestSkipped`, because Dreeve's `phpunit.xml.dist` sets `failOnSkipped`.
4. **Shared-hosting files**, which upstream never touches, so they never conflict: `.github/README.md`, `.github/workflows/php85.yml`, `.github/workflows/release.yml`, `public/.htaccess`, `shared-hosting/`, and `tests/.../CompressedStringFallbackTest.php`.
5. The `composer.lock` refresh that the `php85` workflow commits automatically.

## Moving to a new Dreeve release

```
git fetch upstream --tags
git checkout main
git rebase --onto vX.Y.Z <previous-upstream-tag> main
git push --force-with-lease origin main
```

Then wait for the `php85` workflow:
- **Lint step fails:** Dreeve added more PHP 8.6-only syntax. Rewrite it in PHP 8.5 terms in a small extra commit. Typical cases are a readonly property with a default (drop `readonly`) or a new 8.6-only function (check whether a Symfony polyfill already covers it).
- **Unexpected test failures:** look at each one. If it's another libxml snapshot difference (the output differs only in how characters are escaped), add it to `known-test-differences.txt`. Otherwise it's a real problem to fix.
- **A known difference now passes:** the workflow lists it; remove it from the file.
- The workflow commits an updated `composer.lock` by itself. Pull it before tagging.

## Releasing

```
git pull
git tag X.Y.Z-sh.1
git push origin X.Y.Z-sh.1
```

The `release` workflow then:
1. builds the country data and a static `fit-tool`;
2. installs production dependencies only;
3. zips everything into `dreeve-shared-hosting-X.Y.Z-sh.1.zip`;
4. smoke-tests the zip on PHP 8.5 without zstd (migrations, and the admin login page loads);
5. publishes a GitHub release with the zip and `fit-tool-linux-amd64`.

To ship a fork-only fix on the same Dreeve version, bump the fork number: `X.Y.Z-sh.2`.

## Why the snapshot tests differ

Dreeve's snapshot tests store rendered HTML, re-saved through PHP's `DOMDocument` (libxml). GitHub's Ubuntu runner and Dreeve's Alpine Docker image have different libxml builds, which write some characters differently: `·` vs `&middot;`, `[` vs `%5B`, and the quoting of attributes. The pages Dreeve actually serves are the same; only the test's re-saved copy differs. Some upstream snapshots even contain garbled text such as `I&acirc;&#128;&#153;ve`, which shows the serialiser is the cause.
