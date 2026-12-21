# Frequently asked questions

[Overview](../README.md) · [Install](QUICK-INSTALL.md) · [Quote setup](QUOTE-INTEGRATION.md) · [Known issues](KNOWN-ISSUES.md)

## 1. Is v1.0.2 already listed on WordPress.org?

This is **Yet One More SheeP — v1.0.2 (Early Public Release)**. It does not by itself certify a WordPress.org directory listing. Install [yet-one-more-sheep-1.0.2.zip](https://github.com/yetonemore/yom-sheep/releases/latest) from GitHub Releases, evaluate with staging data, test your theme and forms, and review the known boundaries in [SECURITY.md](../SECURITY.md) and [Known issues](KNOWN-ISSUES.md). If you tested the v1.0.0 `yom-sheep` preview ZIP, deactivate that copy before installing `yet-one-more-sheep-1.0.2.zip`, and back up the spreadsheet before using Delete.

## 2. Which files can I import?

CSV, TSV, TXT, XLSX, and ODS, with column headers in the first row. CSV/TSV/TXT use the native importer. XLSX/ODS require the scoped PhpSpreadsheet bundle from the full release build and PHP extensions. `.xls` is not an allowed upload extension in this release. The standalone web component consumes normalized JSON, not spreadsheets.

## 3. Why does XLSX/ODS fail after downloading the source?

The release ZIP from [GitHub Releases](https://github.com/yetonemore/yom-sheep/releases/latest) includes the scoped vendor bundle. A source checkout does not include `vendor/`. Use the [full build procedure](QUICK-INSTALL.md#build-the-complete-distribution-from-source) or the release ZIP. A plain Composer install provides unscoped classes and is not enough; the importer expects `YomSheep\Vendor` classes. A CSV/TSV-only source trial remains possible.

## 4. How many catalogs can I store, and what are the import guardrails?

Store and publish as many catalogs as the site needs. Each published dataset has its own `[yet_one_more_sheep id="123"]` shortcode and Gutenberg block ID. A bare `[yet_one_more_sheep]` or `[yom_sheep]`, and block ID 0, shows the default published catalog. Publishing a dataset makes it the default; if that default is unpublished or deleted, the highest-ID remaining published catalog becomes the default. Technical import guardrails are 8 MiB, 15,000 data rows, 100 columns, 500,000 processed cells, and a 4,000-byte cell/header check. They protect PHP memory and browser performance and are adjustable with WordPress filters such as `yom_sheep_max_upload_bytes` and `yom_sheep_max_import_rows`. Hosting limits can be lower. Each whole Published dataset is sent to the browser, so evaluate realistic sizes on low-powered devices.

## 5. Why is my shortcode or block empty?

A Staged dataset is not published to visitors. Publish it, verify the ID, and check the public page with JavaScript enabled. An ID of `0`, and a bare `[yet_one_more_sheep]` or `[yom_sheep]`, uses the default published catalog. Purge page caches after publication changes. An administrator's unpublished-catalog notice does not mean visitors can see it.

## 6. How do I replace a spreadsheet without changing the embed?

Use **Replace** on the existing dataset. It retains the dataset ID and publication status. Check the column map afterward, especially if headers changed. Replacing a Published dataset affects visitors immediately; row-index quote selections can become stale if the rows move.

## 7. Can I hide wholesale costs or customer details in a column?

No. Hidden/Search Only/Show in Output controls do not protect confidentiality. All stored rows for a Published catalog are included in page boot data. Remove private columns before importing. Include in Quote can also expose a non-visible column in email.

## 8. How do I change layout or page size?

Configure the dataset's Card Grid or Sortable Table and Items per page settings (5–200). The shortcode and block can override layout/full bleed, but not page size or the column map. See [the reference](SHORTCODES-AND-BLOCKS.md).

## 9. How do I add sidebar filters or sort prices numerically?

Enable **Add to Sidebar Filters** for a useful categorical column. Use Number type for consistent numeric values. Table header sort buttons toggle direction; a price column stored as text can sort lexically. Test localized values and avoid mixing currency symbols/number conventions unnecessarily.

## 10. Do I need Contact Form 7 or Gravity Forms?

No. The Native email form uses WordPress mail. CF7/GF are optional, separately installed providers; GF licensing is separate. Their connectors need a recognized payload field, a same-origin quote page, and notification-body configuration.

## 11. Can someone edit a quote's price in browser tools?

Browser displays can be edited, but recognized WordPress quote paths rebuild catalog fields from server-stored rows and map settings. A printed/browser quote is not proof of a server-verified request. Visitor contact fields/notes are still untrusted, and third-party form add-ons must be tested.

## 12. Why does the form say sent but no email arrives?

The plugin calls `wp_mail()` or delegates to the chosen form provider. Success means the mail API accepted the operation, not that the recipient received it. Check the correct provider's notification recipient, your transport/SMTP logs, and spam filtering. Do not paste secrets or real customer messages into public issues.

## 13. Why is the GF/CF7 field blank?

Use the same origin and tab, allow `sessionStorage`, configure the actual quote page, and ensure the target field is present when the page loads. For GF, add the `yom-sheep-quote-data` CSS class even if its dynamic population name is configured. Multiple matching fields or delayed forms need special testing. See [handoff troubleshooting](QUOTE-INTEGRATION.md#handoff-rules-and-troubleshooting).

## 14. Does the standalone demo email or verify quotes?

No. It is a static demonstration of the shared engine and bubbling `yomsheep:quote` events. Your own host needs a trusted server to validate/rebuild selections and send messages. The demo works without a build step or npm dependencies.

## 15. Does it support RTL and accessible navigation?

It has direction-aware styles, translated-string hooks, keyboard controls, focus handling, result announcements, and reduced-motion support. Standalone hosts can use `dir="rtl"`. Actual accessibility depends on the surrounding theme/content/forms and needs testing; no WCAG certification is asserted.

## 16. Does it track visitors or upload my sheets to a service?

There is no plugin telemetry/phone-home. Catalog data is held in your WordPress database and rendered to browsers when Published. Quote mail travels through your site's mail/form services. External image URLs, links, other plugins, hosting logs, or custom integrations can contact external services. Explain those practices in your own privacy notice.

## 17. What happens when I deactivate or uninstall?

Deactivation preserves catalog data; uninstall removes plugin options (including legacy options), dataset posts/meta, and the plugin import temp directory when safely located under uploads. It does not remove pages or GF/CF7 forms. Export/back up important data before uninstalling; backups and mailboxes can retain copies independently.

## 18. Can I upgrade an older alpha installation?

Version 1.0 includes migration for legacy dataset, option, and meta identifiers and accepts old shortcode and payload aliases. Back up the database and test the upgrade on a copy. Use `[yet_one_more_sheep]` or `[yom_sheep]` for new pages. Legacy grid and table suffixes do not force the layout. If you still have the v1.0.0 `yom-sheep` preview, deactivate it before installing `yet-one-more-sheep-1.0.2.zip`.

## 19. Does this replace WooCommerce, checkout, or inventory management?

No. It presents a catalog and requests human-reviewed quotes. It does not take payment, reserve stock, lock prices, or generate a signed offer. Print Quote is browser printing, not a verified PDF invoice service.

## 20. How do I report a bug or contribute?

Use the [public repository](https://github.com/yetonemore/yom-sheep) for non-sensitive reports and follow [CONTRIBUTING.md](../CONTRIBUTING.md). Include versions, a small synthetic sheet, steps, expected/actual behavior, and redacted diagnostics. Send security-sensitive reports privately as described in [SECURITY.md](../SECURITY.md).
