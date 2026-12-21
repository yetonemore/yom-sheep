# Yet One More SheeP — v1.0.2 (Early Public Release)

**Version 1.0.2**. License: GPL-2.0-or-later. Requires WordPress 6.0 or newer (tested up to 7.2) and PHP 8.1 or newer. The plugin folder is `yet-one-more-sheep` and the text domain is `yet-one-more-sheep`.

Turn CSV, TSV, TXT, XLSX, or ODS spreadsheets into searchable, filterable catalogs with keyboard controls and server-verified quote requests. Legacy Excel `.xls` files are not supported.

Product page: https://yetonemore.com/yom-sheep/

Install the `yet-one-more-sheep` folder, activate Yet One More SheeP, import a sheet, configure the columns, choose Card Grid or Sortable Table, and publish the catalogs visitors should see. Place `[yet_one_more_sheep id="123"]` or the Yet One More SheeP Catalog block for one published dataset. A bare `[yet_one_more_sheep]` or `[yom_sheep]`, and block ID 0, shows the default published catalog. Publishing a dataset makes it the default. Staged datasets are not published to visitors. Store and publish as many catalogs as the site needs.

The visitor guide is `docs/user-guide.md`. Public source and non-sensitive reports: https://github.com/yetonemore/yom-sheep

Developers can build the ZIP with `bin/build-plugin-zip.sh`. A CSV/TSV-only source trial can copy this directory into `wp-content/plugins/` without the vendor bundle. A plain Composer install is not sufficient for XLSX/ODS. Data is stored in WordPress. Published catalog rows are delivered to visitors' browsers, including hidden columns. Remove private fields before import. Technical import guardrails protect PHP memory and browser performance: 8 MiB, 15,000 rows, 100 columns, 500,000 processed cells, and a 4,000-byte cell/header check. Developers can adjust them with WordPress filters such as `yom_sheep_max_upload_bytes` and `yom_sheep_max_import_rows`.

The built-in quote provider on the dataset screen is **Native email form**.

PhpSpreadsheet stays MIT and is recorded in `third-party-licenses/` in the release package.
