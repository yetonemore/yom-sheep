# Known issues — Yet One More SheeP — v1.0.2 (Early Public Release)

These are the limits to know before you rely on 1.0.2. Full trust boundaries are in [SECURITY.md](../SECURITY.md). Report a new product issue on [GitHub Issues](https://github.com/yetonemore/yom-sheep/issues). Send suspected vulnerabilities privately, as [SECURITY.md](../SECURITY.md) describes. Do not post passwords, customer spreadsheets, or private site details in a public issue.

## Legacy `.xls` files are not supported

Accepted formats are CSV, TSV, TXT, XLSX, and ODS. Yet One More SheeP does not import legacy Excel `.xls` workbooks. Save the workbook as `.xlsx` or `.csv`, then import that copy.

## Gravity Forms is not yet fully live-tested

Contact Form 7 and the built-in **Native email form** were exercised on WordPress 7.2. A tampered browser payload was replaced with the stored catalog line before mail was sent. Version 1.0.2 repeats that check with two published catalogs at once. Gravity Forms is implemented and covered by unit tests, and it has not had that same live submission pass. Test Gravity Forms on a staging site before you rely on it. Check the payload field, the quote page, and the notification body.

## Hidden columns of Published rows reach the browser

Display settings (`Hidden`, `Search Only`, `Show in Output`) control rendering only. They are not access control. Every stored column on a Published dataset is sent to the visitor's browser. Remove confidential, wholesale, or personal columns before you import.

## Large XLSX and ODS workbooks are parsed before row and cell limits apply

PhpSpreadsheet loads workbook data in PHP memory before SheeP's 15,000-row and 500,000-cell caps can reject an oversized file. A very large workbook can hit the host `memory_limit` first. Keep workbooks well under that memory limit, or import the sheet as CSV or TSV. CSV and TSV use the native importer and do not load PhpSpreadsheet.

## Where to look next

- Trust boundaries, mail, and staged data: [SECURITY.md](../SECURITY.md)
- Install and first catalog: [QUICK-INSTALL.md](QUICK-INSTALL.md)
- Questions that already have answers: [FAQ.md](FAQ.md)
- A new issue: [GitHub Issues](https://github.com/yetonemore/yom-sheep/issues)
