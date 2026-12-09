# Yet One More SheeP

**Developer Preview · Free 1.0**. Version 1.0.0. License: GPL-2.0-or-later. Evaluate on a staging site; this is not confirmation of WordPress.org availability or production readiness. YOM names and logos are brand marks of Nikita Yu and are separate from the code license.

Turn CSV, TSV, XLSX, or ODS spreadsheets into searchable, filterable catalogs with keyboard controls and server-verified quote requests.

Product page: https://yetonemore.com/yom-sheep/

Download yom-sheep-1.0.0.zip from https://github.com/yetonemore/yom-sheep/releases/latest (1,482,811 bytes, SHA-256 f9858827f969da2a266fd29038d80fbfa85c0735f958afdd18fffefdce43a30c), then Plugins → Add New → Upload Plugin → Activate. Requires WordPress 6.0 and PHP 8.1. Import a sheet, configure the columns, choose Card Grid or Sortable Table, and set one dataset to Published. Place `[yom_sheep]` or the Yet One More SheeP Catalog block. Staged datasets are not published to visitors. Free stores up to 3 datasets and publishes at most one.

The visitor guide is `docs/user-guide.md`. Preview source and non-sensitive reports: https://github.com/yetonemore/yom-sheep

Developers can build the ZIP with `bin/build-plugin-zip.sh`. A CSV/TSV-only source trial can copy this directory into `wp-content/plugins/` without the vendor bundle. A plain Composer install is not sufficient for XLSX/ODS. Data is stored in WordPress. Published catalog rows are delivered to visitors' browsers, including hidden columns. Remove private fields before import. Import bounds: 8 MiB, 15,000 rows, 100 columns, 500,000 processed cells, and a 4,000-byte cell/header check.

The built-in quote provider on the dataset screen is **Native email form**.

PhpSpreadsheet stays MIT and is recorded in `third-party-licenses/` in the release package.
