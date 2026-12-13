# Contributing to Yet One More SheeP

This is **Yet One More SheeP — Free v1.0.1 (Early Public Release)**. Focus contributions on reproducible bugs, documentation accuracy, accessibility, interoperability, and focused tests. Discuss significant behavior changes before implementation.

## Reports and changes

Use the [public repository](https://github.com/yetonemore/yom-sheep) for non-sensitive bug reports and proposed changes. Include WordPress/PHP/browser versions, plugin version, theme/form provider, steps, expected and actual behavior, and a minimal synthetic fixture. Quick start's **Copy system info** can help; inspect/redact all diagnostics before posting. Security reports go privately to the address in [SECURITY.md](SECURITY.md).

Keep changes focused. Preserve existing public API/compatibility behavior unless the change explicitly includes a migration. Do not rename legacy option/meta/shortcode identifiers merely to tidy branding. Do not add real customer files, credentials, private hostnames, local user paths, or generated dependency trees.

## Development layout

- `plugin/yet-one-more-sheep/`: WordPress plugin and shared browser engine.
- `packages/standalone-demo/`: static demo and custom element; no npm dependency installation or build step.
- `tests/js/test-core.mjs`: Node test runner coverage, including a lightweight DOM harness.
- `tests/php/`: portable importer/quote tests and a separate WordPress smoke script.
- `tests/qdr/`: additional PHP regression fixtures, portable runner, scoped spreadsheet runner, and a legacy WordPress smoke script.
- `bin/`: reproducible distribution builder and PHP-Scoper configuration.

## Local checks

From the repository root, with Node installed:

```sh
node --test tests/js/test-core.mjs
```

Check every JavaScript source with `node --check`. The test suite uses Node's built-in runner and requires no npm packages. CI currently uses Node 20; test with that version as well when changing runtime compatibility.

With PHP 8.1+ available in an isolated development environment:

```sh
php tests/php/test-csv-tsv-importer.php
php tests/php/test-quote-rebuilder.php
php tests/qdr/run-tests.php
```

Run `php -l` on plugin/test PHP files and `bin/scoper.inc.php`; CI's PHP matrix is 8.1 and 8.2. Portable tests use WordPress stubs and are **not** evidence of real WordPress integration. You can use containers instead of installing PHP globally.

For the full spreadsheet path, build the scoped distribution as described in [Quick install](docs/QUICK-INSTALL.md#build-the-complete-distribution-from-source), then run:

```sh
php tests/qdr/run-spreadsheet-tests.php dist/stage/yet-one-more-sheep
```

This requires the matching PHP extensions and scoped vendor directory. Its missing-vendor result is **SKIP (exit 2)**, not a pass. A plain Composer install is not enough. Check the builder with `bash -n bin/build-plugin-zip.sh`; a syntax check does not replace building and inspecting the final ZIP and dependency licenses.

## Run the actual UI

Serve the repository root locally:

```sh
python -m http.server 8080 --bind 127.0.0.1
```

Open `http://127.0.0.1:8080/packages/standalone-demo/` and exercise search, no-results recovery, combined facets, numeric sorting, pagination, independent instance carts, quantity changes, quote-event payloads, printing, and clearing selections. Test mobile width, keyboard navigation, Escape/focus restoration, RTL, and reduced motion. Check console/network failures and stop the server afterward.

For WordPress changes, install the built ZIP into a **disposable** site. Test import/worksheet selection, mapping, publication and replacement, shortcode and block rendering, logged-out visibility, native quotes and mail capture, GF/CF7 saved fields/notifications, migration, deactivation, and uninstall. Do not run uninstall or smoke scripts against a production database.

`tests/php/wp-smoke-import.php` and `tests/qdr/wp-smoke.php` are environment-specific WordPress scripts, not portable tests. Inspect them before running: the latter retains an older unscoped PhpSpreadsheet expectation and is not a current release acceptance gate without adaptation. Do not claim a complete WordPress pass merely because portable tests succeed.

## Review checklist

- Add a focused regression test; run the applicable suites and describe actual pass/fail/skip results.
- Keep strings translatable under `yet-one-more-sheep`; preserve keyboard/RTL behavior and safe text/URL rendering.
- Keep quote prices/names server-authoritative and validate at input boundaries.
- Update documentation when behavior or requirements change; do not assert unverified compatibility or accessibility certification.
- Inspect all new fixtures, archives, and metadata for private material. Never publish dependency caches, local reports, or vendor build output as source.
- Preserve GPL-2.0-or-later notices and dependency license notices. Submitted changes must be compatible with the project license; dependency authorship information is not application telemetry.

## Packaging and compatibility

CI configuration is in `.github/workflows/ci.yml`. It covers syntax and portable tests, not the full release build or WordPress/form integration matrix. Generated `dist/` and `vendor/` are ignored. The builder records original dependency names/licenses before scoping; preserve that behavior. Verify an installable ZIP independently before distributing it.
