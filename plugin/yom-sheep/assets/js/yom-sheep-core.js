/**
 * Yet One More SheeP — portable zero-dependency catalog engine (Slice S3).
 *
 * Runs directly in WordPress and plain HTML (ES2020, no build step, no jQuery).
 * CommonJS export is provided for Node unit tests; browser global is window.YomSheep.
 *
 * Hardening: no instance state on window, no sessionStorage in core, every DOM
 * query scoped to the mount container, null-prototype dicts for spreadsheet
 * headers, textContent-only rendering, scheme-allowlisted URLs.
 */
(function (root, factory) {
	'use strict';
	var api = factory();
	if (typeof module !== 'undefined' && module.exports) {
		module.exports = api;
	}
	if (root) {
		root.YomSheep = api;
	}
})(typeof globalThis !== 'undefined' ? globalThis : typeof self !== 'undefined' ? self : this, function () {
	'use strict';

	var VERSION = '1.0.0';
	var instanceSeq = 0;
	var mountedHandles = typeof WeakMap !== 'undefined' ? new WeakMap() : null;
	var scrollLocks = 0;
	var savedBodyOverflow = '';

	/* ------------------------------------------------------------------ *
	 * Pure helpers (DOM-free, unit-testable)
	 * ------------------------------------------------------------------ */

	function emptyDict() {
		return Object.create(null);
	}

	function hasOwn(obj, key) {
		return obj != null && Object.prototype.hasOwnProperty.call(obj, key);
	}

	/** Own-property cell read; inherited Object members are never values. */
	function cell(row, header) {
		if (row == null || header == null) return undefined;
		return hasOwn(row, header) ? row[header] : undefined;
	}

	/** Scalar-only string coercion (mirrors Quote_Rebuilder::one_line input guard). */
	function toText(value) {
		if (value == null) return '';
		var t = typeof value;
		if (t === 'string') return value;
		if (t === 'number' || t === 'boolean' || t === 'bigint') return String(value);
		return '';
	}

	/** Collapse newlines/tabs to single spaces and trim (PHP one_line parity). */
	function oneLine(value) {
		return toText(value).replace(/[\r\n\t]+/g, ' ').trim();
	}

	/** Spreadsheet flags arrive as '1' | 1 | true | 'true'. */
	function flag(value) {
		return value === '1' || value === 1 || value === true || value === 'true';
	}

	function clampInt(value, min, max, fallback) {
		var n = typeof value === 'number' ? value : parseInt(String(value), 10);
		if (!isFinite(n)) n = fallback;
		n = Math.round(n);
		if (n < min) n = min;
		if (n > max) n = max;
		return n;
	}

	/**
	 * Allow only http(s) absolute URLs or same-origin relative paths.
	 * Rejects javascript:, data:, vbscript:, protocol-relative // and /\ hosts,
	 * and C0-control-smuggled schemes. Uses the platform URL parser.
	 */
	function safeUrl(url) {
		if (url == null) return '';
		var s = String(url).replace(/[\u0000-\u001f\u007f]+/g, '').trim();
		if (!s) return '';
		if (/^[/\\]{2}/.test(s)) return '';
		if (/^[a-zA-Z][a-zA-Z0-9+.-]*:/.test(s)) {
			try {
				var u = new URL(s);
				return u.protocol === 'http:' || u.protocol === 'https:' ? u.href : '';
			} catch (e) {
				return '';
			}
		}
		return s;
	}

	function uniqueId(prefix) {
		instanceSeq += 1;
		return prefix + '-' + instanceSeq;
	}

	var collator = typeof Intl !== 'undefined' && Intl.Collator
		? new Intl.Collator(undefined, { sensitivity: 'base', numeric: false })
		: null;

	function localeCompare(a, b) {
		return collator ? collator.compare(a, b) : (a < b ? -1 : a > b ? 1 : 0);
	}

	function numericKey(value) {
		var s = oneLine(value).replace(/[\s\u00a0\u202f]+/g, '');
		if (s === '') return null;
		var n = Number(s);
		return isFinite(n) ? n : null;
	}

	/* ------------------------------------------------------------------ *
	 * i18n defaults
	 * ------------------------------------------------------------------ */

	var DEFAULT_I18N = {
		catalog_title: 'Catalog',
		search_label: 'Search catalog',
		search_placeholder: 'Search items…',
		filters: 'Filters',
		filters_title: 'Filter by',
		filters_open: 'Show filters',
		filters_close: 'Close filters',
		filter_column: 'Filter {column}',
		clear_filters: 'Clear all filters',
		results: 'Results',
		count_zero: 'No items match your search.',
		count_range: 'Showing {from}–{to} of {total} items',
		count_one: 'Showing 1 of 1 item',
		pagination: 'Pagination',
		page_prev: 'Previous page',
		page_next: 'Next page',
		page_n: 'Page {n}',
		per_page: 'Items per page',
		layout_label: 'Layout',
		layout_grid: 'Card grid',
		layout_table: 'Sortable table',
		sort_asc: 'Sort ascending',
		sort_desc: 'Sort descending',
		sort_by: 'Sort by {column}',
		add_quote: 'Add to quote',
		in_quote: 'In quote',
		remove_quote: 'Remove from quote',
		row_quote: 'Add {title} to quote',
		quote_bar: 'Quote selection',
		quote_count: '{n} items in quote',
		quote_view: 'View quote',
		quote_title: 'Your quote',
		quote_empty: 'Your quote is empty. Add items from the catalog.',
		quote_total: 'Total Items: {n}',
		quote_units: 'Total units: {n}',
		quantity: 'Quantity',
		qty_dec: 'Decrease quantity',
		qty_inc: 'Increase quantity',
		qty_for: 'Quantity for {title}',
		request_quote: 'Request Quote',
		print_quote: 'Print Quote',
		clear_quote: 'Clear quote',
		quote_cleared: 'Quote cleared.',
		quote_added: 'Added to quote.',
		quote_removed: 'Removed from quote.',
		quote_max: 'You can request up to {n} items.',
		quote_emitted: 'Quote request prepared ({n} items).',
		quote_empty_warn: 'Add at least one item first.',
		close: 'Close',
		image_view: 'View image of {title}',
		image_alt: 'Product image: {title}',
		image_fallback: 'Product image',
		item_n: 'Item {n}',
		no_results_title: 'Nothing found',
		no_results_hint: 'Try a different search term or clear some filters.',
		table_caption: 'Catalog data table',
		quote_drawer: 'Quote drawer',
		quoteBodyHeader: '--- Quote Request ---',
		quoteTotalItems: 'Total Items: {count}',
		quoteItemHeading: 'Item {index}:',
		quoteItemQuantity: 'Quantity: {qty}',
		quoteVisitorNote: 'Visitor note: {note}',
		quoteRefusal: 'No catalog lines could be rebuilt. Client-supplied prices and text were not mailed.',
		printDatasetPrefix: 'Dataset {id}'
	};

	function makeI18n(overrides) {
		var dict = emptyDict();
		Object.keys(DEFAULT_I18N).forEach(function (k) { dict[k] = DEFAULT_I18N[k]; });
		if (overrides && typeof overrides === 'object') {
			Object.keys(overrides).forEach(function (k) {
				if (typeof overrides[k] === 'string') dict[k] = overrides[k];
			});
		}
		return dict;
	}

	function t(i18n, key, vars) {
		var s = hasOwn(i18n, key) ? i18n[key] : key;
		if (vars) {
			Object.keys(vars).forEach(function (k) {
				s = s.split('{' + k + '}').join(String(vars[k]));
			});
		}
		return s;
	}

	/* ------------------------------------------------------------------ *
	 * Config normalization (schemaVersion 1)
	 * ------------------------------------------------------------------ */

	var TYPES = ['text', 'number', 'image', 'url', 'email'];
	var ROLES = ['title', 'image', 'detail', 'facet', 'search', 'meta', ''];

	function detectType(header, rows) {
		var lower = String(header).toLowerCase();
		if (/(image|img|photo|picture|thumbnail)/.test(lower)) return 'image';
		if (/(url|link|website)/.test(lower)) return 'url';
		if (/(email|e-mail)/.test(lower)) return 'email';
		var numeric = 0, seen = 0;
		for (var i = 0; i < rows.length && i < 25; i++) {
			var v = oneLine(cell(rows[i], header));
			if (v === '') continue;
			seen++;
			if (numericKey(v) !== null) numeric++;
		}
		if (seen > 0 && numeric === seen) return 'number';
		return 'text';
	}

	function normalizeConfig(raw) {
		if (!raw || typeof raw !== 'object') {
			throw new Error('YomSheep: config object required.');
		}
		if (hasOwn(raw, 'schemaVersion') && Number(raw.schemaVersion) !== 1) {
			throw new Error('YomSheep: unsupported schemaVersion (expected 1).');
		}

		var headers = [];
		if (Array.isArray(raw.headers)) {
			raw.headers.forEach(function (h) {
				var key = toText(h);
				if (key !== '' && headers.indexOf(key) === -1) headers.push(key);
			});
		}

		var rawRows = Array.isArray(raw.rows) ? raw.rows : [];
		var rows = rawRows.map(function (r) {
			var dict = emptyDict();
			if (Array.isArray(r)) {
				headers.forEach(function (h, i) { dict[h] = r[i] == null ? '' : r[i]; });
			} else if (r && typeof r === 'object') {
				headers.forEach(function (h) {
					if (hasOwn(r, h)) dict[h] = r[h];
				});
			}
			return dict;
		});

		if (headers.length === 0) {
			var derived = emptyDict();
			if (raw.map && typeof raw.map === 'object') {
				Object.keys(raw.map).forEach(function (k) { derived[k] = true; });
			}
			rows.forEach(function (r) { Object.keys(r).forEach(function (k) { derived[k] = true; }); });
			headers = Object.keys(derived);
		}

		var rawMap = raw.map && typeof raw.map === 'object' ? raw.map : emptyDict();
		var map = emptyDict();
		var hasTitle = false, hasImage = false;
		headers.forEach(function (h) {
			var entry = hasOwn(rawMap, h) && rawMap[h] && typeof rawMap[h] === 'object' ? rawMap[h] : emptyDict();
			var type = TYPES.indexOf(entry.type) !== -1 ? entry.type : detectType(h, rows);
			var role = ROLES.indexOf(entry.role) !== -1 ? entry.role : '';
			var cfg = emptyDict();
			cfg.label = oneLine(entry.label) !== '' ? oneLine(entry.label) : h;
			cfg.type = type;
			cfg.role = role;
			cfg.is_filter = flag(entry.is_filter) || role === 'facet';
			cfg.visible = hasOwn(entry, 'visible') ? flag(entry.visible) : true;
			cfg.include_in_quote = flag(entry.include_in_quote);
			map[h] = cfg;
			if (role === 'title') hasTitle = true;
			if (role === 'image' || type === 'image') hasImage = true;
		});
		if (!hasTitle) {
			for (var i = 0; i < headers.length; i++) {
				if (map[headers[i]].type === 'text') { map[headers[i]].role = 'title'; break; }
			}
		}
		if (!hasImage) {
			for (var j = 0; j < headers.length; j++) {
				if (map[headers[j]].type === 'image') { map[headers[j]].role = 'image'; break; }
			}
		}

		var rawSettings = raw.settings && typeof raw.settings === 'object' ? raw.settings : emptyDict();
		var settings = {
			layout: rawSettings.layout === 'table' ? 'table' : 'grid',
			per_page: clampInt(rawSettings.per_page, 1, 500, 24),
			full_bleed: flag(rawSettings.full_bleed)
		};

		var rawQuote = raw.quote && typeof raw.quote === 'object' ? raw.quote : emptyDict();
		var provider = ['native', 'cf7', 'gf'].indexOf(rawQuote.provider) !== -1 ? rawQuote.provider : 'native';
		var quote = {
			enable: flag(rawQuote.enable),
			provider: provider,
			max_items: clampInt(rawQuote.max_items, 1, 100, 50),
			endpoint_url: toText(rawQuote.endpoint_url),
			ajax_action: toText(rawQuote.ajax_action) || 'yom_sheep_quote',
			nonce: toText(rawQuote.nonce),
			quote_page_url: toText(rawQuote.quote_page_url)
		};

		return {
			schemaVersion: 1,
			datasetId: clampInt(raw.datasetId, 0, Number.MAX_SAFE_INTEGER, 0),
			headers: headers,
			rows: rows,
			map: map,
			settings: settings,
			quote: quote,
			i18n: makeI18n(raw.i18n)
		};
	}

	/* ------------------------------------------------------------------ *
	 * Quote payload builder — BL-014 / Quote_Rebuilder::mail_text parity
	 * ------------------------------------------------------------------ */

	function buildQuotePayload(config, lines, note) {
		var i18n = config.i18n || DEFAULT_I18N;
		var maxItems = clampInt(config.quote.max_items, 1, 100, 50);
		var built = [];
		var seen = emptyDict();
		var scan = 0;
		var list = Array.isArray(lines) ? lines : [];

		for (var i = 0; i < list.length; i++) {
			if (scan >= 200 || built.length >= maxItems) break;
			scan++;
			var line = list[i];
			if (!line || typeof line !== 'object') continue;
			var row = typeof line.row === 'number' ? line.row : parseInt(String(line.row), 10);
			if (!isFinite(row) || row < 0 || row !== Math.round(row)) continue;
			if (hasOwn(seen, row)) continue;
			if (row >= config.rows.length) continue;
			var qty;
			if (!hasOwn(line, 'qty') || line.qty === '' || line.qty == null) {
				qty = 1;
			} else {
				qty = typeof line.qty === 'number' ? line.qty : parseInt(String(line.qty), 10);
				if (!isFinite(qty) || qty < 1 || qty !== Math.round(qty)) continue;
				if (qty > 9999) qty = 9999;
			}
			seen[row] = true;

			var fields = [];
			config.headers.forEach(function (header) {
				var cfg = config.map[header];
				if (!cfg || !cfg.include_in_quote) return;
				var value = oneLine(cell(config.rows[row], header));
				if (value === '') return;
				fields.push({ header: header, label: cfg.label !== '' ? cfg.label : header, value: value });
			});
			built.push({ row: row, qty: qty, fields: fields });
		}

		var blocks = built.map(function (item, idx) {
			var block = t(i18n, 'quoteItemHeading', { index: idx + 1 }) + '\n';
			item.fields.forEach(function (f) {
				block += '- ' + f.label + ': ' + f.value + '\n';
			});
			block += '- ' + t(i18n, 'quoteItemQuantity', { qty: item.qty }) + '\n';
			return block;
		});

		var header = t(i18n, 'quoteBodyHeader');
		var summaryText;
		if (built.length === 0) {
			summaryText = header + '\n' + t(i18n, 'quoteRefusal') + '\n';
		} else {
			summaryText = header + '\n' + t(i18n, 'quoteTotalItems', { count: built.length }) + '\n\n' + blocks.join('\n');
			var noteText = oneLine(note);
			if (noteText !== '') summaryText += '\n' + t(i18n, 'quoteVisitorNote', { note: noteText }) + '\n';
		}

		return {
			v: 1,
			dataset_id: config.datasetId,
			lines: built.map(function (b) { return { row: b.row, qty: b.qty }; }),
			items: built,
			summaryText: summaryText
		};
	}

	/* ------------------------------------------------------------------ *
	 * DOM-free engine: index, query, facets, pagination, cart
	 * ------------------------------------------------------------------ */

	function createEngine(rawConfig) {
		var config = normalizeConfig(rawConfig);
		var headers = config.headers;
		var map = config.map;
		var rows = config.rows;

		var titleCol = null, imageCol = null;
		var detailCols = [], facetCols = [], searchCols = [], tableCols = [];
		headers.forEach(function (h) {
			var cfg = map[h];
			if (cfg.role === 'title' && !titleCol) titleCol = h;
			if ((cfg.role === 'image' || cfg.type === 'image') && !imageCol) imageCol = h;
			if (cfg.role === 'detail') detailCols.push(h);
			if (cfg.is_filter) facetCols.push(h);
			if (['title', 'detail', 'facet', 'search'].indexOf(cfg.role) !== -1 || cfg.is_filter) searchCols.push(h);
			if (cfg.visible) tableCols.push(h);
		});
		if (tableCols.length === 0) tableCols = headers.slice();
		if (searchCols.length === 0) {
			searchCols = headers.filter(function (h) { return map[h].type !== 'image' && map[h].type !== 'url'; });
		}

		// Precomputed per-row search haystacks and typed sort keys (once).
		var index = rows.map(function (row) {
			var parts = [];
			searchCols.forEach(function (h) {
				var v = oneLine(cell(row, h));
				if (v !== '') parts.push(v.toLowerCase());
			});
			var sortKeys = emptyDict();
			headers.forEach(function (h) {
				sortKeys[h] = map[h].type === 'number' ? numericKey(cell(row, h)) : oneLine(cell(row, h)).toLowerCase();
			});
			return { haystack: parts.join(' \u0001 '), sortKeys: sortKeys };
		});

		// Precomputed facet value lists (stable order) + total counts.
		var facetValues = emptyDict();
		facetCols.forEach(function (h) {
			var counts = emptyDict();
			rows.forEach(function (row) {
				var v = oneLine(cell(row, h));
				if (v === '') return;
				counts[v] = (counts[v] || 0) + 1;
			});
			var values = Object.keys(counts);
			if (map[h].type === 'number') {
				values.sort(function (a, b) { return (numericKey(a) || 0) - (numericKey(b) || 0); });
			} else {
				values.sort(localeCompare);
			}
			facetValues[h] = values;
		});

		var state = {
			search: '',
			filters: emptyDict(),
			sortKey: null,
			sortDir: 'asc',
			page: 1,
			perPage: config.settings.per_page,
			layout: config.settings.layout
		};

		var matched = [];
		var facets = emptyDict();
		var cart = new Map(); // row -> qty, insertion ordered, per-instance
		var stats = { queries: 0, facetRuns: 0, pageSlices: 0 };

		function rowPassesFilters(i, filters) {
			for (var k = 0; k < facetCols.length; k++) {
				var h = facetCols[k];
				var sel = filters[h];
				if (!sel || sel.length === 0) continue;
				var v = oneLine(cell(rows[i], h));
				if (sel.indexOf(v) === -1) return false;
			}
			return true;
		}

		function rowPassesSearch(i, tokens) {
			if (tokens.length === 0) return true;
			var hay = index[i].haystack;
			for (var k = 0; k < tokens.length; k++) {
				if (hay.indexOf(tokens[k]) === -1) return false;
			}
			return true;
		}

		function computeFacets() {
			var tokens = state.search === '' ? [] : state.search.toLowerCase().split(/\s+/).filter(Boolean);
			facetCols.forEach(function (h) {
				var others = emptyDict();
				Object.keys(state.filters).forEach(function (k) {
					if (k !== h) others[k] = state.filters[k];
				});
				var counts = emptyDict();
				for (var i = 0; i < rows.length; i++) {
					if (!rowPassesSearch(i, tokens)) continue;
					if (!rowPassesFilters(i, others)) continue;
					var v = oneLine(cell(rows[i], h));
					if (v === '') continue;
					counts[v] = (counts[v] || 0) + 1;
				}
				var selected = state.filters[h] || [];
				facets[h] = facetValues[h].map(function (value) {
					return {
						value: value,
						count: counts[value] || 0,
						active: selected.indexOf(value) !== -1
					};
				});
			});
			stats.facetRuns++;
		}

		function sortMatched() {
			var key = state.sortKey;
			if (!key || !hasOwn(map, key)) return;
			var dir = state.sortDir === 'desc' ? -1 : 1;
			var numeric = map[key].type === 'number';
			matched.sort(function (a, b) {
				var ka = index[a].sortKeys[key];
				var kb = index[b].sortKeys[key];
				if (numeric) {
					if (ka === null && kb === null) return a - b;
					if (ka === null) return 1;
					if (kb === null) return -1;
					return ka === kb ? a - b : (ka < kb ? -dir : dir);
				}
				if (ka === kb) return a - b;
				return dir * localeCompare(ka, kb);
			});
		}

		function applyQuery(opts) {
			var recount = !opts || opts.facets !== false;
			var tokens = state.search === '' ? [] : state.search.toLowerCase().split(/\s+/).filter(Boolean);
			matched = [];
			for (var i = 0; i < rows.length; i++) {
				if (rowPassesSearch(i, tokens) && rowPassesFilters(i, state.filters)) matched.push(i);
			}
			sortMatched();
			var pages = Math.max(1, Math.ceil(matched.length / state.perPage));
			if (state.page > pages) state.page = pages;
			if (state.page < 1) state.page = 1;
			if (recount) computeFacets();
			stats.queries++;
		}

		function getPage() {
			stats.pageSlices++;
			var pages = Math.max(1, Math.ceil(matched.length / state.perPage));
			var page = Math.min(Math.max(1, state.page), pages);
			var start = (page - 1) * state.perPage;
			var end = Math.min(start + state.perPage, matched.length);
			return {
				indices: matched.slice(start, end),
				page: page,
				pages: pages,
				total: matched.length,
				from: matched.length === 0 ? 0 : start + 1,
				to: end
			};
		}

		function setSearch(q) {
			state.search = String(q == null ? '' : q).trim();
			state.page = 1;
			applyQuery();
		}

		function setFilter(header, values) {
			if (!hasOwn(map, header)) return;
			var list = Array.isArray(values) ? values : values == null || values === '' ? [] : [values];
			list = list.map(function (v) { return oneLine(v); }).filter(function (v) { return v !== ''; });
			if (list.length === 0) {
				delete state.filters[header];
			} else {
				state.filters[header] = list;
			}
			state.page = 1;
			applyQuery();
		}

		function toggleFilterValue(header, value) {
			if (!hasOwn(map, header)) return;
			var v = oneLine(value);
			var current = state.filters[header] ? state.filters[header].slice() : [];
			var at = current.indexOf(v);
			if (at === -1) current.push(v); else current.splice(at, 1);
			setFilter(header, current);
		}

		function clearFilters() {
			state.filters = emptyDict();
			state.search = '';
			state.page = 1;
			applyQuery();
		}

		function setSort(key, dir) {
			if (!hasOwn(map, key)) return;
			if (state.sortKey === key && dir == null) {
				state.sortDir = state.sortDir === 'asc' ? 'desc' : 'asc';
			} else {
				state.sortKey = key;
				state.sortDir = dir === 'desc' ? 'desc' : 'asc';
			}
			applyQuery({ facets: false });
		}

		function setPage(p) {
			var pages = Math.max(1, Math.ceil(matched.length / state.perPage));
			state.page = clampInt(p, 1, pages, 1);
		}

		function setPerPage(n) {
			state.perPage = clampInt(n, 1, 500, config.settings.per_page);
			state.page = 1;
			applyQuery({ facets: false });
		}

		function setLayout(layout) {
			state.layout = layout === 'table' ? 'table' : 'grid';
		}

		function cartAdd(row) {
			if (row < 0 || row >= rows.length) return 'invalid';
			if (cart.has(row)) return 'exists';
			if (cart.size >= config.quote.max_items) return 'max';
			cart.set(row, 1);
			return 'added';
		}

		function cartRemove(row) {
			return cart.delete(row) ? 'removed' : 'missing';
		}

		function cartSetQty(row, qty) {
			if (!cart.has(row)) return 'missing';
			cart.set(row, clampInt(qty, 1, 9999, 1));
			return 'ok';
		}

		function cartClear() {
			cart.clear();
		}

		function cartLines() {
			var out = [];
			cart.forEach(function (qty, row) { out.push({ row: row, qty: qty }); });
			return out;
		}

		function quotePayload() {
			return buildQuotePayload(config, cartLines());
		}

		function getState() {
			var filters = emptyDict();
			Object.keys(state.filters).forEach(function (k) { filters[k] = state.filters[k].slice(); });
			var pages = Math.max(1, Math.ceil(matched.length / state.perPage));
			return {
				search: state.search,
				filters: filters,
				sort: { key: state.sortKey, dir: state.sortDir },
				page: state.page,
				perPage: state.perPage,
				pages: pages,
				total: matched.length,
				layout: state.layout,
				cart: cartLines(),
				quoteEnabled: config.quote.enable
			};
		}

		applyQuery();

		return {
			config: config,
			stats: stats,
			roles: { title: titleCol, image: imageCol, details: detailCols, facets: facetCols, search: searchCols, table: tableCols },
			facets: facets,
			state: state,
			applyQuery: applyQuery,
			getPage: getPage,
			setSearch: setSearch,
			setFilter: setFilter,
			toggleFilterValue: toggleFilterValue,
			clearFilters: clearFilters,
			setSort: setSort,
			setPage: setPage,
			setPerPage: setPerPage,
			setLayout: setLayout,
			cartAdd: cartAdd,
			cartRemove: cartRemove,
			cartSetQty: cartSetQty,
			cartClear: cartClear,
			cartLines: cartLines,
			cartHas: function (row) { return cart.has(row); },
			cartSize: function () { return cart.size; },
			quotePayload: quotePayload,
			getState: getState,
			rowTitle: function (row) {
				var v = titleCol ? oneLine(cell(rows[row], titleCol)) : '';
				return v !== '' ? v : t(config.i18n, 'item_n', { n: row + 1 });
			}
		};
	}

	/* ------------------------------------------------------------------ *
	 * DOM layer
	 * ------------------------------------------------------------------ */

	/**
	 * DOM-API element builder. Untrusted data goes through textContent only;
	 * innerHTML is never used anywhere in this file.
	 */
	function el(tag, props, children) {
		var node = document.createElement(tag);
		if (props) {
			Object.keys(props).forEach(function (key) {
				var val = props[key];
				if (val == null || val === false) return;
				if (key === 'className') node.className = String(val);
				else if (key === 'text') node.textContent = String(val);
				else if (key === 'htmlFor') node.htmlFor = String(val);
				else if (key === 'checked' || key === 'disabled' || key === 'selected') node[key] = !!val;
				else if (key === 'dataset' && typeof val === 'object') {
					Object.keys(val).forEach(function (dk) {
						if (val[dk] != null) node.dataset[dk] = String(val[dk]);
					});
				} else if (key === 'style' && typeof val === 'object') Object.assign(node.style, val);
				else if (key.slice(0, 2) === 'on' && typeof val === 'function') node.addEventListener(key.slice(2).toLowerCase(), val);
				else node.setAttribute(key, val === true ? '' : String(val));
			});
		}
		if (children != null) {
			var flat = [];
			(function flatten(list) {
				(Array.isArray(list) ? list : [list]).forEach(function (child) {
					if (Array.isArray(child)) flatten(child);
					else flat.push(child);
				});
			})(children);
			flat.forEach(function (child) {
				if (child == null || child === false) return;
				node.appendChild(typeof child === 'string' || typeof child === 'number' ? document.createTextNode(String(child)) : child);
			});
		}
		return node;
	}

	function focusables(panel) {
		var nodes = panel.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), summary, [tabindex]:not([tabindex="-1"])');
		var out = [];
		for (var i = 0; i < nodes.length; i++) {
			if (nodes[i].offsetParent !== null || nodes[i] === document.activeElement) out.push(nodes[i]);
		}
		return out;
	}

	function lockBodyScroll() {
		if (scrollLocks === 0) {
			savedBodyOverflow = document.body.style.overflow;
			document.body.style.overflow = 'hidden';
		}
		scrollLocks++;
	}

	function unlockBodyScroll() {
		if (scrollLocks === 0) return;
		scrollLocks--;
		if (scrollLocks === 0) document.body.style.overflow = savedBodyOverflow;
	}

	function mount(containerEl, rawConfig) {
		if (typeof document === 'undefined') {
			throw new Error('YomSheep.mount requires a DOM (use createEngine in Node).');
		}
		if (!containerEl || containerEl.nodeType !== 1) {
			throw new Error('YomSheep.mount requires a container element.');
		}
		if (mountedHandles && mountedHandles.has(containerEl)) {
			return mountedHandles.get(containerEl);
		}

		var engine = createEngine(rawConfig);
		var config = engine.config;
		var i18n = config.i18n;
		var iid = uniqueId('ys');
		var ac = new AbortController();
		var signal = ac.signal;
		var timers = [];
		var dialogStack = [];
		var filtersOpen = false;
		var openFacets = emptyDict();
		var openHeaderFilters = emptyDict();
		var printRoot = null;
		var destroyed = false;

		engine.roles.facets.forEach(function (h, idx) { if (idx < 3) openFacets[h] = true; });

		containerEl.classList.add('yom-sheep');
		containerEl.classList.add(config.settings.layout === 'table' ? 'yom-sheep--table' : 'yom-sheep--grid');
		if (config.settings.full_bleed) containerEl.classList.add('yom-sheep--full-bleed');
		containerEl.setAttribute('data-ys-instance', iid);
		containerEl.setAttribute('role', 'region');
		containerEl.setAttribute('aria-label', t(i18n, 'catalog_title'));
		containerEl.replaceChildren();

		function later(fn, ms) {
			var id = setTimeout(function () {
				var at = timers.indexOf(id);
				if (at !== -1) timers.splice(at, 1);
				fn();
			}, ms);
			timers.push(id);
			return id;
		}

		function listen(node, type, fn, opts) {
			var o = opts || {};
			o.signal = signal;
			node.addEventListener(type, fn, o);
		}

		/* ----- skeleton ----- */

		var title = el('h2', { className: 'ys-title', text: t(i18n, 'catalog_title') });

		var searchId = iid + '-search';
		var searchInput = el('input', {
			className: 'ys-search', id: searchId, type: 'search',
			placeholder: t(i18n, 'search_placeholder'), autocomplete: 'off'
		});
		var searchWrap = el('div', { className: 'ys-search-wrap' }, [
			el('label', { className: 'ys-sr-only', htmlFor: searchId, text: t(i18n, 'search_label') }),
			searchInput
		]);

		var gridBtn = el('button', { type: 'button', className: 'ys-layout-btn', 'data-action': 'layout', 'data-layout': 'grid', 'aria-pressed': String(config.settings.layout === 'grid'), title: t(i18n, 'layout_grid') }, [
			el('span', { 'aria-hidden': 'true', className: 'ys-ico', text: '▦' }),
			el('span', { className: 'ys-sr-only', text: t(i18n, 'layout_grid') })
		]);
		var tableBtn = el('button', { type: 'button', className: 'ys-layout-btn', 'data-action': 'layout', 'data-layout': 'table', 'aria-pressed': String(config.settings.layout === 'table'), title: t(i18n, 'layout_table') }, [
			el('span', { 'aria-hidden': 'true', className: 'ys-ico', text: '☰' }),
			el('span', { className: 'ys-sr-only', text: t(i18n, 'layout_table') })
		]);
		var layoutGroup = el('div', { className: 'ys-layout-group', role: 'group', 'aria-label': t(i18n, 'layout_label') }, [gridBtn, tableBtn]);

		var perPageId = iid + '-perpage';
		var perPageSelect = el('select', { className: 'ys-perpage', id: perPageId, 'data-role': 'per-page' });
		[12, 24, 48, 96].forEach(function (n) {
			perPageSelect.appendChild(el('option', { value: String(n), text: String(n), selected: n === engine.state.perPage }));
		});
		if ([12, 24, 48, 96].indexOf(engine.state.perPage) === -1) {
			perPageSelect.appendChild(el('option', { value: String(engine.state.perPage), text: String(engine.state.perPage), selected: true }));
		}
		var perPageWrap = el('div', { className: 'ys-perpage-wrap' }, [
			el('label', { className: 'ys-sr-only', htmlFor: perPageId, text: t(i18n, 'per_page') }),
			perPageSelect
		]);

		var filtersId = iid + '-filters';
		var filtersToggle = el('button', {
			type: 'button', className: 'ys-filters-toggle', 'data-action': 'open-filters',
			'aria-expanded': 'false', 'aria-controls': filtersId, text: t(i18n, 'filters_open')
		});

		var toolbar = el('div', { className: 'ys-toolbar' }, [
			searchWrap,
			el('div', { className: 'ys-toolbar-actions' }, [layoutGroup, perPageWrap, filtersToggle])
		]);

		var facetList = el('div', { className: 'ys-facet-list ys-scroll' });
		var clearFiltersBtn = el('button', { type: 'button', className: 'ys-clear-filters', 'data-action': 'clear-filters', text: t(i18n, 'clear_filters') });
		var filtersCloseBtn = el('button', { type: 'button', className: 'ys-filters-close', 'data-action': 'close-filters', 'aria-label': t(i18n, 'filters_close'), text: '×' });
		var aside = el('aside', { className: 'ys-filters', id: filtersId, 'aria-label': t(i18n, 'filters') }, [
			el('div', { className: 'ys-filters-head' }, [
				el('h3', { className: 'ys-filters-heading', text: t(i18n, 'filters_title') }),
				filtersCloseBtn
			]),
			facetList,
			clearFiltersBtn
		]);
		var backdrop = el('div', { className: 'ys-backdrop', 'data-action': 'close-filters', hidden: true });

		var countLive = el('p', { className: 'ys-count', 'aria-live': 'polite' });
		var resultsBody = el('div', { className: 'ys-results-body' });
		var pagination = el('nav', { className: 'ys-pagination', 'aria-label': t(i18n, 'pagination') });
		var results = el('section', { className: 'ys-results', 'aria-label': t(i18n, 'results') }, [
			el('h3', { className: 'ys-sr-only', text: t(i18n, 'results') }),
			countLive, resultsBody, pagination
		]);

		var body = el('div', { className: 'ys-body' }, [aside, backdrop, results]);
		/* .ys-main carries container-type; dialogs stay outside it so fixed
		   positioning is not trapped by layout containment. */
		var main = el('div', { className: 'ys-main' }, [toolbar, body]);

		/* ----- quote bar / drawer / lightbox / toast ----- */

		var barCount = el('span', { className: 'ys-bar-count', role: 'status', text: t(i18n, 'quote_count', { n: 0 }) });
		var bar = el('div', { className: 'ys-bar', role: 'region', 'aria-label': t(i18n, 'quote_bar'), hidden: !config.quote.enable }, [
			barCount,
			el('div', { className: 'ys-bar-actions' }, [
				el('button', { type: 'button', className: 'ys-btn ys-btn--ghost', 'data-action': 'clear-quote', text: t(i18n, 'clear_quote') }),
				el('button', { type: 'button', className: 'ys-btn ys-btn--primary', 'data-action': 'open-quote', text: t(i18n, 'quote_view') })
			])
		]);

		var drawerTitleId = iid + '-drawer-title';
		var drawerLines = el('ul', { className: 'ys-quote-lines ys-scroll' });
		var drawerTotal = el('p', { className: 'ys-quote-total', role: 'status' });
		var drawerPanel = el('div', { className: 'ys-drawer-panel', role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': drawerTitleId }, [
			el('div', { className: 'ys-drawer-head' }, [
				el('h2', { className: 'ys-drawer-title', id: drawerTitleId, text: t(i18n, 'quote_title') }),
				el('button', { type: 'button', className: 'ys-icon-btn', 'data-action': 'close-quote', 'aria-label': t(i18n, 'close'), text: '×' })
			]),
			drawerLines,
			el('div', { className: 'ys-drawer-foot' }, [
				drawerTotal,
				el('div', { className: 'ys-drawer-actions' }, [
					el('button', { type: 'button', className: 'ys-btn ys-btn--ghost', 'data-action': 'print-quote', text: t(i18n, 'print_quote') }),
					el('button', { type: 'button', className: 'ys-btn ys-btn--primary', 'data-action': 'request-quote', text: t(i18n, 'request_quote') })
				])
			])
		]);
		var drawerBackdrop = el('div', { className: 'ys-backdrop ys-backdrop--drawer', 'data-action': 'close-quote' });
		var drawer = el('div', { className: 'ys-drawer', hidden: true, 'aria-label': t(i18n, 'quote_drawer') }, [drawerBackdrop, drawerPanel]);

		var lightboxTitleId = iid + '-lightbox-title';
		var lightboxImg = el('img', { className: 'ys-lightbox-img', alt: '' });
		var lightboxCaption = el('figcaption', { className: 'ys-lightbox-caption', id: lightboxTitleId });
		var lightboxPanel = el('div', { className: 'ys-lightbox-panel', role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': lightboxTitleId }, [
			el('button', { type: 'button', className: 'ys-icon-btn ys-lightbox-close', 'data-action': 'close-lightbox', 'aria-label': t(i18n, 'close'), text: '×' }),
			el('figure', { className: 'ys-lightbox-figure' }, [lightboxImg, lightboxCaption])
		]);
		var lightbox = el('div', { className: 'ys-lightbox', hidden: true }, [
			el('div', { className: 'ys-backdrop ys-backdrop--lightbox', 'data-action': 'close-lightbox' }),
			lightboxPanel
		]);

		var toast = el('div', { className: 'ys-toast', 'aria-live': 'polite', role: 'status' });

		containerEl.append(title, main, bar, drawer, lightbox, toast);

		/* ----- dialogs & focus management ----- */

		function openDialog(wrapper, panel, onClose) {
			var restore = document.activeElement;
			wrapper.hidden = false;
			dialogStack.push({ wrapper: wrapper, panel: panel, restore: restore, onClose: onClose });
			lockBodyScroll();
			var f = focusables(panel);
			(f[0] || panel).focus();
		}

		function closeDialog(entry) {
			var at = dialogStack.indexOf(entry);
			if (at === -1) return;
			dialogStack.splice(at, 1);
			entry.wrapper.hidden = true;
			unlockBodyScroll();
			if (entry.onClose) entry.onClose();
			if (entry.restore && typeof entry.restore.focus === 'function' && document.contains(entry.restore)) {
				entry.restore.focus();
			}
		}

		function topDialog() {
			return dialogStack.length ? dialogStack[dialogStack.length - 1] : null;
		}

		function openFilters() {
			if (filtersOpen) return;
			filtersOpen = true;
			/* Reparent outside .ys-main so layout containment from
			   container-type cannot trap the fixed off-canvas drawer. */
			containerEl.append(backdrop, aside);
			aside.classList.add('ys-filters--open');
			backdrop.hidden = false;
			filtersToggle.setAttribute('aria-expanded', 'true');
			lockBodyScroll();
			filtersCloseBtn.focus();
		}

		function closeFilters(restoreFocus) {
			if (!filtersOpen) return;
			filtersOpen = false;
			aside.classList.remove('ys-filters--open');
			backdrop.hidden = true;
			body.prepend(backdrop);
			body.prepend(aside);
			filtersToggle.setAttribute('aria-expanded', 'false');
			unlockBodyScroll();
			if (restoreFocus !== false) filtersToggle.focus();
		}

		/* ----- toast ----- */

		var toastTimer = null;
		function showToast(message) {
			toast.textContent = message;
			toast.classList.add('ys-toast--on');
			if (toastTimer) clearTimeout(toastTimer);
			toastTimer = later(function () { toast.classList.remove('ys-toast--on'); }, 2600);
		}

		/* ----- rendering ----- */

		function renderFacets() {
			facetList.replaceChildren();
			engine.roles.facets.forEach(function (header, fi) {
				var cfg = config.map[header];
				var panelId = iid + '-facet-' + fi;
				var isOpen = !!openFacets[header];
				var items = engine.facets[header] || [];
				var activeCount = items.filter(function (x) { return x.active; }).length;
				var toggle = el('button', {
					type: 'button', className: 'ys-facet-toggle', 'data-action': 'toggle-facet',
					'data-header': header, 'aria-expanded': String(isOpen), 'aria-controls': panelId
				}, [
					el('span', { className: 'ys-facet-name', text: cfg.label }),
					activeCount > 0 ? el('span', { className: 'ys-facet-badge', text: String(activeCount) }) : null,
					el('span', { className: 'ys-chevron', 'aria-hidden': 'true', text: isOpen ? '▾' : '▸' })
				]);
				var list = el('ul', { className: 'ys-facet-values' });
				items.forEach(function (item) {
					var checkId = panelId + '-v' + list.childNodes.length;
					list.appendChild(el('li', { className: 'ys-facet-value' }, [
						el('label', { className: 'ys-check', htmlFor: checkId }, [
							el('input', {
								type: 'checkbox', id: checkId, 'data-role': 'facet-check',
								'data-header': header, 'data-value': item.value, checked: item.active
							}),
							el('span', { className: 'ys-check-label', text: item.value }),
							el('span', { className: 'ys-check-count', text: String(item.count) })
						])
					]));
				});
				var panel = el('div', { className: 'ys-facet-panel', id: panelId, hidden: !isOpen }, [list]);
				facetList.appendChild(el('section', { className: 'ys-facet' }, [el('h4', { className: 'ys-facet-heading' }, [toggle]), panel]));
			});
			if (engine.roles.facets.length === 0) {
				aside.hidden = true;
				filtersToggle.hidden = true;
			}
		}

		function quoteButton(row, extraClass) {
			var inCart = engine.cartHas(row);
			return el('button', {
				type: 'button',
				className: 'ys-btn ys-quote-toggle' + (inCart ? ' ys-quote-toggle--on' : '') + (extraClass ? ' ' + extraClass : ''),
				'data-action': 'quote-toggle', 'data-row': String(row),
				'aria-pressed': String(inCart),
				text: inCart ? t(i18n, 'in_quote') : t(i18n, 'add_quote')
			});
		}

		function imageButton(row) {
			var src = safeUrl(cell(config.rows[row], engine.roles.image));
			if (!src) return null;
			var alt = t(i18n, 'image_alt', { title: engine.rowTitle(row) });
			return el('button', {
				type: 'button', className: 'ys-card-image-btn', 'data-action': 'image', 'data-row': String(row),
				'aria-label': t(i18n, 'image_view', { title: engine.rowTitle(row) })
			}, [el('img', { className: 'ys-card-image', src: src, alt: alt, loading: 'lazy' })]);
		}

		function renderGrid(page) {
			var grid = el('div', { className: 'ys-grid' });
			page.indices.forEach(function (row) {
				var r = config.rows[row];
				var img = imageButton(row);
				var detailNodes = engine.roles.details.map(function (h) {
					var v = oneLine(cell(r, h));
					if (v === '') return null;
					return el('p', { className: 'ys-card-detail' }, [
						el('span', { className: 'ys-card-detail-label', text: config.map[h].label + ': ' }),
						el('span', { text: v })
					]);
				});
				var metaChips = engine.roles.facets.map(function (h) {
					var v = oneLine(cell(r, h));
					if (v === '') return null;
					return el('span', { className: 'ys-chip', text: v });
				});
				grid.appendChild(el('article', { className: 'ys-card', 'data-row': String(row) }, [
					img,
					el('div', { className: 'ys-card-body' }, [
						el('h4', { className: 'ys-card-title', text: engine.rowTitle(row) }),
						detailNodes,
						el('div', { className: 'ys-card-chips' }, metaChips)
					]),
					config.quote.enable ? el('div', { className: 'ys-card-foot' }, [quoteButton(row)]) : null
				]));
			});
			return grid;
		}

		function renderTable(page) {
			var cols = engine.roles.table;
			var theadRow = el('tr', {});
			if (config.quote.enable) {
				theadRow.appendChild(el('th', { scope: 'col', className: 'ys-th-quote' }, [el('span', { className: 'ys-sr-only', text: t(i18n, 'add_quote') })]));
			}
			cols.forEach(function (header) {
				var cfg = config.map[header];
				var sorted = engine.state.sortKey === header;
				var ariaSort = sorted ? (engine.state.sortDir === 'asc' ? 'ascending' : 'descending') : 'none';
				var th = el('th', { scope: 'col', 'aria-sort': ariaSort, 'data-header': header });
				var inner = [el('span', { className: 'ys-th-label', text: cfg.label })];
				if (!(cfg.role === 'image' || cfg.type === 'image')) {
					inner = [el('button', {
						type: 'button', className: 'ys-sort-btn', 'data-action': 'sort', 'data-header': header,
						'aria-label': t(i18n, 'sort_by', { column: cfg.label }),
						title: sorted ? (engine.state.sortDir === 'asc' ? t(i18n, 'sort_desc') : t(i18n, 'sort_asc')) : t(i18n, 'sort_asc')
					}, [
						el('span', { className: 'ys-th-label', text: cfg.label }),
						el('span', { className: 'ys-sort-arrow', 'aria-hidden': 'true', text: sorted ? (engine.state.sortDir === 'asc' ? '↑' : '↓') : '↕' })
					])];
				}
				th.appendChild(el('div', { className: 'ys-th-inner' }, inner));
				if (cfg.is_filter && engine.facets[header]) {
					var isOpen = !!openHeaderFilters[header];
					var details = el('details', { className: 'ys-thfilter', 'data-header': header });
					if (isOpen) details.setAttribute('open', '');
					var summary = el('summary', { 'aria-label': t(i18n, 'filter_column', { column: cfg.label }), title: t(i18n, 'filter_column', { column: cfg.label }) }, [
						el('span', { 'aria-hidden': 'true', text: '⏷' })
					]);
					var box = el('div', { className: 'ys-thfilter-box ys-scroll' });
					(engine.facets[header] || []).forEach(function (item, vi) {
						var checkId = iid + '-thf-' + cols.indexOf(header) + '-' + vi;
						box.appendChild(el('label', { className: 'ys-check', htmlFor: checkId }, [
							el('input', { type: 'checkbox', id: checkId, 'data-role': 'facet-check', 'data-header': header, 'data-value': item.value, checked: item.active }),
							el('span', { className: 'ys-check-label', text: item.value }),
							el('span', { className: 'ys-check-count', text: String(item.count) })
						]));
					});
					details.append(summary, box);
					th.appendChild(details);
					listen(details, 'toggle', function () {
						if (details.open) openHeaderFilters[header] = true; else delete openHeaderFilters[header];
					});
				}
				theadRow.appendChild(th);
			});

			var tbody = el('tbody', {});
			page.indices.forEach(function (row) {
				var r = config.rows[row];
				var tr = el('tr', { 'data-row': String(row) });
				if (config.quote.enable) {
					var checkId = iid + '-rowcheck-' + row;
					tr.appendChild(el('td', { className: 'ys-td-quote' }, [
						el('input', { type: 'checkbox', id: checkId, 'data-role': 'row-check', 'data-row': String(row), checked: engine.cartHas(row) }),
						el('label', { className: 'ys-sr-only', htmlFor: checkId, text: t(i18n, 'row_quote', { title: engine.rowTitle(row) }) })
					]));
				}
				cols.forEach(function (header) {
					var cfg = config.map[header];
					var raw = cell(r, header);
					var td = el('td', { 'data-header': header });
					if (cfg.role === 'image' || cfg.type === 'image') {
						var src = safeUrl(raw);
						if (src) {
							td.appendChild(el('button', {
								type: 'button', className: 'ys-table-image-btn', 'data-action': 'image', 'data-row': String(row),
								'aria-label': t(i18n, 'image_view', { title: engine.rowTitle(row) })
							}, [el('img', { className: 'ys-table-image', src: src, alt: t(i18n, 'image_alt', { title: engine.rowTitle(row) }), loading: 'lazy' })]));
						}
					} else if (cfg.type === 'url') {
						var href = safeUrl(raw);
						if (href) td.appendChild(el('a', { className: 'ys-link', href: href, target: '_blank', rel: 'noopener noreferrer', text: oneLine(raw) || href }));
						else td.textContent = oneLine(raw);
					} else {
						td.textContent = oneLine(raw);
						if (cfg.type === 'number') td.classList.add('ys-td-num');
					}
					tr.appendChild(td);
				});
				tbody.appendChild(tr);
			});

			var table = el('table', { className: 'ys-table' }, [
				el('caption', { className: 'ys-sr-only', text: t(i18n, 'table_caption') }),
				el('thead', {}, [theadRow]),
				tbody
			]);
			return el('div', { className: 'ys-table-wrap ys-scroll', tabindex: '0', role: 'region', 'aria-label': t(i18n, 'table_caption') }, [table]);
		}

		function renderPagination(page) {
			pagination.replaceChildren();
			if (page.pages <= 1) return;
			var prev = el('button', { type: 'button', className: 'ys-page-btn', 'data-action': 'page', 'data-page': String(page.page - 1), disabled: page.page <= 1, 'aria-label': t(i18n, 'page_prev'), text: '‹' });
			pagination.appendChild(prev);
			var wanted = emptyDict();
			wanted[1] = true;
			wanted[page.pages] = true;
			for (var p = page.page - 1; p <= page.page + 1; p++) {
				if (p >= 1 && p <= page.pages) wanted[p] = true;
			}
			var nums = Object.keys(wanted).map(Number).sort(function (a, b) { return a - b; });
			var last = 0;
			nums.forEach(function (n) {
				if (n - last > 1) pagination.appendChild(el('span', { className: 'ys-page-gap', 'aria-hidden': 'true', text: '…' }));
				var btn = el('button', {
					type: 'button', className: 'ys-page-btn' + (n === page.page ? ' ys-page-btn--current' : ''),
					'data-action': 'page', 'data-page': String(n),
					'aria-label': t(i18n, 'page_n', { n: n }), text: String(n)
				});
				if (n === page.page) btn.setAttribute('aria-current', 'page');
				pagination.appendChild(btn);
				last = n;
			});
			pagination.appendChild(el('button', { type: 'button', className: 'ys-page-btn', 'data-action': 'page', 'data-page': String(page.page + 1), disabled: page.page >= page.pages, 'aria-label': t(i18n, 'page_next'), text: '›' }));
		}

		function renderResults() {
			var page = engine.getPage();
			countLive.textContent = page.total === 0
				? t(i18n, 'count_zero')
				: page.total === 1
					? t(i18n, 'count_one')
					: t(i18n, 'count_range', { from: page.from, to: page.to, total: page.total });
			if (page.total === 0) {
				resultsBody.replaceChildren(el('div', { className: 'ys-empty' }, [
					el('p', { className: 'ys-empty-title', text: t(i18n, 'no_results_title') }),
					el('p', { className: 'ys-empty-hint', text: t(i18n, 'no_results_hint') })
				]));
			} else if (engine.state.layout === 'table') {
				resultsBody.replaceChildren(renderTable(page));
			} else {
				resultsBody.replaceChildren(renderGrid(page));
			}
			renderPagination(page);
		}

		function refresh(withFacets) {
			engine.applyQuery({ facets: withFacets !== false });
			if (withFacets !== false) renderFacets();
			renderResults();
		}

		/* ----- quote UI ----- */

		function updateBar() {
			barCount.textContent = t(i18n, 'quote_count', { n: engine.cartSize() });
		}

		function updateRowControls(row) {
			var inCart = engine.cartHas(row);
			var buttons = containerEl.querySelectorAll('[data-action="quote-toggle"][data-row="' + row + '"]');
			for (var i = 0; i < buttons.length; i++) {
				buttons[i].setAttribute('aria-pressed', String(inCart));
				buttons[i].classList.toggle('ys-quote-toggle--on', inCart);
				buttons[i].textContent = inCart ? t(i18n, 'in_quote') : t(i18n, 'add_quote');
			}
			var checks = containerEl.querySelectorAll('[data-role="row-check"][data-row="' + row + '"]');
			for (var j = 0; j < checks.length; j++) checks[j].checked = inCart;
		}

		function renderDrawer() {
			drawerLines.replaceChildren();
			var lines = engine.cartLines();
			if (lines.length === 0) {
				drawerLines.appendChild(el('li', { className: 'ys-quote-empty', text: t(i18n, 'quote_empty') }));
			}
			var units = 0;
			lines.forEach(function (line) {
				units += line.qty;
				var titleText = engine.rowTitle(line.row);
				var qtyId = iid + '-qty-' + line.row;
				drawerLines.appendChild(el('li', { className: 'ys-quote-line', 'data-row': String(line.row) }, [
					el('div', { className: 'ys-quote-line-info' }, [
						el('span', { className: 'ys-quote-line-title', text: titleText }),
						el('span', { className: 'ys-quote-line-sub', text: t(i18n, 'item_n', { n: line.row + 1 }) })
					]),
					el('div', { className: 'ys-qty' }, [
						el('button', { type: 'button', className: 'ys-qty-btn', 'data-action': 'qty-dec', 'data-row': String(line.row), 'aria-label': t(i18n, 'qty_dec'), text: '−' }),
						el('input', { className: 'ys-qty-input', id: qtyId, type: 'number', min: '1', max: '9999', step: '1', value: String(line.qty), 'data-role': 'qty-input', 'data-row': String(line.row), 'aria-label': t(i18n, 'qty_for', { title: titleText }) }),
						el('button', { type: 'button', className: 'ys-qty-btn', 'data-action': 'qty-inc', 'data-row': String(line.row), 'aria-label': t(i18n, 'qty_inc'), text: '+' })
					]),
					el('button', { type: 'button', className: 'ys-icon-btn ys-quote-remove', 'data-action': 'quote-remove', 'data-row': String(line.row), 'aria-label': t(i18n, 'remove_quote') + ': ' + titleText, text: '✕' })
				]));
			});
			drawerTotal.textContent = t(i18n, 'quote_total', { n: lines.length }) + ' · ' + t(i18n, 'quote_units', { n: units });
		}

		function openQuote() {
			if (!config.quote.enable) return;
			renderDrawer();
			var entry = dialogStack.find(function (d) { return d.wrapper === drawer; });
			if (!entry) openDialog(drawer, drawerPanel);
		}

		function closeQuote() {
			var entry = dialogStack.find(function (d) { return d.wrapper === drawer; });
			if (entry) closeDialog(entry);
		}

		function emitQuote() {
			if (engine.cartSize() === 0) {
				showToast(t(i18n, 'quote_empty_warn'));
				return;
			}
			var payload = engine.quotePayload();
			containerEl.dispatchEvent(new CustomEvent('yomsheep:quote', { bubbles: true, detail: payload }));
			showToast(t(i18n, 'quote_emitted', { n: payload.lines.length }));
		}

		/* ----- print view (Quote_Rebuilder::mail_text parity) ----- */

		function printQuote() {
			if (engine.cartSize() === 0) {
				showToast(t(i18n, 'quote_empty_warn'));
				return;
			}
			var payload = engine.quotePayload();
			if (printRoot) printRoot.remove();
			printRoot = el('div', { className: 'ys-print-root' }, [
				el('h1', { text: t(i18n, 'quote_title') }),
				el('p', { className: 'ys-print-meta', text: t(i18n, 'printDatasetPrefix', { id: config.datasetId }) + ' · ' + new Date().toISOString().slice(0, 10) }),
				el('p', { className: 'ys-print-total', text: t(i18n, 'quote_total', { n: payload.items.length }) })
			]);
			payload.items.forEach(function (item, idx) {
				var dl = el('dl', { className: 'ys-print-fields' });
				item.fields.forEach(function (f) {
					dl.appendChild(el('dt', { text: f.label }));
					dl.appendChild(el('dd', { text: f.value }));
				});
				dl.appendChild(el('dt', { text: t(i18n, 'quantity') }));
				dl.appendChild(el('dd', { text: String(item.qty) }));
				printRoot.appendChild(el('section', { className: 'ys-print-item' }, [
					el('h2', { text: t(i18n, 'item_n', { n: idx + 1 }) }),
					dl
				]));
			});
			document.body.appendChild(printRoot);
			document.body.classList.add('ys-printing');
			var cleanup = function () {
				document.body.classList.remove('ys-printing');
				if (printRoot) { printRoot.remove(); printRoot = null; }
			};
			window.addEventListener('afterprint', cleanup, { once: true, signal: signal });
			later(cleanup, 1500);
			window.print();
		}

		/* ----- lightbox ----- */

		function openLightbox(row) {
			var src = safeUrl(cell(config.rows[row], engine.roles.image));
			if (!src) return;
			lightboxImg.src = src;
			lightboxImg.alt = t(i18n, 'image_alt', { title: engine.rowTitle(row) });
			lightboxCaption.textContent = engine.rowTitle(row);
			var entry = dialogStack.find(function (d) { return d.wrapper === lightbox; });
			if (!entry) openDialog(lightbox, lightboxPanel);
		}

		function closeLightbox() {
			var entry = dialogStack.find(function (d) { return d.wrapper === lightbox; });
			if (entry) closeDialog(entry);
		}

		/* ----- events (all scoped, single debounced search handler) ----- */

		var searchTimer = null;
		listen(searchInput, 'input', function () {
			if (searchTimer) clearTimeout(searchTimer);
			searchTimer = later(function () {
				engine.setSearch(searchInput.value);
				renderFacets();
				renderResults();
			}, 220);
		});

		listen(containerEl, 'click', function (ev) {
			var target = ev.target.closest('[data-action]');
			if (!target || !containerEl.contains(target)) return;
			var action = target.getAttribute('data-action');
			var row = parseInt(target.getAttribute('data-row'), 10);
			switch (action) {
				case 'layout':
					engine.setLayout(target.getAttribute('data-layout'));
					gridBtn.setAttribute('aria-pressed', String(engine.state.layout === 'grid'));
					tableBtn.setAttribute('aria-pressed', String(engine.state.layout === 'table'));
					containerEl.classList.toggle('yom-sheep--table', engine.state.layout === 'table');
					containerEl.classList.toggle('yom-sheep--grid', engine.state.layout === 'grid');
					renderResults();
					break;
				case 'page':
					engine.setPage(parseInt(target.getAttribute('data-page'), 10));
					renderResults();
					var again = pagination.querySelector('[data-page="' + engine.state.page + '"][aria-current]') || pagination.querySelector('[data-page="' + engine.state.page + '"]');
					if (again) again.focus();
					break;
				case 'sort':
					engine.setSort(target.getAttribute('data-header'));
					renderResults();
					var ths = containerEl.querySelectorAll('th[data-header]');
					for (var i = 0; i < ths.length; i++) {
						var h = ths[i].getAttribute('data-header');
						ths[i].setAttribute('aria-sort', engine.state.sortKey === h ? (engine.state.sortDir === 'asc' ? 'ascending' : 'descending') : 'none');
					}
					var allSorts = containerEl.querySelectorAll('.ys-sort-btn');
					for (var s = 0; s < allSorts.length; s++) {
						if (allSorts[s].getAttribute('data-header') === target.getAttribute('data-header')) { allSorts[s].focus(); break; }
					}
					break;
				case 'toggle-facet': {
					var header = target.getAttribute('data-header');
					if (openFacets[header]) delete openFacets[header]; else openFacets[header] = true;
					renderFacets();
					var toggles = facetList.querySelectorAll('.ys-facet-toggle');
					for (var f = 0; f < toggles.length; f++) {
						if (toggles[f].getAttribute('data-header') === header) { toggles[f].focus(); break; }
					}
					break;
				}
				case 'clear-filters':
					engine.clearFilters();
					searchInput.value = '';
					renderFacets();
					renderResults();
					showToast(t(i18n, 'clear_filters'));
					break;
				case 'open-filters':
					openFilters();
					break;
				case 'close-filters':
					closeFilters();
					break;
				case 'quote-toggle': {
					var status = engine.cartHas(row) ? engine.cartRemove(row) : engine.cartAdd(row);
					if (status === 'max') showToast(t(i18n, 'quote_max', { n: config.quote.max_items }));
					else if (status === 'added') showToast(t(i18n, 'quote_added'));
					else if (status === 'removed') showToast(t(i18n, 'quote_removed'));
					updateRowControls(row);
					updateBar();
					if (!drawer.hidden) renderDrawer();
					break;
				}
				case 'image':
					openLightbox(row);
					break;
				case 'open-quote':
					openQuote();
					break;
				case 'close-quote':
					closeQuote();
					break;
				case 'request-quote':
					emitQuote();
					break;
				case 'print-quote':
					printQuote();
					break;
				case 'clear-quote':
					engine.cartClear();
					updateBar();
					renderResults();
					if (!drawer.hidden) renderDrawer();
					showToast(t(i18n, 'quote_cleared'));
					break;
				case 'quote-remove':
					engine.cartRemove(row);
					updateRowControls(row);
					updateBar();
					renderDrawer();
					(drawerLines.querySelector('[data-role="qty-input"]') || drawerPanel.querySelector('[data-action="close-quote"]')).focus();
					break;
				case 'qty-dec':
				case 'qty-inc': {
					var line = engine.cartLines().find(function (l) { return l.row === row; });
					if (line) {
						engine.cartSetQty(row, line.qty + (action === 'qty-inc' ? 1 : -1));
						renderDrawer();
						var input = drawerLines.querySelector('[data-role="qty-input"][data-row="' + row + '"]');
						if (input) input.focus();
					}
					break;
				}
				case 'close-lightbox':
					closeLightbox();
					break;
			}
		});

		listen(containerEl, 'change', function (ev) {
			var node = ev.target;
			var role = node.getAttribute && node.getAttribute('data-role');
			if (role === 'facet-check') {
				var header = node.getAttribute('data-header');
				var value = node.getAttribute('data-value');
				engine.toggleFilterValue(header, value);
				renderFacets();
				renderResults();
				var checks = containerEl.querySelectorAll('[data-role="facet-check"]');
				for (var i = 0; i < checks.length; i++) {
					if (checks[i].getAttribute('data-header') === header && checks[i].getAttribute('data-value') === value) {
						if (checks[i].offsetParent !== null) checks[i].focus();
						break;
					}
				}
			} else if (role === 'row-check') {
				var row = parseInt(node.getAttribute('data-row'), 10);
				if (node.checked) {
					var status = engine.cartAdd(row);
					if (status === 'max') {
						node.checked = false;
						showToast(t(i18n, 'quote_max', { n: config.quote.max_items }));
					} else if (status === 'added') showToast(t(i18n, 'quote_added'));
				} else {
					engine.cartRemove(row);
					showToast(t(i18n, 'quote_removed'));
				}
				updateRowControls(row);
				updateBar();
				if (!drawer.hidden) renderDrawer();
			} else if (role === 'per-page') {
				engine.setPerPage(node.value);
				renderResults();
			} else if (role === 'qty-input') {
				var qrow = parseInt(node.getAttribute('data-row'), 10);
				engine.cartSetQty(qrow, node.value);
				var line = engine.cartLines().find(function (l) { return l.row === qrow; });
				if (line) node.value = String(line.qty);
				updateBar();
				renderDrawer();
				var nextInput = drawerLines.querySelector('[data-role="qty-input"][data-row="' + qrow + '"]');
				if (nextInput) nextInput.focus();
			}
		});

		listen(containerEl, 'keydown', function (ev) {
			if (ev.key === 'Escape') {
				var top = topDialog();
				if (top) {
					ev.preventDefault();
					closeDialog(top);
				} else if (filtersOpen) {
					ev.preventDefault();
					closeFilters();
				}
				return;
			}
			if (ev.key === 'Tab') {
				var top2 = topDialog();
				var trapPanel = top2 ? top2.panel : (filtersOpen ? aside : null);
				if (!trapPanel) return;
				var f = focusables(trapPanel);
				if (f.length === 0) return;
				var first = f[0], last = f[f.length - 1];
				if (ev.shiftKey && (document.activeElement === first || !trapPanel.contains(document.activeElement))) {
					ev.preventDefault();
					last.focus();
				} else if (!ev.shiftKey && document.activeElement === last) {
					ev.preventDefault();
					first.focus();
				}
			}
		});

		/* ----- initial render ----- */

		renderFacets();
		renderResults();
		updateBar();

		/* ----- public handle ----- */

		var handle = {
			unmount: function () {
				if (destroyed) return;
				destroyed = true;
				ac.abort();
				timers.forEach(clearTimeout);
				if (filtersOpen) closeFilters(false);
				dialogStack.slice().forEach(closeDialog);
				if (printRoot) { printRoot.remove(); printRoot = null; }
				document.body.classList.remove('ys-printing');
				containerEl.replaceChildren();
				containerEl.classList.remove('yom-sheep', 'yom-sheep--grid', 'yom-sheep--table', 'yom-sheep--full-bleed');
				containerEl.removeAttribute('role');
				containerEl.removeAttribute('aria-label');
				containerEl.removeAttribute('data-ys-instance');
				delete containerEl.dataset.ysMounted;
				if (mountedHandles) mountedHandles.delete(containerEl);
			},
			getState: function () {
				return engine.getState();
			},
			setFilters: function (filters) {
				if (filters && typeof filters === 'object') {
					Object.keys(filters).forEach(function (header) {
						engine.setFilter(header, filters[header]);
					});
				}
				renderFacets();
				renderResults();
			},
			openQuote: openQuote,
			clearCart: function () {
				engine.cartClear();
				updateBar();
				renderResults();
				if (!drawer.hidden) renderDrawer();
			},
			engine: engine
		};

		if (mountedHandles) mountedHandles.set(containerEl, handle);
		return handle;
	}

	/* ------------------------------------------------------------------ */

	return {
		VERSION: VERSION,
		mount: mount,
		createEngine: createEngine,
		normalizeConfig: normalizeConfig,
		safeUrl: safeUrl,
		buildQuotePayload: buildQuotePayload,
		_internal: {
			emptyDict: emptyDict,
			hasOwn: hasOwn,
			cell: cell,
			oneLine: oneLine,
			toText: toText,
			flag: flag,
			clampInt: clampInt,
			numericKey: numericKey,
			uniqueId: uniqueId,
			DEFAULT_I18N: DEFAULT_I18N
		}
	};
});