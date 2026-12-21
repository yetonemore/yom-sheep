# Yet One More SheeP — v1.0.2 (Early Public Release)

> **Version 1.0.2.** Requires **WordPress 6.0+** (tested up to **7.2**) and **PHP 8.1+**. The WordPress.org folder and text domain are `yet-one-more-sheep`. Evaluate on a staging site with non-sensitive data and backups. This repository is not itself a WordPress.org listing.

Yet One More SheeP turns **CSV, TSV, TXT, XLSX, and ODS spreadsheets** into searchable, filterable WordPress catalogs with keyboard controls. Legacy Excel `.xls` files are not supported. Visitors can search, filter, switch between Card Grid and Sortable Table, select quantities, and request a quote through the built-in **Native email form**, **Contact Form 7**, or **Gravity Forms**. WordPress rebuilds quote lines from stored catalog data rather than trusting browser-supplied prices or names.

- [Live interactive demo](https://yetonemore.com/yom-sheep/)
- [Public source repository](https://github.com/yetonemore/yom-sheep)
- License: **GPL-2.0-or-later**; bundled dependencies retain their own licenses.

## What v1.0.2 includes

- Store and publish as many catalogs as the site needs. New imports are Staged. Each published dataset keeps its own shortcode and block ID. A bare `[yet_one_more_sheep]` or `[yom_sheep]`, and block ID 0, shows the default published catalog. Publishing a dataset makes it the default.
- Native CSV/TSV/TXT import; XLSX/ODS through plugin-local, namespace-isolated PhpSpreadsheet in the built distribution.
- Column mapping, sidebar facets, Card Grid and Sortable Table layouts, search, pagination, image viewing, and quote carts.
- Technical import guardrails: **8 MiB**, **15,000** rows, **100** columns, **500,000** processed cells, and a **4,000-byte** cell/header check. They protect PHP memory and browser performance and are adjustable with WordPress filters such as `yom_sheep_max_upload_bytes` and `yom_sheep_max_import_rows`. Hosting limits can be lower.
- WordPress shortcode and dynamic Gutenberg block, plus a portable vanilla-JavaScript engine and `<yom-sheep>` demo.
- Keyboard controls, focus management, result announcements, logical-direction styles, and reduced-motion handling. Test accessibility with your theme; no conformance certification is claimed.
- No plugin telemetry. Mail uses your WordPress/form-provider infrastructure; configured external images and links may contact other hosts.

**Data safety:** data is stored in WordPress. Published catalog rows are delivered to visitors' browsers, including hidden columns. Hidden columns, Search Only, and Include in Quote settings are presentation controls, not access controls. Staged datasets are not published to visitors. Remove private data before importing. See [SECURITY.md](SECURITY.md).

## Quick installation

Requires **WordPress 6.0+**, tested up to **7.2**, and **PHP 8.1+**.

### WordPress release ZIP

Download [yet-one-more-sheep-1.0.2.zip](https://github.com/yetonemore/yom-sheep/releases/latest) (1,530,965 bytes, SHA-256 `0c09896852e361a826edcdb7baa3915c55a12096871105acbf1f4e0d579e0355`) → **Plugins → Add New → Upload Plugin → Activate**.

If you tested the v1.0.0 `yom-sheep` preview ZIP, deactivate that copy first. Do not click Delete in WordPress Admin before backing up your spreadsheet, because the old preview's uninstall script removes plugin datasets. Install `yet-one-more-sheep-1.0.2.zip` after that.

That ZIP is the installable plugin, including workbook import. A repository source archive is not that file and does not contain `vendor/`.

### Developer build and CSV/TSV-only trial

Build the same distribution with Docker: `bin/build-plugin-zip.sh` writes `dist/yet-one-more-sheep.zip`. The [installation guide](docs/QUICK-INSTALL.md) lists the Linux tools and PHP extensions.

For a CSV/TSV-only source trial, copy `plugin/yet-one-more-sheep/` into a staging site's `wp-content/plugins/` directory and activate it. Without the built vendor bundle, XLSX and ODS import stay unavailable.

### First catalog

1. Open **Yet One More SheeP → Import**, upload a sheet, and configure its column roles.
2. On **Datasets**, publish every catalog visitors should see. New imports remain Staged until you publish them. Staged is not published to visitors. Publishing a dataset makes it the default.
3. Add a Shortcode block containing `[yet_one_more_sheep]` or `[yom_sheep]` for the default catalog, `[yet_one_more_sheep id="123"]` for one published dataset, or insert **Yet One More SheeP Catalog** from the block inserter. Choose Card Grid or Sortable Table on the dataset.

Shortcode examples:

```text
[yet_one_more_sheep]
[yom_sheep]
[yet_one_more_sheep id="123" layout="grid" full_bleed="off"]
[yom_sheep layout="table" full_bleed="on"]
```

Block example (WordPress code editor; a normal inserter is also supported):

```html
<!-- wp:yom-sheep/catalog {"datasetId":0,"layoutOverride":"grid","fullBleed":"off"} /-->
```

A specific dataset ID never makes a Staged dataset public. See [Shortcodes and blocks](docs/SHORTCODES-AND-BLOCKS.md) for the exact supported attributes.

## Try the standalone demo

No npm install, bundler, WordPress, or PHP is needed. From the repository root:

```sh
python -m http.server 8080 --bind 127.0.0.1
```

Open `http://127.0.0.1:8080/packages/standalone-demo/`. Two independent catalogs demonstrate filtering, sorting, search, quantities, and the `yomsheep:quote` event. **This static demo does not send email or verify quotes on a server.**

To embed the component in a static page served from this repository root:

```html
<link rel="stylesheet" href="plugin/yet-one-more-sheep/assets/css/yom-sheep.css">
<yom-sheep src="catalog.json"></yom-sheep>
<script src="plugin/yet-one-more-sheep/assets/js/yom-sheep-core.js"></script>
<script src="packages/standalone-demo/yom-sheep-element.js"></script>
```

`catalog.json` is normalized catalog configuration, **not** a CSV/XLSX file. The [installation guide](docs/QUICK-INSTALL.md#standalone-component-configuration) includes a complete example. A custom host must implement its own trusted quote backend.

## Documentation

- [Quick install and first catalog](docs/QUICK-INSTALL.md)
- [Shortcodes, blocks, columns, search, RTL, and accessibility](docs/SHORTCODES-AND-BLOCKS.md)
- [Quote integration: native, Contact Form 7, and Gravity Forms](docs/QUOTE-INTEGRATION.md)
- [FAQ](docs/FAQ.md)
- [Known issues](docs/KNOWN-ISSUES.md)
- [Security and private reporting](SECURITY.md)
- [Contributing and verification](CONTRIBUTING.md)
- [Bundled user guide](plugin/yet-one-more-sheep/docs/user-guide.md) and [troubleshooting](plugin/yet-one-more-sheep/docs/troubleshooting.md)

## Source layout and license

`plugin/yet-one-more-sheep/` contains the WordPress plugin and shared engine; `packages/standalone-demo/` contains the web component and sample page; `tests/` contains synthetic fixtures and JS/PHP checks; `bin/` contains the release packager and scoping configuration. `.github/workflows/ci.yml` runs PHP and JavaScript checks.

The root and plugin [LICENSE](LICENSE) files preserve **GPL-2.0-or-later**. The release builder preserves dependency license texts in `third-party-licenses/`, including PhpSpreadsheet's MIT license. Source checkout dependencies are locked in `plugin/yet-one-more-sheep/composer.lock`.
