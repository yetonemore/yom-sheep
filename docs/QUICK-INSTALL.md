# Quick install — Yet One More SheeP — v1.0.3 (Early Public Release)

[Overview](../README.md) · [Shortcodes and blocks](SHORTCODES-AND-BLOCKS.md) · [Quote integration](QUOTE-INTEGRATION.md) · [Known issues](KNOWN-ISSUES.md)

Use an isolated staging site and back it up first. Requires **WordPress 6.0+** (tested up to **7.2**) and **PHP 8.1+**. Accepted imports are CSV, TSV, TXT, XLSX, and ODS. Legacy Excel `.xls` files are not supported. Read [Known issues](KNOWN-ISSUES.md) before you rely on Contact Form 7, Gravity Forms, hidden columns, or a very large workbook.

## 1. Choose an installation path

### WordPress release ZIP

Download [yet-one-more-sheep-1.0.3.zip](https://github.com/yetonemore/yom-sheep/releases/latest) → **Plugins → Add New → Upload Plugin → Activate**.

If you tested the v1.0.0 `yom-sheep` preview ZIP, deactivate that copy first. Do not click Delete in WordPress Admin before backing up your spreadsheet, because the old preview's uninstall script removes plugin datasets. Install `yet-one-more-sheep-1.0.3.zip` after that.

| Check | Value |
| --- | --- |
| File | `yet-one-more-sheep-1.0.3.zip` |
| Size | 1,496,952 bytes |
| SHA-256 | `f06dafeaf8acfc1e909546e689b5acefbfb4aebf9bb83e766dd8b92c701af26d` |

The ZIP must contain a top-level `yet-one-more-sheep/` directory with `yet-one-more-sheep.php`. For XLSX/ODS it also includes `vendor/autoload.php` and the namespace-isolated spreadsheet reader. The release ZIP includes `composer.json`, `composer.lock`, and `third-party-licenses/`. Nested Composer manifests inside `vendor/` are omitted. After activation, open **Yet One More SheeP → Quick start** and check the environment information.

For manual deployment, unpack the built `yet-one-more-sheep/` folder into the site's `wp-content/plugins/` directory, then activate it. Do not upload the entire source repository as a plugin.

### Build the complete distribution from source

The existing builder targets a Linux-style Bash environment with **Docker**, `rsync`, `curl`, GNU `find`/`touch`, `sort`, `sha256sum`, and either `zip` or Python 3. On Windows, use a suitable Linux build environment; plain Git Bash is not a verified packaging path. Docker must be running. Registry/package downloads and the PHP-Scoper download need network access.

From the repository root:

```sh
bash bin/build-plugin-zip.sh
```

The output is **`dist/yet-one-more-sheep.zip`**. The builder stages the plugin, installs the six locked production dependencies using `composer:2`, scopes them under `YomSheep\Vendor` using PHP-Scoper 0.18.20 with `php:8.2-cli`, preserves their licenses, and normalizes timestamps. It replaces its own `dist/stage/` and ZIP output; do not put unrelated work there. A writable build cache is controlled by `YOM_SHEEP_BUILD_CACHE`.

**A plain `composer install` is not a substitute for the release build.** The importer expects the scoped namespace, not a global PhpOffice installation. Do not add aliases or point the plugin at a site-root Composer directory.

For a dependency-free **CSV/TSV-only source trial**, copy `plugin/yet-one-more-sheep/` into a staging WordPress plugins directory and activate it. Without the built scoped vendor bundle, XLSX/ODS import will report that PhpSpreadsheet is unavailable. Do not advertise this source-only copy as the full distribution.

## 2. Check the server

- WordPress **6.0 or newer**, PHP **8.1 or newer**, and an administrator account (`manage_options` by default).
- The locked PhpSpreadsheet version requires PHP **8.1 through 8.5** (`>=8.1.0 <8.6.0`); the plugin header's minimum is not a promise about future PHP versions.
- For XLSX/ODS, the built scoped vendor bundle and the extensions required by the locked dependencies: `ctype`, `dom`, `fileinfo`, `gd`, `iconv`, `libxml`, `mbstring`, `simplexml`, `xml`, `xmlreader`, `xmlwriter`, `zip`, and `zlib`.
- The Quick start panel checks `zip` and `xml`; it is not a complete Composer platform-requirement check. The packaging script ignores `ext-gd` during dependency installation, not as a declaration that every runtime feature works without it.
- WordPress/PHP upload and request limits must accommodate the file; the plugin's defaults are additional upper bounds.
- A working `wp_mail()` transport for the native quote form. SMTP configuration belongs to the site, not this plugin.

## 3. Prepare and import your first catalog

Save this synthetic example as UTF-8 CSV:

```csv
SKU,Product,Category,Price
DEMO-001,Steel bolt,Fasteners,1.90
DEMO-002,Combination wrench,Tools,14.50
DEMO-003,Quicklink,Rigging,6.50
```

1. Open **Yet One More SheeP → Import** and choose **Create a new staged dataset** if prompted.
2. Select your CSV, TSV, TXT, XLSX, or ODS file and click **Upload and analyze**.
3. For a workbook with multiple sheets, choose the worksheet when prompted. Row one must contain headers; each following row represents one catalog item. Legacy `.xls` is not an allowed upload format.
4. Open **Configure**. Give Product the **Card Title / Primary** role; Category the **Filter / Facet** role and **Add to Sidebar Filters**; SKU a detail role; and Price the **Number** type. Mark only the fields needed in email as **Include in Quote**.
5. Save the configuration, choose Card Grid or Sortable Table, and set the items per page.
6. On **Datasets**, publish the catalogs visitors should see. Publishing a dataset makes it the default for a bare shortcode. Test each public page logged out before sharing it.

Technical import guardrails: **8 MiB** upload, **15,000** data rows, **100** columns, **500,000** processed cells, and a **4,000-byte** cell/header check. They protect PHP memory and browser performance. Developers can adjust them with WordPress filters such as `yom_sheep_max_upload_bytes` and `yom_sheep_max_import_rows`. The importer uses byte length for the cell check, so non-ASCII text can reach it sooner than 4,000 characters. These guardrails do not guarantee adequate memory or fast rendering for every workbook or device.

Store and publish as many catalogs as the site needs. Each published dataset stays published until you unpublish or delete it. **Replace** updates rows in place and preserves publication status, so replacing a Published dataset changes that live catalog immediately. Recheck the map afterward, and ask visitors to clear old quote selections if row order changed.

**Never import confidential columns into a catalog you intend to publish.** Hiding a column does not remove it from browser data.

## 4. Embed in WordPress

**Block:** insert **Yet One More SheeP Catalog**. Dataset ID `0` shows the default published catalog. A specific ID shows that dataset only when it is Published. Choose optional layout/full-bleed overrides. Inspect the public page; the editor's server-rendered mount is not a guarantee of a live interactive editor preview.

**Shortcode:** insert a Shortcode block with:

```text
[yet_one_more_sheep]
```

`[yom_sheep]` shows the same default published catalog. For a known Published dataset:

```text
[yet_one_more_sheep id="123" layout="table" full_bleed="off"]
```

Replace `123` with the ID shown on your Datasets screen. See [the complete reference](SHORTCODES-AND-BLOCKS.md).

## 5. Enable quotes

In **Configure → Quote request**, enable quotes, choose **Native email form**, and set a test recipient or leave it blank to use the WordPress administration email. Save, add an item on the public page, open **View quote**, and submit a request. Verify the received message, not just the success notice. Use [Quote integration](QUOTE-INTEGRATION.md) for Contact Form 7 or Gravity Forms.

## Run the standalone demo locally

From the repository root:

```sh
python -m http.server 8080 --bind 127.0.0.1
```

Open `http://127.0.0.1:8080/packages/standalone-demo/`. Serve the root, not just the demo folder: the page loads shared CSS/JS from `plugin/yet-one-more-sheep/`. Stop the server when finished. Keep it loopback-only; Python's development server is not a production server.

The example catalogs use synthetic data and local illustrations. Datasheet links use placeholder domains. Search, select a facet, sort a table column, add an item, change its quantity, and press **Request Quote** to see a JSON event in the log. There is no email or server-side verification in this static demo.

## Standalone component configuration

Create `catalog.json` beside a static HTML page at the repository root:

```json
{
  "schemaVersion": 1,
  "datasetId": 1,
  "headers": ["SKU", "Product", "Category"],
  "rows": [
    {"SKU": "DEMO-001", "Product": "Steel bolt", "Category": "Fasteners"},
    {"SKU": "DEMO-002", "Product": "Wrench", "Category": "Tools"}
  ],
  "map": {
    "SKU": {"label": "SKU", "type": "text", "role": "detail", "visible": true, "is_filter": false, "include_in_quote": true},
    "Product": {"label": "Product", "type": "text", "role": "title", "visible": true, "is_filter": false, "include_in_quote": true},
    "Category": {"label": "Category", "type": "text", "role": "facet", "visible": true, "is_filter": true, "include_in_quote": true}
  },
  "settings": {"layout": "grid", "per_page": 10, "full_bleed": false},
  "quote": {"enable": true, "provider": "native", "max_items": 50}
}
```

Load the CSS, core, and component in the order shown in the [README](../README.md#try-the-standalone-demo). Alternatively, place the JSON in a `script type="application/json"` child of `<yom-sheep>`; see the demo source. Serialize untrusted data safely: literal `</script>` inside inline JSON can end an HTML script element, so prefer a separate JSON resource or an HTML-safe serializer.

Listen for the bubbling `yomsheep:quote` event to integrate with your host. Treat its `detail` as untrusted input and rebuild item text from authoritative server-side data before emailing it. The component does not import spreadsheets, authenticate users, or implement a mail service.
