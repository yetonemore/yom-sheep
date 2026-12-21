/**
 * Yet One More SheeP — thin WordPress adapter (Slice S3).
 * Zero jQuery. Depends only on window.YomSheep (yom-sheep-core.js).
 *
 * - Boots window.YomSheepBoot queue into [data-yom-sheep-instance] roots.
 * - Native provider: accessible quote request modal + admin-ajax fetch.
 * - cf7/gf provider: canonical sessionStorage handoff + redirect.
 * - Quote page autofill via window.YomSheepQuotePage.
 */
(function () {
	'use strict';

	if (typeof window === 'undefined') return;

	var LEGACY_KEYS = ['nyu_sfs_quote_payload', 'nyu_quote_payload'];
	var CANONICAL_KEY = 'yom_sheep_quote_payload';
	var modalSeq = 0;
	var listened = typeof WeakSet !== 'undefined' ? new WeakSet() : null;

	function core() {
		return window.YomSheep;
	}

	function el(tag, props, children) {
		var node = document.createElement(tag);
		if (props) {
			Object.keys(props).forEach(function (key) {
				var val = props[key];
				if (val == null || val === false) return;
				if (key === 'className') node.className = String(val);
				else if (key === 'text') node.textContent = String(val);
				else if (key === 'htmlFor') node.htmlFor = String(val);
				else if (key === 'checked' || key === 'disabled') node[key] = !!val;
				else node.setAttribute(key, val === true ? '' : String(val));
			});
		}
		if (children != null) {
			(Array.isArray(children) ? children : [children]).forEach(function (child) {
				if (child == null || child === false) return;
				node.appendChild(typeof child === 'string' || typeof child === 'number' ? document.createTextNode(String(child)) : child);
			});
		}
		return node;
	}

	function storageGet(key) {
		try { return window.sessionStorage.getItem(key); } catch (e) { return null; }
	}
	function storageSet(key, value) {
		try { window.sessionStorage.setItem(key, value); return true; } catch (e) { return false; }
	}
	function storageRemove(key) {
		try { window.sessionStorage.removeItem(key); } catch (e) { /* private mode */ }
	}
	function purgeLegacy() {
		LEGACY_KEYS.forEach(storageRemove);
	}

	function focusables(panel) {
		var nodes = panel.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])');
		var out = [];
		for (var i = 0; i < nodes.length; i++) {
			if (nodes[i].offsetParent !== null) out.push(nodes[i]);
		}
		return out;
	}

	/* ------------------------------------------------------------------ *
	 * Native quote request modal
	 * ------------------------------------------------------------------ */

	function t(i18n, key, fallback) {
		return (i18n && typeof i18n[key] === 'string' && i18n[key] !== '') ? i18n[key] : fallback;
	}

	function openQuoteModal(config, detail, handle) {
		var YS = core();
		var i18n = (config && config.i18n) || {};
		modalSeq += 1;
		var mid = 'yswp-modal-' + modalSeq;
		var restore = document.activeElement;
		var ac = new AbortController();
		var signal = ac.signal;

		var titleId = mid + '-title';
		var statusId = mid + '-status';
		var nameId = mid + '-name';
		var emailId = mid + '-email';
		var phoneId = mid + '-phone';
		var noteId = mid + '-note';

		var summaryList = el('ul', { className: 'yswp-summary' });
		(detail.items || []).forEach(function (item, idx) {
			var first = item.fields && item.fields[0] ? item.fields[0].value : t(i18n, 'quoteRowFallback', 'Row {n}').replace('{n}', String(item.row + 1));
			summaryList.appendChild(el('li', { text: (idx + 1) + '. ' + first + ' — ×' + item.qty }));
		});
		var summaryBox = el('div', { className: 'yswp-summary-box' }, [
			el('p', { className: 'yswp-summary-count', text: t(i18n, 'selectedItems', '{count} item(s) selected').replace('{count}', String((detail.lines || []).length)) }),
			summaryList
		]);

		var nameInput = el('input', { id: nameId, name: 'customer_name', type: 'text', required: true, autocomplete: 'name', maxlength: '120' });
		var emailInput = el('input', { id: emailId, name: 'customer_email', type: 'email', required: true, autocomplete: 'email', maxlength: '190' });
		var phoneInput = el('input', { id: phoneId, name: 'customer_phone', type: 'tel', autocomplete: 'tel', maxlength: '40' });
		var noteInput = el('textarea', { id: noteId, name: 'customer_note', rows: '3', maxlength: '200' });
		var honeypot = el('input', { name: 'website', type: 'text', tabindex: '-1', autocomplete: 'off', 'aria-hidden': 'true', className: 'yswp-hp' });

		var status = el('p', { className: 'yswp-status', id: statusId, role: 'status', 'aria-live': 'polite' });
		var submitBtn = el('button', { type: 'submit', className: 'ys-btn ys-btn--primary', text: t(i18n, 'submitQuote', 'Send quote request') });
		var cancelBtn = el('button', { type: 'button', className: 'ys-btn ys-btn--ghost', text: t(i18n, 'close', 'Close') });

		var form = el('form', { className: 'yswp-form', novalidate: false }, [
			summaryBox,
			el('div', { className: 'yswp-field' }, [el('label', { htmlFor: nameId, text: t(i18n, 'nameLabel', 'Name') }), nameInput]),
			el('div', { className: 'yswp-field' }, [el('label', { htmlFor: emailId, text: t(i18n, 'emailLabel', 'Email') }), emailInput]),
			el('div', { className: 'yswp-field' }, [el('label', { htmlFor: phoneId, text: t(i18n, 'phoneLabel', 'Phone') }), phoneInput]),
			el('div', { className: 'yswp-field' }, [el('label', { htmlFor: noteId, text: t(i18n, 'noteLabel', 'Note') }), noteInput]),
			honeypot,
			status,
			el('div', { className: 'yswp-actions' }, [cancelBtn, submitBtn])
		]);

		var panel = el('div', { className: 'yswp-panel', role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': titleId }, [
			el('div', { className: 'yswp-head' }, [
				el('h2', { id: titleId, className: 'yswp-title', text: t(i18n, 'quoteTitle', 'Request a quote') }),
				el('button', { type: 'button', className: 'ys-icon-btn', text: '×', 'aria-label': t(i18n, 'close', 'Close') })
			]),
			form
		]);
		var backdrop = el('div', { className: 'ys-backdrop ys-backdrop--modal' });
		var wrapper = el('div', { className: 'ys-wp-modal' }, [backdrop, panel]);
		document.body.appendChild(wrapper);
		var savedOverflow = document.body.style.overflow;
		document.body.style.overflow = 'hidden';

		function close() {
			ac.abort();
			document.body.style.overflow = savedOverflow;
			wrapper.remove();
			if (restore && typeof restore.focus === 'function' && document.contains(restore)) restore.focus();
		}

		panel.querySelector('.ys-icon-btn').addEventListener('click', close, { signal: signal });
		cancelBtn.addEventListener('click', close, { signal: signal });
		backdrop.addEventListener('click', close, { signal: signal });
		wrapper.addEventListener('keydown', function (ev) {
			if (ev.key === 'Escape') { ev.preventDefault(); close(); return; }
			if (ev.key === 'Tab') {
				var f = focusables(panel);
				if (!f.length) return;
				var first = f[0], last = f[f.length - 1];
				if (ev.shiftKey && document.activeElement === first) { ev.preventDefault(); last.focus(); }
				else if (!ev.shiftKey && document.activeElement === last) { ev.preventDefault(); first.focus(); }
			}
		}, { signal: signal });

		form.addEventListener('submit', function (ev) {
			ev.preventDefault();
			if (!form.checkValidity()) { form.reportValidity(); return; }
			if (honeypot.value !== '') { close(); return; }

			var endpoint = YS.safeUrl(config.quote.endpoint_url);
			if (!endpoint) {
				status.className = 'yswp-status yswp-status--error';
				status.setAttribute('role', 'alert');
				status.textContent = t(i18n, 'quoteEndpointMissing', 'Quote endpoint is not configured. Please contact the site owner.');
				return;
			}

			submitBtn.disabled = true;
			status.className = 'yswp-status';
			status.setAttribute('role', 'status');
			status.textContent = t(i18n, 'submitting', 'Sending…');

			var fd = new FormData();
			fd.append('action', config.quote.ajax_action);
			fd.append('nonce', config.quote.nonce);
			fd.append('payload', JSON.stringify({
				v: 1,
				dataset_id: detail.dataset_id,
				lines: detail.lines,
				note: noteInput.value
			}));
			fd.append('customer_name', nameInput.value);
			fd.append('customer_email', emailInput.value);
			fd.append('customer_phone', phoneInput.value);
			fd.append('customer_note', noteInput.value);
			fd.append('website', honeypot.value);

			fetch(endpoint, { method: 'POST', body: fd, credentials: 'same-origin' })
				.then(function (res) {
					return res.json().catch(function () { return null; }).then(function (json) {
						return { ok: res.ok, json: json };
					});
				})
				.then(function (out) {
					var ok = out.ok && out.json && (out.json.success === true || out.json.success === '1');
					if (ok) {
						status.className = 'yswp-status yswp-status--ok';
						status.textContent = (out.json.data && out.json.data.message) || t(i18n, 'quoteSuccess', 'Thanks. Your quote request was sent.');
						submitBtn.textContent = t(i18n, 'quoteSent', 'Sent');
						if (handle && typeof handle.clearCart === 'function') handle.clearCart();
						Array.prototype.forEach.call(form.querySelectorAll('input, textarea, button[type="submit"]'), function (n) { n.disabled = true; });
					} else {
						var msg = (out.json && out.json.data && out.json.data.message) || t(i18n, 'quoteError', 'The quote could not be sent. Please try again.');
						status.className = 'yswp-status yswp-status--error';
						status.setAttribute('role', 'alert');
						status.textContent = msg;
						submitBtn.disabled = false;
					}
				})
				.catch(function () {
					status.className = 'yswp-status yswp-status--error';
					status.setAttribute('role', 'alert');
					status.textContent = t(i18n, 'quoteNetworkError', 'Network error — the request could not be sent. Please try again.');
					submitBtn.disabled = false;
				});
		}, { signal: signal });

		var f = focusables(panel);
		(f[0] || panel).focus();
	}

	/* ------------------------------------------------------------------ *
	 * cf7 / gf handoff
	 * ------------------------------------------------------------------ */

	function handoffRedirect(config, detail) {
		var YS = core();
		var canonical = JSON.stringify({ v: 1, dataset_id: detail.dataset_id, lines: detail.lines });
		purgeLegacy();
		if (!storageSet(CANONICAL_KEY, canonical)) {
			window.console && console.error('YomSheepWP: sessionStorage unavailable; quote handoff aborted.');
			return;
		}
		var url = YS.safeUrl(config.quote.quote_page_url);
		if (!url) {
			window.console && console.error('YomSheepWP: quote_page_url missing or unsafe; redirect aborted.');
			return;
		}
		window.location.assign(url);
	}

	/* ------------------------------------------------------------------ *
	 * Quote page autofill
	 * ------------------------------------------------------------------ */

	function appendClassSelectors(selectors, rawClass) {
		if (typeof rawClass !== 'string' || rawClass === '') return;
		var cls = rawClass.replace(/[^a-zA-Z0-9_-]/g, '');
		if (!cls) return;
		selectors.push('.' + cls + ' input', '.' + cls + ' textarea', 'textarea.' + cls, 'input.' + cls);
	}

	function findQuoteField(cfg, datasetId) {
		var selectors = [];
		if (cfg && cfg.datasetTargetClasses && typeof cfg.datasetTargetClasses === 'object' && datasetId != null) {
			appendClassSelectors(selectors, cfg.datasetTargetClasses[String(datasetId)]);
		}
		selectors.push(
			'.yom-sheep-quote-data input', '.yom-sheep-quote-data textarea',
			'.nyu-sfs-quote-data input', '.nyu-sfs-quote-data textarea',
			'[name="yom-sheep-payload"]', '[name="nyu-sfs-payload"]',
			'textarea.yom-sheep-quote-data', 'textarea.nyu-sfs-quote-data',
			'input.yom-sheep-quote-data', 'input.nyu-sfs-quote-data'
		);
		if (cfg && typeof cfg.targetClass === 'string') {
			appendClassSelectors(selectors, cfg.targetClass);
		}
		if (cfg && Array.isArray(cfg.targetClasses)) {
			for (var j = 0; j < cfg.targetClasses.length; j++) {
				appendClassSelectors(selectors, cfg.targetClasses[j]);
			}
		}
		for (var i = 0; i < selectors.length; i++) {
			var node = document.querySelector(selectors[i]);
			if (node) return node;
		}
		return null;
	}

	function bootQuotePage() {
		var cfg = window.YomSheepQuotePage;
		if (!cfg || typeof cfg !== 'object') return;
		var i18n = (cfg && cfg.i18n) || {};
		if (document.querySelector('.ys-quote-card')) return;
		var raw = storageGet(CANONICAL_KEY);
		if (!raw) return;
		var parsed = null;
		try { parsed = JSON.parse(raw); } catch (e) { return; }
		if (!parsed || parsed.v !== 1 || !Array.isArray(parsed.lines)) return;

		var field = findQuoteField(cfg, parsed.dataset_id);
		if (field) field.value = raw;

		var units = parsed.lines.reduce(function (sum, l) {
			var q = parseInt(l && l.qty, 10);
			return sum + (isFinite(q) && q > 0 ? q : 1);
		}, 0);

		var list = el('ul', { className: 'ys-quote-card-list' });
		parsed.lines.forEach(function (line, idx) {
			list.appendChild(el('li', {
				text: t(i18n, 'savedQuoteLine', 'Item {n} — catalog row {row}, quantity {qty}')
					.replace('{n}', String(idx + 1))
					.replace('{row}', String(parseInt(line.row, 10) + 1))
					.replace('{qty}', String(parseInt(line.qty, 10) || 1))
			}));
		});

		var cardStatus = el('p', { className: 'ys-quote-card-status', role: 'status', 'aria-live': 'polite' });
		var clearBtn = el('button', { type: 'button', className: 'ys-btn ys-btn--ghost', text: t(i18n, 'savedQuoteClear', 'Clear saved quote') });
		var card = el('section', { className: 'ys-quote-card', 'aria-label': t(i18n, 'savedQuoteLabel', 'Saved quote selection') }, [
			el('h2', { className: 'ys-quote-card-title', text: t(i18n, 'savedQuoteTitle', 'Your saved quote') }),
			el('p', {
				className: 'ys-quote-card-meta',
				text: t(i18n, 'savedQuoteMeta', 'Dataset {dataset} · {items} items · {units} units total')
					.replace('{dataset}', String(parsed.dataset_id))
					.replace('{items}', String(parsed.lines.length))
					.replace('{units}', String(units))
			}),
			list,
			el('p', { className: 'ys-quote-card-hint', text: t(i18n, 'savedQuoteHint', 'The selection has been filled into the quote form below. Submit the form to send your request.') }),
			clearBtn,
			cardStatus
		]);

		clearBtn.addEventListener('click', function () {
			storageRemove(CANONICAL_KEY);
			purgeLegacy();
			if (field) field.value = '';
			cardStatus.textContent = t(i18n, 'savedQuoteCleared', 'Saved quote cleared.');
			list.replaceChildren();
			clearBtn.disabled = true;
		});

		var anchor = null;
		if (typeof cfg.anchor === 'string' && cfg.anchor !== '') anchor = document.querySelector(cfg.anchor);
		if (anchor) anchor.appendChild(card);
		else if (field && field.form) field.form.parentNode.insertBefore(card, field.form);
		else if (field) field.parentNode.insertBefore(card, field);
		else document.body.appendChild(card);
	}

	/* ------------------------------------------------------------------ *
	 * Boot
	 * ------------------------------------------------------------------ */

	function attachQuoteListener(rootEl, config, handle) {
		if (listened) {
			if (listened.has(rootEl)) return;
			listened.add(rootEl);
		}
		rootEl.addEventListener('yomsheep:quote', function (ev) {
			var detail = ev.detail;
			if (!detail || detail.v !== 1) return;
			var provider = config.quote.provider;
			if (provider === 'cf7' || provider === 'gf') handoffRedirect(config, detail);
			else openQuoteModal(config, detail, handle);
		});
	}

	function boot() {
		var YS = core();
		if (!YS || typeof YS.mount !== 'function') return;
		var queue = window.YomSheepBoot;
		if (!Array.isArray(queue)) queue = [];
		queue.forEach(function (entry) {
			if (!entry || typeof entry !== 'object' || !entry.config) return;
			var rawId = entry.instanceId != null ? entry.instanceId : entry.id;
			var id = String(rawId == null ? '' : rawId).replace(/[^a-zA-Z0-9_-]/g, '');
			if (!id) return;
			var rootEl = document.querySelector('[data-yom-sheep-instance="' + id + '"]');
			if (!rootEl || rootEl.dataset.ysMounted) return;
			try {
				var handle = YS.mount(rootEl, entry.config);
				rootEl.dataset.ysMounted = '1';
				attachQuoteListener(rootEl, handle.engine ? handle.engine.config : YS.normalizeConfig(entry.config), handle);
			} catch (err) {
				window.console && console.error('YomSheepWP: mount failed for instance ' + id, err);
			}
		});
		bootQuotePage();
	}

	window.YomSheepWP = { boot: boot };

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot, { once: true });
	} else {
		boot();
	}
})();