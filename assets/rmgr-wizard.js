/* RM Local Reviews for Google – kreator: podgląd wyglądu na żywo (bez zapisu), szerokość podglądu. */
(function () {
	'use strict';
	var prev = document.getElementById('rmgr-wiz-preview');
	if (!prev) return;
	var boxes = prev.querySelectorAll('[data-layout]');
	document.querySelectorAll('input[name="layout"]').forEach(function (r) {
		r.addEventListener('change', function () {
			boxes.forEach(function (b) { b.hidden = b.getAttribute('data-layout') !== r.value; });
		});
	});
	function theme(v) {
		prev.classList.toggle('is-dark', v === 'dark');
		prev.querySelectorAll('.rmgr').forEach(function (el) {
			['light', 'soft', 'minimal', 'dark'].forEach(function (t) { el.classList.toggle('rmgr--' + t, v === t); });
		});
	}
	document.querySelectorAll('input[name="theme"]').forEach(function (r) {
		r.addEventListener('change', function () { theme(r.value); });
		if (r.checked) { theme(r.value); }
	});
	var accent = document.getElementById('rmgr-wiz-accent');
	if (accent) {
		accent.addEventListener('input', function () {
			prev.querySelectorAll('.rmgr').forEach(function (el) { el.style.setProperty('--rmgr-accent', accent.value); });
		});
	}
	document.querySelectorAll('[data-prev-w]').forEach(function (b) {
		b.addEventListener('click', function () {
			var w = b.getAttribute('data-prev-w');
			prev.style.maxWidth = w ? w + 'px' : '';
			prev.classList.toggle('is-phone', !!w);
			document.querySelectorAll('[data-prev-w]').forEach(function (x) { x.classList.toggle('is-active', x === b); x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
		});
	});
})();
