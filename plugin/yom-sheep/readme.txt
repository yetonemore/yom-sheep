=== Yet One More SheeP ===
Contributors: yetonemore
Tags: spreadsheet, catalog, filter, quote, csv
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Turn CSV, TSV, XLSX, or ODS spreadsheets into searchable, filterable catalogs with keyboard controls and server-verified quote requests.

== Description ==

Developer Preview · Free 1.0. Evaluate on a staging site with non-sensitive data. This preview does not confirm WordPress.org availability or production readiness. Install yom-sheep-1.0.0.zip from https://github.com/yetonemore/yom-sheep/releases/latest (Plugins → Add New → Upload Plugin → Activate). SHA-256: f9858827f969da2a266fd29038d80fbfa85c0735f958afdd18fffefdce43a30c. Size: 1,482,811 bytes.

Public source: https://github.com/yetonemore/yom-sheep
Author: https://yetonemore.com/

Yet One More SheeP imports a spreadsheet and publishes one filterable catalog. Free stores up to 3 datasets. A new import is Staged. At most one dataset is Published at a time, and only a Published dataset is visible to visitors.

Visitors can request a quote from the built-in Native email form. The server rebuilds every mailed line from the stored dataset before WordPress sends it with `wp_mail`. Contact Form 7 and Gravity Forms can be used instead of the built-in form. Yet One More SheeP does not send telemetry and does not phone home.

Product page and documentation: https://yetonemore.com/yom-sheep/

Built distributions bundle namespace-isolated PhpSpreadsheet for XLSX and ODS import and retain its MIT license in `third-party-licenses/`. Source checkouts do not include vendor dependencies; use the repository build instructions for workbook support. The plugin itself is GPL-2.0-or-later.

All Published catalog rows reach the browser, including hidden columns. Remove private data before import; display controls are not access controls.

== Installation ==

1. Upload the `yom-sheep` folder to `/wp-content/plugins/`.
2. Activate Yet One More SheeP.
3. Import a spreadsheet, configure the columns, and set the dataset to Published. Staged datasets are not published to visitors.
4. Add the shortcode `[yom_sheep]` or the Yet One More SheeP Catalog block to a page.

Documentation: https://yetonemore.com/yom-sheep/

== Frequently Asked Questions ==

= Which file formats can I import, and what are the limits? =

CSV, TSV, TXT, XLSX, and ODS. The first row must be the headers. Free accepts files up to 8 MiB, 15,000 data rows, 100 columns, 500,000 processed cells, and a 4,000-byte cell/header check. XLSX and ODS also need the PHP `ext-zip` and `ext-xml` extensions.

= What is the difference between Staged and Published? =

Free stores up to 3 datasets. A new import is Staged and is not published to visitors. Data is stored in WordPress. Published catalog rows are delivered to visitors' browsers, including hidden columns. At most one dataset can be Published, and that is the catalog visitors see. Publishing a second dataset returns the previous one to Staged. Replacing a dataset updates its rows and keeps its current status. At the 3-dataset cap, replace or delete one before importing another.

= What is the difference between the Native email form, Contact Form 7, and Gravity Forms? =

The Native email form is built in. Choose Native email form on the dataset screen. It opens a modal on the catalog and emails the recipient you set, or the WordPress `admin_email` when that address is empty. It uses a nonce, a honeypot, and a limit of 5 requests per IP every 10 minutes. Contact Form 7 uses a field named `yom-sheep-payload` or the class `yom-sheep-quote-data`. Gravity Forms needs the class `yom-sheep-quote-data` for browser autofill; its server hook also recognizes input name `yom_sheep_quote_payload`. Include the payload field's saved-value merge tag in form notifications. Those two providers deliver through the form plugin you chose.

= Can a visitor change the price or name that gets emailed? =

No. The browser may send row numbers, quantities, and a short note. Yet One More SheeP rebuilds the mailed lines from the stored dataset on the server. Client-supplied prices and item text are not copied into the email.

= Should I use the Gutenberg block or the shortcode? =

Either one. The Yet One More SheeP Catalog block has a dataset ID (0 uses the Published dataset), a layout override, and an optional Full bleed selector. The shortcode `[yom_sheep]` shows the Published dataset, and `[yom_sheep id="123"]` shows that dataset only when it is Published.

= Does Yet One More SheeP send visitor data anywhere else? =

There is no plugin telemetry or phone-home. Published catalog rows are sent to visitors' browsers. The built-in quote form uses the site's `wp_mail`, while Contact Form 7 and Gravity Forms use their configured delivery services. External images and links can contact other hosts.

= What does uninstall remove? =

Uninstall deletes Yet One More SheeP options, legacy `nyu_sfs` options, dataset posts and their meta, and the plugin's import temp directory when it is inside the uploads folder. It does not delete pages you created, and it does not delete Contact Form 7 or Gravity Forms forms.

= What happens to an older alpha install that used nyu_sfs? =

Dataset posts and meta that used the `nyu_sfs` prefix are migrated once. The old shortcodes `[nyu_sfs]`, `[nyu_sfs_grid]`, and `[nyu_sfs_table]` keep working. Older quote field names are still accepted.

= Does Yet One More SheeP support other languages and right-to-left layouts? =

Yes. Strings use the `yom-sheep` text domain and are translated on GlotPress at translate.wordpress.org after the plugin is listed. The catalog follows the site locale, including right-to-left languages. You do not need a separate translation plugin for the WordPress.org language packs.

== Changelog ==

= 1.0.0 =
* Developer Preview · Free 1.0 source publication.
