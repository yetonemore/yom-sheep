# Yet One More SheeP user guide

**Yet One More SheeP — v1.0.2 (Early Public Release).** Yet One More SheeP turns a spreadsheet into a searchable, filterable catalog with keyboard controls. The WordPress quote paths rebuild catalog fields from stored rows before mailing them. The plugin license is GPL-2.0-or-later.

Product page: [https://yetonemore.com/yom-sheep/](https://yetonemore.com/yom-sheep/)

Requires WordPress 6.0 or newer (tested up to 7.2) and PHP 8.1 or newer. Accepted imports are CSV, TSV, TXT, XLSX, and ODS. Legacy Excel `.xls` files are not supported. The plugin license is GPL-2.0-or-later.

## Supported files and limits

Import CSV, TSV, TXT, XLSX, or ODS. The first row must be the column headers.

These technical guardrails protect PHP memory and browser performance. Developers can adjust them with WordPress filters (`yom_sheep_max_upload_bytes`, `yom_sheep_max_import_rows`, `yom_sheep_max_import_columns`, `yom_sheep_max_import_cells`, and `yom_sheep_max_cell_chars`).

| Limit | Value |
| --- | --- |
| Upload size | 8 MiB |
| Data rows | 15,000 (not counting the header) |
| Columns | 100 |
| Processed cells | 500,000 |
| Cell or header check | 4,000 bytes |

XLSX and ODS require the scoped PhpSpreadsheet bundle from a built distribution and its PHP extensions, including `ext-zip` and `ext-xml`. Source checkouts do not bundle vendor dependencies; a plain Composer install is not sufficient. CSV, TSV, and TXT use the native importer.

## Staged vs Published

Store and publish as many catalogs as the site needs.

- A new import is **Staged**. Staged datasets are not published to visitors.
- Each **Published** catalog stays published until you unpublish or delete it. Visitors can see every published catalog you embed.
- Each published dataset has its own `[yet_one_more_sheep id="123"]` shortcode and Gutenberg block ID.
- A bare `[yet_one_more_sheep]` or `[yom_sheep]`, and block ID `0`, shows the default published catalog. Publishing a dataset makes it the default. If that default is unpublished or deleted, the highest-ID remaining published catalog becomes the default.
- Replacing a dataset updates its rows in place and keeps its current Staged or Published status.

## Column mapper

Open **Configure** on a dataset. For each column you can set:

- **Title** — the primary name of the item.
- **Image** — an image URL shown on the card or in the table.
- **Facet** — a filter. Use **Add to Sidebar Filters** for the filters visitors see.
- **Details** — a field shown on the card and as a table column.
- **Searchable** — the Search Only role. The column is included in search and is not a visible detail by itself.
- **Include in Quote** — the column is copied into the quote from the stored cell, not from what the browser sends.
- **Grid vs Table** — the dataset display setting. Card Grid is the visual layout. Sortable Table is the data layout.

**Show in Output** controls table presentation; grid roles can still show fields, and the table falls back to all headers if none are visible. Data is stored in WordPress. Published catalog rows are delivered to visitors' browsers, including hidden columns. Remove private columns before import. **Full bleed** is off by default and is an optional theme-width override.

## Show the catalog

Visitors only see a **Published** dataset.

### Gutenberg block

Insert the **Yet One More SheeP Catalog** block.

| Attribute | Behavior |
| --- | --- |
| Dataset ID | `0` uses the default published catalog. Any other ID shows that dataset only when it is Published. |
| Layout override | Empty follows the dataset setting. Table or Grid overrides it for this block. |
| Full bleed | Optional width override for this block. |

### Shortcode

- `[yet_one_more_sheep]` and `[yom_sheep]` show the default published catalog. They call the same renderer.
- `[yet_one_more_sheep id="123"]` shows dataset 123 only when that dataset is Published.

Older alpha tags still work: `[nyu_sfs]`, `[nyu_sfs_grid]`, and `[nyu_sfs_table]`.

## Quote requests

Turn quotes on in **Configure** and choose one provider. Every provider mails lines rebuilt on the server from the Published dataset. A price or name typed in the browser is not copied into the email.

### Native email form

Choose **Native email form**. That is the label on the dataset screen. The catalog opens a built-in request modal. No extra form plugin is required.

- Recipient defaults to the WordPress `admin_email` when the recipient field is left empty.
- The form uses a nonce, a honeypot, and a limit of 5 requests per IP every 10 minutes.
- WordPress sends the message with `wp_mail()`.

### Contact Form 7

Choose **Contact Form 7** and select the page that contains the form. On that form, add a field named `yom-sheep-payload`, or give the field the class `yom-sheep-quote-data`.

The catalog stores the selection in `sessionStorage` and fills that field on the quote page. The plugin then replaces the posted field with the rebuilt quote. The older field name `nyu-sfs-payload` is still accepted.

### Gravity Forms

Choose **Gravity Forms** and select the page that contains the form. Add the CSS class `yom-sheep-quote-data` to the payload field for browser autofill, and include its saved-value merge tag in notifications.

The same `sessionStorage` handoff fills the first matching field. The server also recognizes input name `yom_sheep_quote_payload` and older `nyu_sfs_quote_payload`, but GF's numeric rendered names mean inputName alone may not enable browser autofill.

## Where to get help

- Documentation: [https://yetonemore.com/yom-sheep/](https://yetonemore.com/yom-sheep/)
- Get help: [GitHub Issues](https://github.com/yetonemore/yom-sheep/issues). Share only synthetic data and redacted diagnostics.
- In wp-admin, open **Yet One More SheeP → Quick start** and use **Copy system info**. The copied text is the plugin version, WordPress version, PHP version, whether `ext-zip` and `ext-xml` are loaded, stored and Published dataset counts, the active quote provider, the theme name, and the names and versions of active plugins. It stays in the browser until you copy it. Nothing is sent from the button. It does not include paths, secrets, email addresses, or user data.
