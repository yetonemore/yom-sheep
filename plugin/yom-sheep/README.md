# Yom SheeP

**Developer Preview (Free 1.0)**. Version 1.0.0. License: GPL-2.0-or-later. Evaluate on a staging site; this is not confirmation of WordPress.org availability or production readiness.

Turn CSV, TSV, XLSX, or ODS spreadsheets into a filterable catalog with server-verified quote requests.

Product page: https://yetonemore.com/yom-sheep/

Install the `yom-sheep` directory as a WordPress plugin. Requires WordPress 6.0 and PHP 8.1. Import a sheet, configure the columns, and set one dataset to Published. Place `[yom_sheep]` or the Yom SheeP Catalog block. Staged datasets stay private. Free stores up to 3 datasets and publishes at most one.

The visitor guide is `docs/user-guide.md`. Preview source and non-sensitive reports: https://github.com/yetonemore/yom-sheep

Source checkouts omit vendor dependencies. Build the scoped distribution for XLSX/ODS support; a plain Composer install is not sufficient. All Published rows reach the browser, including hidden columns. Remove private fields before import.

PhpSpreadsheet stays MIT and is recorded in `third-party-licenses/` in the release package.
