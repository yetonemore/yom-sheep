# Quote integration — Yet One More SheeP — v1.0.2 (Early Public Release)

[Overview](../README.md) · [Install](QUICK-INSTALL.md) · [Security](../SECURITY.md)

Yet One More SheeP collects a selection, not a checkout/payment order. The WordPress plugin rebuilds the quote's catalog fields on the server before sending them through native email, Contact Form 7 (CF7), or Gravity Forms (GF). A browser preview or printed quote is not an authenticated offer.

## Shared setup

1. Publish the catalog and open **Configure → Quote request**. Each published dataset has its own quote settings. A bare shortcode quotes the default published catalog.
2. Turn on **Enable quote requests** and choose a provider.
3. In the column mapper, mark fields such as SKU, item name, and price as **Include in Quote** if you want them in the email. Do not include confidential columns.
4. Set **Max items** (default 50, allowed 1–100 distinct rows) and save.
5. Test from the public catalog while logged out, with a test inbox you control.

Visitors select **Add to quote**, open **View quote**, change quantities or remove items, then choose **Request Quote**. Quantities must be positive integers; the server caps them at 9,999. Client line notes are sanitized and limited to 200 characters with mbstring (bytes without it).

## Native email form

Choose **Native email form** in **Configure → Quote request**. That is the label on the plugin screen. No extra form plugin or quote page is required.

- **Recipient email:** leave blank to use the WordPress administration email; otherwise use a mailbox you control.
- **Email subject:** supports `{site_name}`.
- The modal requires name and a valid email; phone and a general note are optional. The general note is capped at 500 characters with mbstring.
- The adapter posts to WordPress `admin-ajax.php` using `yom_sheep_submit_quote`, with a nonce and a honeypot.
- The handler applies a best-effort transient-based rate limit of five counted attempts per source address, with a ten-minute expiry refreshed by counted attempts. This is not a distributed abuse-control guarantee. Reverse proxies may cause users to share an address bucket.
- Mail is sent using `wp_mail()`, as plain text, with the visitor address as Reply-To. A successful mail API result is not proof of inbox delivery.

Do not leave full-page caches serving expired form nonces. Reload/purge stale pages if the form reports expiry. Configure delivery and stronger anti-abuse controls at the site level.

## Contact Form 7

Install/activate CF7 separately. Create a form with name/email fields, and include this payload field in its **Form** tab:

```text
[hidden yom-sheep-payload]
```

In its **Mail** tab, include the corresponding mail tag in the message body:

```text
Catalog selection:
[yom-sheep-payload]
```

Then:

1. Embed that CF7 form on a published page on the **same origin** as the catalog.
2. On the dataset, select **Contact Form 7** and choose that page as **Quote page**.
3. Leave **Target field class** at `yom-sheep-quote-data` unless you are deliberately using a different field class.
4. Save, select items in the catalog, and request a quote. The browser stores a canonical JSON selection in `sessionStorage`, redirects, and fills the payload field.
5. Submit the form and inspect the delivered body for server-rebuilt catalog fields, quantities, and no raw JSON.

The recognized field name is the simplest setup. Alternatively, a CF7 input/textarea form tag can carry `class:yom-sheep-quote-data`, or the configured custom target class. The `wpcf7_posted_data` filter replaces recognized posted fields before CF7 constructs its mail. Include the actual field's mail tag if you use a custom name.

CF7 owns its recipient, notifications, consent, spam controls, and delivery. The native form's nonce and rate limiter do **not** protect CF7 submissions. An invalid selection becomes a refusal message; the connector does not necessarily stop CF7 from sending its other fields.

## Gravity Forms

Install/activate GF separately; its license is not included. Create a form with the desired contact fields and a **Paragraph Text** field for the quote payload.

1. Give the payload field the **Custom CSS Class** `yom-sheep-quote-data` (field settings location varies by GF version). The class can be on GF's field wrapper; the browser bridge looks inside it for an input/textarea.
2. If using dynamic population, set the parameter/input name to `yom_sheep_quote_payload`. **Keep the CSS class as well:** GF normally renders numeric input names, and a server-recognized inputName alone is not sufficient evidence of browser autofill.
3. Embed the form on a same-origin published page.
4. In Yet One More SheeP, choose **Gravity Forms**, select the **Quote page**, keep the matching target class, and save.
5. Include the payload field's merge tag in the GF notification body. Use GF's merge-tag picker rather than guessing a field ID. Configure the notification recipient in GF.
6. Perform a catalog-to-form submission. Inspect the saved entry value and received notification to confirm they contain the rebuilt body rather than JSON or browser-edited catalog text.

The connector hooks `gform_save_field_value` for fields recognized by inputName or CSS class. It replaces the saved field value with server-rebuilt plain text. Any custom notification/add-on that reads raw request data instead of the saved field can bypass that integration; verify the exact GF configuration and add-ons you deploy. AJAX/multipage/delayed forms also need explicit end-to-end testing.

## Handoff rules and troubleshooting

- Catalog and quote page must use the same protocol/host/port and the same browser tab/session. `sessionStorage` is origin- and tab-scoped; a new tab, cross-origin redirect, or blocked storage can lose the selection.
- Configure the actual quote page in the dataset. The plugin uses that setting to load its bridge even when the page has no catalog.
- Use one payload target/form per quote page: autofill chooses the first matching field. Keep it present on initial page load; dynamically inserted form fields are not a promised integration path.
- The saved selection uses the key `yom_sheep_quote_payload`. The saved-quote card offers **Clear saved quote**. Do not assume form submission always clears storage.
- Third-party providers use their own email settings. The dataset's native recipient/subject does not configure GF/CF7 notifications.
- If the message contains raw JSON, inspect field recognition and notification settings. If it contains a refusal, check publication status, quote enablement, payload version, and row indexes.
- If the modal says mail was sent but no message arrives, check SMTP/provider logs and spam filtering using redacted diagnostics.

Older payload field names and shortcode aliases remain supported for migration. New integrations should use the current identifiers above.

## Integrity boundaries

The canonical browser selection is:

```json
{"v":1,"dataset_id":123,"lines":[{"row":0,"qty":2}]}
```

`row` is a zero-based index into the stored dataset, not a row number in the currently filtered/sorted table. The server:

- Requires a Published Yet One More SheeP dataset with quote requests enabled; native AJAX also requires the native provider.
- Parses the versioned payload and validates row indexes and quantities, ignores duplicate rows, bounds scanned entries, and enforces the item cap.
- Rebuilds labels and selected cell values from the stored column map and dataset. Client-supplied item names, prices, or arbitrary quote bodies are not authoritative.
- Adds explicitly labeled, sanitized visitor notes and contact information; those remain visitor-supplied statements, not verified catalog facts.

This is **server reconstruction**, not a cryptographic signature, inventory reservation, price lock, identity check, or payment system. The selection has no dataset-version token. If you replace/reorder a Published dataset while visitors have old selections, a saved row index can refer to different current data. Clear selections/reload after updates and review quotes before accepting them.

Data is stored in WordPress. Only Include in Quote columns are mailed as catalog fields, but published catalog rows are delivered to visitors' browsers, including hidden columns. Hidden columns are not a security boundary. Staged datasets are not published to visitors.

## Standalone hosts

The `<yom-sheep>` demo emits a bubbling `yomsheep:quote` event. Its payload contains row selections, not trusted catalog prices. The static page logs it and does not send email. A standalone host must provide its own authoritative dataset lookup, publication/access checks, validation, abuse controls, and server reconstruction. Loading the WordPress adapter into a static page does not supply those services.

## Native extension hooks

For developers, the native handler exposes:

| Hook | Arguments |
| --- | --- |
| `yom_sheep_quote_mail_recipient` filter | recipient, dataset ID, sanitized customer array |
| `yom_sheep_quote_mail_subject` filter | subject, dataset ID, sanitized customer array |
| `yom_sheep_quote_mail_body` filter | body, dataset ID, sanitized customer array, rebuilt quote |
| `yom_sheep_quote_submitted` action | dataset ID, sanitized customer array, rebuilt quote, mail-result boolean |

Extensions run trusted server code and can weaken guarantees. Never replace the rebuilt quote with raw request text or log customer information unnecessarily.
