# Security policy — Developer Preview

## Report privately

Send suspected vulnerabilities to **dev@yetonemore.com** with subject **Yom SheeP security report**. Include the affected version, component, impact, minimal reproduction using synthetic data, and any proposed mitigation. Do not open a public issue with credentials, customer spreadsheets, exploit details against a live site, or private infrastructure information. General questions can go to **hello@yetonemore.com**.

Do not send passwords, API keys, full database dumps, or customer contact lists. Redact screenshots and logs. No bounty, response SLA, or long-term support commitment is implied by this preview.

## Supported scope

This policy covers the current **Developer Preview · Free 1.0** (plugin 1.0.0) source and its documented WordPress/standalone components. Test against the current preview before reporting. Older alpha builds are not a supported production line; migration compatibility is not a security-maintenance promise. Dependencies, WordPress, PHP, and form plugins must also be kept current by the operator.

## Trust boundaries and limitations

- **Published data is public.** Data is stored in WordPress. Published catalog rows are delivered to visitors' browsers, including hidden columns. Search Only roles, filters, and quote inclusion switches are not authorization controls. Remove confidential data before import; do not rely on hiding fields. Cache purges are needed when withdrawing previously public content.
- **Staged is not published to visitors, and it is not a secret vault.** The normal renderer and quote loader reject unpublished datasets, but administrators, backups, other plugins, and hosting access can still expose database content. Use staging sites and non-sensitive fixtures for evaluation.
- **Quote reconstruction is not a signature.** WordPress rebuilds recognized quote fields from stored rows/maps. Visitor notes/contact information remain untrusted. Quotes have no version lock: replacing/reordering rows can change what an old row-index selection refers to. No price guarantee, stock reservation, or customer authentication is supplied.
- **Native abuse controls are limited.** The native handler checks a nonce, honeypot, and transient-based IP rate limit. Public nonces do not authenticate buyers, and the rate limiter is not a transactional/distributed protection system. Configure infrastructure-level request limits and mail abuse controls as needed.
- **Third-party forms own their boundary.** GF/CF7 use their own validation, anti-spam, retention, consent, and mail systems. The native handler's controls do not automatically apply. Test notifications and add-ons to ensure they consume rebuilt fields rather than raw request data.
- **Spreadsheet parsing has resource costs.** Import bounds are not a complete defense against hostile compressed workbooks; the spreadsheet library loads a workbook before some row/cell checks. Restrict imports to trusted administrators, keep dependencies current, and impose host upload/memory/time limits. Avoid arbitrary public file uploads.
- **Custom code is trusted code.** Hooks can alter mail and capability rules. Do not return raw request strings as trusted quote content or weaken access checks.
- **Static hosting is not a backend.** The standalone component emits untrusted selection events only. Its host must implement server validation, authoritative lookups, mail delivery, and abuse controls.

## Data handling

Catalog rows and configuration live in WordPress posts/meta/options. The quote-page bridge stores selections in tab/origin-scoped `sessionStorage`; do not assume a hidden payload field or storage value is trustworthy. The native request sends name/email and optional phone/note through WordPress mail; mail providers, logs, backups, GF/CF7 entries, and custom hooks can retain personal data.

Yom SheeP has no built-in telemetry. Configured remote images/links and other site integrations can generate external requests. Site operators must provide appropriate privacy notices, control retention, secure email delivery, and handle data-subject requests under their applicable obligations.

## Deployment checklist

- Evaluate on a staging site, back up before upgrades, and use only data intended to become public.
- Use HTTPS and least-privilege WordPress accounts; keep the default administrative import capability unless a narrower custom role has been reviewed.
- Install a trusted built ZIP with scoped dependencies for XLSX/ODS; do not load site-root Composer dependencies or create global namespace aliases.
- Review the lockfile and dependency advisories before building; a privacy scan does not establish dependency safety.
- Verify nonce expiry/caching behavior, publication changes, stale selections, invalid payload refusals, notification bodies, mail delivery, and abuse controls.
- Do not expose test directories, source tooling, development servers, or imported temporary files as production endpoints. Ship the plugin distribution, not the whole repository.
- For standalone inline JSON, use HTML-safe serialization or a separate JSON file to prevent script-element termination by untrusted text.
- Run the checks in [CONTRIBUTING.md](CONTRIBUTING.md), then test the actual WordPress/forms deployment. Passing unit tests alone is not a production security assessment.

YOM names and logos are brand marks of Nikita Yu and are separate from the GPL-2.0-or-later code license.
