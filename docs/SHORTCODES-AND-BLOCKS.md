# Shortcodes and blocks — Yet One More SheeP — v1.0.2 (Early Public Release)

[Overview](../README.md) · [Installation](QUICK-INSTALL.md) · [Quote integration](QUOTE-INTEGRATION.md)

## Shortcode reference

`[yet_one_more_sheep]` and **`[yom_sheep]`** call the same catalog renderer. These are the only supported shortcode attributes in this release:

| Attribute | Default | Accepted values and behavior |
| --- | --- | --- |
| `id` | Empty | A positive dataset ID selects that dataset; empty or `0` selects the default published catalog. The selected dataset must be Published. |
| `layout` | Empty | `grid` or `table`. Empty or an unrecognized value retains the dataset setting. Use lowercase. |
| `full_bleed` | Empty | `1`, `true`, `on` enable; `0`, `false`, `off` disable. Case and surrounding whitespace are normalized. Empty or an unrecognized value retains the dataset setting. |

```text
[yet_one_more_sheep]
[yom_sheep]
[yet_one_more_sheep id="123"]
[yom_sheep layout="grid" full_bleed="off"]
[yet_one_more_sheep id="123" layout="table" full_bleed="on"]
```

There are no `columns`, `search`, `sort`, `filters`, or `per_page` shortcode overrides. Set column and pagination options on the dataset instead. Do not expect unsupported attributes to change behavior.

Only Published datasets render to visitors. An administrator may see an unpublished-catalog notice instead of a catalog; this is not an unpublished-data preview. A page cache can still contain older published data, so purge it after staging, replacing, or removing a catalog.

The legacy tags `[nyu_sfs]`, `[nyu_sfs_grid]`, and `[nyu_sfs_table]` remain aliases for 1.0 compatibility. The `_grid` and `_table` tag suffixes **do not force a layout**; use `layout="grid"` or `layout="table"` explicitly.

## Gutenberg block

Insert **Yet One More SheeP Catalog** (block identifier `yom-sheep/catalog`, Widgets category). Its sidebar exposes:

| Control | Stored attribute | Values |
| --- | --- | --- |
| Dataset ID | `datasetId` | Integer; `0` uses the default published catalog. |
| Layout override | `layoutOverride` | Dataset setting (`""`), Table (`"table"`), Grid (`"grid"`). |
| Full bleed | `fullBleed` | Dataset setting (`""`), On (`"on"`), Off (`"off"`). This is a select control, not a boolean attribute. |

Example serialized block:

```html
<!-- wp:yom-sheep/catalog {"datasetId":123,"layoutOverride":"table","fullBleed":"off"} /-->
```

The block is dynamically rendered through the same PHP catalog renderer as the shortcode. Inspect the actual front-end page after saving; the editor uses server-side rendering and may show only a mount/notice rather than the full interactive catalog. Do not paste a block comment into a Shortcode block.

## Dataset display settings

Open **Yet One More SheeP → Datasets → Configure**:

- **Default Layout:** Card Grid (Visual) or Sortable Table (Data).
- **Items per page:** defaults to 50; server-side configuration is clamped to 5–200. Browser pagination does not reduce the full dataset transferred to the page.
- **Full bleed:** off by default. Optional shortcode/block overrides affect that instance, not the stored setting. Theme containers can still limit width.

The portable engine isolates each instance's search, filters, page, and cart. WordPress can publish more than one catalog at the same time. Give each embed its dataset ID. A bare shortcode and block ID `0` share the default published catalog. The standalone demo's two datasets are a static illustration of that isolation.

## Column configuration

Use the exact spreadsheet header as the column identity; changing the display label does not rename the underlying key. Save the configuration after editing.

| Control | Purpose |
| --- | --- |
| Label | Human-readable heading; stored labels are sanitized as text. |
| Type: Text | Text display and locale-aware text sorting. |
| Type: Number | Numeric sort keys, rather than lexical ordering such as `100` before `20`. Use consistent decimal values and verify localized number formats. |
| Type: URL/Image | Link data; combine with Image Source for images. URL schemes are restricted by the renderer. |
| Card Title / Primary | Primary item title. Choose one useful title column. |
| Card Detail / Table Col | Item detail and normal table column. |
| Image Source | Image URL for cards/table/image viewer. Prefer images served by your site. |
| Filter / Facet | Filter-oriented role; also enable Add to Sidebar Filters to expose it as a facet. |
| Search Only | Included in search; disable Show in Output if it must not appear as a table column. |
| Hidden | Excluded from normal role-based presentation, not from browser data. |
| Add to Sidebar Filters | Creates a selectable facet for that column. |
| Show in Output | Controls presentation, especially table columns; it is not a secrecy boundary. |
| Include in Quote | Copies that stored column into the server-rebuilt quote body. It is independent of display visibility. |

**Visibility caveats:** the grid chooses title/image/detail roles separately from table visibility; turning off Show in Output alone may not remove a grid detail. If there are no visible table columns, the engine falls back to the header list. Remove confidential columns from the file entirely instead of hiding them. A quote-enabled hidden column marked Include in Quote can also be emailed.

## Filtering, search, and sorting

- Select facet values in the sidebar; table header filter controls are available for configured filter columns.
- Multiple selected values within one facet are alternatives; selections across different facets narrow the result together. Search combines with those selections.
- Search is case-insensitive text matching over title, detail, facet, Search Only, and filter columns. It is not a fuzzy search service or a remote query.
- Use the search inside a facet to narrow a long list of options. Clear individual choices or use **Clear all filters**.
- In table layout, activate a column's sort button to toggle ascending/descending order; `aria-sort` reflects the state. Numeric columns sort numerically; ties retain original row order.
- Filtering and search reset pagination appropriately. An empty result displays an explanation; clearing the search/filters restores the catalog.
- Original row indexes, not the current sorted positions, identify quote selections. See the replacement-data caveat in [Quote integration](QUOTE-INTEGRATION.md#integrity-boundaries).

## RTL, keyboard, and accessibility

The WordPress renderer uses the `yet-one-more-sheep` text domain and the page's direction. For a standalone RTL host, set `dir="rtl"` on the document or an appropriate ancestor; CSS logical properties handle the layout. A host can supply translated engine strings in its `i18n` configuration. Do not assume a language pack is available before publication/translation.

The catalog provides labeled search/filter controls, native buttons and inputs, table captions/headings, sort-state attributes, polite result announcements, and keyboard-operable dialogs/drawers. Escape closes overlays; focus trapping and restoration support keyboard navigation. Styles respect reduced motion and narrow-screen layouts.

These are implementation features, not a WCAG certification. Before release, test keyboard-only use, visible focus, zoom, screen readers, RTL, contrast, reduced motion, image alternatives, and mobile filters with the actual theme and form plugins. Custom theme CSS can change these outcomes.
