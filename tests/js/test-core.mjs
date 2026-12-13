/**
 * Yet One More SheeP core — Node unit tests (Slice S3).
 * Run: node --test tests/js/test-core.mjs   (no npm install required)
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
import { readFileSync, readdirSync } from 'node:fs';
import vm from 'node:vm';
import { fileURLToPath } from 'node:url';

const require = createRequire(import.meta.url);
const YomSheep = require('../../plugin/yet-one-more-sheep/assets/js/yom-sheep-core.js');
const { safeUrl, normalizeConfig, createEngine, buildQuotePayload, _internal } = YomSheep;
const { oneLine, flag, clampInt, cell, uniqueId } = _internal;

/* ------------------------------------------------------------------ */

test('exports the public API surface', () => {
	assert.equal(typeof YomSheep.VERSION, 'string');
	assert.equal(typeof YomSheep.mount, 'function');
	assert.equal(typeof YomSheep.createEngine, 'function');
	assert.equal(typeof YomSheep.normalizeConfig, 'function');
	assert.equal(typeof YomSheep.safeUrl, 'function');
});

test('safeUrl rejects dangerous schemes and protocol-relative URLs', () => {
	assert.equal(safeUrl('javascript:alert(1)'), '');
	assert.equal(safeUrl('JaVaScRiPt:alert(1)'), '');
	assert.equal(safeUrl('data:text/html,<script>alert(1)</script>'), '');
	assert.equal(safeUrl('vbscript:msgbox(1)'), '');
	assert.equal(safeUrl('//evil.example/x.png'), '');
	assert.equal(safeUrl('/\\evil.example/x.png'), '');
	assert.equal(safeUrl('\\/evil.example/x.png'), '');
	assert.equal(safeUrl('java\u0000script:alert(1)'), '');
	assert.equal(safeUrl('java\tscript:alert(1)'), '');
	assert.equal(safeUrl('  javascript:alert(1)  '), '');
	assert.equal(safeUrl('file:///etc/passwd'), '');
	assert.equal(safeUrl(null), '');
	assert.equal(safeUrl(undefined), '');
	assert.equal(safeUrl(''), '');
	assert.equal(safeUrl('   '), '');
});

test('safeUrl allows http(s) and same-origin relative paths', () => {
	assert.equal(safeUrl('https://example.com/a.png'), 'https://example.com/a.png');
	assert.equal(safeUrl('http://example.com/a.png'), 'http://example.com/a.png');
	assert.equal(safeUrl('img/bolt.svg'), 'img/bolt.svg');
	assert.equal(safeUrl('/wp-content/uploads/a.png'), '/wp-content/uploads/a.png');
	assert.equal(safeUrl('quote-page?x=1'), 'quote-page?x=1');
});

/* ------------------------------------------------------------------ */

test('normalizeConfig applies sensible defaults', () => {
	const cfg = normalizeConfig({ schemaVersion: 1, datasetId: 7, headers: ['A'], rows: [{ A: 'x' }] });
	assert.equal(cfg.schemaVersion, 1);
	assert.equal(cfg.datasetId, 7);
	assert.equal(cfg.settings.layout, 'grid');
	assert.equal(cfg.settings.per_page, 24);
	assert.equal(cfg.settings.full_bleed, false);
	assert.equal(cfg.quote.enable, false);
	assert.equal(cfg.quote.provider, 'native');
	assert.equal(cfg.quote.max_items, 50);
	assert.equal(cfg.map.A.label, 'A');
	assert.equal(cfg.map.A.visible, true);
	assert.equal(cfg.map.A.include_in_quote, false);
	assert.equal(cfg.i18n.request_quote, 'Request Quote');
});

test('normalizeConfig rejects foreign schema versions and bad input', () => {
	assert.throws(() => normalizeConfig(null), /config object required/);
	assert.throws(() => normalizeConfig({ schemaVersion: 2 }), /schemaVersion/);
	assert.throws(() => normalizeConfig({ schemaVersion: '9' }), /schemaVersion/);
});

test('normalizeConfig coerces spreadsheet string flags and clamps numbers', () => {
	const cfg = normalizeConfig({
		schemaVersion: 1,
		headers: ['A', 'B'],
		rows: [],
		map: { A: { is_filter: '1', visible: '0', include_in_quote: 'true' }, B: { is_filter: 0, visible: 1 } },
		settings: { layout: 'table', per_page: 9999 },
		quote: { enable: '1', provider: 'cf7', max_items: 5000 }
	});
	assert.equal(cfg.map.A.is_filter, true);
	assert.equal(cfg.map.A.visible, false);
	assert.equal(cfg.map.A.include_in_quote, true);
	assert.equal(cfg.map.B.is_filter, false);
	assert.equal(cfg.map.B.visible, true);
	assert.equal(cfg.settings.per_page, 500);
	assert.equal(cfg.quote.enable, true);
	assert.equal(cfg.quote.provider, 'cf7');
	assert.equal(cfg.quote.max_items, 100);
});

test('normalizeConfig accepts positional array rows and never mutates input', () => {
	const raw = { schemaVersion: 1, headers: ['X', 'Y'], rows: [['a', 1], ['b', 2]] };
	const snapshot = JSON.stringify(raw);
	const cfg = normalizeConfig(raw);
	assert.equal(cfg.rows[0].X, 'a');
	assert.equal(cfg.rows[1].Y, 2);
	assert.equal(JSON.stringify(raw), snapshot);
	assert.equal(Object.getPrototypeOf(cfg.map), null);
	assert.equal(Object.getPrototypeOf(cfg.rows[0]), null);
});

test('i18n overrides merge over English defaults', () => {
	const cfg = normalizeConfig({ schemaVersion: 1, headers: ['A'], rows: [], i18n: { request_quote: 'Anfrage senden' } });
	assert.equal(cfg.i18n.request_quote, 'Anfrage senden');
	assert.equal(cfg.i18n.print_quote, 'Print Quote');
});

/* ------------------------------------------------------------------ */

const TRICKY_HEADERS = ['__proto__', 'constructor', 'toString', '<b>', 'A%20B', 'Size [cm]'];

function trickyConfig() {
	return {
		schemaVersion: 1,
		datasetId: 42,
		headers: TRICKY_HEADERS,
		rows: [
			{ ['__proto__']: 'lot-a', constructor: 'c1', toString: 't1', '<b>': 'BoroLab', 'A%20B': 'code-1', 'Size [cm]': '10' },
			{ ['__proto__']: 'lot-b', constructor: 'c2', toString: 't2', '<b>': 'PyroSim', 'A%20B': 'code-2', 'Size [cm]': '9' },
			{ ['__proto__']: 'lot-c', constructor: 'c3', toString: 't3', '<b>': 'BoroLab', 'A%20B': 'code-3', 'Size [cm]': '100' }
		],
		map: {
			['__proto__']: { label: 'Lot', type: 'text', role: 'detail', is_filter: false, visible: true, include_in_quote: true },
			constructor: { label: 'Constructor col', type: 'text', role: 'detail', is_filter: false, visible: true, include_in_quote: false },
			toString: { label: 'ToString col', type: 'text', role: 'detail', is_filter: false, visible: true, include_in_quote: false },
			'<b>': { label: 'Brand', type: 'text', role: 'facet', is_filter: true, visible: true, include_in_quote: true },
			'A%20B': { label: 'A%20B', type: 'text', role: 'detail', is_filter: false, visible: true, include_in_quote: true },
			'Size [cm]': { label: 'Size [cm]', type: 'text', role: 'detail', is_filter: false, visible: true, include_in_quote: true }
		},
		settings: { layout: 'table', per_page: 2 },
		quote: { enable: true, provider: 'native', max_items: 50 }
	};
}

test('special headers are own-property data, never prototype access', () => {
	const cfg = normalizeConfig(trickyConfig());
	assert.equal(Object.getPrototypeOf(cfg.map), null);
	assert.equal(cfg.map['__proto__'].label, 'Lot');
	assert.equal(cfg.map['constructor'].label, 'Constructor col');
	assert.equal(cfg.map['toString'].label, 'ToString col');
	assert.equal(cell(cfg.rows[0], '__proto__'), 'lot-a');
	assert.equal(cell(cfg.rows[0], 'toString'), 't1');
	assert.equal(cell({}, 'toString'), undefined);
	assert.equal(cell({}, '__proto__'), undefined);
	assert.equal(({}).polluted, undefined);
	assert.equal(Object.prototype.polluted, undefined);
});

test('JSON.parse boot path keeps __proto__ headers as own data (WP reality)', () => {
	const raw = JSON.parse('{"schemaVersion":1,"headers":["__proto__","Name"],"rows":[{"__proto__":"evil","Name":"Safe"}],"map":{"__proto__":{"label":"Lot","include_in_quote":true}}}');
	const cfg = normalizeConfig(raw);
	assert.equal(Object.prototype.hasOwnProperty.call(cfg.map, '__proto__'), true);
	assert.equal(cfg.map['__proto__'].label, 'Lot');
	assert.equal(cell(cfg.rows[0], '__proto__'), 'evil');
	assert.equal(Object.prototype.evil, undefined);
	const engine = createEngine(raw);
	engine.cartAdd(0);
	assert.ok(engine.quotePayload().summaryText.includes('- Lot: evil'));
});

test('search, filter and sort work on hostile headers', () => {
	const engine = createEngine(trickyConfig());
	engine.setSearch('boroLab');
	assert.equal(engine.getPage().total, 2);
	engine.setSearch('lot-b code-2');
	assert.equal(engine.getPage().total, 1);
	engine.setSearch('');
	engine.setFilter('<b>', ['PyroSim']);
	assert.deepEqual(engine.getPage().indices, [1]);
	engine.setFilter('<b>', []);
	engine.setSort('Size [cm]', 'asc');
	assert.deepEqual(engine.getPage().indices.slice(0, 2), [0, 2]); // lexicographic: '10' < '100' < '9'
	engine.setSort('Size [cm]', 'desc');
	assert.equal(engine.getPage().indices[0], 1); // '9' sorts last ascending, first descending
});

test('quote payload keeps exact raw header keys for <b> and A%20B', () => {
	const engine = createEngine(trickyConfig());
	engine.cartAdd(0);
	engine.cartSetQty(0, 3);
	const payload = engine.quotePayload();
	assert.equal(payload.v, 1);
	assert.equal(payload.dataset_id, 42);
	assert.deepEqual(payload.lines, [{ row: 0, qty: 3 }]);
	const headers = payload.items[0].fields.map((f) => f.header);
	assert.ok(headers.includes('<b>'));
	assert.ok(headers.includes('A%20B'));
	assert.ok(headers.includes('__proto__'));
	assert.ok(headers.includes('Size [cm]'));
	assert.ok(!headers.includes('constructor')); // include_in_quote false
	assert.ok(payload.summaryText.includes('- Brand: BoroLab'));
	assert.ok(payload.summaryText.includes('- A%20B: code-1'));
	assert.ok(!payload.summaryText.includes('<script'));
});

/* ------------------------------------------------------------------ */

function catalogConfig() {
	return {
		schemaVersion: 1,
		datasetId: 9,
		headers: ['Name', 'Category', 'Material', 'Qty', 'Code'],
		rows: [
			{ Name: 'Alpha bolt', Category: 'Fasteners', Material: 'Steel', Qty: 9, Code: '10' },
			{ Name: 'Beta wrench', Category: 'Tools', Material: 'Steel', Qty: 10, Code: '9' },
			{ Name: 'Gamma clip', Category: 'Fasteners', Material: 'Alu', Qty: 2, Code: '100' },
			{ Name: 'Delta flask', Category: 'Lab', Material: 'Glass', Qty: 100, Code: '2' },
			{ Name: 'Epsilon tube', Category: 'Lab', Material: 'Glass', Qty: 1, Code: '1' }
		],
		map: {
			Name: { role: 'title', type: 'text', include_in_quote: true, visible: true },
			Category: { role: 'facet', type: 'text', is_filter: true, visible: true },
			Material: { role: 'facet', type: 'text', is_filter: true, visible: true },
			Qty: { role: 'meta', type: 'number', visible: true },
			Code: { role: 'detail', type: 'text', visible: true }
		},
		settings: { layout: 'grid', per_page: 2 },
		quote: { enable: true, max_items: 3 }
	};
}

test('numeric sort is numeric, text sort is locale order', () => {
	const engine = createEngine(catalogConfig());
	engine.setSort('Qty', 'asc');
	assert.deepEqual(engine.getPage().indices, [4, 2, 0, 1, 3].slice(0, 2));
	engine.setPerPage(5);
	engine.setSort('Qty', 'asc');
	assert.deepEqual(engine.getPage().indices, [4, 2, 0, 1, 3]);
	engine.setSort('Qty', 'desc');
	assert.deepEqual(engine.getPage().indices, [3, 1, 0, 2, 4]);
	engine.setSort('Code', 'asc');
	assert.deepEqual(engine.getPage().indices, [4, 0, 2, 3, 1]); // '1','10','100','2','9'
});

test('facet OR-within / AND-across and tokenized AND search', () => {
	const engine = createEngine(catalogConfig());
	engine.setPerPage(10);
	engine.setFilter('Category', ['Fasteners', 'Lab']);
	assert.equal(engine.getPage().total, 4);
	engine.setFilter('Material', ['Glass']);
	assert.equal(engine.getPage().total, 2);
	engine.setSearch('delta');
	assert.equal(engine.getPage().total, 1);
	assert.deepEqual(engine.getPage().indices, [3]);
	engine.setSearch('glass alpha');
	assert.equal(engine.getPage().total, 0);
	engine.setSearch('glass');
	assert.equal(engine.getPage().total, 2);
});

test('pagination slice never triggers facet recounts (BL-020)', () => {
	const engine = createEngine(catalogConfig());
	const facetRunsAfterMount = engine.stats.facetRuns;
	assert.equal(facetRunsAfterMount, 1);
	engine.setPage(2);
	engine.getPage();
	engine.setPage(3);
	engine.getPage();
	engine.setPage(1);
	engine.getPage();
	assert.equal(engine.stats.facetRuns, facetRunsAfterMount);
	assert.equal(engine.stats.pageSlices, 3);
	engine.setSearch('bolt');
	assert.equal(engine.stats.facetRuns, facetRunsAfterMount + 1);
	engine.setFilter('Category', ['Tools']);
	assert.equal(engine.stats.facetRuns, facetRunsAfterMount + 2);
	const beforeSort = engine.stats.facetRuns;
	engine.setSort('Qty', 'desc');
	assert.equal(engine.stats.facetRuns, beforeSort); // sorting does not change counts
});

test('pagination slices are correct and clamped', () => {
	const engine = createEngine(catalogConfig());
	assert.deepEqual(engine.getPage().indices, [0, 1]);
	assert.equal(engine.getPage().pages, 3);
	engine.setPage(3);
	assert.deepEqual(engine.getPage().indices, [4]);
	engine.setPage(99);
	assert.equal(engine.getPage().page, 3);
	engine.setPage(-4);
	assert.equal(engine.getPage().page, 1);
	engine.setFilter('Category', ['Lab']);
	assert.equal(engine.getPage().page, 1); // filter resets page
	assert.deepEqual(engine.getPage().indices, [3, 4]);
});

test('facet counts are disjunctive per facet', () => {
	const engine = createEngine(catalogConfig());
	engine.setFilter('Category', ['Lab']);
	const cat = engine.facets.Category;
	const fasteners = cat.find((x) => x.value === 'Fasteners');
	const lab = cat.find((x) => x.value === 'Lab');
	assert.equal(lab.count, 2);
	assert.equal(fasteners.count, 2); // own selection excluded from own counts
	const mat = engine.facets.Material;
	assert.equal(mat.find((x) => x.value === 'Glass').count, 2);
	assert.equal(mat.find((x) => x.value === 'Steel').count, 0); // other facets still apply
	assert.equal(lab.active, true);
	assert.equal(fasteners.active, false);
});

/* ------------------------------------------------------------------ */

test('multi-instance state isolation (BL-008)', () => {
	const raw = catalogConfig();
	const a = createEngine(raw);
	const b = createEngine(raw);
	a.setSearch('bolt');
	assert.equal(a.getPage().total, 1);
	a.setSearch('');
	a.setFilter('Category', ['Tools']);
	a.cartAdd(1);
	a.cartSetQty(1, 5);
	assert.equal(a.getPage().total, 1);
	assert.equal(b.getPage().total, 5);
	assert.deepEqual(b.cartLines(), []);
	assert.equal(b.getState().search, '');
	b.cartAdd(0);
	assert.deepEqual(a.cartLines(), [{ row: 1, qty: 5 }]);
	assert.deepEqual(b.cartLines(), [{ row: 0, qty: 1 }]);
	const snap = a.getState();
	snap.filters.Category.push('Lab');
	snap.cart.push({ row: 99, qty: 1 });
	assert.deepEqual(a.getState().filters.Category, ['Tools']);
	assert.equal(a.cartSize(), 1);
});

test('instance IDs are unique and prefixed', () => {
	const ids = new Set();
	for (let i = 0; i < 50; i++) ids.add(uniqueId('ys'));
	assert.equal(ids.size, 50);
	for (const id of ids) assert.match(id, /^ys-\d+$/);
});

test('cart enforces max_items and quantity bounds', () => {
	const engine = createEngine(catalogConfig()); // max_items 3
	assert.equal(engine.cartAdd(0), 'added');
	assert.equal(engine.cartAdd(0), 'exists');
	assert.equal(engine.cartAdd(1), 'added');
	assert.equal(engine.cartAdd(2), 'added');
	assert.equal(engine.cartAdd(3), 'max');
	assert.equal(engine.cartSize(), 3);
	engine.cartSetQty(0, 50000);
	assert.equal(engine.cartLines()[0].qty, 9999);
	engine.cartSetQty(0, -7);
	assert.equal(engine.cartLines()[0].qty, 1);
	engine.cartSetQty(0, 'abc');
	assert.equal(engine.cartLines()[0].qty, 1);
	assert.equal(engine.cartRemove(0), 'removed');
	assert.equal(engine.cartRemove(0), 'missing');
	assert.equal(engine.cartAdd(-1), 'invalid');
	assert.equal(engine.cartAdd(999), 'invalid');
	engine.cartClear();
	assert.equal(engine.cartSize(), 0);
});

/* ------------------------------------------------------------------ */

test('BL-014 canonical v1 payload and mail_text parity', () => {
	const cfg = normalizeConfig({
		schemaVersion: 1,
		datasetId: 123,
		headers: ['Name', '<b>', 'Hidden'],
		rows: [
			{ Name: 'Flask', '<b>': 'BoroLab', Hidden: 'secret' },
			{ Name: 'Beaker', '<b>': 'PyroSim', Hidden: 'x' }
		],
		map: {
			Name: { label: 'Product', type: 'text', role: 'title', include_in_quote: true, visible: true },
			'<b>': { label: 'Brand', type: 'text', include_in_quote: true, visible: true },
			Hidden: { label: 'Hidden', type: 'text', include_in_quote: false, visible: true }
		},
		quote: { enable: true, max_items: 50 }
	});
	const payload = buildQuotePayload(cfg, [{ row: 0, qty: 2 }, { row: 1, qty: 1 }]);
	assert.equal(payload.v, 1);
	assert.equal(payload.dataset_id, 123);
	assert.deepEqual(payload.lines, [{ row: 0, qty: 2 }, { row: 1, qty: 1 }]);
	const expected =
		'--- Quote Request ---\n' +
		'Total Items: 2\n\n' +
		'Item 1:\n- Product: Flask\n- Brand: BoroLab\n- Quantity: 2\n\n' +
		'Item 2:\n- Product: Beaker\n- Brand: PyroSim\n- Quantity: 1\n';
	assert.equal(payload.summaryText, expected);
	assert.ok(!payload.summaryText.includes('secret'));
});

test('payload builder mirrors PHP caps: dedupe, scan limit, qty rules, max_items', () => {
	const cfg = normalizeConfig({
		schemaVersion: 1,
		datasetId: 1,
		headers: ['Name'],
		rows: [{ Name: 'a' }, { Name: 'b' }, { Name: 'c' }, { Name: '' }],
		map: { Name: { label: '', type: 'text', include_in_quote: true, visible: true } },
		quote: { enable: true, max_items: 2 }
	});
	const payload = buildQuotePayload(cfg, [
		{ row: 0, qty: 1 },
		{ row: 0, qty: 9 }, // duplicate skipped
		{ row: 1 }, // missing qty -> 1
		{ row: 2, qty: 5 }, // over max_items -> dropped
		{ row: 3, qty: 1 } // empty value -> no fields, still a line
	]);
	assert.deepEqual(payload.lines, [{ row: 0, qty: 1 }, { row: 1, qty: 1 }]);
	assert.ok(payload.summaryText.includes('Total Items: 2'));
	assert.ok(payload.summaryText.includes('- Name: a')); // label falls back to raw header
	assert.equal(payload.items[1].fields.length, 1);

	const bad = buildQuotePayload(cfg, [
		{ row: -1, qty: 1 },
		{ row: 1.5, qty: 1 },
		{ row: 0, qty: 0 },
		{ row: 0, qty: 'x' },
		'nope',
		null
	]);
	assert.deepEqual(bad.lines, []);
	assert.ok(bad.summaryText.startsWith('--- Quote Request ---\nNo catalog lines could be rebuilt.'));

	const clamped = buildQuotePayload(cfg, [{ row: 0, qty: 100000 }]);
	assert.equal(clamped.lines[0].qty, 9999);
});

test('oneLine collapses newlines/tabs exactly like PHP one_line', () => {
	assert.equal(oneLine('a\r\nb\rc\nd\te'), 'a b c d e');
	assert.equal(oneLine('  padded  '), 'padded');
	assert.equal(oneLine(null), '');
	assert.equal(oneLine({ evil: true }), '');
	assert.equal(oneLine(42), '42');
	assert.equal(flag('1'), true);
	assert.equal(flag('0'), false);
	assert.equal(clampInt('30', 1, 100, 24), 30);
	assert.equal(clampInt('nope', 1, 100, 24), 24);
});

test('mount refuses to run without a DOM (Node safety)', () => {
	assert.throws(() => YomSheep.mount(null, catalogConfig()), /requires a DOM/);
});

/* ------------------------------------------------------------------ *
 * Pre-submission polish: quote i18n coverage, WP bridge, RTL CSS
 * ------------------------------------------------------------------ */

function quoteI18nConfig(i18n) {
	return normalizeConfig({
		schemaVersion: 1,
		datasetId: 5,
		headers: ['Name'],
		rows: [{ Name: 'Flask' }, { Name: 'Beaker' }],
		map: { Name: { label: 'Product', type: 'text', role: 'title', include_in_quote: true, visible: true } },
		quote: { enable: true, max_items: 50 },
		i18n: i18n
	});
}

test('DEFAULT_I18N exposes the six quote-body keys with PHP-parity English', () => {
	const D = _internal.DEFAULT_I18N;
	assert.equal(D.quoteBodyHeader, '--- Quote Request ---');
	assert.equal(D.quoteTotalItems, 'Total Items: {count}');
	assert.equal(D.quoteItemHeading, 'Item {index}:');
	assert.equal(D.quoteItemQuantity, 'Quantity: {qty}');
	assert.equal(D.quoteVisitorNote, 'Visitor note: {note}');
	assert.equal(D.quoteRefusal, 'No catalog lines could be rebuilt. Client-supplied prices and text were not mailed.');
	assert.equal(D.printDatasetPrefix, 'Dataset {id}');
});

test('buildQuotePayload default English stays byte-for-byte mail_text parity', () => {
	const cfg = quoteI18nConfig();
	const payload = buildQuotePayload(cfg, [{ row: 0, qty: 2 }, { row: 1, qty: 1 }]);
	const expected =
		'--- Quote Request ---\n' +
		'Total Items: 2\n\n' +
		'Item 1:\n- Product: Flask\n- Quantity: 2\n\n' +
		'Item 2:\n- Product: Beaker\n- Quantity: 1\n';
	assert.equal(payload.summaryText, expected);
	// Omitted / empty / whitespace-only note must not alter the default output.
	assert.equal(buildQuotePayload(cfg, [{ row: 0, qty: 2 }, { row: 1, qty: 1 }], '').summaryText, expected);
	assert.equal(buildQuotePayload(cfg, [{ row: 0, qty: 2 }, { row: 1, qty: 1 }], ' \n\t ').summaryText, expected);
	const empty = buildQuotePayload(cfg, []);
	assert.equal(empty.summaryText, '--- Quote Request ---\nNo catalog lines could be rebuilt. Client-supplied prices and text were not mailed.\n');
});

test('buildQuotePayload honors translated quote-body overrides', () => {
	const cfg = quoteI18nConfig({
		quoteBodyHeader: '=== Anfrage ===',
		quoteTotalItems: 'Positionen: {count}',
		quoteItemHeading: 'Position {index}:',
		quoteItemQuantity: 'Menge: {qty}',
		quoteVisitorNote: 'Hinweis: {note}',
		quoteRefusal: 'Keine Katalogzeilen rekonstruiert.'
	});
	const payload = buildQuotePayload(cfg, [{ row: 0, qty: 2 }]);
	assert.equal(payload.summaryText, '=== Anfrage ===\nPositionen: 1\n\nPosition 1:\n- Product: Flask\n- Menge: 2\n');
	assert.ok(!payload.summaryText.includes('Quote Request'));
	assert.ok(!payload.summaryText.includes('Quantity:'));

	const withNote = buildQuotePayload(cfg, [{ row: 0, qty: 2 }], '  call me\nplease ');
	assert.ok(withNote.summaryText.endsWith('\nHinweis: call me please\n'));

	const empty = buildQuotePayload(cfg, []);
	assert.equal(empty.summaryText, '=== Anfrage ===\nKeine Katalogzeilen rekonstruiert.\n');
	// Client note is never mailed when no catalog line could be rebuilt.
	const emptyWithNote = buildQuotePayload(cfg, [], 'evil note');
	assert.ok(!emptyWithNote.summaryText.includes('evil note'));
});

/* ----- WP adapter: syntax + full i18n bridge ----- */

const wpSource = readFileSync(new URL('../../plugin/yet-one-more-sheep/assets/js/yom-sheep-wp.js', import.meta.url), 'utf8');
const coreSource = readFileSync(new URL('../../plugin/yet-one-more-sheep/assets/js/yom-sheep-core.js', import.meta.url), 'utf8');

test('yom-sheep-wp.js and yom-sheep-core.js pass a syntax check', () => {
	assert.doesNotThrow(() => new vm.Script(wpSource, { filename: 'yom-sheep-wp.js' }));
	assert.doesNotThrow(() => new vm.Script(coreSource, { filename: 'yom-sheep-core.js' }));
});

test('WP modal and saved-quote card use every canonical i18n key with PHP-identical fallbacks', () => {
	const pairs = [
		['selectedItems', '{count} item(s) selected'],
		['quoteTitle', 'Request a quote'],
		['nameLabel', 'Name'],
		['emailLabel', 'Email'],
		['phoneLabel', 'Phone'],
		['noteLabel', 'Note'],
		['submitQuote', 'Send quote request'],
		['submitting', 'Sending…'],
		['quoteSuccess', 'Thanks. Your quote request was sent.'],
		['quoteSent', 'Sent'],
		['quoteError', 'The quote could not be sent. Please try again.'],
		['quoteNetworkError', 'Network error — the request could not be sent. Please try again.'],
		['quoteEndpointMissing', 'Quote endpoint is not configured. Please contact the site owner.'],
		['quoteRowFallback', 'Row {n}'],
		['close', 'Close'],
		['savedQuoteLabel', 'Saved quote selection'],
		['savedQuoteTitle', 'Your saved quote'],
		['savedQuoteMeta', 'Dataset {dataset} · {items} items · {units} units total'],
		['savedQuoteLine', 'Item {n} — catalog row {row}, quantity {qty}'],
		['savedQuoteHint', 'The selection has been filled into the quote form below. Submit the form to send your request.'],
		['savedQuoteClear', 'Clear saved quote'],
		['savedQuoteCleared', 'Saved quote cleared.']
	];
	for (const [key, fallback] of pairs) {
		assert.ok(wpSource.includes(`t(i18n, '${key}', '${fallback}')`), `missing canonical bridge: ${key}`);
	}
	assert.ok(wpSource.includes('var i18n = (cfg && cfg.i18n) || {};'), 'bootQuotePage must read cfg.i18n');
	assert.equal(wpSource.includes(".replace('{index}'"), false, 'visitor quote UI must not replace {index}');
	assert.ok(wpSource.includes(".replace('{n}', String(item.row + 1))"), 'modal row fallback must format {n}');
	assert.ok(wpSource.includes(".replace('{n}', String(idx + 1))"), 'quote page line must format {n}');
});

test('WP adapter has no unbridged hardcoded modal/card English and keeps the rawId guard', () => {
	const forbidden = [
		"'Your Name'", "'Your Email'", "'Phone (optional)'", "'Notes (optional)'",
		"'Request a Quote'", "'Send Quote Request'", "'Sending...'",
		"'Your quote request has been sent.'", "'Could not send quote request. Please try again.'",
		"'Row ' +", "'Item ' +", "'Dataset ' +",
		"text: 'Clear saved quote'", "'aria-label': 'Saved quote selection'",
		"text: 'Your saved quote'", "textContent = 'Saved quote cleared.'",
		"textContent = 'Quote endpoint is not configured."
	];
	for (const s of forbidden) {
		assert.ok(!wpSource.includes(s), `unbridged string remains: ${s}`);
	}
	// Every literal text: property in the file must be the decorative close glyph.
	const literalTexts = wpSource.match(/text: '([^']*)'/g) || [];
	for (const m of literalTexts) assert.equal(m, "text: '×'");
	assert.ok(wpSource.includes('var rawId = entry.instanceId != null ? entry.instanceId : entry.id;'));
});

/* ----- CSS: logical properties + RTL ----- */

const cssSource = readFileSync(new URL('../../plugin/yet-one-more-sheep/assets/css/yom-sheep.css', import.meta.url), 'utf8');

test('CSS has [dir="rtl"] drawer support and zero physical directional leaks', () => {
	assert.ok(cssSource.includes('[dir="rtl"]'), 'missing [dir="rtl"] rules');
	assert.ok(cssSource.includes('.yom-sheep[dir="rtl"]'), 'missing .yom-sheep[dir="rtl"] rules');
	assert.ok(cssSource.includes('@keyframes ys-slide-in-rtl'), 'missing mirrored drawer animation');
	assert.ok(/translateX\(-24px\)/.test(cssSource), 'RTL drawer must slide from the inline-start side');
	assert.ok(!cssSource.includes('padding-left: 18px'), 'physical padding-left leak');
	assert.ok(!cssSource.includes('left: -9999px'), 'physical honeypot offset leak');
	assert.ok(cssSource.includes('inset-inline-start: -9999px'), 'honeypot must use logical offscreen offset');
	assert.ok(!/(?:padding|margin|border)-(?:left|right)\s*:/.test(cssSource), 'physical inline padding/margin/border leak');
	assert.ok(!/(?:^|[;{\s])(?:left|right)\s*:/m.test(cssSource), 'physical left/right offset leak');
	assert.ok(!/text-align\s*:\s*(?:left|right)\b/.test(cssSource), 'physical text-align leak');
	// Honeypot stays clipped in both directions.
	const hp = cssSource.match(/\.yswp-hp\s*\{[^}]*\}/)[0];
	assert.ok(hp.includes('overflow: hidden'));
	assert.ok(hp.includes('width: 1px'));
	assert.ok(hp.includes('height: 1px'));
});

test('body-mounted quote modal uses border-box so theme content-box inputs do not overflow', () => {
	assert.match(
		cssSource,
		/\.ys-wp-modal\s*,\s*\.ys-wp-modal \*\s*,\s*\.ys-wp-modal \*::before\s*,\s*\.ys-wp-modal \*::after\s*\{\s*box-sizing:\s*border-box\s*;/
	);
});

test('hidden catalog overlays and WP modals override author display rules', () => {
	const css = cssSource.replace(/\/\*[\s\S]*?\*\//g, '');
	assert.ok(/:where\(\.yom-sheep\)\s+\[hidden\]\s*,\s*\.ys-wp-modal\[hidden\]\s*\{\s*display:\s*none\s*!important\s*;?\s*\}/.test(css),
		'hidden catalog descendants and body-level WP modals must not paint or intercept clicks');
});

test('standalone navigation stays below the backdrop, drawer and lightbox layers', () => {
	const demo = readFileSync(new URL('../../packages/standalone-demo/index.html', import.meta.url), 'utf8');
	const navRule = demo.match(/\.topnav\s*\{([^}]+)\}/);
	assert.ok(navRule, 'standalone navigation rule missing');
	const navZ = Number(navRule[1].match(/z-index:\s*(\d+)\s*;/)?.[1]);
	for (const layer of ['backdrop', 'drawer', 'lightbox']) {
		const overlayZ = Number(cssSource.match(new RegExp(`--ys-z-${layer}:\\s*(\\d+)\\s*;`))?.[1]);
		assert.ok(navZ < overlayZ, `navigation (${navZ}) must stay below ${layer} (${overlayZ})`);
	}
});

/* ------------------------------------------------------------------ *
 * Hydrogen blockers: no inline admin tags, {n} formatting, table images
 * ------------------------------------------------------------------ */

function listPhp(dir) {
	const out = [];
	for (const entry of readdirSync(dir, { withFileTypes: true })) {
		const path = `${dir}/${entry.name}`;
		if (entry.isDirectory()) {
			if (entry.name === 'vendor') continue;
			out.push(...listPhp(path));
		} else if (entry.name.endsWith('.php')) {
			out.push(path);
		}
	}
	return out;
}

test('plugin PHP files contain no inline script or style tags', () => {
	const root = fileURLToPath(new URL('../../plugin/yet-one-more-sheep/', import.meta.url));
	const files = listPhp(root);
	assert.ok(files.length > 10, 'expected first-party PHP files');
	for (const file of files) {
		const src = readFileSync(file, 'utf8');
		assert.equal(/<script\b/i.test(src), false, `inline script in ${file}`);
		assert.equal(/<style\b/i.test(src), false, `inline style in ${file}`);
	}
});

test('admin copy fallback uses a logical offscreen offset', () => {
	const adminJs = readFileSync(new URL('../../plugin/yet-one-more-sheep/assets/js/yom-sheep-admin.js', import.meta.url), 'utf8');
	const adminCss = readFileSync(new URL('../../plugin/yet-one-more-sheep/assets/css/yom-sheep-admin.css', import.meta.url), 'utf8');
	assert.equal(adminJs.includes('jQuery'), false);
	assert.ok(adminJs.includes("setProperty('inset-inline-start', '-9999px')"));
	assert.ok(adminJs.includes('data-copied'));
	assert.ok(adminCss.includes('border-inline-start: 4px solid #0073aa'));
	assert.equal(adminCss.includes('border-left'), false);
});

class MiniEl {
	constructor(tag) {
		this.nodeType = 1;
		this.tagName = String(tag).toUpperCase();
		this.parentNode = null;
		this.childNodes = [];
		this.attrs = Object.create(null);
		this._class = '';
		this._text = null;
		this.hidden = false;
		this.id = '';
		this.htmlFor = '';
		this.value = '';
		this.checked = false;
		this.disabled = false;
		this.selected = false;
		this.type = '';
		this.style = {};
		this.listeners = Object.create(null);
		const self = this;
		this.classList = {
			add(...names) {
				const set = new Set(self._class.split(/\s+/).filter(Boolean));
				names.forEach((name) => set.add(name));
				self.className = [...set].join(' ');
			},
			remove(...names) {
				const drop = new Set(names);
				self.className = self._class.split(/\s+/).filter((name) => name && !drop.has(name)).join(' ');
			},
			toggle(name, force) {
				const has = self._class.split(/\s+/).includes(name);
				const next = force === undefined ? !has : !!force;
				if (next) this.add(name);
				else this.remove(name);
				return next;
			},
			contains(name) {
				return self._class.split(/\s+/).includes(name);
			}
		};
		this._dataset = new Proxy({}, {
			set(obj, prop, value) {
				obj[prop] = String(value);
				return true;
			}
		});
	}
	get dataset() { return this._dataset; }
	get className() { return this._class; }
	set className(value) {
		this._class = String(value);
		this.attrs.class = this._class;
	}
	get textContent() {
		if (this.childNodes.length === 0 && this._text != null) return this._text;
		return this.childNodes.map((node) => (node.nodeType === 3 ? node.nodeValue : node.textContent)).join('');
	}
	set textContent(value) {
		this._text = String(value);
		this.childNodes = [];
	}
	setAttribute(name, value) {
		this.attrs[name] = String(value);
		if (name === 'id') this.id = String(value);
		if (name === 'class') this.className = String(value);
		if (name === 'type') this.type = String(value);
		if (name === 'value') this.value = String(value);
		if (name === 'hidden') this.hidden = true;
	}
	getAttribute(name) {
		return Object.prototype.hasOwnProperty.call(this.attrs, name) ? this.attrs[name] : null;
	}
	removeAttribute(name) {
		delete this.attrs[name];
	}
	appendChild(child) {
		child.parentNode = this;
		this.childNodes.push(child);
		this._text = null;
		return child;
	}
	append(...nodes) {
		nodes.forEach((node) => this.appendChild(node));
	}
	replaceChildren(...nodes) {
		if (document.activeElement !== this && this.contains(document.activeElement)) {
			document.activeElement = document.body;
		}
		this.childNodes.forEach((node) => { node.parentNode = null; });
		this.childNodes = [];
		this._text = null;
		nodes.forEach((node) => this.appendChild(node));
	}
	remove() {
		if (!this.parentNode) return;
		this.parentNode.childNodes = this.parentNode.childNodes.filter((node) => node !== this);
		this.parentNode = null;
	}
	addEventListener(type, fn) {
		(this.listeners[type] || (this.listeners[type] = [])).push(fn);
	}
	removeEventListener() {}
	dispatchEvent(event) {
		(this.listeners[event.type] || []).forEach((fn) => fn(event));
		return true;
	}
	focus() { document.activeElement = this; }
	closest(sel) {
		let current = this;
		while (current) {
			if (compoundMatches(current, sel)) return current;
			current = current.parentNode;
		}
		return null;
	}
	select() {}
	get offsetParent() {
		return this.hidden ? null : {};
	}
	querySelector(sel) {
		return this.querySelectorAll(sel)[0] || null;
	}
	querySelectorAll(sel) {
		const out = [];
		const visit = (node) => {
			for (const child of node.childNodes) {
				if (!child || child.nodeType !== 1) continue;
				if (compoundMatches(child, sel)) out.push(child);
				visit(child);
			}
		};
		visit(this);
		return out;
	}
	contains(node) {
		let current = node;
		while (current) {
			if (current === this) return true;
			current = current.parentNode;
		}
		return false;
	}
}

function compoundMatches(node, sel) {
	if (!sel || sel.includes(',') || sel.includes(':')) return false;
	const compound = sel.trim();
	if (compound.includes(' ')) return false;
	const attrs = [];
	const rest = compound.replace(/\[([^\]=]+)(?:="([^"]*)")?\]/g, (_, name, value) => {
		attrs.push([name, value]);
		return '';
	});
	let tag = '';
	let classes = [];
	if (rest.startsWith('.')) classes = rest.split('.').filter(Boolean);
	else if (rest.includes('.')) {
		const bits = rest.split('.');
		tag = bits.shift();
		classes = bits.filter(Boolean);
	} else tag = rest;
	if (tag && node.tagName.toLowerCase() !== tag.toLowerCase()) return false;
	const have = node.className.split(/\s+/);
	if (classes.some((name) => !have.includes(name))) return false;
	for (const [name, value] of attrs) {
		if (value === undefined) {
			if (node.getAttribute(name) == null) return false;
		} else if (node.getAttribute(name) !== value) return false;
	}
	return rest !== '' || attrs.length > 0;
}

function installMiniDom() {
	const body = new MiniEl('body');
	const document = {
		body,
		activeElement: null,
		createElement(tag) { return new MiniEl(tag); },
		createTextNode(text) {
			return { nodeType: 3, nodeValue: String(text), textContent: String(text), parentNode: null };
		},
		querySelector(sel) { return body.querySelector(sel); },
		querySelectorAll(sel) { return body.querySelectorAll(sel); },
		contains(node) { return node === body || body.contains(node); },
		getElementById(id) {
			const found = [];
			const visit = (node) => {
				for (const child of node.childNodes) {
					if (!child || child.nodeType !== 1) continue;
					if (child.id === id) found.push(child);
					visit(child);
				}
			};
			visit(body);
			return found[0] || null;
		}
	};
	const store = new Map();
	globalThis.document = document;
	globalThis.window = globalThis;
	globalThis.sessionStorage = {
		getItem(key) { return store.has(key) ? store.get(key) : null; },
		setItem(key, value) { store.set(key, String(value)); },
		removeItem(key) { store.delete(key); }
	};
	if (typeof globalThis.navigator === 'undefined') {
		Object.defineProperty(globalThis, 'navigator', { value: {}, configurable: true, writable: true });
	}
	return document;
}

function mountQuoteDrawer(t, rows) {
	const document = installMiniDom();
	const root = new MiniEl('div');
	document.body.appendChild(root);
	const handle = YomSheep.mount(root, catalogConfig());
	t.after(() => handle.unmount());
	rows.forEach((row) => handle.engine.cartAdd(row));
	handle.openQuote();
	return { document, root, handle, panel: root.querySelector('.ys-drawer-panel') };
}

for (const scenario of [
	{ name: 'first', rows: [0, 1, 2], remove: 0, next: 1 },
	{ name: 'middle', rows: [0, 1, 2], remove: 1, next: 0 },
	{ name: 'last', rows: [0, 1, 2], remove: 2, next: 0 },
	{ name: 'only', rows: [1], remove: 1, next: null }
]) {
	test(`removing the ${scenario.name} quote row restores focus inside the drawer`, (t) => {
		const { document, root, handle, panel } = mountQuoteDrawer(t, scenario.rows);
		const remove = panel.querySelector(`[data-action="quote-remove"][data-row="${scenario.remove}"]`);
		remove.focus();
		root.dispatchEvent({ type: 'click', target: remove });
		assert.equal(handle.engine.cartHas(scenario.remove), false);
		assert.equal(document.contains(remove), false, 'old row controls must be detached');
		const expected = scenario.next === null
			? panel.querySelector('button[data-action="close-quote"]')
			: panel.querySelector(`[data-role="qty-input"][data-row="${scenario.next}"]`);
		assert.ok(expected);
		assert.ok(document.activeElement === expected, 'focus must move to a remaining quantity input or Close');
		assert.ok(panel.contains(document.activeElement), 'focus must not fall back to the page body');
	});
}

test('editing a quote quantity restores focus to the same row after rebuilding controls', (t) => {
	const { document, root, handle, panel } = mountQuoteDrawer(t, [0, 1]);
	for (const [value, quantity] of [['7', 7], ['50000', 9999], ['0', 1], ['abc', 1]]) {
		const input = panel.querySelector('[data-role="qty-input"][data-row="1"]');
		input.focus();
		input.value = value;
		root.dispatchEvent({ type: 'change', target: input });
		const replacement = panel.querySelector('[data-role="qty-input"][data-row="1"]');
		assert.equal(document.contains(input), false);
		assert.equal(replacement.value, String(quantity));
		assert.ok(document.activeElement === replacement, 'edited row must keep focus after quantity normalization');
		assert.deepEqual(handle.engine.cartLines(), [{ row: 0, qty: 1 }, { row: 1, qty: quantity }]);
	}
});

test('quote quantity buttons keep focus in the matching row including at the lower bound', (t) => {
	const { document, root, panel } = mountQuoteDrawer(t, [0, 1]);
	for (const [action, quantity] of [['qty-inc', '2'], ['qty-dec', '1'], ['qty-dec', '1']]) {
		const button = panel.querySelector(`[data-action="${action}"][data-row="1"]`);
		button.focus();
		root.dispatchEvent({ type: 'click', target: button });
		const input = panel.querySelector('[data-role="qty-input"][data-row="1"]');
		assert.equal(input.value, quantity);
		assert.ok(document.activeElement === input, 'quantity button must restore focus to its row input');
	}
});

test('table view renders role:image type:url as a thumbnail', () => {
	installMiniDom();
	const root = new MiniEl('div');
	YomSheep.mount(root, {
		schemaVersion: 1,
		datasetId: 3,
		headers: ['Name', 'Photo', 'Link'],
		rows: [{ Name: 'Bolt', Photo: 'https://cdn.example/bolt.png', Link: 'https://cdn.example/page' }],
		map: {
			Name: { label: 'Name', type: 'text', role: 'title', visible: true },
			Photo: { label: 'Photo', type: 'url', role: 'image', visible: true },
			Link: { label: 'Link', type: 'url', role: 'detail', visible: true }
		},
		settings: { layout: 'table', per_page: 12 },
		quote: { enable: false }
	});
	const image = root.querySelector('img.ys-table-image');
	assert.ok(image, 'table image thumbnail missing');
	assert.equal(image.getAttribute('src'), 'https://cdn.example/bolt.png');
	const link = root.querySelector('a.ys-link');
	assert.ok(link, 'non-image URL column should stay a link');
	assert.equal(link.getAttribute('href'), 'https://cdn.example/page');
});

test('{n} placeholders render numbers in the WP modal and quote page card', () => {
	const document = installMiniDom();
	globalThis.sessionStorage.setItem('yom_sheep_quote_payload', JSON.stringify({
		v: 1,
		dataset_id: 4,
		lines: [{ row: 2, qty: 3 }]
	}));
	globalThis.YomSheepQuotePage = {
		i18n: {
			savedQuoteLine: 'Item {n} — catalog row {row}, quantity {qty}'
		}
	};
	const root = new MiniEl('div');
	root.setAttribute('data-yom-sheep-instance', 'ys-inst');
	document.body.appendChild(root);
	globalThis.YomSheepBoot = [{
		instanceId: 'ys-inst',
		config: {
			schemaVersion: 1,
			datasetId: 9,
			headers: ['Name'],
			rows: [{ Name: '' }],
			map: { Name: { label: 'Name', type: 'text', role: 'title', visible: true, include_in_quote: false } },
			settings: { layout: 'table', per_page: 12 },
			quote: { enable: true, provider: 'native', endpoint_url: 'https://example.test/wp-admin/admin-ajax.php', nonce: 'abc' },
			i18n: { quoteRowFallback: 'Row {n}' }
		}
	}];
	vm.runInThisContext(wpSource);
	assert.equal(typeof globalThis.YomSheepWP.boot, 'function');
	globalThis.YomSheepWP.boot();
	const card = document.querySelector('.ys-quote-card');
	assert.ok(card, 'quote page card missing');
	assert.equal(card.textContent.includes('Item 1 — catalog row 3, quantity 3'), true);
	assert.equal(card.textContent.includes('{n}'), false);
	assert.equal(card.textContent.includes('{index}'), false);
	root.dispatchEvent({
		type: 'yomsheep:quote',
		detail: {
			v: 1,
			dataset_id: 9,
			lines: [{ row: 0, qty: 2 }],
			items: [{ row: 0, qty: 2, fields: [] }]
		}
	});
	const modal = document.querySelector('.ys-wp-modal');
	assert.ok(modal, 'quote modal missing');
	assert.equal(modal.textContent.includes('Row 1'), true);
	assert.equal(modal.textContent.includes('{n}'), false);
	assert.equal(modal.textContent.includes('{index}'), false);
});