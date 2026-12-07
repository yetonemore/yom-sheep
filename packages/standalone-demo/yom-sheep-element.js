(function () {
	'use strict';
	if (typeof window === 'undefined' || !window.customElements) return;

	class YomSheepElement extends HTMLElement {
		connectedCallback() {
			if (this._ysHandle || this._ysLoading) return;
			if (!this._ysConfig) {
				const inline = this.querySelector('script[type="application/json"]');
				if (inline) {
					try { this._ysConfig = JSON.parse(inline.textContent); }
					catch (err) { this._ysFail(err); return; }
				}
			}
			if (this._ysConfig) { this._ysBoot(this._ysConfig); return; }
			const src = this.getAttribute('src');
			if (!src) { this._ysFail(new Error('No JSON config child or src attribute.')); return; }
			this._ysLoading = true;
			this._ysAbort = new AbortController();
			fetch(src, { signal: this._ysAbort.signal })
				.then((r) => { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
				.then((cfg) => { this._ysLoading = false; this._ysConfig = cfg; if (this.isConnected) this._ysBoot(cfg); })
				.catch((err) => { this._ysLoading = false; if (this.isConnected) this._ysFail(err); });
		}

		_ysBoot(cfg) {
			if (!window.YomSheep) { this._ysFail(new Error('yom-sheep-core.js not loaded.')); return; }
			this._ysHandle = window.YomSheep.mount(this, cfg);
		}

		_ysFail(err) {
			const box = document.createElement('p');
			box.className = 'ys-element-error';
			box.textContent = 'Catalog failed to load: ' + err.message;
			this.replaceChildren(box);
		}

		disconnectedCallback() {
			if (this._ysAbort) { this._ysAbort.abort(); this._ysAbort = null; }
			if (this._ysHandle) { this._ysHandle.unmount(); this._ysHandle = null; }
			this._ysLoading = false;
		}
	}

	customElements.define('yom-sheep', YomSheepElement);
})();