(function () {
	'use strict';
	var button = document.getElementById('ys-admin-copy-system-info');
	var source = document.getElementById('ys-admin-system-info');
	var status = document.getElementById('ys-admin-copy-system-info-status');
	if (!button || !source || !status) {
		return;
	}
	var copied = status.getAttribute('data-copied') || '';
	var failed = status.getAttribute('data-failed') || '';
	function show(message) {
		status.textContent = message;
	}
	function fallbackCopy() {
		source.focus();
		source.select();
		var ok = false;
		try {
			ok = document.execCommand('copy');
		} catch (err) {
			ok = false;
		}
		show(ok ? copied : failed);
	}
	button.addEventListener('click', function () {
		var text = source.value;
		if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
			navigator.clipboard.writeText(text).then(function () {
				show(copied);
			}, fallbackCopy);
			return;
		}
		fallbackCopy();
	});
})();
