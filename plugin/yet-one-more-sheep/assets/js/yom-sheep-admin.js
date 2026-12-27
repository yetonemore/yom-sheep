/**
 * Yet One More SheeP admin controls. Vanilla JavaScript only.
 *
 * Config screen: quote enable toggle and provider help.
 * Datasets screen: .yom-sheep-copy reads data-copied.
 * Delete forms use data-confirm instead of an inline onsubmit handler.
 */
(function () {
	'use strict';

	var provider = document.getElementById('yom-sheep-quote-provider');

	function syncProviderHelp() {
		var value = provider ? provider.value : 'native';
		document.querySelectorAll('[data-provider-help]').forEach(function (node) {
			node.hidden = node.getAttribute('data-provider-help') !== value;
		});
	}

	if (provider) {
		provider.addEventListener('change', syncProviderHelp);
	}
	syncProviderHelp();

	var enable = document.querySelector('input[name="quote_settings[enable]"]');
	var extended = document.getElementById('ys-admin-quote-extended-settings');
	if (enable && extended) {
		enable.addEventListener('change', function () {
			extended.style.display = enable.checked ? 'flex' : 'none';
		});
	}

	function fallbackCopy(text) {
		var area = document.createElement('textarea');
		area.value = text;
		area.setAttribute('readonly', '');
		area.style.position = 'absolute';
		area.style.setProperty('inset-inline-start', '-9999px');
		document.body.appendChild(area);
		area.select();
		var ok = false;
		try {
			ok = document.execCommand('copy');
		} catch (error) {
			ok = false;
		}
		document.body.removeChild(area);
		return ok;
	}

	document.addEventListener('submit', function (event) {
		var form = event.target;
		if (!form || typeof form.getAttribute !== 'function') {
			return;
		}
		var message = form.getAttribute('data-confirm');
		if (!message) {
			return;
		}
		if (!window.confirm(message)) {
			event.preventDefault();
		}
	});

	document.querySelectorAll('.yom-sheep-copy').forEach(function (button) {
		button.addEventListener('click', function () {
			var node = document.getElementById(button.getAttribute('data-copy-target'));
			if (!node) {
				return;
			}
			var text = node.textContent || '';
			var copied = button.getAttribute('data-copied') || '';
			var done = function () {
				button.setAttribute('aria-live', 'polite');
				if (copied !== '') {
					button.textContent = copied;
				}
			};
			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText(text).then(done).catch(function () {
					if (fallbackCopy(text)) {
						done();
					}
				});
				return;
			}
			if (fallbackCopy(text)) {
				done();
			}
		});
	});
})();
