=== Yet One More SheeP ===
Contributors: yetonemore
Tags: spreadsheet, catalog, filter, quote, csv
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.0.3
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Turn CSV, TSV, TXT, XLSX, or ODS spreadsheets into searchable, filterable catalogs with keyboard controls and server-verified quote requests.

== Description ==

Yet One More SheeP imports spreadsheets into filterable catalogs. Store and publish as many catalogs as the site needs. A new import is Staged and stays hidden from visitors until you publish it. Each published dataset has its own `[yet_one_more_sheep id="123"]` shortcode and Gutenberg block ID. A bare `[yet_one_more_sheep]` or `[yom_sheep]`, and block ID 0, shows the default published catalog. Publishing a dataset makes it the default.

Visitors can request a quote from the built-in Native email form. The server rebuilds every mailed line from the stored dataset before WordPress sends it with `wp_mail`. Contact Form 7 and Gravity Forms can be used instead of the built-in form. Yet One More SheeP does not send telemetry and does not phone home.

Product page and documentation: https://yetonemore.com/yom-sheep/
Public source: https://github.com/yetonemore/yom-sheep
Get help: https://github.com/yetonemore/yom-sheep/issues
Author: https://yetonemore.com/

Accepted imports are CSV, TSV, TXT, XLSX, and ODS. Legacy Excel `.xls` files are not supported.

Built ZIPs bundle namespace-isolated PhpSpreadsheet (`YomSheep\Vendor`) for XLSX and ODS. That bundle is built reproducibly from `composer.json` and `composer.lock` by `bin/build-plugin-zip.sh` in the public GitHub repository (https://github.com/yetonemore/yom-sheep). The release ZIP includes `composer.json`, `composer.lock`, and the third-party license texts in `third-party-licenses/`. Nested Composer manifests inside `vendor/` are omitted. All first-party JavaScript and CSS files ship unminified as readable source. The plugin code is GPL-2.0-or-later. PhpSpreadsheet remains MIT.

All Published catalog rows reach the browser, including hidden columns. Remove private data before import; display controls are not access controls.

== Installation ==

1. Upload the `yet-one-more-sheep` folder to `/wp-content/plugins/`, or upload the release ZIP from Plugins → Add New → Upload Plugin. The main file is `yet-one-more-sheep.php`.
2. Activate Yet One More SheeP.
3. Import a spreadsheet, configure the columns, and publish the catalogs visitors should see. Staged datasets are not published to visitors. Publishing a dataset makes it the default.
4. Add `[yet_one_more_sheep]` or `[yom_sheep]` for the default published catalog, `[yet_one_more_sheep id="123"]` for one published dataset, or the Yet One More SheeP Catalog block. Legacy aliases `[nyu_sfs]`, `[nyu_sfs_grid]`, and `[nyu_sfs_table]` call the same renderer.

The plugin text domain is `yet-one-more-sheep`. WordPress.org language packs use that slug. Documentation: https://yetonemore.com/yom-sheep/

If you tested the earlier v1.0.0 `yom-sheep` preview ZIP, deactivate that copy first. Do not click Delete in WordPress Admin before backing up your spreadsheet, because the old preview's uninstall script removes plugin datasets.

== Frequently Asked Questions ==

= Which file formats can I import, and what are the limits? =

CSV, TSV, TXT, XLSX, and ODS. The first row must be the headers. Technical import guardrails are 8 MiB, 15,000 data rows, 100 columns, 500,000 processed cells, and a 4,000-byte cell/header check. They protect PHP memory and browser performance. Developers can adjust them with the `yom_sheep_max_upload_bytes`, `yom_sheep_max_import_rows`, `yom_sheep_max_import_columns`, `yom_sheep_max_import_cells`, and `yom_sheep_max_cell_chars` filters. XLSX and ODS also need the PHP `ext-zip` and `ext-xml` extensions.

= What is the difference between Staged and Published? =

Store and publish as many catalogs as the site needs. A new import is Staged and is not published to visitors. Data is stored in WordPress. Published catalog rows are delivered to visitors' browsers, including hidden columns. Each published dataset stays published until you unpublish or delete it, and each one has its own shortcode and block ID. A bare `[yet_one_more_sheep]`, `[yom_sheep]`, or block ID 0 shows the default published catalog. Publishing a dataset makes it the default. If that default is unpublished or deleted, the highest-ID remaining published catalog becomes the default. Replacing a dataset updates its rows and keeps its current status.

= What is the difference between the Native email form, Contact Form 7, and Gravity Forms? =

The Native email form is built in. Choose Native email form on the dataset screen. It opens a modal on the catalog and emails the recipient you set, or the WordPress `admin_email` when that address is empty. It uses a nonce, a honeypot, and a limit of 5 requests per IP every 10 minutes. Contact Form 7 uses a field named `yom-sheep-payload` or the class `yom-sheep-quote-data`. Gravity Forms needs the class `yom-sheep-quote-data` for browser autofill; its server hook also recognizes input name `yom_sheep_quote_payload`. Include the payload field's saved-value merge tag in form notifications. Those two providers deliver through the form plugin you chose.

= Can a visitor change the price or name that gets emailed? =

No. The browser may send row numbers, quantities, and a short note. Yet One More SheeP rebuilds the mailed lines from the stored dataset on the server. Client-supplied prices and item text are not copied into the email.

= Should I use the Gutenberg block or the shortcode? =

Either one. The Yet One More SheeP Catalog block has a dataset ID (0 uses the default published catalog), a layout override, and an optional Full bleed selector. `[yet_one_more_sheep]` and `[yom_sheep]` render that default catalog. `[yet_one_more_sheep id="123"]` shows that dataset only when it is Published. The legacy aliases `[nyu_sfs]`, `[nyu_sfs_grid]`, and `[nyu_sfs_table]` stay registered.

= Does Yet One More SheeP send visitor data anywhere else? =

There is no plugin telemetry or phone-home. Published catalog rows are sent to visitors' browsers. The built-in quote form uses the site's `wp_mail`, while Contact Form 7 and Gravity Forms use their configured delivery services. External images and links can contact other hosts.

= What does uninstall remove? =

Uninstall deletes Yet One More SheeP options, legacy `nyu_sfs` options, dataset posts and their meta, and the plugin's import temp directory when it is inside the uploads folder. It does not delete pages you created, and it does not delete Contact Form 7 or Gravity Forms forms.

= What happens to an older alpha install that used nyu_sfs? =

Dataset posts and meta that used the `nyu_sfs` prefix are migrated once. The old shortcodes `[nyu_sfs]`, `[nyu_sfs_grid]`, and `[nyu_sfs_table]` keep working. Older quote field names are still accepted. The WordPress.org folder name is `yet-one-more-sheep`.

= Does Yet One More SheeP support other languages and right-to-left layouts? =

Yes. Strings use the `yet-one-more-sheep` text domain. The plugin folder name is `yet-one-more-sheep`. After the plugin is listed, translations are delivered from translate.wordpress.org for that slug. The catalog follows the site locale, including right-to-left languages. You do not need a separate translation plugin for the WordPress.org language packs.

== Screenshots ==

1. Column mapping and dataset configuration in WordPress Admin.
2. Searchable, filterable frontend catalog (Card Grid and Sortable Table views).
3. Built-in Native quote request modal with server-verified catalog lines.

== Changelog ==

= 1.0.3 =
* Include `composer.json` and `composer.lock` in the release ZIP, together with third-party license texts in `third-party-licenses/`.
* Package only filesystem-safe vendor paths, with no spaces or other names that break across operating systems.
* Place the top-level admin menu at WordPress's default position, at the bottom of the sidebar below Settings.
* Pass HTTP status codes through `wp_die()` response arguments, and harden import file reads and temp-file writes.

= 1.0.2 =
* Remove dataset storage and simultaneous-publication caps so sites can store and publish multiple catalogs freely. Display `[yet_one_more_sheep id="..."]` in the Datasets table and show a Default badge when multiple catalogs are published. Document import bounds as developer-filterable performance guardrails.

= 1.0.1 =
* Permanent slug and folder `yet-one-more-sheep`, main file `yet-one-more-sheep.php`, and text domain `yet-one-more-sheep`. `[yet_one_more_sheep]` renders the same catalog as `[yom_sheep]`. Stored datasets, post meta, and options are unchanged.
* Upgrade note: because the folder changed from `yom-sheep`, deactivate an older preview ZIP first. Do not click Delete before backing up the spreadsheet. The old preview uninstall script removes plugin datasets.
* Upload storage no longer recurses through the upload directory filter. Upload filters are always removed, and a stored file outside the plugin temp directory is deleted and rejected.
* Plugins screen Documentation and Get help links. Quick start Copy system info lists active plugin names and versions without paths, secrets, addresses, or IP addresses.
* Contact Form 7 live verification on WordPress 7.2: a tampered posted payload is replaced with the stored product name and price.
* Tested up to WordPress 7.2. Requires WordPress 6.0 and PHP 8.1. No database migration; stored data stays on schema 1.0.0.
* Directory readme for 1.0.1, including screenshots. Accepted imports remain CSV, TSV, TXT, XLSX, and ODS.

= 1.0.0 =
* Initial v1.0.0 developer preview source publication.
