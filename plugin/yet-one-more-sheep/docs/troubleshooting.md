# Yet One More SheeP troubleshooting

These checks are for **Yet One More SheeP — v1.0.2 (Early Public Release)**. Requires WordPress 6.0 or newer (tested up to 7.2) and PHP 8.1 or newer. Product page: [https://yetonemore.com/yom-sheep/](https://yetonemore.com/yom-sheep/)

Workbook import of XLSX and ODS needs the scoped vendor bundle and its PHP extensions. Accepted imports are CSV, TSV, TXT, XLSX, and ODS. Legacy Excel `.xls` files are not supported.

## Catalog not appearing

Visitors only see a dataset whose status is **Published**. A **Staged** dataset is not published to visitors, including when the shortcode or block names its ID.

1. Open **Yet One More SheeP → Datasets** and confirm the status is **Published**, not **Staged**.
2. Confirm the page uses `[yet_one_more_sheep]`, `[yom_sheep]`, `[yet_one_more_sheep id="123"]`, or the **Yet One More SheeP Catalog** block.
3. Dataset ID `0` on the block, and a bare shortcode, mean the default published catalog. A specific ID still has to be Published.

## Native quote emails not arriving

The Native email form sends with WordPress `wp_mail()`. Yet One More SheeP does not run its own mail server.

1. Confirm quotes are enabled and the provider is **Native email form** on the Published dataset.
2. If the recipient box is empty, mail goes to the site `admin_email`. Check that address and the spam folder.
3. If `wp_mail()` is not delivered on this host, install an SMTP plugin the site already trusts. Yet One More SheeP keeps using `wp_mail()`.
4. The form allows 5 requests per IP every 10 minutes. A later request in that window is rejected until the window passes.

## Contact Form 7 or Gravity Forms field not prefilling

The catalog writes the selection to `sessionStorage` under `yom_sheep_quote_payload`, then the quote page copies it into the form field.

Contact Form 7: the field name must be `yom-sheep-payload`, or the field class must be `yom-sheep-quote-data`. The older name `nyu-sfs-payload` still works.

Gravity Forms: give the payload field the CSS class `yom-sheep-quote-data` for browser autofill. The server also recognizes input name `yom_sheep_quote_payload` and its older alias `nyu_sfs_quote_payload`, but GF's rendered numeric input names mean inputName alone may not enable autofill. Include the payload field's saved-value merge tag in notifications.

Also check:

- The quote page selected in **Configure** is the page that actually contains the form.
- The browser did not block `sessionStorage`.
- The dataset is **Published**. A Staged dataset is not quotable.

The mailed body is still rebuilt on the server. Prefill only carries row numbers, quantities, and the dataset ID.

## XLSX or ODS upload issues

CSV, TSV, and TXT use the native importer. XLSX and ODS need the scoped PhpSpreadsheet vendor bundle from a built distribution and its PHP extensions, including `ext-zip` and `ext-xml`. Source-only checkouts lack this bundle. Follow the repository build instructions; a plain Composer install is not sufficient.

Technical import guardrails are 8 MiB per file, 15,000 data rows, 100 columns, 500,000 processed cells, and a 4,000-byte cell/header check. They protect PHP memory and browser performance, and developers can adjust them with WordPress filters such as `yom_sheep_max_upload_bytes` and `yom_sheep_max_import_rows`. The first row must be the headers.

The Quick start **Copy system info** button reports whether `ext-zip` and `ext-xml` are loaded, and it includes the names and versions of active plugins. The text stays on this page until you copy it. Nothing is sent from the button. It does not include paths, secrets, email addresses, or user data.

## Theme width or layout

The catalog uses the theme content width by default. **Full bleed** is optional.

- Dataset setting: **Configure → Display settings → Full bleed**.
- Block setting: the **Full bleed** selector overrides that page only.
- Layout is Card Grid or Sortable Table on the dataset. The block layout override can force Table or Grid for one page.

A theme that removes the content container can still make a contained catalog look wide. Full bleed is the plugin control; the theme controls everything outside the catalog.

## Getting support

1. Open **Yet One More SheeP → Quick start** and click **Copy system info**. Paste that summary with your question. It lists the Yet One More SheeP version, WordPress version, PHP version, `ext-zip` and `ext-xml`, stored and Published counts, the quote provider, the theme name, and active plugin names and versions. Nothing is sent until you paste it somewhere yourself. It does not include paths, secrets, email addresses, or user data.
2. Documentation: [https://yetonemore.com/yom-sheep/](https://yetonemore.com/yom-sheep/)
3. Get help: [GitHub Issues](https://github.com/yetonemore/yom-sheep/issues). Do not include private spreadsheets, credentials, or customer details.
